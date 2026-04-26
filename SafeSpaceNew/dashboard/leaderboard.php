<?php
require_once '../config/config.php';
require_once __DIR__ . '/rewards_lib.php';
require_login();

if (get_user_type() === 'professional') {
    set_flash_message('info', 'Rewards are available for community members and supporters only.');
    redirect('index.php');
}

$period = strtolower(trim((string)($_GET['period'] ?? 'all')));
$category = strtolower(trim((string)($_GET['category'] ?? 'all')));
$allowedPeriods = ['daily', 'weekly', 'monthly', 'all'];
$allowedCategories = ['all', 'members', 'supporters', 'professionals'];

if (!in_array($period, $allowedPeriods, true)) { $period = 'all'; }
if (!in_array($category, $allowedCategories, true)) { $category = 'all'; }

$rows = ss_rewards_get_leaderboard($period, $category, 50);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Leaderboards | Safe Space</title>
    <link rel="stylesheet" href="../assets/css/styles.css">
    <link rel="stylesheet" href="includes/dashboard-layout.css">
    <style>
        .filters { display:flex; gap:10px; flex-wrap:wrap; margin-bottom:12px; }
        .filters select { padding:8px 10px; border-radius:10px; border:1px solid var(--border-soft); background:var(--bg-card); color:var(--text-primary); }
        .btn { border:none; background:var(--accent-primary); color:white; border-radius:10px; padding:8px 12px; font-weight:700; cursor:pointer; }
        .table-wrap { background:var(--bg-card); border:1px solid var(--border-soft); border-radius:14px; overflow:hidden; }
        table { width:100%; border-collapse:collapse; }
        th, td { padding:11px 12px; border-bottom:1px solid var(--border-soft); text-align:left; }
        th { color:var(--text-secondary); font-size:12px; text-transform:uppercase; letter-spacing:.04em; }
        td { color:var(--text-primary); font-weight:600; }
        tr:last-child td { border-bottom:none; }
    </style>
</head>
<body>
<div class="dashboard-wrapper">
    <?php include 'includes/sidebar.php'; ?>
    <main class="main-content">
        <div class="top-bar">
            <h2 style="margin:0;font-size:18px;color:var(--text-primary);">Leaderboards</h2>
            <a href="rewards_dashboard.php" style="text-decoration:none;color:var(--text-primary);font-weight:700;">← Back to Rewards</a>
        </div>

        <div class="content-area">
            <form method="GET" class="filters">
                <select name="period">
                    <option value="daily" <?php echo $period==='daily'?'selected':''; ?>>Daily</option>
                    <option value="weekly" <?php echo $period==='weekly'?'selected':''; ?>>Weekly</option>
                    <option value="monthly" <?php echo $period==='monthly'?'selected':''; ?>>Monthly</option>
                    <option value="all" <?php echo $period==='all'?'selected':''; ?>>All-time</option>
                </select>
                <select name="category">
                    <option value="all" <?php echo $category==='all'?'selected':''; ?>>All</option>
                    <option value="members" <?php echo $category==='members'?'selected':''; ?>>Members</option>
                    <option value="supporters" <?php echo $category==='supporters'?'selected':''; ?>>Supporters</option>
                    <option value="professionals" <?php echo $category==='professionals'?'selected':''; ?>>Professionals</option>
                </select>
                <button type="submit" class="btn">Apply</button>
            </form>

            <div class="table-wrap">
                <table>
                    <thead>
                        <tr>
                            <th>Rank</th>
                            <th>User</th>
                            <th>Category</th>
                            <th>Points</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($rows)): ?>
                            <tr><td colspan="4" style="color:var(--text-secondary);">No data for this filter yet.</td></tr>
                        <?php else: ?>
                            <?php foreach ($rows as $row): ?>
                                <tr>
                                    <td>#<?php echo (int)$row['rank']; ?></td>
                                    <td><?php echo htmlspecialchars((string)$row['display_name']); ?></td>
                                    <td><?php echo htmlspecialchars((string)$row['user_type']); ?></td>
                                    <td><?php echo (int)$row['points_total']; ?></td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </main>
</div>
</body>
</html>
