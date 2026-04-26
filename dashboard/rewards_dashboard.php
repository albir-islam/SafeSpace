<?php
require_once '../config/config.php';
require_once __DIR__ . '/rewards_lib.php';
require_login();

if (get_user_type() === 'professional') {
    set_flash_message('info', 'Rewards are available for community members and supporters only.');
    redirect('index.php');
}

$user_id = (int)get_user_id();
$flash = ['type' => '', 'message' => ''];

$daily = ss_rewards_grant_daily_checkin($user_id, 20);
if (($daily['success'] ?? false) && empty($daily['already_granted'])) {
    $flash = ['type' => 'success', 'message' => 'Daily check-in bonus +20 points awarded!'];
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['redeem_reward'])) {
    $reward_id = (int)($_POST['reward_id'] ?? 0);
    $redeem = ss_rewards_redeem_reward($user_id, $reward_id);
    if (($redeem['success'] ?? false)) {
        $flash = ['type' => 'success', 'message' => 'Reward redeemed successfully.'];
    } else {
        $flash = ['type' => 'error', 'message' => (string)($redeem['message'] ?? 'Reward redemption failed.')];
    }
}

$summary = ss_rewards_get_user_summary($user_id);
$history = ss_rewards_get_recent_ledger($user_id, 12);
$badges = ss_rewards_get_badges_for_user($user_id);
$rewards = ss_rewards_get_rewards_catalog(false);
$redemptions = ss_rewards_get_user_redemptions($user_id, 8);
$leaderboard_preview = ss_rewards_get_leaderboard('all', 'all', 5);
$thresholds = ss_rewards_tier_thresholds();

$earned_badges = array_values(array_filter($badges, static function ($b) {
    return !empty($b['earned']);
}));
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Rewards Dashboard | Safe Space</title>
    <link rel="stylesheet" href="../assets/css/styles.css">
    <link rel="stylesheet" href="includes/dashboard-layout.css">
    <style>
        .grid-cards { display:grid; grid-template-columns: repeat(auto-fit,minmax(180px,1fr)); gap:12px; margin-bottom:16px; }
        .card { background:var(--bg-card); border:1px solid var(--border-soft); border-radius:14px; padding:14px; }
        .k { color:var(--text-secondary); font-size:12px; text-transform:uppercase; letter-spacing:.04em; font-weight:700; }
        .v { color:var(--text-primary); font-size:1.35rem; font-weight:900; margin-top:4px; }
        .layout { display:grid; grid-template-columns: 1.2fr .8fr; gap:14px; }
        .stack { display:flex; flex-direction:column; gap:14px; }
        .badge-pill { display:inline-flex; align-items:center; gap:6px; background:rgba(127,175,163,.16); color:var(--text-primary); padding:7px 10px; border-radius:999px; font-weight:700; font-size:12px; margin:4px 6px 0 0; }
        .reward-row, .history-row, .lb-row, .redeem-row { display:flex; justify-content:space-between; gap:10px; padding:10px 0; border-bottom:1px solid var(--border-soft); }
        .reward-row:last-child, .history-row:last-child, .lb-row:last-child, .redeem-row:last-child { border-bottom:none; }
        .muted { color:var(--text-secondary); font-size:13px; }
        .btn { border:none; background:var(--accent-primary); color:white; border-radius:10px; padding:8px 12px; font-weight:700; cursor:pointer; }
        .inline-actions { display:flex; gap:8px; flex-wrap:wrap; }
        .link-btn { display:inline-flex; align-items:center; gap:6px; padding:8px 12px; border-radius:10px; text-decoration:none; color:var(--text-primary); border:1px solid var(--border-soft); }
        .alert { padding:10px 12px; border-radius:10px; margin-bottom:12px; font-weight:700; }
        .alert.success { background: rgba(34,197,94,.12); color:#22c55e; border:1px solid rgba(34,197,94,.35); }
        .alert.error { background: rgba(239,68,68,.12); color:#ef4444; border:1px solid rgba(239,68,68,.35); }
        @media (max-width: 980px) { .layout { grid-template-columns: 1fr; } }
    </style>
</head>
<body>
<div class="dashboard-wrapper">
    <?php include 'includes/sidebar.php'; ?>
    <main class="main-content">
        <div class="top-bar">
            <h2 style="margin:0;font-size:18px;color:var(--text-primary);">Rewards Dashboard</h2>
            <div class="inline-actions">
                <a class="link-btn" href="badges.php">Badges</a>
                <a class="link-btn" href="leaderboard.php">Leaderboards</a>
            </div>
        </div>

        <div class="content-area">
            <?php if ($flash['message'] !== ''): ?>
                <div class="alert <?php echo htmlspecialchars($flash['type']); ?>"><?php echo htmlspecialchars($flash['message']); ?></div>
            <?php endif; ?>

            <div class="grid-cards">
                <div class="card"><div class="k">Total Points</div><div class="v"><?php echo (int)($summary['total_points'] ?? 0); ?></div></div>
                <div class="card"><div class="k">Monthly Points</div><div class="v"><?php echo (int)($summary['monthly_points'] ?? 0); ?></div></div>
                <div class="card"><div class="k">Tier Status</div><div class="v"><?php echo htmlspecialchars((string)($summary['tier_status'] ?? 'Bronze')); ?></div></div>
                <div class="card"><div class="k">Earned Badges</div><div class="v"><?php echo count($earned_badges); ?></div></div>
            </div>

            <div class="layout">
                <div class="stack">
                    <div class="card">
                        <div class="k">Tier Rules</div>
                        <div class="muted" style="margin-top:8px;">Bronze: <?php echo (int)$thresholds['Bronze']; ?>+, Silver: <?php echo (int)$thresholds['Silver']; ?>+, Gold: <?php echo (int)$thresholds['Gold']; ?>+ monthly points.</div>
                    </div>

                    <div class="card">
                        <div class="k">Reward Redemption</div>
                        <?php if (empty($rewards)): ?>
                            <div class="muted" style="margin-top:8px;">No rewards available.</div>
                        <?php else: ?>
                            <?php foreach ($rewards as $r): ?>
                                <div class="reward-row">
                                    <div>
                                        <div style="font-weight:800;color:var(--text-primary);"><?php echo htmlspecialchars((string)$r['name']); ?></div>
                                        <div class="muted"><?php echo htmlspecialchars((string)$r['description']); ?></div>
                                    </div>
                                    <form method="POST" style="display:flex;align-items:center;gap:8px;">
                                        <span style="font-weight:800;color:var(--text-primary);"><?php echo (int)$r['points_cost']; ?> pts</span>
                                        <input type="hidden" name="reward_id" value="<?php echo (int)$r['reward_id']; ?>">
                                        <button type="submit" name="redeem_reward" class="btn">Redeem</button>
                                    </form>
                                </div>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </div>

                    <div class="card">
                        <div class="k">Recent Point Activity</div>
                        <?php if (empty($history)): ?>
                            <div class="muted" style="margin-top:8px;">No activity yet.</div>
                        <?php else: ?>
                            <?php foreach ($history as $h): ?>
                                <div class="history-row">
                                    <div>
                                        <div style="font-weight:700;color:var(--text-primary);"><?php echo htmlspecialchars((string)$h['action']); ?></div>
                                        <div class="muted"><?php echo htmlspecialchars((string)$h['timestamp']); ?></div>
                                    </div>
                                    <div style="font-weight:900;color:<?php echo ((int)$h['points'] >= 0) ? '#22c55e' : '#ef4444'; ?>;">
                                        <?php echo ((int)$h['points'] >= 0 ? '+' : '') . (int)$h['points']; ?>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </div>
                </div>

                <div class="stack">
                    <div class="card">
                        <div class="k">Earned Badges</div>
                        <?php if (empty($earned_badges)): ?>
                            <div class="muted" style="margin-top:8px;">No badges earned yet.</div>
                        <?php else: ?>
                            <div style="margin-top:6px;">
                                <?php foreach ($earned_badges as $b): ?>
                                    <span class="badge-pill">🏅 <?php echo htmlspecialchars((string)$b['name']); ?></span>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>
                    </div>

                    <div class="card">
                        <div class="k">Leaderboard Preview</div>
                        <?php if (empty($leaderboard_preview)): ?>
                            <div class="muted" style="margin-top:8px;">No leaderboard data yet.</div>
                        <?php else: ?>
                            <?php foreach ($leaderboard_preview as $row): ?>
                                <div class="lb-row">
                                    <div>
                                        <div style="font-weight:800;color:var(--text-primary);">#<?php echo (int)$row['rank']; ?> <?php echo htmlspecialchars((string)$row['display_name']); ?></div>
                                        <div class="muted"><?php echo htmlspecialchars((string)$row['user_type']); ?></div>
                                    </div>
                                    <div style="font-weight:900;color:var(--text-primary);"><?php echo (int)$row['points_total']; ?></div>
                                </div>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </div>

                    <div class="card">
                        <div class="k">Recent Redemptions</div>
                        <?php if (empty($redemptions)): ?>
                            <div class="muted" style="margin-top:8px;">No redemptions yet.</div>
                        <?php else: ?>
                            <?php foreach ($redemptions as $rr): ?>
                                <div class="redeem-row">
                                    <div>
                                        <div style="font-weight:700;color:var(--text-primary);"><?php echo htmlspecialchars((string)$rr['reward_name']); ?></div>
                                        <div class="muted"><?php echo htmlspecialchars((string)$rr['redeemed_at']); ?></div>
                                    </div>
                                    <div style="font-weight:900;color:#ef4444;">-<?php echo (int)$rr['points_spent']; ?></div>
                                </div>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
    </main>
</div>
</body>
</html>
