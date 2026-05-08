<?php
/**
 * admin/actions/admin_review_request.php (v5)
 *
 * Final admin approval or rejection for flagged event requests.
 * On APPROVE → creates live event + auto-assigns staff.
 * On REJECT  → notifies both staff and organizer.
 */
session_start();
require_once '../../config.php';
require_once '../../db_functions.php';
require_once '../../audit_helper.php';
require_login('admin');

$admin_id   = (int)$_SESSION['user_id'];
$request_id = (int)($_POST['request_id'] ?? 0);
$decision   = trim($_POST['decision'] ?? '');
$note       = trim($_POST['note'] ?? '');

if (!$request_id || !in_array($decision, ['approve', 'reject'])) {
    $_SESSION['flash'] = ['type' => 'error', 'msg' => 'Invalid request.'];
    header('Location: ../all_requests.php'); exit;
}

if ($decision === 'reject' && $note === '') {
    $_SESSION['flash'] = ['type' => 'error', 'msg' => 'A rejection reason is required.'];
    header('Location: ../all_requests.php'); exit;
}

// Fetch the request — must be organizer-approved, admin-pending, not auto-approved
try {
    $stmt = $pdo->prepare("
        SELECT er.*, o.name AS org_name
        FROM event_requests er
        LEFT JOIN organizations o ON er.org_id = o.id
        WHERE er.id = ?
          AND er.organizer_status = 'approved'
          AND er.admin_status     = 'pending'
          AND (er.auto_approved   = 0 OR er.auto_approved IS NULL)
    ");
    $stmt->execute([$request_id]);
    $req = $stmt->fetch(PDO::FETCH_ASSOC);
} catch (PDOException $e) { $req = null; }

if (!$req) {
    $_SESSION['flash'] = ['type' => 'error', 'msg' => 'Request not found or already processed.'];
    header('Location: ../all_requests.php'); exit;
}

// ── REJECT ────────────────────────────────────────────────────
if ($decision === 'reject') {
    try {
        $pdo->prepare("
            UPDATE event_requests
            SET admin_status      = 'rejected',
                admin_note        = ?,
                admin_reviewed_at = NOW()
            WHERE id = ?
        ")->execute([$note, $request_id]);

        // Notify staff
        $msgStaff = "Your event request \"{$req['title']}\" was reviewed by admin and rejected. Reason: {$note}";
        $pdo->prepare("INSERT INTO notifications (user_id, message, type) VALUES (?, ?, 'event')")
            ->execute([$req['officer_id'], $msgStaff]);

        // Notify organizer
        if ($req['organizer_id']) {
            $msgOrg = "Event request \"{$req['title']}\" (which you approved) was rejected by admin. Reason: {$note}";
            $pdo->prepare("INSERT INTO notifications (user_id, message, type) VALUES (?, ?, 'event')")
                ->execute([$req['organizer_id'], $msgOrg]);
        }

        audit_log($pdo, $admin_id, 'event_request.admin_rejected',
            'event_request', $request_id, $req['title'],
            "Staff: {$req['officer_id']} | Reason: {$note}");

        $_SESSION['flash'] = ['type' => 'success', 'msg' => "Request \"{$req['title']}\" rejected. Staff and organizer notified."];

    } catch (PDOException $e) {
        $_SESSION['flash'] = ['type' => 'error', 'msg' => 'Failed to reject request. Please try again.'];
    }

    header('Location: ../all_requests.php'); exit;
}

// ── APPROVE — convert to live event ──────────────────────────
try {
    $pdo->beginTransaction();

    // Create the live event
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
        $req['organizer_id'],           // organizer who approved the request
        $req['org_id'],
        $req['department_id'],
        $req['officer_id'],               // track who originally proposed
        $req['eligibility_type'],
        $req['allowed_department_id'],
        $req['allowed_course_id'],
        $req['allowed_year_level'],
        $req['banner_path'] ?? null,
        $req['category'] ?? 'General',
    ]);
    $new_event_id = (int)$pdo->lastInsertId();

    // Auto-assign requesting staff to the event
    $pdo->prepare("
        INSERT IGNORE INTO event_officer (event_id, officer_id, assigned_by)
        VALUES (?, ?, ?)
    ")->execute([$new_event_id, $req['officer_id'], $admin_id]);

    // Copy multi-course eligibility rows from event_request → event
    $jRows = $pdo->prepare("SELECT course_id FROM event_request_course_eligibility WHERE request_id = ?");
    $jRows->execute([$request_id]);
    $jInsert = $pdo->prepare("INSERT IGNORE INTO event_course_eligibility (event_id, course_id) VALUES (?, ?)");
    foreach ($jRows->fetchAll(PDO::FETCH_COLUMN) as $cid) {
        $jInsert->execute([$new_event_id, $cid]);
    }

    // Mark request as admin-approved and converted
    $pdo->prepare("
        UPDATE event_requests
        SET admin_status      = 'approved',
            admin_note        = ?,
            admin_reviewed_at = NOW(),
            auto_approved     = 0,
            converted_event_id = ?
        WHERE id = ?
    ")->execute([$note ?: null, $new_event_id, $request_id]);

    // Notify staff
    $msgStaff = "🎉 Your event request \"{$req['title']}\" has been fully approved by admin and is now live! You have been assigned as staff for this event.";
    $pdo->prepare("INSERT INTO notifications (user_id, message, type) VALUES (?, ?, 'event')")
        ->execute([$req['officer_id'], $msgStaff]);

    // Notify organizer
    if ($req['organizer_id']) {
        $msgOrg = "Event request \"{$req['title']}\" (which you approved) has been approved by admin and is now live (Event ID: {$new_event_id}).";
        $pdo->prepare("INSERT INTO notifications (user_id, message, type) VALUES (?, ?, 'event')")
            ->execute([$req['organizer_id'], $msgOrg]);
    }

    $pdo->commit();

    audit_log($pdo, $admin_id, 'event_request.admin_approved',
        'event_request', $request_id, $req['title'],
        "Created Event ID: {$new_event_id} | Staff: {$req['officer_id']}");

    $_SESSION['flash'] = [
        'type' => 'success',
        'msg'  => "✅ Event \"{$req['title']}\" is now live (Event #{$new_event_id}). Staff has been notified and assigned."
    ];

} catch (PDOException $e) {
    $pdo->rollBack();
    $_SESSION['flash'] = ['type' => 'error', 'msg' => 'Failed to create event. Please try again.'];
}

header('Location: ../all_requests.php'); exit;
