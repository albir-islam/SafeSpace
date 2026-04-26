<?php
require_once '../config/config.php';

ss_require_kids_mode();
ensure_kids_tables();

$id = (int)($_GET['id'] ?? 0);
if ($id <= 0) {
    redirect('kids_blogs.php');
}

$db = Database::getInstance();
$conn = $db->getConnection();

$kids_account_id = ss_kids_account_id();
$child_id = ss_kids_active_child_id();

$active_child_name = 'Kid';
if ($child_id > 0) {
    $c = $conn->prepare('SELECT child_name FROM kids_children WHERE child_id = ? AND kids_account_id = ? LIMIT 1');
    if ($c) {
        $c->bind_param('ii', $child_id, $kids_account_id);
        $c->execute();
        $row = $c->get_result()->fetch_assoc();
        $c->close();
        if ($row && !empty($row['child_name'])) $active_child_name = (string)$row['child_name'];
    }
}

$post = null;
$stmt = $conn->prepare("SELECT kids_post_id, title, content, created_at FROM kids_blog_posts WHERE kids_post_id = ? AND is_published = 1 LIMIT 1");
if ($stmt) {
    $stmt->bind_param('i', $id);
    $stmt->execute();
    $post = $stmt->get_result()->fetch_assoc();
    $stmt->close();
}

if (!$post) {
    redirect('kids_blogs.php');
}

$reaction_types = ['like', 'love', 'funny'];
$reaction_labels = ['like' => '👍 Like', 'love' => '❤️ Love', 'funny' => '😂 Funny'];

$my_reaction = null;
if ($child_id > 0) {
    $mr = $conn->prepare('SELECT reaction_type FROM kids_blog_post_reactions WHERE kids_post_id = ? AND child_id = ? LIMIT 1');
    if ($mr) {
        $mr->bind_param('ii', $id, $child_id);
        $mr->execute();
        $r = $mr->get_result()->fetch_assoc();
        $mr->close();
        if ($r) $my_reaction = (string)$r['reaction_type'];
    }
}

$counts = array_fill_keys($reaction_types, 0);
$rc = $conn->prepare('SELECT reaction_type, COUNT(*) AS total FROM kids_blog_post_reactions WHERE kids_post_id = ? GROUP BY reaction_type');
if ($rc) {
    $rc->bind_param('i', $id);
    $rc->execute();
    $res = $rc->get_result();
    while ($r = $res->fetch_assoc()) {
        $t = (string)$r['reaction_type'];
        if (isset($counts[$t])) $counts[$t] = (int)$r['total'];
    }
    $rc->close();
}
$total_reacts = array_sum($counts);

$comments = [];
$cc = $conn->prepare('SELECT child_name, content, created_at FROM kids_blog_comments WHERE kids_post_id = ? AND is_deleted = 0 ORDER BY created_at ASC LIMIT 200');
if ($cc) {
    $cc->bind_param('i', $id);
    $cc->execute();
    $comments = $cc->get_result()->fetch_all(MYSQLI_ASSOC);
    $cc->close();
}
$total_comments = count($comments);

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo htmlspecialchars($post['title']); ?> | Kids Blogs</title>
    <link rel="stylesheet" href="../assets/css/styles.css">
    <link rel="stylesheet" href="includes/dashboard-layout.css">
    <link rel="stylesheet" href="includes/kids-ui.css">
    <style>
        .post-card { background:#fff; border: 1px solid var(--border-soft, #D8E2DD); border-radius: 16px; padding: 18px; box-shadow: 0 10px 30px rgba(0,0,0,.04); }
        .post-header-row { display:flex; gap: 12px; align-items:center; }
        .post-avatar {
            width: 44px; height: 44px;
            border-radius: 14px;
            background: rgba(127,175,163,.18);
            border: 1px solid var(--border-soft, #D8E2DD);
            display:flex; align-items:center; justify-content:center;
            font-weight: 900;
        }
        .post-sub { color: var(--text-secondary); font-size: 13px; display:flex; gap: 8px; flex-wrap: wrap; }
        .category-chip {
            display:inline-flex; align-items:center;
            padding: 4px 10px;
            border-radius: 999px;
            border: 1px solid var(--border-soft, #D8E2DD);
            background: var(--light-bg);
            font-size: 12px;
            font-weight: 800;
            margin-left: 8px;
        }
        .content { margin-top: 14px; line-height: 1.7; }

        .post-stats { margin-top: 12px; padding-top: 12px; border-top: 1px solid var(--border-soft, #D8E2DD); display:flex; justify-content:space-between; gap: 10px; flex-wrap: wrap; color: var(--text-secondary); font-weight: 800; }
        .post-actions { margin-top: 10px; display:flex; gap: 10px; flex-wrap: wrap; justify-content:space-between; align-items:center; }
        .actions-left { display:flex; gap: 8px; flex-wrap: wrap; }
        .react-btn { border: 1px solid var(--border-soft, #D8E2DD); background: var(--light-bg); border-radius: 999px; padding: 8px 12px; cursor:pointer; font-weight: 900; }
        .react-btn.active { background: rgba(127,175,163,.22); outline: 2px solid rgba(127,175,163,.35); }
        .post-action { border: 1px solid var(--border-soft, #D8E2DD); background: var(--bg-card); border-radius: 999px; padding: 8px 12px; cursor:pointer; font-weight: 900; }

        .comment-wrap { margin-top: 12px; }
        .comment-item { padding: 10px 12px; border-radius: 12px; background: rgba(127,175,163,.08); border: 1px solid var(--border-soft, #D8E2DD); margin-top: 10px; }
        .comment-meta { font-size: 12px; color: var(--text-secondary); font-weight: 800; display:flex; gap: 8px; flex-wrap: wrap; }
        .comment-form { margin-top: 12px; display:flex; gap: 10px; flex-wrap: wrap; }
        .comment-form input[type="text"] { flex: 1; min-width: 240px; padding: 10px 12px; border-radius: 12px; border: 1px solid var(--border-soft, #D8E2DD); }
    </style>
</head>
<body class="kids-app-bg">
<div class="dashboard-wrapper">
    <?php include 'includes/sidebar.php'; ?>

    <main class="main-content">
        <div class="top-bar">
            <h2 style="margin:0; font-size:18px; color: var(--shell-text, rgba(255,255,255,0.92));">Kids Blogs</h2>
            <div class="top-bar-right"></div>
        </div>

        <div class="content-area">
            <div class="kids-page">
                <?php
                    $kids_intro_title = $post['title'];
                    $kids_intro_subtitle = 'Take a breath, read slowly, and keep what helps.';
                    $kids_intro_badges = ['📚 Kids Blog', '🧠 Coping tools', '💚 You got this'];
                    include __DIR__ . '/includes/kids_intro.php';
                ?>

                <a href="kids_blogs.php" class="btn btn-secondary" style="display:inline-flex;">← Back to Kids Blogs</a>

                <div class="post-card" style="margin-top: 12px;">
                    <div class="post-header-row">
                        <div class="post-avatar" aria-hidden="true">K</div>
                        <div>
                            <div style="font-weight: 900;">SafeSpace Kids <span class="category-chip">Kids Blog</span></div>
                            <div class="post-sub">
                                <span><?php echo htmlspecialchars(date('M j, Y', strtotime($post['created_at']))); ?></span>
                                <span aria-hidden="true">·</span>
                                <span>Kid-friendly</span>
                            </div>
                        </div>
                    </div>
                    <div class="content"><?php echo nl2br(htmlspecialchars($post['content'])); ?></div>

                    <div class="post-stats" aria-label="Post stats">
                        <span><strong id="totalReacts"><?php echo (int)$total_reacts; ?></strong> reactions</span>
                        <span><strong><?php echo (int)$total_comments; ?></strong> comments</span>
                    </div>

                    <div class="post-actions" aria-label="Post actions" data-kids-post-id="<?php echo (int)$id; ?>">
                        <div class="actions-left">
                            <?php foreach ($reaction_types as $rt): ?>
                                <button type="button" class="react-btn kids-react-btn <?php echo ($my_reaction === $rt) ? 'active' : ''; ?>" data-reaction="<?php echo htmlspecialchars($rt); ?>">
                                    <?php echo htmlspecialchars($reaction_labels[$rt] ?? strtoupper($rt)); ?>
                                </button>
                            <?php endforeach; ?>
                            <button type="button" class="post-action" id="shareBtn" data-share-url="<?php echo htmlspecialchars('kids_blog_view.php?id=' . (int)$id); ?>">↗ Share</button>
                        </div>
                    </div>

                    <div class="comment-wrap">
                        <div style="font-weight: 900;">Comments</div>

                        <?php if (empty($comments)): ?>
                            <p style="margin: 8px 0 0; color: var(--text-secondary);">No comments yet. Be the first to say something kind!</p>
                        <?php else: ?>
                            <?php foreach ($comments as $c): ?>
                                <div class="comment-item">
                                    <div class="comment-meta">
                                        <span><?php echo htmlspecialchars((string)$c['child_name']); ?></span>
                                        <span aria-hidden="true">·</span>
                                        <span><?php echo htmlspecialchars(date('M j, Y g:i A', strtotime($c['created_at']))); ?></span>
                                    </div>
                                    <div style="margin-top: 4px; font-weight: 800;"><?php echo htmlspecialchars((string)$c['content']); ?></div>
                                </div>
                            <?php endforeach; ?>
                        <?php endif; ?>

                        <form class="comment-form" method="post" action="kids_blog_comment_handler.php">
                            <input type="hidden" name="kids_post_id" value="<?php echo (int)$id; ?>">
                            <input type="hidden" name="return_to" value="<?php echo htmlspecialchars('kids_blog_view.php?id=' . (int)$id); ?>">
                            <input type="text" name="content" maxlength="500" placeholder="Write a kind comment as <?php echo htmlspecialchars($active_child_name); ?>…" required>
                            <button class="btn btn-primary" type="submit">Post</button>
                        </form>
                    </div>
                </div>
            </div>
        </div>
    </main>
</div>

<script>
(function () {
    var actions = document.querySelector('.post-actions[data-kids-post-id]');
    if (!actions) return;
    var pid = parseInt(actions.getAttribute('data-kids-post-id') || '0', 10);
    if (!pid) return;

    document.querySelectorAll('.kids-react-btn').forEach(function (btn) {
        btn.addEventListener('click', async function () {
            var reaction = btn.getAttribute('data-reaction') || '';
            try {
                var res = await fetch('kids_blog_reaction_handler.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({ kids_post_id: pid, reaction_type: reaction })
                });
                var data = await res.json();
                if (!data || !data.ok) return;

                document.querySelectorAll('.kids-react-btn').forEach(function (b) {
                    b.classList.toggle('active', (data.user_reaction && b.getAttribute('data-reaction') === data.user_reaction));
                });
                var total = document.getElementById('totalReacts');
                if (total) total.textContent = String(data.total || 0);
            } catch (e) {
                // ignore
            }
        });
    });

    var shareBtn = document.getElementById('shareBtn');
    if (shareBtn) {
        shareBtn.addEventListener('click', async function () {
            var url = shareBtn.getAttribute('data-share-url') || '';
            if (!url) return;
            var full = new URL(url, window.location.href).href;
            try {
                if (navigator.clipboard && navigator.clipboard.writeText) {
                    await navigator.clipboard.writeText(full);
                    shareBtn.textContent = 'Copied!';
                    setTimeout(function () { shareBtn.textContent = '↗ Share'; }, 1200);
                } else {
                    window.prompt('Copy this link:', full);
                }
            } catch (e) {
                window.prompt('Copy this link:', full);
            }
        });
    }
})();
</script>
</body>
</html>
