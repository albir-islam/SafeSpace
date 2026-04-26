<?php
// updated by shuvo (start)

/**
 * Admin – Admin Accounts Management
 *
 * Lists admin accounts (admins table) and allows:
 * - View basic details
 * - Activate/deactivate
 * - Update admin role (super_admin/moderator/content_manager)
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

$allowed_admin_roles = ['super_admin', 'moderator', 'content_manager'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    ss_admin_verify_csrf();

    $action = (string)($_POST['action'] ?? '');
    $admin_id_target = (int)($_POST['admin_id'] ?? 0);

    $action_type = 'success';
    $action_message = '';

    if ($admin_id_target <= 0) {
        $action_type = 'error';
        $action_message = 'Invalid admin.';
    } else {
        // Prevent self-lockout for safety
        $self_admin_id = (int)get_admin_id();
        $is_self = ($admin_id_target === $self_admin_id);

        if ($action === 'deactivate') {
            if ($is_self) {
                $action_type = 'error';
                $action_message = 'You cannot deactivate your own account.';
            } else {
                $stmt = $conn->prepare('UPDATE admins SET is_active = 0 WHERE admin_id = ?');
                $stmt->bind_param('i', $admin_id_target);
                $stmt->execute();
                $stmt->close();
                $action_message = 'Admin account deactivated.';
            }
        } elseif ($action === 'activate') {
            $stmt = $conn->prepare('UPDATE admins SET is_active = 1 WHERE admin_id = ?');
            $stmt->bind_param('i', $admin_id_target);
            $stmt->execute();
            $stmt->close();
            $action_message = 'Admin account activated.';
        } elseif ($action === 'set_admin_role') {
            $new_role = strtolower(trim((string)($_POST['new_role'] ?? '')));
            if (!in_array($new_role, $allowed_admin_roles, true)) {
                $action_type = 'error';
                $action_message = 'Invalid admin role.';
            } else {
                // If changing yourself away from super_admin, allow but keep safe.
                $stmt = $conn->prepare('UPDATE admins SET role = ? WHERE admin_id = ?');
                $stmt->bind_param('si', $new_role, $admin_id_target);
                $stmt->execute();
                $stmt->close();
                $action_message = 'Admin role updated.';
            }
        } else {
            $action_type = 'error';
            $action_message = 'Unknown action.';
        }
    }

    set_flash_message($action_type, $action_message);
    redirect('admins.php');
}

$flash = get_flash_message();

$q = trim((string)($_GET['q'] ?? ''));
$status = strtolower(trim((string)($_GET['status'] ?? 'all')));
$role = strtolower(trim((string)($_GET['role'] ?? 'all')));

$allowed_status = ['all', 'active', 'inactive'];
if (!in_array($status, $allowed_status, true)) { $status = 'all'; }
if ($role !== 'all' && !in_array($role, $allowed_admin_roles, true)) { $role = 'all'; }

$where = [];
$params = [];
$types = '';

if ($q !== '') {
    $where[] = '(a.username LIKE ? OR a.email LIKE ? OR a.full_name LIKE ?)';
    $like = '%' . $q . '%';
    $params[] = $like; $params[] = $like; $params[] = $like;
    $types .= 'sss';
}

if ($status === 'active') {
    $where[] = 'a.is_active = 1';
} elseif ($status === 'inactive') {
    $where[] = 'a.is_active = 0';
}

if ($role !== 'all') {
    $where[] = 'a.role = ?';
    $params[] = $role;
    $types .= 's';
}

$sql = 'SELECT a.admin_id, a.username, a.email, a.full_name, a.role, a.is_active, a.created_at, a.last_login FROM admins a';
if (!empty($where)) {
    $sql .= ' WHERE ' . implode(' AND ', $where);
}
$sql .= ' ORDER BY a.created_at DESC, a.admin_id DESC';

$stmt = $conn->prepare($sql);
if (!$stmt) { die('Database error loading admins.'); }
if ($types !== '') {
    $stmt->bind_param($types, ...$params);
}
$stmt->execute();
$res = $stmt->get_result();
$admins = [];
while ($row = $res->fetch_assoc()) {
    $admins[] = $row;
}
$stmt->close();

$page_title = 'Admin Accounts';

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo htmlspecialchars($page_title); ?> | Safe Space Admin</title>
    <link rel="stylesheet" href="../assets/css/styles.css">
    <?php // updated by shuvo starts ?>
    <link rel="stylesheet" href="../assets/css/admin-ui.css">
    <?php // updated by shuvo ends ?>
    <style>
        /* updated by shuvo starts */
        body { margin: 0; }
        /* updated by shuvo ends */
        .page { max-width: 1200px; margin: 0 auto; }
        .topbar { display:flex; align-items:center; justify-content:space-between; gap: 12px; margin-bottom: 16px; }
        .title { margin:0; font-size: 1.6rem; color: var(--text-primary); }
        .card { background: var(--bg-card, #F8F9F7); border-radius: 18px; padding: 18px; box-shadow: var(--shadow-sm); }
        .filters { display:flex; flex-wrap:wrap; gap: 10px; align-items:center; }
        .filters input, .filters select { padding: 10px 12px; border-radius: 12px; border: 1px solid rgba(240, 247, 244, 0.12); background: rgba(16, 27, 21, 0.65); color: var(--text-primary); }
        table { width: 100%; border-collapse: collapse; margin-top: 14px; }
        th, td { padding: 12px 10px; border-bottom: 1px solid rgba(240, 247, 244, 0.12); text-align: left; vertical-align: top; }
        th { background: rgba(16, 27, 21, 0.65); position: sticky; top: 0; color: var(--text-primary); }
        .pill { display:inline-flex; align-items:center; padding: 6px 10px; border-radius: 999px; font-weight: 800; font-size: 0.82rem; }
        .pill-green { background: rgba(20,184,166,0.12); color: #39FF14; }
        .pill-red { background: rgba(239,68,68,0.12); color: #ff6b7a; }
        .pill-gray { background: rgba(240,247,244,0.10); color: rgba(240,247,244,0.96); }
        .actions { display:flex; flex-wrap:wrap; gap: 8px; }
        .btn-sm { padding: 8px 12px; border-radius: 12px; font-weight: 800; font-size: 0.9rem; }
        .muted { color: var(--text-secondary); }
        .nowrap { white-space: nowrap; }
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
            <h1 class="title">Admin Accounts</h1>
            <div class="muted">Manage administrator access and roles.</div>
        </div>
        <div style="display:flex; gap:10px;">
            <a class="btn btn-ghost" href="dashboard.php">Back to Dashboard</a>
            <a class="btn btn-ghost" href="users.php">Platform Users</a>
        </div>
    </div>

    <?php if ($flash): ?>
        <div class="alert alert-<?php echo htmlspecialchars($flash['type']); ?>" style="margin-bottom: 12px;">
            <?php echo htmlspecialchars($flash['message']); ?>
        </div>
    <?php endif; ?>

    <div class="card">
        <form method="GET" class="filters">
            <input type="text" name="q" value="<?php echo htmlspecialchars($q); ?>" placeholder="Search name, username, email" style="min-width: 260px;">
            <select name="role">
                <option value="all" <?php echo $role==='all'?'selected':''; ?>>All Roles</option>
                <option value="super_admin" <?php echo $role==='super_admin'?'selected':''; ?>>Super Admin</option>
                <option value="moderator" <?php echo $role==='moderator'?'selected':''; ?>>Moderator</option>
                <option value="content_manager" <?php echo $role==='content_manager'?'selected':''; ?>>Content Manager</option>
            </select>
            <select name="status">
                <option value="all" <?php echo $status==='all'?'selected':''; ?>>All Status</option>
                <option value="active" <?php echo $status==='active'?'selected':''; ?>>Active</option>
                <option value="inactive" <?php echo $status==='inactive'?'selected':''; ?>>Inactive</option>
            </select>
            <button class="btn btn-primary" type="submit">Apply</button>
            <a class="btn btn-ghost" href="admins.php">Reset</a>
        </form>

        <div style="overflow:auto;">
            <table>
                <thead>
                    <tr>
                        <th class="nowrap">Admin</th>
                        <th>Email</th>
                        <th class="nowrap">Role</th>
                        <th class="nowrap">Status</th>
                        <th class="nowrap">Created</th>
                        <th class="nowrap">Last Login</th>
                        <th class="nowrap">Actions</th>
                    </tr>
                </thead>
                <tbody>
                <?php if (empty($admins)): ?>
                    <tr><td colspan="7" class="muted">No admin accounts found.</td></tr>
                <?php else: ?>
                    <?php foreach ($admins as $a): ?>
                        <?php
                            $aid = (int)$a['admin_id'];
                            $active = (int)($a['is_active'] ?? 0) === 1;
                            $roleLabel = ucfirst(str_replace('_', ' ', (string)$a['role']));
                            $self = ($aid === (int)get_admin_id());
                        ?>
                        <tr>
                            <td class="nowrap">
                                <div style="font-weight:900;"><?php echo htmlspecialchars((string)$a['full_name']); ?></div>
                                <div class="muted">ID: <?php echo $aid; ?> • @<?php echo htmlspecialchars((string)$a['username']); ?><?php echo $self ? ' • (You)' : ''; ?></div>
                            </td>
                            <td><?php echo htmlspecialchars((string)$a['email']); ?></td>
                            <td><span class="pill pill-gray"><?php echo htmlspecialchars($roleLabel); ?></span></td>
                            <td>
                                <?php if ($active): ?>
                                    <span class="pill pill-green">Active</span>
                                <?php else: ?>
                                    <span class="pill pill-red">Inactive</span>
                                <?php endif; ?>
                            </td>
                            <td class="nowrap"><?php echo !empty($a['created_at']) ? htmlspecialchars(date('M j, Y', strtotime((string)$a['created_at']))) : '—'; ?></td>
                            <td class="nowrap"><?php echo !empty($a['last_login']) ? htmlspecialchars(date('M j, Y H:i', strtotime((string)$a['last_login']))) : '—'; ?></td>
                            <td>
                                <div class="actions">
                                    <form method="POST" style="display:inline;">
                                        <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrf_token); ?>">
                                        <input type="hidden" name="admin_id" value="<?php echo $aid; ?>">
                                        <?php if ($active): ?>
                                            <input type="hidden" name="action" value="deactivate">
                                            <button class="btn btn-ghost btn-sm" type="submit" onclick="return confirm('Deactivate this admin account?')" <?php echo $self ? 'disabled' : ''; ?>>Deactivate</button>
                                        <?php else: ?>
                                            <input type="hidden" name="action" value="activate">
                                            <button class="btn btn-primary btn-sm" type="submit">Activate</button>
                                        <?php endif; ?>
                                    </form>

                                    <form method="POST" style="display:inline;">
                                        <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrf_token); ?>">
                                        <input type="hidden" name="admin_id" value="<?php echo $aid; ?>">
                                        <input type="hidden" name="action" value="set_admin_role">
                                        <select name="new_role" onchange="if(confirm('Change admin role?')) this.form.submit();" style="padding:8px 10px; border-radius:12px;" <?php echo $self ? '' : ''; ?>>
                                            <option value="">Change role…</option>
                                            <?php foreach ($allowed_admin_roles as $r): ?>
                                                <option value="<?php echo htmlspecialchars($r); ?>"><?php echo htmlspecialchars(ucfirst(str_replace('_',' ', $r))); ?></option>
                                            <?php endforeach; ?>
                                        </select>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
                </tbody>
            </table>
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
