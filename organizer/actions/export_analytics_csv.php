<?php
/**
 * Export Analytics CSV — Organizer
 * Exports full event analytics data for this organizer as a UTF-8 CSV.
 */
session_start();
require_once '../../config.php';
require_once '../../db_functions.php';
require_login('organizer');

$user_id = $_SESSION['user_id'];

// Fetch all non-deleted/rejected events for this organizer
$stmt = $pdo->prepare("
    SELECT id, title, event_date, max_attendees, status, location, category
    FROM events
    WHERE organizer_id = ?
      AND status NOT IN ('deleted','rejected')
    ORDER BY event_date DESC
");
$stmt->execute([$user_id]);
$eventsArr = $stmt->fetchAll(PDO::FETCH_ASSOC);

$rows = [];
foreach ($eventsArr as $e) {
    $eid = (int)$e['id'];
    $cap = max(1, (int)($e['max_attendees'] ?? 100));

    // Approved registrations (participants)
    $s = $pdo->prepare("SELECT COUNT(*) FROM registrations WHERE event_id = ? AND approval_status = 'approved'");
    $s->execute([$eid]);
    $participants = (int)$s->fetchColumn();

    // All registrations
    $s = $pdo->prepare("SELECT COUNT(*) FROM registrations WHERE event_id = ?");
    $s->execute([$eid]);
    $total_reg = (int)$s->fetchColumn();

    // Pending registrations
    $s = $pdo->prepare("SELECT COUNT(*) FROM registrations WHERE event_id = ? AND approval_status = 'pending'");
    $s->execute([$eid]);
    $pending_reg = (int)$s->fetchColumn();

    // Attended (timed in)
    $s = $pdo->prepare("SELECT COUNT(*) FROM attendance WHERE event_id = ? AND time_in IS NOT NULL");
    $s->execute([$eid]);
    $attended = (int)$s->fetchColumn();

    // Completed (timed in + timed out)
    $s = $pdo->prepare("SELECT COUNT(*) FROM attendance WHERE event_id = ? AND time_in IS NOT NULL AND time_out IS NOT NULL");
    $s->execute([$eid]);
    $completed = (int)$s->fetchColumn();

    $no_show      = max(0, $participants - $attended);
    $dropped_off  = max(0, $attended - $completed);
    $att_rate     = $participants > 0 ? round($attended    / $participants * 100, 1) : 0;
    $dropoff_rate = $attended     > 0 ? round($dropped_off / $attended     * 100, 1) : 0;
    $cap_fill     = $cap          > 0 ? round($participants / $cap          * 100, 1) : 0;
    $completion   = $attended     > 0 ? round($completed   / $attended     * 100, 1) : 0;

    $rows[] = [
        'Event Title'          => $e['title'],
        'Event Date'           => $e['event_date'] ? date('M j, Y', strtotime($e['event_date'])) : '—',
        'Status'               => ucfirst($e['status']),
        'Capacity'             => $cap,
        'Total Registrations'  => $total_reg,
        'Pending Registrations'=> $pending_reg,
        'Approved Participants'=> $participants,
        'Attended (Timed In)'  => $attended,
        'Completed (Timed Out)'=> $completed,
        'No-Shows'             => $no_show,
        'Drop-offs (Left Early)'=> $dropped_off,
        'Attendance Rate (%)'  => $att_rate,
        'Drop-off Rate (%)'    => $dropoff_rate,
        'Capacity Fill (%)'    => $cap_fill,
        'Completion Rate (%)'  => $completion,
    ];
}

$filename = 'event_analytics_' . date('Y-m-d') . '.csv';

header('Content-Type: text/csv; charset=utf-8');
header('Content-Disposition: attachment; filename="' . $filename . '"');
header('Cache-Control: no-cache, no-store, must-revalidate');
header('Pragma: no-cache');
header('Expires: 0');

$out = fopen('php://output', 'w');

// BOM for Excel UTF-8 compatibility
fputs($out, "\xEF\xBB\xBF");

if (!empty($rows)) {
    fputcsv($out, array_keys($rows[0]));
    foreach ($rows as $row) {
        fputcsv($out, array_values($row));
    }

    // Summary section
    fputcsv($out, []);
    fputcsv($out, ['=== SUMMARY ===']);
    fputcsv($out, ['Generated At', date('M j, Y g:i A')]);
    fputcsv($out, ['Total Events', count($rows)]);

    $sum_participants = array_sum(array_column($rows, 'Approved Participants'));
    $sum_attended     = array_sum(array_column($rows, 'Attended (Timed In)'));
    $sum_completed    = array_sum(array_column($rows, 'Completed (Timed Out)'));
    $sum_no_show      = array_sum(array_column($rows, 'No-Shows'));
    $overall_att      = $sum_participants > 0 ? round($sum_attended  / $sum_participants * 100, 1) : 0;
    $completed_events = count(array_filter($rows, fn($r) => strtolower($r['Status']) === 'completed'));

    fputcsv($out, ['Total Approved Participants', $sum_participants]);
    fputcsv($out, ['Total Attended',              $sum_attended]);
    fputcsv($out, ['Total Completed (Timed Out)', $sum_completed]);
    fputcsv($out, ['Total No-Shows',              $sum_no_show]);
    fputcsv($out, ['Overall Attendance Rate (%)', $overall_att]);
    fputcsv($out, ['Completed Events',            $completed_events]);
} else {
    fputcsv($out, ['No events found.']);
}

fclose($out);
exit;
