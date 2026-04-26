<?php
// updated by shuvo starts

/**
 * Admin – Reported Content (Forum + Community)
 */
require_once '../config/config.php';
require_admin();

$db = Database::getInstance();
$conn = $db->getConnection();

// Ensure table exists
$tblRes = @$conn->query("SHOW TABLES LIKE 'content_reports'");
$hasReportsTable = ($tblRes && $tblRes->num_rows > 0);
if ($tblRes) { $tblRes->free(); }
if (!$hasReportsTable) {
    die('Reports table is missing. Please run the updated schema.');
}

$action_message = '';
$action_type = 'success';

$allowed_status = ['all', 'pending', 'reviewed', 'action_taken', 'dismissed'];
$allowed_update_status = ['pending', 'reviewed', 'action_taken', 'dismissed'];

$allowed_content_types = ['forum_post', 'forum_reply', 'forum_comment_reply', 'community_post', 'community_comment', 'community_reply'];

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_report_status'])) {
    $content_type_post = strtolower(trim((string)($_POST['content_type'] ?? '')));
    $content_id_post = (int)($_POST['content_id'] ?? 0);
    // IMPORTANT: forum reports store community_id as NULL in DB.
    // Using 0 here breaks `(community_id <=> ?)` comparisons, so status updates never match.
    $community_id_post = null;
    if (str_starts_with($content_type_post, 'community_')) {
        $community_id_post = (int)($_POST['community_id'] ?? 0);
    }
    $new_status = strtolower(trim((string)($_POST['status'] ?? 'pending')));

    if ($content_id_post > 0 && in_array($content_type_post, $allowed_content_types, true) && in_array($new_status, $allowed_update_status, true)) {
        $stmt = $conn->prepare('UPDATE content_reports SET status = ?, reviewed_by = ?, reviewed_at = NOW() WHERE content_type = ? AND content_id = ? AND (community_id <=> ?)');
        if ($stmt) {
            $admin_id = (int)get_admin_id();
            $stmt->bind_param('sisii', $new_status, $admin_id, $content_type_post, $content_id_post, $community_id_post);
            $stmt->execute();
            $stmt->close();
            $action_message = 'Reports updated.';
        } else {
            $action_type = 'error';
            $action_message = 'Database error.';
        }
    } else {
        $action_type = 'error';
        $action_message = 'Invalid report update.';
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_reported_content'])) {
    $content_type_post = strtolower(trim((string)($_POST['content_type'] ?? '')));
    $content_id_post = (int)($_POST['content_id'] ?? 0);
    $community_id_post = null;
    if (str_starts_with($content_type_post, 'community_')) {
        $community_id_post = (int)($_POST['community_id'] ?? 0);
    }

    if ($content_id_post > 0 && in_array($content_type_post, $allowed_content_types, true)) {
        $admin_id = (int)get_admin_id();
        $deleted_ok = false;

        if ($content_type_post === 'forum_post') {
            $stmt = $conn->prepare("UPDATE forum_posts SET status = 'deleted' WHERE post_id = ?");
            if ($stmt) {
                $stmt->bind_param('i', $content_id_post);
                $deleted_ok = $stmt->execute();
                $stmt->close();
            }
        } elseif ($content_type_post === 'forum_reply') {
            $stmt = $conn->prepare("UPDATE forum_replies SET status = 'deleted' WHERE reply_id = ?");
            if ($stmt) {
                $stmt->bind_param('i', $content_id_post);
                $deleted_ok = $stmt->execute();
                $stmt->close();
            }
        } elseif ($content_type_post === 'forum_comment_reply') {
            $stmt = $conn->prepare("UPDATE forum_comment_replies SET status = 'deleted' WHERE comment_reply_id = ?");
            if ($stmt) {
                $stmt->bind_param('i', $content_id_post);
                $deleted_ok = $stmt->execute();
                $stmt->close();
            }
        } elseif ($content_type_post === 'community_post') {
            $stmt = $conn->prepare("UPDATE community_posts SET status = 'deleted' WHERE post_id = ? AND community_id = ?");
            if ($stmt) {
                $stmt->bind_param('ii', $content_id_post, $community_id_post);
                $deleted_ok = $stmt->execute();
                $stmt->close();
            }
        } elseif ($content_type_post === 'community_comment') {
            $stmt = $conn->prepare("UPDATE community_comments SET status = 'deleted' WHERE comment_id = ? AND community_id = ?");
            if ($stmt) {
                $stmt->bind_param('ii', $content_id_post, $community_id_post);
                $deleted_ok = $stmt->execute();
                $stmt->close();
            }
        } else { // community_reply
            $stmt = $conn->prepare("UPDATE community_comment_replies SET status = 'deleted' WHERE reply_id = ? AND community_id = ?");
            if ($stmt) {
                $stmt->bind_param('ii', $content_id_post, $community_id_post);
                $deleted_ok = $stmt->execute();
                $stmt->close();
            }
        }

        if ($deleted_ok) {
            $stmt = $conn->prepare('UPDATE content_reports SET status = \'action_taken\', reviewed_by = ?, reviewed_at = NOW() WHERE content_type = ? AND content_id = ? AND (community_id <=> ?)');
            if ($stmt) {
                $stmt->bind_param('isii', $admin_id, $content_type_post, $content_id_post, $community_id_post);
                $stmt->execute();
                $stmt->close();
            }
            $action_message = 'Content deleted and reports marked as action taken.';
        } else {
            $action_type = 'error';
            $action_message = 'Unable to delete content (database error or content not found).';
        }
    } else {
        $action_type = 'error';
        $action_message = 'Invalid delete request.';
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['flag_reported_content'])) {
    $content_type_post = strtolower(trim((string)($_POST['content_type'] ?? '')));
    $content_id_post = (int)($_POST['content_id'] ?? 0);
    $community_id_post = null;
    if (str_starts_with($content_type_post, 'community_')) {
        $community_id_post = (int)($_POST['community_id'] ?? 0);
    }

    if ($content_id_post > 0 && in_array($content_type_post, $allowed_content_types, true)) {
        $admin_id = (int)get_admin_id();
        $flagged_ok = false;

        if ($content_type_post === 'forum_post') {
            $stmt = $conn->prepare("UPDATE forum_posts SET status = 'flagged' WHERE post_id = ?");
            if ($stmt) {
                $stmt->bind_param('i', $content_id_post);
                $flagged_ok = $stmt->execute();
                $stmt->close();
            }
        } elseif ($content_type_post === 'forum_reply') {
            $stmt = $conn->prepare("UPDATE forum_replies SET status = 'flagged' WHERE reply_id = ?");
            if ($stmt) {
                $stmt->bind_param('i', $content_id_post);
                $flagged_ok = $stmt->execute();
                $stmt->close();
            }
        } elseif ($content_type_post === 'forum_comment_reply') {
            $stmt = $conn->prepare("UPDATE forum_comment_replies SET status = 'flagged' WHERE comment_reply_id = ?");
            if ($stmt) {
                $stmt->bind_param('i', $content_id_post);
                $flagged_ok = $stmt->execute();
                $stmt->close();
            }
        } elseif ($content_type_post === 'community_post') {
            $stmt = $conn->prepare("UPDATE community_posts SET status = 'flagged' WHERE post_id = ? AND community_id = ?");
            if ($stmt) {
                $stmt->bind_param('ii', $content_id_post, $community_id_post);
                $flagged_ok = $stmt->execute();
                $stmt->close();
            }
        } elseif ($content_type_post === 'community_comment') {
            $stmt = $conn->prepare("UPDATE community_comments SET status = 'flagged' WHERE comment_id = ? AND community_id = ?");
            if ($stmt) {
                $stmt->bind_param('ii', $content_id_post, $community_id_post);
                $flagged_ok = $stmt->execute();
                $stmt->close();
            }
        } else { // community_reply
            $stmt = $conn->prepare("UPDATE community_comment_replies SET status = 'flagged' WHERE reply_id = ? AND community_id = ?");
            if ($stmt) {
                $stmt->bind_param('ii', $content_id_post, $community_id_post);
                $flagged_ok = $stmt->execute();
                $stmt->close();
            }
        }

        if ($flagged_ok) {
            $stmt = $conn->prepare('UPDATE content_reports SET status = \'action_taken\', reviewed_by = ?, reviewed_at = NOW() WHERE content_type = ? AND content_id = ? AND (community_id <=> ?)');
            if ($stmt) {
                $stmt->bind_param('isii', $admin_id, $content_type_post, $content_id_post, $community_id_post);
                $stmt->execute();
                $stmt->close();
            }
            $action_message = 'Content flagged/hidden and reports marked as action taken.';
        } else {
            $action_type = 'error';
            $action_message = 'Unable to flag/hide content (database error or content not found).';
        }
    } else {
        $action_type = 'error';
        $action_message = 'Invalid flag request.';
    }
}

$status_filter = strtolower(trim((string)($_GET['status'] ?? 'pending')));
if (!in_array($status_filter, $allowed_status, true)) {
    $status_filter = 'pending';
}

$type_filter = strtolower(trim((string)($_GET['type'] ?? 'all')));
$allowed_types = array_merge(['all'], $allowed_content_types);
if (!in_array($type_filter, $allowed_types, true)) {
    $type_filter = 'all';
}

$search = trim((string)($_GET['q'] ?? ''));

// Notification counters
$pending_reports = (int)($conn->query("SELECT COUNT(*) AS c FROM content_reports WHERE status = 'pending'")?->fetch_assoc()['c'] ?? 0);
$total_reports = (int)($conn->query("SELECT COUNT(*) AS c FROM content_reports")?->fetch_assoc()['c'] ?? 0);


$params = [];
$types = '';

$sql = "
    SELECT
        g.content_type,
        g.content_id,
        g.community_id,
        g.report_count,
        g.reporters_count,
        g.categories_used,
        g.last_reported_at,
        lr.category AS last_category,
        lr.other_explanation AS last_other_explanation,
        lr.additional_context AS last_additional_context,
        u.username AS last_reporter_username,
        a.username AS reviewed_by_name,
        lr.status AS status,
        lr.reviewed_at AS reviewed_at,
        fp.title AS forum_title,
        fp.content AS forum_content,
        fp.status AS forum_status,
        cp.title AS community_title,
        cp.content AS community_content,
        cp.status AS community_status
    FROM (
        SELECT
            content_type,
            content_id,
            community_id,
            COUNT(*) AS report_count,
            COUNT(DISTINCT reporter_user_id) AS reporters_count,
            GROUP_CONCAT(DISTINCT category ORDER BY category SEPARATOR ', ') AS categories_used,
            MAX(created_at) AS last_reported_at
        FROM content_reports
";

// Build optional filters safely.
// - IMPORTANT: status filter applies to the *latest report row* (lr.status)
//   so each content item appears in exactly one status bucket.
$sql .= ' WHERE 1=1';

if ($type_filter !== 'all') {
    $sql .= ' AND content_type = ?';
    $params[] = $type_filter;
    $types .= 's';
}

if ($search !== '') {
    $sql .= ' AND (category LIKE ? OR CAST(content_id AS CHAR) LIKE ?)';
    $like = '%' . $search . '%';
    $params[] = $like;
    $params[] = $like;
    $types .= 'ss';
}

$sql .= ' GROUP BY content_type, content_id, community_id';
$sql .= ' ) g ';

$sql .= ' LEFT JOIN content_reports lr ON lr.content_type = g.content_type AND lr.content_id = g.content_id AND (lr.community_id <=> g.community_id) AND lr.created_at = g.last_reported_at';

$sql .= "
    LEFT JOIN users u ON u.user_id = lr.reporter_user_id
    LEFT JOIN admins a ON a.admin_id = lr.reviewed_by
    LEFT JOIN forum_posts fp ON (g.content_type = 'forum_post' AND fp.post_id = g.content_id)
    LEFT JOIN community_posts cp ON (g.content_type = 'community_post' AND cp.post_id = g.content_id AND cp.community_id = g.community_id)
";

// Status filter must not break when "All" is selected.
if ($status_filter !== 'all') {
    $sql .= ' WHERE lr.status = ?';
    $params[] = $status_filter;
    $types .= 's';
}

$sql .= "
    ORDER BY g.last_reported_at DESC
    LIMIT 300
";

$stmt = $conn->prepare($sql);
$rows = [];
if ($stmt) {
    // bind_param() must only run when we actually have placeholders.
    if ($types !== '' && !empty($params)) {
        $stmt->bind_param($types, ...$params);
    }
    $stmt->execute();
    $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
}

// Optional: details view for a single content item
$detail_reports = [];
$detail_content_type = strtolower(trim((string)($_GET['content_type'] ?? '')));
$detail_content_id = (int)($_GET['content_id'] ?? 0);
$detail_community_id = null;
if (str_starts_with($detail_content_type, 'community_')) {
    $detail_community_id = (int)($_GET['community_id'] ?? 0);
}
if ($detail_content_id > 0 && in_array($detail_content_type, $allowed_content_types, true)) {
    $dstmt = $conn->prepare(
        'SELECT r.report_id, r.category, r.other_explanation, r.additional_context, r.created_at, u.username AS reporter_username '
        . 'FROM content_reports r JOIN users u ON u.user_id = r.reporter_user_id '
        . 'WHERE r.content_type = ? AND r.content_id = ? AND (r.community_id <=> ?) '
        . 'ORDER BY r.created_at DESC LIMIT 50'
    );
    if ($dstmt) {
        $dstmt->bind_param('sii', $detail_content_type, $detail_content_id, $detail_community_id);
        $dstmt->execute();
        $detail_reports = $dstmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $dstmt->close();
    }
}

function ss_report_label(string $slug): string {
    return match ($slug) {
        'spam_misleading' => 'Spam or misleading content',
        'hate_harassment' => 'Hate speech or harassment',
        'misinformation' => 'Misinformation or false advice',
        'self_harm' => 'Self-harm encouragement or harmful guidance',
        'sexual_inappropriate' => 'Sexual or inappropriate content',
        'violent_abusive' => 'Violent or abusive content',
        'privacy_violation' => 'Privacy violation (personal info)',
        'other' => 'Other',
        default => $slug,
    };
}

function ss_content_link(array $r): array {
    $type = (string)($r['content_type'] ?? '');
    $id = (int)($r['content_id'] ?? 0);
    $cid = (int)($r['community_id'] ?? 0);

    if ($type === 'forum_post') {
        return ['../dashboard/forum_view.php?post_id=' . $id, 'Forum post #' . $id];
    }
    if ($type === 'forum_reply') {
        // Best-effort: we don't know post_id here; link to forum home.
        return ['../dashboard/forum.php', 'Forum reply #' . $id];
    }
    if ($type === 'forum_comment_reply') {
        return ['../dashboard/forum.php', 'Forum nested reply #' . $id];
    }
    if (str_starts_with($type, 'community_')) {
        if ($cid > 0 && $type === 'community_post') {
            return ['../dashboard/community_post_view.php?community_id=' . $cid . '&post_id=' . $id, 'Community post #' . $id];
        }
        if ($cid > 0) {
            return ['../dashboard/community_view.php?community_id=' . $cid, 'Community content #' . $id];
        }
        return ['../dashboard/community.php', 'Community content #' . $id];
    }

    return ['dashboard.php', 'Content #' . $id];
}

function ss_preview(?string $text, int $max = 220): string {
    $text = trim((string)$text);
    if ($text === '') {
        return '';
    }
    $text = preg_replace('/\s+/', ' ', $text);
    if (mb_strlen($text) <= $max) {
        return $text;
    }
    return mb_substr($text, 0, $max) . '…';
}

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Reported Content | Admin</title>
    <link rel="stylesheet" href="../assets/css/styles.css">
    <?php // updated by shuvo starts ?>
    <link rel="stylesheet" href="../assets/css/admin-ui.css">
    <?php // updated by shuvo ends ?>
    <style>
        /* updated by shuvo starts */
        body { margin: 0; }
        /* updated by shuvo ends */
        .page { max-width: 1300px; margin: 0 auto; }
        .card { background: var(--bg-card, #F8F9F7); border-radius: 20px; padding: 20px; box-shadow: var(--shadow-sm); }
        .toolbar { display:flex; justify-content: space-between; gap: 12px; flex-wrap: wrap; margin: 14px 0; }
        .row { display:flex; gap: 12px; flex-wrap: wrap; align-items:end; }
        table { width:100%; border-collapse: collapse; }
        th, td { padding: 12px; border-bottom: 1px solid var(--border-soft, #D8E2DD); text-align:left; vertical-align: top; }
        th { color: var(--text-secondary); font-size: 0.9rem; }
        .badge { display:inline-block; padding: 6px 10px; border-radius: 999px; font-weight: 800; font-size: 0.8rem; background: rgba(57, 255, 20, 0.12); color: rgba(240, 247, 244, 0.96); }
        .badge.pending { background: rgba(255,193,7,0.12); color: #ffc107; }
        .badge.reviewed { background: rgba(123,93,255,0.12); color: #a78bfa; }
        .badge.action_taken { background: rgba(34,197,94,0.12); color: #39FF14; }
        .badge.dismissed { background: rgba(239,68,68,0.12); color: #ff6b7a; }
        .btn-link { text-decoration:none; padding: 8px 12px; border-radius: 10px; border: 1px solid var(--border-soft, #D8E2DD); background: var(--bg-card, #F8F9F7); font-weight: 800; display:inline-flex; align-items:center; gap: 8px; }
        input[type="text"], select { padding: 10px; border: 2px solid var(--border-soft, #D8E2DD); border-radius: 12px; }
        .muted { color: var(--text-secondary); }
        .pill { display:inline-flex; align-items:center; gap: 6px; padding: 6px 10px; border-radius: 999px; border: 1px solid rgba(240, 247, 244, 0.12); background: rgba(16, 27, 21, 0.65); color: rgba(240, 247, 244, 0.96); font-weight: 800; }
        .snippet { white-space: pre-wrap; max-width: 520px; }
    </style>
</head>
<body class="ss-admin-body">
<?php
// updated by shuvo starts
require_once __DIR__ . '/includes/admin_ui.php';
ss_admin_ui_body_open('Reported Content', [
    'adminName' => (string)($_SESSION['admin_name'] ?? ''),
]);
// updated by shuvo ends
?>
    <div class="page">
        <div class="card">
            <div style="display:flex; justify-content: space-between; align-items:center; gap: 12px; flex-wrap: wrap;">
                <div>
                    <h1 style="margin:0;">Reported Content</h1>
                    <?php if ($pending_reports > 0): ?>
                        <div class="muted" style="margin-top: 6px;"><strong><?php echo (int)$pending_reports; ?></strong> pending reports</div>
                    <?php endif; ?>
                    <div class="muted" style="margin-top: 4px;">Total reports in database: <strong><?php echo (int)$total_reports; ?></strong></div>
                </div>
                <a class="btn-link" href="dashboard.php">← Back to Admin Dashboard</a>
            </div>

            <?php if ($action_message): ?>
                <div class="alert <?php echo $action_type === 'error' ? 'alert-error' : 'alert-success'; ?>" style="margin-top: 14px;">
                    <?php echo htmlspecialchars($action_message); ?>
                </div>
            <?php endif; ?>

            <div class="toolbar">
                <form method="GET" class="row">
                    <label>
                        Status
                        <select name="status" onchange="this.form.submit()">
                            <?php foreach ($allowed_status as $s): ?>
                                <option value="<?php echo htmlspecialchars($s); ?>" <?php echo $status_filter === $s ? 'selected' : ''; ?>>
                                    <?php echo htmlspecialchars($s === 'all' ? 'All' : ucwords(str_replace('_', ' ', $s))); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </label>

                    <label>
                        Type
                        <select name="type" onchange="this.form.submit()">
                            <?php foreach ($allowed_types as $t): ?>
                                <option value="<?php echo htmlspecialchars($t); ?>" <?php echo $type_filter === $t ? 'selected' : ''; ?>>
                                    <?php echo htmlspecialchars($t === 'all' ? 'All' : $t); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </label>

                    <label>
                        Search
                        <input type="text" name="q" placeholder="Category or content id" value="<?php echo htmlspecialchars($search); ?>">
                    </label>

                    <button class="btn btn-primary" type="submit">Filter</button>
                </form>

                <div class="muted" style="align-self:center;">Showing up to 300 most recent.</div>
            </div>

            <?php if (!empty($detail_reports)): ?>
                <div class="card" style="margin-top: 14px;">
                    <div style="display:flex; justify-content: space-between; gap: 12px; flex-wrap: wrap; align-items:center;">
                        <div>
                            <div style="font-weight: 950;">Report Details</div>
                            <div class="muted"><?php echo htmlspecialchars($detail_content_type); ?> • #<?php echo (int)$detail_content_id; ?></div>
                        </div>
                        <a class="btn-link" href="reports.php?status=<?php echo htmlspecialchars($status_filter); ?>&type=<?php echo htmlspecialchars($type_filter); ?>&q=<?php echo urlencode($search); ?>">Close</a>
                    </div>
                    <div style="margin-top: 12px;">
                        <?php foreach ($detail_reports as $dr): ?>
                            <div style="padding: 12px; border: 1px solid rgba(240, 247, 244, 0.12); border-radius: 14px; background: rgba(16, 27, 21, 0.65); margin-bottom: 10px; color: var(--text-primary);">
                                <div style="display:flex; justify-content: space-between; gap: 10px; flex-wrap: wrap;">
                                    <div class="pill"><?php echo htmlspecialchars(ss_report_label((string)$dr['category'])); ?></div>
                                    <div class="muted">By <?php echo htmlspecialchars((string)$dr['reporter_username']); ?> • <?php echo htmlspecialchars(date('M j, Y H:i', strtotime((string)$dr['created_at']))); ?></div>
                                </div>
                                <?php if (!empty($dr['other_explanation'])): ?>
                                    <div class="snippet" style="margin-top: 8px;"><strong>Other:</strong> <?php echo htmlspecialchars((string)$dr['other_explanation']); ?></div>
                                <?php endif; ?>
                                <?php if (!empty($dr['additional_context'])): ?>
                                    <div class="snippet" style="margin-top: 8px;"><strong>Context:</strong> <?php echo htmlspecialchars((string)$dr['additional_context']); ?></div>
                                <?php endif; ?>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            <?php endif; ?>

            <div style="overflow:auto;">
                <table>
                    <thead>
                        <tr>
                            <th>Content</th>
                            <th>Report</th>
                            <th>Details</th>
                            <th>Reporter</th>
                            <th>Status</th>
                            <th>Update</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($rows)): ?>
                            <tr><td colspan="6" class="muted">No reports found.</td></tr>
                        <?php else: ?>
                            <?php foreach ($rows as $r): ?>
                                <?php
                                    [$href, $label] = ss_content_link($r);
                                    $st = (string)($r['status'] ?? 'pending');
                                    $report_count = (int)($r['report_count'] ?? 1);
                                    $reporters_count = (int)($r['reporters_count'] ?? 1);
                                    $cats_used = (string)($r['categories_used'] ?? '');
                                    $title = (string)($r['forum_title'] ?? $r['community_title'] ?? '');
                                    $preview = '';
                                    if (($r['content_type'] ?? '') === 'forum_post') {
                                        $preview = ss_preview($r['forum_content'] ?? '');
                                    } elseif (($r['content_type'] ?? '') === 'community_post') {
                                        $preview = ss_preview($r['community_content'] ?? '');
                                    }
                                    $last_category = (string)($r['last_category'] ?? '');
                                    $last_reporter = (string)($r['last_reporter_username'] ?? '');
                                    $last_other = (string)($r['last_other_explanation'] ?? '');
                                    $last_context = (string)($r['last_additional_context'] ?? '');
                                ?>
                                <tr>
                                    <td>
                                        <div style="display:flex; gap: 10px; align-items:center; flex-wrap: wrap;">
                                            <a class="btn-link" href="<?php echo htmlspecialchars($href); ?>" target="_blank" rel="noopener">
                                                View
                                            </a>
                                            <span class="pill"><?php echo htmlspecialchars($label); ?></span>
                                        </div>
                                        <?php if ($title !== ''): ?>
                                            <div style="margin-top: 6px; font-weight: 850;"><?php echo htmlspecialchars($title); ?></div>
                                        <?php endif; ?>
                                        <div class="muted" style="margin-top: 6px;">
                                            <strong><?php echo (int)$report_count; ?></strong> reports • <strong><?php echo (int)$reporters_count; ?></strong> reporters • Categories: <?php echo htmlspecialchars($cats_used); ?>
                                        </div>
                                        <?php if ($preview !== ''): ?>
                                            <div class="muted" style="margin-top: 10px;">Preview: <?php echo htmlspecialchars($preview); ?></div>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <div class="pill"><?php echo htmlspecialchars((string)($r['content_type'] ?? '')); ?> • #<?php echo (int)($r['content_id'] ?? 0); ?></div>
                                        <?php if ((int)($r['community_id'] ?? 0) > 0): ?>
                                            <div class="muted" style="margin-top: 6px;">Community: #<?php echo (int)$r['community_id']; ?></div>
                                        <?php endif; ?>
                                        <div class="muted" style="margin-top: 6px;">Last report: <?php echo htmlspecialchars(date('M j, Y H:i', strtotime((string)$r['last_reported_at']))); ?></div>
                                        <?php if ($last_category !== ''): ?>
                                            <div style="margin-top: 8px;" class="pill"><?php echo htmlspecialchars(ss_report_label($last_category)); ?></div>
                                        <?php endif; ?>
                                        <div style="margin-top: 10px;">
                                            <a class="btn-link" href="reports.php?status=<?php echo htmlspecialchars($status_filter); ?>&type=<?php echo htmlspecialchars($type_filter); ?>&q=<?php echo urlencode($search); ?>&content_type=<?php echo htmlspecialchars((string)$r['content_type']); ?>&content_id=<?php echo (int)$r['content_id']; ?>&community_id=<?php echo (int)($r['community_id'] ?? 0); ?>">
                                                Details
                                            </a>
                                        </div>
                                    </td>
                                    <td>
                                        <?php if ($last_other !== ''): ?>
                                            <div class="snippet"><strong>Other:</strong> <?php echo htmlspecialchars($last_other); ?></div>
                                        <?php endif; ?>
                                        <?php if ($last_context !== ''): ?>
                                            <div class="snippet" style="margin-top: 8px;"><strong>Context:</strong> <?php echo htmlspecialchars($last_context); ?></div>
                                        <?php endif; ?>
                                        <?php if ($last_other === '' && $last_context === ''): ?>
                                            <div class="muted">No written note provided.</div>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <?php if ($last_reporter !== ''): ?>
                                            <div><?php echo htmlspecialchars($last_reporter); ?></div>
                                        <?php else: ?>
                                            <div class="muted">Unknown</div>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <span class="badge <?php echo htmlspecialchars($st); ?>"><?php echo htmlspecialchars(ucwords(str_replace('_', ' ', $st))); ?></span>
                                        <?php if (!empty($r['reviewed_by_name'])): ?>
                                            <div class="muted" style="margin-top: 6px;">By <?php echo htmlspecialchars((string)$r['reviewed_by_name']); ?></div>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <form method="POST" class="row" style="margin:0; align-items:center;">
                                            <input type="hidden" name="content_type" value="<?php echo htmlspecialchars((string)$r['content_type']); ?>">
                                            <input type="hidden" name="content_id" value="<?php echo (int)$r['content_id']; ?>">
                                            <input type="hidden" name="community_id" value="<?php echo (int)($r['community_id'] ?? 0); ?>">
                                            <select name="status">
                                                <?php foreach ($allowed_update_status as $s): ?>
                                                    <option value="<?php echo htmlspecialchars($s); ?>" <?php echo $st === $s ? 'selected' : ''; ?>>
                                                        <?php echo htmlspecialchars(ucwords(str_replace('_', ' ', $s))); ?>
                                                    </option>
                                                <?php endforeach; ?>
                                            </select>
                                            <button class="btn btn-primary" type="submit" name="update_report_status">Save</button>
                                        </form>

                                        <form method="POST" style="margin-top: 10px;" onsubmit="return confirm('Delete this content? This will also mark reports as Action Taken.');">
                                            <input type="hidden" name="content_type" value="<?php echo htmlspecialchars((string)$r['content_type']); ?>">
                                            <input type="hidden" name="content_id" value="<?php echo (int)$r['content_id']; ?>">
                                            <input type="hidden" name="community_id" value="<?php echo (int)($r['community_id'] ?? 0); ?>">
                                            <button class="btn btn-secondary" type="submit" name="delete_reported_content">Delete Content</button>
                                        </form>

                                        <form method="POST" style="margin-top: 10px;" onsubmit="return confirm('Flag/hide this content? This will also mark reports as Action Taken.');">
                                            <input type="hidden" name="content_type" value="<?php echo htmlspecialchars((string)$r['content_type']); ?>">
                                            <input type="hidden" name="content_id" value="<?php echo (int)$r['content_id']; ?>">
                                            <input type="hidden" name="community_id" value="<?php echo (int)($r['community_id'] ?? 0); ?>">
                                            <button class="btn btn-secondary" type="submit" name="flag_reported_content">Flag/Hide Content</button>
                                        </form>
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
// updated by shuvo ends
?>
