<?php
// ─────────────────────────────────────────────────────────────
// audit_helper.php — centralised audit + login logging
// Include ONCE per request (guard is built-in).
// ─────────────────────────────────────────────────────────────
if (defined('AUDIT_HELPER_LOADED')) return;
define('AUDIT_HELPER_LOADED', true);

/**
 * Write one row to audit_logs.
 *
 * @param PDO    $pdo
 * @param int|null $actor_id   Logged-in user id (or null for system)
 * @param string   $action     Dot-namespaced verb: 'event.delete', 'user.suspend' …
 * @param string|null $target_type  'event' | 'user' | 'announcement' | …
 * @param int|null    $target_id
 * @param string|null $target_label Human-readable snapshot (title, name, …)
 * @param string|null $detail    Free text or JSON for extra context
 */
function audit_log(
    PDO $pdo,
    ?int $actor_id,
    string $action,
    ?string $target_type = null,
    ?int $target_id      = null,
    ?string $target_label = null,
    ?string $detail       = null
): void {
    // Resolve actor name (snapshot so it survives deletion)
    $actor_name = null;
    if ($actor_id) {
        $s = $pdo->prepare("SELECT full_name FROM users WHERE id = ?");
        $s->execute([$actor_id]);
        $actor_name = $s->fetchColumn() ?: ('User #' . $actor_id);
    }

    $ip = $_SERVER['REMOTE_ADDR'] ?? null;

    $pdo->prepare("
        INSERT INTO audit_logs
              (actor_id, actor_name, action, target_type, target_id, target_label, detail, ip_address)
        VALUES (?,        ?,          ?,      ?,           ?,         ?,            ?,      ?)
    ")->execute([$actor_id, $actor_name, $action, $target_type, $target_id, $target_label, $detail, $ip]);
}

/**
 * Record a login attempt (success or failure).
 *
 * @param PDO    $pdo
 * @param int    $user_id
 * @param string $status   'success' | 'failed'
 */
function log_login(PDO $pdo, int $user_id, string $status = 'success'): void {
    $ip = $_SERVER['REMOTE_ADDR'] ?? null;
    $ua = $_SERVER['HTTP_USER_AGENT'] ?? null;
    $pdo->prepare("
        INSERT INTO login_history (user_id, ip_address, user_agent, status)
        VALUES (?, ?, ?, ?)
    ")->execute([$user_id, $ip, $ua, $status]);
}
