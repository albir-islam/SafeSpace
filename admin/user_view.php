<?php
// updated by shuvo (start)

/**
 * Admin – View User (Read-only) + Actions
 */

require_once '../config/config.php';
require_admin();
check_session_timeout();

$db = Database::getInstance();
$conn = $db->getConnection();

if (empty($_SESSION['admin_csrf_token'])) {
    $_SESSION['admin_csrf_token'] = bin2hex(random_bytes(16));
}
$csrf_token = $_SESSION['admin_csrf_token'];

function ss_admin_verify_csrf(): void {
    $token = (string)($_POST['csrf_token'] ?? '');
    if ($token === '' || empty($_SESSION['admin_csrf_token']) || !hash_equals($_SESSION['admin_csrf_token'], $token)) {
        http_response_code(400);
        die('Invalid request.');
    }
}

$allowed_user_types = ['patient', 'professional', 'volunteer', 'supporter', 'community_healer'];

// Get user_id from GET or POST
$user_id = (int)($_GET['user_id'] ?? $_POST['user_id'] ?? 0);
if ($user_id <= 0) {
    redirect('users.php');
}

// Handle actions (same semantics as users.php)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    ss_admin_verify_csrf();

    $action = (string)($_POST['action'] ?? '');
    $admin_id = (int)get_admin_id();

    $action_type = 'success';
    $action_message = '';

    if ($action === 'suspend') {
        $stmt = $conn->prepare('UPDATE users SET is_active = 0 WHERE user_id = ?');
        $stmt->bind_param('i', $user_id);
        $stmt->execute();
        $stmt->close();
        $action_message = 'User suspended.';
    } elseif ($action === 'reactivate') {
        $stmt = $conn->prepare('UPDATE users SET is_active = 1 WHERE user_id = ?');
        $stmt->bind_param('i', $user_id);
        $stmt->execute();
        $stmt->close();
        $action_message = 'User reactivated.';
    } elseif ($action === 'set_role') {
        $new_type = strtolower(trim((string)($_POST['new_user_type'] ?? '')));
        if (!in_array($new_type, $allowed_user_types, true)) {
            $action_type = 'error';
            $action_message = 'Invalid role.';
        } else {
            if ($new_type === 'professional') {
                $check = $conn->prepare('SELECT user_id FROM professionals WHERE user_id = ? LIMIT 1');
                $check->bind_param('i', $user_id);
                $check->execute();
                $exists = $check->get_result()->fetch_assoc();
                $check->close();
                if (!$exists) {
                    $action_type = 'error';
                    $action_message = 'Cannot switch to Professional: no professional profile exists for this user.';
                }
            }
            if ($action_type !== 'error') {
                $stmt = $conn->prepare('UPDATE users SET user_type = ? WHERE user_id = ?');
                $stmt->bind_param('si', $new_type, $user_id);
                $stmt->execute();
                $stmt->close();
                $action_message = 'Role updated.';
            }
        }
    } elseif ($action === 'approve_volunteer') {
        $u = $conn->prepare('SELECT username, full_name FROM users WHERE user_id = ? LIMIT 1');
        $u->bind_param('i', $user_id);
        $u->execute();
        $urow = $u->get_result()->fetch_assoc();
        $u->close();

        if (!$urow) {
            $action_type = 'error';
            $action_message = 'User not found.';
        } else {
            $display_name = trim((string)($urow['full_name'] ?? ''));
            if ($display_name === '') {
                $display_name = (string)($urow['username'] ?? '');
            }

            $stmt = $conn->prepare("UPDATE users SET user_type = 'volunteer', is_active = 1 WHERE user_id = ?");
            $stmt->bind_param('i', $user_id);
            $stmt->execute();
            $stmt->close();

            $check = $conn->prepare('SELECT volunteer_id FROM volunteers WHERE user_id = ? LIMIT 1');
            $check->bind_param('i', $user_id);
            $check->execute();
            $exists = $check->get_result()->fetch_assoc();
            $check->close();

            if ($exists) {
                $v = $conn->prepare("UPDATE volunteers SET full_name = COALESCE(NULLIF(?, ''), full_name), approval_status = 'approved', is_active_volunteer = TRUE, approved_at = COALESCE(approved_at, NOW()), approved_by = ? WHERE user_id = ?");
                $v->bind_param('sii', $display_name, $admin_id, $user_id);
                $v->execute();
                $v->close();
            } else {
                $v = $conn->prepare("INSERT INTO volunteers (user_id, full_name, approval_status, is_active_volunteer, approved_at, approved_by) VALUES (?, ?, 'approved', TRUE, NOW(), ?)");
                $v->bind_param('isi', $user_id, $display_name, $admin_id);
                $v->execute();
                $v->close();
            }

            $action_message = 'Volunteer approved and activated.';
        }
    } elseif ($action === 'verify_professional') {
        $check = $conn->prepare('SELECT user_id FROM professionals WHERE user_id = ? LIMIT 1');
        $check->bind_param('i', $user_id);
        $check->execute();
        $pro = $check->get_result()->fetch_assoc();
        $check->close();

        if (!$pro) {
            $action_type = 'error';
            $action_message = 'No professional profile exists for this user.';
        } else {
            $stmt = $conn->prepare("UPDATE users SET user_type = 'professional', is_active = 1 WHERE user_id = ?");
            $stmt->bind_param('i', $user_id);
            $stmt->execute();
            $stmt->close();

            $p = $conn->prepare("UPDATE professionals SET verification_status = 'verified', verified_at = COALESCE(verified_at, NOW()), verified_by = ? WHERE user_id = ?");
            $p->bind_param('ii', $admin_id, $user_id);
            $p->execute();
            $p->close();

            $action_message = 'Professional verified.';
        }
    } else {
        $action_type = 'error';
        $action_message = 'Unknown action.';
    }

    set_flash_message($action_type, $action_message);
    redirect('user_view.php?user_id=' . $user_id);
}

$flash = get_flash_message();

$stmt = $conn->prepare(
    "SELECT u.*, v.approval_status AS volunteer_approval_status, v.is_active_volunteer, v.approved_at, v.approved_by,
            p.specialization, p.license_number, p.license_country, p.verification_status AS professional_verification_status, p.verified_at, p.verified_by
     FROM users u
     LEFT JOIN volunteers v ON v.user_id = u.user_id
     LEFT JOIN professionals p ON p.user_id = u.user_id
     WHERE u.user_id = ?");
$stmt->bind_param('i', $user_id);
$stmt->execute();
$user = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$user) {
    redirect('users.php');
}

function ss_val($v): string {
    return htmlspecialchars((string)($v ?? ''));
}

$name = trim((string)($user['full_name'] ?? ''));
if ($name === '') { $name = (string)($user['username'] ?? ''); }

$page_title = 'User Profile';

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo ss_val($page_title); ?> | Safe Space Admin</title>
    <link rel="stylesheet" href="../assets/css/styles.css">
    <?php // updated by shuvo starts ?>
    <link rel="stylesheet" href="../assets/css/admin-ui.css">
    <?php // updated by shuvo ends ?>
    <style>
        /* updated by shuvo starts */
        body { margin: 0; }
        /* updated by shuvo ends */
        .page { max-width: 1100px; margin: 0 auto; }
        .topbar { display:flex; justify-content:space-between; align-items:center; gap: 12px; margin-bottom: 14px; }
        .card { background: var(--bg-card, #F8F9F7); border-radius: 18px; padding: 18px; box-shadow: var(--shadow-sm); }
        .grid { display:grid; grid-template-columns: 1fr 1fr; gap: 14px; }
        @media (max-width: 900px) { .grid { grid-template-columns: 1fr; } }
        .kv { border: 1px solid rgba(240, 247, 244, 0.12); border-radius: 14px; padding: 14px; background: rgba(16, 27, 21, 0.65); color: var(--text-primary); }
        .k { color: var(--text-secondary); font-size: 0.9rem; }
        .v { font-weight: 800; margin-top: 6px; }
        .actions { display:flex; flex-wrap:wrap; gap: 10px; margin-top: 10px; }
        .muted { color: var(--text-secondary); }
    </style>
</head>
<body class="ss-admin-body">
<?php
// updated by shuvo starts
require_once __DIR__ . '/includes/admin_ui.php';
ss_admin_ui_body_open((string)$page_title, [
    'adminName' => (string)($_SESSION['admin_name'] ?? ''),
]);
// updated by shuvo ends
?>
<div class="page">
    <div class="topbar">
        <div>
            <h1 style="margin:0;"><?php echo ss_val($name); ?></h1>
            <div class="muted">Read-only user profile • ID: <?php echo (int)$user['user_id']; ?></div>
        </div>
        <div style="display:flex; gap: 10px;">
            <a class="btn btn-ghost" href="users.php">Back to Users</a>
            <a class="btn btn-ghost" href="dashboard.php">Dashboard</a>
        </div>
    </div>

    <?php if ($flash): ?>
        <div class="alert alert-<?php echo ss_val($flash['type']); ?>" style="margin-bottom: 12px;">
            <?php echo ss_val($flash['message']); ?>
        </div>
    <?php endif; ?>

    <div class="card">
        <div class="grid">
            <div class="kv"><div class="k">Name</div><div class="v"><?php echo ss_val($name); ?></div></div>
            <div class="kv"><div class="k">Email</div><div class="v"><?php echo ss_val($user['email']); ?></div></div>
            <div class="kv"><div class="k">Username</div><div class="v"><?php echo ss_val($user['username']); ?></div></div>
            <div class="kv"><div class="k">Role</div><div class="v"><?php echo ss_val(ucfirst(str_replace('_',' ', (string)$user['user_type']))); ?></div></div>
            <div class="kv"><div class="k">Account Status</div><div class="v"><?php echo ((int)$user['is_active'] === 1) ? 'Active' : 'Suspended'; ?></div></div>
            <div class="kv"><div class="k">Email/Account Verified</div><div class="v"><?php echo ((int)$user['is_verified'] === 1) ? 'Yes' : 'No'; ?></div></div>
            <div class="kv"><div class="k">Created At</div><div class="v"><?php echo !empty($user['created_at']) ? ss_val(date('M j, Y H:i', strtotime((string)$user['created_at']))) : '—'; ?></div></div>
            <div class="kv"><div class="k">Last Login</div><div class="v"><?php echo !empty($user['last_login']) ? ss_val(date('M j, Y H:i', strtotime((string)$user['last_login']))) : '—'; ?></div></div>
        </div>

        <h3 style="margin: 16px 0 10px;">Volunteer Status</h3>
        <div class="grid">
            <div class="kv"><div class="k">Approval Status</div><div class="v"><?php echo ss_val($user['volunteer_approval_status'] ?? '—'); ?></div></div>
            <div class="kv"><div class="k">Active Volunteer</div><div class="v"><?php echo isset($user['is_active_volunteer']) ? (((int)$user['is_active_volunteer'] === 1) ? 'Yes' : 'No') : '—'; ?></div></div>
        </div>

        <h3 style="margin: 16px 0 10px;">Professional Status</h3>
        <div class="grid">
            <div class="kv"><div class="k">Verification Status</div><div class="v"><?php echo ss_val($user['professional_verification_status'] ?? '—'); ?></div></div>
            <div class="kv"><div class="k">Specialization</div><div class="v"><?php echo ss_val($user['specialization'] ?? '—'); ?></div></div>
            <div class="kv"><div class="k">License</div><div class="v"><?php echo ss_val($user['license_number'] ?? '—'); ?></div></div>
            <div class="kv"><div class="k">License Country</div><div class="v"><?php echo ss_val($user['license_country'] ?? '—'); ?></div></div>
        </div>

        <h3 style="margin: 16px 0 10px;">Admin Actions</h3>
        <div class="actions">
            <form method="POST" style="display:inline;">
                <input type="hidden" name="csrf_token" value="<?php echo ss_val($csrf_token); ?>">
                <?php if ((int)$user['is_active'] === 1): ?>
                    <input type="hidden" name="action" value="suspend">
                    <button class="btn btn-ghost" type="submit" onclick="return confirm('Suspend this user?')">Suspend</button>
                <?php else: ?>
                    <input type="hidden" name="action" value="reactivate">
                    <button class="btn btn-primary" type="submit">Reactivate</button>
                <?php endif; ?>
            </form>

            <form method="POST" style="display:inline;">
                <input type="hidden" name="csrf_token" value="<?php echo ss_val($csrf_token); ?>">
                <input type="hidden" name="user_id" value="<?php echo (int)$user_id; ?>">
                <input type="hidden" name="action" value="approve_volunteer">
                <button class="btn btn-ghost" type="submit" onclick="return confirm('Approve as Volunteer? This will set role to Volunteer.')">Approve Volunteer</button>
            </form>

            <form method="POST" style="display:inline;">
                <input type="hidden" name="csrf_token" value="<?php echo ss_val($csrf_token); ?>">
                <input type="hidden" name="user_id" value="<?php echo (int)$user_id; ?>">
                <input type="hidden" name="action" value="verify_professional">
                <button class="btn btn-ghost" type="submit" onclick="return confirm('Verify this Professional? Requires a professional profile row.')">Verify Professional</button>
            </form>

            <form method="POST" style="display:inline;">
                <input type="hidden" name="csrf_token" value="<?php echo ss_val($csrf_token); ?>">
                <input type="hidden" name="user_id" value="<?php echo (int)$user_id; ?>">
                <input type="hidden" name="action" value="set_role">
                <select name="new_user_type" onchange="if(confirm('Change role for this user?')) this.form.submit();" style="padding:10px 12px; border-radius:12px;">
                    <option value="">Change role…</option>
                    <?php foreach ($allowed_user_types as $t): ?>
                        <option value="<?php echo ss_val($t); ?>"><?php echo ss_val(ucfirst(str_replace('_',' ', $t))); ?></option>
                    <?php endforeach; ?>
                </select>
            </form>
        </div>
    </div>
</div>
<?php
// updated by shuvo starts
ss_admin_ui_body_close();
// updated by shuvo ends
?>
</body>
</html>

<?php
// updated by shuvo (end)
?>
