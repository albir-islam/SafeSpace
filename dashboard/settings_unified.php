<?php
/**
 * Unified Settings Page — merges profile_settings.php + settings.php
 * Profile photo/cover upload, bio, country, anonymous toggle (hidden for professionals),
 * password change, account info, danger zone.
 */
require_once '../config/config.php';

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

$has_cover_photo_col = false;
$col_res = $conn->query("SHOW COLUMNS FROM users LIKE 'cover_photo'");
if ($col_res && $col_res->num_rows > 0) {
    $has_cover_photo_col = true;
}

$select_fields = "user_id, full_name, username, user_type, bio, country, is_anonymous, profile_picture, password_hash, email";
if ($has_cover_photo_col) {
    $select_fields .= ", cover_photo";
}

$user_stmt = $conn->prepare("SELECT $select_fields FROM users WHERE user_id = ?");
if (!$user_stmt) {
    $detail = $conn->error;
    if (APP_DEBUG) {
        die('Database Error: ' . $detail);
    }
    die('Database Error. Please contact support.');
}
$user_stmt->bind_param("i", $user_id);
$user_stmt->execute();
$user = $user_stmt->get_result()->fetch_assoc();
$user_stmt->close();

// If the users table doesn't have cover_photo, try loading it from profile_media (if present).
if (!$has_cover_photo_col) {
    $cover_path = null;
    $tbl_res = $conn->query("SHOW TABLES LIKE 'profile_media'");
    $has_profile_media_table = ($tbl_res && $tbl_res->num_rows > 0);
    if ($has_profile_media_table) {
        $cover_stmt = $conn->prepare("SELECT file_path FROM profile_media WHERE user_id = ? AND media_type = 'cover_photo' LIMIT 1");
        if ($cover_stmt) {
            $cover_stmt->bind_param('i', $user_id);
            $cover_stmt->execute();
            $row = $cover_stmt->get_result()->fetch_assoc();
            $cover_stmt->close();
            if (!empty($row['file_path'])) {
                $cover_path = $row['file_path'];
            }
        }
    }

    // Normalize shape so the rest of the template can keep using $user['cover_photo'].
    $user['cover_photo'] = $cover_path;
}

if (!$user) {
    redirect('index.php');
}

$is_professional_user = (($user['user_type'] ?? '') === 'professional');

// Check if user is an approved volunteer
$is_volunteer_user = false;
if (!$is_professional_user) {
    // First check: is user_type exactly 'volunteer'?
    if ((($user['user_type'] ?? '') === 'volunteer')) {
        $is_volunteer_user = true;
    }
    // Second check: if not, check volunteer permissions function as fallback
    elseif (function_exists('user_has_volunteer_permission')) {
        $is_volunteer_user = user_has_volunteer_permission($user_id);
    }
}

$message = '';
$error = '';

function ss_strim(?string $v): string { return trim((string)($v ?? '')); }

// Handle profile update
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_profile'])) {
    $bio = ss_strim($_POST['bio'] ?? '');
    $country = ss_strim($_POST['country'] ?? '');
    // Professionals cannot be anonymous
    $is_anonymous = ($is_professional_user) ? 0 : (isset($_POST['is_anonymous']) ? 1 : 0);

    if (mb_strlen($bio) > 500) {
        $error = 'Bio must be 500 characters or less.';
    } elseif (mb_strlen($country) > 60) {
        $error = 'Country must be 60 characters or less.';
    } else {
        $update_stmt = $conn->prepare("UPDATE users SET bio = ?, country = ?, is_anonymous = ? WHERE user_id = ?");
        $update_stmt->bind_param("ssii", $bio, $country, $is_anonymous, $user_id);
        if ($update_stmt->execute()) {
            $message = 'Profile updated successfully.';
            $user['bio'] = $bio;
            $user['country'] = $country;
            $user['is_anonymous'] = $is_anonymous;
        } else {
            $error = 'Could not update profile. Please try again.';
        }
        $update_stmt->close();
    }
}

// Handle password change
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['change_password'])) {
    $current_pass = $_POST['current_password'] ?? '';
    $new_pass = $_POST['new_password'] ?? '';
    $confirm_pass = $_POST['confirm_password'] ?? '';

    if (!verify_password($current_pass, (string)($user['password_hash'] ?? ''))) {
        $error = 'Current password is incorrect.';
    } elseif (empty($new_pass) || strlen($new_pass) < 8) {
        $error = 'New password must be at least 8 characters.';
    } elseif ($new_pass !== $confirm_pass) {
        $error = 'Passwords do not match.';
    } else {
        $hashed_pass = hash_password($new_pass);
        $update_stmt = $conn->prepare("UPDATE users SET password_hash = ? WHERE user_id = ?");
        $update_stmt->bind_param("si", $hashed_pass, $user_id);
        if ($update_stmt->execute()) {
            $message = 'Password changed successfully.';
        } else {
            $error = 'Could not change password. Please try again.';
        }
        $update_stmt->close();
    }
}

$display_name = ss_signup_display_name($user['full_name'] ?? null, (int)$user_id, false);
$initial = strtoupper(mb_substr($display_name, 0, 1));

$profile_pic_url = '';
if (!empty($user['profile_picture'])) {
    $profile_pic_url = (strpos($user['profile_picture'], 'http') === 0) ? $user['profile_picture'] : '../' . $user['profile_picture'];
}
$cover_url = '';
if (!empty($user['cover_photo'])) {
    $cover_url = (strpos($user['cover_photo'], 'http') === 0) ? $user['cover_photo'] : '../' . $user['cover_photo'];
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Settings | Safe Space</title>
    <link rel="stylesheet" href="../assets/css/styles.css">
    <link rel="stylesheet" href="includes/dashboard-layout.css">
    <style>
        .ss-settings-wrap {
            max-width: 860px;
            margin: 0 auto;
        }

        /* Cover + Avatar header */
        .ss-profile-header {
            border: 1px solid var(--border-soft);
            border-radius: 16px;
            overflow: hidden;
            background: var(--bg-card);
            margin-bottom: 20px;
            position: relative;
        }

        .ss-cover-area {
            height: 140px;
            background:
                radial-gradient(900px 220px at 30% 10%, rgba(57, 255, 20, 0.10), transparent 60%),
                linear-gradient(135deg, rgba(8, 19, 15, 0.96), rgba(7, 17, 13, 0.98));
            position: relative;
            background-size: cover;
            background-position: center;
            cursor: pointer;
        }

        .ss-cover-area:hover .ss-cover-overlay {
            opacity: 1;
        }

        .ss-cover-overlay {
            position: absolute;
            inset: 0;
            background: rgba(0,0,0,0.35);
            display: flex;
            align-items: center;
            justify-content: center;
            opacity: 0;
            transition: opacity 0.2s;
            color: #fff;
            font-weight: 800;
            font-size: 0.85rem;
            gap: 6px;
        }

        .ss-header-bar {
            display: flex;
            align-items: flex-end;
            justify-content: space-between;
            gap: 14px;
            padding: 14px 16px 16px;
        }

        .ss-avatar-wrap {
            position: relative;
            flex: 0 0 auto;
            cursor: pointer;
        }

        .ss-avatar {
            width: 96px;
            height: 96px;
            border-radius: 999px;
            background: var(--shell-bg);
            border: 5px solid rgba(240, 247, 244, 0.12);
            display: grid;
            place-items: center;
            color: var(--text-primary);
            font-weight: 900;
            font-size: 30px;
            margin-top: -56px;
            overflow: hidden;
        }

        .ss-avatar img {
            width: 100%;
            height: 100%;
            object-fit: cover;
            display: block;
        }

        .ss-avatar-wrap:hover .ss-avatar-overlay {
            opacity: 1;
        }

        .ss-avatar-overlay {
            position: absolute;
            bottom: 0;
            left: 0;
            right: 0;
            height: 34px;
            background: rgba(0,0,0,0.5);
            border-radius: 0 0 999px 999px;
            display: flex;
            align-items: center;
            justify-content: center;
            opacity: 0;
            transition: opacity 0.2s;
            z-index: 2;
        }

        .ss-avatar-overlay svg {
            color: #fff;
        }

        .ss-header-meta h1 {
            margin: 0;
            font-size: 1.35rem;
            color: var(--text-primary);
            font-weight: 950;
        }

        .ss-header-meta p {
            margin: 4px 0 0;
            color: var(--text-secondary);
            font-weight: 600;
            font-size: 0.95rem;
        }

        /* Section tabs */
        .ss-tabs {
            display: flex;
            gap: 4px;
            margin-bottom: 18px;
            border-bottom: 2px solid rgba(240, 247, 244, 0.12);
            padding-bottom: 0;
        }

        .ss-tab {
            appearance: none;
            border: none;
            background: transparent;
            padding: 10px 16px;
            font-weight: 800;
            color: var(--text-secondary);
            cursor: pointer;
            border-bottom: 3px solid transparent;
            margin-bottom: -2px;
            font-size: 0.92rem;
            transition: color 0.2s, border-color 0.2s;
        }

        .ss-tab:hover {
            color: var(--text-primary);
        }

        .ss-tab.active {
            color: var(--accent-primary);
            border-bottom-color: var(--accent-primary);
        }

        .ss-tab-panel {
            display: none;
        }

        .ss-tab-panel.active {
            display: block;
        }

        /* Cards */
        .ss-card {
            background: var(--bg-card);
            border: 1px solid var(--border-soft);
            border-radius: 14px;
            padding: 20px;
            margin-bottom: 16px;
        }

        .ss-card-title {
            font-size: 1.05rem;
            font-weight: 950;
            margin: 0 0 14px;
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .ss-form-group {
            margin-bottom: 14px;
        }

        .ss-form-group label {
            display: block;
            font-weight: 800;
            color: var(--text-primary);
            margin-bottom: 6px;
            font-size: 0.92rem;
        }

        .ss-form-group input[type="text"],
        .ss-form-group input[type="password"],
        .ss-form-group textarea {
            width: 100%;
            padding: 10px 12px;
            border: 2px solid rgba(240, 247, 244, 0.16);
            border-radius: 12px;
            background: rgba(16, 27, 21, 0.78);
            font-family: inherit;
            color: var(--text-primary);
            font-size: 0.92rem;
        }

        .ss-form-group textarea {
            min-height: 100px;
            resize: vertical;
        }

        .ss-checkbox-row {
            display: flex;
            align-items: center;
            gap: 10px;
            padding: 10px 12px;
            border: 1px solid rgba(240, 247, 244, 0.14);
            border-radius: 12px;
            background: rgba(16, 27, 21, 0.62);
            margin: 12px 0;
        }

        .ss-checkbox-row input { width: auto; }

        .ss-btn {
            appearance: none;
            border: 1px solid rgba(240, 247, 244, 0.14);
            background: rgba(240, 247, 244, 0.06);
            color: var(--text-primary);
            border-radius: 12px;
            padding: 10px 16px;
            font-weight: 900;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            gap: 8px;
            cursor: pointer;
            font-size: 0.9rem;
            transition: transform 0.18s ease, background 0.18s ease;
        }

        .ss-btn:hover {
            transform: translateY(-1px);
            background: rgba(240, 247, 244, 0.10);
        }

        .ss-btn-danger {
            border-color: rgba(235,87,87,0.3);
            background: rgba(235,87,87,0.12);
            color: rgba(240, 247, 244, 0.96);
        }

        .ss-btn-danger:hover {
            background: rgba(235,87,87,0.22);
        }

        .ss-help {
            margin: 5px 0 0;
            color: var(--text-secondary);
            font-size: 0.85rem;
        }

        .ss-alert {
            padding: 12px 14px;
            border-radius: 12px;
            margin-bottom: 12px;
            border: 1px solid;
            font-weight: 700;
            font-size: 0.92rem;
        }

        .ss-alert-success {
            background: rgba(111, 207, 151, 0.16);
            border-color: rgba(111, 207, 151, 0.35);
            color: #1f5b3a;
        }

        .ss-alert-error {
            background: rgba(235, 87, 87, 0.14);
            border-color: rgba(235, 87, 87, 0.35);
            color: #8b1f1f;
        }

        .ss-info-row {
            display: flex;
            justify-content: space-between;
            padding: 10px 0;
            border-bottom: 1px solid rgba(40,54,24,0.08);
        }

        .ss-info-row:last-child { border-bottom: none; }

        .ss-info-label {
            font-weight: 800;
            color: var(--text-primary);
        }

        .ss-info-value {
            color: var(--text-secondary);
            font-weight: 600;
        }

        .ss-grid-2 {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 16px;
        }

        @media (max-width: 700px) {
            .ss-grid-2 { grid-template-columns: 1fr; }
        }

        /* Hidden file inputs */
        .ss-file-input { display: none; }

        /* Upload spinner */
        .ss-upload-spinner {
            display: none;
            width: 20px;
            height: 20px;
            border: 3px solid rgba(255,255,255,0.3);
            border-top-color: #fff;
            border-radius: 50%;
            animation: ss-spin 0.6s linear infinite;
        }

        @keyframes ss-spin {
            to { transform: rotate(360deg); }
        }
    </style>
</head>
<body>
    <div class="dashboard-wrapper">
        <?php include 'includes/sidebar.php'; ?>

        <main class="main-content">
            <div class="top-bar">
                <h2 style="margin: 0; font-size: 18px;">Settings</h2>
                <div class="top-bar-right">
                    <a href="profile.php" class="top-bar-btn" style="text-decoration:none;color:var(--text-primary);font-weight:700;padding:8px 14px;background:rgba(240, 247, 244, 0.06);border:1px solid rgba(240, 247, 244, 0.14);border-radius:10px;display:inline-flex;align-items:center;gap:6px;">
                        <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2"><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/></svg>
                        View Profile
                    </a>
                </div>
            </div>

            <div class="content-area">
                <div class="ss-settings-wrap">

                    <?php if (!empty($message)): ?>
                        <div class="ss-alert ss-alert-success" id="ssAlert"><?php echo htmlspecialchars($message); ?></div>
                    <?php endif; ?>
                    <?php if (!empty($error)): ?>
                        <div class="ss-alert ss-alert-error" id="ssAlert"><?php echo htmlspecialchars($error); ?></div>
                    <?php endif; ?>

                    <!-- Profile Header with cover + avatar -->
                    <div class="ss-profile-header">
                        <div class="ss-cover-area" id="coverArea"
                             <?php if ($cover_url): ?> style="background-image:url('<?php echo htmlspecialchars($cover_url); ?>');background-size:cover;background-position:center;" <?php endif; ?>>
                            <div class="ss-cover-overlay">
                                <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2"><path d="M23 19a2 2 0 0 1-2 2H3a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h4l2-3h6l2 3h4a2 2 0 0 1 2 2z"/><circle cx="12" cy="13" r="4"/></svg>
                                Change cover photo
                                <div class="ss-upload-spinner" id="coverSpinner"></div>
                            </div>
                            <input type="file" accept="image/jpeg,image/png,image/gif,image/webp" class="ss-file-input" id="coverInput">
                        </div>

                        <div class="ss-header-bar">
                            <div style="display:flex;align-items:flex-end;gap:14px;">
                                <div class="ss-avatar-wrap" id="avatarArea">
                                    <div class="ss-avatar" id="avatarDisplay">
                                        <?php if ($profile_pic_url): ?>
                                            <img src="<?php echo htmlspecialchars($profile_pic_url); ?>" alt="Profile" id="avatarImg">
                                        <?php else: ?>
                                            <span id="avatarInitial"><?php echo htmlspecialchars($initial); ?></span>
                                        <?php endif; ?>
                                    </div>
                                    <div class="ss-avatar-overlay">
                                        <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2"><path d="M23 19a2 2 0 0 1-2 2H3a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h4l2-3h6l2 3h4a2 2 0 0 1 2 2z"/><circle cx="12" cy="13" r="4"/></svg>
                                    </div>
                                    <input type="file" accept="image/jpeg,image/png,image/gif,image/webp" class="ss-file-input" id="avatarInput">
                                </div>

                                <div class="ss-header-meta">
                                    <h1><?php echo htmlspecialchars($display_name); ?></h1>
                                    <p>
                                        <?php
                                            if ($is_professional_user) {
                                                echo 'Professional account';
                                            } elseif ($is_volunteer_user) {
                                                echo 'Volunteer account';
                                            } else {
                                                echo 'Community Member account';
                                            }
                                        ?>
                                        <?php if (!empty($user['country'])): ?> &bull; <?php echo htmlspecialchars((string)$user['country']); ?><?php endif; ?>
                                    </p>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Tabs -->
                    <div class="ss-tabs" role="tablist">
                        <button class="ss-tab active" data-tab="profile" role="tab" aria-selected="true">Profile</button>
                        <button class="ss-tab" data-tab="security" role="tab" aria-selected="false">Security</button>
                        <button class="ss-tab" data-tab="account" role="tab" aria-selected="false">Account</button>
                    </div>

                    <!-- Tab: Profile -->
                    <div class="ss-tab-panel active" id="panel-profile">
                        <div class="ss-card">
                            <div class="ss-card-title">
                                <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 20h9"/><path d="M16.5 3.5a2.1 2.1 0 0 1 3 3L7 19l-4 1 1-4Z"/></svg>
                                Edit Profile
                            </div>

                            <form method="POST">
                                <div class="ss-form-group">
                                    <label for="bio">Bio</label>
                                    <textarea id="bio" name="bio" maxlength="500" placeholder="Tell people a little about you... (max 500)"><?php echo htmlspecialchars((string)($user['bio'] ?? '')); ?></textarea>
                                    <p class="ss-help">This appears on your profile page and helps others connect safely.</p>
                                </div>

                                <div class="ss-form-group">
                                    <label for="country">Country</label>
                                    <input type="text" id="country" name="country" maxlength="60" value="<?php echo htmlspecialchars((string)($user['country'] ?? '')); ?>" placeholder="e.g., Bangladesh">
                                </div>

                                <?php if (!$is_professional_user): ?>
                                    <div class="ss-checkbox-row">
                                        <input type="checkbox" id="is_anonymous" name="is_anonymous" <?php echo !empty($user['is_anonymous']) ? 'checked' : ''; ?>>
                                        <label for="is_anonymous" style="margin:0;font-weight:900;">Use anonymous mode in public areas</label>
                                    </div>
                                    <p class="ss-help">Anonymous mode hides your identity in forum & community posts where supported.</p>
                                <?php else: ?>
                                    <p class="ss-help" style="margin-top:10px;">
                                        <svg viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="currentColor" stroke-width="2" style="display:inline-block;vertical-align:middle;margin-right:4px;"><circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/></svg>
                                        Professional accounts cannot use anonymous mode.
                                    </p>
                                <?php endif; ?>

                                <button type="submit" name="update_profile" class="ss-btn" style="margin-top:8px;">
                                    <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2"><path d="M19 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11l5 5v11a2 2 0 0 1-2 2Z"/><path d="M17 21v-8H7v8"/><path d="M7 3v5h8"/></svg>
                                    Save Changes
                                </button>
                            </form>
                        </div>
                    </div>

                    <!-- Tab: Security -->
                    <div class="ss-tab-panel" id="panel-security">
                        <div class="ss-card">
                            <div class="ss-card-title">
                                <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="11" width="18" height="11" rx="2" ry="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/></svg>
                                Change Password
                            </div>

                            <form method="POST">
                                <div class="ss-form-group">
                                    <label for="current_password">Current Password</label>
                                    <input id="current_password" type="password" name="current_password" autocomplete="current-password">
                                </div>

                                <div class="ss-form-group">
                                    <label for="new_password">New Password</label>
                                    <input id="new_password" type="password" name="new_password" autocomplete="new-password">
                                    <p class="ss-help">Minimum 8 characters.</p>
                                </div>

                                <div class="ss-form-group">
                                    <label for="confirm_password">Confirm New Password</label>
                                    <input id="confirm_password" type="password" name="confirm_password" autocomplete="new-password">
                                </div>

                                <button type="submit" name="change_password" class="ss-btn">
                                    <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="11" width="18" height="11" rx="2" ry="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/></svg>
                                    Update Password
                                </button>
                            </form>
                        </div>
                    </div>

                    <!-- Tab: Account -->
                    <div class="ss-tab-panel" id="panel-account">
                        <div class="ss-card">
                            <div class="ss-card-title">
                                <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2"><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/></svg>
                                Account Information
                            </div>

                            <div class="ss-info-row">
                                <span class="ss-info-label">Name</span>
                                <span class="ss-info-value"><?php echo htmlspecialchars($display_name); ?></span>
                            </div>
                            <div class="ss-info-row">
                                <span class="ss-info-label">Username</span>
                                <span class="ss-info-value"><?php echo htmlspecialchars($user['username'] ?? '—'); ?></span>
                            </div>
                            <div class="ss-info-row">
                                <span class="ss-info-label">Email</span>
                                <span class="ss-info-value"><?php echo htmlspecialchars($user['email'] ?? '—'); ?></span>
                            </div>
                            <div class="ss-info-row">
                                <span class="ss-info-label">Account Type</span>
                                <span class="ss-info-value"><?php
                                    $ut = (string)($user['user_type'] ?? '');
                                    if ($ut === 'patient') {
                                        echo 'Community Member';
                                    } elseif ($ut === 'volunteer') {
                                        echo 'Volunteer';
                                    } elseif ($ut === 'professional') {
                                        echo 'Professional';
                                    } else {
                                        echo htmlspecialchars($ut !== '' ? ucfirst($ut) : 'Member');
                                    }
                                ?></span>
                            </div>
                        </div>

                        <!-- Danger Zone -->
                        <div class="ss-card" style="border-color:rgba(235,87,87,0.35);">
                            <div class="ss-card-title" style="color:#8b1f1f;">
                                <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2"><path d="M10.29 3.86L1.82 18a2 2 0 0 0 1.71 3.05h16.94a2 2 0 0 0 1.71-3.05L13.71 3.86a2 2 0 0 0-3.42 0z"/><line x1="12" y1="9" x2="12" y2="13"/><line x1="12" y1="17" x2="12.01" y2="17"/></svg>
                                Danger Zone
                            </div>
                            <p class="ss-help">Permanently delete your account and all associated data. This action cannot be undone.</p>
                            <button type="button" class="ss-btn ss-btn-danger" style="margin-top:10px;"
                                    onclick="if(confirm('Are you sure you want to delete your account? This cannot be undone.')) { alert('Account deletion feature coming soon.'); }">
                                Delete My Account
                            </button>
                        </div>
                    </div>

                </div>
            </div>
        </main>
    </div>

    <script>
    (function() {
        // Tab switching
        const tabs = document.querySelectorAll('.ss-tab');
        const panels = document.querySelectorAll('.ss-tab-panel');
        tabs.forEach(tab => {
            tab.addEventListener('click', () => {
                tabs.forEach(t => { t.classList.remove('active'); t.setAttribute('aria-selected', 'false'); });
                panels.forEach(p => p.classList.remove('active'));
                tab.classList.add('active');
                tab.setAttribute('aria-selected', 'true');
                const panel = document.getElementById('panel-' + tab.dataset.tab);
                if (panel) panel.classList.add('active');
            });
        });

        // Avatar upload
        const avatarArea = document.getElementById('avatarArea');
        const avatarInput = document.getElementById('avatarInput');
        const avatarDisplay = document.getElementById('avatarDisplay');

        avatarArea?.addEventListener('click', () => avatarInput.click());
        avatarInput?.addEventListener('change', async () => {
            if (!avatarInput.files || !avatarInput.files[0]) return;
            const fd = new FormData();
            fd.append('action', 'upload_profile_photo');
            fd.append('profile_photo', avatarInput.files[0]);

            try {
                const res = await fetch('profile_upload_handler.php', { method: 'POST', body: fd });
                const data = await res.json();
                if (data.success) {
                    avatarDisplay.innerHTML = '<img src="' + data.url + '" alt="Profile" id="avatarImg">';
                    showToast('Profile photo updated!');
                } else {
                    showToast(data.error || 'Upload failed.', true);
                }
            } catch (err) {
                showToast('Upload failed.', true);
            }
            avatarInput.value = '';
        });

        // Cover upload
        const coverArea = document.getElementById('coverArea');
        const coverInput = document.getElementById('coverInput');
        const coverSpinner = document.getElementById('coverSpinner');

        coverArea?.addEventListener('click', (e) => {
            if (e.target === coverInput) return;
            coverInput.click();
        });
        coverInput?.addEventListener('change', async () => {
            if (!coverInput.files || !coverInput.files[0]) return;
            if (coverSpinner) coverSpinner.style.display = 'block';
            const fd = new FormData();
            fd.append('action', 'upload_cover_photo');
            fd.append('cover_photo', coverInput.files[0]);

            try {
                const res = await fetch('profile_upload_handler.php', { method: 'POST', body: fd });
                const data = await res.json();
                if (data.success) {
                    coverArea.style.backgroundImage = 'url(' + data.url + ')';
                    coverArea.style.backgroundSize = 'cover';
                    coverArea.style.backgroundPosition = 'center';
                    showToast('Cover photo updated!');
                } else {
                    showToast(data.error || 'Upload failed.', true);
                }
            } catch (err) {
                showToast('Upload failed.', true);
            }
            if (coverSpinner) coverSpinner.style.display = 'none';
            coverInput.value = '';
        });

        // Simple toast
        function showToast(msg, isError) {
            const el = document.createElement('div');
            el.textContent = msg;
            Object.assign(el.style, {
                position: 'fixed', bottom: '24px', right: '24px', zIndex: '9999',
                padding: '12px 20px', borderRadius: '12px', fontWeight: '800', fontSize: '0.9rem',
                background: isError ? 'rgba(235,87,87,0.95)' : 'rgba(40,54,24,0.92)',
                color: '#fff', boxShadow: '0 4px 16px rgba(0,0,0,0.18)',
                transition: 'opacity 0.3s', opacity: '1',
            });
            document.body.appendChild(el);
            setTimeout(() => { el.style.opacity = '0'; setTimeout(() => el.remove(), 400); }, 2500);
        }

        // Auto-hide alerts
        const alert = document.getElementById('ssAlert');
        if (alert) {
            setTimeout(() => { alert.style.display = 'none'; }, 3500);
        }
    })();
    </script>
</body>
</html>
