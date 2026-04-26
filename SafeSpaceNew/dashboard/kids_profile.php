<?php
require_once '../config/config.php';

ss_require_kids_mode();
ensure_kids_tables();

$db = Database::getInstance();
$conn = $db->getConnection();

$kids_account_id = ss_kids_account_id();
$child_id = ss_kids_active_child_id();

$kids = null;
$children = [];

$stmt = $conn->prepare("SELECT username, created_at FROM kids_accounts WHERE kids_account_id = ? LIMIT 1");
if ($stmt) {
    $stmt->bind_param('i', $kids_account_id);
    $stmt->execute();
    $kids = $stmt->get_result()->fetch_assoc();
    $stmt->close();
}

$cstmt = $conn->prepare("SELECT child_id, child_name, child_age FROM kids_children WHERE kids_account_id = ? ORDER BY child_id ASC");
if ($cstmt) {
    $cstmt->bind_param('i', $kids_account_id);
    $cstmt->execute();
    $children = $cstmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $cstmt->close();
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $new_child_id = (int)($_POST['active_child_id'] ?? 0);
    foreach ($children as $c) {
        if ((int)$c['child_id'] === $new_child_id) {
            $_SESSION['kids_child_id'] = $new_child_id;
            $child_id = $new_child_id;
            break;
        }
    }
}

$active_child = null;
foreach ($children as $c) {
    if ((int)$c['child_id'] === (int)$child_id) { $active_child = $c; break; }
}

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Kids Profile | Safe Space</title>
    <link rel="stylesheet" href="../assets/css/styles.css">
    <link rel="stylesheet" href="includes/dashboard-layout.css">
    <link rel="stylesheet" href="includes/kids-ui.css">
    <style>
        .card { background: var(--bg-card, #FFFDF5); border: 1px solid var(--border-soft, rgba(96,108,56,0.20)); border-radius: 16px; padding: 16px; box-shadow: 0 10px 30px rgba(40,54,24,.04); max-width: 860px; }
        select { width: 100%; padding: 12px 12px; border-radius: 10px; border: 1px solid var(--border-soft, rgba(96,108,56,0.20)); }
    </style>
</head>
<body class="kids-app-bg">
<div class="dashboard-wrapper">
    <?php include 'includes/sidebar.php'; ?>

    <main class="main-content">
        <div class="top-bar">
            <h2 style="margin:0; font-size: 18px; color: var(--shell-text, rgba(255,255,255,0.92));">Kids Profile</h2>
            <div class="top-bar-right"></div>
        </div>

        <div class="content-area">
            <div class="kids-page">
                <?php
                    $kids_intro_title = 'Kids Profile';
                    $kids_intro_subtitle = 'Switch to the right child so progress and scores stay correct.';
                    $kids_intro_badges = ['👧👦 Choose child', '🏆 Saves game progress', '😊 Mood logs'];
                    include __DIR__ . '/includes/kids_intro.php';
                ?>

                <div class="card">
                    <h3 style="margin-top:0;">Kids Account</h3>
                    <p style="margin: 6px 0; color: var(--text-secondary);">Username: <strong><?php echo htmlspecialchars($kids['username'] ?? ''); ?></strong></p>
                    <p style="margin: 6px 0; color: var(--text-secondary);">Created: <?php echo htmlspecialchars($kids['created_at'] ?? ''); ?></p>

                    <hr style="border:none; border-top:1px solid var(--border-soft, rgba(96,108,56,0.20)); margin: 14px 0;">

                    <h3 style="margin:0 0 8px;">Active Child</h3>
                    <form method="post">
                        <label style="font-weight:700; display:block; margin-bottom:6px;">Choose who is using Kids Section right now</label>
                        <select name="active_child_id" required>
                            <?php foreach ($children as $c): ?>
                                <option value="<?php echo (int)$c['child_id']; ?>" <?php echo ((int)$c['child_id'] === (int)$child_id) ? 'selected' : ''; ?>>
                                    <?php echo htmlspecialchars($c['child_name']); ?> (<?php echo (int)$c['child_age']; ?>)
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <button class="btn btn-primary" type="submit" style="margin-top: 12px;">Save</button>
                    </form>

                    <?php if ($active_child): ?>
                        <p style="margin-top: 14px;">Current: <strong><?php echo htmlspecialchars($active_child['child_name']); ?></strong></p>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </main>
</div>
</body>
</html>
