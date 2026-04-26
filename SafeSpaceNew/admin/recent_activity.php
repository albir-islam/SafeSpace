<?php
require_once '../config/config.php';
require_admin();
check_session_timeout();

$admin_name = (string)($_SESSION['admin_name'] ?? 'Admin');
$page_title = 'Recent Activity';

$db = Database::getInstance();
$conn = $db->getConnection();

function ss_admin_table_exists(mysqli $conn, string $table): bool {
    try {
        $safe = $conn->real_escape_string($table);
        $res = $conn->query("SHOW TABLES LIKE '{$safe}'");
        $ok = ($res && $res->num_rows > 0);
        if ($res) { $res->free(); }
        return $ok;
    } catch (Throwable $e) {
        return false;
    }
}

$rows = [];

if (ss_admin_table_exists($conn, 'activity_log')) {
    $stmt = $conn->prepare("\n        SELECT\n            created_at AS happened_at,\n            COALESCE(action, 'activity') AS event_name,\n            COALESCE(details, '') AS event_details\n        FROM activity_log\n        ORDER BY created_at DESC\n        LIMIT 80\n    ");
    if ($stmt) {
        $stmt->execute();
        $res = $stmt->get_result();
        while ($r = $res->fetch_assoc()) {
            $rows[] = [
                'time' => (string)($r['happened_at'] ?? ''),
                'event' => (string)($r['event_name'] ?? 'activity'),
                'details' => (string)($r['event_details'] ?? ''),
            ];
        }
        $stmt->close();
    }
}

if (!$rows) {
    $fallbackSql = [];

    if (ss_admin_table_exists($conn, 'users')) {
        $fallbackSql[] = "SELECT created_at AS happened_at, 'user_registered' AS event_name, CONCAT('New account: ', COALESCE(full_name, username, 'User')) AS event_details FROM users";
    }
    if (ss_admin_table_exists($conn, 'forum_posts')) {
        $fallbackSql[] = "SELECT created_at AS happened_at, 'forum_post' AS event_name, CONCAT('Forum post: ', LEFT(COALESCE(title, ''), 80)) AS event_details FROM forum_posts WHERE status <> 'deleted'";
    }
    if (ss_admin_table_exists($conn, 'blog_posts')) {
        $fallbackSql[] = "SELECT created_at AS happened_at, 'blog_post' AS event_name, CONCAT('Blog post: ', LEFT(COALESCE(title, ''), 80)) AS event_details FROM blog_posts WHERE status <> 'deleted'";
    }
    if (ss_admin_table_exists($conn, 'content_reports')) {
        $fallbackSql[] = "SELECT created_at AS happened_at, 'content_report' AS event_name, CONCAT('Report: ', content_type, ' #', content_id) AS event_details FROM content_reports";
    }

    if ($fallbackSql) {
        $sql = "SELECT * FROM (" . implode(" UNION ALL ", $fallbackSql) . ") x ORDER BY happened_at DESC LIMIT 80";
        $res = $conn->query($sql);
        if ($res) {
            while ($r = $res->fetch_assoc()) {
                $rows[] = [
                    'time' => (string)($r['happened_at'] ?? ''),
                    'event' => (string)($r['event_name'] ?? 'activity'),
                    'details' => (string)($r['event_details'] ?? ''),
                ];
            }
            $res->free();
        }
    }
}

require_once __DIR__ . '/includes/admin_ui.php';
ss_admin_ui_start($page_title, [
    'adminName' => $admin_name,
]);
?>

<div class="ss-admin-pagehead">
    <div>
        <h1 class="ss-admin-h1">Recent Activity</h1>
        <div class="ss-admin-sub">Latest platform events for quick admin review.</div>
    </div>
</div>

<div class="ss-admin-card ss-admin-section">
    <h3 class="ss-admin-section-title">Activity Stream</h3>
    <div class="ss-admin-section-desc">Showing the most recent 80 events.</div>

    <?php if (empty($rows)): ?>
        <div class="ss-admin-empty">No activity available yet.</div>
    <?php else: ?>
        <div style="overflow-x:auto;">
            <table class="ss-admin-table">
                <thead>
                    <tr>
                        <th style="width:220px;">Time</th>
                        <th style="width:180px;">Event</th>
                        <th>Details</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($rows as $row): ?>
                        <tr>
                            <td><?php echo htmlspecialchars((string)$row['time']); ?></td>
                            <td><?php echo htmlspecialchars((string)$row['event']); ?></td>
                            <td><?php echo htmlspecialchars((string)$row['details']); ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>

<?php ss_admin_ui_end(); ?>
