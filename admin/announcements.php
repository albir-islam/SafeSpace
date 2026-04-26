<?php
// updated by shuvo starts

/**
 * Admin – Announcement System
 * - Send announcements to groups of users
 * - Supports priority, important flag, scheduling, and expiry
 * - Persists per-user read/unread via notifications table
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

function ss_admin_verify_csrf_announce(): void {
    $token = (string)($_POST['csrf_token'] ?? '');
    if ($token === '' || empty($_SESSION['admin_csrf_token']) || !hash_equals($_SESSION['admin_csrf_token'], $token)) {
        http_response_code(400);
        die('Invalid request.');
    }
}

function ss_datetime_local_to_mysql(?string $dt): ?string {
    $dt = trim((string)$dt);
    if ($dt === '') { return null; }
    // Expected: YYYY-MM-DDTHH:MM (datetime-local)
    $dt = str_replace('T', ' ', $dt);
    if (strlen($dt) === 16) {
        $dt .= ':00';
    }
    return $dt;
}

function ss_generate_batch_id(): string {
    try {
        return 'batch_' . bin2hex(random_bytes(8));
    } catch (Throwable $e) {
        return 'batch_' . uniqid('', true);
    }
}

$flash = get_flash_message();
$sent_count = null;
$error_message = '';

// Strict category filters for announcements
$categories = [
    'patient' => 'Patients',
    'volunteer' => 'Volunteers',
    'professional' => 'Professionals',
];

function ss_normalize_announcement_category(?string $category): ?string {
    $category = strtolower(trim((string)$category));
    if ($category === '') { return null; }
    return in_array($category, ['patient', 'volunteer', 'professional'], true) ? $category : null;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    ss_admin_verify_csrf_announce();

    $category = ss_normalize_announcement_category($_POST['category'] ?? null);
    $title = trim((string)($_POST['title'] ?? ''));
    $message = trim((string)($_POST['message'] ?? ''));
    $priority = (string)($_POST['priority'] ?? 'low');
    $is_important = !empty($_POST['is_important']);
    $scheduled_at = ss_datetime_local_to_mysql($_POST['scheduled_at'] ?? null);
    $expires_at = ss_datetime_local_to_mysql($_POST['expires_at'] ?? null);

    if ($category === null) {
        $error_message = 'Please select a valid category (Patients/Volunteers/Professionals).';
    } elseif ($title === '' || $message === '') {
        $error_message = 'Title and message are required.';
    } elseif (!in_array($priority, ['low', 'medium', 'high'], true)) {
        $error_message = 'Invalid priority.';
    } else {
        $admin_id = (int)get_admin_id();
        $batch_id = ss_generate_batch_id();

        $sent_count = 0;
        $stmt = $conn->prepare('SELECT user_id FROM users WHERE is_active = 1 AND user_type = ?');
        $stmt->bind_param('s', $category);
        $stmt->execute();
        $result = $stmt->get_result();
        while ($row = $result->fetch_assoc()) {
            $uid = (int)$row['user_id'];
            if ($uid <= 0) { continue; }
            add_notification(
                $uid,
                'admin_announcement',
                $title,
                $message,
                'announcement',
                $priority,
                $is_important,
                $scheduled_at,
                $expires_at,
                $admin_id,
                $batch_id
            );
            $sent_count++;
        }
        $stmt->close();

        set_flash_message('success', "Announcement queued/sent to {$sent_count} users.");
        redirect('announcements.php');
    }
}

$page_title = 'Send Announcement';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <title><?php echo htmlspecialchars($page_title); ?> | Safe Space Admin</title>
    <link rel="stylesheet" href="../assets/css/styles.css">
    <?php // updated by shuvo starts ?>
    <link rel="stylesheet" href="../assets/css/admin-ui.css">
    <?php // updated by shuvo ends ?>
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
    <div style="max-width: 980px; margin: 0 auto;">
        <div style="display:flex; align-items:center; justify-content:space-between; gap:12px; flex-wrap:wrap; margin-bottom: 1rem;">
            <div>
                <h2 style="margin:0; color: var(--text-primary);">Announcement System</h2>
                <div style="color: var(--text-secondary);">Send announcements to groups of users</div>
            </div>
            <div style="display:flex; gap:10px; flex-wrap:wrap;">
                <a class="btn" href="dashboard.php" style="background: rgba(16, 27, 21, 0.65); border: 1px solid rgba(240, 247, 244, 0.12); color: var(--text-primary);">Back to Admin Dashboard</a>
                <a class="btn" href="direct_messages.php" style="background: var(--secondary-color); color:#fff;">Direct Messaging</a>
            </div>
        </div>

        <?php if (!empty($flash)): ?>
            <div class="alert alert-<?php echo htmlspecialchars($flash['type']); ?>" style="margin-bottom: 1rem;">
                <?php echo htmlspecialchars($flash['message']); ?>
            </div>
        <?php endif; ?>

        <?php if ($error_message !== ''): ?>
            <div class="alert alert-error" style="margin-bottom: 1rem;">
                <?php echo htmlspecialchars($error_message); ?>
            </div>
        <?php endif; ?>

        <div class="card" style="padding: 1.25rem; border-radius: 16px; background: rgba(16, 27, 21, 0.92); box-shadow: var(--shadow-sm); border: 1px solid rgba(240, 247, 244, 0.12);">
            <form method="post">
                <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrf_token); ?>">

                <div style="display:grid; grid-template-columns: 1fr 1fr; gap: 14px;">
                    <div>
                        <label style="display:block; font-weight:700; margin-bottom:6px;">Target category (required)</label>
                        <select name="category" required style="width:100%; padding: 10px 12px; border-radius: 12px; border: 1px solid rgba(240, 247, 244, 0.12); background: rgba(16, 27, 21, 0.65); color: var(--text-primary);">
                            <option value="">Select category…</option>
                            <?php foreach ($categories as $key => $label): ?>
                                <option value="<?php echo htmlspecialchars($key); ?>"><?php echo htmlspecialchars($label); ?></option>
                            <?php endforeach; ?>
                        </select>
                        <div style="color: var(--text-secondary); font-size: 0.85rem; margin-top:6px;">Announcement will be sent ONLY to the selected category.</div>
                    </div>

                    <div>
                        <label style="display:block; font-weight:700; margin-bottom:6px;">Priority</label>
                        <select name="priority" required style="width:100%; padding: 10px 12px; border-radius: 12px; border: 1px solid rgba(240, 247, 244, 0.12); background: rgba(16, 27, 21, 0.65); color: var(--text-primary);">
                            <option value="low">Low</option>
                            <option value="medium">Medium</option>
                            <option value="high">High</option>
                        </select>
                    </div>

                    <div>
                        <label style="display:block; font-weight:700; margin-bottom:6px;">Schedule (optional)</label>
                        <input type="datetime-local" name="scheduled_at" style="width:100%; padding: 10px 12px; border-radius: 12px; border: 1px solid rgba(0,0,0,0.12);" />
                        <div style="color: var(--text-secondary); font-size: 0.85rem; margin-top:6px;">If set, users won’t see it before this time.</div>
                    </div>

                    <div>
                        <label style="display:block; font-weight:700; margin-bottom:6px;">Expiry (optional)</label>
                        <input type="datetime-local" name="expires_at" style="width:100%; padding: 10px 12px; border-radius: 12px; border: 1px solid rgba(0,0,0,0.12);" />
                        <div style="color: var(--text-secondary); font-size: 0.85rem; margin-top:6px;">After expiry it won’t appear for users.</div>
                    </div>
                </div>

                <div style="margin-top: 14px;">
                    <label style="display:block; font-weight:700; margin-bottom:6px;">Title</label>
                    <input type="text" name="title" maxlength="150" required style="width:100%; padding: 10px 12px; border-radius: 12px; border: 1px solid rgba(0,0,0,0.12);" />
                </div>

                <div style="margin-top: 14px;">
                    <label style="display:block; font-weight:700; margin-bottom:6px;">Message</label>
                    <textarea name="message" rows="6" required style="width:100%; padding: 10px 12px; border-radius: 12px; border: 1px solid rgba(0,0,0,0.12);"></textarea>
                </div>

                <div style="margin-top: 14px; display:flex; align-items:center; gap:10px;">
                    <input id="is_important" type="checkbox" name="is_important" value="1" />
                    <label for="is_important" style="font-weight:800;">Mark as important (highlighted)</label>
                </div>

                <div style="margin-top: 18px; display:flex; gap:10px; flex-wrap:wrap;">
                    <button class="btn" type="submit" style="background: var(--primary-color); color:#fff;">Send Announcement</button>
                    <a class="btn" href="dashboard.php" style="background: var(--bg-card, #F8F9F7);">Cancel</a>
                </div>
            </form>
        </div>

        <div style="margin-top: 14px; color: var(--text-secondary); font-size: 0.9rem;">
            Note: Announcements are stored in the existing notifications system and will appear on the user notifications page.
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
// updated by shuvo ends
