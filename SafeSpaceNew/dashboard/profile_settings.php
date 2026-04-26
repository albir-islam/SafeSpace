<?php
require_once '../config/config.php';

if (!is_logged_in()) {
    redirect('../auth/login.php');
}

check_session_timeout();

$user_id = get_user_id();
$db = Database::getInstance();
$conn = $db->getConnection();

// Start of updated code:
// Load user (use signup full_name for UI display)
$user_stmt = $conn->prepare("SELECT user_id, full_name, username, user_type, bio, country, is_anonymous, profile_picture, password_hash FROM users WHERE user_id = ?");
// End of updated code.
$user_stmt->bind_param("i", $user_id);
$user_stmt->execute();
$user = $user_stmt->get_result()->fetch_assoc();
$user_stmt->close();

if (!$user) {
    redirect('index.php');
}

$is_professional_user = (($user['user_type'] ?? '') === 'professional');

$message = '';
$error = '';

function ss_safe_trim(?string $value): string {
    return trim((string)($value ?? ''));
}

// Update profile basics
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_profile_settings'])) {
    $bio = ss_safe_trim($_POST['bio'] ?? '');
    $country = ss_safe_trim($_POST['country'] ?? '');
    $is_anonymous = isset($_POST['is_anonymous']) ? 1 : 0;

    if (mb_strlen($bio) > 500) {
        $error = 'Bio must be 500 characters or less.';
    } elseif (mb_strlen($country) > 60) {
        $error = 'Country must be 60 characters or less.';
    } else {
        $update_stmt = $conn->prepare("UPDATE users SET bio = ?, country = ?, is_anonymous = ? WHERE user_id = ?");
        $update_stmt->bind_param("ssii", $bio, $country, $is_anonymous, $user_id);
        if ($update_stmt->execute()) {
            $message = 'Profile settings updated.';
            $user['bio'] = $bio;
            $user['country'] = $country;
            $user['is_anonymous'] = $is_anonymous;
        } else {
            $error = 'Could not update profile settings. Please try again.';
        }
        $update_stmt->close();
    }
}

// Change password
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

// Start of updated code:
$display_name = ss_signup_display_name($user['full_name'] ?? null, (int)$user_id, false);
$initial = strtoupper(mb_substr($display_name, 0, 1));
// End of updated code.

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Profile Settings | Safe Space</title>
    <link rel="stylesheet" href="../assets/css/styles.css">
    <link rel="stylesheet" href="includes/dashboard-layout.css">
    <style>
        .ss-settings-head {
            border: 1px solid var(--border-soft, rgba(40,54,24,0.14));
            border-radius: 16px;
            overflow: hidden;
            background: rgba(254,250,224,0.9);
            margin-bottom: 16px;
        }

        .ss-settings-cover {
            height: 120px;
            background:
                radial-gradient(1200px 220px at 30% 10%, rgba(221,161,94,0.25), transparent 60%),
                linear-gradient(135deg, rgba(96,108,56,0.85), rgba(40,54,24,0.95));
        }

        .ss-settings-bar {
            display: flex;
            align-items: flex-end;
            justify-content: space-between;
            gap: 14px;
            padding: 14px 16px 16px;
        }

        .ss-avatar {
            width: 92px;
            height: 92px;
            border-radius: 999px;
            background: rgba(40,54,24,0.92);
            border: 5px solid rgba(254,250,224,0.95);
            display: grid;
            place-items: center;
            color: rgba(254,250,224,0.95);
            font-weight: 900;
            font-size: 30px;
            margin-top: -56px;
            overflow: hidden;
            flex: 0 0 auto;
        }

        .ss-avatar img {
            width: 100%;
            height: 100%;
            object-fit: cover;
            display: block;
        }

        .ss-settings-meta h1 {
            margin: 0;
            font-size: 1.35rem;
            color: var(--text-primary);
            font-weight: 950;
        }

        .ss-settings-meta p {
            margin: 4px 0 0;
            color: var(--text-secondary);
            font-weight: 600;
            font-size: 0.95rem;
        }

        .ss-settings-actions {
            display: flex;
            gap: 10px;
            flex-wrap: wrap;
            justify-content: flex-end;
        }

        .ss-btn {
            appearance: none;
            border: 1px solid rgba(40,54,24,0.18);
            background: rgba(96,108,56,0.18);
            color: var(--text-primary);
            border-radius: 12px;
            padding: 10px 14px;
            font-weight: 900;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            gap: 10px;
            transition: transform 0.18s ease, background 0.18s ease;
        }

        .ss-btn:hover {
            transform: translateY(-1px);
            background: rgba(96,108,56,0.26);
        }

        .ss-grid {
            display: grid;
            grid-template-columns: 1.15fr 0.85fr;
            gap: 16px;
        }

        .settings-card {
            padding: 16px;
        }

        .card-title {
            font-size: 1.05rem;
            font-weight: 950;
            margin: 0 0 12px;
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .form-group {
            margin-bottom: 12px;
        }

        .form-group label {
            display: block;
            font-weight: 800;
            color: var(--text-primary);
            margin-bottom: 6px;
        }

        .form-group input,
        .form-group textarea {
            width: 100%;
            padding: 10px;
            border: 2px solid var(--border-soft, rgba(40,54,24,0.14));
            border-radius: 12px;
            background: rgba(254,250,224,0.90);
            font-family: inherit;
            color: var(--text-primary);
        }

        .form-group textarea {
            min-height: 110px;
            resize: vertical;
        }

        .checkbox-row {
            display: flex;
            align-items: center;
            gap: 10px;
            padding: 10px 12px;
            border: 1px solid var(--border-soft, rgba(40,54,24,0.14));
            border-radius: 12px;
            background: rgba(254,250,224,0.70);
            margin: 12px 0;
        }

        .checkbox-row input {
            width: auto;
        }

        .alert {
            padding: 12px 14px;
            border-radius: 12px;
            margin-bottom: 12px;
            border: 1px solid;
        }

        .alert-success {
            background: rgba(111, 207, 151, 0.16);
            border-color: rgba(111, 207, 151, 0.35);
            color: #1f5b3a;
        }

        .alert-error {
            background: rgba(235, 87, 87, 0.14);
            border-color: rgba(235, 87, 87, 0.35);
            color: #8b1f1f;
        }

        .help {
            margin: 6px 0 0;
            color: var(--text-secondary);
            font-size: 0.9rem;
        }

        .muted {
            color: var(--text-secondary);
            font-weight: 600;
        }

        @media (max-width: 900px) {
            .ss-grid {
                grid-template-columns: 1fr;
            }
        }
    </style>
</head>
<body>
    <div class="dashboard-wrapper">
        <?php include 'includes/sidebar.php'; ?>

        <main class="main-content">
            <div class="top-bar">
                <h2 style="margin: 0; font-size: 18px;">Profile Settings</h2>
                <div class="top-bar-right">
                    <a href="notifications.php" class="top-bar-btn">
                        <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2"><path d="M18 8a6 6 0 0 0-12 0c0 7-3 9-3 9h18s-3-2-3-9"/><path d="M13.73 21a2 2 0 0 1-3.46 0"/></svg>
                        Notifications
                    </a>
                </div>
            </div>

            <div class="content-area">
                <div class="ss-container">
                    <div class="ss-settings-head">
                        <div class="ss-settings-cover"></div>
                        <div class="ss-settings-bar">
                            <div style="display:flex; align-items:flex-end; gap:14px;">
                                <div class="ss-avatar" aria-label="Profile avatar">
                                    <?php if (!empty($user['profile_picture'])): ?>
                                        <img src="<?php echo htmlspecialchars((string)$user['profile_picture']); ?>" alt="Profile picture">
                                    <?php else: ?>
                                        <?php echo htmlspecialchars($initial); ?>
                                    <?php endif; ?>
                                </div>
                                <div class="ss-settings-meta">
                                    <h1><?php echo htmlspecialchars($display_name); ?></h1>
                                    <p>
                                        <?php echo $is_professional_user ? 'Professional account' : 'Member account'; ?>
                                        <?php if (!empty($user['country'])): ?> • <?php echo htmlspecialchars((string)$user['country']); ?><?php endif; ?>
                                    </p>
                                </div>
                            </div>

                            <div class="ss-settings-actions">
                                <a class="ss-btn" href="index.php">
                                    <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2"><path d="M3 12l9-9 9 9"/><path d="M9 21V9h6v12"/></svg>
                                    Back to Dashboard
                                </a>
                                <a class="ss-btn" href="profile.php">
                                    <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2"><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><path d="M12 3a4 4 0 1 0 0 8 4 4 0 0 0 0-8"/></svg>
                                    View Profile (legacy)
                                </a>
                            </div>
                        </div>
                    </div>

                    <?php if (!empty($message)): ?>
                        <div class="alert alert-success"><?php echo htmlspecialchars($message); ?></div>
                    <?php endif; ?>
                    <?php if (!empty($error)): ?>
                        <div class="alert alert-error"><?php echo htmlspecialchars($error); ?></div>
                    <?php endif; ?>

                    <div class="ss-grid">
                        <div class="settings-card">
                            <div class="card-title">
                                <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 20h9"/><path d="M16.5 3.5a2.1 2.1 0 0 1 3 3L7 19l-4 1 1-4Z"/></svg>
                                Edit Profile
                            </div>

                            <form method="POST">
                                <div class="form-group">
                                    <label for="bio">Bio</label>
                                    <textarea id="bio" name="bio" maxlength="500" placeholder="Tell people a little about you... (max 500)"><?php echo htmlspecialchars((string)($user['bio'] ?? '')); ?></textarea>
                                    <p class="help">This appears on your profile page and helps others connect safely.</p>
                                </div>

                                <div class="form-group">
                                    <label for="country">Country</label>
                                    <input id="country" name="country" maxlength="60" value="<?php echo htmlspecialchars((string)($user['country'] ?? '')); ?>" placeholder="e.g., Bangladesh">
                                </div>

                                <div class="checkbox-row">
                                    <input type="checkbox" id="is_anonymous" name="is_anonymous" <?php echo !empty($user['is_anonymous']) ? 'checked' : ''; ?>>
                                    <label for="is_anonymous" style="margin:0; font-weight:900;">Use anonymous mode in public areas</label>
                                </div>
                                <p class="help">Anonymous mode hides your identity in community posts where supported.</p>

                                <button type="submit" name="update_profile_settings" class="ss-btn" style="cursor:pointer;">
                                    <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2"><path d="M19 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11l5 5v11a2 2 0 0 1-2 2Z"/><path d="M17 21v-8H7v8"/><path d="M7 3v5h8"/></svg>
                                    Save Changes
                                </button>
                            </form>
                        </div>

                        <div class="settings-card">
                            <div class="card-title">
                                <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 1v6"/><path d="M12 17v6"/><path d="M4.22 4.22l4.24 4.24"/><path d="M15.3 15.3l4.24 4.24"/><path d="M1 12h6"/><path d="M17 12h6"/><path d="M4.22 19.78l4.24-4.24"/><path d="M15.3 8.7l4.24-4.24"/><circle cx="12" cy="12" r="3"/></svg>
                                Security
                            </div>

                            <form method="POST">
                                <div class="form-group">
                                    <label for="current_password">Current password</label>
                                    <input id="current_password" type="password" name="current_password" autocomplete="current-password">
                                </div>

                                <div class="form-group">
                                    <label for="new_password">New password</label>
                                    <input id="new_password" type="password" name="new_password" autocomplete="new-password">
                                    <p class="help">Minimum 8 characters.</p>
                                </div>

                                <div class="form-group">
                                    <label for="confirm_password">Confirm new password</label>
                                    <input id="confirm_password" type="password" name="confirm_password" autocomplete="new-password">
                                </div>

                                <button type="submit" name="change_password" class="ss-btn" style="cursor:pointer;">
                                    <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="11" width="18" height="11" rx="2" ry="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/></svg>
                                    Change Password
                                </button>
                            </form>

                            <div style="margin-top: 14px; padding-top: 14px; border-top: 1px solid rgba(40,54,24,0.12);">
                                <div class="muted">Tip:</div>
                                <div class="help">If you forget your password, contact an admin for help (reset flow not implemented yet).</div>
                            </div>
                        </div>
                    </div>

                </div>
            </div>
        </main>
    </div>
</body>
</html>
