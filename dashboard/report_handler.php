<?php
// updated by shuvo (start)

require_once '../config/config.php';
require_login();
check_session_timeout();

$db = Database::getInstance();
$conn = $db->getConnection();

function ss_safe_return_url(string $url, string $fallback = 'index.php'): string {
    $url = trim($url);
    if ($url === '') { return $fallback; }

    // Only allow relative, same-folder targets (no protocol, no host).
    if (preg_match('/^[a-zA-Z][a-zA-Z0-9+.-]*:/' , $url)) { return $fallback; }
    if (str_starts_with($url, '//')) { return $fallback; }

    // Basic traversal protection.
    if (strpos($url, '..') !== false) { return $fallback; }

    // Allow typical dashboard pages like "forum_view.php?post_id=1".
    if (!preg_match('/^[a-zA-Z0-9_\-]+\.php(\?.*)?(#.*)?$/', $url)) {
        return $fallback;
    }

    return $url;
}

function ss_has_meaningful_text(string $text): bool {
    $text = trim($text);
    if ($text === '') { return false; }
    // Require at least one letter/number to avoid meaningless spam like "...".
    return (bool)preg_match('/[\p{L}\p{N}]/u', $text);
}

// Ensure table exists (fail gracefully if DB not migrated yet)
$tblRes = @$conn->query("SHOW TABLES LIKE 'content_reports'");
$hasReportsTable = ($tblRes && $tblRes->num_rows > 0);
if ($tblRes) { $tblRes->free(); }
if (!$hasReportsTable) {
    set_flash_message('error', 'Reporting is not available right now (missing database table).');
    redirect('index.php');
}

$user_id = (int)get_user_id();
$content_type = strtolower(trim((string)($_POST['content_type'] ?? '')));
$content_id = (int)($_POST['content_id'] ?? 0);
$community_id = (int)($_POST['community_id'] ?? 0);
$category = strtolower(trim((string)($_POST['category'] ?? '')));
$other_explanation = trim((string)($_POST['other_explanation'] ?? ''));
$additional_context = trim((string)($_POST['additional_context'] ?? ''));
$return_url = ss_safe_return_url((string)($_POST['return_url'] ?? ''), 'index.php');

$allowed_types = [
    'forum_post',
    'forum_reply',
    'forum_comment_reply',
    'blog_post',
    'blog_comment',
    'community_post',
    'community_comment',
    'community_reply',
];

$allowed_categories = [
    'spam_misleading',
    'hate_harassment',
    'misinformation',
    'self_harm',
    'sexual_inappropriate',
    'violent_abusive',
    'privacy_violation',
    'other',
];

if ($content_id <= 0 || !in_array($content_type, $allowed_types, true) || !in_array($category, $allowed_categories, true)) {
    set_flash_message('error', 'Please choose a valid report category.');
    redirect($return_url);
}

// Enforce "Other requires explanation".
if ($category === 'other') {
    if (mb_strlen($other_explanation) < 10 || !ss_has_meaningful_text($other_explanation)) {
        set_flash_message('error', 'Please add a short explanation (at least 10 characters) for "Other".');
        redirect($return_url);
    }
} else {
    // Don’t store explanation for non-other categories.
    $other_explanation = '';
}

// Optional context: trim length + ignore meaningless input.
if ($additional_context !== '') {
    if (!ss_has_meaningful_text($additional_context)) {
        $additional_context = '';
    }
    if (mb_strlen($additional_context) > 2000) {
        $additional_context = mb_substr($additional_context, 0, 2000);
    }
}

// Validate content exists + (for community) validate community exists.
$reported_user_id = null;

if (str_starts_with($content_type, 'community_')) {
    if ($community_id <= 0) {
        set_flash_message('error', 'Invalid community reference.');
        redirect($return_url);
    }

    // Ensure community exists.
    $cstmt = $conn->prepare("SELECT community_id FROM communities WHERE community_id = ? AND status = 'approved' LIMIT 1");
    if (!$cstmt) {
        set_flash_message('error', 'Unable to process the report right now.');
        redirect($return_url);
    }
    $cstmt->bind_param('i', $community_id);
    $cstmt->execute();
    $crow = $cstmt->get_result()->fetch_assoc();
    $cstmt->close();
    if (!$crow) {
        set_flash_message('error', 'Community not found.');
        redirect($return_url);
    }

    // Resolve author by type.
    if ($content_type === 'community_post') {
        $stmt = $conn->prepare('SELECT user_id FROM community_posts WHERE community_id = ? AND post_id = ? LIMIT 1');
        $stmt?->bind_param('ii', $community_id, $content_id);
    } elseif ($content_type === 'community_comment') {
        $stmt = $conn->prepare('SELECT user_id FROM community_comments WHERE community_id = ? AND comment_id = ? LIMIT 1');
        $stmt?->bind_param('ii', $community_id, $content_id);
    } else { // community_reply
        $stmt = $conn->prepare('SELECT user_id FROM community_comment_replies WHERE community_id = ? AND reply_id = ? LIMIT 1');
        $stmt?->bind_param('ii', $community_id, $content_id);
    }

    if (!$stmt) {
        set_flash_message('error', 'Unable to process the report right now.');
        redirect($return_url);
    }
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    if (!$row) {
        set_flash_message('error', 'That content could not be found.');
        redirect($return_url);
    }
    $reported_user_id = (int)($row['user_id'] ?? 0);
} else {
    if ($content_type === 'forum_post') {
        $stmt = $conn->prepare("SELECT user_id FROM forum_posts WHERE post_id = ? AND status <> 'deleted' LIMIT 1");
        if ($stmt) {
            $stmt->bind_param('i', $content_id);
        }
    } elseif ($content_type === 'forum_reply') {
        $stmt = $conn->prepare("SELECT user_id FROM forum_replies WHERE reply_id = ? AND status <> 'deleted' LIMIT 1");
        if ($stmt) {
            $stmt->bind_param('i', $content_id);
        }
    } elseif ($content_type === 'forum_comment_reply') {
        $stmt = $conn->prepare("SELECT user_id FROM forum_comment_replies WHERE comment_reply_id = ? AND status <> 'deleted' LIMIT 1");
        if ($stmt) {
            $stmt->bind_param('i', $content_id);
        }
    } elseif ($content_type === 'blog_post') {
        $stmt = $conn->prepare("SELECT user_id FROM blog_posts WHERE blog_id = ? AND status <> 'deleted' LIMIT 1");
        if ($stmt) {
            $stmt->bind_param('i', $content_id);
        }
    } elseif ($content_type === 'blog_comment') {
        $stmt = $conn->prepare("SELECT user_id FROM blog_comments WHERE comment_id = ? AND status <> 'deleted' LIMIT 1");
        if ($stmt) {
            $stmt->bind_param('i', $content_id);
        }
    } else {
        $stmt = null;
    }

    if (!$stmt) {
        set_flash_message('error', 'Unable to process the report right now.');
        redirect($return_url);
    }
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    if (!$row) {
        set_flash_message('error', 'That content could not be found.');
        redirect($return_url);
    }
    $reported_user_id = (int)($row['user_id'] ?? 0);
}

// Prevent duplicate reports by the same user for the same content.
$dup = $conn->prepare('SELECT report_id FROM content_reports WHERE reporter_user_id = ? AND content_type = ? AND content_id = ? LIMIT 1');
if ($dup) {
    $dup->bind_param('isi', $user_id, $content_type, $content_id);
    $dup->execute();
    $existing = $dup->get_result()->fetch_assoc();
    $dup->close();
    if ($existing) {
        set_flash_message('info', 'You already reported this content. Thank you for helping keep the community safe.');
        redirect($return_url);
    }
}

$ins = $conn->prepare(
    'INSERT INTO content_reports (content_type, content_id, community_id, reporter_user_id, reported_user_id, category, other_explanation, additional_context) '
    . 'VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
);
if (!$ins) {
    $errno = (int)($conn->errno ?? 0);
    $err = (string)($conn->error ?? '');
    error_log('[SafeSpace][report_handler] Prepare failed: ' . $errno . ' ' . $err);
    set_flash_message('error', 'Unable to submit report right now (server configuration issue).');
    redirect($return_url);
}

$community_id_for_db = ($community_id > 0) ? $community_id : null;
$reported_user_id_for_db = ((int)$reported_user_id > 0) ? (int)$reported_user_id : null;

$other_for_db = ($other_explanation === '') ? null : $other_explanation;
$context_for_db = ($additional_context === '') ? null : $additional_context;
$ins->bind_param(
    'siiiisss',
    $content_type,
    $content_id,
    $community_id_for_db,
    $user_id,
    $reported_user_id_for_db,
    $category,
    $other_for_db,
    $context_for_db
);
$ok = $ins->execute();
$exec_errno = (int)($ins->errno ?? 0);
$exec_err = (string)($ins->error ?? '');
$ins->close();

if (!$ok) {
    // Common MySQL issues:
    // - 1062: duplicate key
    // - 1452: FK constraint fails (e.g., reported_user_id=0)
    // - 1054: unknown column (schema not updated)
    error_log('[SafeSpace][report_handler] Insert failed: ' . $exec_errno . ' ' . $exec_err);
    if ($exec_errno === 1062) {
        set_flash_message('info', 'You already reported this content. Thank you for helping keep the community safe.');
        redirect($return_url);
    }
    if ($exec_errno === 1054) {
        set_flash_message('error', 'Reporting is temporarily unavailable (database schema needs update).');
        redirect($return_url);
    }
    set_flash_message('error', 'Unable to submit report right now.');
    redirect($return_url);
}

// Backward compatibility: also insert into existing community_reports table
// so creator dashboards/legacy moderation stats continue to work.
if ($ok && str_starts_with($content_type, 'community_')) {
    $legacyRes = @$conn->query("SHOW TABLES LIKE 'community_reports'");
    $hasLegacy = ($legacyRes && $legacyRes->num_rows > 0);
    if ($legacyRes) { $legacyRes->free(); }

    if ($hasLegacy && $community_id > 0) {
        $target_type = ($content_type === 'community_post') ? 'post' : (($content_type === 'community_comment') ? 'comment' : 'reply');

        $legacy_reason = 'other';
        if ($category === 'spam_misleading') $legacy_reason = 'spam';
        if ($category === 'misinformation') $legacy_reason = 'misinformation';
        if ($category === 'self_harm') $legacy_reason = 'self_harm';
        if ($category === 'hate_harassment') $legacy_reason = 'hate';

        $legacy_details = trim($other_explanation . ( ($other_explanation !== '' && $additional_context !== '') ? "\n\n" : '' ) . $additional_context);
        if ($legacy_details !== '' && mb_strlen($legacy_details) > 1000) {
            $legacy_details = mb_substr($legacy_details, 0, 1000);
        }

        // Prevent duplicates in legacy table as well.
        $dup2 = $conn->prepare('SELECT report_id FROM community_reports WHERE community_id = ? AND reporter_user_id = ? AND target_type = ? AND target_id = ? LIMIT 1');
        if ($dup2) {
            $dup2->bind_param('iisi', $community_id, $user_id, $target_type, $content_id);
            $dup2->execute();
            $existing2 = $dup2->get_result()->fetch_assoc();
            $dup2->close();
        } else {
            $existing2 = null;
        }

        if (!$existing2) {
            $stmt2 = $conn->prepare('INSERT INTO community_reports (community_id, reporter_user_id, target_type, target_id, reason, details) VALUES (?, ?, ?, ?, ?, ?)');
            if ($stmt2) {
                $stmt2->bind_param('iisiss', $community_id, $user_id, $target_type, $content_id, $legacy_reason, $legacy_details);
                $stmt2->execute();
                $stmt2->close();
            }
        }
    }
}

set_flash_message('success', 'Report submitted. Thank you for helping keep the community safe.');

redirect($return_url);

// updated by shuvo (end)
