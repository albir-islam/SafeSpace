<?php
/**
 * Profile Media Upload Handler (AJAX)
 * Handles profile photo and cover photo uploads.
 * Stores in uploads/profile/ and updates users table.
 */
require_once '../config/config.php';

if (!is_logged_in()) {
    http_response_code(401);
    echo json_encode(['success' => false, 'error' => 'Not authenticated.']);
    exit;
}

check_session_timeout();

header('Content-Type: application/json');

$user_id = (int)get_user_id();
$db = Database::getInstance();
$conn = $db->getConnection();

$__ss_has_profile_media = false;
$__ss_has_cover_photo_col = false;

$tbl_res = $conn->query("SHOW TABLES LIKE 'profile_media'");
if ($tbl_res && $tbl_res->num_rows > 0) {
    $__ss_has_profile_media = true;
}

$col_res = $conn->query("SHOW COLUMNS FROM users LIKE 'cover_photo'");
if ($col_res && $col_res->num_rows > 0) {
    $__ss_has_cover_photo_col = true;
}

$action = $_POST['action'] ?? '';

$upload_dir = UPLOAD_PATH . 'profile/';
if (!is_dir($upload_dir)) {
    mkdir($upload_dir, 0755, true);
}

$allowed_types = ['image/jpeg', 'image/png', 'image/gif', 'image/webp'];
$max_size = 5 * 1024 * 1024; // 5MB

function ss_handle_profile_upload(array $file, string $upload_dir, array $allowed_types, int $max_size, int $user_id, string $prefix): array {
    if ($file['error'] !== UPLOAD_ERR_OK) {
        return ['success' => false, 'error' => 'Upload failed. Error code: ' . $file['error']];
    }

    if ($file['size'] > $max_size) {
        return ['success' => false, 'error' => 'File too large. Maximum 5MB allowed.'];
    }

    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime = $finfo->file($file['tmp_name']);
    if (!in_array($mime, $allowed_types, true)) {
        return ['success' => false, 'error' => 'Invalid file type. Only JPEG, PNG, GIF, and WebP are allowed.'];
    }

    $ext = match ($mime) {
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/gif' => 'gif',
        'image/webp' => 'webp',
        default => 'jpg',
    };

    $filename = $prefix . '_' . $user_id . '_' . time() . '_' . bin2hex(random_bytes(4)) . '.' . $ext;
    $filepath = $upload_dir . $filename;

    if (!move_uploaded_file($file['tmp_name'], $filepath)) {
        return ['success' => false, 'error' => 'Failed to save file.'];
    }

    $relative_path = 'uploads/profile/' . $filename;
    return ['success' => true, 'path' => $relative_path, 'filename' => $filename];
}

if ($action === 'upload_profile_photo') {
    if (!isset($_FILES['profile_photo']) || $_FILES['profile_photo']['error'] === UPLOAD_ERR_NO_FILE) {
        echo json_encode(['success' => false, 'error' => 'No file selected.']);
        exit;
    }

    $result = ss_handle_profile_upload($_FILES['profile_photo'], $upload_dir, $allowed_types, $max_size, $user_id, 'avatar');
    if (!$result['success']) {
        echo json_encode($result);
        exit;
    }

    // Delete old profile picture file if it exists and is a local upload
    $old_stmt = $conn->prepare("SELECT profile_picture FROM users WHERE user_id = ?");
    $old_stmt->bind_param('i', $user_id);
    $old_stmt->execute();
    $old_row = $old_stmt->get_result()->fetch_assoc();
    $old_stmt->close();

    if (!empty($old_row['profile_picture']) && strpos($old_row['profile_picture'], 'uploads/profile/') === 0) {
        $old_file = __DIR__ . '/../' . $old_row['profile_picture'];
        if (is_file($old_file)) {
            @unlink($old_file);
        }
    }

    // Update users table
    $path = $result['path'];
    $stmt = $conn->prepare("UPDATE users SET profile_picture = ? WHERE user_id = ?");
    if (!$stmt) {
        echo json_encode(['success' => false, 'error' => APP_DEBUG ? ('DB error: ' . $conn->error) : 'Database error.']);
        exit;
    }
    $stmt->bind_param('si', $path, $user_id);
    $stmt->execute();
    $stmt->close();

    // Also insert/update profile_media table
    if ($__ss_has_profile_media) {
        $media_stmt = $conn->prepare("INSERT INTO profile_media (user_id, media_type, file_path, file_name, file_size)
            VALUES (?, 'profile_photo', ?, ?, ?)
            ON DUPLICATE KEY UPDATE file_path = VALUES(file_path), file_name = VALUES(file_name), file_size = VALUES(file_size), uploaded_at = CURRENT_TIMESTAMP");
        if ($media_stmt) {
            $fname = $result['filename'];
            $fsize = (int)filesize($upload_dir . $fname);
            $media_stmt->bind_param('issi', $user_id, $path, $fname, $fsize);
            $media_stmt->execute();
            $media_stmt->close();
        }
    }

    echo json_encode([
        'success' => true,
        'message' => 'Profile photo updated.',
        'url' => '../' . $path,
    ]);
    exit;

} elseif ($action === 'upload_cover_photo') {
    if (!isset($_FILES['cover_photo']) || $_FILES['cover_photo']['error'] === UPLOAD_ERR_NO_FILE) {
        echo json_encode(['success' => false, 'error' => 'No file selected.']);
        exit;
    }

    $result = ss_handle_profile_upload($_FILES['cover_photo'], $upload_dir, $allowed_types, $max_size, $user_id, 'cover');
    if (!$result['success']) {
        echo json_encode($result);
        exit;
    }

    // Delete old cover photo from users.cover_photo (if the column exists)
    if ($__ss_has_cover_photo_col) {
        $old_stmt = $conn->prepare("SELECT cover_photo FROM users WHERE user_id = ?");
        if ($old_stmt) {
            $old_stmt->bind_param('i', $user_id);
            $old_stmt->execute();
            $old_row = $old_stmt->get_result()->fetch_assoc();
            $old_stmt->close();

            if (!empty($old_row['cover_photo']) && strpos($old_row['cover_photo'], 'uploads/profile/') === 0) {
                $old_file = __DIR__ . '/../' . $old_row['cover_photo'];
                if (is_file($old_file)) {
                    @unlink($old_file);
                }
            }
        }
    }

    $path = $result['path'];
    // Store cover path in users table if supported
    if ($__ss_has_cover_photo_col) {
        $stmt = $conn->prepare("UPDATE users SET cover_photo = ? WHERE user_id = ?");
        if (!$stmt) {
            echo json_encode(['success' => false, 'error' => APP_DEBUG ? ('DB error: ' . $conn->error) : 'Database error.']);
            exit;
        }
        $stmt->bind_param('si', $path, $user_id);
        $stmt->execute();
        $stmt->close();
    }

    // profile_media table
    if ($__ss_has_profile_media) {
        $media_stmt = $conn->prepare("INSERT INTO profile_media (user_id, media_type, file_path, file_name, file_size)
            VALUES (?, 'cover_photo', ?, ?, ?)
            ON DUPLICATE KEY UPDATE file_path = VALUES(file_path), file_name = VALUES(file_name), file_size = VALUES(file_size), uploaded_at = CURRENT_TIMESTAMP");
        if ($media_stmt) {
            $fname = $result['filename'];
            $fsize = (int)filesize($upload_dir . $fname);
            $media_stmt->bind_param('issi', $user_id, $path, $fname, $fsize);
            $media_stmt->execute();
            $media_stmt->close();
        }
    }

    if (!$__ss_has_cover_photo_col && !$__ss_has_profile_media) {
        // The file was saved, but there's nowhere to persist a reference.
        echo json_encode(['success' => false, 'error' => 'Cover photo storage is not configured. Import database/migrations_messaging.sql to add profile_media and cover_photo support.']);
        exit;
    }

    echo json_encode([
        'success' => true,
        'message' => 'Cover photo updated.',
        'url' => '../' . $path,
    ]);
    exit;

} elseif ($action === 'remove_profile_photo') {
    // Delete file and set to NULL
    $old_stmt = $conn->prepare("SELECT profile_picture FROM users WHERE user_id = ?");
    $old_stmt->bind_param('i', $user_id);
    $old_stmt->execute();
    $old_row = $old_stmt->get_result()->fetch_assoc();
    $old_stmt->close();

    if (!empty($old_row['profile_picture']) && strpos($old_row['profile_picture'], 'uploads/profile/') === 0) {
        $old_file = __DIR__ . '/../' . $old_row['profile_picture'];
        if (is_file($old_file)) {
            @unlink($old_file);
        }
    }

    $stmt = $conn->prepare("UPDATE users SET profile_picture = NULL WHERE user_id = ?");
    $stmt->bind_param('i', $user_id);
    $stmt->execute();
    $stmt->close();

    echo json_encode(['success' => true, 'message' => 'Profile photo removed.']);
    exit;

} elseif ($action === 'remove_cover_photo') {
    // Prefer deleting via users.cover_photo if present; otherwise attempt via profile_media.
    if ($__ss_has_cover_photo_col) {
        $old_stmt = $conn->prepare("SELECT cover_photo FROM users WHERE user_id = ?");
        if ($old_stmt) {
            $old_stmt->bind_param('i', $user_id);
            $old_stmt->execute();
            $old_row = $old_stmt->get_result()->fetch_assoc();
            $old_stmt->close();

            if (!empty($old_row['cover_photo']) && strpos($old_row['cover_photo'], 'uploads/profile/') === 0) {
                $old_file = __DIR__ . '/../' . $old_row['cover_photo'];
                if (is_file($old_file)) {
                    @unlink($old_file);
                }
            }
        }

        $stmt = $conn->prepare("UPDATE users SET cover_photo = NULL WHERE user_id = ?");
        if ($stmt) {
            $stmt->bind_param('i', $user_id);
            $stmt->execute();
            $stmt->close();
        }
    } elseif ($__ss_has_profile_media) {
        $pm_stmt = $conn->prepare("SELECT file_path FROM profile_media WHERE user_id = ? AND media_type = 'cover_photo' LIMIT 1");
        if ($pm_stmt) {
            $pm_stmt->bind_param('i', $user_id);
            $pm_stmt->execute();
            $pm_row = $pm_stmt->get_result()->fetch_assoc();
            $pm_stmt->close();

            if (!empty($pm_row['file_path']) && strpos($pm_row['file_path'], 'uploads/profile/') === 0) {
                $old_file = __DIR__ . '/../' . $pm_row['file_path'];
                if (is_file($old_file)) {
                    @unlink($old_file);
                }
            }
        }

        $del_stmt = $conn->prepare("DELETE FROM profile_media WHERE user_id = ? AND media_type = 'cover_photo'");
        if ($del_stmt) {
            $del_stmt->bind_param('i', $user_id);
            $del_stmt->execute();
            $del_stmt->close();
        }
    }

    echo json_encode(['success' => true, 'message' => 'Cover photo removed.']);
    exit;

} else {
    echo json_encode(['success' => false, 'error' => 'Invalid action.']);
    exit;
}
