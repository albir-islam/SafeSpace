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

$period = strtolower(trim((string)($_GET['period'] ?? 'all')));
$category = strtolower(trim((string)($_GET['category'] ?? 'all')));
$limit = (int)($_GET['limit'] ?? 20);

$allowedPeriods = ['daily', 'weekly', 'monthly', 'all'];
$allowedCategories = ['all', 'members', 'supporters', 'professionals'];

if (!in_array($period, $allowedPeriods, true)) {
    $period = 'all';
}
if (!in_array($category, $allowedCategories, true)) {
    $category = 'all';
}

$rows = ss_rewards_get_leaderboard($period, $category, $limit);

echo json_encode([
    'success' => true,
    'data' => [
        'period' => $period,
        'category' => $category,
        'limit' => max(1, min(100, $limit)),
        'rows' => $rows,
        'generated_at' => gmdate('Y-m-d H:i:s'),
    ],
]);
