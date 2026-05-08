<?php
/**
 * officer/actions/review_event_request.php (v5)
 *
 * Organizer approves or rejects a pending event request.
 *
 * ON APPROVE — Smart auto-approve engine runs:
 *   PASS → event is created immediately, no admin needed.
 *   FAIL → request is flagged and forwarded to admin queue.
 *
 * ON REJECT → officer is notified, request is closed.
 */
session_start();
require_once '../../config.php';
require_once '../../db_functions.php';
require_once '../../audit_helper.php';
require_login('organizer');

$organizer_id = (int)$_SESSION['user_id'];
$request_id   = (int)($_POST['request_id'] ?? 0);
$decision     = trim($_POST['decision'] ?? '');
$note         = trim($_POST['note'] ?? '');

if (!$request_id || !in_array($decision, ['approve', 'reject'])) {
    $_SESSION['flash'] = ['type' => 'error', 'msg' => 'Invalid request.'];
    header('Location: ../event_requests.php'); exit;
}

if ($decision === 'reject' && $note === '') {
    $_SESSION['flash'] = ['type' => 'error', 'msg' => 'A rejection reason is required.'];
    header('Location: ../event_requests.php'); exit;
}

// Fetch organizer's department
try {
    $os = $pdo->prepare("SELECT department_id FROM users WHERE id = ?");
    $os->execute([$organizer_id]);
    $orgRow  = $os->fetch(PDO::FETCH_ASSOC);
    $dept_id = (int)($orgRow['department_id'] ?? 0);
} catch (PDOException $e) {
    $_SESSION['flash'] = ['type' => 'error', 'msg' => 'Database error.'];
    header('Location: ../event_requests.php'); exit;
}

if (!$dept_id) {
    $_SESSION['flash'] = ['type' => 'error', 'msg' => 'Your account is not linked to a department. Contact admin.'];
    header('Location: ../event_requests.php'); exit;
}

// Verify request belongs to this organizer's department and is still pending
try {
    $check = $pdo->prepare("
        SELECT er.*, o.name AS org_name
        FROM event_requests er
        LEFT JOIN organizations o ON er.org_id = o.id
        WHERE er.id = ? AND er.department_id = ? AND er.organizer_status = 'pending'
    ");
    $check->execute([$request_id, $dept_id]);
    $req = $check->fetch(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    $req = null;
}

if (!$req) {
    $_SESSION['flash'] = ['type' => 'error', 'msg' => 'Request not found or already reviewed.'];
    header('Location: ../event_requests.php'); exit;
}

// ── REJECT ────────────────────────────────────────────────────
if ($decision === 'reject') {
    try {
        $pdo->prepare("
            UPDATE event_requests
            SET organizer_status      = 'rejected',
                organizer_note        = ?,
                organizer_id          = ?,
                organizer_reviewed_at = NOW()
            WHERE id = ?
        ")->execute([$note, $organizer_id, $request_id]);

        // Notify officer
        $notifMsg = "Your event request \"{$req['title']}\" was rejected by the organizer. Reason: {$note}";
        $pdo->prepare("INSERT INTO notifications (user_id, message, type) VALUES (?, ?, 'event')")
            ->execute([$req['officer_id'], $notifMsg]);

        audit_log($pdo, $organizer_id, 'event_request.organizer_rejected',
            'event_request', $request_id, $req['title'],
            "officer ID: {$req['officer_id']} | Reason: {$note}");

        $_SESSION['flash'] = ['type' => 'success', 'msg' => "Request \"{$req['title']}\" rejected. officer has been notified."];

    } catch (PDOException $e) {
        $_SESSION['flash'] = ['type' => 'error', 'msg' => 'Failed to reject request. Please try again.'];
    }

    header('Location: ../event_requests.php'); exit;
}

// ── APPROVE — mark organizer_status first ────────────────────
try {
    $pdo->prepare("
        UPDATE event_requests
        SET organizer_status      = 'approved',
            organizer_note        = ?,
            organizer_id          = ?,
            organizer_reviewed_at = NOW()
        WHERE id = ?
    ")->execute([$note ?: null, $organizer_id, $request_id]);
} catch (PDOException $e) {
    $_SESSION['flash'] = ['type' => 'error', 'msg' => 'Failed to approve request. Please try again.'];
    header('Location: ../event_requests.php'); exit;
}

// ── RUN AUTO-APPROVE ENGINE ───────────────────────────────────
$autoResult = evaluate_auto_approve($pdo, $req);

if ($autoResult['auto_approve']) {
    // ── AUTO-APPROVE PATH: create event now, skip admin ──────
    $convertResult = auto_convert_request($pdo, $request_id, $organizer_id);

    if ($convertResult['success']) {
        audit_log($pdo, $organizer_id, 'event_request.auto_approved',
            'event_request', $request_id, $req['title'],
            "Auto-approved → Event ID: {$convertResult['event_id']}");

        $_SESSION['flash'] = [
            'type' => 'success',
            'msg'  => "✅ Request \"{$req['title']}\" approved and automatically went live (Event #{$convertResult['event_id']}). No admin review needed."
        ];
    } else {
        // Auto-convert failed — fall back to manual admin review
        $pdo->prepare("
            UPDATE event_requests
            SET requires_admin_review = 1,
                flag_reason = ?
            WHERE id = ?
        ")->execute(['Auto-convert failed: ' . $convertResult['msg'], $request_id]);

        _notify_admins($pdo, $req, 'Approval fallback — auto-convert failed. Manual review needed.');

        $_SESSION['flash'] = [
            'type' => 'success',
            'msg'  => "Request \"{$req['title']}\" approved and forwarded to admin (auto-convert failed — admin will handle it)."
        ];
    }

} else {
    // ── FLAGGED PATH: forward to admin queue ──────────────────
    $pdo->prepare("
        UPDATE event_requests
        SET requires_admin_review = 1,
            flag_reason = ?
        WHERE id = ?
    ")->execute([$autoResult['flag_reason'], $request_id]);

    _notify_admins($pdo, $req, $autoResult['flag_reason']);

    // Also notify officer that request was approved and forwarded
    $crossDeptMsg = (strpos($autoResult['flag_reason'], 'department') !== false || strpos($autoResult['flag_reason'], 'university-wide') !== false)
        ? ' This event targets students outside your department and requires admin approval.'
        : '';
    $notifMsg = "Your event request \"{$req['title']}\" was approved by the organizer and is waiting for final admin review.{$crossDeptMsg}" .
                ($note ? " Organizer note: {$note}" : '');
    $pdo->prepare("INSERT INTO notifications (user_id, message, type) VALUES (?, ?, 'event')")
        ->execute([$req['officer_id'], $notifMsg]);

    audit_log($pdo, $organizer_id, 'event_request.organizer_approved_flagged',
        'event_request', $request_id, $req['title'],
        "Flagged for admin: {$autoResult['flag_reason']}");

    $_SESSION['flash'] = [
        'type' => 'success',
        'msg'  => "Request \"{$req['title']}\" approved and forwarded to admin for final review. Reason flagged: {$autoResult['flag_reason']}"
    ];
}

header('Location: ../event_requests.php'); exit;

// ─────────────────────────────────────────────────────────────
function _notify_admins(PDO $pdo, array $req, string $reason): void {
    try {
        $adminIds = $pdo->query("SELECT id FROM users WHERE role = 'admin'")->fetchAll(PDO::FETCH_COLUMN);
        $msg      = "Event request \"{$req['title']}\" needs your review. Reason: {$reason}";
        $notif    = $pdo->prepare("INSERT INTO notifications (user_id, message, type) VALUES (?, ?, 'event_request')");
        foreach ($adminIds as $aid) {
            $notif->execute([$aid, $msg]);
        }
    } catch (PDOException $e) { /* non-fatal */ }
}
