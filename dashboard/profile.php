<?php
require_once '../config/config.php';
require_once __DIR__ . '/rewards_lib.php';

if (!is_logged_in()) {
    redirect('../auth/login.php');
}

check_session_timeout();

// Refresh user session data in case role/type changed (e.g., volunteer approval)
if (function_exists('refresh_user_session_from_db')) {
    refresh_user_session_from_db();
}

// Updated by Shuvo - START
// Support viewing another user's profile (professionals/volunteers can view; only owner can edit).
$user_id = get_user_id();
$viewer_user_type = get_user_type();
$profile_user_id = $user_id;

$requested_profile_user_id = (int)($_GET['user_id'] ?? 0);
if ($requested_profile_user_id > 0 && $requested_profile_user_id !== (int)$user_id) {
    if (in_array($viewer_user_type, ['professional', 'volunteer'], true)) {
        $profile_user_id = $requested_profile_user_id;
    }
}

$is_profile_owner = ((int)$profile_user_id === (int)$user_id);

// Local helper: table existence check for graceful degradation.
$__ss_table_exists = function(mysqli $conn, string $table): bool {
    $res = @$conn->query("SHOW TABLES LIKE '" . $conn->real_escape_string($table) . "'");
    if (!$res) { return false; }
    $ok = $res->num_rows > 0;
    $res->free();
    return $ok;
};
// Updated by Shuvo - END
$db = Database::getInstance();
$conn = $db->getConnection();

// Get user profile
// Updated by Shuvo - START
$user_stmt = $conn->prepare("SELECT * FROM users WHERE user_id = ?");
$user_stmt->bind_param("i", $profile_user_id);
// Updated by Shuvo - END
$user_stmt->execute();
$user = $user_stmt->get_result()->fetch_assoc();
$user_stmt->close();

// Updated by Shuvo - START
if (!$user) {
    // Avoid exposing internal details; just redirect safely.
    redirect('index.php');
}
// Updated by Shuvo - END

$is_professional_user = (($user['user_type'] ?? '') === 'professional');
// Updated by Shuvo - START
$professional_profile = $is_professional_user ? get_professional_profile((int)$profile_user_id) : null;
// Updated by Shuvo - END

// Professional viewer: optional session context (intake + workflow) when viewing a client profile.
$session_context = null;
$session_context_id = (int)($_GET['session_id'] ?? 0);
if ($session_context_id > 0 && !$is_profile_owner && $viewer_user_type === 'professional') {
    $has_sessions_table = $__ss_table_exists($conn, 'professional_sessions');
    if ($has_sessions_table) {
        $sc = $conn->prepare("SELECT session_id, professional_user_id, client_user_id, child_id, is_kids_session, status,
                primary_concern, risk_level, preferred_session_type, preferred_duration_minutes, preferred_days, preferred_time_of_day, contact_preference,
                intake_problem, intake_goals, intake_symptoms, intake_context, client_notes, private_notes, risk_assessment, follow_up_required, scheduled_at, created_at
            FROM professional_sessions
            WHERE session_id = ? AND professional_user_id = ? AND client_user_id = ? AND (is_kids_session = 0 OR is_kids_session IS NULL)
            LIMIT 1");
        if ($sc) {
            $viewer_id_int = (int)$user_id;
            $profile_id_int = (int)$profile_user_id;
            $sc->bind_param('iii', $session_context_id, $viewer_id_int, $profile_id_int);
            $sc->execute();
            $session_context = $sc->get_result()->fetch_assoc() ?: null;
            $sc->close();
        }
    }
}

// Read-only mood calendar for the profile user (owner + approved viewers)
$month_moods = [];
$show_mood_calendar = false;
$has_mood_logs_table = $__ss_table_exists($conn, 'mood_logs');
if ($has_mood_logs_table && (($user['user_type'] ?? '') !== 'professional')) {
    if ($is_profile_owner || in_array($viewer_user_type, ['professional', 'volunteer'], true)) {
        $show_mood_calendar = true;
        $calendar_year = (int)date('Y');
        $calendar_month = (int)date('n');
        $month_start = date('Y-m-01 00:00:00');
        $month_end = date('Y-m-d 00:00:00', strtotime(date('Y-m-01') . ' +1 month'));

        $cal_stmt = $conn->prepare("
            SELECT t.d AS d, m.mood_emoji AS mood_emoji
            FROM (
                SELECT DATE(logged_at) AS d, MAX(logged_at) AS max_at
                FROM mood_logs
                WHERE user_id = ? AND logged_at >= ? AND logged_at < ?
                GROUP BY DATE(logged_at)
            ) t
            JOIN mood_logs m
              ON m.user_id = ? AND DATE(m.logged_at) = t.d AND m.logged_at = t.max_at
        ");
        if ($cal_stmt) {
            $pid = (int)$profile_user_id;
            $cal_stmt->bind_param('issi', $pid, $month_start, $month_end, $pid);
            $cal_stmt->execute();
            $res = $cal_stmt->get_result();
            while ($row = $res->fetch_assoc()) {
                $d = (string)($row['d'] ?? '');
                if ($d !== '') {
                    $day_num = (int)date('j', strtotime($d));
                    $month_moods[$day_num] = (string)($row['mood_emoji'] ?? '');
                }
            }
            $cal_stmt->close();
        }
    }
}

// Updated by Shuvo - START
// Role display policy: never show "Patient"/role labels on profile.
// Only show a premium verified-style indicator if the user is an approved volunteer.
$is_verified_volunteer = (($user['user_type'] ?? '') === 'volunteer');
if (!$is_verified_volunteer && function_exists('user_has_volunteer_permission')) {
    $is_verified_volunteer = user_has_volunteer_permission((int)$profile_user_id);
}
// Updated by Shuvo - END

// Get points (non-professional only)
$points_data = [];
if ($is_profile_owner && !$is_professional_user) {
    if (function_exists('ss_rewards_get_user_summary')) {
        $summary = ss_rewards_get_user_summary((int)$user_id);
        $points_data = [
            'total_points' => (int)($summary['total_points'] ?? 0),
            'tier_level' => (string)($summary['tier_status'] ?? 'Bronze'),
            'monthly_points' => (int)($summary['monthly_points'] ?? 0),
        ];
    }
}

// Get badges (non-professional only)
$badges = [];
if ($is_profile_owner && !$is_professional_user) {
    if (function_exists('ss_rewards_get_badges_for_user')) {
        $all_badges = ss_rewards_get_badges_for_user((int)$user_id);
        foreach ($all_badges as $badge) {
            if (empty($badge['earned'])) { continue; }
            $badges[] = [
                'badge_id' => (int)($badge['badge_id'] ?? 0),
                'badge_name' => (string)($badge['name'] ?? ''),
                'badge_description' => (string)($badge['description'] ?? ''),
                'badge_icon' => null,
                'earned_at' => (string)($badge['earned_at'] ?? ''),
            ];
        }
    }
}

// Professional contribution counts
$professional_forum_posts = 0;
$professional_forum_replies = 0;
$professional_blog_published = 0;
$professional_blog_drafts = 0;

if ($is_professional_user) {
    $fp_stmt = $conn->prepare("SELECT COUNT(*) AS c FROM forum_posts WHERE user_id = ? AND status <> 'deleted'");
    // Updated by Shuvo - START
    $fp_stmt->bind_param('i', $profile_user_id);
    // Updated by Shuvo - END
    $fp_stmt->execute();
    $professional_forum_posts = (int)($fp_stmt->get_result()->fetch_assoc()['c'] ?? 0);
    $fp_stmt->close();

    $fr_stmt = $conn->prepare("SELECT COUNT(*) AS c FROM forum_replies WHERE user_id = ? AND status <> 'deleted'");
    // Updated by Shuvo - START
    $fr_stmt->bind_param('i', $profile_user_id);
    // Updated by Shuvo - END
    $fr_stmt->execute();
    $professional_forum_replies = (int)($fr_stmt->get_result()->fetch_assoc()['c'] ?? 0);
    $fr_stmt->close();

    $bp_stmt = $conn->prepare("SELECT SUM(status='published') AS published_count, SUM(status='draft') AS draft_count FROM blog_posts WHERE user_id = ? AND status IN ('published','draft')");
    // Updated by Shuvo - START
    $bp_stmt->bind_param('i', $profile_user_id);
    // Updated by Shuvo - END
    $bp_stmt->execute();
    $row = $bp_stmt->get_result()->fetch_assoc() ?? [];
    $professional_blog_published = (int)($row['published_count'] ?? 0);
    $professional_blog_drafts = (int)($row['draft_count'] ?? 0);
    $bp_stmt->close();
}

// Updated by Shuvo - START
// Health Metrics (optional) - fetch + owner-only update
$has_health_metrics_table = $__ss_table_exists($conn, 'user_health_metrics');
$health_metrics = null;
$bmi_value = null;
$bmi_status = null;

function __ss_bmi_status_who($bmi_value, $age_years) {
    $bmi = (float)$bmi_value;
    $age = ($age_years === null || $age_years === '') ? null : (int)$age_years;

    // WHO adult BMI classification is defined for adults; for under-18, BMI-for-age is required.
    // To keep results accurate, we only classify when age is >= 18 (or missing).
    if ($age !== null && $age < 18) {
        return null;
    }

    if ($bmi < 18.5) return 'Underweight';
    if ($bmi < 25) return 'Normal';
    if ($bmi < 30) return 'Overweight';
    return 'Obese';
}

if ($has_health_metrics_table) {
    $hm_stmt = $conn->prepare("SELECT age_years, height_cm, weight_kg, updated_at FROM user_health_metrics WHERE user_id = ? LIMIT 1");
    $hm_stmt->bind_param('i', $profile_user_id);
    $hm_stmt->execute();
    $health_metrics = $hm_stmt->get_result()->fetch_assoc() ?: null;
    $hm_stmt->close();

    $height_cm = isset($health_metrics['height_cm']) ? (float)$health_metrics['height_cm'] : 0.0;
    $weight_kg = isset($health_metrics['weight_kg']) ? (float)$health_metrics['weight_kg'] : 0.0;
    if ($height_cm > 0 && $weight_kg > 0) {
        $m = $height_cm / 100.0;
        $bmi_value = round($weight_kg / ($m * $m), 1);

        $bmi_status = __ss_bmi_status_who($bmi_value, $health_metrics['age_years'] ?? null);
    }
}

$health_message = '';
$health_message_type = 'success';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_health_metrics'])) {
    if (!$is_profile_owner) {
        $health_message_type = 'error';
        $health_message = 'You can only edit your own health information.';
    } elseif (!$has_health_metrics_table) {
        $health_message_type = 'error';
        $health_message = 'Health metrics are not available right now.';
    } else {
        $age_raw = trim((string)($_POST['health_age'] ?? ''));
        $height_raw = trim((string)($_POST['health_height_cm'] ?? ''));
        $weight_raw = trim((string)($_POST['health_weight_kg'] ?? ''));

        $age_years = ($age_raw === '') ? null : (int)$age_raw;
        $height_cm = ($height_raw === '') ? null : (float)$height_raw;
        $weight_kg = ($weight_raw === '') ? null : (float)$weight_raw;

        if ($age_years !== null && ($age_years < 1 || $age_years > 120)) {
            $health_message_type = 'error';
            $health_message = 'Please enter a valid age.';
        } elseif ($height_cm !== null && ($height_cm < 30 || $height_cm > 250)) {
            $health_message_type = 'error';
            $health_message = 'Please enter a valid height in cm.';
        } elseif ($weight_kg !== null && ($weight_kg < 2 || $weight_kg > 500)) {
            $health_message_type = 'error';
            $health_message = 'Please enter a valid weight in kg.';
        } else {
            // Store optional fields as NULL when empty (avoid empty inputs becoming 0)
            $up_stmt = $conn->prepare(
                "INSERT INTO user_health_metrics (user_id, age_years, height_cm, weight_kg)
                 VALUES (?, NULLIF(?, ''), NULLIF(?, ''), NULLIF(?, ''))
                 ON DUPLICATE KEY UPDATE
                    age_years = VALUES(age_years),
                    height_cm = VALUES(height_cm),
                    weight_kg = VALUES(weight_kg),
                    updated_at = CURRENT_TIMESTAMP"
            );
            $age_bind = ($age_years === null) ? '' : (string)$age_years;
            $height_bind = ($height_cm === null) ? '' : (string)$height_cm;
            $weight_bind = ($weight_kg === null) ? '' : (string)$weight_kg;
            $up_stmt->bind_param('isss', $user_id, $age_bind, $height_bind, $weight_bind);
            if ($up_stmt->execute()) {
                $health_message = 'Health metrics updated.';
            } else {
                $health_message_type = 'error';
                $health_message = 'Unable to update health metrics.';
            }
            $up_stmt->close();

            // Refresh in-memory view
            $hm_stmt = $conn->prepare("SELECT age_years, height_cm, weight_kg, updated_at FROM user_health_metrics WHERE user_id = ? LIMIT 1");
            $hm_stmt->bind_param('i', $profile_user_id);
            $hm_stmt->execute();
            $health_metrics = $hm_stmt->get_result()->fetch_assoc() ?: null;
            $hm_stmt->close();

            $height_cm_now = isset($health_metrics['height_cm']) ? (float)$health_metrics['height_cm'] : 0.0;
            $weight_kg_now = isset($health_metrics['weight_kg']) ? (float)$health_metrics['weight_kg'] : 0.0;
            $bmi_value = null;
            if ($height_cm_now > 0 && $weight_kg_now > 0) {
                $m = $height_cm_now / 100.0;
                $bmi_value = round($weight_kg_now / ($m * $m), 1);

                $bmi_status = __ss_bmi_status_who($bmi_value, $health_metrics['age_years'] ?? null);
            }
        }
    }
}
// Updated by Shuvo - END

// Handle profile update
$update_message = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_profile'])) {
    // Updated by Shuvo - START
    if (!$is_profile_owner) {
        $update_message = 'You can only edit your own profile.';
    } else {
    // Updated by Shuvo - END
    $bio = sanitize_input($_POST['bio'] ?? '');
    $country = sanitize_input($_POST['country'] ?? '');
    
    $update_stmt = $conn->prepare("UPDATE users SET bio = ?, country = ? WHERE user_id = ?");
    $update_stmt->bind_param("ssi", $bio, $country, $user_id);
    if ($update_stmt->execute()) {
        $update_message = "Profile updated successfully!";
        $user['bio'] = $bio;
        $user['country'] = $country;
    }
    $update_stmt->close();

    // Updated by Shuvo - START
    }
    // Updated by Shuvo - END
}

// Handle forum post delete (soft delete)
$forum_message = '';
$forum_message_type = 'success';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_forum_post'])) {
    // Updated by Shuvo - START
    if (!$is_profile_owner) {
        $forum_message_type = 'error';
        $forum_message = 'You can only manage your own posts.';
    } else {
    // Updated by Shuvo - END
    $post_id = (int)($_POST['post_id'] ?? 0);
    if ($post_id > 0) {
        $delete_stmt = $conn->prepare("UPDATE forum_posts SET status = 'deleted' WHERE post_id = ? AND user_id = ?");
        $delete_stmt->bind_param('ii', $post_id, $user_id);
        $delete_stmt->execute();
        $affected = $delete_stmt->affected_rows;
        $delete_stmt->close();

        if ($affected > 0) {
            $forum_message = 'Post deleted successfully.';
        } else {
            $forum_message_type = 'error';
            $forum_message = 'Unable to delete that post.';
        }
    } else {
        $forum_message_type = 'error';
        $forum_message = 'Invalid post.';
    }

    // Updated by Shuvo - START
    }
    // Updated by Shuvo - END
}

// Handle blog post delete (soft delete)
$blog_message = '';
$blog_message_type = 'success';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_blog_post'])) {
    // Updated by Shuvo - START
    if (!$is_profile_owner) {
        $blog_message_type = 'error';
        $blog_message = 'You can only manage your own blog posts.';
    } else {
    // Updated by Shuvo - END
    $blog_id = (int)($_POST['blog_id'] ?? 0);
    if ($blog_id > 0) {
        $delete_stmt = $conn->prepare("UPDATE blog_posts SET status = 'deleted' WHERE blog_id = ? AND user_id = ?");
        $delete_stmt->bind_param('ii', $blog_id, $user_id);
        $delete_stmt->execute();
        $affected = $delete_stmt->affected_rows;
        $delete_stmt->close();

        if ($affected > 0) {
            $blog_message = 'Blog post deleted successfully.';
        } else {
            $blog_message_type = 'error';
            $blog_message = 'Unable to delete that blog post.';
        }
    } else {
        $blog_message_type = 'error';
        $blog_message = 'Invalid blog post.';
    }

    // Updated by Shuvo - START
    }
    // Updated by Shuvo - END
}

// Fetch user's forum posts
$my_posts = [];
if ($is_profile_owner) {
    $my_posts_stmt = $conn->prepare("
    SELECT post_id, title, category, view_count, reply_count, created_at, status
    FROM forum_posts
    WHERE user_id = ? AND status <> 'deleted'
    ORDER BY created_at DESC
    LIMIT 50
");
$my_posts_stmt->bind_param('i', $user_id);
$my_posts_stmt->execute();
$my_posts_result = $my_posts_stmt->get_result();
$my_posts = $my_posts_result->fetch_all(MYSQLI_ASSOC);
$my_posts_stmt->close();
}

// Fetch user's blog posts
$my_blogs = [];
if ($is_profile_owner) {
    $my_blogs_stmt = $conn->prepare("
    SELECT blog_id, title, category, view_count, comment_count, created_at, status
    FROM blog_posts
    WHERE user_id = ? AND status <> 'deleted'
    ORDER BY created_at DESC
    LIMIT 50
");
$my_blogs_stmt->bind_param('i', $user_id);
$my_blogs_stmt->execute();
$my_blogs_result = $my_blogs_stmt->get_result();
$my_blogs = $my_blogs_result->fetch_all(MYSQLI_ASSOC);
$my_blogs_stmt->close();
}

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Profile | Safe Space</title>
    <link rel="stylesheet" href="../assets/css/styles.css">
        <link rel="stylesheet" href="includes/dashboard-layout.css">
    <style>
        .profile-container {
            max-width: 1000px;
            margin: 0 auto;
            padding: 2rem 1rem;
        }

        .profile-header {
            background: linear-gradient(135deg, var(--primary-color), var(--secondary-color));
            color: white;
            padding: 2rem;
            border-radius: var(--radius-lg);
            margin-bottom: 2rem;
            display: flex;
            gap: 2rem;
            align-items: center;
        }

        .profile-avatar {
            width: 120px;
            height: 120px;
            border-radius: 50%;
            background: rgba(255, 255, 255, 0.2);
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 3rem;
        }

        .profile-info h1 {
            font-size: 1.8rem;
            margin-bottom: 0.5rem;
        }

        /* Updated by Shuvo - START */
        .profile-name-row {
            display: flex;
            align-items: center;
            gap: 12px;
            flex-wrap: wrap;
        }

        .profile-role-badge {
            display: inline-flex;
            align-items: center;
            padding: 4px 12px;
            border-radius: 999px;
            background: rgba(255, 255, 255, 0.14);
            border: 1px solid rgba(255, 255, 255, 0.35);
            color: #ffffff;
            font-weight: 900;
            font-size: 0.86rem;
            letter-spacing: 0.2px;
        }

        .volunteer-verified {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            width: 34px;
            height: 34px;
            border-radius: 999px;
            background: rgba(255, 255, 255, 0.18);
            border: 1px solid rgba(255, 255, 255, 0.35);
            box-shadow:
                0 0 0 3px rgba(255, 255, 255, 0.12),
                0 0 18px rgba(255, 255, 255, 0.28);
            backdrop-filter: blur(6px);
        }

        .volunteer-verified svg {
            width: 18px;
            height: 18px;
            stroke: #ffffff;
        }
        /* Updated by Shuvo - END */

        .profile-card {
            background: var(--bg-card, #F8F9F7);
            padding: 2rem;
            border-radius: var(--radius-lg);
            margin-bottom: 2rem;
            box-shadow: var(--shadow-sm);
        }

        .profile-container {
            width: 100%;
            max-width: none;
            margin: 0;
        }

        /* Updated by Shuvo - START */
        .health-metrics-note {
            margin-top: 0.5rem;
            color: var(--text-secondary);
            font-size: 0.92rem;
            line-height: 1.5;
        }

        .health-grid {
            display: grid;
            grid-template-columns: repeat(4, minmax(0, 1fr));
            gap: 12px;
            margin-top: 1rem;
        }

        @media (max-width: 900px) {
            .health-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); }
        }

        .health-item {
            background: rgba(127, 175, 163, 0.08);
            border: 1px solid var(--border-soft, #D8E2DD);
            border-radius: 14px;
            padding: 14px;
        }

        .health-label {
            color: var(--text-secondary);
            font-weight: 800;
            font-size: 0.85rem;
            margin-bottom: 6px;
        }

        .health-value {
            color: var(--text-primary);
            font-weight: 900;
            font-size: 1.1rem;
        }

        .health-form {
            margin-top: 1rem;
            display: grid;
            grid-template-columns: repeat(3, minmax(0, 1fr));
            gap: 12px;
        }

        @media (max-width: 900px) {
            .health-form { grid-template-columns: 1fr; }
        }

        .health-inline {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 10px;
            flex-wrap: wrap;
        }
        /* Updated by Shuvo - END */

        .card-title {
            font-size: 1.3rem;
            font-weight: 700;
            color: var(--text-primary);
            margin-bottom: 1.5rem;
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .form-group {
            margin-bottom: 1rem;
        }

        .form-group label {
            display: block;
            font-weight: 600;
            margin-bottom: 0.5rem;
            color: var(--text-primary);
        }

        .form-group input,
        .form-group textarea {
            width: 100%;
            padding: 10px;
            border: 2px solid var(--light-gray);
            border-radius: var(--radius-sm);
            font-family: inherit;
        }

        .form-group textarea {
            resize: vertical;
            min-height: 100px;
        }

        .stat-row {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(180px, 1fr));
            gap: 1rem;
            margin-bottom: 1.5rem;
        }

        .stat-item {
            background: var(--light-bg);
            padding: 1rem;
            border-radius: var(--radius-sm);
            text-align: center;
        }

        .stat-value {
            font-size: 1.5rem;
            font-weight: 700;
            color: var(--primary-color);
        }

        .stat-label {
            font-size: 0.85rem;
            color: var(--text-secondary);
            margin-top: 0.25rem;
        }

        .badges-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(100px, 1fr));
            gap: 1rem;
        }

        .badge-item {
            text-align: center;
            padding: 1rem;
            background: var(--light-bg);
            border-radius: var(--radius-sm);
        }

        .badge-emoji {
            font-size: 2.5rem;
            margin-bottom: 0.5rem;
        }

        .badge-name {
            font-size: 0.85rem;
            font-weight: 600;
            color: var(--text-primary);
        }

        .success-alert {
            background: rgba(111, 207, 151, 0.15);
            color: #2d7a4d;
            padding: 1rem;
            border-radius: var(--radius-sm);
            border-left: 4px solid var(--success);
            margin-bottom: 1rem;
            display: none;
        }

        .success-alert.show {
            display: block;
        }

        .alert-error {
            background: rgba(239, 68, 68, 0.12);
            color: #b91c1c;
            border-left: 4px solid var(--error);
        }

        .my-posts-list {
            display: flex;
            flex-direction: column;
            gap: 12px;
        }

        .my-post-item {
            display: flex;
            justify-content: space-between;
            gap: 16px;
            align-items: flex-start;
            padding: 14px;
            border: 1px solid var(--border-soft, #D8E2DD);
            border-radius: var(--radius-md);
            background: var(--bg-card, #F8F9F7);
        }

        .my-post-title {
            font-weight: 800;
            color: var(--text-primary);
            text-decoration: none;
            display: inline-block;
            margin-bottom: 6px;
        }

        .my-post-title:hover {
            text-decoration: underline;
        }

        .my-post-meta {
            font-size: 0.85rem;
            color: var(--text-secondary);
            display: flex;
            gap: 10px;
            flex-wrap: wrap;
        }

        .my-post-actions {
            display: flex;
            gap: 10px;
            flex-shrink: 0;
        }

        .btn-sm {
            padding: 8px 12px;
            border-radius: 10px;
            font-size: 0.9rem;
            font-weight: 700;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            border: none;
            cursor: pointer;
        }

        .btn-danger {
            background: rgba(239, 68, 68, 0.12);
            color: #b91c1c;
        }

        .btn-danger:hover {
            background: rgba(239, 68, 68, 0.18);
        }

        @media (max-width: 768px) {
            .my-post-item {
                flex-direction: column;
            }
            .my-post-actions {
                width: 100%;
            }
            .my-post-actions a,
            .my-post-actions button {
                flex: 1;
            }
        }

        .cal-head { display:grid; grid-template-columns: repeat(7, 1fr); gap: 6px; font-weight: 900; color: rgba(12,27,51,0.62); font-size: 12px; margin-top: 8px; }
        .cal-grid { display:grid; grid-template-columns: repeat(7, 1fr); gap: 6px; margin-top: 8px; }
        .cal-cell { height: 44px; border-radius: 12px; border: 1px solid rgba(12,27,51,0.08); background: rgba(255,255,255,0.75); display:flex; align-items:center; justify-content:center; font-weight: 900; color: rgba(12,27,51,0.78); }
        .cal-cell.empty { opacity: 0.0; border-color: transparent; background: transparent; }
        .emoji { font-size: 20px; }
    </style>
</head>
<body>
    <div class="dashboard-wrapper">
        <?php include 'includes/sidebar.php'; ?>
        
        <main class="main-content">
            <div class="top-bar">
                <h2 style="margin: 0; font-size: 18px; color: var(--text-primary);"><svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2" style="display: inline-block; margin-right: 8px; vertical-align: middle;"><path d="M20 21v-2a4 4 0 00-4-4H8a4 4 0 00-4 4v2M12 3a4 4 0 100 8 4 4 0 000-8z"/></svg>My Profile</h2>
                <div class="top-bar-right">
                    <?php include 'includes/notification_dropdown.php'; ?>
                </div>
            </div>
            
            <div class="content-area">
    <div class="profile-container">
        <!-- Success Alert -->
        <div class="success-alert <?php echo !empty($update_message) ? 'show' : ''; ?>">
            <?php echo htmlspecialchars($update_message); ?>
        </div>

        <?php if (!empty($forum_message)): ?>
            <div class="success-alert show <?php echo $forum_message_type === 'error' ? 'alert-error' : ''; ?>">
                <?php echo htmlspecialchars($forum_message); ?>
            </div>
        <?php endif; ?>

        <?php if (!empty($blog_message)): ?>
            <div class="success-alert show <?php echo $blog_message_type === 'error' ? 'alert-error' : ''; ?>">
                <?php echo htmlspecialchars($blog_message); ?>
            </div>
        <?php endif; ?>

        <!-- Profile Header -->
        <div class="profile-header">
            <?php
                $__pp = !empty($user['profile_picture']) ? (string)$user['profile_picture'] : '';
                if ($__pp && !str_starts_with($__pp, 'http') && !str_starts_with($__pp, '../') && !str_starts_with($__pp, '/')) {
                    $__pp = '../' . $__pp;
                }
            ?>
            <?php if ($__pp): ?>
                <img src="<?php echo htmlspecialchars($__pp); ?>" alt="Profile" style="width:64px;height:64px;border-radius:50%;object-fit:cover;">
            <?php else: ?>
                <svg viewBox="0 0 24 24" width="64" height="64" fill="none" stroke="currentColor" stroke-width="2" class="profile-avatar"><path d="M20 21v-2a4 4 0 00-4-4H8a4 4 0 00-4 4v2M12 3a4 4 0 100 8 4 4 0 000-8z"/></svg>
            <?php endif; ?>
            <div class="profile-info">
                <!-- Updated by Shuvo - START -->
                <div class="profile-name-row">
                    <?php
                        // Start of updated code:
                        $profile_display_name = ss_signup_display_name($user['full_name'] ?? null, (int)$user_id, false);
                        // End of updated code.
                    ?>
                    <h1 style="margin: 0;"><?php echo htmlspecialchars($profile_display_name); ?></h1>
                    <?php if ($is_verified_volunteer): ?>
                        <span class="volunteer-verified" title="Verified Volunteer" aria-label="Verified Volunteer">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                <path d="M20 6L9 17l-5-5" />
                            </svg>
                        </span>
                    <?php endif; ?>
                </div>
                <!-- Updated by Shuvo - END -->
                <?php if (!$is_professional_user): ?>
                    <div style="margin-top: 6px;">
                        <span class="profile-role-badge"><?php echo $is_verified_volunteer ? 'Volunteer' : 'Community Member'; ?></span>
                    </div>
                <?php endif; ?>
                <?php if ($is_professional_user): ?>
                    <p style="opacity: 0.9; margin-bottom: 0.5rem; font-weight: 800;">
                        <?php echo htmlspecialchars(professional_authority_label($professional_profile['specialization'] ?? '', $professional_profile['verification_status'] ?? '')); ?>
                    </p>
                <?php endif; ?>
                <p style="opacity: 0.8; font-size: 0.95rem;">
                    Member since <?php echo date('M Y', strtotime($user['created_at'])); ?>
                </p>
                <?php if (!$is_profile_owner): ?>
                    <div style="margin-top: 10px; display: flex; gap: 10px; flex-wrap: wrap;">
                        <a href="inbox.php?start_with=<?php echo (int)$profile_user_id; ?>" style="display:inline-flex;align-items:center;gap:8px;padding:8px 18px;border-radius:10px;font-weight:800;font-size:14px;text-decoration:none;transition:transform 0.18s ease, background 0.18s ease, border-color 0.18s ease; border: 1px solid rgba(57, 255, 20, 0.28); background: linear-gradient(135deg, rgba(57, 255, 20, 0.18), rgba(57, 255, 20, 0.06)); color: var(--text-primary); box-shadow: var(--shadow-sm), var(--shadow-glow);">
                            <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/></svg>
                            Send Message
                        </a>
                    </div>
                <?php endif; ?>
            </div>
        </div>

        <!-- Stats Section -->
        <div class="profile-card">
            <div class="card-title"><svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" style="display: inline-block; margin-right: 8px; vertical-align: middle;"><line x1="12" y1="2" x2="12" y2="22"/><polyline points="4 7 12 2 20 7"/><polyline points="4 17 12 22 20 17"/><line x1="2" y1="12" x2="22" y2="12"/></svg><?php echo $is_professional_user ? 'Professional Summary' : 'Your Statistics'; ?></div>
            <div class="stat-row">
                <?php if ($is_professional_user): ?>
                    <div class="stat-item">
                        <div class="stat-value"><?php echo htmlspecialchars(($professional_profile['verification_status'] ?? '') === 'verified' ? 'Verified' : 'Not Verified'); ?></div>
                        <div class="stat-label">Verification</div>
                    </div>
                    <div class="stat-item">
                        <div class="stat-value"><?php echo htmlspecialchars($professional_profile['specialization'] ?? ''); ?></div>
                        <div class="stat-label">Specialization</div>
                    </div>
                    <div class="stat-item">
                        <div class="stat-value"><?php echo (int)$professional_forum_replies; ?></div>
                        <div class="stat-label">Forum Replies</div>
                    </div>
                    <div class="stat-item">
                        <div class="stat-value"><?php echo (int)$professional_blog_drafts; ?></div>
                        <div class="stat-label">Draft Blogs</div>
                    </div>
                <?php else: ?>
                    <div class="stat-item">
                        <div class="stat-value"><?php echo $points_data['total_points'] ?? 0; ?></div>
                        <div class="stat-label">Total Points</div>
                    </div>
                    <div class="stat-item">
                        <div class="stat-value"><?php echo htmlspecialchars((string)($points_data['tier_level'] ?? 'Bronze')); ?></div>
                        <div class="stat-label">Tier</div>
                    </div>
                    <div class="stat-item">
                        <div class="stat-value"><?php echo count($badges); ?></div>
                        <div class="stat-label">Badges</div>
                    </div>
                <?php endif; ?>
            </div>
        </div>

        <?php if ($is_professional_user && $professional_profile): ?>
            <div class="profile-card">
                <div class="card-title">Professional Profile</div>
                <div style="display:grid; grid-template-columns: 180px 1fr; gap: 10px; margin-top: 10px;">
                    <div style="color: var(--text-secondary); font-weight: 900;">Bio</div>
                    <div style="white-space: pre-wrap; line-height: 1.6;"><?php echo htmlspecialchars((string)($professional_profile['bio'] ?? '')); ?></div>

                    <div style="color: var(--text-secondary); font-weight: 900;">Fee</div>
                    <div><?php echo htmlspecialchars(number_format((float)($professional_profile['consultation_fee'] ?? 0), 2)); ?></div>

                    <div style="color: var(--text-secondary); font-weight: 900;">Works with kids</div>
                    <div><?php echo ((int)($professional_profile['works_with_kids'] ?? 0) === 1) ? 'Yes' : 'No'; ?></div>

                    <div style="color: var(--text-secondary); font-weight: 900;">Experience</div>
                    <div><?php echo (int)($professional_profile['years_of_experience'] ?? 0); ?> years</div>

                    <div style="color: var(--text-secondary); font-weight: 900;">Degree</div>
                    <div>
                        <?php echo htmlspecialchars((string)($professional_profile['degree'] ?? '')); ?>
                        <?php if (!empty($professional_profile['degree_type'])): ?> • <?php echo htmlspecialchars((string)$professional_profile['degree_type']); ?><?php endif; ?>
                    </div>

                    <div style="color: var(--text-secondary); font-weight: 900;">Education</div>
                    <div>
                        <?php echo htmlspecialchars((string)($professional_profile['education_institution'] ?? '')); ?>
                        <?php if (!empty($professional_profile['graduation_year'])): ?> • <?php echo (int)$professional_profile['graduation_year']; ?><?php endif; ?>
                    </div>

                    <div style="color: var(--text-secondary); font-weight: 900;">Languages</div>
                    <div><?php echo htmlspecialchars((string)($professional_profile['languages'] ?? '')); ?></div>

                    <div style="color: var(--text-secondary); font-weight: 900;">Approaches</div>
                    <div style="white-space: pre-wrap; line-height: 1.6;"><?php echo htmlspecialchars((string)($professional_profile['therapy_approaches'] ?? '')); ?></div>

                    <div style="color: var(--text-secondary); font-weight: 900;">License</div>
                    <div>
                        <?php echo htmlspecialchars((string)($professional_profile['license_number'] ?? '')); ?>
                        <?php if (!empty($professional_profile['license_state'])): ?> • <?php echo htmlspecialchars((string)$professional_profile['license_state']); ?><?php endif; ?>
                        <?php if (!empty($professional_profile['license_country'])): ?> • <?php echo htmlspecialchars((string)$professional_profile['license_country']); ?><?php endif; ?>
                    </div>

                    <div style="color: var(--text-secondary); font-weight: 900;">Availability</div>
                    <div style="white-space: pre-wrap; line-height: 1.6;"><?php echo htmlspecialchars((string)($professional_profile['availability_schedule'] ?? '')); ?></div>
                </div>
            </div>
        <?php endif; ?>

        <?php if ($session_context): ?>
            <div class="profile-card">
                <div class="card-title">Session Intake (Professional View)</div>
                <div style="display:grid; grid-template-columns: 180px 1fr; gap: 10px; margin-top: 10px;">
                    <div style="color: var(--text-secondary); font-weight: 900;">Status</div>
                    <div><strong><?php echo htmlspecialchars((string)($session_context['status'] ?? 'requested')); ?></strong> • Risk: <?php echo htmlspecialchars((string)($session_context['risk_level'] ?? 'low')); ?></div>

                    <div style="color: var(--text-secondary); font-weight: 900;">Concern</div>
                    <div><?php echo htmlspecialchars((string)($session_context['primary_concern'] ?? '')); ?></div>

                    <div style="color: var(--text-secondary); font-weight: 900;">Preferred</div>
                    <div><?php echo htmlspecialchars((string)($session_context['preferred_session_type'] ?? 'video')); ?> • <?php echo (int)($session_context['preferred_duration_minutes'] ?? 50); ?> min</div>

                    <div style="color: var(--text-secondary); font-weight: 900;">Availability</div>
                    <div><?php echo htmlspecialchars((string)($session_context['preferred_days'] ?? '')); ?> <?php if (!empty($session_context['preferred_time_of_day'])): ?> • <?php echo htmlspecialchars((string)$session_context['preferred_time_of_day']); ?><?php endif; ?></div>

                    <div style="color: var(--text-secondary); font-weight: 900;">Contact</div>
                    <div><?php echo htmlspecialchars((string)($session_context['contact_preference'] ?? 'in_app')); ?></div>
                </div>

                <?php if (!empty($session_context['intake_problem'])): ?>
                    <div style="margin-top: 14px;">
                        <div style="color: var(--text-secondary); font-weight: 900; margin-bottom: 6px;">What is happening?</div>
                        <div style="white-space: pre-wrap; line-height: 1.6;"><?php echo htmlspecialchars((string)$session_context['intake_problem']); ?></div>
                    </div>
                <?php endif; ?>
                <?php if (!empty($session_context['intake_goals'])): ?>
                    <div style="margin-top: 14px;">
                        <div style="color: var(--text-secondary); font-weight: 900; margin-bottom: 6px;">Goals</div>
                        <div style="white-space: pre-wrap; line-height: 1.6;"><?php echo htmlspecialchars((string)$session_context['intake_goals']); ?></div>
                    </div>
                <?php endif; ?>
                <?php if (!empty($session_context['intake_symptoms'])): ?>
                    <div style="margin-top: 14px;">
                        <div style="color: var(--text-secondary); font-weight: 900; margin-bottom: 6px;">Symptoms / patterns</div>
                        <div style="white-space: pre-wrap; line-height: 1.6;"><?php echo htmlspecialchars((string)$session_context['intake_symptoms']); ?></div>
                    </div>
                <?php endif; ?>
                <?php if (!empty($session_context['intake_context'])): ?>
                    <div style="margin-top: 14px;">
                        <div style="color: var(--text-secondary); font-weight: 900; margin-bottom: 6px;">Context</div>
                        <div style="white-space: pre-wrap; line-height: 1.6;"><?php echo htmlspecialchars((string)$session_context['intake_context']); ?></div>
                    </div>
                <?php endif; ?>
                <?php if (!empty($session_context['client_notes'])): ?>
                    <div style="margin-top: 14px;">
                        <div style="color: var(--text-secondary); font-weight: 900; margin-bottom: 6px;">Extra notes</div>
                        <div style="white-space: pre-wrap; line-height: 1.6;"><?php echo htmlspecialchars((string)$session_context['client_notes']); ?></div>
                    </div>
                <?php endif; ?>

                <div style="display:flex; gap: 10px; flex-wrap: wrap; margin-top: 16px;">
                    <?php if (($session_context['status'] ?? 'requested') === 'requested'): ?>
                        <form method="POST" action="professionals.php" style="margin:0;">
                            <input type="hidden" name="session_id" value="<?php echo (int)$session_context_id; ?>">
                            <input type="hidden" name="session_action" value="accept">
                            <button type="submit" class="btn btn-primary btn-small">Accept</button>
                        </form>
                        <form method="POST" action="professionals.php" style="margin:0;">
                            <input type="hidden" name="session_id" value="<?php echo (int)$session_context_id; ?>">
                            <input type="hidden" name="session_action" value="decline">
                            <button type="submit" class="btn btn-secondary btn-small">Decline</button>
                        </form>
                    <?php endif; ?>
                </div>

                <form method="POST" action="professionals.php" style="margin-top: 14px;">
                    <input type="hidden" name="session_id" value="<?php echo (int)$session_context_id; ?>">
                    <input type="hidden" name="session_action" value="update_notes">
                    <div style="display:grid; grid-template-columns: 1fr 1fr; gap: 10px;">
                        <div>
                            <label style="display:block; font-weight: 900; color: var(--text-secondary); margin-bottom: 6px;">Risk assessment</label>
                            <select name="risk_assessment" class="form-input" style="width:100%;">
                                <?php $ra = (string)($session_context['risk_assessment'] ?? 'low'); ?>
                                <option value="low" <?php echo $ra==='low'?'selected':''; ?>>Low</option>
                                <option value="medium" <?php echo $ra==='medium'?'selected':''; ?>>Medium</option>
                                <option value="high" <?php echo $ra==='high'?'selected':''; ?>>High</option>
                                <option value="critical" <?php echo $ra==='critical'?'selected':''; ?>>Critical</option>
                            </select>
                        </div>
                        <div>
                            <label style="display:block; font-weight: 900; color: var(--text-secondary); margin-bottom: 6px;">Schedule (optional)</label>
                            <input type="datetime-local" name="scheduled_at" class="form-input" style="width:100%;" value="<?php echo !empty($session_context['scheduled_at']) ? date('Y-m-d\TH:i', strtotime((string)$session_context['scheduled_at'])) : ''; ?>">
                        </div>
                    </div>
                    <div style="margin-top: 10px;">
                        <label style="display:block; font-weight: 900; color: var(--text-secondary); margin-bottom: 6px;">Private notes</label>
                        <textarea name="private_notes" class="form-input" style="width:100%; min-height: 110px;"><?php echo htmlspecialchars((string)($session_context['private_notes'] ?? '')); ?></textarea>
                    </div>
                    <label style="display:flex; gap: 10px; align-items:center; margin-top: 10px; font-weight: 800;">
                        <input type="checkbox" name="follow_up_required" value="1" <?php echo ((int)($session_context['follow_up_required'] ?? 0) === 1) ? 'checked' : ''; ?>> Follow-up required
                    </label>
                    <button type="submit" class="btn btn-secondary btn-small" style="margin-top: 10px;">Save Notes</button>
                </form>
            </div>
        <?php endif; ?>

        <?php if ($show_mood_calendar): ?>
            <div class="profile-card">
                <div class="card-title">Mood Calendar</div>
                <?php
                    $first_day_ts = strtotime(sprintf('%04d-%02d-01', $calendar_year, $calendar_month));
                    $days_in_month = (int)date('t', $first_day_ts);
                    $first_weekday = (int)date('N', $first_day_ts);
                    $weekdays = ['Mon','Tue','Wed','Thu','Fri','Sat','Sun'];
                ?>
                <div class="cal-head">
                    <?php foreach ($weekdays as $wd): ?><div><?php echo $wd; ?></div><?php endforeach; ?>
                </div>
                <div class="cal-grid" aria-label="Mood calendar">
                    <?php
                        for ($i = 1; $i < $first_weekday; $i++) {
                            echo '<div class="cal-cell empty" aria-hidden="true"></div>';
                        }
                        for ($day = 1; $day <= $days_in_month; $day++) {
                            $emoji = $month_moods[$day] ?? '';
                            echo '<div class="cal-cell">';
                            if ($emoji !== '') {
                                echo '<span class="emoji">' . htmlspecialchars($emoji) . '</span>';
                            } else {
                                echo (int)$day;
                            }
                            echo '</div>';
                        }
                    ?>
                </div>
            </div>
        <?php endif; ?>

        <!-- Updated by Shuvo - START -->
        <!-- Health Metrics Section (Informational / Calculated Data) -->
        <?php if ($has_health_metrics_table): ?>
        <div class="profile-card" id="healthMetricsCard">
            <div class="health-inline">
                <div class="card-title" style="margin-bottom: 0;"><svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" style="display: inline-block; margin-right: 8px; vertical-align: middle;"><path d="M12 21s-8-4.5-8-11a5 5 0 0 1 9-3 5 5 0 0 1 9 3c0 6.5-8 11-8 11z"/></svg>Health Metrics</div>
                <div style="color: var(--text-secondary); font-weight: 800;">Informational / Calculated Data</div>
            </div>

            <?php if (!empty($health_message)): ?>
                <div class="alert <?php echo $health_message_type === 'error' ? 'error' : 'success'; ?>" style="margin-top: 1rem;">
                    <?php echo htmlspecialchars($health_message); ?>
                </div>
            <?php endif; ?>

            <?php
                $age_disp = $health_metrics['age_years'] ?? null;
                $height_disp = $health_metrics['height_cm'] ?? null;
                $weight_disp = $health_metrics['weight_kg'] ?? null;
                $gender_disp = $user['gender'] ?? null;
            ?>
            <div class="health-grid">
                <div class="health-item">
                    <div class="health-label">Age</div>
                    <div class="health-value"><?php echo $age_disp ? (int)$age_disp . ' yrs' : '—'; ?></div>
                </div>
                <div class="health-item">
                    <div class="health-label">Height</div>
                    <div class="health-value"><?php echo $height_disp ? htmlspecialchars((string)$height_disp) . ' cm' : '—'; ?></div>
                </div>
                <div class="health-item">
                    <div class="health-label">Weight</div>
                    <div class="health-value"><?php echo $weight_disp ? htmlspecialchars((string)$weight_disp) . ' kg' : '—'; ?></div>
                </div>
                <div class="health-item">
                    <div class="health-label">BMI</div>
                    <div class="health-value" style="display: flex; gap: 10px; align-items: baseline; flex-wrap: wrap;">
                        <span id="bmiValueDisplay"><?php echo $bmi_value !== null ? 'Calculated BMI: ' . htmlspecialchars((string)$bmi_value) : 'Calculated BMI: —'; ?></span>
                        <span style="color: var(--text-secondary);">•</span>
                        <span id="bmiStatusDisplay"><?php echo $bmi_status !== null ? htmlspecialchars((string)$bmi_status) : '—'; ?></span>
                    </div>
                </div>
            </div>

            <div class="health-metrics-note" style="margin-top: 0.75rem;">
                Gender (read-only): <strong><?php echo $gender_disp ? htmlspecialchars(str_replace('_', ' ', (string)$gender_disp)) : '—'; ?></strong>
            </div>

            <?php if ($is_profile_owner): ?>
                <form method="POST" action="" style="margin-top: 1rem;">
                    <div class="health-form">
                        <div class="form-group" style="margin: 0;">
                            <label>Age (optional)</label>
                            <input type="number" name="health_age" id="healthAge" min="1" max="120" value="<?php echo htmlspecialchars((string)($health_metrics['age_years'] ?? '')); ?>" placeholder="e.g., 24">
                        </div>
                        <div class="form-group" style="margin: 0;">
                            <label>Height (cm)</label>
                            <input type="number" name="health_height_cm" id="healthHeight" step="0.1" min="30" max="250" value="<?php echo htmlspecialchars((string)($health_metrics['height_cm'] ?? '')); ?>" placeholder="e.g., 170">
                        </div>
                        <div class="form-group" style="margin: 0;">
                            <label>Weight (kg)</label>
                            <input type="number" name="health_weight_kg" id="healthWeight" step="0.1" min="2" max="500" value="<?php echo htmlspecialchars((string)($health_metrics['weight_kg'] ?? '')); ?>" placeholder="e.g., 65">
                        </div>
                    </div>
                    <button type="submit" name="update_health_metrics" class="btn btn-primary" style="width: 100%; margin-top: 12px;">
                        Save Health Metrics
                    </button>
                </form>
            <?php else: ?>
                <div class="health-metrics-note" style="margin-top: 1rem;">
                    Only the profile owner can add or edit health information.
                </div>
            <?php endif; ?>
        </div>
        <?php endif; ?>
        <!-- Updated by Shuvo - END -->

        <!-- Edit Profile -->
        <?php if ($is_profile_owner): ?>
        <div class="profile-card">
            <div class="card-title"><svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" style="display: inline-block; margin-right: 8px; vertical-align: middle;"><path d="M17 3a2.828 2.828 0 1 1 4 4L7.5 20.5 2 22l1.5-5.5L17 3z"/></svg>Edit Profile</div>
            <form method="POST" action="">
                <div class="form-group">
                    <!-- Start of updated code: -->
                    <label>Name</label>
                    <input type="text" value="<?php echo htmlspecialchars(ss_signup_display_name((string)($user['full_name'] ?? ''), (int)$user_id, false)); ?>" disabled>
                    <!-- End of updated code. -->
                </div>

                <div class="form-group">
                    <label>Email</label>
                    <input type="email" value="<?php echo htmlspecialchars($user['email']); ?>" disabled>
                </div>

                <div class="form-group">
                    <label>Bio</label>
                    <textarea name="bio" placeholder="Tell us about yourself...">
<?php echo htmlspecialchars($user['bio'] ?? ''); ?></textarea>
                </div>

                <div class="form-group">
                    <label>Country</label>
                    <input type="text" name="country" value="<?php echo htmlspecialchars($user['country'] ?? ''); ?>" 
                           placeholder="Where are you from?">
                </div>

                <button type="submit" name="update_profile" class="btn btn-primary" style="width: 100%;">
                    Save Changes
                </button>
            </form>
        </div>
        <?php endif; ?>

        <!-- Badges Section -->
        <?php if ($is_profile_owner && !$is_professional_user && count($badges) > 0): ?>
        <div class="profile-card">
            <div class="card-title"><svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" style="display: inline-block; margin-right: 8px; vertical-align: middle;"><path d="M6 9c0-1 .895-2 2-2h8c1.105 0 2 .895 2 2v8c0 1.105-.895 2-2 2H8c-1.105 0-2-.895-2-2V9z"/><path d="M9 5c0-.552.448-1 1-1h4c.552 0 1 .448 1 1"/><path d="M12 14v-3M10 11h4"/></svg>Your Badges</div>
            <div class="badges-grid">
                <?php foreach ($badges as $badge): ?>
                    <div class="badge-item" title="<?php echo htmlspecialchars($badge['badge_description']); ?>">
                        <div class="badge-emoji">
                            <svg class="icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" style="width: 32px; height: 32px;"><circle cx="12" cy="8" r="6"/><path d="M15.477 12.89 17 22l-5-3-5 3 1.523-9.11"/></svg>
                        </div>
                        <div class="badge-name"><?php echo htmlspecialchars($badge['badge_name']); ?></div>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>
        <?php endif; ?>

        <!-- My Forum Posts -->
        <?php if ($is_profile_owner): ?>
        <div class="profile-card">
            <div class="card-title"><svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" style="display: inline-block; margin-right: 8px; vertical-align: middle;"><path d="M21 15a2 2 0 01-2 2H7l-4 4V5a2 2 0 012-2h14a2 2 0 012 2z"/><path d="M8 10h8"/><path d="M8 14h5"/></svg>My Forum Posts</div>

            <?php if (count($my_posts) === 0): ?>
                <p style="color: var(--text-secondary); margin: 0;">You haven’t posted in the forum yet.</p>
                <div style="margin-top: 12px;">
                    <a href="forum.php" class="btn btn-primary">Go to Forum</a>
                </div>
            <?php else: ?>
                <div class="my-posts-list">
                    <?php foreach ($my_posts as $post): ?>
                        <div class="my-post-item">
                            <div>
                                <a class="my-post-title" href="forum_view.php?post_id=<?php echo (int)$post['post_id']; ?>">
                                    <?php echo htmlspecialchars($post['title']); ?>
                                </a>
                                <div class="my-post-meta">
                                    <span><svg class="icon icon--sm" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20.59 13.41 11 3H4v7l9.59 9.59a2 2 0 0 0 2.82 0l4.18-4.18a2 2 0 0 0 0-2.82z"/><circle cx="7.5" cy="7.5" r="1.5"/></svg> <?php echo htmlspecialchars($post['category']); ?></span>
                                    <span><svg class="icon icon--sm" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="4" width="18" height="18" rx="2" ry="2"/><path d="M16 2v4"/><path d="M8 2v4"/><path d="M3 10h18"/></svg> <?php echo date('M j, Y', strtotime($post['created_at'])); ?></span>
                                    <span><svg class="icon icon--sm" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg> <?php echo (int)$post['view_count']; ?></span>
                                    <span><svg class="icon icon--sm" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 11.5a8.38 8.38 0 0 1-.9 3.8 8.5 8.5 0 0 1-7.6 4.7 8.38 8.38 0 0 1-3.8-.9L3 21l1.9-5.7a8.38 8.38 0 0 1-.9-3.8 8.5 8.5 0 0 1 4.7-7.6 8.38 8.38 0 0 1 3.8-.9h.5a8.48 8.48 0 0 1 8 8v.5z"/></svg> <?php echo (int)$post['reply_count']; ?></span>
                                </div>
                            </div>
                            <div class="my-post-actions">
                                <a class="btn btn-secondary btn-sm" href="forum_edit.php?post_id=<?php echo (int)$post['post_id']; ?>">Edit</a>
                                <form method="POST" action="" onsubmit="return confirm('Delete this post? This will remove it from the forum.');" style="margin: 0;">
                                    <input type="hidden" name="post_id" value="<?php echo (int)$post['post_id']; ?>">
                                    <button type="submit" name="delete_forum_post" class="btn-sm btn-danger">Delete</button>
                                </form>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>

                <div style="margin-top: 14px; color: var(--text-secondary); font-size: 0.9rem;">
                    Showing your latest 50 posts.
                </div>
            <?php endif; ?>
        </div>

        <!-- My Blog Posts -->

        <div class="profile-card">
            <div class="card-title"><svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" style="display: inline-block; margin-right: 8px; vertical-align: middle;"><rect x="3" y="4" width="18" height="18" rx="2" ry="2"/><path d="M7 8h10"/><path d="M7 12h10"/><path d="M7 16h6"/></svg>My Blog Posts</div>

            <?php if (count($my_blogs) === 0): ?>
                <p style="color: var(--text-secondary); margin: 0;">You haven’t written any blog posts yet.</p>
                <div style="margin-top: 12px;">
                    <a href="blogs.php" class="btn btn-primary">Go to Blog</a>
                </div>
            <?php else: ?>
                <div class="my-posts-list">
                    <?php foreach ($my_blogs as $blog): ?>
                        <div class="my-post-item">
                            <div>
                                <a class="my-post-title" href="blog_view.php?blog_id=<?php echo (int)$blog['blog_id']; ?>">
                                    <?php echo htmlspecialchars($blog['title']); ?>
                                </a>
                                <div class="my-post-meta">
                                    <span><svg class="icon icon--sm" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20.59 13.41 11 3H4v7l9.59 9.59a2 2 0 0 0 2.82 0l4.18-4.18a2 2 0 0 0 0-2.82z"/><circle cx="7.5" cy="7.5" r="1.5"/></svg> <?php echo htmlspecialchars($blog['category']); ?></span>
                                    <span><svg class="icon icon--sm" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="4" width="18" height="18" rx="2" ry="2"/><path d="M16 2v4"/><path d="M8 2v4"/><path d="M3 10h18"/></svg> <?php echo date('M j, Y', strtotime($blog['created_at'])); ?></span>
                                    <span><svg class="icon icon--sm" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg> <?php echo (int)$blog['view_count']; ?></span>
                                    <span><svg class="icon icon--sm" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 11.5a8.38 8.38 0 0 1-.9 3.8 8.5 8.5 0 0 1-7.6 4.7 8.38 8.38 0 0 1-3.8-.9L3 21l1.9-5.7a8.38 8.38 0 0 1-.9-3.8 8.5 8.5 0 0 1 4.7-7.6 8.38 8.38 0 0 1 3.8-.9h.5a8.48 8.48 0 0 1 8 8v.5z"/></svg> <?php echo (int)$blog['comment_count']; ?></span>
                                </div>
                            </div>
                            <div class="my-post-actions">
                                <a class="btn btn-secondary btn-sm" href="blog_edit.php?blog_id=<?php echo (int)$blog['blog_id']; ?>">Edit</a>
                                <form method="POST" action="" onsubmit="return confirm('Delete this blog post? This will remove it from the blog page.');" style="margin: 0;">
                                    <input type="hidden" name="blog_id" value="<?php echo (int)$blog['blog_id']; ?>">
                                    <button type="submit" name="delete_blog_post" class="btn-sm btn-danger">Delete</button>
                                </form>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>

                <div style="margin-top: 14px; color: var(--text-secondary); font-size: 0.9rem;">
                    Showing your latest 50 blog posts.
                </div>
            <?php endif; ?>
        </div>
        <?php endif; ?>

        <!-- Navigation -->
        <div style="display: flex; gap: 1rem; margin-top: 2rem; flex-wrap: wrap;">
            <a href="index.php" class="btn btn-primary">Back to Dashboard</a>
            <a href="mood_tracker.php" class="btn btn-secondary">Mood Tracker</a>
            <a href="../dashboard/logout.php" class="btn btn-secondary">Logout</a>
        </div>
    </div>

    <script>
        setTimeout(() => {
            document.querySelector('.success-alert.show')?.classList.remove('show');
        }, 3000);

        // Updated by Shuvo - START
        // Live BMI status calculation for the owner form (informational only)
        (function initHealthMetricsBmi() {
            const heightEl = document.getElementById('healthHeight');
            const weightEl = document.getElementById('healthWeight');
            const ageEl = document.getElementById('healthAge');
            const bmiValueEl = document.getElementById('bmiValueDisplay');
            const bmiStatusEl = document.getElementById('bmiStatusDisplay');
            if (!heightEl || !weightEl || !bmiValueEl || !bmiStatusEl) return;

            function bmiStatusWho(bmi, age) {
                const ageNum = Number.isFinite(age) ? age : null;
                // WHO adult BMI categories (under-18 requires BMI-for-age)
                if (ageNum !== null && ageNum < 18) return null;
                if (bmi < 18.5) return 'Underweight';
                if (bmi < 25) return 'Normal';
                if (bmi < 30) return 'Overweight';
                return 'Obese';
            }

            function computeAndRender() {
                const h = parseFloat(heightEl.value);
                const w = parseFloat(weightEl.value);
                if (!Number.isFinite(h) || !Number.isFinite(w) || h <= 0 || w <= 0) {
                    bmiValueEl.textContent = 'Calculated BMI: —';
                    bmiStatusEl.textContent = '—';
                    return;
                }
                const a = ageEl ? parseInt(ageEl.value, 10) : NaN;
                const m = h / 100;
                const bmi = w / (m * m);
                const status = bmiStatusWho(bmi, Number.isFinite(a) ? a : null);
                const bmiRounded = Math.round(bmi * 10) / 10;
                bmiValueEl.textContent = 'Calculated BMI: ' + String(bmiRounded);
                bmiStatusEl.textContent = status ? status : '—';
            }

            heightEl.addEventListener('input', computeAndRender);
            weightEl.addEventListener('input', computeAndRender);
            ageEl?.addEventListener('input', computeAndRender);
            computeAndRender();
        })();
        // Updated by Shuvo - END
    </script>
    </div><!-- End profile-container -->
            </div><!-- End content-area -->
        </main><!-- End main-content -->
    </div><!-- End dashboard-wrapper -->
</body>
</html>
