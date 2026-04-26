<?php
require_once '../config/config.php';

ss_require_kids_mode();
ensure_kids_tables();

$db = Database::getInstance();
$conn = $db->getConnection();

$child_id = ss_kids_active_child_id();
if ($child_id <= 0) {
    redirect('kids_blogs.php');
}

$kids_post_id = (int)($_POST['kids_post_id'] ?? 0);
$return_to = (string)($_POST['return_to'] ?? 'kids_blogs.php');

// Basic safety: only allow returning to kids blog pages
if (!preg_match('/^(kids_blogs\.php|kids_blog_view\.php\?id=\d+)$/', $return_to)) {
    $return_to = 'kids_blogs.php';
}

$content_raw = trim((string)($_POST['content'] ?? ''));
$content = sanitize_input($content_raw);

if ($kids_post_id <= 0 || $content === '') {
    redirect($return_to);
}

if (function_exists('mb_strlen')) {
    if (mb_strlen($content) > 500) {
        $content = mb_substr($content, 0, 500);
    }
} else {
    if (strlen($content) > 500) {
        $content = substr($content, 0, 500);
    }
}

// Ensure post exists and published.
$p = $conn->prepare('SELECT kids_post_id FROM kids_blog_posts WHERE kids_post_id = ? AND is_published = 1 LIMIT 1');
if ($p) {
    $p->bind_param('i', $kids_post_id);
    $p->execute();
    $exists = $p->get_result()->fetch_assoc();
    $p->close();
    if (!$exists) {
        redirect('kids_blogs.php');
    }
}

// Get child's name (snapshot)
$child_name = 'Kid';
$kids_account_id = ss_kids_account_id();
$c = $conn->prepare('SELECT child_name FROM kids_children WHERE child_id = ? AND kids_account_id = ? LIMIT 1');
if ($c) {
    $c->bind_param('ii', $child_id, $kids_account_id);
    $c->execute();
    $row = $c->get_result()->fetch_assoc();
    $c->close();
    if ($row && !empty($row['child_name'])) {
        $child_name = (string)$row['child_name'];
    }
}

$ins = $conn->prepare('INSERT INTO kids_blog_comments (kids_post_id, child_id, child_name, content) VALUES (?, ?, ?, ?)');
if ($ins) {
    $ins->bind_param('iiss', $kids_post_id, $child_id, $child_name, $content);
    @$ins->execute();
    $ins->close();
}

redirect($return_to . (strpos($return_to, '?') !== false ? '&' : '?') . 'c=1');
