<?php
require_once '../config/config.php';

ss_require_parent_login();
ensure_kids_tables();
seed_kids_demo_data_if_empty();

if (ss_is_kids_mode()) {
    redirect('kids_index.php');
}

$parent_user_id = (int)get_user_id();
$db = Database::getInstance();
$conn = $db->getConnection();

// One kids account per parent.
$existing_stmt = $conn->prepare("SELECT kids_account_id FROM kids_accounts WHERE parent_user_id = ? LIMIT 1");
if ($existing_stmt) {
    $existing_stmt->bind_param('i', $parent_user_id);
    $existing_stmt->execute();
    $existing = $existing_stmt->get_result()->fetch_assoc();
    $existing_stmt->close();
    if ($existing) {
        redirect('kids_login.php');
    }
}

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = trim((string)($_POST['username'] ?? ''));
    $password = (string)($_POST['password'] ?? '');
    $password2 = (string)($_POST['password_confirm'] ?? '');
    $num_children = (int)($_POST['num_children'] ?? 0);

    $child_names = $_POST['child_name'] ?? [];
    $child_ages = $_POST['child_age'] ?? [];

    if ($username === '' || $password === '' || $password2 === '') {
        $error = 'Please fill in all required fields.';
    } elseif ($password !== $password2) {
        $error = 'Passwords do not match.';
    } elseif (strlen($password) < PASSWORD_MIN_LENGTH) {
        $error = 'Password must be at least ' . PASSWORD_MIN_LENGTH . ' characters.';
    } elseif ($num_children < 1 || $num_children > 10) {
        $error = 'Please enter a valid number of children (1–10).';
    } else {
        if (!is_array($child_names) || !is_array($child_ages)) {
            $error = 'Please enter children details.';
        } elseif (count($child_names) < $num_children || count($child_ages) < $num_children) {
            $error = 'Please fill in all children details.';
        } else {
            $children = [];
            for ($i = 0; $i < $num_children; $i++) {
                $name = trim((string)($child_names[$i] ?? ''));
                $age = (int)($child_ages[$i] ?? 0);
                if ($name === '' || $age < 2 || $age > 17) {
                    $error = 'Each child must have a name and an age between 2 and 17.';
                    break;
                }
                $children[] = ['name' => $name, 'age' => $age];
            }

            if ($error === '') {
                // Username must be unique
                $ucheck = $conn->prepare("SELECT kids_account_id FROM kids_accounts WHERE username = ? LIMIT 1");
                if ($ucheck) {
                    $ucheck->bind_param('s', $username);
                    $ucheck->execute();
                    $exists = $ucheck->get_result()->fetch_assoc();
                    $ucheck->close();
                    if ($exists) {
                        $error = 'That Kids Section username is already taken.';
                    }
                }
            }

            if ($error === '') {
                $conn->begin_transaction();
                try {
                    $hash = hash_password($password);
                    $stmt = $conn->prepare("INSERT INTO kids_accounts (parent_user_id, username, password_hash) VALUES (?, ?, ?)");
                    if (!$stmt) {
                        throw new Exception('Unable to create account.');
                    }
                    $stmt->bind_param('iss', $parent_user_id, $username, $hash);
                    if (!$stmt->execute()) {
                        $stmt->close();
                        throw new Exception('Unable to create account.');
                    }
                    $kids_account_id = (int)$stmt->insert_id;
                    $stmt->close();

                    $cstmt = $conn->prepare("INSERT INTO kids_children (kids_account_id, child_name, child_age) VALUES (?, ?, ?)");
                    if (!$cstmt) {
                        throw new Exception('Unable to save children.');
                    }
                    foreach ($children as $c) {
                        $cstmt->bind_param('isi', $kids_account_id, $c['name'], $c['age']);
                        if (!$cstmt->execute()) {
                            throw new Exception('Unable to save children.');
                        }
                    }
                    $cstmt->close();

                    $conn->commit();

                    // Auto-login into kids mode
                    $_SESSION['kids_mode'] = true;
                    $_SESSION['kids_account_id'] = $kids_account_id;
                    $_SESSION['kids_parent_user_id'] = $parent_user_id;
                    $_SESSION['kids_auth_ok'] = true;
                    $_SESSION['kids_last_account_id'] = $kids_account_id;

                    $first_child = 0;
                    $fst = $conn->prepare("SELECT child_id FROM kids_children WHERE kids_account_id = ? ORDER BY child_id ASC LIMIT 1");
                    if ($fst) {
                        $fst->bind_param('i', $kids_account_id);
                        $fst->execute();
                        $first_child = (int)($fst->get_result()->fetch_assoc()['child_id'] ?? 0);
                        $fst->close();
                    }
                    $_SESSION['kids_child_id'] = $first_child;
                    $_SESSION['kids_last_child_id'] = $first_child;

                    redirect('kids_index.php');
                } catch (Exception $e) {
                    $conn->rollback();
                    $error = $e->getMessage();
                }
            }
        }
    }
}

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Create Kids Section Account | Safe Space</title>
    <link rel="stylesheet" href="../assets/css/styles.css">
    <link rel="stylesheet" href="includes/kids-ui.css">
    <style>
        .auth-wrap { min-height: 100vh; display: flex; align-items: center; justify-content: center; padding: 24px; }
        .auth-card { width: 100%; max-width: 720px; background: var(--bg-card); border: 1px solid var(--border-soft); border-radius: 16px; padding: 22px; box-shadow: var(--shadow-lg); }
        .auth-title { margin: 0 0 6px; font-size: 22px; color: var(--text-primary); }
        .auth-sub { margin: 0 0 16px; color: var(--text-secondary); }
        .grid { display:grid; grid-template-columns: 1fr 1fr; gap: 12px; }
        .field { margin: 10px 0; }
        .field label { display:block; font-weight: 600; margin-bottom: 6px; color: var(--text-primary); }
        .field input { width:100%; padding: 12px 12px; border-radius: 10px; border: 1px solid var(--border-soft); background: var(--bg-soft); color: var(--text-primary); }
        .children-wrap { margin-top: 10px; padding: 12px; background: var(--bg-soft); border-radius: 12px; border: 1px solid var(--border-soft); color: var(--text-primary); }
        .child-row { display:grid; grid-template-columns: 1fr 140px; gap: 10px; margin-top: 10px; }
        .row { display:flex; gap: 10px; align-items:center; justify-content: space-between; }
        .btn { display:inline-flex; align-items:center; justify-content:center; gap:8px; padding: 12px 14px; border-radius: 10px; border: 1px solid rgba(57, 255, 20, 0.26); background: linear-gradient(180deg, rgba(57, 255, 20, 0.20), rgba(16, 27, 21, 0.92)); color: var(--text-primary); font-weight: 800; text-decoration:none; cursor:pointer; box-shadow: var(--shadow-sm); transition: transform 0.18s ease, box-shadow 0.18s ease; }
        .btn:hover { transform: translateY(-1px); box-shadow: var(--shadow-md); }
        .btn.secondary { background: var(--bg-soft); border: 1px solid var(--border-soft); color: var(--text-primary); }
        .error { background: rgba(255, 77, 109, 0.12); color: var(--text-primary); padding: 10px 12px; border-radius: 10px; margin: 12px 0; border: 1px solid rgba(255, 77, 109, 0.25); }
        @media (max-width: 720px) {
            .grid { grid-template-columns: 1fr; }
            .child-row { grid-template-columns: 1fr; }
        }
    </style>
</head>
<body class="kids-auth-bg">
<div class="auth-wrap">
    <div class="auth-card">
        <?php
            $kids_intro_title = 'Create Kids Section Account';
            $kids_intro_subtitle = 'Add your children so we can save moods, scores, and progress for the right kid.';
            $kids_intro_badges = ['👧👦 Children profiles', '🏆 Game progress', '💚 Helpful tools'];
            include __DIR__ . '/includes/kids_intro.php';
        ?>

        <?php if ($error): ?>
            <div class="error"><?php echo htmlspecialchars($error); ?></div>
        <?php endif; ?>

        <form method="post" autocomplete="off">
            <div class="grid">
                <div class="field">
                    <label for="username">Kids Section Username</label>
                    <input id="username" name="username" type="text" required value="<?php echo htmlspecialchars($_POST['username'] ?? ''); ?>">
                </div>
                <div class="field">
                    <label for="num_children">How many children do you have? (1–10)</label>
                    <input id="num_children" name="num_children" type="number" min="1" max="10" required value="<?php echo htmlspecialchars($_POST['num_children'] ?? '1'); ?>">
                </div>
                <div class="field">
                    <label for="password">Password</label>
                    <input id="password" name="password" type="password" required>
                </div>
                <div class="field">
                    <label for="password_confirm">Confirm Password</label>
                    <input id="password_confirm" name="password_confirm" type="password" required>
                </div>
            </div>

            <div class="children-wrap">
                <strong>Children Details</strong>
                <div id="childrenFields"></div>
            </div>

            <div class="row" style="margin-top: 14px;">
                <a class="btn secondary" href="index.php">Back to Dashboard</a>
                <button class="btn" type="submit">Create Account</button>
            </div>
        </form>

        <p style="margin-top: 16px; color: var(--text-secondary);">
            Already have a Kids Section account? <a href="kids_login.php">Login</a>
        </p>
    </div>
</div>

<script>
(function () {
    var num = document.getElementById('num_children');
    var holder = document.getElementById('childrenFields');

    function escapeHtml(s) {
        return String(s).replace(/[&<>\"']/g, function (c) {
            return ({'&':'&amp;','<':'&lt;','>':'&gt;','\"':'&quot;',"'":'&#39;'}[c]);
        });
    }

    function render() {
        var n = parseInt(num.value || '0', 10);
        if (!Number.isFinite(n) || n < 1) n = 1;
        if (n > 10) n = 10;

        var postedNames = <?php echo json_encode($_POST['child_name'] ?? []); ?>;
        var postedAges  = <?php echo json_encode($_POST['child_age'] ?? []); ?>;

        var html = '';
        for (var i = 0; i < n; i++) {
            var nameVal = postedNames[i] ? escapeHtml(postedNames[i]) : '';
            var ageVal = postedAges[i] ? escapeHtml(postedAges[i]) : '';
            html += '<div class="child-row">'
                + '<div class="field" style="margin:0;">'
                + '<label>Child ' + (i + 1) + ' Name</label>'
                + '<input name="child_name[]" type="text" required value="' + nameVal + '">' 
                + '</div>'
                + '<div class="field" style="margin:0;">'
                + '<label>Age</label>'
                + '<input name="child_age[]" type="number" min="2" max="17" required value="' + ageVal + '">' 
                + '</div>'
                + '</div>';
        }
        holder.innerHTML = html;
    }

    num.addEventListener('input', render);
    render();
})();
</script>
</body>
</html>
