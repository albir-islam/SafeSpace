<?php
// updated by shuvo (start)

require_once '../config/config.php';
require_admin();
check_session_timeout();

$page_title = 'Analytics & Insights';

$db = Database::getInstance();
$conn = $db->getConnection();

function ss_table_exists(mysqli $conn, string $tableName): bool {
    try {
        $safe = $conn->real_escape_string($tableName);
        $res = $conn->query("SHOW TABLES LIKE '{$safe}'");
        $ok = ($res && $res->num_rows > 0);
        if ($res) {
            $res->free();
        }
        return $ok;
    } catch (Throwable $e) {
        return false;
    }
}

function ss_build_date_labels(int $days): array {
    $labels = [];
    $start = new DateTime('today');
    $start->modify('-' . ($days - 1) . ' days');
    for ($i = 0; $i < $days; $i++) {
        $d = clone $start;
        $d->modify('+' . $i . ' days');
        $labels[] = $d->format('Y-m-d');
    }
    return $labels;
}

function ss_series_from_rows(array $labels, array $rows, string $dateKey, string $valueKey): array {
    $map = [];
    foreach ($rows as $r) {
        $map[(string)$r[$dateKey]] = (int)$r[$valueKey];
    }
    $series = [];
    foreach ($labels as $lab) {
        $series[] = (int)($map[$lab] ?? 0);
    }
    return $series;
}

function ss_pct_change(int $curr, int $prev): ?float {
    if ($prev <= 0) return null;
    return (($curr - $prev) / $prev) * 100.0;
}

$days = 30;
$labels = ss_build_date_labels($days);
$sinceDays = $days - 1;

// ---------- Daily Active Users (DAU) ----------
$dauRows = [];
$hasActivityLog = ss_table_exists($conn, 'activity_log');
if ($hasActivityLog) {
    $stmt = $conn->prepare(
        "SELECT DATE(created_at) AS d, COUNT(DISTINCT user_id) AS c\n         FROM activity_log\n         WHERE user_id IS NOT NULL AND created_at >= (CURDATE() - INTERVAL ? DAY)\n         GROUP BY DATE(created_at)\n         ORDER BY d ASC"
    );
    if ($stmt) {
        $stmt->bind_param('i', $sinceDays);
        $stmt->execute();
        $res = $stmt->get_result();
        while ($row = $res->fetch_assoc()) { $dauRows[] = $row; }
        $stmt->close();
    }
}
$dauSeries = ss_series_from_rows($labels, $dauRows, 'd', 'c');

// ---------- KPIs (last 7 days) ----------
$kpi = [
    'dau_7d' => 0,
    'dau_prev_7d' => 0,
    'forum_posts_7d' => 0,
    'forum_replies_7d' => 0,
    'blog_posts_7d' => 0,
    'blog_comments_7d' => 0,
];

if ($hasActivityLog) {
    $sql = "SELECT\n                SUM(CASE WHEN created_at >= (CURDATE() - INTERVAL 6 DAY) THEN 1 ELSE 0 END) AS last_7d,\n                SUM(CASE WHEN created_at BETWEEN (CURDATE() - INTERVAL 13 DAY) AND (CURDATE() - INTERVAL 7 DAY) THEN 1 ELSE 0 END) AS prev_7d\n            FROM (\n                SELECT DISTINCT user_id, DATE(created_at) AS d, MAX(created_at) AS created_at\n                FROM activity_log\n                WHERE user_id IS NOT NULL AND created_at >= (CURDATE() - INTERVAL 13 DAY)\n                GROUP BY user_id, DATE(created_at)\n            ) x";
    $res = $conn->query($sql);
    if ($res) {
        $row = $res->fetch_assoc();
        $kpi['dau_7d'] = (int)($row['last_7d'] ?? 0);
        $kpi['dau_prev_7d'] = (int)($row['prev_7d'] ?? 0);
        $res->free();
    }
}

// ---------- Forum Activity Trends ----------
$forumPostsRows = [];
$forumRepliesRows = [];
$forumReactionsRows = [];

$hasForumPosts = ss_table_exists($conn, 'forum_posts');
$hasForumReplies = ss_table_exists($conn, 'forum_replies');
$hasForumCommentReplies = ss_table_exists($conn, 'forum_comment_replies');
$hasForumReactions = ss_table_exists($conn, 'forum_post_reactions');

if ($hasForumPosts) {
    $stmt = $conn->prepare(
        "SELECT DATE(created_at) AS d, COUNT(*) AS c\n         FROM forum_posts\n         WHERE created_at >= (CURDATE() - INTERVAL ? DAY) AND status <> 'deleted'\n         GROUP BY DATE(created_at)\n         ORDER BY d ASC"
    );
    if ($stmt) {
        $stmt->bind_param('i', $sinceDays);
        $stmt->execute();
        $res = $stmt->get_result();
        while ($row = $res->fetch_assoc()) { $forumPostsRows[] = $row; }
        $stmt->close();
    }
    $res = $conn->query("SELECT COUNT(*) AS c FROM forum_posts WHERE created_at >= (CURDATE() - INTERVAL 6 DAY) AND status <> 'deleted'");
    if ($res) { $kpi['forum_posts_7d'] = (int)($res->fetch_assoc()['c'] ?? 0); $res->free(); }
}

$replyMap = [];
if ($hasForumReplies) {
    $stmt = $conn->prepare(
        "SELECT DATE(created_at) AS d, COUNT(*) AS c\n         FROM forum_replies\n         WHERE created_at >= (CURDATE() - INTERVAL ? DAY) AND status <> 'deleted'\n         GROUP BY DATE(created_at)\n         ORDER BY d ASC"
    );
    if ($stmt) {
        $stmt->bind_param('i', $sinceDays);
        $stmt->execute();
        $res = $stmt->get_result();
        while ($row = $res->fetch_assoc()) {
            $d = (string)$row['d'];
            $replyMap[$d] = (int)($replyMap[$d] ?? 0) + (int)$row['c'];
        }
        $stmt->close();
    }
    $res = $conn->query("SELECT COUNT(*) AS c FROM forum_replies WHERE created_at >= (CURDATE() - INTERVAL 6 DAY) AND status <> 'deleted'");
    if ($res) { $kpi['forum_replies_7d'] += (int)($res->fetch_assoc()['c'] ?? 0); $res->free(); }
}

if ($hasForumCommentReplies) {
    $stmt = $conn->prepare(
        "SELECT DATE(created_at) AS d, COUNT(*) AS c\n         FROM forum_comment_replies\n         WHERE created_at >= (CURDATE() - INTERVAL ? DAY) AND status <> 'deleted'\n         GROUP BY DATE(created_at)\n         ORDER BY d ASC"
    );
    if ($stmt) {
        $stmt->bind_param('i', $sinceDays);
        $stmt->execute();
        $res = $stmt->get_result();
        while ($row = $res->fetch_assoc()) {
            $d = (string)$row['d'];
            $replyMap[$d] = (int)($replyMap[$d] ?? 0) + (int)$row['c'];
        }
        $stmt->close();
    }
    $res = $conn->query("SELECT COUNT(*) AS c FROM forum_comment_replies WHERE created_at >= (CURDATE() - INTERVAL 6 DAY) AND status <> 'deleted'");
    if ($res) { $kpi['forum_replies_7d'] += (int)($res->fetch_assoc()['c'] ?? 0); $res->free(); }
}

foreach ($replyMap as $d => $c) {
    $forumRepliesRows[] = ['d' => $d, 'c' => $c];
}

if ($hasForumReactions) {
    $stmt = $conn->prepare(
        "SELECT DATE(created_at) AS d, COUNT(*) AS c\n         FROM forum_post_reactions\n         WHERE created_at >= (CURDATE() - INTERVAL ? DAY)\n         GROUP BY DATE(created_at)\n         ORDER BY d ASC"
    );
    if ($stmt) {
        $stmt->bind_param('i', $sinceDays);
        $stmt->execute();
        $res = $stmt->get_result();
        while ($row = $res->fetch_assoc()) { $forumReactionsRows[] = $row; }
        $stmt->close();
    }
}

$forumPostsSeries = ss_series_from_rows($labels, $forumPostsRows, 'd', 'c');
$forumRepliesSeries = ss_series_from_rows($labels, $forumRepliesRows, 'd', 'c');
$forumReactionsSeries = ss_series_from_rows($labels, $forumReactionsRows, 'd', 'c');

// ---------- Blog Engagement ----------
$blogPostsRows = [];
$blogCommentsRows = [];
$blogReactionsRows = [];

$hasBlogPosts = ss_table_exists($conn, 'blog_posts');
$hasBlogComments = ss_table_exists($conn, 'blog_comments');
$hasBlogReactions = ss_table_exists($conn, 'blog_post_reactions');

$totalBlogViews = 0;
$totalBlogPosts = 0;
$totalBlogComments = 0;
$totalBlogReactions = 0;

if ($hasBlogPosts) {
    $res = $conn->query("SELECT SUM(view_count) AS v, COUNT(*) AS c FROM blog_posts WHERE status <> 'deleted'");
    if ($res) {
        $row = $res->fetch_assoc();
        $totalBlogViews = (int)($row['v'] ?? 0);
        $totalBlogPosts = (int)($row['c'] ?? 0);
        $res->free();
    }

    $stmt = $conn->prepare(
        "SELECT DATE(created_at) AS d, COUNT(*) AS c\n         FROM blog_posts\n         WHERE created_at >= (CURDATE() - INTERVAL ? DAY) AND status <> 'deleted'\n         GROUP BY DATE(created_at)\n         ORDER BY d ASC"
    );
    if ($stmt) {
        $stmt->bind_param('i', $sinceDays);
        $stmt->execute();
        $res = $stmt->get_result();
        while ($row = $res->fetch_assoc()) { $blogPostsRows[] = $row; }
        $stmt->close();
    }
    $res = $conn->query("SELECT COUNT(*) AS c FROM blog_posts WHERE created_at >= (CURDATE() - INTERVAL 6 DAY) AND status <> 'deleted'");
    if ($res) { $kpi['blog_posts_7d'] = (int)($res->fetch_assoc()['c'] ?? 0); $res->free(); }
}

if ($hasBlogComments) {
    $res = $conn->query("SELECT COUNT(*) AS c FROM blog_comments WHERE status <> 'deleted'");
    if ($res) { $totalBlogComments = (int)($res->fetch_assoc()['c'] ?? 0); $res->free(); }

    $stmt = $conn->prepare(
        "SELECT DATE(created_at) AS d, COUNT(*) AS c\n         FROM blog_comments\n         WHERE created_at >= (CURDATE() - INTERVAL ? DAY) AND status <> 'deleted'\n         GROUP BY DATE(created_at)\n         ORDER BY d ASC"
    );
    if ($stmt) {
        $stmt->bind_param('i', $sinceDays);
        $stmt->execute();
        $res = $stmt->get_result();
        while ($row = $res->fetch_assoc()) { $blogCommentsRows[] = $row; }
        $stmt->close();
    }
    $res = $conn->query("SELECT COUNT(*) AS c FROM blog_comments WHERE created_at >= (CURDATE() - INTERVAL 6 DAY) AND status <> 'deleted'");
    if ($res) { $kpi['blog_comments_7d'] = (int)($res->fetch_assoc()['c'] ?? 0); $res->free(); }
}

if ($hasBlogReactions) {
    $res = $conn->query("SELECT COUNT(*) AS c FROM blog_post_reactions");
    if ($res) { $totalBlogReactions = (int)($res->fetch_assoc()['c'] ?? 0); $res->free(); }

    $stmt = $conn->prepare(
        "SELECT DATE(created_at) AS d, COUNT(*) AS c\n         FROM blog_post_reactions\n         WHERE created_at >= (CURDATE() - INTERVAL ? DAY)\n         GROUP BY DATE(created_at)\n         ORDER BY d ASC"
    );
    if ($stmt) {
        $stmt->bind_param('i', $sinceDays);
        $stmt->execute();
        $res = $stmt->get_result();
        while ($row = $res->fetch_assoc()) { $blogReactionsRows[] = $row; }
        $stmt->close();
    }
}

$blogPostsSeries = ss_series_from_rows($labels, $blogPostsRows, 'd', 'c');
$blogCommentsSeries = ss_series_from_rows($labels, $blogCommentsRows, 'd', 'c');
$blogReactionsSeries = ss_series_from_rows($labels, $blogReactionsRows, 'd', 'c');

// ---------- Supportive vs Non-Supportive ----------
function ss_count_status(mysqli $conn, string $table, int $sinceDays, string $status): int {
    $stmt = $conn->prepare("SELECT COUNT(*) AS c FROM {$table} WHERE created_at >= (CURDATE() - INTERVAL ? DAY) AND status = ?");
    if (!$stmt) return 0;
    $stmt->bind_param('is', $sinceDays, $status);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    return (int)($row['c'] ?? 0);
}

function ss_count_total_not_deleted(mysqli $conn, string $table, int $sinceDays): int {
    $stmt = $conn->prepare("SELECT COUNT(*) AS c FROM {$table} WHERE created_at >= (CURDATE() - INTERVAL ? DAY) AND status <> 'deleted'");
    if (!$stmt) return 0;
    $stmt->bind_param('i', $sinceDays);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    return (int)($row['c'] ?? 0);
}

$commentTotals = 0;
$commentFlagged = 0;
$commentReportedDistinct = 0;

$commentTables = ['forum_replies', 'forum_comment_replies', 'blog_comments', 'community_comments', 'community_comment_replies'];
foreach ($commentTables as $t) {
    if (!ss_table_exists($conn, $t)) continue;
    $commentTotals += ss_count_total_not_deleted($conn, $t, $sinceDays);
    $commentFlagged += ss_count_status($conn, $t, $sinceDays, 'flagged');
}

if (ss_table_exists($conn, 'content_reports')) {
    $stmt = $conn->prepare(
        "SELECT COUNT(DISTINCT CONCAT(content_type, ':', content_id)) AS c\n         FROM content_reports\n         WHERE created_at >= (CURDATE() - INTERVAL ? DAY)\n           AND content_type IN ('forum_reply','forum_comment_reply','community_comment','community_reply')"
    );
    if ($stmt) {
        $stmt->bind_param('i', $sinceDays);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        $commentReportedDistinct = (int)($row['c'] ?? 0);
    }
}

$nonSupportive = $commentFlagged + $commentReportedDistinct;
if ($nonSupportive > $commentTotals) { $nonSupportive = $commentTotals; }
$supportive = max(0, $commentTotals - $nonSupportive);

// ---------- Volunteer Impact ----------
$volunteer = [
    'approved_total' => 0,
    'active_total' => 0,
    'total_support_hours' => 0.0,
    'applications_30d' => 0,
    'applications_approved_30d' => 0,
    'community_apps_30d' => 0,
    'community_apps_approved_30d' => 0,
];

$hasVolunteers = ss_table_exists($conn, 'volunteers');
$hasVolunteerApplications = ss_table_exists($conn, 'volunteer_applications');
$hasCommunityVolunteerApplications = ss_table_exists($conn, 'community_volunteer_applications');

if ($hasVolunteers) {
    $res = $conn->query("SELECT
        SUM(CASE WHEN approval_status = 'approved' THEN 1 ELSE 0 END) AS approved_total,
        SUM(CASE WHEN is_active_volunteer = 1 THEN 1 ELSE 0 END) AS active_total,
        COALESCE(SUM(total_support_hours), 0) AS total_support_hours
        FROM volunteers");
    if ($res) {
        $row = $res->fetch_assoc();
        $volunteer['approved_total'] = (int)($row['approved_total'] ?? 0);
        $volunteer['active_total'] = (int)($row['active_total'] ?? 0);
        $volunteer['total_support_hours'] = (float)($row['total_support_hours'] ?? 0);
        $res->free();
    }
}

$volAppsRows = [];
$volApprovedRows = [];
if ($hasVolunteerApplications) {
    $stmt = $conn->prepare(
        "SELECT DATE(submitted_at) AS d, COUNT(*) AS c
         FROM volunteer_applications
         WHERE submitted_at >= (CURDATE() - INTERVAL ? DAY)
         GROUP BY DATE(submitted_at)
         ORDER BY d ASC"
    );
    if ($stmt) {
        $stmt->bind_param('i', $sinceDays);
        $stmt->execute();
        $res = $stmt->get_result();
        while ($row = $res->fetch_assoc()) { $volAppsRows[] = $row; }
        $stmt->close();
    }

    $stmt = $conn->prepare(
        "SELECT DATE(approved_at) AS d, COUNT(*) AS c
         FROM volunteer_applications
         WHERE approved_at IS NOT NULL AND approved_at >= (CURDATE() - INTERVAL ? DAY)
         GROUP BY DATE(approved_at)
         ORDER BY d ASC"
    );
    if ($stmt) {
        $stmt->bind_param('i', $sinceDays);
        $stmt->execute();
        $res = $stmt->get_result();
        while ($row = $res->fetch_assoc()) { $volApprovedRows[] = $row; }
        $stmt->close();
    }

    $res = $conn->query("SELECT COUNT(*) AS c FROM volunteer_applications WHERE submitted_at >= (CURDATE() - INTERVAL {$sinceDays} DAY)");
    if ($res) { $volunteer['applications_30d'] = (int)($res->fetch_assoc()['c'] ?? 0); $res->free(); }

    $res = $conn->query("SELECT COUNT(*) AS c FROM volunteer_applications WHERE approved_at IS NOT NULL AND approved_at >= (CURDATE() - INTERVAL {$sinceDays} DAY)");
    if ($res) { $volunteer['applications_approved_30d'] = (int)($res->fetch_assoc()['c'] ?? 0); $res->free(); }
}

$commVolAppsRows = [];
$commVolApprovedRows = [];
if ($hasCommunityVolunteerApplications) {
    $stmt = $conn->prepare(
        "SELECT DATE(created_at) AS d, COUNT(*) AS c
         FROM community_volunteer_applications
         WHERE created_at >= (CURDATE() - INTERVAL ? DAY)
         GROUP BY DATE(created_at)
         ORDER BY d ASC"
    );
    if ($stmt) {
        $stmt->bind_param('i', $sinceDays);
        $stmt->execute();
        $res = $stmt->get_result();
        while ($row = $res->fetch_assoc()) { $commVolAppsRows[] = $row; }
        $stmt->close();
    }

    $stmt = $conn->prepare(
        "SELECT DATE(decided_at) AS d, COUNT(*) AS c
         FROM community_volunteer_applications
         WHERE status = 'approved' AND decided_at IS NOT NULL AND decided_at >= (CURDATE() - INTERVAL ? DAY)
         GROUP BY DATE(decided_at)
         ORDER BY d ASC"
    );
    if ($stmt) {
        $stmt->bind_param('i', $sinceDays);
        $stmt->execute();
        $res = $stmt->get_result();
        while ($row = $res->fetch_assoc()) { $commVolApprovedRows[] = $row; }
        $stmt->close();
    }

    $res = $conn->query("SELECT COUNT(*) AS c FROM community_volunteer_applications WHERE created_at >= (CURDATE() - INTERVAL {$sinceDays} DAY)");
    if ($res) { $volunteer['community_apps_30d'] = (int)($res->fetch_assoc()['c'] ?? 0); $res->free(); }

    $res = $conn->query("SELECT COUNT(*) AS c FROM community_volunteer_applications WHERE status = 'approved' AND decided_at IS NOT NULL AND decided_at >= (CURDATE() - INTERVAL {$sinceDays} DAY)");
    if ($res) { $volunteer['community_apps_approved_30d'] = (int)($res->fetch_assoc()['c'] ?? 0); $res->free(); }
}

$volAppsSeries = ss_series_from_rows($labels, $volAppsRows, 'd', 'c');
$volApprovedSeries = ss_series_from_rows($labels, $volApprovedRows, 'd', 'c');
$commVolAppsSeries = ss_series_from_rows($labels, $commVolAppsRows, 'd', 'c');
$commVolApprovedSeries = ss_series_from_rows($labels, $commVolApprovedRows, 'd', 'c');

$payload = [
    'labels' => $labels,
    'dau' => $dauSeries,
    'forum' => [
        'posts' => $forumPostsSeries,
        'replies' => $forumRepliesSeries,
        'reactions' => $forumReactionsSeries,
    ],
    'blog' => [
        'posts' => $blogPostsSeries,
        'comments' => $blogCommentsSeries,
        'reactions' => $blogReactionsSeries,
        'totals' => [
            'views' => $totalBlogViews,
            'posts' => $totalBlogPosts,
            'comments' => $totalBlogComments,
            'reactions' => $totalBlogReactions,
        ],
    ],
    'comments_health' => [
        'supportive' => $supportive,
        'non_supportive' => $nonSupportive,
        'total' => $commentTotals,
    ],
    'volunteer' => [
        'totals' => $volunteer,
        'applications' => [
            'submitted' => $volAppsSeries,
            'approved' => $volApprovedSeries,
            'community_submitted' => $commVolAppsSeries,
            'community_approved' => $commVolApprovedSeries,
        ],
    ],
    'kpi' => $kpi,
];

$dauChange = ss_pct_change($kpi['dau_7d'], $kpi['dau_prev_7d']);

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo htmlspecialchars($page_title); ?> | Admin</title>
    <link rel="stylesheet" href="../assets/css/styles.css">
    <?php // updated by shuvo starts ?>
    <link rel="stylesheet" href="../assets/css/admin-ui.css">
    <?php // updated by shuvo ends ?>
    <style>
        body {
            background:
                radial-gradient(circle at 18% 22%, rgba(20, 184, 166, 0.16), transparent 34%),
                radial-gradient(circle at 80% 18%, rgba(123, 93, 255, 0.14), transparent 36%),
                radial-gradient(circle at 60% 72%, rgba(58, 199, 255, 0.14), transparent 38%),
                var(--light-bg);
            min-height: 100vh;
            /* updated by shuvo starts */
            padding: 0;
            margin: 0;
            /* updated by shuvo ends */
        }
        .page { max-width: 1400px; margin: 0 auto; }
        .topbar { display:flex; align-items:center; justify-content: space-between; gap: 12px; flex-wrap: wrap; margin-bottom: 1.25rem; }
        .title { margin:0; color: var(--text-primary); }
        .sub { color: var(--text-secondary); margin-top: 6px; }
        .card { background: rgba(16, 27, 21, 0.92); border-radius: 20px; padding: 18px; box-shadow: var(--shadow-sm); border: 1px solid rgba(240, 247, 244, 0.12); }
        .kpi-grid { display:grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 1rem; }
        .kpi { padding: 14px; border-radius: 16px; background: rgba(16, 27, 21, 0.65); border: 1px solid rgba(240, 247, 244, 0.12); }
        .kpi .label { color: var(--text-secondary); font-weight: 800; font-size: 0.9rem; }
        .kpi .value { font-size: 1.6rem; font-weight: 900; color: var(--text-primary); margin-top: 6px; }
        .kpi .delta { margin-top: 6px; font-weight: 800; }
        .delta-up { color: #15803d; }
        .delta-down { color: #b91c1c; }
        .muted { color: var(--text-secondary); }
        .section-title { margin: 0 0 10px 0; font-size: 1.05rem; color: var(--text-primary); }
        .chart-wrap { height: 260px; }
        .chart-wrap.tall { height: 320px; }
        .row { display:grid; grid-template-columns: 1fr 1fr; gap: 1.25rem; }
        @media (max-width: 980px) { .row { grid-template-columns: 1fr; } }
        .btn-link { text-decoration:none; padding: 10px 14px; border-radius: 12px; border: 1px solid rgba(240, 247, 244, 0.12); background: rgba(16, 27, 21, 0.65); font-weight: 800; display:inline-flex; align-items:center; gap: 8px; color: var(--text-primary); }
        .pill { display:inline-flex; align-items:center; padding: 6px 10px; border-radius: 999px; font-weight: 900; font-size: 0.85rem; background: rgba(57, 255, 20, 0.12); color: rgba(240, 247, 244, 0.96); }
        .note { font-size: 0.92rem; color: var(--text-secondary); line-height: 1.45; }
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
            <h1 class="title">Analytics &amp; Insights</h1>
            <div class="sub">Monitoring growth, engagement, and community health (last <?php echo (int)$days; ?> days).</div>
        </div>
        <div style="display:flex; gap:10px; flex-wrap:wrap; align-items:center;">
            <span class="pill">Live</span>
            <a class="btn-link" href="dashboard.php">← Back to Dashboard</a>
        </div>
    </div>

    <div class="card" style="margin-bottom: 1.25rem;">
        <h3 class="section-title">Highlights (last 7 days)</h3>
        <div class="kpi-grid">
            <div class="kpi">
                <div class="label">Daily Active Users</div>
                <div class="value"><?php echo (int)$kpi['dau_7d']; ?></div>
                <div class="delta <?php echo ($dauChange !== null && $dauChange >= 0) ? 'delta-up' : 'delta-down'; ?>">
                    <?php if ($dauChange === null): ?>
                        <span class="muted">No prior-week baseline</span>
                    <?php else: ?>
                        <?php echo ($dauChange >= 0 ? '+' : '') . number_format($dauChange, 1); ?>% vs previous 7 days
                    <?php endif; ?>
                </div>
            </div>
            <div class="kpi"><div class="label">Forum Posts</div><div class="value"><?php echo (int)$kpi['forum_posts_7d']; ?></div><div class="muted">Excludes deleted</div></div>
            <div class="kpi"><div class="label">Forum Replies</div><div class="value"><?php echo (int)$kpi['forum_replies_7d']; ?></div><div class="muted">Replies + nested replies</div></div>
            <div class="kpi"><div class="label">Blog Posts</div><div class="value"><?php echo (int)$kpi['blog_posts_7d']; ?></div><div class="muted">New posts</div></div>
            <div class="kpi"><div class="label">Blog Comments</div><div class="value"><?php echo (int)$kpi['blog_comments_7d']; ?></div><div class="muted">New comments</div></div>
        </div>
        <div class="note" style="margin-top: 12px;">DAU is computed from recorded activity events (login/logout/registration) available in the current tracking.</div>
    </div>

    <div class="row">
        <div class="card">
            <h3 class="section-title">Daily Active Users (DAU)</h3>
            <div class="chart-wrap tall"><canvas id="chart-dau"></canvas></div>
        </div>
        <div class="card">
            <h3 class="section-title">Supportive vs Non-Supportive Ratio</h3>
            <div class="chart-wrap"><canvas id="chart-support"></canvas></div>
            <div class="note" style="margin-top: 10px;">Non-supportive is estimated from flagged + reported items (last <?php echo (int)$days; ?> days).</div>
        </div>
    </div>

    <div class="row" style="margin-top: 1.25rem;">
        <div class="card">
            <h3 class="section-title">Forum Activity Trends</h3>
            <div class="chart-wrap tall"><canvas id="chart-forum"></canvas></div>
            <div class="note" style="margin-top: 10px;">Posts, replies, and reactions over time.</div>
        </div>
        <div class="card">
            <h3 class="section-title">Blog Engagement</h3>
            <div class="kpi-grid" style="margin-bottom: 12px;">
                <div class="kpi"><div class="label">Total Blog Views</div><div class="value"><?php echo (int)$totalBlogViews; ?></div></div>
                <div class="kpi"><div class="label">Total Posts</div><div class="value"><?php echo (int)$totalBlogPosts; ?></div></div>
                <div class="kpi"><div class="label">Total Comments</div><div class="value"><?php echo (int)$totalBlogComments; ?></div></div>
                <div class="kpi"><div class="label">Total Reactions</div><div class="value"><?php echo (int)$totalBlogReactions; ?></div></div>
            </div>
            <div class="chart-wrap"><canvas id="chart-blog"></canvas></div>
        </div>
    </div>

    <div class="card" style="margin-top: 1.25rem;">
        <h3 class="section-title">Volunteer Impact</h3>
        <div class="kpi-grid" style="margin-bottom: 12px;">
            <div class="kpi"><div class="label">Approved Volunteers</div><div class="value"><?php echo (int)$volunteer['approved_total']; ?></div></div>
            <div class="kpi"><div class="label">Active Volunteers</div><div class="value"><?php echo (int)$volunteer['active_total']; ?></div></div>
            <div class="kpi"><div class="label">Total Support Hours</div><div class="value"><?php echo number_format((float)$volunteer['total_support_hours'], 1); ?></div></div>
            <div class="kpi"><div class="label">Applications (30d)</div><div class="value"><?php echo (int)$volunteer['applications_30d']; ?></div><div class="muted"><?php echo (int)$volunteer['applications_approved_30d']; ?> approved</div></div>
            <div class="kpi"><div class="label">Community Volunteer Apps (30d)</div><div class="value"><?php echo (int)$volunteer['community_apps_30d']; ?></div><div class="muted"><?php echo (int)$volunteer['community_apps_approved_30d']; ?> approved</div></div>
        </div>

        <div class="row">
            <div>
                <div class="chart-wrap"><canvas id="chart-vol-apps"></canvas></div>
                <div class="note" style="margin-top: 10px;">Volunteer applications: submitted vs approved.</div>
            </div>
            <div>
                <div class="chart-wrap"><canvas id="chart-comm-vol-apps"></canvas></div>
                <div class="note" style="margin-top: 10px;">Community volunteer apps: submitted vs approved.</div>
            </div>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.umd.min.js"></script>
<script>
    const DATA = <?php echo json_encode($payload, JSON_UNESCAPED_SLASHES); ?>;

    function baseOptions() {
        return {
            responsive: true,
            maintainAspectRatio: false,
            interaction: { mode: 'index', intersect: false },
            plugins: { legend: { display: true }, tooltip: { enabled: true } },
            scales: {
                x: { grid: { display: false }, ticks: { maxTicksLimit: 8 } },
                y: { beginAtZero: true, grid: { color: 'rgba(0,0,0,0.06)' } }
            }
        };
    }

    function makeLine(id, labels, datasets) {
        const el = document.getElementById(id);
        if (!el) return;
        new Chart(el, { type: 'line', data: { labels, datasets }, options: baseOptions() });
    }

    function makeBar(id, labels, datasets) {
        const el = document.getElementById(id);
        if (!el) return;
        const opts = baseOptions();
        opts.scales.x.stacked = true;
        opts.scales.y.stacked = true;
        new Chart(el, { type: 'bar', data: { labels, datasets }, options: opts });
    }

    makeLine('chart-dau', DATA.labels, [{
        label: 'DAU',
        data: DATA.dau,
        borderColor: '#0EA5E9',
        backgroundColor: 'rgba(14,165,233,0.14)',
        tension: 0.25,
        fill: true,
        pointRadius: 2,
    }]);

    makeLine('chart-forum', DATA.labels, [
        { label: 'Posts', data: DATA.forum.posts, borderColor: '#7B5DFF', backgroundColor: 'rgba(123,93,255,0.10)', tension: 0.25, fill: true, pointRadius: 2 },
        { label: 'Replies', data: DATA.forum.replies, borderColor: '#14B8A6', backgroundColor: 'rgba(20,184,166,0.10)', tension: 0.25, fill: true, pointRadius: 2 },
        { label: 'Reactions', data: DATA.forum.reactions, borderColor: '#F59E0B', backgroundColor: 'rgba(245,158,11,0.10)', tension: 0.25, fill: true, pointRadius: 2 },
    ]);

    makeLine('chart-blog', DATA.labels, [
        { label: 'Posts', data: DATA.blog.posts, borderColor: '#1d4ed8', backgroundColor: 'rgba(29,78,216,0.10)', tension: 0.25, fill: true, pointRadius: 2 },
        { label: 'Comments', data: DATA.blog.comments, borderColor: '#16a34a', backgroundColor: 'rgba(22,163,74,0.10)', tension: 0.25, fill: true, pointRadius: 2 },
        { label: 'Reactions', data: DATA.blog.reactions, borderColor: '#db2777', backgroundColor: 'rgba(219,39,119,0.10)', tension: 0.25, fill: true, pointRadius: 2 },
    ]);

    (function () {
        const el = document.getElementById('chart-support');
        if (!el) return;
        const total = DATA.comments_health.total || 0;
        const supportive = DATA.comments_health.supportive || 0;
        const nonSupportive = DATA.comments_health.non_supportive || 0;

        new Chart(el, {
            type: 'doughnut',
            data: {
                labels: ['Supportive / Healthy', 'Flagged / Reported'],
                datasets: [{
                    data: [supportive, nonSupportive],
                    backgroundColor: ['rgba(34,197,94,0.65)', 'rgba(239,68,68,0.65)'],
                    borderColor: ['rgba(34,197,94,1)', 'rgba(239,68,68,1)'],
                    borderWidth: 1,
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: { position: 'bottom' },
                    tooltip: {
                        callbacks: {
                            label: (ctx) => {
                                const v = ctx.raw || 0;
                                const pct = total ? ((v / total) * 100).toFixed(1) : '0.0';
                                return `${ctx.label}: ${v} (${pct}%)`;
                            }
                        }
                    }
                }
            }
        });
    })();

    makeBar('chart-vol-apps', DATA.labels, [
        { label: 'Submitted', data: DATA.volunteer.applications.submitted, backgroundColor: 'rgba(59,130,246,0.55)' },
        { label: 'Approved', data: DATA.volunteer.applications.approved, backgroundColor: 'rgba(34,197,94,0.55)' },
    ]);

    makeBar('chart-comm-vol-apps', DATA.labels, [
        { label: 'Submitted', data: DATA.volunteer.applications.community_submitted, backgroundColor: 'rgba(99,102,241,0.55)' },
        { label: 'Approved', data: DATA.volunteer.applications.community_approved, backgroundColor: 'rgba(16,185,129,0.55)' },
    ]);
</script>

<?php
// updated by shuvo starts
ss_admin_ui_body_close();
// updated by shuvo ends
?>

</body>
</html>

<?php
// updated by shuvo (end)
__halt_compiler();
?>

function ss_build_date_labels(int $days): array {
    $labels = [];
    $start = new DateTime('today');
    $start->modify('-' . ($days - 1) . ' days');
    for ($i = 0; $i < $days; $i++) {
        $d = clone $start;
        $d->modify('+' . $i . ' days');
        $labels[] = $d->format('Y-m-d');
    }
    return $labels;
}

function ss_series_from_rows(array $labels, array $rows, string $dateKey, string $valueKey): array {
    $map = [];
    foreach ($rows as $r) {
        $map[(string)$r[$dateKey]] = (int)$r[$valueKey];
    }
    $series = [];
    foreach ($labels as $lab) {
        $series[] = (int)($map[$lab] ?? 0);
    }
    return $series;
}

function ss_pct_change(int $curr, int $prev): ?float {
    if ($prev <= 0) return null;
    return (($curr - $prev) / $prev) * 100.0;
}

$days = 30;
$labels = ss_build_date_labels($days);
$sinceDays = $days - 1;

// ---------- Daily Active Users (DAU) ----------
$dauRows = [];
$hasActivityLog = ss_table_exists($conn, 'activity_log');
if ($hasActivityLog) {
    $stmt = $conn->prepare(
        "SELECT DATE(created_at) AS d, COUNT(DISTINCT user_id) AS c\n         FROM activity_log\n         WHERE user_id IS NOT NULL AND created_at >= (CURDATE() - INTERVAL ? DAY)\n         GROUP BY DATE(created_at)\n         ORDER BY d ASC"
    );
    if ($stmt) {
        $stmt->bind_param('i', $sinceDays);
        $stmt->execute();
        $res = $stmt->get_result();
        while ($row = $res->fetch_assoc()) { $dauRows[] = $row; }
        $stmt->close();
    }
}
$dauSeries = ss_series_from_rows($labels, $dauRows, 'd', 'c');

// ---------- KPIs (last 7 days) ----------
$kpi = [
    'dau_7d' => 0,
    'dau_prev_7d' => 0,
    'forum_posts_7d' => 0,
    'forum_replies_7d' => 0,
    'blog_posts_7d' => 0,
    'blog_comments_7d' => 0,
];

if ($hasActivityLog) {
    $sql = "SELECT\n                SUM(CASE WHEN created_at >= (CURDATE() - INTERVAL 6 DAY) THEN 1 ELSE 0 END) AS last_7d,\n                SUM(CASE WHEN created_at BETWEEN (CURDATE() - INTERVAL 13 DAY) AND (CURDATE() - INTERVAL 7 DAY) THEN 1 ELSE 0 END) AS prev_7d\n            FROM (\n                SELECT DISTINCT user_id, DATE(created_at) AS d, MAX(created_at) AS created_at\n                FROM activity_log\n                WHERE user_id IS NOT NULL AND created_at >= (CURDATE() - INTERVAL 13 DAY)\n                GROUP BY user_id, DATE(created_at)\n            ) x";
    $res = $conn->query($sql);
    if ($res) {
        $row = $res->fetch_assoc();
        $kpi['dau_7d'] = (int)($row['last_7d'] ?? 0);
        $kpi['dau_prev_7d'] = (int)($row['prev_7d'] ?? 0);
        $res->free();
    }
}

// ---------- Forum Activity Trends ----------
$forumPostsRows = [];
$forumRepliesRows = [];
$forumReactionsRows = [];

$hasForumPosts = ss_table_exists($conn, 'forum_posts');
$hasForumReplies = ss_table_exists($conn, 'forum_replies');
$hasForumCommentReplies = ss_table_exists($conn, 'forum_comment_replies');
$hasForumReactions = ss_table_exists($conn, 'forum_post_reactions');

if ($hasForumPosts) {
    $stmt = $conn->prepare(
        "SELECT DATE(created_at) AS d, COUNT(*) AS c\n         FROM forum_posts\n         WHERE created_at >= (CURDATE() - INTERVAL ? DAY) AND status <> 'deleted'\n         GROUP BY DATE(created_at)\n         ORDER BY d ASC"
    );
    if ($stmt) {
        $stmt->bind_param('i', $sinceDays);
        $stmt->execute();
        $res = $stmt->get_result();
        while ($row = $res->fetch_assoc()) { $forumPostsRows[] = $row; }
        $stmt->close();
    }
    $res = $conn->query("SELECT COUNT(*) AS c FROM forum_posts WHERE created_at >= (CURDATE() - INTERVAL 6 DAY) AND status <> 'deleted'");
    if ($res) { $kpi['forum_posts_7d'] = (int)($res->fetch_assoc()['c'] ?? 0); $res->free(); }
}

$replyMap = [];
if ($hasForumReplies) {
    $stmt = $conn->prepare(
        "SELECT DATE(created_at) AS d, COUNT(*) AS c\n         FROM forum_replies\n         WHERE created_at >= (CURDATE() - INTERVAL ? DAY) AND status <> 'deleted'\n         GROUP BY DATE(created_at)\n         ORDER BY d ASC"
    );
    if ($stmt) {
        $stmt->bind_param('i', $sinceDays);
        $stmt->execute();
        $res = $stmt->get_result();
        while ($row = $res->fetch_assoc()) {
            $d = (string)$row['d'];
            $replyMap[$d] = (int)($replyMap[$d] ?? 0) + (int)$row['c'];
        }
        $stmt->close();
    }
    $res = $conn->query("SELECT COUNT(*) AS c FROM forum_replies WHERE created_at >= (CURDATE() - INTERVAL 6 DAY) AND status <> 'deleted'");
    if ($res) { $kpi['forum_replies_7d'] += (int)($res->fetch_assoc()['c'] ?? 0); $res->free(); }
}

if ($hasForumCommentReplies) {
    $stmt = $conn->prepare(
        "SELECT DATE(created_at) AS d, COUNT(*) AS c\n         FROM forum_comment_replies\n         WHERE created_at >= (CURDATE() - INTERVAL ? DAY) AND status <> 'deleted'\n         GROUP BY DATE(created_at)\n         ORDER BY d ASC"
    );
    if ($stmt) {
        $stmt->bind_param('i', $sinceDays);
        $stmt->execute();
        $res = $stmt->get_result();
        while ($row = $res->fetch_assoc()) {
            $d = (string)$row['d'];
            $replyMap[$d] = (int)($replyMap[$d] ?? 0) + (int)$row['c'];
        }
        $stmt->close();
    }
    $res = $conn->query("SELECT COUNT(*) AS c FROM forum_comment_replies WHERE created_at >= (CURDATE() - INTERVAL 6 DAY) AND status <> 'deleted'");
    if ($res) { $kpi['forum_replies_7d'] += (int)($res->fetch_assoc()['c'] ?? 0); $res->free(); }
}

foreach ($replyMap as $d => $c) {
    $forumRepliesRows[] = ['d' => $d, 'c' => $c];
}

if ($hasForumReactions) {
    $stmt = $conn->prepare(
        "SELECT DATE(created_at) AS d, COUNT(*) AS c\n         FROM forum_post_reactions\n         WHERE created_at >= (CURDATE() - INTERVAL ? DAY)\n         GROUP BY DATE(created_at)\n         ORDER BY d ASC"
    );
    if ($stmt) {
        $stmt->bind_param('i', $sinceDays);
        $stmt->execute();
        $res = $stmt->get_result();
        while ($row = $res->fetch_assoc()) { $forumReactionsRows[] = $row; }
        $stmt->close();
    }
}

$forumPostsSeries = ss_series_from_rows($labels, $forumPostsRows, 'd', 'c');
$forumRepliesSeries = ss_series_from_rows($labels, $forumRepliesRows, 'd', 'c');
$forumReactionsSeries = ss_series_from_rows($labels, $forumReactionsRows, 'd', 'c');

// ---------- Blog Engagement ----------
$blogPostsRows = [];
$blogCommentsRows = [];
$blogReactionsRows = [];

$hasBlogPosts = ss_table_exists($conn, 'blog_posts');
$hasBlogComments = ss_table_exists($conn, 'blog_comments');
$hasBlogReactions = ss_table_exists($conn, 'blog_post_reactions');

$totalBlogViews = 0;
$totalBlogPosts = 0;
$totalBlogComments = 0;
$totalBlogReactions = 0;

if ($hasBlogPosts) {
    $res = $conn->query("SELECT SUM(view_count) AS v, COUNT(*) AS c FROM blog_posts WHERE status <> 'deleted'");
    if ($res) {
        $row = $res->fetch_assoc();
        $totalBlogViews = (int)($row['v'] ?? 0);
        $totalBlogPosts = (int)($row['c'] ?? 0);
        $res->free();
    }

    $stmt = $conn->prepare(
        "SELECT DATE(created_at) AS d, COUNT(*) AS c\n         FROM blog_posts\n         WHERE created_at >= (CURDATE() - INTERVAL ? DAY) AND status <> 'deleted'\n         GROUP BY DATE(created_at)\n         ORDER BY d ASC"
    );
    if ($stmt) {
        $stmt->bind_param('i', $sinceDays);
        $stmt->execute();
        $res = $stmt->get_result();
        while ($row = $res->fetch_assoc()) { $blogPostsRows[] = $row; }
        $stmt->close();
    }
    $res = $conn->query("SELECT COUNT(*) AS c FROM blog_posts WHERE created_at >= (CURDATE() - INTERVAL 6 DAY) AND status <> 'deleted'");
    if ($res) { $kpi['blog_posts_7d'] = (int)($res->fetch_assoc()['c'] ?? 0); $res->free(); }
}

if ($hasBlogComments) {
    $res = $conn->query("SELECT COUNT(*) AS c FROM blog_comments WHERE status <> 'deleted'");
    if ($res) { $totalBlogComments = (int)($res->fetch_assoc()['c'] ?? 0); $res->free(); }

    $stmt = $conn->prepare(
        "SELECT DATE(created_at) AS d, COUNT(*) AS c\n         FROM blog_comments\n         WHERE created_at >= (CURDATE() - INTERVAL ? DAY) AND status <> 'deleted'\n         GROUP BY DATE(created_at)\n         ORDER BY d ASC"
    );
    if ($stmt) {
        $stmt->bind_param('i', $sinceDays);
        $stmt->execute();
        $res = $stmt->get_result();
        while ($row = $res->fetch_assoc()) { $blogCommentsRows[] = $row; }
        $stmt->close();
    }
    $res = $conn->query("SELECT COUNT(*) AS c FROM blog_comments WHERE created_at >= (CURDATE() - INTERVAL 6 DAY) AND status <> 'deleted'");
    if ($res) { $kpi['blog_comments_7d'] = (int)($res->fetch_assoc()['c'] ?? 0); $res->free(); }
}

if ($hasBlogReactions) {
    $res = $conn->query("SELECT COUNT(*) AS c FROM blog_post_reactions");
    if ($res) { $totalBlogReactions = (int)($res->fetch_assoc()['c'] ?? 0); $res->free(); }

    $stmt = $conn->prepare(
        "SELECT DATE(created_at) AS d, COUNT(*) AS c\n         FROM blog_post_reactions\n         WHERE created_at >= (CURDATE() - INTERVAL ? DAY)\n         GROUP BY DATE(created_at)\n         ORDER BY d ASC"
    );
    if ($stmt) {
        $stmt->bind_param('i', $sinceDays);
        $stmt->execute();
        $res = $stmt->get_result();
        while ($row = $res->fetch_assoc()) { $blogReactionsRows[] = $row; }
        $stmt->close();
    }
}

$blogPostsSeries = ss_series_from_rows($labels, $blogPostsRows, 'd', 'c');
$blogCommentsSeries = ss_series_from_rows($labels, $blogCommentsRows, 'd', 'c');
$blogReactionsSeries = ss_series_from_rows($labels, $blogReactionsRows, 'd', 'c');

// ---------- Supportive vs Non-Supportive Comment Ratio ----------
function ss_count_status(mysqli $conn, string $table, int $sinceDays, string $status): int {
    $stmt = $conn->prepare("SELECT COUNT(*) AS c FROM {$table} WHERE created_at >= (CURDATE() - INTERVAL ? DAY) AND status = ?");
    if (!$stmt) return 0;
    $stmt->bind_param('is', $sinceDays, $status);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    return (int)($row['c'] ?? 0);
}

function ss_count_total_not_deleted(mysqli $conn, string $table, int $sinceDays): int {
    $stmt = $conn->prepare("SELECT COUNT(*) AS c FROM {$table} WHERE created_at >= (CURDATE() - INTERVAL ? DAY) AND status <> 'deleted'");
    if (!$stmt) return 0;
    $stmt->bind_param('i', $sinceDays);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    return (int)($row['c'] ?? 0);
}

$commentTotals = 0;
$commentFlagged = 0;
$commentReportedDistinct = 0;

$commentSources = [
    ['table' => 'forum_replies', 'type' => 'forum_reply'],
    ['table' => 'forum_comment_replies', 'type' => 'forum_comment_reply'],
    ['table' => 'blog_comments', 'type' => null],
    ['table' => 'community_comments', 'type' => 'community_comment'],
    ['table' => 'community_comment_replies', 'type' => 'community_reply'],
];

foreach ($commentSources as $src) {
    $t = $src['table'];
    if (!ss_table_exists($conn, $t)) continue;
    $commentTotals += ss_count_total_not_deleted($conn, $t, $sinceDays);
    $commentFlagged += ss_count_status($conn, $t, $sinceDays, 'flagged');
}

if (ss_table_exists($conn, 'content_reports')) {
    $stmt = $conn->prepare(
        "SELECT COUNT(DISTINCT CONCAT(content_type, ':', content_id)) AS c\n         FROM content_reports\n         WHERE created_at >= (CURDATE() - INTERVAL ? DAY)\n           AND content_type IN ('forum_reply','forum_comment_reply','community_comment','community_reply')"
    );
    if ($stmt) {
        $stmt->bind_param('i', $sinceDays);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        $commentReportedDistinct = (int)($row['c'] ?? 0);
    }
}

$nonSupportive = $commentFlagged + $commentReportedDistinct;
if ($nonSupportive > $commentTotals) { $nonSupportive = $commentTotals; }
$supportive = max(0, $commentTotals - $nonSupportive);

// ---------- Volunteer Impact Metrics ----------
$volunteer = [
    'approved_total' => 0,
    'active_total' => 0,
    'total_support_hours' => 0.0,
    'applications_30d' => 0,
    'applications_approved_30d' => 0,
    'community_apps_30d' => 0,
    'community_apps_approved_30d' => 0,
];

$hasVolunteers = ss_table_exists($conn, 'volunteers');
$hasVolunteerApplications = ss_table_exists($conn, 'volunteer_applications');
$hasCommunityVolunteerApplications = ss_table_exists($conn, 'community_volunteer_applications');

if ($hasVolunteers) {
    $res = $conn->query("SELECT\n        SUM(CASE WHEN approval_status = 'approved' THEN 1 ELSE 0 END) AS approved_total,\n        SUM(CASE WHEN is_active_volunteer = 1 THEN 1 ELSE 0 END) AS active_total,\n        COALESCE(SUM(total_support_hours), 0) AS total_support_hours\n        FROM volunteers");
    if ($res) {
        $row = $res->fetch_assoc();
        $volunteer['approved_total'] = (int)($row['approved_total'] ?? 0);
        $volunteer['active_total'] = (int)($row['active_total'] ?? 0);
        $volunteer['total_support_hours'] = (float)($row['total_support_hours'] ?? 0);
        $res->free();
    }
}

$volAppsRows = [];
$volApprovedRows = [];
if ($hasVolunteerApplications) {
    $stmt = $conn->prepare(
        "SELECT DATE(submitted_at) AS d, COUNT(*) AS c\n         FROM volunteer_applications\n         WHERE submitted_at >= (CURDATE() - INTERVAL ? DAY)\n         GROUP BY DATE(submitted_at)\n         ORDER BY d ASC"
    );
    if ($stmt) {
        $stmt->bind_param('i', $sinceDays);
        $stmt->execute();
        $res = $stmt->get_result();
        while ($row = $res->fetch_assoc()) { $volAppsRows[] = $row; }
        $stmt->close();
    }

    $stmt = $conn->prepare(
        "SELECT DATE(approved_at) AS d, COUNT(*) AS c\n         FROM volunteer_applications\n         WHERE approved_at IS NOT NULL AND approved_at >= (CURDATE() - INTERVAL ? DAY)\n         GROUP BY DATE(approved_at)\n         ORDER BY d ASC"
    );
    if ($stmt) {
        $stmt->bind_param('i', $sinceDays);
        $stmt->execute();
        $res = $stmt->get_result();
        while ($row = $res->fetch_assoc()) { $volApprovedRows[] = $row; }
        $stmt->close();
    }

    $res = $conn->query("SELECT COUNT(*) AS c FROM volunteer_applications WHERE submitted_at >= (CURDATE() - INTERVAL {$sinceDays} DAY)");
    if ($res) { $volunteer['applications_30d'] = (int)($res->fetch_assoc()['c'] ?? 0); $res->free(); }

    $res = $conn->query("SELECT COUNT(*) AS c FROM volunteer_applications WHERE approved_at IS NOT NULL AND approved_at >= (CURDATE() - INTERVAL {$sinceDays} DAY)");
    if ($res) { $volunteer['applications_approved_30d'] = (int)($res->fetch_assoc()['c'] ?? 0); $res->free(); }
}

$commVolAppsRows = [];
$commVolApprovedRows = [];
if ($hasCommunityVolunteerApplications) {
    $stmt = $conn->prepare(
        "SELECT DATE(created_at) AS d, COUNT(*) AS c\n         FROM community_volunteer_applications\n         WHERE created_at >= (CURDATE() - INTERVAL ? DAY)\n         GROUP BY DATE(created_at)\n         ORDER BY d ASC"
    );
    if ($stmt) {
        $stmt->bind_param('i', $sinceDays);
        $stmt->execute();
        $res = $stmt->get_result();
        while ($row = $res->fetch_assoc()) { $commVolAppsRows[] = $row; }
        $stmt->close();
    }

    $stmt = $conn->prepare(
        "SELECT DATE(decided_at) AS d, COUNT(*) AS c\n         FROM community_volunteer_applications\n         WHERE status = 'approved' AND decided_at IS NOT NULL AND decided_at >= (CURDATE() - INTERVAL ? DAY)\n         GROUP BY DATE(decided_at)\n         ORDER BY d ASC"
    );
    if ($stmt) {
        $stmt->bind_param('i', $sinceDays);
        $stmt->execute();
        $res = $stmt->get_result();
        while ($row = $res->fetch_assoc()) { $commVolApprovedRows[] = $row; }
        $stmt->close();
    }

    $res = $conn->query("SELECT COUNT(*) AS c FROM community_volunteer_applications WHERE created_at >= (CURDATE() - INTERVAL {$sinceDays} DAY)");
    if ($res) { $volunteer['community_apps_30d'] = (int)($res->fetch_assoc()['c'] ?? 0); $res->free(); }

    $res = $conn->query("SELECT COUNT(*) AS c FROM community_volunteer_applications WHERE status = 'approved' AND decided_at IS NOT NULL AND decided_at >= (CURDATE() - INTERVAL {$sinceDays} DAY)");
    if ($res) { $volunteer['community_apps_approved_30d'] = (int)($res->fetch_assoc()['c'] ?? 0); $res->free(); }
}

$volAppsSeries = ss_series_from_rows($labels, $volAppsRows, 'd', 'c');
$volApprovedSeries = ss_series_from_rows($labels, $volApprovedRows, 'd', 'c');
$commVolAppsSeries = ss_series_from_rows($labels, $commVolAppsRows, 'd', 'c');
$commVolApprovedSeries = ss_series_from_rows($labels, $commVolApprovedRows, 'd', 'c');

$payload = [
    'labels' => $labels,
    'dau' => $dauSeries,
    'forum' => [
        'posts' => $forumPostsSeries,
        'replies' => $forumRepliesSeries,
        'reactions' => $forumReactionsSeries,
    ],
    'blog' => [
        'posts' => $blogPostsSeries,
        'comments' => $blogCommentsSeries,
        'reactions' => $blogReactionsSeries,
        'totals' => [
            'views' => $totalBlogViews,
            'posts' => $totalBlogPosts,
            'comments' => $totalBlogComments,
            'reactions' => $totalBlogReactions,
        ],
    ],
    'comments_health' => [
        'supportive' => $supportive,
        'non_supportive' => $nonSupportive,
        'total' => $commentTotals,
    ],
    'volunteer' => [
        'totals' => $volunteer,
        'applications' => [
            'submitted' => $volAppsSeries,
            'approved' => $volApprovedSeries,
            'community_submitted' => $commVolAppsSeries,
            'community_approved' => $commVolApprovedSeries,
        ],
    ],
    'kpi' => $kpi,
];

$dauChange = ss_pct_change($kpi['dau_7d'], $kpi['dau_prev_7d']);

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo htmlspecialchars($page_title); ?> | Admin</title>
    <link rel="stylesheet" href="../assets/css/styles.css">
    <style>
        body {
            background:
                radial-gradient(circle at 18% 22%, rgba(20, 184, 166, 0.16), transparent 34%),
                radial-gradient(circle at 80% 18%, rgba(123, 93, 255, 0.14), transparent 36%),
                radial-gradient(circle at 60% 72%, rgba(58, 199, 255, 0.14), transparent 38%),
                var(--light-bg);
            min-height: 100vh;
            padding: 2rem;
            margin: 0;
        }
        .page { max-width: 1400px; margin: 0 auto; }
        .topbar { display:flex; align-items:center; justify-content: space-between; gap: 12px; flex-wrap: wrap; margin-bottom: 1.25rem; }
        .title { margin:0; color: var(--text-primary); }
        .sub { color: var(--text-secondary); margin-top: 6px; }
        .card { background: rgba(16, 27, 21, 0.92); border-radius: 20px; padding: 18px; box-shadow: var(--shadow-sm); border: 1px solid rgba(240, 247, 244, 0.12); }
        .kpi-grid { display:grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 1rem; }
        .kpi { padding: 14px; border-radius: 16px; background: rgba(16, 27, 21, 0.65); border: 1px solid rgba(240, 247, 244, 0.12); }
        .kpi .label { color: var(--text-secondary); font-weight: 800; font-size: 0.9rem; }
        .kpi .value { font-size: 1.6rem; font-weight: 900; color: var(--text-primary); margin-top: 6px; }
        .kpi .delta { margin-top: 6px; font-weight: 800; }
        .delta-up { color: #15803d; }
        .delta-down { color: #b91c1c; }
        .muted { color: var(--text-secondary); }
        .section-title { margin: 0 0 10px 0; font-size: 1.05rem; color: var(--text-primary); }
        .chart-wrap { height: 260px; }
        .chart-wrap.tall { height: 320px; }
        .row { display:grid; grid-template-columns: 1fr 1fr; gap: 1.25rem; }
        @media (max-width: 980px) { .row { grid-template-columns: 1fr; } }
        .btn-link { text-decoration:none; padding: 10px 14px; border-radius: 12px; border: 1px solid rgba(240, 247, 244, 0.12); background: rgba(16, 27, 21, 0.65); font-weight: 800; display:inline-flex; align-items:center; gap: 8px; color: var(--text-primary); }
        .pill { display:inline-flex; align-items:center; padding: 6px 10px; border-radius: 999px; font-weight: 900; font-size: 0.85rem; background: rgba(57, 255, 20, 0.12); color: rgba(240, 247, 244, 0.96); }
        .note { font-size: 0.92rem; color: var(--text-secondary); line-height: 1.45; }
    </style>
</head>
<body>
<div class="page">
    <div class="topbar">
        <div>
            <h1 class="title">Analytics &amp; Insights</h1>
            <div class="sub">Monitoring growth, engagement, and community health (last <?php echo (int)$days; ?> days).</div>
        </div>
        <div style="display:flex; gap:10px; flex-wrap:wrap; align-items:center;">
            <span class="pill">Live</span>
            <a class="btn-link" href="dashboard.php">← Back to Dashboard</a>
        </div>
    </div>

    <div class="card" style="margin-bottom: 1.25rem;">
        <h3 class="section-title">Highlights (last 7 days)</h3>
        <div class="kpi-grid">
            <div class="kpi">
                <div class="label">Daily Active Users</div>
                <div class="value"><?php echo (int)$kpi['dau_7d']; ?></div>
                <div class="delta <?php echo ($dauChange !== null && $dauChange >= 0) ? 'delta-up' : 'delta-down'; ?>">
                    <?php if ($dauChange === null): ?>
                        <span class="muted">No prior-week baseline</span>
                    <?php else: ?>
                        <?php echo ($dauChange >= 0 ? '+' : '') . number_format($dauChange, 1); ?>% vs previous 7 days
                    <?php endif; ?>
                </div>
            </div>
            <div class="kpi">
                <div class="label">Forum Posts</div>
                <div class="value"><?php echo (int)$kpi['forum_posts_7d']; ?></div>
                <div class="muted">Excludes deleted</div>
            </div>
            <div class="kpi">
                <div class="label">Forum Replies</div>
                <div class="value"><?php echo (int)$kpi['forum_replies_7d']; ?></div>
                <div class="muted">Replies + nested replies</div>
            </div>
            <div class="kpi">
                <div class="label">Blog Posts</div>
                <div class="value"><?php echo (int)$kpi['blog_posts_7d']; ?></div>
                <div class="muted">New posts</div>
            </div>
            <div class="kpi">
                <div class="label">Blog Comments</div>
                <div class="value"><?php echo (int)$kpi['blog_comments_7d']; ?></div>
                <div class="muted">New comments</div>
            </div>
        </div>
        <div class="note" style="margin-top: 12px;">
            DAU is computed from recorded activity events (login/logout/registration) available in the current tracking.
        </div>
    </div>

    <div class="row">
        <div class="card">
            <h3 class="section-title">Daily Active Users (DAU)</h3>
            <div class="chart-wrap tall"><canvas id="chart-dau"></canvas></div>
        </div>
        <div class="card">
            <h3 class="section-title">Supportive vs Non-Supportive Ratio</h3>
            <div class="chart-wrap"><canvas id="chart-support"></canvas></div>
            <div class="note" style="margin-top: 10px;">
                Non-supportive is estimated from flagged + reported items (last <?php echo (int)$days; ?> days).
            </div>
        </div>
    </div>

    <div class="row" style="margin-top: 1.25rem;">
        <div class="card">
            <h3 class="section-title">Forum Activity Trends</h3>
            <div class="chart-wrap tall"><canvas id="chart-forum"></canvas></div>
            <div class="note" style="margin-top: 10px;">Posts, replies, and reactions over time.</div>
        </div>
        <div class="card">
            <h3 class="section-title">Blog Engagement</h3>
            <div class="kpi-grid" style="margin-bottom: 12px;">
                <div class="kpi"><div class="label">Total Blog Views</div><div class="value"><?php echo (int)$totalBlogViews; ?></div></div>
                <div class="kpi"><div class="label">Total Posts</div><div class="value"><?php echo (int)$totalBlogPosts; ?></div></div>
                <div class="kpi"><div class="label">Total Comments</div><div class="value"><?php echo (int)$totalBlogComments; ?></div></div>
                <div class="kpi"><div class="label">Total Reactions</div><div class="value"><?php echo (int)$totalBlogReactions; ?></div></div>
            </div>
            <div class="chart-wrap"><canvas id="chart-blog"></canvas></div>
        </div>
    </div>

    <div class="card" style="margin-top: 1.25rem;">
        <h3 class="section-title">Volunteer Impact</h3>
        <div class="kpi-grid" style="margin-bottom: 12px;">
            <div class="kpi"><div class="label">Approved Volunteers</div><div class="value"><?php echo (int)$volunteer['approved_total']; ?></div></div>
            <div class="kpi"><div class="label">Active Volunteers</div><div class="value"><?php echo (int)$volunteer['active_total']; ?></div></div>
            <div class="kpi"><div class="label">Total Support Hours</div><div class="value"><?php echo number_format((float)$volunteer['total_support_hours'], 1); ?></div></div>
            <div class="kpi">
                <div class="label">Applications (30d)</div>
                <div class="value"><?php echo (int)$volunteer['applications_30d']; ?></div>
                <div class="muted"><?php echo (int)$volunteer['applications_approved_30d']; ?> approved</div>
            </div>
            <div class="kpi">
                <div class="label">Community Volunteer Apps (30d)</div>
                <div class="value"><?php echo (int)$volunteer['community_apps_30d']; ?></div>
                <div class="muted"><?php echo (int)$volunteer['community_apps_approved_30d']; ?> approved</div>
            </div>
        </div>

        <div class="row">
            <div>
                <div class="chart-wrap"><canvas id="chart-vol-apps"></canvas></div>
                <div class="note" style="margin-top: 10px;">Volunteer applications: submitted vs approved.</div>
            </div>
            <div>
                <div class="chart-wrap"><canvas id="chart-comm-vol-apps"></canvas></div>
                <div class="note" style="margin-top: 10px;">Community volunteer apps: submitted vs approved.</div>
            </div>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.umd.min.js"></script>
<script>
    const DATA = <?php echo json_encode($payload, JSON_UNESCAPED_SLASHES); ?>;

    function baseOptions() {
        return {
            responsive: true,
            maintainAspectRatio: false,
            interaction: { mode: 'index', intersect: false },
            plugins: { legend: { display: true }, tooltip: { enabled: true } },
            scales: {
                x: { grid: { display: false }, ticks: { maxTicksLimit: 8 } },
                y: { beginAtZero: true, grid: { color: 'rgba(0,0,0,0.06)' } }
            }
        };
    }

    function makeLine(id, labels, datasets) {
        const el = document.getElementById(id);
        if (!el) return;
        new Chart(el, { type: 'line', data: { labels, datasets }, options: baseOptions() });
    }

    function makeBar(id, labels, datasets) {
        const el = document.getElementById(id);
        if (!el) return;
        const opts = baseOptions();
        opts.scales.x.stacked = true;
        opts.scales.y.stacked = true;
        new Chart(el, { type: 'bar', data: { labels, datasets }, options: opts });
    }

    makeLine('chart-dau', DATA.labels, [{
        label: 'DAU',
        data: DATA.dau,
        borderColor: '#0EA5E9',
        backgroundColor: 'rgba(14,165,233,0.14)',
        tension: 0.25,
        fill: true,
        pointRadius: 2,
    }]);

    makeLine('chart-forum', DATA.labels, [
        { label: 'Posts', data: DATA.forum.posts, borderColor: '#7B5DFF', backgroundColor: 'rgba(123,93,255,0.10)', tension: 0.25, fill: true, pointRadius: 2 },
        { label: 'Replies', data: DATA.forum.replies, borderColor: '#14B8A6', backgroundColor: 'rgba(20,184,166,0.10)', tension: 0.25, fill: true, pointRadius: 2 },
        { label: 'Reactions', data: DATA.forum.reactions, borderColor: '#F59E0B', backgroundColor: 'rgba(245,158,11,0.10)', tension: 0.25, fill: true, pointRadius: 2 },
    ]);

    makeLine('chart-blog', DATA.labels, [
        { label: 'Posts', data: DATA.blog.posts, borderColor: '#1d4ed8', backgroundColor: 'rgba(29,78,216,0.10)', tension: 0.25, fill: true, pointRadius: 2 },
        { label: 'Comments', data: DATA.blog.comments, borderColor: '#16a34a', backgroundColor: 'rgba(22,163,74,0.10)', tension: 0.25, fill: true, pointRadius: 2 },
        { label: 'Reactions', data: DATA.blog.reactions, borderColor: '#db2777', backgroundColor: 'rgba(219,39,119,0.10)', tension: 0.25, fill: true, pointRadius: 2 },
    ]);

    (function () {
        const el = document.getElementById('chart-support');
        if (!el) return;
        const total = DATA.comments_health.total || 0;
        const supportive = DATA.comments_health.supportive || 0;
        const nonSupportive = DATA.comments_health.non_supportive || 0;

        new Chart(el, {
            type: 'doughnut',
            data: {
                labels: ['Supportive / Healthy', 'Flagged / Reported'],
                datasets: [{
                    data: [supportive, nonSupportive],
                    backgroundColor: ['rgba(34,197,94,0.65)', 'rgba(239,68,68,0.65)'],
                    borderColor: ['rgba(34,197,94,1)', 'rgba(239,68,68,1)'],
                    borderWidth: 1,
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: { position: 'bottom' },
                    tooltip: {
                        callbacks: {
                            label: (ctx) => {
                                const v = ctx.raw || 0;
                                const pct = total ? ((v / total) * 100).toFixed(1) : '0.0';
                                return `${ctx.label}: ${v} (${pct}%)`;
                            }
                        }
                    }
                }
            }
        });
    })();

    makeBar('chart-vol-apps', DATA.labels, [
        { label: 'Submitted', data: DATA.volunteer.applications.submitted, backgroundColor: 'rgba(59,130,246,0.55)' },
        { label: 'Approved', data: DATA.volunteer.applications.approved, backgroundColor: 'rgba(34,197,94,0.55)' },
    ]);

    makeBar('chart-comm-vol-apps', DATA.labels, [
        { label: 'Submitted', data: DATA.volunteer.applications.community_submitted, backgroundColor: 'rgba(99,102,241,0.55)' },
        { label: 'Approved', data: DATA.volunteer.applications.community_approved, backgroundColor: 'rgba(16,185,129,0.55)' },
    ]);
</script>

</body>
</html>

<?php
// updated by shuvo (end)
?>

function ss_series_from_rows(array $labels, array $rows, string $dateKey, string $valueKey): array {
    $map = [];
    foreach ($rows as $r) {
        $map[(string)$r[$dateKey]] = (int)$r[$valueKey];
    }
    $series = [];
    foreach ($labels as $lab) {
        $series[] = (int)($map[$lab] ?? 0);
    }
    return $series;
}

$days = 30;
$labels = ss_build_date_labels($days);
$sinceDays = $days - 1;

// ---------- Daily Active Users (DAU) ----------
$dauRows = [];
$hasActivityLog = ss_table_exists($conn, 'activity_log');
if ($hasActivityLog) {
    $stmt = $conn->prepare(
        "SELECT DATE(created_at) AS d, COUNT(DISTINCT user_id) AS c\n         FROM activity_log\n         WHERE user_id IS NOT NULL AND created_at >= (CURDATE() - INTERVAL ? DAY)\n         GROUP BY DATE(created_at)\n         ORDER BY d ASC"
    );
    if ($stmt) {
        $stmt->bind_param('i', $sinceDays);
        $stmt->execute();
        $res = $stmt->get_result();
        while ($row = $res->fetch_assoc()) { $dauRows[] = $row; }
        $stmt->close();
    }
}
$dauSeries = ss_series_from_rows($labels, $dauRows, 'd', 'c');

// ---------- Forum Activity Trends ----------
$forumPostsRows = [];
$forumRepliesRows = [];
$forumReactionsRows = [];

$hasForumPosts = ss_table_exists($conn, 'forum_posts');
$hasForumReplies = ss_table_exists($conn, 'forum_replies');
$hasForumCommentReplies = ss_table_exists($conn, 'forum_comment_replies');
$hasForumReactions = ss_table_exists($conn, 'forum_post_reactions');

if ($hasForumPosts) {
    $stmt = $conn->prepare(
        "SELECT DATE(created_at) AS d, COUNT(*) AS c\n         FROM forum_posts\n         WHERE created_at >= (CURDATE() - INTERVAL ? DAY) AND status <> 'deleted'\n         GROUP BY DATE(created_at)\n         ORDER BY d ASC"
    );
    if ($stmt) {
        $stmt->bind_param('i', $sinceDays);
        $stmt->execute();
        $res = $stmt->get_result();
        while ($row = $res->fetch_assoc()) { $forumPostsRows[] = $row; }
        $stmt->close();
    }
}

$replyMap = [];
if ($hasForumReplies) {
    $stmt = $conn->prepare(
        "SELECT DATE(created_at) AS d, COUNT(*) AS c\n         FROM forum_replies\n         WHERE created_at >= (CURDATE() - INTERVAL ? DAY) AND status <> 'deleted'\n         GROUP BY DATE(created_at)\n         ORDER BY d ASC"
    );
    if ($stmt) {
        $stmt->bind_param('i', $sinceDays);
        $stmt->execute();
        $res = $stmt->get_result();
        while ($row = $res->fetch_assoc()) {
            $d = (string)$row['d'];
            $replyMap[$d] = (int)($replyMap[$d] ?? 0) + (int)$row['c'];
        }
        $stmt->close();
    }
}
if ($hasForumCommentReplies) {
    $stmt = $conn->prepare(
        "SELECT DATE(created_at) AS d, COUNT(*) AS c\n         FROM forum_comment_replies\n         WHERE created_at >= (CURDATE() - INTERVAL ? DAY) AND status <> 'deleted'\n         GROUP BY DATE(created_at)\n         ORDER BY d ASC"
    );
    if ($stmt) {
        $stmt->bind_param('i', $sinceDays);
        $stmt->execute();
        $res = $stmt->get_result();
        while ($row = $res->fetch_assoc()) {
            $d = (string)$row['d'];
            $replyMap[$d] = (int)($replyMap[$d] ?? 0) + (int)$row['c'];
        }
        $stmt->close();
    }
}
foreach ($replyMap as $d => $c) {
    $forumRepliesRows[] = ['d' => $d, 'c' => $c];
}

if ($hasForumReactions) {
    $stmt = $conn->prepare(
        "SELECT DATE(created_at) AS d, COUNT(*) AS c\n         FROM forum_post_reactions\n         WHERE created_at >= (CURDATE() - INTERVAL ? DAY)\n         GROUP BY DATE(created_at)\n         ORDER BY d ASC"
    );
    if ($stmt) {
        $stmt->bind_param('i', $sinceDays);
        $stmt->execute();
        $res = $stmt->get_result();
        while ($row = $res->fetch_assoc()) { $forumReactionsRows[] = $row; }
        $stmt->close();
    }
}

$forumPostsSeries = ss_series_from_rows($labels, $forumPostsRows, 'd', 'c');
$forumRepliesSeries = ss_series_from_rows($labels, $forumRepliesRows, 'd', 'c');
$forumReactionsSeries = ss_series_from_rows($labels, $forumReactionsRows, 'd', 'c');

// ---------- Blog Engagement ----------
$blogPostsRows = [];
$blogCommentsRows = [];
$blogReactionsRows = [];

$hasBlogPosts = ss_table_exists($conn, 'blog_posts');
$hasBlogComments = ss_table_exists($conn, 'blog_comments');
$hasBlogReactions = ss_table_exists($conn, 'blog_post_reactions');

$totalBlogViews = 0;
$totalBlogPosts = 0;
$totalBlogComments = 0;
$totalBlogReactions = 0;

if ($hasBlogPosts) {
    $res = $conn->query("SELECT SUM(view_count) AS v, COUNT(*) AS c FROM blog_posts WHERE status <> 'deleted'");
    if ($res) {
        $row = $res->fetch_assoc();
        $totalBlogViews = (int)($row['v'] ?? 0);
        $totalBlogPosts = (int)($row['c'] ?? 0);
        $res->free();
    }

    $stmt = $conn->prepare(
        "SELECT DATE(created_at) AS d, COUNT(*) AS c\n         FROM blog_posts\n         WHERE created_at >= (CURDATE() - INTERVAL ? DAY) AND status <> 'deleted'\n         GROUP BY DATE(created_at)\n         ORDER BY d ASC"
    );
    if ($stmt) {
        $stmt->bind_param('i', $sinceDays);
        $stmt->execute();
        $res = $stmt->get_result();
        while ($row = $res->fetch_assoc()) { $blogPostsRows[] = $row; }
        $stmt->close();
    }
}

if ($hasBlogComments) {
    $res = $conn->query("SELECT COUNT(*) AS c FROM blog_comments WHERE status <> 'deleted'");
    if ($res) { $totalBlogComments = (int)($res->fetch_assoc()['c'] ?? 0); $res->free(); }

    $stmt = $conn->prepare(
        "SELECT DATE(created_at) AS d, COUNT(*) AS c\n         FROM blog_comments\n         WHERE created_at >= (CURDATE() - INTERVAL ? DAY) AND status <> 'deleted'\n         GROUP BY DATE(created_at)\n         ORDER BY d ASC"
    );
    if ($stmt) {
        $stmt->bind_param('i', $sinceDays);
        $stmt->execute();
        $res = $stmt->get_result();
        while ($row = $res->fetch_assoc()) { $blogCommentsRows[] = $row; }
        $stmt->close();
    }
}

if ($hasBlogReactions) {
    $res = $conn->query("SELECT COUNT(*) AS c FROM blog_post_reactions");
    if ($res) { $totalBlogReactions = (int)($res->fetch_assoc()['c'] ?? 0); $res->free(); }

    $stmt = $conn->prepare(
        "SELECT DATE(created_at) AS d, COUNT(*) AS c\n         FROM blog_post_reactions\n         WHERE created_at >= (CURDATE() - INTERVAL ? DAY)\n         GROUP BY DATE(created_at)\n         ORDER BY d ASC"
    );
    if ($stmt) {
        $stmt->bind_param('i', $sinceDays);
        $stmt->execute();
        $res = $stmt->get_result();
        while ($row = $res->fetch_assoc()) { $blogReactionsRows[] = $row; }
        $stmt->close();
    }
}

$blogPostsSeries = ss_series_from_rows($labels, $blogPostsRows, 'd', 'c');
$blogCommentsSeries = ss_series_from_rows($labels, $blogCommentsRows, 'd', 'c');
$blogReactionsSeries = ss_series_from_rows($labels, $blogReactionsRows, 'd', 'c');

// ---------- Supportive vs Non-Supportive (flagged/reported) ----------
$commentTotals = 0;
$commentFlagged = 0;
$commentReportedDistinct = 0;

function ss_count_status(mysqli $conn, string $table, int $sinceDays, string $status): int {
    $stmt = $conn->prepare("SELECT COUNT(*) AS c FROM {$table} WHERE created_at >= (CURDATE() - INTERVAL ? DAY) AND status = ?");
    if (!$stmt) return 0;
    $stmt->bind_param('is', $sinceDays, $status);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    return (int)($row['c'] ?? 0);
}
function ss_count_total_not_deleted(mysqli $conn, string $table, int $sinceDays): int {
    $stmt = $conn->prepare("SELECT COUNT(*) AS c FROM {$table} WHERE created_at >= (CURDATE() - INTERVAL ? DAY) AND status <> 'deleted'");
    if (!$stmt) return 0;
    $stmt->bind_param('i', $sinceDays);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    return (int)($row['c'] ?? 0);
}

$commentTables = ['forum_replies','forum_comment_replies','blog_comments','community_comments','community_comment_replies'];
foreach ($commentTables as $t) {
    if (!ss_table_exists($conn, $t)) continue;
    $commentTotals += ss_count_total_not_deleted($conn, $t, $sinceDays);
    $commentFlagged += ss_count_status($conn, $t, $sinceDays, 'flagged');
}

if (ss_table_exists($conn, 'content_reports')) {
    $stmt = $conn->prepare(
        "SELECT COUNT(DISTINCT CONCAT(content_type, ':', content_id)) AS c\n         FROM content_reports\n         WHERE created_at >= (CURDATE() - INTERVAL ? DAY)\n           AND content_type IN ('forum_reply','forum_comment_reply','community_comment','community_reply')"
    );
    if ($stmt) {
        $stmt->bind_param('i', $sinceDays);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        $commentReportedDistinct = (int)($row['c'] ?? 0);
    }
}

$nonSupportive = $commentFlagged + $commentReportedDistinct;
if ($nonSupportive > $commentTotals) { $nonSupportive = $commentTotals; }
$supportive = max(0, $commentTotals - $nonSupportive);

// ---------- Volunteer Impact ----------
$volunteer = [
    'approved_total' => 0,
    'active_total' => 0,
    'total_support_hours' => 0.0,
];

if (ss_table_exists($conn, 'volunteers')) {
    $res = $conn->query("SELECT\n        SUM(CASE WHEN approval_status = 'approved' THEN 1 ELSE 0 END) AS approved_total,\n        SUM(CASE WHEN is_active_volunteer = 1 THEN 1 ELSE 0 END) AS active_total,\n        COALESCE(SUM(total_support_hours), 0) AS total_support_hours\n        FROM volunteers");
    if ($res) {
        $row = $res->fetch_assoc();
        $volunteer['approved_total'] = (int)($row['approved_total'] ?? 0);
        $volunteer['active_total'] = (int)($row['active_total'] ?? 0);
        $volunteer['total_support_hours'] = (float)($row['total_support_hours'] ?? 0);
        $res->free();
    }
}

$payload = [
    'labels' => $labels,
    'dau' => $dauSeries,
    'forum' => [
        'posts' => $forumPostsSeries,
        'replies' => $forumRepliesSeries,
        'reactions' => $forumReactionsSeries,
    ],
    'blog' => [
        'posts' => $blogPostsSeries,
        'comments' => $blogCommentsSeries,
        'reactions' => $blogReactionsSeries,
        'totals' => [
            'views' => $totalBlogViews,
            'posts' => $totalBlogPosts,
            'comments' => $totalBlogComments,
            'reactions' => $totalBlogReactions,
        ]
    ],
    'comments_health' => [
        'supportive' => $supportive,
        'non_supportive' => $nonSupportive,
        'total' => $commentTotals,
    ],
    'volunteer' => $volunteer,
];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo htmlspecialchars($page_title); ?> | Admin</title>
    <link rel="stylesheet" href="../assets/css/styles.css">
    <style>
        body {
            background:
                radial-gradient(circle at 18% 22%, rgba(20, 184, 166, 0.16), transparent 34%),
                radial-gradient(circle at 80% 18%, rgba(123, 93, 255, 0.14), transparent 36%),
                radial-gradient(circle at 60% 72%, rgba(58, 199, 255, 0.14), transparent 38%),
                var(--light-bg);
            min-height: 100vh;
            padding: 2rem;
            margin: 0;
        }
        .page { max-width: 1400px; margin: 0 auto; }
        .topbar { display:flex; align-items:center; justify-content: space-between; gap: 12px; flex-wrap: wrap; margin-bottom: 1.25rem; }
        .title { margin:0; color: var(--text-primary); }
        .sub { color: var(--text-secondary); margin-top: 6px; }
        .grid { display:grid; grid-template-columns: repeat(auto-fit, minmax(320px, 1fr)); gap: 1.25rem; }
        .card { background: var(--bg-card, #F8F9F7); border-radius: 20px; padding: 18px; box-shadow: var(--shadow-sm); border: 1px solid rgba(0,0,0,0.04); }
        .chart-wrap { height: 300px; }
        .row { display:grid; grid-template-columns: 1fr 1fr; gap: 1.25rem; }
        @media (max-width: 980px) { .row { grid-template-columns: 1fr; } }
        .btn-link { text-decoration:none; padding: 10px 14px; border-radius: 12px; border: 1px solid var(--border-soft, #D8E2DD); background: var(--bg-card, #F8F9F7); font-weight: 800; display:inline-flex; align-items:center; gap: 8px; }
        .pill { display:inline-flex; align-items:center; padding: 6px 10px; border-radius: 999px; font-weight: 900; font-size: 0.85rem; background: rgba(59,130,246,0.12); color: #1d4ed8; }
        .note { font-size: 0.92rem; color: var(--text-secondary); line-height: 1.45; }
    </style>
</head>
<body>
<div class="page">
    <div class="topbar">
        <div>
            <h1 class="title">Analytics &amp; Insights</h1>
            <div class="sub">Dashboard metrics (last <?php echo (int)$days; ?> days)</div>
        </div>
        <div style="display:flex; gap:10px; flex-wrap:wrap; align-items:center;">
            <span class="pill">Live</span>
            <a class="btn-link" href="dashboard.php">← Back to Dashboard</a>
        </div>
    </div>

    <div class="row">
        <div class="card">
            <h3 style="margin:0 0 10px 0;">DAU Over Time</h3>
            <div class="chart-wrap"><canvas id="chart-dau"></canvas></div>
        </div>
        <div class="card">
            <h3 style="margin:0 0 10px 0;">Supportive vs Non-Supportive</h3>
            <div class="chart-wrap"><canvas id="chart-support"></canvas></div>
            <div class="note" style="margin-top: 10px;">Non-supportive is based on flagged/reported content in the last <?php echo (int)$days; ?> days.</div>
        </div>
    </div>

    <div class="row" style="margin-top: 1.25rem;">
        <div class="card">
            <h3 style="margin:0 0 10px 0;">Forum Trends</h3>
            <div class="chart-wrap"><canvas id="chart-forum"></canvas></div>
        </div>
        <div class="card">
            <h3 style="margin:0 0 10px 0;">Blog Engagement</h3>
            <div class="note" style="margin-bottom: 10px;">Total blog views: <strong><?php echo (int)$totalBlogViews; ?></strong></div>
            <div class="chart-wrap"><canvas id="chart-blog"></canvas></div>
        </div>
    </div>

    <div class="card" style="margin-top: 1.25rem;">
        <h3 style="margin:0 0 10px 0;">Volunteer Impact</h3>
        <div class="note" style="margin-bottom: 10px;">
            Approved: <strong><?php echo (int)$volunteer['approved_total']; ?></strong> • Active: <strong><?php echo (int)$volunteer['active_total']; ?></strong> • Total support hours: <strong><?php echo number_format((float)$volunteer['total_support_hours'], 1); ?></strong>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.umd.min.js"></script>
<script>
    const DATA = <?php echo json_encode($payload, JSON_UNESCAPED_SLASHES); ?>;

    function lineChart(id, labels, datasets) {
        const el = document.getElementById(id);
        if (!el) return;
        new Chart(el, {
            type: 'line',
            data: { labels, datasets },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                interaction: { mode: 'index', intersect: false },
                plugins: { legend: { display: true } },
                scales: {
                    x: { grid: { display: false }, ticks: { maxTicksLimit: 8 } },
                    y: { beginAtZero: true, grid: { color: 'rgba(0,0,0,0.06)' } }
                }
            }
        });
    }

    // DAU
    lineChart('chart-dau', DATA.labels, [{
        label: 'DAU',
        data: DATA.dau,
        borderColor: '#0EA5E9',
        backgroundColor: 'rgba(14,165,233,0.14)',
        tension: 0.25,
        fill: true,
        pointRadius: 2,
    }]);

    // Forum
    lineChart('chart-forum', DATA.labels, [
        { label: 'Posts', data: DATA.forum.posts, borderColor: '#7B5DFF', backgroundColor: 'rgba(123,93,255,0.10)', tension: 0.25, fill: true, pointRadius: 2 },
        { label: 'Replies', data: DATA.forum.replies, borderColor: '#14B8A6', backgroundColor: 'rgba(20,184,166,0.10)', tension: 0.25, fill: true, pointRadius: 2 },
        { label: 'Reactions', data: DATA.forum.reactions, borderColor: '#F59E0B', backgroundColor: 'rgba(245,158,11,0.10)', tension: 0.25, fill: true, pointRadius: 2 },
    ]);

    // Blog
    lineChart('chart-blog', DATA.labels, [
        { label: 'Posts', data: DATA.blog.posts, borderColor: '#1d4ed8', backgroundColor: 'rgba(29,78,216,0.10)', tension: 0.25, fill: true, pointRadius: 2 },
        { label: 'Comments', data: DATA.blog.comments, borderColor: '#16a34a', backgroundColor: 'rgba(22,163,74,0.10)', tension: 0.25, fill: true, pointRadius: 2 },
        { label: 'Reactions', data: DATA.blog.reactions, borderColor: '#db2777', backgroundColor: 'rgba(219,39,119,0.10)', tension: 0.25, fill: true, pointRadius: 2 },
    ]);

    // Supportive vs Non-supportive
    (function () {
        const el = document.getElementById('chart-support');
        if (!el) return;
        const total = DATA.comments_health.total || 0;
        const supportive = DATA.comments_health.supportive || 0;
        const nonSupportive = DATA.comments_health.non_supportive || 0;

        new Chart(el, {
            type: 'doughnut',
            data: {
                labels: ['Supportive / Healthy', 'Flagged / Reported'],
                datasets: [{
                    data: [supportive, nonSupportive],
                    backgroundColor: ['rgba(34,197,94,0.65)', 'rgba(239,68,68,0.65)'],
                    borderColor: ['rgba(34,197,94,1)', 'rgba(239,68,68,1)'],
                    borderWidth: 1,
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: { position: 'bottom' },
                    tooltip: { callbacks: { label: (ctx) => {
                        const v = ctx.raw || 0;
                        const pct = total ? ((v / total) * 100).toFixed(1) : '0.0';
                        return `${ctx.label}: ${v} (${pct}%)`;
                    }}} }
            }
        });
    })();
</script>
</body>
</html>

<?php
// updated by shuvo (end)
