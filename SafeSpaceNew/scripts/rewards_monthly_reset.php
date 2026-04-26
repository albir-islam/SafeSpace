<?php
/**
 * Rewards monthly reset job
 * - Resets user_profiles.monthly_points to 0
 * - Resets user_profiles.tier_status to Bronze
 * - Does not modify lifetime points in points_ledger
 *
 * Usage (CLI):
 *   php scripts/rewards_monthly_reset.php
 *
 * Optional web trigger (protected):
 *   /scripts/rewards_monthly_reset.php?token=YOUR_TOKEN
 *   where YOUR_TOKEN == SAFESPACE_REWARDS_CRON_TOKEN env variable
 */

require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../dashboard/rewards_lib.php';

$isCli = (PHP_SAPI === 'cli');
if (!$isCli) {
    $token = (string)($_GET['token'] ?? '');
    $expected = (string)ss_env('SAFESPACE_REWARDS_CRON_TOKEN', '');

    if ($expected === '' || !hash_equals($expected, $token)) {
        http_response_code(403);
        header('Content-Type: application/json');
        echo json_encode(['success' => false, 'message' => 'Forbidden']);
        exit;
    }
}

$result = ss_rewards_monthly_reset();

if ($isCli) {
    if (!($result['success'] ?? false)) {
        fwrite(STDERR, "Rewards monthly reset failed: " . ($result['message'] ?? 'Unknown error') . PHP_EOL);
        exit(1);
    }
    fwrite(STDOUT, "Rewards monthly reset complete. Updated profiles: " . (int)($result['affected_profiles'] ?? 0) . PHP_EOL);
    exit(0);
}

header('Content-Type: application/json');
echo json_encode($result);
