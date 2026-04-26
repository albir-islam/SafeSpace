<?php
// updated by shuvo starts

/**
 * Admin – Direct Messaging System
 * - Send direct messages to a single user (by user_id or email)
 * - Or send bulk messages to groups (with scheduling, expiry, priority)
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

function ss_admin_verify_csrf_dm(): void {
    $token = (string)($_POST['csrf_token'] ?? '');
    if ($token === '' || empty($_SESSION['admin_csrf_token']) || !hash_equals($_SESSION['admin_csrf_token'], $token)) {
        http_response_code(400);
        die('Invalid request.');
    }
}

function ss_datetime_local_to_mysql_dm(?string $dt): ?string {
    $dt = trim((string)$dt);
    if ($dt === '') { return null; }
    $dt = str_replace('T', ' ', $dt);
    if (strlen($dt) === 16) {
        $dt .= ':00';
    }
    return $dt;
}

function ss_generate_batch_id_dm(): string {
    try {
        return 'batch_' . bin2hex(random_bytes(8));
    } catch (Throwable $e) {
        return 'batch_' . uniqid('', true);
    }
}

$flash = get_flash_message();
$error_message = '';

// Strict category filters for bulk messaging
$categories = [
    'patient' => 'Patients',
    'volunteer' => 'Volunteers',
    'professional' => 'Professionals',
];

function ss_normalize_dm_category(?string $category): ?string {
    $category = strtolower(trim((string)$category));
    if ($category === '') { return null; }
    return in_array($category, ['patient', 'volunteer', 'professional'], true) ? $category : null;
}

function ss_fetch_user_for_dm(mysqli $conn, int $user_id, string $email, ?string $category_lock): ?array {
    if ($user_id <= 0 && $email === '') { return null; }

    if ($user_id > 0) {
        if ($category_lock !== null) {
            $stmt = $conn->prepare('SELECT user_id, full_name, username, email, user_type FROM users WHERE user_id = ? AND user_type = ? LIMIT 1');
            $stmt->bind_param('is', $user_id, $category_lock);
        } else {
            $stmt = $conn->prepare('SELECT user_id, full_name, username, email, user_type FROM users WHERE user_id = ? LIMIT 1');
            $stmt->bind_param('i', $user_id);
        }
    } else {
        if ($category_lock !== null) {
            $stmt = $conn->prepare('SELECT user_id, full_name, username, email, user_type FROM users WHERE email = ? AND user_type = ? LIMIT 1');
            $stmt->bind_param('ss', $email, $category_lock);
        } else {
            $stmt = $conn->prepare('SELECT user_id, full_name, username, email, user_type FROM users WHERE email = ? LIMIT 1');
            $stmt->bind_param('s', $email);
        }
    }

    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    return $row ?: null;
}

$prefill_user_id = (int)($_GET['user_id'] ?? 0);
$prefill_category_lock = ss_normalize_dm_category($_GET['category'] ?? null);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    ss_admin_verify_csrf_dm();

    $mode = (string)($_POST['mode'] ?? 'single');
    $title = trim((string)($_POST['title'] ?? ''));
    $message = trim((string)($_POST['message'] ?? ''));
    $priority = (string)($_POST['priority'] ?? 'low');
    $scheduled_at = ss_datetime_local_to_mysql_dm($_POST['scheduled_at'] ?? null);
    $expires_at = ss_datetime_local_to_mysql_dm($_POST['expires_at'] ?? null);

    if ($title === '' || $message === '') {
        $error_message = 'Title and message are required.';
    } elseif (!in_array($priority, ['low', 'medium', 'high'], true)) {
        $error_message = 'Invalid priority.';
    } elseif (!in_array($mode, ['single', 'bulk'], true)) {
        $error_message = 'Invalid mode.';
    } else {
        $admin_id = (int)get_admin_id();

        if ($mode === 'single') {
            $user_id = (int)($_POST['user_id'] ?? 0);
            $email = trim((string)($_POST['email'] ?? ''));
            $category_lock = ss_normalize_dm_category($_POST['category_lock'] ?? null);

            if ($user_id <= 0 && $email === '') {
                $error_message = 'Provide a user ID or email.';
            } else {
                $user = ss_fetch_user_for_dm($conn, $user_id, $email, $category_lock);
                if (empty($user)) {
                    $error_message = ($category_lock !== null)
                        ? 'User not found in the selected category.'
                        : 'User not found.';
                } else {
                    $user_id = (int)$user['user_id'];
                    add_notification(
                        $user_id,
                        'admin_direct_message',
                        $title,
                        $message,
                        'direct_message',
                        $priority,
                        false,
                        $scheduled_at,
                        $expires_at,
                        $admin_id,
                        null
                    );

                    set_flash_message('success', 'Direct message sent/queued successfully.');
                    redirect('direct_messages.php');
                }
            }
        } else {
            $category = ss_normalize_dm_category($_POST['category'] ?? null);
            if ($category === null) {
                $error_message = 'Please select a valid category (Patients/Volunteers/Professionals) for bulk messaging.';
            } else {
                $batch_id = ss_generate_batch_id_dm();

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
                        'admin_direct_message',
                        $title,
                        $message,
                        'direct_message',
                        $priority,
                        false,
                        $scheduled_at,
                        $expires_at,
                        $admin_id,
                        $batch_id
                    );
                    $sent_count++;
                }
                $stmt->close();

                set_flash_message('success', "Bulk direct message queued/sent to {$sent_count} users.");
                redirect('direct_messages.php');
            }
        }
    }
}

$page_title = 'Send Direct Message';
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
                <h2 style="margin:0; color: var(--text-primary);">Direct Messaging System</h2>
                <div style="color: var(--text-secondary);">Send a message to one user or a filtered group</div>
            </div>
            <div style="display:flex; gap:10px; flex-wrap:wrap;">
                <a class="btn" href="dashboard.php" style="background: var(--bg-card, #F8F9F7);">Back to Admin Dashboard</a>
                <a class="btn" href="announcements.php" style="background: var(--secondary-color); color:#fff;">Announcement System</a>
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

        <div class="card" style="padding: 1.25rem; border-radius: 16px; background: var(--bg-card, #F8F9F7); box-shadow: var(--shadow-sm);">
            <form method="post">
                <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrf_token); ?>">

                <div style="display:flex; gap: 16px; align-items:center; flex-wrap:wrap;">
                    <label style="font-weight:800;"><input type="radio" name="mode" value="single" checked> Single user</label>
                    <label style="font-weight:800;"><input type="radio" name="mode" value="bulk"> Bulk/group</label>
                </div>

                <div id="singleFields" style="margin-top: 12px; display:grid; grid-template-columns: 1fr 1fr; gap: 14px;">
                    <div>
                        <label style="display:block; font-weight:700; margin-bottom:6px;">User ID (single mode)</label>
                        <input id="userIdInput" type="number" name="user_id" min="1" placeholder="e.g. 12" value="<?php echo $prefill_user_id > 0 ? (int)$prefill_user_id : ''; ?>" style="width:100%; padding: 10px 12px; border-radius: 12px; border: 1px solid rgba(0,0,0,0.12);" />
                    </div>
                    <div>
                        <label style="display:block; font-weight:700; margin-bottom:6px;">Email (single mode)</label>
                        <input id="emailInput" type="email" name="email" placeholder="user@example.com" style="width:100%; padding: 10px 12px; border-radius: 12px; border: 1px solid rgba(0,0,0,0.12);" />
                    </div>
                </div>

                <div style="margin-top: 12px;">
                    <label style="display:block; font-weight:700; margin-bottom:6px;">Category lock (optional)</label>
                    <select id="categoryLock" name="category_lock" style="width:100%; padding: 10px 12px; border-radius: 12px; border: 1px solid rgba(0,0,0,0.12);">
                        <option value="">Any category</option>
                        <?php foreach ($categories as $key => $label): ?>
                            <option value="<?php echo htmlspecialchars($key); ?>" <?php echo ($prefill_category_lock === $key) ? 'selected' : ''; ?>><?php echo htmlspecialchars($label); ?></option>
                        <?php endforeach; ?>
                    </select>
                    <div style="color: var(--text-secondary); font-size: 0.85rem; margin-top:6px;">If set, ID/email lookup must match the selected category.</div>
                </div>

                <div id="userPreview" style="margin-top: 12px; padding: 12px; border-radius: 14px; background: rgba(0,0,0,0.03); border: 1px solid rgba(0,0,0,0.08);">
                    <div style="font-weight:900;">User lookup</div>
                    <div id="userPreviewText" style="color: var(--text-secondary); margin-top: 6px;">Enter a user ID (or email) to fetch the user name.</div>
                </div>

                <div id="bulkFields" style="margin-top: 12px; display:none;">
                    <label style="display:block; font-weight:700; margin-bottom:6px;">Bulk category (required)</label>
                    <select id="bulkCategory" name="category" style="width:100%; padding: 10px 12px; border-radius: 12px; border: 1px solid rgba(0,0,0,0.12);">
                        <option value="">Select category…</option>
                        <?php foreach ($categories as $key => $label): ?>
                            <option value="<?php echo htmlspecialchars($key); ?>"><?php echo htmlspecialchars($label); ?></option>
                        <?php endforeach; ?>
                    </select>
                    <div style="color: var(--text-secondary); font-size: 0.85rem; margin-top:6px;">Bulk messaging sends ONLY to the selected category. No free-text targeting.</div>
                </div>

                <div style="margin-top: 12px; display:grid; grid-template-columns: 1fr 1fr; gap: 14px;">
                    <div>
                        <label style="display:block; font-weight:700; margin-bottom:6px;">Priority</label>
                        <select name="priority" required style="width:100%; padding: 10px 12px; border-radius: 12px; border: 1px solid rgba(0,0,0,0.12);">
                            <option value="low">Low</option>
                            <option value="medium">Medium</option>
                            <option value="high">High</option>
                        </select>
                    </div>
                    <div>
                        <label style="display:block; font-weight:700; margin-bottom:6px;">Schedule (optional)</label>
                        <input type="datetime-local" name="scheduled_at" style="width:100%; padding: 10px 12px; border-radius: 12px; border: 1px solid rgba(0,0,0,0.12);" />
                    </div>
                    <div>
                        <label style="display:block; font-weight:700; margin-bottom:6px;">Expiry (optional)</label>
                        <input type="datetime-local" name="expires_at" style="width:100%; padding: 10px 12px; border-radius: 12px; border: 1px solid rgba(0,0,0,0.12);" />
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

                <div style="margin-top: 18px; display:flex; gap:10px; flex-wrap:wrap;">
                    <button id="sendBtn" class="btn" type="submit" style="background: var(--primary-color); color:#fff;">Send Message</button>
                    <a class="btn" href="dashboard.php" style="background: var(--bg-card, #F8F9F7);">Cancel</a>
                </div>
            </form>
        </div>

        <script>
            // updated by shuvo starts
            (function() {
                const modeRadios = Array.from(document.querySelectorAll('input[name="mode"]'));
                const singleFields = document.getElementById('singleFields');
                const bulkFields = document.getElementById('bulkFields');
                const userPreview = document.getElementById('userPreview');
                const userPreviewText = document.getElementById('userPreviewText');
                const userIdInput = document.getElementById('userIdInput');
                const emailInput = document.getElementById('emailInput');
                const categoryLock = document.getElementById('categoryLock');
                const bulkCategory = document.getElementById('bulkCategory');
                const sendBtn = document.getElementById('sendBtn');

                let lookupTimer = null;
                let lastLookupKey = '';
                let validSingleUser = false;

                function currentMode() {
                    const checked = modeRadios.find(r => r.checked);
                    return checked ? checked.value : 'single';
                }

                function setModeUI() {
                    const mode = currentMode();
                    if (mode === 'bulk') {
                        bulkFields.style.display = 'block';
                        userPreview.style.display = 'none';
                        // Keep single inputs visible but disable to avoid accidental targeting
                        singleFields.querySelectorAll('input').forEach(i => i.disabled = true);
                        emailInput.disabled = true;
                        userIdInput.disabled = true;
                        categoryLock.disabled = true;
                        validSingleUser = true; // bulk doesn't require single validation
                        sendBtn.disabled = false;
                    } else {
                        bulkFields.style.display = 'none';
                        userPreview.style.display = 'block';
                        singleFields.querySelectorAll('input').forEach(i => i.disabled = false);
                        emailInput.disabled = false;
                        userIdInput.disabled = false;
                        categoryLock.disabled = false;
                        validSingleUser = false;
                        validateSingle();
                    }
                }

                function validateBulk() {
                    if (currentMode() !== 'bulk') return;
                    const cat = (bulkCategory.value || '').trim();
                    sendBtn.disabled = (cat === '');
                }

                function renderStatus(type, text) {
                    const colors = {
                        ok: '#15803d',
                        warn: '#b45309',
                        err: '#b91c1c',
                        info: 'var(--text-secondary)'
                    };
                    userPreviewText.style.color = colors[type] || colors.info;
                    userPreviewText.textContent = text;
                }

                async function doLookup(params) {
                    const qs = new URLSearchParams(params);
                    const key = qs.toString();
                    if (key === lastLookupKey) return;
                    lastLookupKey = key;

                    renderStatus('info', 'Checking user…');
                    try {
                        const res = await fetch('user_lookup_api.php?' + key, { credentials: 'same-origin' });
                        const data = await res.json();
                        if (!data || !data.ok) {
                            validSingleUser = false;
                            renderStatus('err', (params.category ? 'User not found in selected category.' : 'User not found.'));
                            sendBtn.disabled = true;
                            return;
                        }
                        const u = data.user;
                        validSingleUser = true;
                        renderStatus('ok', `Found: ${u.name} (ID ${u.user_id}) • ${u.user_type}`);
                        sendBtn.disabled = false;
                    } catch (e) {
                        validSingleUser = false;
                        renderStatus('err', 'Lookup failed. Please try again.');
                        sendBtn.disabled = true;
                    }
                }

                function validateSingle() {
                    if (currentMode() !== 'single') return;
                    const uid = parseInt(userIdInput.value || '0', 10);
                    const email = (emailInput.value || '').trim();
                    const cat = (categoryLock.value || '').trim();

                    if (!uid && !email) {
                        validSingleUser = false;
                        renderStatus('info', 'Enter a user ID (or email) to fetch the user name.');
                        sendBtn.disabled = true;
                        return;
                    }

                    const params = {};
                    if (uid > 0) {
                        params.user_id = String(uid);
                    } else {
                        params.email = email;
                    }
                    if (cat) {
                        params.category = cat;
                    }
                    doLookup(params);
                }

                function debounceValidateSingle() {
                    if (lookupTimer) clearTimeout(lookupTimer);
                    lookupTimer = setTimeout(validateSingle, 250);
                }

                modeRadios.forEach(r => r.addEventListener('change', () => {
                    setModeUI();
                    validateBulk();
                }));
                userIdInput.addEventListener('input', debounceValidateSingle);
                emailInput.addEventListener('input', debounceValidateSingle);
                categoryLock.addEventListener('change', debounceValidateSingle);
                bulkCategory.addEventListener('change', validateBulk);

                // Initial
                setModeUI();
                validateBulk();
                if (userIdInput.value) {
                    validateSingle();
                }
            })();
            // updated by shuvo ends
        </script>

        <div style="margin-top: 14px; color: var(--text-secondary); font-size: 0.9rem;">
            Note: Direct messages are stored in the existing notifications system and will appear in the user notifications page.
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
