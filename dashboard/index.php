<?php
/**
 * Update after shovu
 * Safe Space - User Dashboard
 * Main hub for users to access all features
 */

require_once '../config/config.php';
require_once __DIR__ . '/rewards_lib.php';

// Check if user is logged in
if (!is_logged_in()) {
    redirect('../auth/login.php');
}

check_session_timeout();

// Refresh user session data in case role/type changed (e.g., volunteer approval)
if (function_exists('refresh_user_session_from_db')) {
    refresh_user_session_from_db();
}

$user_id = get_user_id();
$db = Database::getInstance();
$conn = $db->getConnection();

// Check if unique_user_id column exists (for backward compatibility)
$columns = ss_db_columns($conn, 'users');
$has_unique_user_id = isset($columns['unique_user_id']);
$has_cover_photo = isset($columns['cover_photo']);

// Get user info - adapt to schema
$user_fields = ['user_id', 'full_name', 'username'];
if ($has_unique_user_id) {
    $user_fields[] = 'unique_user_id';
}
$user_fields[] = 'user_type';
$user_fields[] = 'profile_picture';
$user_fields[] = 'bio';
$user_fields[] = 'country';
if ($has_cover_photo) {
    $user_fields[] = 'cover_photo';
}

$user_stmt = $conn->prepare('SELECT ' . implode(', ', $user_fields) . ' FROM users WHERE user_id = ?');

if (!$user_stmt) {
    die('Database error: Could not prepare user query.');
}
$user_stmt->bind_param("i", $user_id);
$user_stmt->execute();
$user_result = $user_stmt->get_result();
$user = $user_result->fetch_assoc();
$user_stmt->close();

// Cover photo URL for dashboard header (supports both users.cover_photo and profile_media)
$cover_url = '';
if ($has_cover_photo) {
    $cover_path = trim((string)($user['cover_photo'] ?? ''));
    if ($cover_path !== '') {
        $cover_url = $cover_path;
        if (!str_starts_with($cover_url, 'http') && !str_starts_with($cover_url, '../') && !str_starts_with($cover_url, '/')) {
            $cover_url = '../' . $cover_url;
        }
    }
}

if ($cover_url === '' && function_exists('ss_db_table_exists') && ss_db_table_exists($conn, 'profile_media')) {
    $pm_stmt = $conn->prepare("SELECT file_path FROM profile_media WHERE user_id = ? AND media_type = 'cover_photo' ORDER BY uploaded_at DESC LIMIT 1");
    if ($pm_stmt) {
        $pm_stmt->bind_param('i', $user_id);
        $pm_stmt->execute();
        $pm_res = $pm_stmt->get_result();
        $pm_row = $pm_res ? $pm_res->fetch_assoc() : null;
        $pm_stmt->close();

        $pm_path = trim((string)($pm_row['file_path'] ?? ''));
        if ($pm_path !== '') {
            $cover_url = $pm_path;
            if (!str_starts_with($cover_url, 'http') && !str_starts_with($cover_url, '../') && !str_starts_with($cover_url, '/')) {
                $cover_url = '../' . $cover_url;
            }
        }
    }
}

$is_professional_user = (($user['user_type'] ?? '') === 'professional');
$professional_profile = $is_professional_user ? get_professional_profile((int)$user_id) : null;

// Ensure gamification rows exist and ranks are synced (non-professional only)
if (!$is_professional_user && function_exists('ss_points_ensure_row')) {
    ss_points_ensure_row((int)$user_id);
    if (function_exists('ss_points_sync_rank_badges')) {
        ss_points_sync_rank_badges((int)$user_id);
    }
}

// Get user points (non-professional only)
$user_points = [];
if (!$is_professional_user) {
    if (function_exists('ss_rewards_get_user_summary')) {
        $summary = ss_rewards_get_user_summary((int)$user_id);
        $user_points = [
            'total_points' => (int)($summary['total_points'] ?? 0),
            'tier_level' => (string)($summary['tier_status'] ?? 'Bronze'),
            'monthly_points' => (int)($summary['monthly_points'] ?? 0),
        ];
    } else {
        $points_stmt = $conn->prepare("SELECT total_points, tier_level FROM user_points WHERE user_id = ?");
        $points_stmt->bind_param("i", $user_id);
        $points_stmt->execute();
        $points_result = $points_stmt->get_result();
        $user_points = $points_result->fetch_assoc() ?: [];
        $points_stmt->close();
    }
}

// Get today's mood (non-professional only)
$today_mood = null;
if (!$is_professional_user) {
    $today = date('Y-m-d');
    $today_mood_stmt = $conn->prepare(" 
        SELECT mood_level, mood_emoji, mood_label, logged_at FROM mood_logs
        WHERE user_id = ? AND DATE(logged_at) = ?
        ORDER BY logged_at DESC LIMIT 1
    ");
    $today_mood_stmt->bind_param("is", $user_id, $today);
    $today_mood_stmt->execute();
    $today_mood_result = $today_mood_stmt->get_result();
    $today_mood = $today_mood_result->fetch_assoc();
    $today_mood_stmt->close();
}

// Get recent forum activity
$forum_stmt = $conn->prepare("
    SELECT post_id, title, category, created_at FROM forum_posts
    WHERE user_id = ? 
    ORDER BY created_at DESC LIMIT 5
");
$forum_stmt->bind_param("i", $user_id);
$forum_stmt->execute();
$forum_result = $forum_stmt->get_result();
$recent_posts = [];
while ($row = $forum_result->fetch_assoc()) {
    $recent_posts[] = $row;
}
$forum_stmt->close();

// Recent blog activity (own posts)
$recent_blogs = [];
$blog_stmt = $conn->prepare("\n    SELECT blog_id, title, category, status, created_at\n    FROM blog_posts\n    WHERE user_id = ? AND status <> 'deleted'\n    ORDER BY created_at DESC LIMIT 5\n");
if ($blog_stmt) {
    $blog_stmt->bind_param('i', $user_id);
    $blog_stmt->execute();
    $blog_res = $blog_stmt->get_result();
    while ($row = $blog_res->fetch_assoc()) {
        $recent_blogs[] = $row;
    }
    $blog_stmt->close();
}

// Communities the user is a member of
$my_communities = [];
$my_comm_stmt = $conn->prepare("\n    SELECT c.community_id, c.name, cm.role, cm.joined_at\n    FROM community_members cm\n    JOIN communities c ON c.community_id = cm.community_id\n    WHERE cm.user_id = ? AND c.status = 'approved'\n    ORDER BY cm.joined_at DESC\n    LIMIT 12\n");
if ($my_comm_stmt) {
    $my_comm_stmt->bind_param('i', $user_id);
    $my_comm_stmt->execute();
    $my_comm_res = $my_comm_stmt->get_result();
    while ($row = $my_comm_res->fetch_assoc()) {
        $my_communities[] = $row;
    }
    $my_comm_stmt->close();
}

// Recent posts from communities the user is a member of
$community_posts = [];
// Start of updated code:
$comm_posts_stmt = $conn->prepare("\n    SELECT cp.post_id, cp.community_id, cp.title, cp.content, cp.is_anonymous, cp.created_at,\n           c.name AS community_name,\n           u.full_name AS author_full_name\n    FROM community_posts cp\n    JOIN community_members cm ON cm.community_id = cp.community_id AND cm.user_id = ?\n    JOIN communities c ON c.community_id = cp.community_id\n    JOIN users u ON u.user_id = cp.user_id\n    WHERE cp.status = 'published' AND c.status = 'approved'\n    ORDER BY cp.created_at DESC\n    LIMIT 8\n");
// End of updated code.
if ($comm_posts_stmt) {
    $comm_posts_stmt->bind_param('i', $user_id);
    $comm_posts_stmt->execute();
    $comm_posts_res = $comm_posts_stmt->get_result();
    while ($row = $comm_posts_res->fetch_assoc()) {
        $community_posts[] = $row;
    }
    $comm_posts_stmt->close();
}

// Booking reminders (client side)
$booking_rows = [];
if (!$is_professional_user) {
    $booking_stmt = $conn->prepare("\n        SELECT ps.session_id, ps.status, ps.scheduled_at, ps.created_at,\n               p.full_name AS professional_name, p.specialization AS professional_specialization\n        FROM professional_sessions ps\n        LEFT JOIN professionals p ON p.user_id = ps.professional_user_id\n        WHERE ps.client_user_id = ? AND ps.status IN ('requested','accepted')\n        ORDER BY (ps.scheduled_at IS NULL) DESC, ps.scheduled_at ASC, ps.created_at DESC\n        LIMIT 3\n    ");
    if ($booking_stmt) {
        $booking_stmt->bind_param('i', $user_id);
        if ($booking_stmt->execute()) {
            $booking_res = $booking_stmt->get_result();
            while ($row = $booking_res->fetch_assoc()) {
                $booking_rows[] = $row;
            }
        }
        $booking_stmt->close();
    }
}

// Mixed feed (forum + blog + community)
$__ss_feed_items = [];
foreach ($recent_posts as $p) {
    $__ss_feed_items[] = [
        'type' => 'forum',
        'ts' => (string)($p['created_at'] ?? ''),
        'title' => (string)($p['title'] ?? ''),
        'meta' => 'Forum • ' . (string)($p['category'] ?? ''),
        'href' => 'forum_view.php?post_id=' . (int)($p['post_id'] ?? 0),
        'snippet' => '',
        'by' => '',
    ];
}
foreach ($recent_blogs as $b) {
    $status = (string)($b['status'] ?? 'published');
    $__ss_feed_items[] = [
        'type' => 'blog',
        'ts' => (string)($b['created_at'] ?? ''),
        'title' => (string)($b['title'] ?? ''),
        'meta' => 'Blog • ' . (string)($b['category'] ?? '') . ($status !== 'published' ? ' • ' . strtoupper($status) : ''),
        'href' => 'blog_view.php?blog_id=' . (int)($b['blog_id'] ?? 0),
        'snippet' => '',
        'by' => '',
    ];
}
foreach ($community_posts as $cp) {
    $__ss_feed_items[] = [
        'type' => 'community',
        'ts' => (string)($cp['created_at'] ?? ''),
        'title' => (string)($cp['title'] ?? ''),
        'meta' => 'Community • ' . (string)($cp['community_name'] ?? ''),
        'href' => 'community_post_view.php?community_id=' . (int)($cp['community_id'] ?? 0) . '&post_id=' . (int)($cp['post_id'] ?? 0),
        'snippet' => (string)($cp['content'] ?? ''),
        // Start of updated code:
        'by' => !empty($cp['is_anonymous']) ? 'Anonymous' : ss_signup_display_name($cp['author_full_name'] ?? null, 0, false),
        // End of updated code.
    ];
}

usort($__ss_feed_items, static function ($a, $b) {
    $ta = strtotime((string)($a['ts'] ?? ''));
    $tb = strtotime((string)($b['ts'] ?? ''));
    return $tb <=> $ta;
});

$__ss_feed_items = array_slice($__ss_feed_items, 0, 10);

// Get user badges (non-professional only)
$badges = [];
if (!$is_professional_user) {
    $badge_stmt = $conn->prepare(" 
        SELECT badge_name, badge_description, badge_icon FROM user_badges
        WHERE user_id = ?
        ORDER BY earned_at DESC LIMIT 6
    ");
    $badge_stmt->bind_param("i", $user_id);
    $badge_stmt->execute();
    $badge_result = $badge_stmt->get_result();
    while ($row = $badge_result->fetch_assoc()) {
        $badges[] = $row;
    }
    $badge_stmt->close();
}

// Dashboard slider content (non-professional only)
$__ss_slider_slides = [];
if (!$is_professional_user) {
    // Daily rotating constructive criticism
    $day_key = (int)date('z');
    $daily_critiques = [
        ['title' => 'Gentle challenge', 'text' => 'Pick one tiny habit to improve today. Make it 2 minutes — consistency beats intensity.'],
        ['title' => 'Reality check', 'text' => 'If you missed a goal yesterday, adjust the goal — don’t punish yourself. Restart smaller.'],
        ['title' => 'Boundary reminder', 'text' => 'Say “no” to one draining thing today. You’re protecting your energy, not being rude.'],
        ['title' => 'Focus tip', 'text' => 'Do one important task before scrolling. One win changes the whole day.'],
        ['title' => 'Self-talk audit', 'text' => 'Replace one harsh sentence with a coaching sentence: “I’m learning, not failing.”'],
    ];
    $crit = $daily_critiques[$day_key % count($daily_critiques)];

    // Daily rotating feel-good movie
    $feel_good_movies = [
        ['title' => 'Feel-good movie', 'text' => 'Today’s pick: The Pursuit of Happyness — a reminder that effort matters.'],
        ['title' => 'Feel-good movie', 'text' => 'Today’s pick: Forrest Gump — simple kindness can change everything.'],
        ['title' => 'Feel-good movie', 'text' => 'Today’s pick: The Intern — calm growth and second chances.'],
        ['title' => 'Feel-good movie', 'text' => 'Today’s pick: Hidden Figures — progress is built by persistence.'],
        ['title' => 'Feel-good movie', 'text' => 'Today’s pick: The Blind Side — support can be life-changing.'],
    ];
    $movie = $feel_good_movies[$day_key % count($feel_good_movies)];

    // Featured blog (latest published)
    $featured_blog = null;
    $fb = $conn->prepare("SELECT blog_id, title, category FROM blog_posts WHERE status = 'published' ORDER BY created_at DESC LIMIT 1");
    if ($fb) {
        $fb->execute();
        $featured_blog = $fb->get_result()->fetch_assoc() ?: null;
        $fb->close();
    }

    // Latest announcement for this user
    $latest_announcement = null;
    if (function_exists('ss_get_notifications_by_category')) {
        $anns = ss_get_notifications_by_category((int)$user_id, 'announcement', 1, false);
        $latest_announcement = $anns[0] ?? null;
    }

    $__ss_slider_slides = [
        [
            'k' => 'critique',
            'title' => (string)$crit['title'],
            'text' => (string)$crit['text'],
            'href' => 'mood_tracker.php',
            'tag' => 'Daily'
        ],
        [
            'k' => 'movie',
            'title' => (string)$movie['title'],
            'text' => (string)$movie['text'],
            'href' => 'blogs.php',
            'tag' => 'Daily'
        ],
        [
            'k' => 'blog',
            'title' => 'Featured blog',
            'text' => $featured_blog ? (string)($featured_blog['title'] ?? 'Read something helpful today') : 'Read something helpful today',
            'href' => $featured_blog ? ('blog_view.php?blog_id=' . (int)($featured_blog['blog_id'] ?? 0)) : 'blogs.php',
            'tag' => $featured_blog ? (string)($featured_blog['category'] ?? 'Blog') : 'Blog'
        ],
        [
            'k' => 'announcement',
            'title' => 'Announcement',
            'text' => $latest_announcement ? (string)($latest_announcement['title'] ?? 'Check your latest updates') : 'Check your latest updates',
            'href' => 'notifications.php',
            'tag' => $latest_announcement ? (string)($latest_announcement['priority'] ?? 'Update') : 'Update'
        ],
        [
            'k' => 'community',
            'title' => 'Community spotlight',
            'text' => 'Join a community, share a win, or ask for support — you’re not alone.',
            'href' => 'community.php',
            'tag' => 'Connect'
        ],
    ];
}
$notif_stmt = $conn->prepare("SELECT COUNT(*) AS unread_count FROM notifications WHERE user_id = ? AND is_read = FALSE");
$notif_stmt->bind_param("i", $user_id);
$notif_stmt->execute();
$notif_res = $notif_stmt->get_result();
$notif = $notif_res->fetch_assoc();
$unread_count = $notif['unread_count'] ?? 0;
$notif_stmt->close();

// Professional workspace metrics
$professional_draft_blogs = 0;
$professional_flagged_items = 0;
$professional_forum_posts = 0;
$professional_forum_replies = 0;

// Scheduling/session management metrics (professional only)
$session_requested_count = 0;
$session_accepted_count = 0;
$session_completed_count = 0;
$session_follow_up_count = 0;
$session_high_risk_open_count = 0;
$next_session = null;

// Dashboard client overview (professional only)
$client_overview_rows = [];
$today_schedule_rows = [];

if ($is_professional_user) {
    if (function_exists('ensure_professional_sessions_table')) {
        ensure_professional_sessions_table();
    }

    $draft_stmt = $conn->prepare("SELECT COUNT(*) AS c FROM blog_posts WHERE user_id = ? AND status = 'draft'");
    $draft_stmt->bind_param('i', $user_id);
    $draft_stmt->execute();
    $professional_draft_blogs = (int)($draft_stmt->get_result()->fetch_assoc()['c'] ?? 0);
    $draft_stmt->close();

    $flagged_stmt = $conn->prepare("
        SELECT
            (
                (SELECT COUNT(*) FROM blog_posts WHERE user_id = ? AND status = 'flagged') +
                (SELECT COUNT(*) FROM blog_comments WHERE user_id = ? AND status = 'flagged') +
                (SELECT COUNT(*) FROM forum_posts WHERE user_id = ? AND status = 'flagged') +
                (SELECT COUNT(*) FROM forum_replies WHERE user_id = ? AND status = 'flagged')
            ) AS c
    ");
    $flagged_stmt->bind_param('iiii', $user_id, $user_id, $user_id, $user_id);
    $flagged_stmt->execute();
    $professional_flagged_items = (int)($flagged_stmt->get_result()->fetch_assoc()['c'] ?? 0);
    $flagged_stmt->close();

    $fp_stmt = $conn->prepare("SELECT COUNT(*) AS c FROM forum_posts WHERE user_id = ?");
    $fp_stmt->bind_param('i', $user_id);
    $fp_stmt->execute();
    $professional_forum_posts = (int)($fp_stmt->get_result()->fetch_assoc()['c'] ?? 0);
    $fp_stmt->close();

    $fr_stmt = $conn->prepare("SELECT COUNT(*) AS c FROM forum_replies WHERE user_id = ?");
    $fr_stmt->bind_param('i', $user_id);
    $fr_stmt->execute();
    $professional_forum_replies = (int)($fr_stmt->get_result()->fetch_assoc()['c'] ?? 0);
    $fr_stmt->close();

    // Session queue counts (best-effort; table may not exist if DB privileges are limited)
    $sess_counts_stmt = $conn->prepare("SELECT
            SUM(status = 'requested') AS requested_count,
            SUM(status = 'accepted') AS accepted_count,
            SUM(status = 'completed') AS completed_count,
            SUM(follow_up_required = 1 AND status IN ('accepted','completed')) AS follow_up_count,
            SUM(risk_level IN ('high','critical') AND status IN ('requested','accepted')) AS high_risk_open_count
        FROM professional_sessions
        WHERE professional_user_id = ?");
    if ($sess_counts_stmt) {
        $sess_counts_stmt->bind_param('i', $user_id);
        if ($sess_counts_stmt->execute()) {
            $sc = $sess_counts_stmt->get_result()->fetch_assoc();
            $session_requested_count = (int)($sc['requested_count'] ?? 0);
            $session_accepted_count = (int)($sc['accepted_count'] ?? 0);
            $session_completed_count = (int)($sc['completed_count'] ?? 0);
            $session_follow_up_count = (int)($sc['follow_up_count'] ?? 0);
            $session_high_risk_open_count = (int)($sc['high_risk_open_count'] ?? 0);
        }
        $sess_counts_stmt->close();
    }

    $next_stmt = $conn->prepare("SELECT client_alias, scheduled_at, risk_level
        FROM professional_sessions
        WHERE professional_user_id = ? AND status = 'accepted' AND scheduled_at IS NOT NULL AND scheduled_at >= NOW()
        ORDER BY scheduled_at ASC
        LIMIT 1");
    if ($next_stmt) {
        $next_stmt->bind_param('i', $user_id);
        if ($next_stmt->execute()) {
            $next_session = $next_stmt->get_result()->fetch_assoc();
        }
        $next_stmt->close();
    }

    // Client overview: show recent and upcoming interactions (anonymized)
    $overview_stmt = $conn->prepare("SELECT session_id, client_alias, primary_concern, risk_level, preferred_session_type, preferred_duration_minutes, scheduled_at, status, private_notes, follow_up_required, updated_at
        FROM professional_sessions
        WHERE professional_user_id = ? AND status IN ('requested','accepted','completed')
        ORDER BY COALESCE(scheduled_at, updated_at) DESC
        LIMIT 12");
    if ($overview_stmt) {
        $overview_stmt->bind_param('i', $user_id);
        if ($overview_stmt->execute()) {
            $client_overview_rows = $overview_stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        }
        $overview_stmt->close();
    }

    // Today's schedule
    $today_stmt = $conn->prepare("SELECT session_id, client_alias, primary_concern, risk_level, preferred_session_type, preferred_duration_minutes, scheduled_at, status, private_notes, follow_up_required
        FROM professional_sessions
        WHERE professional_user_id = ? AND status = 'accepted' AND scheduled_at IS NOT NULL AND DATE(scheduled_at) = CURDATE()
        ORDER BY scheduled_at ASC
        LIMIT 12");
    if ($today_stmt) {
        $today_stmt->bind_param('i', $user_id);
        if ($today_stmt->execute()) {
            $today_schedule_rows = $today_stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        }
        $today_stmt->close();
    }
}

// Calculate tier progress
$current_points = (int)($user_points['total_points'] ?? 0);
$current_tier = (string)($user_points['tier_level'] ?? 'bronze');

// Rank progress based on trophy thresholds (more useful than fixed tier ranges).
$rank_icon = ucfirst($current_tier);
$rank_label = ucfirst($current_tier);
$rank_next_label = '';
$tier_progress = 0;

if (function_exists('ss_rank_definitions')) {
    $defs = ss_rank_definitions();
    usort($defs, function ($a, $b) {
        return ((int)$a['min']) <=> ((int)$b['min']);
    });

    $current_def = null;
    $next_def = null;
    foreach ($defs as $d) {
        if ($current_points >= (int)$d['min']) {
            $current_def = $d;
        } else {
            $next_def = $d;
            break;
        }
    }

    if ($current_def) {
        $rank_icon = (string)($current_def['icon'] ?? '');
        $rank_label = (string)($current_def['name'] ?? ucfirst($current_tier));
        $min_now = (int)($current_def['min'] ?? 0);
        if ($next_def) {
            $min_next = (int)($next_def['min'] ?? ($min_now + 1));
            $span = max(1, $min_next - $min_now);
            $tier_progress = (($current_points - $min_now) / $span) * 100;
            $tier_progress = max(0, min($tier_progress, 100));
            $rank_next_label = 'Next: ' . (string)($next_def['name'] ?? 'Next') . ' at ' . $min_next . ' pts';
        } else {
            $tier_progress = 100;
            $rank_next_label = 'Max rank reached';
        }
    }
} else {
    // Fallback for older deployments
    $tier_info = [
        'bronze' => ['min' => 0, 'max' => 499],
        'silver' => ['min' => 500, 'max' => 1499],
        'gold' => ['min' => 1500, 'max' => 999999]
    ];
    $tier_data = $tier_info[$current_tier] ?? $tier_info['bronze'];
    $tier_progress = (($current_points - $tier_data['min']) / max(1, ($tier_data['max'] - $tier_data['min']))) * 100;
    $tier_progress = max(0, min($tier_progress, 100));
}

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dashboard | Safe Space</title>
    <link rel="stylesheet" href="../assets/css/styles.css">
    <link rel="stylesheet" href="includes/dashboard-layout.css">
    <style>
        .ss-profile-shell {
            border: 1px solid var(--border-soft);
            border-radius: 16px;
            overflow: hidden;
            background: var(--bg-card);
            box-shadow: var(--shadow-sm);
            margin-bottom: 16px;
        }

        .ss-cover {
            height: 180px;
            --ss-cover-image: none;
            background-image:
                var(--ss-cover-image),
                radial-gradient(900px 260px at 28% 10%, rgba(57, 255, 20, 0.14), transparent 60%),
                radial-gradient(900px 260px at 82% 0%, rgba(240, 247, 244, 0.06), transparent 60%),
                linear-gradient(135deg, var(--shell-bg-solid), var(--bg-surface));
            background-size: cover, auto, auto, auto;
            background-position: center, 28% 10%, 82% 0%, 0 0;
            background-repeat: no-repeat;
        }

        .ss-head {
            display: flex;
            align-items: flex-end;
            justify-content: space-between;
            gap: 14px;
            padding: 14px 16px 16px;
        }

        .ss-head-left {
            display: flex;
            align-items: flex-end;
            gap: 14px;
            min-width: 0;
        }

        .ss-avatar {
            width: 96px;
            height: 96px;
            border-radius: 999px;
            background: var(--shell-bg-solid);
            border: 5px solid rgba(240, 247, 244, 0.10);
            display: grid;
            place-items: center;
            color: var(--text-primary);
            font-weight: 950;
            font-size: 32px;
            margin-top: -64px;
            overflow: hidden;
            flex: 0 0 auto;
        }

        .ss-avatar img {
            width: 100%;
            height: 100%;
            object-fit: cover;
            display: block;
        }

        .ss-meta {
            min-width: 0;
        }

        .ss-meta h1 {
            margin: 0;
            font-size: 1.55rem;
            font-weight: 950;
            color: var(--text-primary);
            line-height: 1.1;
        }

        .ss-meta .sub {
            margin: 6px 0 0;
            color: var(--text-secondary);
            font-weight: 650;
            display: flex;
            flex-wrap: wrap;
            gap: 10px;
            align-items: center;
        }

        .ss-pill {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            padding: 8px 10px;
            border-radius: 999px;
            border: 1px solid var(--border-soft);
            background: var(--bg-soft);
            font-weight: 800;
            font-size: 0.92rem;
            color: var(--text-primary);
            text-decoration: none;
        }

        .ss-actions {
            display: flex;
            gap: 10px;
            flex-wrap: wrap;
            justify-content: flex-end;
        }

        .ss-btn {
            appearance: none;
            border: 1px solid rgba(57, 255, 20, 0.28);
            background: linear-gradient(135deg, rgba(57, 255, 20, 0.18), rgba(57, 255, 20, 0.06));
            color: var(--text-primary);
            border-radius: 12px;
            padding: 10px 14px;
            font-weight: 900;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            gap: 10px;
            box-shadow: var(--shadow-sm), var(--shadow-glow);
            transition: transform 0.18s ease, background 0.18s ease, border-color 0.18s ease;
            white-space: nowrap;
        }

        .ss-btn:hover {
            transform: translateY(-1px);
            border-color: rgba(57, 255, 20, 0.38);
            background: linear-gradient(135deg, rgba(57, 255, 20, 0.24), rgba(57, 255, 20, 0.08));
        }

        .ss-grid {
            display: grid;
            grid-template-columns: 0.95fr 1.25fr;
            gap: 14px;
            align-items: start;
        }

        .ss-card {
            padding: 16px;
        }

        .ss-card + .ss-card {
            margin-top: 16px;
        }

        .ss-kv {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 10px;
            margin-top: 12px;
        }

        .ss-kv .kv {
            border: 1px solid var(--border-soft);
            border-radius: 12px;
            background: var(--bg-soft);
            padding: 10px 12px;
        }

        .ss-kv .kv .k {
            font-weight: 800;
            color: var(--text-secondary);
            font-size: 0.85rem;
        }

        .ss-kv .kv .v {
            font-weight: 950;
            color: var(--text-primary);
            font-size: 1.2rem;
            margin-top: 2px;
        }

        .ss-quick {
            display: grid;
            grid-template-columns: repeat(3, minmax(0, 1fr));
            gap: 10px;
            margin-top: 12px;
        }

        .ss-quick a {
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 10px;
            padding: 12px;
            border-radius: 14px;
            border: 1px solid var(--border-soft);
            background: var(--bg-soft);
            color: var(--text-primary);
            text-decoration: none;
            font-weight: 900;
            transition: transform 0.18s ease, background 0.18s ease;
        }

        .ss-quick a:hover {
            transform: translateY(-1px);
            background: var(--accent-soft);
        }

        .ss-post {
            border: 1px solid var(--border-soft);
            border-radius: 14px;
            background: var(--bg-soft);
            padding: 14px;
        }

        .ss-post + .ss-post {
            margin-top: 12px;
        }

        .ss-post-top {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 10px;
            margin-bottom: 8px;
        }

        .ss-post-type {
            font-weight: 950;
            color: var(--text-primary);
        }

        .ss-post-meta {
            color: var(--text-secondary);
            font-weight: 650;
            font-size: 0.92rem;
        }

        .ss-post-title {
            margin: 0;
            font-weight: 950;
            color: var(--text-primary);
            font-size: 1.05rem;
        }

        .ss-post-snippet {
            margin-top: 8px;
            color: var(--text-secondary);
            font-weight: 650;
            line-height: 1.6;
        }

        .ss-post a {
            color: inherit;
            text-decoration: none;
        }

        .ss-post a:hover .ss-post-title {
            text-decoration: underline;
        }

        .ss-feed-list {
            list-style: none;
            padding: 0;
            margin: 0;
        }

        .ss-feed-list li {
            padding: 12px 0;
            border-bottom: 1px solid var(--border-soft);
        }

        .ss-feed-list li:last-child {
            border-bottom: 0;
        }

        .ss-feed-title {
            font-weight: 950;
            color: var(--text-primary);
            margin: 0;
        }

        .ss-feed-sub {
            margin: 6px 0 0;
            color: var(--text-secondary);
            font-weight: 650;
            font-size: 0.92rem;
        }

        @media (max-width: 980px) {
            .ss-grid {
                grid-template-columns: 1fr;
            }
            .ss-quick {
                grid-template-columns: 1fr;
            }
        }
        .brand-badge {
            width: 40px;
            height: 40px;
            border-radius: 12px;
            background: linear-gradient(135deg, var(--primary-color), var(--secondary-color));
            display: grid;
            place-items: center;
            box-shadow: var(--shadow-sm);
            color: white;
            font-weight: 800;
            font-size: 16px;
        }

        .content-area {
            padding: 18px 28px;
        }

        .ss-container {
            width: 100%;
            max-width: none;
            margin: 0;
        }

        .header-card {
            background: linear-gradient(135deg, var(--primary-color), var(--secondary-color));
            color: white;
            padding: 2rem;
            border-radius: var(--radius-lg);
            margin-bottom: 2rem;
            box-shadow: var(--shadow-md);
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 2rem;
        }

        .header-left h1 {
            font-size: 2rem;
            margin-bottom: 0.5rem;
        }

        .header-right {
            text-align: right;
        }

        .mood-badge {
            display: inline-flex;
            align-items: center;
            gap: 10px;
            background: rgba(240, 247, 244, 0.08);
            border: 1px solid rgba(240, 247, 244, 0.12);
            padding: 12px 20px;
            border-radius: var(--radius-md);
            font-size: 1.1rem;
            font-weight: 600;
        }

        a.mood-badge {
            text-decoration: none;
            color: inherit;
            cursor: pointer;
            transition: transform 0.2s ease, background 0.2s ease;
        }

        a.mood-badge:hover {
            background: rgba(240, 247, 244, 0.12);
            transform: translateY(-2px);
        }

        .mood-emoji-large {
            font-size: 2rem;
        }

        .dashboard-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
            gap: 2rem;
            margin-bottom: 2rem;
        }

        .card {
            background: var(--bg-card, #F8F9F7);
            border-radius: var(--radius-lg);
            padding: 2rem;
            box-shadow: var(--shadow-sm);
            transition: all var(--transition-normal);
        }

        .card:hover {
            box-shadow: var(--shadow-md);
            transform: translateY(-4px);
        }

        .card-title {
            font-size: 1.25rem;
            font-weight: 700;
            color: var(--text-primary);
            margin-bottom: 1rem;
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .stat-display {
            font-size: 2.5rem;
            font-weight: 700;
            color: var(--accent-primary, #7FAFA3);
            margin-bottom: 0.5rem;
        }

        .stat-label {
            color: var(--text-secondary);
            font-size: 0.9rem;
        }

        .progress-bar {
            width: 100%;
            height: 10px;
            background: var(--light-gray);
            border-radius: 5px;
            overflow: hidden;
            margin-top: 1rem;
        }

        .progress-fill {
            height: 100%;
            background: linear-gradient(90deg, var(--primary-color), var(--primary-light));
            transition: width 0.5s ease;
            border-radius: 5px;
        }

        .badges-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(80px, 1fr));
            gap: 1rem;
            margin-top: 1rem;
        }

        .badge-item {
            text-align: center;
            padding: 1rem;
            background: var(--light-bg);
            border-radius: var(--radius-sm);
            transition: all var(--transition-fast);
            cursor: pointer;
        }

        .badge-item:hover {
            background: var(--accent-soft);
            transform: scale(1.05);
        }

        .badge-icon {
            font-size: 2rem;
            margin-bottom: 0.5rem;
        }

        .badge-name {
            font-size: 0.75rem;
            font-weight: 600;
            color: var(--text-primary);
        }

        .ss-slider {
            position: relative;
            margin-top: 0.75rem;
            border-radius: 14px;
            border: 1px solid var(--border-soft);
            background: var(--bg-soft);
            box-shadow: var(--shadow-sm);
            overflow: hidden;
            min-height: 140px;
        }

        .ss-slider-viewport {
            overflow: hidden;
        }

        .ss-slider-track {
            display: flex;
            width: 100%;
            transform: translateX(0%);
            transition: transform 520ms cubic-bezier(0.22, 1, 0.36, 1);
            will-change: transform;
        }

        .ss-slide {
            flex: 0 0 100%;
            padding: 14px 14px 38px;
            cursor: pointer;
            user-select: none;
        }

        .ss-slide-top {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 10px;
        }

        .ss-slide-title {
            font-weight: 950;
            color: var(--text-primary);
        }

        .ss-slide-tag {
            display: inline-flex;
            align-items: center;
            padding: 6px 10px;
            border-radius: 999px;
            font-size: 12px;
            font-weight: 900;
            border: 1px solid rgba(57, 255, 20, 0.22);
            background: rgba(57, 255, 20, 0.10);
            color: var(--text-primary);
            white-space: nowrap;
        }

        .ss-slide-text {
            margin-top: 10px;
            color: var(--text-secondary);
            line-height: 1.55;
        }

        .ss-slide-cta {
            margin-top: 10px;
            color: var(--primary-color);
            font-weight: 900;
            text-decoration: none;
            display: inline-flex;
            gap: 8px;
            align-items: center;
        }

        .ss-slider-dots {
            position: absolute;
            left: 12px;
            right: 12px;
            bottom: 10px;
            display: flex;
            justify-content: center;
            gap: 8px;
        }

        .ss-slider-dot {
            width: 10px;
            height: 10px;
            border-radius: 999px;
            border: 1px solid rgba(240, 247, 244, 0.18);
            background: rgba(240, 247, 244, 0.08);
            cursor: pointer;
        }

        .ss-slider-dot.is-active {
            background: var(--accent-primary);
            border-color: rgba(57, 255, 20, 0.40);
        }

        .activity-list {
            list-style: none;
        }

        .activity-list li {
            padding: 0.75rem 0;
            border-bottom: 1px solid var(--light-gray);
            display: flex;
            justify-content: space-between;
            align-items: center;
        }

        .activity-list li:last-child {
            border-bottom: none;
        }

        .activity-title {
            color: var(--text-primary);
            font-weight: 500;
        }

        .activity-date {
            color: var(--text-secondary);
            font-size: 0.85rem;
        }

        .quick-actions {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(150px, 1fr));
            gap: 1rem;
        }

        .action-btn {
            padding: 1rem;
            border: 2px solid var(--border-soft, #D8E2DD);
            border-radius: var(--radius-md);
            background: var(--bg-card, #F8F9F7);
            cursor: pointer;
            transition: all var(--transition-normal);
            text-decoration: none;
            display: flex;
            flex-direction: column;
            align-items: center;
            gap: 10px;
            color: var(--text-primary);
            font-weight: 600;
        }

        .action-btn:hover {
            border-color: var(--accent-primary, #7FAFA3);
            background: rgba(127, 175, 163, 0.08);
        }

        .action-icon {
            font-size: 1.5rem;
        }

        .action-text {
            font-size: 0.9rem;
            text-align: center;
        }

        @media (max-width: 768px) {
            .header-card {
                flex-direction: column;
                text-align: center;
            }

            .header-right {
                text-align: center;
            }

            .header-left h1 {
                font-size: 1.5rem;
            }
        }
    </style>
</head>
<body>
    <div class="dashboard-wrapper">
        
        <!-- Left Sidebar -->
        <?php include 'includes/sidebar.php'; ?>

        <!-- Main Content Area -->
        <main class="main-content">
            <!-- Top Bar with Notifications -->
            <div class="top-bar">
                <h2 style="margin: 0; font-size: 18px;">Dashboard</h2>
                <div class="top-bar-right">
                    <?php include 'includes/notification_dropdown.php'; ?>
                </div>
            </div>

            <!-- Content Area -->
            <div class="content-area">
                <div class="ss-container">
                    <?php
                        // Start of updated code:
                        $display_name = ss_signup_display_name($user['full_name'] ?? null, (int)$user_id, false);
                        $initial = strtoupper(mb_substr($display_name, 0, 1));
                        // End of updated code.
                    ?>

                    <div class="ss-profile-shell">
                        <div class="ss-cover"<?php echo $cover_url !== '' ? ' style="--ss-cover-image: url(' . htmlspecialchars(json_encode($cover_url), ENT_QUOTES, 'UTF-8') . ');"' : ''; ?>></div>
                        <div class="ss-head">
                            <div class="ss-head-left">
                                <div class="ss-avatar" aria-label="Profile avatar">
                                    <?php if (!empty($user['profile_picture'])): ?>
                                        <?php
                                            $pic_path = (string)$user['profile_picture'];
                                            if (!str_starts_with($pic_path, 'http') && !str_starts_with($pic_path, '../') && !str_starts_with($pic_path, '/')) {
                                                $pic_path = '../' . $pic_path;
                                            }
                                        ?>
                                        <img src="<?php echo htmlspecialchars($pic_path); ?>" alt="Profile picture">
                                    <?php else: ?>
                                        <?php echo htmlspecialchars($initial); ?>
                                    <?php endif; ?>
                                </div>
                                <div class="ss-meta">
                                    <h1><?php echo htmlspecialchars($display_name); ?></h1>
                                    <?php if (!empty($user['unique_user_id'])): ?>
                                        <div style="font-size: 12px; color: var(--text-secondary); margin-bottom: 8px; font-family: 'Courier New', monospace; letter-spacing: 1px;">
                                            ID: <?php echo htmlspecialchars($user['unique_user_id']); ?>
                                        </div>
                                    <?php endif; ?>
                                    <div class="sub">
                                        <?php if ($is_professional_user): ?>
                                            <span class="ss-pill"><?php echo htmlspecialchars(professional_authority_label($professional_profile['specialization'] ?? '', $professional_profile['verification_status'] ?? '')); ?></span>
                                        <?php else: ?>
                                            <?php if ($today_mood): ?>
                                                <a class="ss-pill" href="mood_tracker.php">
                                                    <span style="font-size: 18px; line-height: 1;"><?php echo htmlspecialchars($today_mood['mood_emoji']); ?></span>
                                                    <span><?php echo htmlspecialchars($today_mood['mood_label']); ?></span>
                                                </a>
                                            <?php else: ?>
                                                <a class="ss-pill" href="mood_tracker.php">Log your mood</a>
                                            <?php endif; ?>
                                        <?php endif; ?>
                                        <?php if (!empty($user['country'])): ?>
                                            <span class="ss-pill"><?php echo htmlspecialchars((string)$user['country']); ?></span>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            </div>

                            <div class="ss-actions">
                                <a class="ss-btn" href="profile_settings.php">
                                    <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 20h9"/><path d="M16.5 3.5a2.1 2.1 0 0 1 3 3L7 19l-4 1 1-4Z"/></svg>
                                    Edit profile
                                </a>
                                <a class="ss-btn" href="notifications.php">
                                    <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2"><path d="M18 8a6 6 0 0 0-12 0c0 7-3 9-3 9h18s-3-2-3-9"/><path d="M13.73 21a2 2 0 0 1-3.46 0"/></svg>
                                    Notifications
                                </a>
                            </div>
                        </div>
                    </div>

                    <div class="ss-grid">
                        <aside>
                            <div class="card ss-card">
                                <div class="card-title">Intro</div>
                                <div style="color: var(--text-secondary); font-weight: 650; line-height: 1.55;">
                                    <?php if (!empty($user['bio'])): ?>
                                        <?php echo nl2br(htmlspecialchars((string)$user['bio'])); ?>
                                    <?php else: ?>
                                        Add a short bio so people can connect with you.
                                    <?php endif; ?>
                                </div>
                                <div style="margin-top: 12px;">
                                    <a class="ss-btn" href="profile_settings.php">Update intro</a>
                                </div>

                                <?php if (!$is_professional_user): ?>
                                    <div class="ss-kv">
                                        <div class="kv">
                                            <div class="k">Points</div>
                                            <div class="v"><?php echo (int)($user_points['total_points'] ?? 0); ?></div>
                                        </div>
                                        <div class="kv">
                                            <div class="k">Tier</div>
                                            <div class="v"><?php echo htmlspecialchars($rank_icon . ' ' . $rank_label); ?></div>
                                        </div>
                                    </div>
                                <?php endif; ?>
                            </div>

                            <?php if (!$is_professional_user): ?>
                                <div class="card ss-card">
                                    <div class="card-title">Badges</div>
                                    <?php if (count($badges) > 0): ?>
                                        <div class="badges-grid" style="margin-top: 10px;">
                                            <?php foreach (array_slice($badges, 0, 6) as $badge): ?>
                                                <div class="badge-item" title="<?php echo htmlspecialchars($badge['badge_description']); ?>">
                                                    <div class="badge-icon"><?php echo !empty($badge['badge_icon']) ? htmlspecialchars($badge['badge_icon']) : '🏅'; ?></div>
                                                    <div class="badge-name"><?php echo htmlspecialchars(substr($badge['badge_name'], 0, 12)); ?></div>
                                                </div>
                                            <?php endforeach; ?>
                                        </div>
                                    <?php else: ?>
                                        <div style="color: var(--text-secondary); font-weight: 650;">No badges yet. Start engaging to earn some.</div>
                                    <?php endif; ?>
                                </div>

                                <?php if (count($booking_rows) > 0): ?>
                                    <div class="card ss-card">
                                        <div class="card-title">Bookings</div>
                                        <div style="color: var(--text-secondary); font-weight: 650; line-height: 1.55;">
                                            <?php foreach ($booking_rows as $bk): ?>
                                                <?php
                                                    $bk_status = (string)($bk['status'] ?? 'requested');
                                                    $bk_dt = !empty($bk['scheduled_at']) ? date('M j, Y g:i A', strtotime((string)$bk['scheduled_at'])) : '';
                                                    $bk_name = (string)($bk['professional_name'] ?? 'Professional');
                                                    $bk_spec = (string)($bk['professional_specialization'] ?? '');
                                                ?>
                                                <div style="padding: 10px 0; border-bottom: 1px solid var(--border-soft);">
                                                    <div style="font-weight: 900; color: var(--text-primary);">
                                                        <?php echo htmlspecialchars($bk_name); ?>
                                                        <?php if ($bk_spec !== ''): ?>
                                                            <span style="color: var(--text-secondary); font-weight: 750;">• <?php echo htmlspecialchars($bk_spec); ?></span>
                                                        <?php endif; ?>
                                                    </div>
                                                    <div style="color: var(--text-secondary); font-weight: 650; font-size: 0.92rem;">
                                                        <?php echo htmlspecialchars(strtoupper($bk_status)); ?>
                                                        <?php if ($bk_dt !== ''): ?>
                                                            • <?php echo htmlspecialchars($bk_dt); ?>
                                                        <?php else: ?>
                                                            • Scheduled time not set yet
                                                        <?php endif; ?>
                                                    </div>
                                                </div>
                                            <?php endforeach; ?>
                                            <div style="padding-top: 10px;">
                                                <a class="ss-btn" href="professionals.php">View professionals</a>
                                            </div>
                                        </div>
                                    </div>
                                <?php endif; ?>

                                <div class="card ss-card">
                                    <div class="card-title">Your Communities</div>
                                    <?php if (count($my_communities) > 0): ?>
                                        <div style="display: grid; gap: 10px; margin-top: 10px;">
                                            <?php foreach (array_slice($my_communities, 0, 6) as $c): ?>
                                                <a href="community_view.php?community_id=<?php echo (int)($c['community_id'] ?? 0); ?>" style="text-decoration: none; color: inherit; padding: 10px 12px; border-radius: 12px; border: 1px solid var(--border-soft); background: var(--bg-soft);">
                                                    <div style="font-weight: 950; color: var(--text-primary);">
                                                        <?php echo htmlspecialchars((string)($c['name'] ?? 'Community')); ?>
                                                    </div>
                                                    <div style="color: var(--text-secondary); font-weight: 650; font-size: 0.92rem;">
                                                        Role: <?php echo htmlspecialchars((string)($c['role'] ?? 'member')); ?>
                                                    </div>
                                                </a>
                                            <?php endforeach; ?>
                                        </div>
                                        <div style="margin-top: 12px;">
                                            <a class="ss-btn" href="community.php">Explore community</a>
                                        </div>
                                    <?php else: ?>
                                        <div style="color: var(--text-secondary); font-weight: 650;">You haven't joined any communities yet.</div>
                                        <div style="margin-top: 12px;">
                                            <a class="ss-btn" href="community.php">Find a community</a>
                                        </div>
                                    <?php endif; ?>
                                </div>
                            <?php endif; ?>
                        </aside>

                        <section>
                            <div class="card ss-card">
                                <div class="card-title">Create</div>
                                <div style="color: var(--text-secondary); font-weight: 650;">Quick actions to keep the momentum.</div>
                                <div class="ss-quick">
                                    <a href="forum_edit.php">Post in Forum</a>
                                    <a href="blog_edit.php">Write a Blog</a>
                                    <a href="mood_tracker.php">Log Mood</a>
                                </div>
                            </div>

                            <?php if (!$is_professional_user): ?>
                                <div class="card ss-card">
                                    <div class="card-title">Highlights</div>
                                    <div class="stat-label">Auto-updates every 5 seconds • tap a dot to jump</div>

                                    <div class="ss-slider" data-ss-slider="highlights">
                                        <div class="ss-slider-viewport">
                                            <div class="ss-slider-track">
                                                <?php foreach ($__ss_slider_slides as $i => $sl): ?>
                                                    <div class="ss-slide" data-href="<?php echo htmlspecialchars((string)($sl['href'] ?? '')); ?>" role="button" tabindex="0">
                                                        <div class="ss-slide-top">
                                                            <div class="ss-slide-title"><?php echo htmlspecialchars((string)($sl['title'] ?? '')); ?></div>
                                                            <div class="ss-slide-tag"><?php echo htmlspecialchars((string)($sl['tag'] ?? '')); ?></div>
                                                        </div>
                                                        <div class="ss-slide-text"><?php echo htmlspecialchars((string)($sl['text'] ?? '')); ?></div>
                                                        <div class="ss-slide-cta">Open <span aria-hidden="true">→</span></div>
                                                    </div>
                                                <?php endforeach; ?>
                                            </div>
                                        </div>

                                        <div class="ss-slider-dots" aria-label="Highlights slider dots">
                                            <?php foreach ($__ss_slider_slides as $i => $_): ?>
                                                <button type="button" class="ss-slider-dot <?php echo $i === 0 ? 'is-active' : ''; ?>" data-ss-dot="<?php echo (int)$i; ?>" aria-label="Go to slide <?php echo (int)($i + 1); ?>"></button>
                                            <?php endforeach; ?>
                                        </div>
                                    </div>
                                </div>
                            <?php endif; ?>

                            <div class="card ss-card">
                                <div class="card-title"><?php echo $is_professional_user ? 'Client Overview' : 'Your Feed'; ?></div>

                                <?php if (!$is_professional_user): ?>
                                    <?php if (count($__ss_feed_items) > 0): ?>
                                        <?php foreach ($__ss_feed_items as $it): ?>
                                            <?php
                                                $it_type = (string)($it['type'] ?? 'post');
                                                $it_ts = (string)($it['ts'] ?? '');
                                                $it_title = (string)($it['title'] ?? '');
                                                $it_meta = (string)($it['meta'] ?? '');
                                                $it_href = (string)($it['href'] ?? '#');
                                                $it_by = (string)($it['by'] ?? '');

                                                $it_date = '';
                                                if ($it_ts !== '') {
                                                    $t = strtotime($it_ts);
                                                    if ($t) {
                                                        $it_date = date('M j, Y', $t);
                                                    }
                                                }

                                                $snippet = (string)($it['snippet'] ?? '');
                                                $snippet = trim(strip_tags($snippet));
                                                if (mb_strlen($snippet) > 180) {
                                                    $snippet = mb_substr($snippet, 0, 180) . '…';
                                                }
                                            ?>

                                            <article class="ss-post">
                                                <div class="ss-post-top">
                                                    <div>
                                                        <div class="ss-post-type"><?php echo htmlspecialchars(ucfirst($it_type)); ?></div>
                                                        <div class="ss-post-meta">
                                                            <?php echo htmlspecialchars($it_meta); ?>
                                                            <?php if ($it_by !== ''): ?>
                                                                • by <?php echo htmlspecialchars($it_by); ?>
                                                            <?php endif; ?>
                                                        </div>
                                                    </div>
                                                    <div class="ss-post-meta"><?php echo htmlspecialchars($it_date); ?></div>
                                                </div>

                                                <a href="<?php echo htmlspecialchars($it_href); ?>">
                                                    <h3 class="ss-post-title"><?php echo htmlspecialchars($it_title); ?></h3>
                                                </a>

                                                <?php if ($snippet !== ''): ?>
                                                    <div class="ss-post-snippet"><?php echo htmlspecialchars($snippet); ?></div>
                                                <?php endif; ?>
                                            </article>
                                        <?php endforeach; ?>
                                    <?php else: ?>
                                        <div style="color: var(--text-secondary); font-weight: 650;">No activity yet — start with a forum post, a blog, or join a community.</div>
                                        <div style="margin-top: 12px; display:flex; gap:10px; flex-wrap: wrap;">
                                            <a class="ss-btn" href="forum_edit.php">Post in Forum</a>
                                            <a class="ss-btn" href="blogs.php">Write a Blog</a>
                                            <a class="ss-btn" href="community.php">Join Community</a>
                                        </div>
                                    <?php endif; ?>
                                <?php else: ?>
                                    <div style="color: var(--text-secondary); font-weight: 650; line-height: 1.6;">
                                        Use <a href="client_requests.php" style="color: var(--primary-color); font-weight: 900; text-decoration: none;">Client Requests</a> to accept sessions and manage follow-ups.
                                    </div>
                                <?php endif; ?>
                            </div>
                        </section>
                    </div>

                    <?php if (!$is_professional_user): ?>
                        <script>
                            (function () {
                                var root = document.querySelector('[data-ss-slider="highlights"]');
                                if (!root) return;

                                var track = root.querySelector('.ss-slider-track');
                                if (!track) return;

                                var slides = Array.prototype.slice.call(root.querySelectorAll('.ss-slide'));
                                var dots = Array.prototype.slice.call(root.querySelectorAll('.ss-slider-dot'));
                                if (slides.length <= 1) return;

                                var idx = 0;
                                var interval = null;
                                var resumeTimer = null;

                                function clampIndex(n) {
                                    n = (typeof n === 'number') ? n : 0;
                                    if (n < 0) return 0;
                                    if (n > slides.length - 1) return slides.length - 1;
                                    return n;
                                }

                                function setActive(nextIdx) {
                                    idx = clampIndex(nextIdx);
                                    track.style.transform = 'translateX(' + (-idx * 100) + '%)';
                                    dots.forEach(function (d, i) {
                                        d.classList.toggle('is-active', i === idx);
                                    });
                                }

                                function stopAuto() {
                                    if (interval) {
                                        clearInterval(interval);
                                        interval = null;
                                    }
                                }

                                function startAuto() {
                                    stopAuto();
                                    interval = setInterval(function () {
                                        setActive((idx + 1) % slides.length);
                                    }, 5000);
                                }

                                slides.forEach(function (s) {
                                    function go() {
                                        var href = s.getAttribute('data-href');
                                        if (href) window.location.href = href;
                                    }
                                    s.addEventListener('click', go);
                                    s.addEventListener('keydown', function (e) {
                                        if (e.key === 'Enter' || e.key === ' ') {
                                            e.preventDefault();
                                            go();
                                        }
                                    });
                                });

                                dots.forEach(function (d) {
                                    d.addEventListener('click', function () {
                                        var nextIdx = parseInt(d.getAttribute('data-ss-dot') || '0', 10);
                                        if (isNaN(nextIdx)) nextIdx = 0;
                                        setActive(nextIdx);

                                        stopAuto();
                                        if (resumeTimer) clearTimeout(resumeTimer);
                                        resumeTimer = setTimeout(startAuto, 8000);
                                    });
                                });

                                setActive(0);
                                startAuto();
                            })();
                        </script>
                    <?php endif; ?>

                </div>
            </div><!-- End content-area -->
        </main><!-- End main-content -->
    </div><!-- End dashboard-wrapper -->
</body>
</html>
