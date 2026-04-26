<?php
require_once '../config/config.php';
require_admin();
check_session_timeout();

$admin_name = (string)($_SESSION['admin_name'] ?? 'Admin');
$page_title = 'System Settings';

$db = Database::getInstance();
$conn = $db->getConnection();

$settings = [
    'timezone' => (string)(date_default_timezone_get() ?: 'UTC'),
    'php_version' => (string)PHP_VERSION,
    'session_timeout_minutes' => (int)($_ENV['SESSION_TIMEOUT_MINUTES'] ?? 30),
    'mail_enabled' => function_exists('mail') ? 'Enabled' : 'Disabled',
];

$hasUsers = false;
$hasAdmins = false;
$hasReports = false;
$hasAnnouncements = false;

try {
    $tbl = $conn->query("SHOW TABLES LIKE 'users'");
    $hasUsers = ($tbl && $tbl->num_rows > 0);
    if ($tbl) { $tbl->free(); }

    $tbl = $conn->query("SHOW TABLES LIKE 'admins'");
    $hasAdmins = ($tbl && $tbl->num_rows > 0);
    if ($tbl) { $tbl->free(); }

    $tbl = $conn->query("SHOW TABLES LIKE 'content_reports'");
    $hasReports = ($tbl && $tbl->num_rows > 0);
    if ($tbl) { $tbl->free(); }

    $tbl = $conn->query("SHOW TABLES LIKE 'notifications'");
    $hasAnnouncements = ($tbl && $tbl->num_rows > 0);
    if ($tbl) { $tbl->free(); }
} catch (Throwable $e) {
    // Keep defaults; page remains accessible.
}

require_once __DIR__ . '/includes/admin_ui.php';
ss_admin_ui_start($page_title, [
    'adminName' => $admin_name,
]);
?>

<div class="ss-admin-pagehead">
    <div>
        <h1 class="ss-admin-h1">System Settings</h1>
        <div class="ss-admin-sub">Operational settings and quick admin controls.</div>
    </div>
</div>

<div class="ss-admin-section-grid">
    <div class="ss-admin-card ss-admin-section">
        <h3 class="ss-admin-section-title">Runtime</h3>
        <div class="ss-admin-section-desc">Current environment values used by the admin panel.</div>
        <div class="ss-admin-section-actions" style="display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:12px;">
            <div><strong>Timezone:</strong> <?php echo htmlspecialchars($settings['timezone']); ?></div>
            <div><strong>PHP:</strong> <?php echo htmlspecialchars($settings['php_version']); ?></div>
            <div><strong>Session Timeout:</strong> <?php echo (int)$settings['session_timeout_minutes']; ?> min</div>
            <div><strong>Mail:</strong> <?php echo htmlspecialchars($settings['mail_enabled']); ?></div>
        </div>
    </div>

    <div class="ss-admin-card ss-admin-section">
        <h3 class="ss-admin-section-title">Modules</h3>
        <div class="ss-admin-section-desc">Health check for key tables powering admin features.</div>
        <div class="ss-admin-section-actions" style="display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:12px;">
            <div><strong>Users:</strong> <?php echo $hasUsers ? 'Available' : 'Missing'; ?></div>
            <div><strong>Admins:</strong> <?php echo $hasAdmins ? 'Available' : 'Missing'; ?></div>
            <div><strong>Reports:</strong> <?php echo $hasReports ? 'Available' : 'Missing'; ?></div>
            <div><strong>Announcements:</strong> <?php echo $hasAnnouncements ? 'Available' : 'Missing'; ?></div>
        </div>
    </div>

    <div class="ss-admin-card ss-admin-section">
        <h3 class="ss-admin-section-title">Quick Controls</h3>
        <div class="ss-admin-section-desc">Jump to existing admin modules for configuration tasks.</div>
        <div class="ss-admin-section-actions">
            <a class="btn btn-primary" href="admins.php">Manage Admin Accounts</a>
            <a class="btn btn-ghost" href="announcements.php">Notification Settings</a>
            <a class="btn btn-ghost" href="reports.php">Moderation Settings</a>
        </div>
    </div>
</div>

<?php ss_admin_ui_end(); ?>
