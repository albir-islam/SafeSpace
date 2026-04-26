<?php
// updated by shuvo (start)

require_once '../config/config.php';

header('Content-Type: application/json; charset=utf-8');

if (!is_admin_logged_in()) {
    http_response_code(401);
    echo json_encode(['ok' => false, 'error' => 'unauthorized']);
    exit;
}

if (!check_session_timeout()) {
    http_response_code(401);
    echo json_encode(['ok' => false, 'error' => 'session_expired']);
    exit;
}

$db = Database::getInstance();
$conn = $db->getConnection();

$hasPresence = false;
try {
    $t = $conn->query("SHOW TABLES LIKE 'user_presence'");
    $hasPresence = ($t && $t->num_rows > 0);
    if ($t) { $t->free(); }
} catch (Throwable $e) {
    $hasPresence = false;
}

if (!$hasPresence) {
    echo json_encode(['ok' => true, 'tracked' => false, 'count' => 0, 'users' => []]);
    exit;
}

$windowSeconds = 120; // active if pinged within last 2 minutes

$stmt = $conn->prepare(
    "SELECT u.user_id, u.username, u.full_name, u.user_type, u.is_active, up.last_activity\n     FROM user_presence up\n     JOIN users u ON u.user_id = up.user_id\n     WHERE up.last_activity >= (NOW() - INTERVAL ? SECOND)\n     ORDER BY up.last_activity DESC\n     LIMIT 200"
);
if (!$stmt) {
    http_response_code(500);
    echo json_encode(['ok' => false, 'error' => 'db_prepare_failed']);
    exit;
}
$stmt->bind_param('i', $windowSeconds);
$stmt->execute();
$res = $stmt->get_result();
$users = [];
while ($row = $res->fetch_assoc()) {
    $users[] = [
        'user_id' => (int)$row['user_id'],
        'name' => (string)($row['full_name'] ?: $row['username']),
        'role' => (string)$row['user_type'],
        'is_active_account' => (int)$row['is_active'] === 1,
        'last_activity' => (string)$row['last_activity'],
    ];
}
$stmt->close();

echo json_encode([
    'ok' => true,
    'tracked' => true,
    'count' => count($users),
    'users' => $users,
]);

// updated by shuvo (end)
