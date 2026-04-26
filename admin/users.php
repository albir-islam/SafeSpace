<?php
// updated by shuvo starts

/**
 * Admin – User Management (Platform Users)
 *
 * Features:
 * - List/search/filter all users
 * - View read-only profile
 * - Suspend/reactivate
 * - Approve/activate volunteers
 * - Verify professionals
 * - Change role (with safety checks)
 */

require_once '../config/config.php';
require_admin();
check_session_timeout();

$db = Database::getInstance();
$conn = $db->getConnection();

// Lightweight CSRF for admin actions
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

$flash = get_flash_message();

$action_message = '';
$action_type = 'success';

$allowed_user_types = ['patient', 'professional', 'volunteer', 'supporter', 'community_healer'];

// POST actions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    ss_admin_verify_csrf();

    $user_id = (int)($_POST['user_id'] ?? 0);
    $action = (string)($_POST['action'] ?? '');

    if ($user_id <= 0) {
        $action_type = 'error';
        $action_message = 'Invalid user.';
    } else {
        $admin_id = (int)get_admin_id();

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
            // Convert to volunteer + mark as approved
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

                // Ensure role
                $stmt = $conn->prepare("UPDATE users SET user_type = 'volunteer', is_active = 1 WHERE user_id = ?");
                $stmt->bind_param('i', $user_id);
                $stmt->execute();
                $stmt->close();

                // Upsert volunteers record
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
            // Verify professional profile + ensure role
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
    }

    // Redirect back to preserve filters/search
    $back = (string)($_POST['return_to'] ?? 'users.php');
    $back = (preg_match('/^[a-zA-Z0-9_\-]+\.php(\?.*)?$/', $back)) ? $back : 'users.php';
    set_flash_message($action_type, $action_message);
    redirect($back);
}

// Filters
$q = trim((string)($_GET['q'] ?? ''));
$role = strtolower(trim((string)($_GET['role'] ?? 'all')));
$status = strtolower(trim((string)($_GET['status'] ?? 'all'))); // all|active|suspended
$vol = strtolower(trim((string)($_GET['volunteer'] ?? 'all'))); // all|approved|pending|none
$pro = strtolower(trim((string)($_GET['professional'] ?? 'all'))); // all|verified|pending|none

$allowed_status = ['all', 'active', 'suspended'];
if (!in_array($status, $allowed_status, true)) { $status = 'all'; }

if ($role !== 'all' && !in_array($role, $allowed_user_types, true)) { $role = 'all'; }

$allowed_vol = ['all', 'approved', 'pending', 'none'];
if (!in_array($vol, $allowed_vol, true)) { $vol = 'all'; }

$allowed_pro = ['all', 'verified', 'pending', 'none'];
if (!in_array($pro, $allowed_pro, true)) { $pro = 'all'; }

$where = [];
$params = [];
$types = '';

if ($q !== '') {
    $where[] = '(u.username LIKE ? OR u.email LIKE ? OR u.full_name LIKE ?)';
    $like = '%' . $q . '%';
    $params[] = $like; $params[] = $like; $params[] = $like;
    $types .= 'sss';
}

if ($role !== 'all') {
    $where[] = 'u.user_type = ?';
    $params[] = $role;
    $types .= 's';
}

if ($status === 'active') {
    $where[] = 'u.is_active = 1';
} elseif ($status === 'suspended') {
    $where[] = 'u.is_active = 0';
}

if ($vol === 'approved') {
    $where[] = "v.approval_status = 'approved'";
} elseif ($vol === 'pending') {
    $where[] = "v.approval_status IS NOT NULL AND v.approval_status <> 'approved'";
} elseif ($vol === 'none') {
    $where[] = 'v.volunteer_id IS NULL';
}

if ($pro === 'verified') {
    $where[] = "p.verification_status = 'verified'";
} elseif ($pro === 'pending') {
    $where[] = "p.verification_status IS NOT NULL AND p.verification_status <> 'verified'";
} elseif ($pro === 'none') {
    $where[] = 'p.user_id IS NULL';
}

// Check if unique_user_id column exists (for backward compatibility)
$columns = ss_db_columns($conn, 'users');
$has_unique_user_id_col = isset($columns['unique_user_id']);

// Build SQL with or without unique_user_id column
if ($has_unique_user_id_col) {
    $sql = "SELECT
                u.user_id, u.username, u.full_name, u.email, u.unique_user_id, u.user_type, u.is_active, u.is_verified, u.created_at, u.last_login,
                v.approval_status AS volunteer_approval_status,
                p.verification_status AS professional_verification_status
            FROM users u
            LEFT JOIN volunteers v ON v.user_id = u.user_id
            LEFT JOIN professionals p ON p.user_id = u.user_id";
} else {
    $sql = "SELECT
                u.user_id, u.username, u.full_name, u.email, u.user_type, u.is_active, u.is_verified, u.created_at, u.last_login,
                v.approval_status AS volunteer_approval_status,
                p.verification_status AS professional_verification_status
            FROM users u
            LEFT JOIN volunteers v ON v.user_id = u.user_id
            LEFT JOIN professionals p ON p.user_id = u.user_id";
}

if (!empty($where)) {
    $sql .= ' WHERE ' . implode(' AND ', $where);
}

$sql .= ' ORDER BY u.created_at DESC, u.user_id DESC';

$stmt = $conn->prepare($sql);
if (!$stmt) {
    die('Database error loading users.');
}
if ($types !== '') {
    $stmt->bind_param($types, ...$params);
}
$stmt->execute();
$res = $stmt->get_result();
$users = [];
while ($row = $res->fetch_assoc()) {
    $users[] = $row;
}
$stmt->close();

$page_title = 'User Management';
$return_to = 'users.php?' . http_build_query([
    'q' => $q,
    'role' => $role,
    'status' => $status,
    'volunteer' => $vol,
    'professional' => $pro,
]);

function ss_display_name(array $u): string {
    $name = trim((string)($u['full_name'] ?? ''));
    if ($name !== '') { return $name; }
    return (string)($u['username'] ?? '');
}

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
        .page { max-width: 1400px; margin: 0 auto; }
        .topbar { display:flex; align-items:center; justify-content:space-between; gap: 12px; margin-bottom: 16px; }
        .title { margin:0; font-size: 1.6rem; color: var(--text-primary); }
        .sub { color: var(--text-secondary); margin: 6px 0 0; }
        .card { background: var(--bg-card, #F8F9F7); border-radius: 18px; padding: 18px; box-shadow: var(--shadow-sm); }
        .filters { display:flex; flex-wrap:wrap; gap: 10px; align-items:center; }
        .filters input, .filters select { padding: 10px 12px; border-radius: 12px; border: 1px solid rgba(240, 247, 244, 0.12); background: rgba(16, 27, 21, 0.65); color: var(--text-primary); }
        .table-wrap { overflow:auto; margin-top: 14px; }
        table { width: 100%; border-collapse: collapse; }
        th, td { padding: 12px 10px; border-bottom: 1px solid rgba(0,0,0,0.06); text-align: left; vertical-align: top; }
        th { position: sticky; top: 0; background: var(--bg-card, #F8F9F7); z-index: 1; }
        .pill { display:inline-flex; align-items:center; gap:6px; padding: 6px 10px; border-radius: 999px; font-weight: 700; font-size: 0.82rem; }
        .pill-green { background: rgba(20,184,166,0.12); color: #39FF14; }
        .pill-red { background: rgba(239,68,68,0.12); color: #ff6b7a; }
        .pill-purple { background: rgba(123,93,255,0.12); color: #a78bfa; }
        .pill-gray { background: rgba(240,247,244,0.10); color: rgba(240,247,244,0.96); }
        .actions { display:flex; flex-wrap:wrap; gap: 8px; }
        .btn-sm { padding: 8px 12px; border-radius: 12px; font-weight: 700; font-size: 0.9rem; }
        .muted { color: var(--text-secondary); font-size: 0.92rem; }
        .nowrap { white-space: nowrap; }
        .right { text-align:right; }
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
            <h1 class="title">User Management</h1>
            <div class="sub">Search, filter, view, and manage platform users.</div>
        </div>
        <div style="display:flex; gap:10px;">
            <a class="btn btn-ghost" href="dashboard.php">Back to Dashboard</a>
            <a class="btn btn-ghost" href="admins.php">Admin Accounts</a>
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
                <option value="patient" <?php echo $role==='patient'?'selected':''; ?>>Patient</option>
                <option value="supporter" <?php echo $role==='supporter'?'selected':''; ?>>Supporter</option>
                <option value="volunteer" <?php echo $role==='volunteer'?'selected':''; ?>>Volunteer</option>
                <option value="professional" <?php echo $role==='professional'?'selected':''; ?>>Professional</option>
                <option value="community_healer" <?php echo $role==='community_healer'?'selected':''; ?>>Community Healer</option>
            </select>
            <select name="status">
                <option value="all" <?php echo $status==='all'?'selected':''; ?>>All Status</option>
                <option value="active" <?php echo $status==='active'?'selected':''; ?>>Active</option>
                <option value="suspended" <?php echo $status==='suspended'?'selected':''; ?>>Suspended</option>
            </select>
            <select name="volunteer">
                <option value="all" <?php echo $vol==='all'?'selected':''; ?>>Volunteer: Any</option>
                <option value="approved" <?php echo $vol==='approved'?'selected':''; ?>>Volunteer: Approved</option>
                <option value="pending" <?php echo $vol==='pending'?'selected':''; ?>>Volunteer: Pending</option>
                <option value="none" <?php echo $vol==='none'?'selected':''; ?>>Volunteer: None</option>
            </select>
            <select name="professional">
                <option value="all" <?php echo $pro==='all'?'selected':''; ?>>Professional: Any</option>
                <option value="verified" <?php echo $pro==='verified'?'selected':''; ?>>Professional: Verified</option>
                <option value="pending" <?php echo $pro==='pending'?'selected':''; ?>>Professional: Not Verified</option>
                <option value="none" <?php echo $pro==='none'?'selected':''; ?>>Professional: None</option>
            </select>
            <button type="submit" class="btn btn-primary">Apply</button>
            <a class="btn btn-ghost" href="users.php">Reset</a>
        </form>

        <div class="table-wrap">
            <table>
                <thead>
                    <tr>
                        <th class="nowrap">User</th>
                        <th>Email</th>
                        <th class="nowrap">Role</th>
                        <th class="nowrap">Account</th>
                        <th class="nowrap">Volunteer</th>
                        <th class="nowrap">Professional</th>
                        <th class="nowrap">Created</th>
                        <th class="nowrap">Last Login</th>
                        <th class="nowrap">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($users)): ?>
                        <tr><td colspan="9" class="muted">No users found.</td></tr>
                    <?php else: ?>
                        <?php foreach ($users as $u): ?>
                            <?php
                                $uid = (int)$u['user_id'];
                                $name = ss_display_name($u);
                                $roleLabel = ucfirst(str_replace('_', ' ', (string)$u['user_type']));
                                $active = (int)($u['is_active'] ?? 0) === 1;

                                $vStatus = (string)($u['volunteer_approval_status'] ?? '');
                                $pStatus = (string)($u['professional_verification_status'] ?? '');
                            ?>
                            <tr>
                                <td class="nowrap">
                                    <div style="font-weight:800;"><?php echo htmlspecialchars($name); ?></div>
                                    <div class="muted">
                                        <?php if (!empty($u['unique_user_id'])): ?>
                                            <span style="font-family: 'Courier New', monospace; letter-spacing: 0.5px;"><?php echo htmlspecialchars($u['unique_user_id']); ?></span> • 
                                        <?php else: ?>
                                            ID: <?php echo $uid; ?> • 
                                        <?php endif; ?>
                                        @<?php echo htmlspecialchars((string)$u['username']); ?>
                                    </div>
                                </td>
                                <td><?php echo htmlspecialchars((string)$u['email']); ?></td>
                                <td>
                                    <span class="pill pill-purple"><?php echo htmlspecialchars($roleLabel); ?></span>
                                </td>
                                <td>
                                    <?php if ($active): ?>
                                        <span class="pill pill-green">Active</span>
                                    <?php else: ?>
                                        <span class="pill pill-red">Suspended</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <?php if ($vStatus === 'approved'): ?>
                                        <span class="pill pill-green">Approved</span>
                                    <?php elseif ($vStatus !== ''): ?>
                                        <span class="pill pill-gray"><?php echo htmlspecialchars(ucfirst($vStatus)); ?></span>
                                    <?php else: ?>
                                        <span class="muted">—</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <?php if ($pStatus === 'verified'): ?>
                                        <span class="pill pill-green">Verified</span>
                                    <?php elseif ($pStatus !== ''): ?>
                                        <span class="pill pill-gray"><?php echo htmlspecialchars(ucfirst($pStatus)); ?></span>
                                    <?php else: ?>
                                        <span class="muted">—</span>
                                    <?php endif; ?>
                                </td>
                                <td class="nowrap"><?php echo htmlspecialchars(date('M j, Y', strtotime((string)$u['created_at']))); ?></td>
                                <td class="nowrap"><?php echo !empty($u['last_login']) ? htmlspecialchars(date('M j, Y H:i', strtotime((string)$u['last_login']))) : '<span class="muted">—</span>'; ?></td>
                                <td>
                                    <div class="actions">
                                        <a class="btn btn-ghost btn-sm" href="user_view.php?user_id=<?php echo $uid; ?>">View</a>
                                        <button type="button" class="btn btn-primary btn-sm" onclick="openQuickMessage(<?php echo $uid; ?>, '<?php echo htmlspecialchars(addslashes($u['full_name'] ?? $u['username'] ?? 'User')); ?>')">Inbox</button>

                                        <?php
                                        // updated by shuvo starts
                                        $dmCategory = '';
                                        $ut = (string)($u['user_type'] ?? '');
                                        if (in_array($ut, ['patient', 'volunteer', 'professional'], true)) {
                                            $dmCategory = $ut;
                                        }
                                        $dmUrl = 'direct_messages.php?user_id=' . $uid;
                                        if ($dmCategory !== '') {
                                            $dmUrl .= '&category=' . urlencode($dmCategory);
                                        }
                                        // updated by shuvo ends
                                        ?>
                                        <a class="btn btn-primary btn-sm" href="<?php echo htmlspecialchars($dmUrl); ?>">Direct Message</a>

                                        <form method="POST" style="display:inline;">
                                            <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrf_token); ?>">
                                            <input type="hidden" name="user_id" value="<?php echo $uid; ?>">
                                            <input type="hidden" name="return_to" value="<?php echo htmlspecialchars($return_to); ?>">
                                            <?php if ($active): ?>
                                                <input type="hidden" name="action" value="suspend">
                                                <button class="btn btn-ghost btn-sm" type="submit" onclick="return confirm('Suspend this user?')">Suspend</button>
                                            <?php else: ?>
                                                <input type="hidden" name="action" value="reactivate">
                                                <button class="btn btn-primary btn-sm" type="submit">Reactivate</button>
                                            <?php endif; ?>
                                        </form>

                                        <form method="POST" style="display:inline;">
                                            <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrf_token); ?>">
                                            <input type="hidden" name="user_id" value="<?php echo $uid; ?>">
                                            <input type="hidden" name="action" value="approve_volunteer">
                                            <input type="hidden" name="return_to" value="<?php echo htmlspecialchars($return_to); ?>">
                                            <button class="btn btn-ghost btn-sm" type="submit" onclick="return confirm('Approve as Volunteer? This will set role to Volunteer.')">Approve Volunteer</button>
                                        </form>

                                        <form method="POST" style="display:inline;">
                                            <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrf_token); ?>">
                                            <input type="hidden" name="user_id" value="<?php echo $uid; ?>">
                                            <input type="hidden" name="action" value="verify_professional">
                                            <input type="hidden" name="return_to" value="<?php echo htmlspecialchars($return_to); ?>">
                                            <button class="btn btn-ghost btn-sm" type="submit" onclick="return confirm('Verify this Professional? Requires a professional profile row.')">Verify Professional</button>
                                        </form>

                                        <form method="POST" style="display:inline;">
                                            <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrf_token); ?>">
                                            <input type="hidden" name="user_id" value="<?php echo $uid; ?>">
                                            <input type="hidden" name="action" value="set_role">
                                            <input type="hidden" name="return_to" value="<?php echo htmlspecialchars($return_to); ?>">
                                            <select name="new_user_type" onchange="if(confirm('Change role for this user?')) this.form.submit();" style="padding:8px 10px; border-radius:12px;">
                                                <option value="">Change role…</option>
                                                <?php foreach ($allowed_user_types as $t): ?>
                                                    <option value="<?php echo htmlspecialchars($t); ?>"><?php echo htmlspecialchars(ucfirst(str_replace('_',' ', $t))); ?></option>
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

        <div class="muted" style="margin-top: 10px;">
            Tip: Use Volunteer/Professional filters to quickly find accounts needing verification.
        </div>
    </div>
</div>

<!-- Quick Message Modal -->
<div id="quickMessageModal" style="display:none; position:fixed; top:0; left:0; right:0; bottom:0; background:rgba(0,0,0,0.5); z-index:1000; align-items:center; justify-content:center;">
    <div style="background:var(--bg-card); border-radius:16px; padding:24px; max-width:500px; width:90%; max-height:80vh; overflow-y:auto; box-shadow:0 10px 40px rgba(0,0,0,0.2); color:var(--text-primary);">
        <h2 style="margin:0 0 16px; font-size:1.25rem; color:var(--text-primary);">Send Message to User</h2>
        <form id="quickMessageForm" style="display:flex; flex-direction:column; gap:12px;">
            <input type="hidden" id="quickMessageUserId" value="">
            <div>
                <label style="display:block; font-weight:700; margin-bottom:6px; color:var(--text-primary);">To:</label>
                <div id="quickMessageUserName" style="padding:10px 12px; background:var(--border-soft); border-radius:8px; color:var(--text-primary);"></div>
            </div>
            <div>
                <label style="display:block; font-weight:700; margin-bottom:6px; color:var(--text-primary);">Message:</label>
                <textarea id="quickMessageContent" name="content" placeholder="Type your message..." rows="5" style="width:100%; padding:10px 12px; border:1px solid var(--border-soft); border-radius:8px; font-family:inherit; resize:vertical; font-size:0.95rem; background:var(--bg-input,#2a2a2a); color:var(--text-primary);"></textarea>
            </div>
            <div style="display:flex; gap:10px; justify-content:flex-end;">
                <button type="button" onclick="closeQuickMessage()" style="padding:10px 16px; border-radius:8px; border:1px solid var(--border-soft); background:transparent; cursor:pointer; font-weight:700; color:var(--text-primary);">Cancel</button>
                <button type="submit" style="padding:10px 16px; border-radius:8px; border:none; background:#39ff14; color:#071009; cursor:pointer; font-weight:700;">Send Message</button>
            </div>
            <div id="quickMessageStatus" style="display:none; padding:10px 12px; border-radius:8px; text-align:center; font-weight:700;"></div>
        </form>
    </div>
</div>

<script>
function openQuickMessage(userId, userName) {
    document.getElementById('quickMessageUserId').value = userId;
    document.getElementById('quickMessageUserName').textContent = userName;
    document.getElementById('quickMessageContent').value = '';
    document.getElementById('quickMessageStatus').style.display = 'none';
    document.getElementById('quickMessageModal').style.display = 'flex';
    document.getElementById('quickMessageContent').focus();
}

function closeQuickMessage() {
    document.getElementById('quickMessageModal').style.display = 'none';
}

document.getElementById('quickMessageForm').addEventListener('submit', async function(e) {
    e.preventDefault();
    const userId = document.getElementById('quickMessageUserId').value;
    const content = document.getElementById('quickMessageContent').value.trim();
    const statusDiv = document.getElementById('quickMessageStatus');
    
    if (!content) {
        statusDiv.style.display = 'block';
        statusDiv.style.background = 'rgba(200,50,50,0.1)';
        statusDiv.style.color = '#8b1f1f';
        statusDiv.textContent = 'Please enter a message.';
        return;
    }
    
    try {
        const response = await fetch('admin_send_message.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
            body: 'user_id=' + encodeURIComponent(userId) + '&content=' + encodeURIComponent(content)
        });
        const data = await response.json();
        
        if (data.success) {
            statusDiv.style.display = 'block';
            statusDiv.style.background = 'rgba(100,200,100,0.1)';
            statusDiv.style.color = '#2d5a2f';
            statusDiv.textContent = 'Message sent successfully!';
            document.getElementById('quickMessageContent').value = '';
            setTimeout(closeQuickMessage, 1500);
        } else {
            statusDiv.style.display = 'block';
            statusDiv.style.background = 'rgba(200,50,50,0.1)';
            statusDiv.style.color = '#8b1f1f';
            statusDiv.textContent = data.error || 'Failed to send message.';
        }
    } catch (err) {
        statusDiv.style.display = 'block';
        statusDiv.style.background = 'rgba(200,50,50,0.1)';
        statusDiv.style.color = '#8b1f1f';
        statusDiv.textContent = 'Error: ' + err.message;
    }
});

// Close modal when clicking outside
document.getElementById('quickMessageModal').addEventListener('click', function(e) {
    if (e.target === this) closeQuickMessage();
});
</script>

<?php
// updated by shuvo starts
ss_admin_ui_body_close();
// updated by shuvo ends
?>
</body>
</html>

<?php
// updated by shuvo ends
?>
