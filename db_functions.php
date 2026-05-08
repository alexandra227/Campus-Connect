<?php
/**
 * db_functions.php — CampusConnect shared helpers (v5)
 *
 * v5 additions:
 *  - get_dept_organizer()          fetch active organizer for a dept
 *  - assign_dept_organizer()       admin assigns organizer to dept
 *  - evaluate_auto_approve()       smart flag logic
 *  - auto_convert_request()        organizer-approve → live event (no admin needed)
 *  - count_pending_requests_for_admin() updated to count only flagged ones
 *  - get_staff_active_events()     staff can have multiple assigned events
 */

require_once 'config.php';

// ─────────────────────────────────────────────────────────────
// EVENT FETCHING
// ─────────────────────────────────────────────────────────────

function get_upcoming_events($pdo) {
    $stmt = $pdo->prepare("
        SELECT e.*,
               o.name    AS org_name,
               o.acronym AS org_acronym,
               d.name    AS dept_name,
               d.code    AS dept_code,
               (SELECT COUNT(*) FROM registrations r WHERE r.event_id = e.id) AS attendee_count
        FROM   events e
        LEFT JOIN organizations o ON e.org_id       = o.id
        LEFT JOIN departments   d ON e.department_id = d.id
        WHERE  e.status = 'approved'
          AND  e.event_date > NOW()
        ORDER BY e.event_date ASC
        LIMIT 50
    ");
    $stmt->execute();
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

function get_events_for_student($pdo, $user_id, $student_dept = 0) {
    // Fetch student's full profile (dept, course, year_level)
    $uStmt = $pdo->prepare("SELECT department_id, course_id, year_level FROM users WHERE id = ?");
    $uStmt->execute([$user_id]);
    $studentProfile = $uStmt->fetch(PDO::FETCH_ASSOC) ?: [];
    $student_dept_id   = (int)($studentProfile['department_id'] ?? $student_dept);
    $student_course_id = (int)($studentProfile['course_id'] ?? 0);
    $student_year      = $studentProfile['year_level'] ?? '';

    $stmt = $pdo->prepare("
        SELECT e.*,
               u.full_name  AS organizer_name,
               o.name       AS org_name,
               o.acronym    AS org_acronym,
               o.id         AS org_id,
               d.name       AS dept_name,
               d.code       AS dept_code,
               ad.code      AS allowed_dept_code,
               ac.code      AS allowed_course_code,
               (SELECT COUNT(*) FROM registrations r WHERE r.event_id = e.id)               AS attendee_count,
               EXISTS(SELECT 1 FROM registrations r WHERE r.event_id = e.id AND r.user_id=?) AS is_joined,
               EXISTS(SELECT 1 FROM saved_events  s WHERE s.event_id = e.id AND s.user_id=?) AS is_saved,
               (SELECT COUNT(*) FROM event_course_eligibility ece WHERE ece.event_id = e.id) AS course_count
        FROM   events e
        LEFT JOIN users         u  ON e.organizer_id        = u.id
        LEFT JOIN organizations o  ON e.org_id              = o.id
        LEFT JOIN departments   d  ON e.department_id       = d.id
        LEFT JOIN departments   ad ON e.allowed_department_id = ad.id
        LEFT JOIN courses       ac ON e.allowed_course_id   = ac.id
        WHERE  e.status = 'approved'
          AND  e.event_date > NOW()
        ORDER BY e.event_date ASC
    ");
    $stmt->execute([$user_id, $user_id]);
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

    foreach ($rows as &$ev) {
        $eligType        = $ev['eligibility_type'] ?? 'open';
        $eligible        = true;
        $restrictLabel   = '';
        $ineligibleReason = '';

        if ($eligType === 'department') {
            if ((int)$ev['allowed_department_id'] !== $student_dept_id) {
                $eligible        = false;
                $restrictLabel   = $ev['allowed_dept_code'] ?? 'specific dept';
                $ineligibleReason = "This event is for {$restrictLabel} students only.";
            } elseif (!empty($ev['allowed_year_level']) && $student_year !== $ev['allowed_year_level']) {
                $eligible        = false;
                $yr              = $ev['allowed_year_level'];
                $ineligibleReason = "This event is for {$yr} students only.";
            }

        } elseif ($eligType === 'dept_course') {
            if ((int)$ev['allowed_department_id'] !== $student_dept_id) {
                $eligible        = false;
                $restrictLabel   = $ev['allowed_dept_code'] ?? 'specific dept';
                $ineligibleReason = "This event is for {$restrictLabel} students only.";
            } else {
                // Check course via junction table
                $courseCount = (int)($ev['course_count'] ?? 0);
                if ($courseCount > 0) {
                    $inCourse = $pdo->prepare(
                        "SELECT COUNT(*) FROM event_course_eligibility WHERE event_id = ? AND course_id = ?"
                    );
                    $inCourse->execute([$ev['id'], $student_course_id]);
                    if ((int)$inCourse->fetchColumn() === 0) {
                        $eligible        = false;
                        $ineligibleReason = "Your course is not eligible for this event.";
                    }
                } elseif (!empty($ev['allowed_course_id']) && (int)$ev['allowed_course_id'] !== $student_course_id) {
                    $eligible        = false;
                    $restrictLabel   = $ev['allowed_course_code'] ?? 'specific course';
                    $ineligibleReason = "This event is for {$restrictLabel} students only.";
                }
                // Year level check
                if ($eligible && !empty($ev['allowed_year_level']) && $student_year !== $ev['allowed_year_level']) {
                    $eligible        = false;
                    $yr              = $ev['allowed_year_level'];
                    $ineligibleReason = "This event is for {$yr} students only.";
                }
            }

        } elseif ($eligType === 'course') {
            if (!empty($ev['allowed_course_id']) && (int)$ev['allowed_course_id'] !== $student_course_id) {
                $eligible        = false;
                $restrictLabel   = $ev['allowed_course_code'] ?? 'specific course';
                $ineligibleReason = "This event is for {$restrictLabel} students only.";
            }

        } elseif ($eligType === 'specific') {
            $courseOk = ((int)$ev['allowed_course_id'] === $student_course_id);
            $yearOk   = ($ev['allowed_year_level'] === $student_year);
            if (!$courseOk || !$yearOk) {
                $eligible        = false;
                $restrictLabel   = ($ev['allowed_course_code'] ?? '?') . ' ' . ($ev['allowed_year_level'] ?? '');
                $ineligibleReason = "This event is for {$restrictLabel} only.";
            }
        }

        $deadlinePassed = !empty($ev['registration_deadline'])
                          && strtotime($ev['registration_deadline'] . ' 23:59:59') < time();
        $maxSlots = max(1, (int)($ev['max_attendees'] ?? $ev['capacity'] ?? 100));
        $isFull   = (int)$ev['attendee_count'] >= $maxSlots;

        $ev['can_register']    = $eligible && !$deadlinePassed && !$isFull;
        $ev['is_restricted']   = !$eligible;
        $ev['restrict_label']  = $restrictLabel;
        $ev['ineligible_reason'] = $ineligibleReason;
        $ev['deadline_passed'] = $deadlinePassed;
        $ev['is_full']         = $isFull;
    }
    unset($ev);
    return $rows;
}

function get_user_events($pdo, $user_id) {
    $stmt = $pdo->prepare("
        SELECT e.*,
               o.name    AS org_name,
               o.acronym AS org_acronym
        FROM   events e
        JOIN   registrations r ON e.id = r.event_id
        LEFT JOIN organizations o ON e.org_id = o.id
        WHERE  r.user_id = ?
          AND  e.event_date > NOW()
        ORDER BY e.event_date ASC
    ");
    $stmt->execute([$user_id]);
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

// ─────────────────────────────────────────────────────────────
// REGISTRATION
// ─────────────────────────────────────────────────────────────

function join_event_safe($pdo, $user_id, $event_id) {
    $user_id  = (int)$user_id;
    $event_id = (int)$event_id;

    if (!$user_id || !$event_id) {
        return ['success' => false, 'joined' => null, 'msg' => 'Invalid parameters'];
    }

    $stmt = $pdo->prepare("SELECT * FROM events WHERE id = ? AND status = 'approved'");
    $stmt->execute([$event_id]);
    $event = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$event) {
        return ['success' => false, 'joined' => null, 'msg' => 'Event not found or not approved'];
    }

    $uStmt = $pdo->prepare("SELECT department_id FROM users WHERE id = ?");
    $uStmt->execute([$user_id]);
    $user = $uStmt->fetch(PDO::FETCH_ASSOC);
    if (!$user) {
        return ['success' => false, 'joined' => null, 'msg' => 'Student not found'];
    }

    if (!empty($event['department_id'])) {
        if ((int)$user['department_id'] !== (int)$event['department_id']) {
            $dStmt = $pdo->prepare("SELECT name FROM departments WHERE id = ?");
            $dStmt->execute([$event['department_id']]);
            $dept     = $dStmt->fetch(PDO::FETCH_ASSOC);
            $deptName = $dept['name'] ?? 'a specific college';
            return ['success' => false, 'joined' => null, 'msg' => "This event is restricted to {$deptName} students only."];
        }
    }

    if (!empty($event['registration_deadline'])) {
        if (time() > strtotime($event['registration_deadline'] . ' 23:59:59')) {
            return ['success' => false, 'joined' => null, 'msg' => 'Registration deadline has passed for this event'];
        }
    }

    $check = $pdo->prepare("SELECT id FROM registrations WHERE user_id = ? AND event_id = ?");
    $check->execute([$user_id, $event_id]);
    if ($check->fetch()) {
        $del = $pdo->prepare("DELETE FROM registrations WHERE user_id = ? AND event_id = ?");
        $del->execute([$user_id, $event_id]);
        return ['success' => true, 'joined' => false, 'msg' => 'Registration cancelled'];
    }

    $maxSlots = max(1, (int)($event['max_attendees'] ?? $event['capacity'] ?? 100));
    $cntStmt  = $pdo->prepare("SELECT COUNT(*) FROM registrations WHERE event_id = ?");
    $cntStmt->execute([$event_id]);
    if ((int)$cntStmt->fetchColumn() >= $maxSlots) {
        return ['success' => false, 'joined' => null, 'msg' => 'This event is already full'];
    }

    $ins = $pdo->prepare("INSERT IGNORE INTO registrations (user_id, event_id) VALUES (?, ?)");
    $ins->execute([$user_id, $event_id]);

    try {
        $token   = bin2hex(random_bytes(32));
        $tokStmt = $pdo->prepare("INSERT IGNORE INTO attendance_tokens (event_id, user_id, token) VALUES (?, ?, ?)");
        $tokStmt->execute([$event_id, $user_id, $token]);
    } catch (PDOException $e) {}

    return ['success' => true, 'joined' => true, 'msg' => 'Successfully registered!'];
}

function join_event($pdo, $user_id, $event_id) {
    $result = join_event_safe($pdo, $user_id, $event_id);
    return $result['success'];
}

// ─────────────────────────────────────────────────────────────
// AUTH
// ─────────────────────────────────────────────────────────────

function authenticate($pdo, $email, $password) {
    $stmt = $pdo->prepare("SELECT * FROM users WHERE email = ?");
    $stmt->execute([$email]);
    $user = $stmt->fetch(PDO::FETCH_ASSOC);
    if ($user && password_verify($password, $user['password'])) {
        $_SESSION['user_id']       = $user['id'];
        $_SESSION['role']          = $user['role'];
        $_SESSION['full_name']     = $user['full_name'];
        $_SESSION['email']         = $user['email'];
        $_SESSION['department_id'] = $user['department_id'];
        $_SESSION['org_id']        = $user['org_id'] ?? null;
        return $user;
    }
    return false;
}

function require_login($role = null) {
    if (!isset($_SESSION['user_id'])) {
        header('Location: /CAMPUS_CONNECT/login.php'); exit;
    }
    if ($role && $_SESSION['role'] !== $role) {
        switch ($_SESSION['role']) {
            case 'admin':     header('Location: /CAMPUS_CONNECT/admin/dashboard.php');   break;
            case 'organizer': header('Location: /CAMPUS_CONNECT/organizer/dashboard.php'); break;
            case 'officer':   header('Location: /CAMPUS_CONNECT/officer/dashboard.php');   break;
            case 'staff':     header('Location: /CAMPUS_CONNECT/staff/staff.php');   break;
            default:          header('Location: /CAMPUS_CONNECT/student/student.php');   break;
        }
        exit;
    }
}

// ─────────────────────────────────────────────────────────────
// DEPARTMENT ORGANIZER SYSTEM (v5)
// ─────────────────────────────────────────────────────────────

/**
 * Get the currently active organizer for a department.
 * Returns user row + map info, or false if none assigned.
 */
function get_dept_organizer($pdo, $department_id) {
    try {
        $stmt = $pdo->prepare("
            SELECT u.id, u.full_name, u.email, u.status,
                   dom.assigned_at, dom.id AS map_id
            FROM   dept_organizer_map dom
            JOIN   users u ON dom.organizer_id = u.id
            WHERE  dom.department_id = ? AND dom.is_active = 1
            LIMIT 1
        ");
        $stmt->execute([(int)$department_id]);
        return $stmt->fetch(PDO::FETCH_ASSOC);
    } catch (PDOException $e) {
        return false;
    }
}

/**
 * Admin assigns an organizer to a department.
 * Archives the previous assignment if one exists.
 * The user's role is updated to 'organizer' and department_id is set.
 *
 * @return array ['success'=>bool, 'msg'=>string]
 */
function assign_dept_organizer($pdo, $department_id, $organizer_user_id, $admin_id) {
    $department_id     = (int)$department_id;
    $organizer_user_id = (int)$organizer_user_id;
    $admin_id          = (int)$admin_id;

    try {
        $pdo->beginTransaction();

        // Verify target user exists and is organizer or can be promoted
        $uStmt = $pdo->prepare("SELECT id, role FROM users WHERE id = ? AND status = 'active'");
        $uStmt->execute([$organizer_user_id]);
        $targetUser = $uStmt->fetch(PDO::FETCH_ASSOC);
        if (!$targetUser) {
            $pdo->rollBack();
            return ['success' => false, 'msg' => 'User not found or is suspended.'];
        }

        // Archive existing active assignment for this department
        $pdo->prepare("
            UPDATE dept_organizer_map
            SET is_active = 0
            WHERE department_id = ? AND is_active = 1
        ")->execute([$department_id]);

        // Insert new assignment
        $pdo->prepare("
            INSERT INTO dept_organizer_map (department_id, organizer_id, assigned_by, is_active)
            VALUES (?, ?, ?, 1)
        ")->execute([$department_id, $organizer_user_id, $admin_id]);

        // Update user's role and department
        $pdo->prepare("
            UPDATE users
            SET role = 'organizer', department_id = ?
            WHERE id = ?
        ")->execute([$department_id, $organizer_user_id]);

        $pdo->commit();
        return ['success' => true, 'msg' => 'Organizer assigned successfully.'];

    } catch (PDOException $e) {
        $pdo->rollBack();
        return ['success' => false, 'msg' => 'Database error: ' . $e->getMessage()];
    }
}

/**
 * Get all departments with their assigned organizer (or null if unassigned).
 */
function get_all_dept_organizers($pdo) {
    try {
        $stmt = $pdo->query("
            SELECT d.id AS department_id, d.code AS dept_code, d.name AS dept_name,
                   u.id AS organizer_id, u.full_name AS organizer_name,
                   u.email AS organizer_email, u.status AS organizer_account_status,
                   dom.assigned_at,
                   (SELECT COUNT(*) FROM event_requests er
                    WHERE er.department_id = d.id AND er.organizer_status = 'pending') AS pending_requests
            FROM   departments d
            LEFT JOIN dept_organizer_map dom ON dom.department_id = d.id AND dom.is_active = 1
            LEFT JOIN users u ON dom.organizer_id = u.id
            ORDER BY d.code ASC
        ");
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (PDOException $e) {
        return [];
    }
}

// ─────────────────────────────────────────────────────────────
// AUTO-APPROVE ENGINE (v5)
// ─────────────────────────────────────────────────────────────

/**
 * Evaluate whether an event_request can be auto-approved
 * (i.e. converted to a live event without admin intervention).
 *
 * Rules (all must pass):
 *   1. Organization trust_level is not 'restricted'
 *   2. max_attendees <= org.auto_approve_max_attendees
 *   3. event_date is at least org.auto_approve_days_advance days away
 *   4. If org.auto_approve_open_only = 1, eligibility must be 'open'
 *
 * @param PDO   $pdo
 * @param array $request  Row from event_requests (joined with org columns)
 * @return array ['auto_approve' => bool, 'flag_reason' => string|null]
 */
function evaluate_auto_approve($pdo, $request) {

    // ── Rule 0: Cross-department / university-wide → admin required ──
    //
    // If the event is open to ALL students (university-wide) OR targets a
    // department that is DIFFERENT from the org's own department, it affects
    // students outside the organizer's jurisdiction.  Admin must approve.
    //
    // Auto-approve is only allowed when the event is scoped exclusively to
    // the same department the organizing body belongs to.

    $org_dept_id      = (int)($request['department_id']      ?? 0);  // org's home dept
    $allowed_dept_id  = (int)($request['allowed_department_id'] ?? 0); // event target dept
    $elig_type        = $request['eligibility_type'] ?? 'open';

    if ($elig_type === 'open') {
        // University-wide → always admin
        return [
            'auto_approve' => false,
            'flag_reason'  => 'Event is open to all students university-wide — admin approval required.',
        ];
    }

    if (in_array($elig_type, ['department', 'dept_course'])) {
        if ($allowed_dept_id && $allowed_dept_id !== $org_dept_id) {
            // Targets a different department → admin required
            return [
                'auto_approve' => false,
                'flag_reason'  => 'Event targets a department outside the organizer\'s own department — admin approval required.',
            ];
        }
    }
    // If allowed_dept_id === org_dept_id (or 0), it's internal — continue checks below.

    // Fetch org thresholds fresh
    try {
        $stmt = $pdo->prepare("
            SELECT auto_approve_max_attendees,
                   auto_approve_days_advance,
                   auto_approve_open_only,
                   trust_level
            FROM organizations WHERE id = ?
        ");
        $stmt->execute([(int)$request['org_id']]);
        $org = $stmt->fetch(PDO::FETCH_ASSOC);
    } catch (PDOException $e) {
        return ['auto_approve' => false, 'flag_reason' => 'Could not load organization settings.'];
    }

    if (!$org) {
        return ['auto_approve' => false, 'flag_reason' => 'Organization not found.'];
    }

    // Rule 1: restricted org always goes to admin
    if ($org['trust_level'] === 'restricted') {
        return ['auto_approve' => false, 'flag_reason' => 'Organization is marked restricted — admin review required.'];
    }

    // Rule 2: attendee cap
    $maxAllowed = (int)($org['auto_approve_max_attendees'] ?? 300);
    if ((int)$request['max_attendees'] > $maxAllowed) {
        return [
            'auto_approve' => false,
            'flag_reason'  => "Event has {$request['max_attendees']} attendees (threshold: {$maxAllowed}) — admin review required."
        ];
    }

    // Rule 3: must be far enough in the future
    $daysRequired = (int)($org['auto_approve_days_advance'] ?? 3);
    $eventTs      = strtotime($request['event_date']);
    $daysUntil    = ($eventTs - time()) / 86400;
    if ($daysUntil < $daysRequired) {
        $daysUntilRounded = max(0, round($daysUntil));
        return [
            'auto_approve' => false,
            'flag_reason'  => "Event is only {$daysUntilRounded} day(s) away (minimum: {$daysRequired}) — admin review required."
        ];
    }

    // Rule 4: open-only organizations
    if ((int)$org['auto_approve_open_only'] === 1 && $request['eligibility_type'] !== 'open') {
        return [
            'auto_approve' => false,
            'flag_reason'  => 'Organization auto-approve is limited to open-eligibility events — admin review required.'
        ];
    }

    return ['auto_approve' => true, 'flag_reason' => null];
}

/**
 * Convert an organizer-approved event_request into a live event.
 * Called automatically when organizer approves AND auto-approve passes.
 *
 * @return array ['success'=>bool, 'event_id'=>int|null, 'msg'=>string]
 */
function auto_convert_request($pdo, $request_id, $organizer_id) {
    $request_id   = (int)$request_id;
    $organizer_id = (int)$organizer_id;

    try {
        // Re-fetch the request to get latest data
        $stmt = $pdo->prepare("
            SELECT er.*, o.name AS org_name
            FROM event_requests er
            LEFT JOIN organizations o ON er.org_id = o.id
            WHERE er.id = ? AND er.organizer_status = 'approved'
        ");
        $stmt->execute([$request_id]);
        $req = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$req) {
            return ['success' => false, 'event_id' => null, 'msg' => 'Request not found or not in approved state.'];
        }

        $pdo->beginTransaction();

        // Create live event
        $ins = $pdo->prepare("
            INSERT INTO events
              (title, description, event_date, end_date, location, max_attendees,
               organizer_id, org_id, department_id, requested_by,
               eligibility_type, allowed_department_id, allowed_course_id, allowed_year_level,
               banner_path, category, status, created_at)
            VALUES
              (?, ?, ?, ?, ?, ?,
               ?, ?, ?, ?,
               ?, ?, ?, ?,
               ?, ?, 'approved', NOW())
        ");
        $ins->execute([
            $req['title'],
            $req['description'],
            $req['event_date'],
            $req['end_date'] ?? null,
            $req['location'],
            $req['max_attendees'],
            $organizer_id,
            $req['org_id'],
            $req['department_id'],
            $req['officer_id'],
            $req['eligibility_type'],
            $req['allowed_department_id'],
            $req['allowed_course_id'],
            $req['allowed_year_level'],
            $req['banner_path'] ?? null,
            $req['category'] ?? 'General',
        ]);
        $new_event_id = (int)$pdo->lastInsertId();

        // Copy multi-course eligibility rows from event_request → event
        $jRows = $pdo->prepare("SELECT course_id FROM event_request_course_eligibility WHERE request_id = ?");
        $jRows->execute([$request_id]);
        $jInsert = $pdo->prepare("INSERT IGNORE INTO event_course_eligibility (event_id, course_id) VALUES (?, ?)");
        foreach ($jRows->fetchAll(PDO::FETCH_COLUMN) as $cid) {
            $jInsert->execute([$new_event_id, $cid]);
        }

        // Auto-assign the requesting staff to the new event
        $pdo->prepare("
            INSERT IGNORE INTO event_officer (event_id, officer_id, assigned_by)
            VALUES (?, ?, ?)
        ")->execute([$new_event_id, $req['officer_id'], $organizer_id]);

        // Mark request as auto-approved (admin_status = approved, auto_approved = 1)
        $pdo->prepare("
            UPDATE event_requests
            SET admin_status       = 'approved',
                admin_reviewed_at  = NOW(),
                auto_approved      = 1,
                converted_event_id = ?
            WHERE id = ?
        ")->execute([$new_event_id, $request_id]);

        // Notify requesting staff
        $notifMsg = "Your event request \"{$req['title']}\" was approved by the organizer and automatically went live!";
        $pdo->prepare("INSERT INTO notifications (user_id, message, type) VALUES (?, ?, 'event')")
            ->execute([$req['officer_id'], $notifMsg]);

        $pdo->commit();
        return ['success' => true, 'event_id' => $new_event_id, 'msg' => "Event \"{$req['title']}\" auto-approved and live (Event ID: {$new_event_id})."];

    } catch (PDOException $e) {
        $pdo->rollBack();
        return ['success' => false, 'event_id' => null, 'msg' => 'Database error: ' . $e->getMessage()];
    }
}

// ─────────────────────────────────────────────────────────────
// COUNTER HELPERS
// ─────────────────────────────────────────────────────────────

/**
 * Count pending event_requests for an organizer's department.
 */
function count_pending_requests_for_dept($pdo, $dept_id) {
    try {
        $s = $pdo->prepare("
            SELECT COUNT(*) FROM event_requests
            WHERE department_id = ? AND organizer_status = 'pending'
        ");
        $s->execute([(int)$dept_id]);
        return (int)$s->fetchColumn();
    } catch (PDOException $e) { return 0; }
}

/**
 * Count event_requests awaiting admin final approval.
 * v5: Only counts requests that are FLAGGED (requires_admin_review = 1).
 * Auto-approved ones never reach the admin queue.
 */
function count_pending_requests_for_admin($pdo) {
    try {
        $s = $pdo->query("
            SELECT COUNT(*) FROM event_requests
            WHERE organizer_status = 'approved'
              AND admin_status = 'pending'
              AND (auto_approved = 0 OR auto_approved IS NULL)
        ");
        return (int)$s->fetchColumn();
    } catch (PDOException $e) { return 0; }
}

/**
 * Count in-flight requests for a staff member.
 */
function count_inprogress_requests_for_staff($pdo, $officer_id) {
    try {
        $s = $pdo->prepare("
            SELECT COUNT(*) FROM event_requests
            WHERE officer_id = ?
              AND (organizer_status = 'pending'
                   OR (organizer_status = 'approved' AND admin_status = 'pending' AND auto_approved = 0))
        ");
        $s->execute([(int)$officer_id]);
        return (int)$s->fetchColumn();
    } catch (PDOException $e) { return 0; }
}

// ─────────────────────────────────────────────────────────────
// STAFF EVENT HELPERS (v5 — staff can be on multiple events)
// ─────────────────────────────────────────────────────────────

/**
 * Returns the primary active event for a staff member
 * (soonest upcoming or currently ongoing).
 */
function get_staff_event($pdo, $officer_id) {
    $stmt = $pdo->prepare("
        SELECT e.*, es.assigned_at,
               u.full_name AS assigned_by_name
        FROM   event_officer es
        JOIN   events e ON es.event_id = e.id
        LEFT JOIN users u ON es.assigned_by = u.id
        WHERE  es.officer_id = ?
          AND  e.status IN ('approved', 'ongoing')
          AND  DATE(e.event_date) >= CURDATE()
        ORDER BY e.event_date ASC
        LIMIT 1
    ");
    $stmt->execute([$officer_id]);
    return $stmt->fetch(PDO::FETCH_ASSOC);
}

/**
 * Returns ALL active/upcoming events assigned to a staff member.
 */
function get_staff_all_events($pdo, $officer_id) {
    $stmt = $pdo->prepare("
        SELECT e.*, es.assigned_at,
               u.full_name AS assigned_by_name,
               o.name AS org_name
        FROM   event_officer es
        JOIN   events e ON es.event_id = e.id
        LEFT JOIN users u ON es.assigned_by = u.id
        LEFT JOIN organizations o ON e.org_id = o.id
        WHERE  es.officer_id = ?
          AND  e.status IN ('approved', 'ongoing')
        ORDER BY e.event_date ASC
    ");
    $stmt->execute([$officer_id]);
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

// ─────────────────────────────────────────────────────────────
// MISC HELPERS
// ─────────────────────────────────────────────────────────────

function get_user($pdo, $user_id) {
    $stmt = $pdo->prepare("
        SELECT u.*, d.name AS department_name, d.code AS dept_code
        FROM   users u
        LEFT JOIN departments d ON u.department_id = d.id
        WHERE  u.id = ?
    ");
    $stmt->execute([$user_id]);
    return $stmt->fetch(PDO::FETCH_ASSOC);
}

function get_departments($pdo) {
    return $pdo->query("SELECT id, name FROM departments ORDER BY name ASC")
               ->fetchAll(PDO::FETCH_ASSOC);
}

// ─────────────────────────────────────────────────────────────
// AUTO EVENT STATUS — call this on any page that shows events
// Automatically sets:
//   approved  → ongoing   when NOW() >= event_date
//   ongoing   → completed when NOW() >= end_date  (or event_date + 2hrs fallback)
// ─────────────────────────────────────────────────────────────
function auto_update_event_statuses($pdo) {
    // approved → ongoing: event has started (current time >= event_date)
    $pdo->exec("
        UPDATE events
        SET    status = 'ongoing', updated_at = NOW()
        WHERE  status = 'approved'
          AND  event_date <= NOW()
    ");

    // ongoing → completed: event has ended
    // If end_date is set, use it. Otherwise fallback: event_date + 2 hours.
    $pdo->exec("
        UPDATE events
        SET    status = 'completed', updated_at = NOW()
        WHERE  status = 'ongoing'
          AND (
            (end_date IS NOT NULL AND end_date <= NOW())
            OR
            (end_date IS NULL AND DATE_ADD(event_date, INTERVAL 2 HOUR) <= NOW())
          )
    ");
}
