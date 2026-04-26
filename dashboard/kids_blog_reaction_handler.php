<?php
require_once '../config/config.php';

header('Content-Type: application/json; charset=utf-8');

try {
    ss_require_kids_mode();
    ensure_kids_tables();

    $db = Database::getInstance();
    $conn = $db->getConnection();

    $child_id = ss_kids_active_child_id();
    if ($child_id <= 0) {
        echo json_encode(['ok' => false, 'error' => 'No active child selected.']);
        exit;
    }

    $input = json_decode(file_get_contents('php://input'), true);
    if (!is_array($input)) $input = [];

    $post_id = (int)($input['kids_post_id'] ?? 0);
    $reaction_type = strtolower(trim((string)($input['reaction_type'] ?? '')));

    $allowed = ['like', 'love', 'funny'];
    if ($reaction_type !== '' && !in_array($reaction_type, $allowed, true)) {
        echo json_encode(['ok' => false, 'error' => 'Invalid reaction type.']);
        exit;
    }

    if ($post_id <= 0) {
        echo json_encode(['ok' => false, 'error' => 'Invalid post.']);
        exit;
    }

    // Ensure post exists and published.
    $p = $conn->prepare('SELECT kids_post_id FROM kids_blog_posts WHERE kids_post_id = ? AND is_published = 1 LIMIT 1');
    if (!$p) {
        echo json_encode(['ok' => false, 'error' => 'DB error.']);
        exit;
    }
    $p->bind_param('i', $post_id);
    $p->execute();
    $exists = $p->get_result()->fetch_assoc();
    $p->close();

    if (!$exists) {
        echo json_encode(['ok' => false, 'error' => 'Post not found.']);
        exit;
    }

    // Current reaction
    $current = null;
    $c = $conn->prepare('SELECT reaction_type FROM kids_blog_post_reactions WHERE kids_post_id = ? AND child_id = ? LIMIT 1');
    if ($c) {
        $c->bind_param('ii', $post_id, $child_id);
        $c->execute();
        $row = $c->get_result()->fetch_assoc();
        if ($row) $current = (string)$row['reaction_type'];
        $c->close();
    }

    $new_reaction = $reaction_type;

    // Toggle off if same reaction clicked.
    if ($new_reaction !== '' && $current === $new_reaction) {
        $new_reaction = '';
    }

    if ($new_reaction === '') {
        $d = $conn->prepare('DELETE FROM kids_blog_post_reactions WHERE kids_post_id = ? AND child_id = ?');
        if ($d) {
            $d->bind_param('ii', $post_id, $child_id);
            $d->execute();
            $d->close();
        }
    } else {
        $u = $conn->prepare(
            'INSERT INTO kids_blog_post_reactions (kids_post_id, child_id, reaction_type) VALUES (?, ?, ?) '
            . 'ON DUPLICATE KEY UPDATE reaction_type = VALUES(reaction_type)'
        );
        if ($u) {
            $u->bind_param('iis', $post_id, $child_id, $new_reaction);
            $u->execute();
            $u->close();
        }
    }

    // Counts
    $counts = array_fill_keys($allowed, 0);
    $rc = $conn->prepare('SELECT reaction_type, COUNT(*) AS total FROM kids_blog_post_reactions WHERE kids_post_id = ? GROUP BY reaction_type');
    if ($rc) {
        $rc->bind_param('i', $post_id);
        $rc->execute();
        $res = $rc->get_result();
        while ($r = $res->fetch_assoc()) {
            $t = (string)$r['reaction_type'];
            if (isset($counts[$t])) $counts[$t] = (int)$r['total'];
        }
        $rc->close();
    }

    $total = array_sum($counts);

    echo json_encode([
        'ok' => true,
        'kids_post_id' => $post_id,
        'user_reaction' => $new_reaction === '' ? null : $new_reaction,
        'counts' => $counts,
        'total' => $total,
    ]);
} catch (Throwable $e) {
    echo json_encode(['ok' => false, 'error' => 'Unexpected error.']);
}
