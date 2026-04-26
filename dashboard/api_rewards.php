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

function ss_rewards_read_json_body_api_rewards(): array {
    $raw = file_get_contents('php://input');
    if (!is_string($raw) || trim($raw) === '') {
        return [];
    }
    $decoded = json_decode($raw, true);
    return is_array($decoded) ? $decoded : [];
}

if ($method === 'GET') {
    $summary = ss_rewards_get_user_summary($userId);
    $catalog = ss_rewards_get_rewards_catalog(false);
    $redemptions = ss_rewards_get_user_redemptions($userId, 20);

    echo json_encode([
        'success' => true,
        'data' => [
            'summary' => $summary,
            'catalog' => $catalog,
            'redemptions' => $redemptions,
        ],
    ]);
    exit;
}

if ($method === 'POST') {
    $body = ss_rewards_read_json_body_api_rewards();
    $payload = !empty($body) ? $body : $_POST;

    $rewardId = (int)($payload['reward_id'] ?? 0);
    $result = ss_rewards_redeem_reward($userId, $rewardId);
    if (!($result['success'] ?? false)) {
        http_response_code(400);
    }
    echo json_encode($result);
    exit;
}

http_response_code(405);
echo json_encode(['success' => false, 'message' => 'Method not allowed.']);
