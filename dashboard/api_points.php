<?php
require_once '../config/config.php';
require_once __DIR__ . '/rewards_lib.php';

header('Content-Type: application/json');

if (!is_logged_in()) {
    http_response_code(401);
    echo json_encode(['success' => false, 'message' => 'Authentication required.']);
    exit;
}

if (get_user_type() === 'professional') {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Rewards are disabled for professional accounts.']);
    exit;
}

$userId = (int)get_user_id();
$method = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');

function ss_rewards_read_json_body(): array {
    $raw = file_get_contents('php://input');
    if (!is_string($raw) || trim($raw) === '') {
        return [];
    }
    $decoded = json_decode($raw, true);
    return is_array($decoded) ? $decoded : [];
}

if ($method === 'GET') {
    $summary = ss_rewards_get_user_summary($userId);
    $history = ss_rewards_get_recent_ledger($userId, 25);

    echo json_encode([
        'success' => true,
        'data' => [
            'summary' => $summary,
            'history' => $history,
            'tier_thresholds' => ss_rewards_tier_thresholds(),
        ],
    ]);
    exit;
}

if ($method === 'POST') {
    $body = ss_rewards_read_json_body();
    $payload = !empty($body) ? $body : $_POST;

    $action = trim((string)($payload['action'] ?? 'manual_award'));
    $points = (int)($payload['points'] ?? 0);
    $metadata = [];
    if (isset($payload['metadata']) && is_array($payload['metadata'])) {
        $metadata = $payload['metadata'];
    }

    $result = ss_rewards_apply_points($userId, $action, $points, $metadata);
    if (!($result['success'] ?? false)) {
        http_response_code(400);
    }

    echo json_encode($result);
    exit;
}

http_response_code(405);
echo json_encode(['success' => false, 'message' => 'Method not allowed.']);
