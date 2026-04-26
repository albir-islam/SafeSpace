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

if (strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'Method not allowed.']);
    exit;
}

$userId = (int)get_user_id();
$badges = ss_rewards_get_badges_for_user($userId);
$summary = ss_rewards_get_user_summary($userId);

$earned = array_values(array_filter($badges, static function ($b) {
    return !empty($b['earned']);
}));

$locked = array_values(array_filter($badges, static function ($b) {
    return empty($b['earned']);
}));

echo json_encode([
    'success' => true,
    'data' => [
        'summary' => $summary,
        'earned_count' => count($earned),
        'locked_count' => count($locked),
        'badges' => $badges,
    ],
]);
