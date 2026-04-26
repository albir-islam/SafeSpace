<?php
// updated by shuvo (start)

require_once '../config/config.php';

header('Content-Type: application/json; charset=utf-8');

if (!is_logged_in()) {
    http_response_code(401);
    echo json_encode(['ok' => false, 'error' => 'unauthorized']);
    exit;
}

$user_id = (int)get_user_id();
$session_id = session_id();

// Best-effort path capture
$path = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Support both form POST and JSON
    $raw = file_get_contents('php://input');
    if ($raw) {
        $decoded = json_decode($raw, true);
        if (is_array($decoded) && isset($decoded['path'])) {
            $path = (string)$decoded['path'];
        }
    }
    if ($path === '' && isset($_POST['path'])) {
        $path = (string)$_POST['path'];
    }
}
if ($path === '') {
    $path = (string)($_SERVER['REQUEST_URI'] ?? '');
}
if (strlen($path) > 255) {
    $path = substr($path, 0, 255);
}

$ip = (string)($_SERVER['REMOTE_ADDR'] ?? '');
$ua = (string)($_SERVER['HTTP_USER_AGENT'] ?? '');
if (strlen($ua) > 255) {
    $ua = substr($ua, 0, 255);
}

$db = Database::getInstance();
$conn = $db->getConnection();

// Ensure presence table exists (fail gracefully if schema not migrated yet)
$hasPresence = false;
try {
    $t = $conn->query("SHOW TABLES LIKE 'user_presence'");
    $hasPresence = ($t && $t->num_rows > 0);
    if ($t) { $t->free(); }
} catch (Throwable $e) {
    $hasPresence = false;
}

if ($hasPresence && $user_id > 0 && $session_id !== '') {
    try {
        $stmt = $conn->prepare(
            "INSERT INTO user_presence (user_id, session_id, first_seen, last_activity, last_path, ip_address, user_agent)\n             VALUES (?, ?, NOW(), NOW(), ?, ?, ?)\n             ON DUPLICATE KEY UPDATE user_id = VALUES(user_id), last_activity = NOW(), last_path = VALUES(last_path), ip_address = VALUES(ip_address), user_agent = VALUES(user_agent)"
        );
        if ($stmt) {
            $stmt->bind_param('issss', $user_id, $session_id, $path, $ip, $ua);
            $stmt->execute();
            $stmt->close();
        }

        // Opportunistic cleanup (about 1% of pings)
        if (mt_rand(1, 100) === 1) {
            $conn->query("DELETE FROM user_presence WHERE last_activity < (NOW() - INTERVAL 1 DAY)");
        }
    } catch (Throwable $e) {
        // Swallow; presence tracking must never break the UX.
    }
}

echo json_encode([
    'ok' => true,
    'tracked' => $hasPresence,
    'server_time' => gmdate('c'),
]);

// updated by shuvo (end)
