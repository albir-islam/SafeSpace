<?php
require_once '../config/config.php';

ss_require_kids_mode();
ensure_kids_tables();
seed_kids_demo_data_if_empty();

$db = Database::getInstance();
$conn = $db->getConnection();

$kids_account_id = ss_kids_account_id();
$child_id = ss_kids_active_child_id();

// Resolve active child's name for comments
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

$posts = [];
$res = $conn->query("SELECT kids_post_id, title, content, created_at FROM kids_blog_posts WHERE is_published = 1 ORDER BY created_at DESC LIMIT 50");
if ($res) {
    while ($row = $res->fetch_assoc()) {
        $posts[] = $row;
    }
}

$reaction_types = ['like', 'love', 'funny'];
$reaction_labels = ['like' => '👍 Like', 'love' => '❤️ Love', 'funny' => '😂 Funny'];

$post_ids = [];
foreach ($posts as $p) {
    $post_ids[] = (int)$p['kids_post_id'];
}
$post_ids = array_values(array_filter($post_ids, function ($v) { return $v > 0; }));

$my_reactions = []; // kids_post_id => reaction_type
$reaction_counts = []; // kids_post_id => [type=>count]
$comment_counts = []; // kids_post_id => count
$recent_comments = []; // kids_post_id => [comments]

if (!empty($post_ids)) {
    $in = implode(',', $post_ids);

    if ($child_id > 0) {
        $mr = $conn->query("SELECT kids_post_id, reaction_type FROM kids_blog_post_reactions WHERE child_id = " . (int)$child_id . " AND kids_post_id IN ($in)");
        if ($mr) {
            while ($r = $mr->fetch_assoc()) {
                $my_reactions[(int)$r['kids_post_id']] = (string)$r['reaction_type'];
            }
        }
    }

    $rc = $conn->query("SELECT kids_post_id, reaction_type, COUNT(*) AS total FROM kids_blog_post_reactions WHERE kids_post_id IN ($in) GROUP BY kids_post_id, reaction_type");
    if ($rc) {
        while ($r = $rc->fetch_assoc()) {
            $pid = (int)$r['kids_post_id'];
            $type = (string)$r['reaction_type'];
            if (!isset($reaction_counts[$pid])) $reaction_counts[$pid] = array_fill_keys($reaction_types, 0);
            if (isset($reaction_counts[$pid][$type])) $reaction_counts[$pid][$type] = (int)$r['total'];
        }
    }

    $cc = $conn->query("SELECT kids_post_id, COUNT(*) AS total FROM kids_blog_comments WHERE is_deleted = 0 AND kids_post_id IN ($in) GROUP BY kids_post_id");
    if ($cc) {
        while ($r = $cc->fetch_assoc()) {
            $comment_counts[(int)$r['kids_post_id']] = (int)$r['total'];
        }
    }

    $cm = $conn->query("SELECT kids_post_id, child_name, content, created_at FROM kids_blog_comments WHERE is_deleted = 0 AND kids_post_id IN ($in) ORDER BY kids_post_id ASC, created_at DESC LIMIT 200");
    if ($cm) {
        while ($r = $cm->fetch_assoc()) {
            $pid = (int)$r['kids_post_id'];
            if (!isset($recent_comments[$pid])) $recent_comments[$pid] = [];
            // Keep last 2 per post
            if (count($recent_comments[$pid]) < 2) {
                $recent_comments[$pid][] = $r;
            }
        }
    }
}

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Kids Blogs | Safe Space</title>
    <link rel="stylesheet" href="../assets/css/styles.css">
    <link rel="stylesheet" href="includes/dashboard-layout.css">
    <link rel="stylesheet" href="includes/kids-ui.css">
    <style>
        /* Facebook-style feed cards (kid-safe simplified) */
        .feed { display: grid; grid-template-columns: 1fr; gap: 14px; }
        .post-card {
            background: var(--bg-card);
            border: 1px solid var(--border-soft, #D8E2DD);
            border-radius: 16px;
            box-shadow: 0 10px 30px rgba(0,0,0,.04);
            overflow: hidden;
        }
        .post-open { display:block; padding: 16px; text-decoration:none; color: inherit; }
        .post-header-row { display:flex; gap: 12px; align-items:center; }
        .post-avatar {
            width: 44px; height: 44px;
            border-radius: 14px;
            background: rgba(127,175,163,.18);
            border: 1px solid var(--border-soft, #D8E2DD);
            display:flex; align-items:center; justify-content:center;
            font-weight: 900;
            color: var(--text-primary);
            flex: 0 0 auto;
        }
        .post-head-text { display:flex; flex-direction:column; gap: 2px; }
        .post-name-row { display:flex; align-items:center; gap: 8px; flex-wrap: wrap; }
        .post-name { font-weight: 900; }
        .category-chip {
            display:inline-flex; align-items:center;
            padding: 4px 10px;
            border-radius: 999px;
            border: 1px solid var(--border-soft, #D8E2DD);
            background: var(--light-bg);
            font-size: 12px;
            font-weight: 800;
        }
        .post-sub { color: var(--text-secondary); font-size: 13px; display:flex; gap: 8px; flex-wrap: wrap; }
        .post-title { margin-top: 12px; font-weight: 900; font-size: 1.1rem; }
        .post-excerpt { margin: 8px 0 0; color: var(--text-secondary); line-height: 1.6; }
        .post-stats { padding: 10px 16px; border-top: 1px solid var(--border-soft, #D8E2DD); display:flex; justify-content:space-between; gap: 10px; flex-wrap: wrap; color: var(--text-secondary); font-weight: 800; }
        .post-actions { padding: 10px 16px; border-top: 1px solid var(--border-soft, #D8E2DD); display:flex; gap: 10px; flex-wrap: wrap; justify-content:space-between; align-items:center; }
        .actions-left { display:flex; gap: 8px; flex-wrap: wrap; }
        .react-btn { border: 1px solid var(--border-soft, #D8E2DD); background: var(--light-bg); border-radius: 999px; padding: 8px 12px; cursor:pointer; font-weight: 900; }
        .react-btn.active { background: rgba(127,175,163,.22); outline: 2px solid rgba(127,175,163,.35); }
        .post-action { border: 1px solid var(--border-soft, #D8E2DD); background: var(--bg-card); border-radius: 999px; padding: 8px 12px; cursor:pointer; font-weight: 900; }
        .comment-wrap { padding: 12px 16px; border-top: 1px solid var(--border-soft, #D8E2DD); }
        .comment-item { padding: 8px 10px; border-radius: 12px; background: rgba(127,175,163,.08); border: 1px solid var(--border-soft, #D8E2DD); margin-top: 8px; }
        .comment-meta { font-size: 12px; color: var(--text-secondary); font-weight: 800; display:flex; gap: 8px; flex-wrap: wrap; }
        .comment-form { margin-top: 10px; display:flex; gap: 10px; flex-wrap: wrap; }
        .comment-form input[type="text"] { flex: 1; min-width: 220px; padding: 10px 12px; border-radius: 12px; border: 1px solid var(--border-soft, #D8E2DD); }
        .read-btn { display:inline-flex; }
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
                    $kids_intro_title = 'Kids Blogs';
                    $kids_intro_subtitle = 'Short, friendly posts to help you feel better and learn new coping skills.';
                    $kids_intro_badges = ['📚 Read & relax', '💡 Helpful tips', '🧠 Big feelings are okay'];
                    include __DIR__ . '/includes/kids_intro.php';
                ?>

                <?php if (empty($posts)): ?>
                    <div class="kids-card" style="padding: 16px;">
                        <p style="margin:0; color: var(--text-secondary);">No kids blogs yet.</p>
                    </div>
                <?php else: ?>
                    <div class="feed">
                        <?php foreach ($posts as $p): ?>
                            <?php
                                $raw = (string)($p['content'] ?? '');
                                $excerpt = trim(preg_replace('/\s+/', ' ', strip_tags($raw)));
                                if (function_exists('mb_substr')) {
                                    $excerpt = mb_substr($excerpt, 0, 180);
                                } else {
                                    $excerpt = substr($excerpt, 0, 180);
                                }
                                $excerpt = trim($excerpt);
                                $avatarLetter = 'K';
                            ?>

                            <div class="post-card">
                                <a class="post-open" href="kids_blog_view.php?id=<?php echo (int)$p['kids_post_id']; ?>" aria-label="Open kids blog post">
                                    <div class="post-header-row">
                                        <div class="post-avatar" aria-hidden="true"><?php echo htmlspecialchars($avatarLetter); ?></div>
                                        <div class="post-head-text">
                                            <div class="post-name-row">
                                                <span class="post-name">SafeSpace Kids</span>
                                                <span class="category-chip">Kids Blog</span>
                                            </div>
                                            <div class="post-sub">
                                                <span><?php echo htmlspecialchars(date('M j, Y', strtotime($p['created_at']))); ?></span>
                                                <span aria-hidden="true">·</span>
                                                <span>Kid-friendly</span>
                                            </div>
                                        </div>
                                    </div>

                                    <div class="post-title"><?php echo htmlspecialchars($p['title']); ?></div>
                                    <?php if ($excerpt !== ''): ?>
                                        <p class="post-excerpt"><?php echo htmlspecialchars($excerpt); ?>…</p>
                                    <?php endif; ?>
                                </a>

                                <?php
                                    $pid = (int)$p['kids_post_id'];
                                    $counts = $reaction_counts[$pid] ?? array_fill_keys($reaction_types, 0);
                                    $my = $my_reactions[$pid] ?? null;
                                    $total_reacts = array_sum($counts);
                                    $total_comments = $comment_counts[$pid] ?? 0;
                                    $share_url = 'kids_blog_view.php?id=' . $pid;
                                ?>

                                <div class="post-stats" aria-label="Post stats">
                                    <span><strong data-total-reactions><?php echo (int)$total_reacts; ?></strong> reactions</span>
                                    <span><strong data-total-comments><?php echo (int)$total_comments; ?></strong> comments</span>
                                </div>

                                <div class="post-actions" aria-label="Post actions" data-kids-post-id="<?php echo (int)$pid; ?>">
                                    <div class="actions-left">
                                        <?php foreach ($reaction_types as $rt): ?>
                                            <button type="button" class="react-btn kids-react-btn <?php echo ($my === $rt) ? 'active' : ''; ?>" data-reaction="<?php echo htmlspecialchars($rt); ?>">
                                                <?php echo htmlspecialchars($reaction_labels[$rt] ?? strtoupper($rt)); ?>
                                            </button>
                                        <?php endforeach; ?>
                                        <button type="button" class="post-action kids-comment-toggle">💬 Comment</button>
                                        <button type="button" class="post-action kids-share-btn" data-share-url="<?php echo htmlspecialchars($share_url); ?>">↗ Share</button>
                                    </div>

                                    <a class="btn btn-primary read-btn" href="kids_blog_view.php?id=<?php echo (int)$pid; ?>">Read</a>
                                </div>

                                <div class="comment-wrap" hidden>
                                    <div style="font-weight: 900;">Comments</div>

                                    <?php
                                        $list = $recent_comments[$pid] ?? [];
                                        foreach ($list as $c):
                                    ?>
                                        <div class="comment-item">
                                            <div class="comment-meta">
                                                <span><?php echo htmlspecialchars((string)$c['child_name']); ?></span>
                                                <span aria-hidden="true">·</span>
                                                <span><?php echo htmlspecialchars(date('M j, Y g:i A', strtotime($c['created_at']))); ?></span>
                                            </div>
                                            <div style="margin-top: 4px; font-weight: 800;"><?php echo htmlspecialchars((string)$c['content']); ?></div>
                                        </div>
                                    <?php endforeach; ?>

                                    <form class="comment-form" method="post" action="kids_blog_comment_handler.php">
                                        <input type="hidden" name="kids_post_id" value="<?php echo (int)$pid; ?>">
                                        <input type="hidden" name="return_to" value="kids_blogs.php">
                                        <input type="text" name="content" maxlength="500" placeholder="Write a kind comment as <?php echo htmlspecialchars($active_child_name); ?>…" required>
                                        <button class="btn btn-primary" type="submit">Post</button>
                                    </form>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </main>
</div>

<script>
(function () {
    function qs(el, sel) { return el.querySelector(sel); }

    document.querySelectorAll('.post-card .kids-comment-toggle').forEach(function (btn) {
        btn.addEventListener('click', function () {
            var card = btn.closest('.post-card');
            if (!card) return;
            var wrap = qs(card, '.comment-wrap');
            if (!wrap) return;
            wrap.hidden = !wrap.hidden;
        });
    });

    document.querySelectorAll('.post-card .kids-share-btn').forEach(function (btn) {
        btn.addEventListener('click', async function () {
            var url = btn.getAttribute('data-share-url') || '';
            if (!url) return;
            var full = new URL(url, window.location.href).href;
            try {
                if (navigator.clipboard && navigator.clipboard.writeText) {
                    await navigator.clipboard.writeText(full);
                    btn.textContent = 'Copied!';
                    setTimeout(function () { btn.textContent = '↗ Share'; }, 1200);
                } else {
                    window.prompt('Copy this link:', full);
                }
            } catch (e) {
                window.prompt('Copy this link:', full);
            }
        });
    });

    document.querySelectorAll('.post-card .kids-react-btn').forEach(function (btn) {
        btn.addEventListener('click', async function () {
            var actions = btn.closest('.post-actions');
            if (!actions) return;
            var pid = parseInt(actions.getAttribute('data-kids-post-id') || '0', 10);
            if (!pid) return;
            var reaction = btn.getAttribute('data-reaction') || '';

            try {
                var res = await fetch('kids_blog_reaction_handler.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({ kids_post_id: pid, reaction_type: reaction })
                });
                var data = await res.json();
                if (!data || !data.ok) return;

                // Update active state
                actions.querySelectorAll('.kids-react-btn').forEach(function (b) {
                    b.classList.toggle('active', (data.user_reaction && b.getAttribute('data-reaction') === data.user_reaction));
                });

                var card = actions.closest('.post-card');
                if (card) {
                    var total = qs(card, '[data-total-reactions]');
                    if (total) total.textContent = String(data.total || 0);
                }
            } catch (e) {
                // ignore
            }
        });
    });
})();
</script>
</body>
</html>
