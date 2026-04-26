<?php
// updated by shuvo (start)
/**
 * Safe Space - Admin Dashboard (Placeholder)
 * Main dashboard for administrators
 */

require_once '../config/config.php';

// Check if admin is logged in
if (!is_admin_logged_in()) {
    redirect('../auth/admin_login.php');
}

// Check session timeout
if (!check_session_timeout()) {
    set_flash_message('warning', 'Your session has expired. Please login again.');
    redirect('../auth/admin_login.php');
}

$admin_id = get_admin_id();
$admin_name = $_SESSION['admin_name'];
$admin_role = $_SESSION['admin_role'];

// updated by shuvo starts
$page_title = 'Admin Dashboard';

// KPI / badge counts (read-only)
$total_admins = 0;
$total_users = 0;
$pending_reports = 0;
$pending_community_requests = 0;
$total_professionals = 0;
$total_volunteers = 0;
$total_forum_posts = 0;
$total_blog_posts = 0;

try {
    $db = Database::getInstance();
    $conn = $db->getConnection();

    $total_admins = (int)($conn->query('SELECT COUNT(*) AS c FROM admins')?->fetch_assoc()['c'] ?? 0);
    $total_users = (int)($conn->query('SELECT COUNT(*) AS c FROM users')?->fetch_assoc()['c'] ?? 0);
    $total_professionals = (int)($conn->query("SELECT COUNT(*) AS c FROM users WHERE user_type = 'professional'")?->fetch_assoc()['c'] ?? 0);
    $total_volunteers = (int)($conn->query("SELECT COUNT(*) AS c FROM users WHERE user_type = 'volunteer'")?->fetch_assoc()['c'] ?? 0);
    $total_forum_posts = (int)($conn->query("SELECT COUNT(*) AS c FROM forum_posts WHERE status <> 'deleted'")?->fetch_assoc()['c'] ?? 0);
    $total_blog_posts = (int)($conn->query("SELECT COUNT(*) AS c FROM blog_posts WHERE status <> 'deleted'")?->fetch_assoc()['c'] ?? 0);

    $pending_reports = (int)($conn->query("SELECT COUNT(*) AS c FROM content_reports WHERE status = 'pending'")?->fetch_assoc()['c'] ?? 0);
    $pending_community_requests = (int)($conn->query("SELECT COUNT(*) AS c FROM community_requests WHERE (status = 'pending' OR status IS NULL)")?->fetch_assoc()['c'] ?? 0);
} catch (Throwable $e) {
    // Keep defaults; dashboard must still render.
}
// updated by shuvo ends

// updated by shuvo starts
require_once __DIR__ . '/includes/admin_ui.php';
ss_admin_ui_start($page_title, [
    'adminName' => (string)$admin_name,
    'badges' => [
        'reports' => (int)$pending_reports,
        'community_requests' => (int)$pending_community_requests,
    ],
]);
// updated by shuvo ends
?>

<div class="ss-admin-pagehead">
    <div>
        <h1 class="ss-admin-h1">Admin Dashboard</h1>
        <div class="ss-admin-sub">Welcome, <strong><?php echo htmlspecialchars((string)$admin_name); ?></strong> (<?php echo htmlspecialchars((string)ucfirst((string)$admin_role)); ?>)</div>
    </div>
    <div class="ss-admin-pagehead-actions">
        <a href="active_users.php" class="btn btn-primary">Active Users</a>
        <a href="../dashboard/logout.php" class="btn btn-ghost">Logout</a>
    </div>
</div>

<div class="ss-admin-kpis">
    <a class="ss-admin-card ss-admin-kpi" href="admins.php">
        <div class="ss-admin-kpi-label">Total Admins</div>
        <div class="ss-admin-kpi-value"><?php echo (int)$total_admins; ?></div>
        <div class="ss-admin-kpi-meta">Manage admin accounts</div>
    </a>
    <a class="ss-admin-card ss-admin-kpi" href="users.php">
        <div class="ss-admin-kpi-label">Total Users</div>
        <div class="ss-admin-kpi-value"><?php echo (int)$total_users; ?></div>
        <div class="ss-admin-kpi-meta">Search and manage users</div>
    </a>
    <a class="ss-admin-card ss-admin-kpi" href="reports.php">
        <div class="ss-admin-kpi-label">Pending Reports</div>
        <div class="ss-admin-kpi-value"><?php echo (int)$pending_reports; ?></div>
        <div class="ss-admin-kpi-meta">Moderation inbox</div>
    </a>
    <a class="ss-admin-card ss-admin-kpi" href="community_requests.php">
        <div class="ss-admin-kpi-label">Pending Approvals</div>
        <div class="ss-admin-kpi-value"><?php echo (int)$pending_community_requests; ?></div>
        <div class="ss-admin-kpi-meta">Community requests</div>
    </a>
    <a class="ss-admin-card ss-admin-kpi" href="users.php?role=professional">
        <div class="ss-admin-kpi-label">Professionals</div>
        <div class="ss-admin-kpi-value"><?php echo (int)$total_professionals; ?></div>
        <div class="ss-admin-kpi-meta">Review verification</div>
    </a>
    <a class="ss-admin-card ss-admin-kpi" href="users.php?role=volunteer">
        <div class="ss-admin-kpi-label">Volunteers</div>
        <div class="ss-admin-kpi-value"><?php echo (int)$total_volunteers; ?></div>
        <div class="ss-admin-kpi-meta">Approve / manage</div>
    </a>
    <a class="ss-admin-card ss-admin-kpi" href="forum_posts.php">
        <div class="ss-admin-kpi-label">Forum Posts</div>
        <div class="ss-admin-kpi-value"><?php echo (int)$total_forum_posts; ?></div>
        <div class="ss-admin-kpi-meta">Moderate forum</div>
    </a>
    <a class="ss-admin-card ss-admin-kpi" href="blog_posts.php">
        <div class="ss-admin-kpi-label">Blog Posts</div>
        <div class="ss-admin-kpi-value"><?php echo (int)$total_blog_posts; ?></div>
        <div class="ss-admin-kpi-meta">Moderate blogs</div>
    </a>
</div>

<div class="ss-admin-section-grid">
    <div class="ss-admin-card ss-admin-section">
        <h3 class="ss-admin-section-title">User Management</h3>
        <div class="ss-admin-section-desc">Manage user accounts, verify professionals, approve volunteers.</div>
        <div class="ss-admin-section-actions">
            <a class="btn btn-primary" href="users.php">Open Users</a>
            <a class="btn btn-ghost" href="volunteer_applications.php">Review Volunteer Applications</a>
        </div>
    </div>

    <div class="ss-admin-card ss-admin-section">
        <h3 class="ss-admin-section-title">Messaging &amp; Announcements</h3>
        <div class="ss-admin-section-desc">Send announcements and direct messages with scheduling, expiry, priority, and read tracking.</div>
        <div class="ss-admin-section-actions">
            <a class="btn btn-primary" href="announcements.php">Send Announcement</a>
            <a class="btn btn-ghost" href="direct_messages.php">Send Direct Message</a>
        </div>
    </div>

    <div class="ss-admin-card ss-admin-section">
        <h3 class="ss-admin-section-title">Community Management</h3>
        <div class="ss-admin-section-desc">Review community creation requests and volunteer needs.</div>
        <div class="ss-admin-section-actions">
            <a class="btn btn-primary" href="community_requests.php">Review Community Requests<?php if ($pending_community_requests > 0): ?> (<?php echo (int)$pending_community_requests; ?> pending)<?php endif; ?></a>
            <a class="btn btn-ghost" href="community_volunteer_needs.php">Review Volunteer Needs</a>
        </div>
    </div>

    <div class="ss-admin-card ss-admin-section">
        <h3 class="ss-admin-section-title">Content Moderation</h3>
        <div class="ss-admin-section-desc">Review forum/blog content and handle reports.</div>
        <div class="ss-admin-section-actions">
            <a class="btn btn-primary" href="reports.php">View Reports<?php if ($pending_reports > 0): ?> (<?php echo (int)$pending_reports; ?> pending)<?php endif; ?></a>
            <a class="btn btn-ghost" href="forum_posts.php">Manage Forum Posts</a>
            <a class="btn btn-ghost" href="blog_posts.php">Manage Blog Posts</a>
        </div>
    </div>

    <div class="ss-admin-card ss-admin-section">
        <h3 class="ss-admin-section-title">Analytics &amp; Reports</h3>
        <div class="ss-admin-section-desc">View platform statistics, user engagement, and generate reports.</div>
        <div class="ss-admin-section-actions">
            <a class="btn btn-primary" href="reports.php">Open Reports</a>
        </div>
    </div>

    <div class="ss-admin-card ss-admin-section">
        <h3 class="ss-admin-section-title">System Settings</h3>
        <div class="ss-admin-section-desc">Configure platform settings, security, and notifications.</div>
        <div class="ss-admin-section-actions">
            <a class="btn btn-primary" href="system_settings.php">Open Settings</a>
        </div>
    </div>

    <div class="ss-admin-card ss-admin-section">
        <h3 class="ss-admin-section-title">Analytics &amp; Insights</h3>
        <div class="ss-admin-section-desc">View detailed platform analytics and engagement insights.</div>
        <div class="ss-admin-section-actions">
            <a class="btn btn-primary" href="analytics.php">Open Analytics</a>
        </div>
    </div>

    <div class="ss-admin-card ss-admin-section">
        <h3 class="ss-admin-section-title">Recent Activity</h3>
        <div class="ss-admin-section-desc">Activity log will appear here showing user registrations, logins, and system events.</div>
        <div class="ss-admin-section-actions">
            <a class="btn btn-primary" href="recent_activity.php">Open Activity Log</a>
        </div>
    </div>
</div>

<?php
// updated by shuvo starts
ss_admin_ui_end();
// updated by shuvo ends
?>
