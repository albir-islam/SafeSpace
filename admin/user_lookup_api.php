<?php
// updated by shuvo starts

require_once '../config/config.php';
require_admin();
check_session_timeout();

header('Content-Type: application/json; charset=utf-8');

$db = Database::getInstance();
$conn = $db->getConnection();

function ss_normalize_user_category(?string $category): ?string {
    $category = strtolower(trim((string)$category));
    if ($category === '') { return null; }
    return in_array($category, ['patient', 'volunteer', 'professional'], true) ? $category : null;
}

$user_id = (int)($_GET['user_id'] ?? 0);
$email = trim((string)($_GET['email'] ?? ''));
$category = ss_normalize_user_category($_GET['category'] ?? null);

if ($user_id <= 0 && $email === '') {
    echo json_encode(['ok' => false, 'error' => 'missing_identifier']);
    exit;
}

try {
    if ($user_id > 0) {
        if ($category !== null) {
            $stmt = $conn->prepare('SELECT user_id, full_name, username, email, user_type FROM users WHERE user_id = ? AND user_type = ? LIMIT 1');
            $stmt->bind_param('is', $user_id, $category);
        } else {
            $stmt = $conn->prepare('SELECT user_id, full_name, username, email, user_type FROM users WHERE user_id = ? LIMIT 1');
            $stmt->bind_param('i', $user_id);
        }
    } else {
        if ($category !== null) {
            $stmt = $conn->prepare('SELECT user_id, full_name, username, email, user_type FROM users WHERE email = ? AND user_type = ? LIMIT 1');
            $stmt->bind_param('ss', $email, $category);
        } else {
            $stmt = $conn->prepare('SELECT user_id, full_name, username, email, user_type FROM users WHERE email = ? LIMIT 1');
            $stmt->bind_param('s', $email);
        }
    }

    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (empty($row)) {
        echo json_encode(['ok' => false, 'error' => 'not_found']);
        exit;
    }

    $display_name = trim((string)($row['full_name'] ?? ''));
    if ($display_name === '') {
        $display_name = (string)($row['username'] ?? '');
    }

    echo json_encode([
        'ok' => true,
        'user' => [
            'user_id' => (int)$row['user_id'],
            'name' => $display_name,
            'username' => (string)($row['username'] ?? ''),
            'email' => (string)($row['email'] ?? ''),
            'user_type' => (string)($row['user_type'] ?? ''),
        ],
    ]);
} catch (Throwable $e) {
    echo json_encode(['ok' => false, 'error' => 'server_error']);
}

// updated by shuvo ends
