<?php
require_once '../config/config.php';

ss_require_parent_login();
ensure_kids_tables();
seed_kids_demo_data_if_empty();

if (ss_is_kids_mode()) {
    redirect('kids_index.php');
}

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = trim((string)($_POST['username'] ?? ''));
    $password = (string)($_POST['password'] ?? '');

    if ($username === '' || $password === '') {
        $error = 'Please enter your Kids Section username and password.';
    } else {
        $parent_user_id = (int)get_user_id();
        $db = Database::getInstance();
        $conn = $db->getConnection();

        $stmt = $conn->prepare("SELECT kids_account_id, password_hash FROM kids_accounts WHERE username = ? AND parent_user_id = ? LIMIT 1");
        if ($stmt) {
            $stmt->bind_param('si', $username, $parent_user_id);
            $stmt->execute();
            $row = $stmt->get_result()->fetch_assoc();
            $stmt->close();

            if ($row && verify_password($password, $row['password_hash'])) {
                $_SESSION['kids_mode'] = true;
                $_SESSION['kids_account_id'] = (int)$row['kids_account_id'];
                $_SESSION['kids_parent_user_id'] = $parent_user_id;
                $_SESSION['kids_auth_ok'] = true;
                $_SESSION['kids_last_account_id'] = (int)$row['kids_account_id'];

                // Default active child
                $cid = 0;
                $cstmt = $conn->prepare("SELECT child_id FROM kids_children WHERE kids_account_id = ? ORDER BY child_id ASC LIMIT 1");
                if ($cstmt) {
                    $kid = (int)$row['kids_account_id'];
                    $cstmt->bind_param('i', $kid);
                    $cstmt->execute();
                    $cid = (int)($cstmt->get_result()->fetch_assoc()['child_id'] ?? 0);
                    $cstmt->close();
                }
                $_SESSION['kids_child_id'] = $cid;
                $_SESSION['kids_last_child_id'] = $cid;

                $ustmt = $conn->prepare("UPDATE kids_accounts SET last_login = NOW() WHERE kids_account_id = ?");
                if ($ustmt) {
                    $kid = (int)$row['kids_account_id'];
                    $ustmt->bind_param('i', $kid);
                    @$ustmt->execute();
                    $ustmt->close();
                }

                redirect('kids_index.php');
            } else {
                $error = 'Invalid Kids Section credentials.';
            }
        } else {
            $error = 'Database error. Please try again.';
        }
    }
}

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Kids Section Login | Safe Space</title>
    <link rel="stylesheet" href="../assets/css/styles.css">
    <link rel="stylesheet" href="includes/kids-ui.css">
    <style>
        .auth-wrap { min-height: 100vh; display: flex; align-items: center; justify-content: center; padding: 24px; }
        .auth-card { width: 100%; max-width: 520px; background: var(--bg-card); border: 1px solid var(--border-soft); border-radius: 16px; padding: 22px; box-shadow: var(--shadow-lg); }
        .auth-title { margin: 0 0 6px; font-size: 22px; color: var(--text-primary); }
        .auth-sub { margin: 0 0 16px; color: var(--text-secondary); }
        .field { margin: 12px 0; }
        .field label { display:block; font-weight: 600; margin-bottom: 6px; color: var(--text-primary); }
        .field input { width:100%; padding: 12px 12px; border-radius: 10px; border: 1px solid var(--border-soft); background: var(--bg-soft); color: var(--text-primary); }
        .row { display:flex; gap: 10px; align-items:center; justify-content: space-between; }
        .btn { display:inline-flex; align-items:center; justify-content:center; gap:8px; padding: 12px 14px; border-radius: 10px; border: 1px solid rgba(57, 255, 20, 0.26); background: linear-gradient(180deg, rgba(57, 255, 20, 0.20), rgba(16, 27, 21, 0.92)); color: var(--text-primary); font-weight: 800; text-decoration:none; cursor:pointer; box-shadow: var(--shadow-sm); transition: transform 0.18s ease, box-shadow 0.18s ease; }
        .btn:hover { transform: translateY(-1px); box-shadow: var(--shadow-md); }
        .btn.secondary { background: var(--bg-soft); border: 1px solid var(--border-soft); color: var(--text-primary); }
        .error { background: rgba(255, 77, 109, 0.12); color: var(--text-primary); padding: 10px 12px; border-radius: 10px; margin: 12px 0; border: 1px solid rgba(255, 77, 109, 0.25); }
    </style>
</head>
<body class="kids-auth-bg">
<div class="auth-wrap">
    <div class="auth-card">
        <?php
            $kids_intro_title = 'Kids Section Login';
            $kids_intro_subtitle = 'Parent-only access. Log in to enter kids mode.';
            $kids_intro_badges = ['🔒 Parent-only', '🎮 Games + progress', '😊 Mood tracker'];
            include __DIR__ . '/includes/kids_intro.php';
        ?>

        <?php if ($error): ?>
            <div class="error"><?php echo htmlspecialchars($error); ?></div>
        <?php endif; ?>

        <form method="post" autocomplete="off">
            <div class="field">
                <label for="username">Kids Section Username</label>
                <input id="username" name="username" type="text" required value="<?php echo htmlspecialchars($_POST['username'] ?? ''); ?>">
            </div>
            <div class="field">
                <label for="password">Password</label>
                <input id="password" name="password" type="password" required>
            </div>
            <div class="row" style="margin-top: 14px;">
                <a class="btn secondary" href="index.php">Back to Dashboard</a>
                <button class="btn" type="submit">Login</button>
            </div>
        </form>

        <p style="margin-top: 16px; color: var(--text-secondary);">
            Don’t have a Kids Section account? <a href="kids_register.php">Create one</a>
        </p>
    </div>
</div>
</body>
</html>
