<?php
require_once '../config/config.php';
require_once __DIR__ . '/rewards_lib.php';
require_login();

if (get_user_type() === 'professional') {
    set_flash_message('info', 'Rewards are available for community members and supporters only.');
    redirect('index.php');
}

$user_id = (int)get_user_id();
$summary = ss_rewards_get_user_summary($user_id);
$badges = ss_rewards_get_badges_for_user($user_id);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Badges | Safe Space</title>
    <link rel="stylesheet" href="../assets/css/styles.css">
    <link rel="stylesheet" href="includes/dashboard-layout.css">
    <style>
        .badge-grid { display:grid; grid-template-columns: repeat(auto-fit, minmax(230px, 1fr)); gap:12px; }
        .badge-card { background:var(--bg-card); border:1px solid var(--border-soft); border-radius:14px; padding:14px; }
        .badge-card.locked { opacity:.65; }
        .title { font-weight:900; color:var(--text-primary); margin-bottom:6px; }
        .desc { color:var(--text-secondary); font-size:13px; }
        .meta { margin-top:10px; display:flex; justify-content:space-between; align-items:center; }
        .state { padding:5px 9px; border-radius:999px; font-size:12px; font-weight:800; }
        .earned { background: rgba(34,197,94,.16); color:#22c55e; }
        .locked-state { background: rgba(100,116,139,.16); color:#64748b; }
    </style>
</head>
<body>
<div class="dashboard-wrapper">
    <?php include 'includes/sidebar.php'; ?>
    <main class="main-content">
        <div class="top-bar">
            <h2 style="margin:0;font-size:18px;color:var(--text-primary);">Badges</h2>
            <a href="rewards_dashboard.php" style="text-decoration:none;color:var(--text-primary);font-weight:700;">← Back to Rewards</a>
        </div>

        <div class="content-area">
            <div style="margin-bottom:12px;color:var(--text-secondary);font-weight:700;">
                Total Points: <?php echo (int)($summary['total_points'] ?? 0); ?> • Monthly: <?php echo (int)($summary['monthly_points'] ?? 0); ?> • Tier: <?php echo htmlspecialchars((string)($summary['tier_status'] ?? 'Bronze')); ?>
            </div>

            <div class="badge-grid">
                <?php foreach ($badges as $badge): ?>
                    <div class="badge-card <?php echo !empty($badge['earned']) ? '' : 'locked'; ?>">
                        <div class="title">🏅 <?php echo htmlspecialchars((string)$badge['name']); ?></div>
                        <div class="desc"><?php echo htmlspecialchars((string)$badge['description']); ?></div>
                        <div class="meta">
                            <span style="font-weight:800;color:var(--text-primary);"><?php echo (int)$badge['points_required']; ?> pts</span>
                            <?php if (!empty($badge['earned'])): ?>
                                <span class="state earned">Earned</span>
                            <?php else: ?>
                                <span class="state locked-state">Locked</span>
                            <?php endif; ?>
                        </div>
                        <?php if (!empty($badge['earned_at'])): ?>
                            <div style="margin-top:8px;color:var(--text-secondary);font-size:12px;">Earned at: <?php echo htmlspecialchars((string)$badge['earned_at']); ?></div>
                        <?php endif; ?>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>
    </main>
</div>
</body>
</html>
