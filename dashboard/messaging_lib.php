<?php
/**
 * SafeSpace Messaging Library
 * Shared helpers for the messaging system.
 */

require_once __DIR__ . '/../config/config.php';

/* ──────────────────────────────────────────────
   Permission helpers
   ────────────────────────────────────────────── */

/**
 * Can $from_user_id initiate/continue messaging with $to_user_id?
 * Rules:
 *  - No user↔user (unless both are professionals)
 *  - Patient/supporter/volunteer → professional ONLY after booking a session
 *  - Professional → professional: allowed
 *  - Admin messaging is handled separately (admin panel)
 *  - Volunteer ↔ admin: allowed (admin side handles admin→volunteer)
 */
function ss_can_message(mysqli $conn, int $from_user_id, int $to_user_id): array {
    if ($from_user_id <= 0 || $to_user_id <= 0 || $from_user_id === $to_user_id) {
        return ['allowed' => false, 'reason' => 'Invalid users.'];
    }

    // Check blocks
    if (ss_is_blocked($conn, $from_user_id, $to_user_id)) {
        return ['allowed' => false, 'reason' => 'This user is blocked.'];
    }

    // Get both user types
    $stmt = $conn->prepare("SELECT user_id, user_type FROM users WHERE user_id IN (?, ?) AND is_active = 1");
    $stmt->bind_param('ii', $from_user_id, $to_user_id);
    $stmt->execute();
    $res = $stmt->get_result();
    $users = [];
    while ($row = $res->fetch_assoc()) {
        $users[(int)$row['user_id']] = $row['user_type'];
    }
    $stmt->close();

    if (count($users) < 2) {
        return ['allowed' => false, 'reason' => 'User not found or inactive.'];
    }

    $from_type = $users[$from_user_id];
    $to_type = $users[$to_user_id];

    // Professional ↔ Professional: always allowed
    if ($from_type === 'professional' && $to_type === 'professional') {
        return ['allowed' => true, 'reason' => ''];
    }

    // Volunteer → anyone: allowed
    if ($from_type === 'volunteer') {
        return ['allowed' => true, 'reason' => ''];
    }

    // Anyone → Volunteer: always allowed
    if ($to_type === 'volunteer') {
        return ['allowed' => true, 'reason' => ''];
    }

    // Professional → anyone: allowed
    if ($from_type === 'professional') {
        return ['allowed' => true, 'reason' => ''];
    }

    // Non-professional → non-professional (neither is volunteer/professional): NOT allowed
    if ($from_type !== 'professional' && $to_type !== 'professional') {
        return ['allowed' => false, 'reason' => 'Direct messaging between users is not available.'];
    }

    return ['allowed' => true, 'reason' => ''];
}

/**
 * Check if either user has blocked the other.
 */
function ss_is_blocked(mysqli $conn, int $user_a, int $user_b): bool {
    if (function_exists('ss_db_table_exists') && !ss_db_table_exists($conn, 'user_blocks')) {
        return false;
    }

    $stmt = $conn->prepare("SELECT 1 FROM user_blocks WHERE (blocker_user_id = ? AND blocked_user_id = ?) OR (blocker_user_id = ? AND blocked_user_id = ?) LIMIT 1");
    if (!$stmt) {
        return false;
    }
    $stmt->bind_param('iiii', $user_a, $user_b, $user_b, $user_a);
    $stmt->execute();
    $found = (bool)$stmt->get_result()->fetch_assoc();
    $stmt->close();
    return $found;
}

/**
 * Block a user.
 */
function ss_block_user(mysqli $conn, int $blocker, int $blocked): bool {
    if (function_exists('ss_db_table_exists') && !ss_db_table_exists($conn, 'user_blocks')) {
        return false;
    }

    $stmt = $conn->prepare("INSERT IGNORE INTO user_blocks (blocker_user_id, blocked_user_id) VALUES (?, ?)");
    if (!$stmt) {
        return false;
    }
    $stmt->bind_param('ii', $blocker, $blocked);
    $result = $stmt->execute();
    $stmt->close();
    return $result;
}

/**
 * Unblock a user.
 */
function ss_unblock_user(mysqli $conn, int $blocker, int $blocked): bool {
    if (function_exists('ss_db_table_exists') && !ss_db_table_exists($conn, 'user_blocks')) {
        return false;
    }

    $stmt = $conn->prepare("DELETE FROM user_blocks WHERE blocker_user_id = ? AND blocked_user_id = ?");
    if (!$stmt) {
        return false;
    }
    $stmt->bind_param('ii', $blocker, $blocked);
    $result = $stmt->execute();
    $stmt->close();
    return $result;
}

/* ──────────────────────────────────────────────
   Conversation helpers
   ────────────────────────────────────────────── */

/**
 * Find or create a 1-on-1 conversation between two users.
 */
function ss_get_or_create_conversation(mysqli $conn, int $user_a, int $user_b): ?int {
    if (function_exists('ss_db_table_exists')) {
        if (!ss_db_table_exists($conn, 'conversation_participants') || !ss_db_table_exists($conn, 'conversations')) {
            return null;
        }
    }

    // Find existing conversation with exactly these two participants
    $stmt = $conn->prepare("
        SELECT cp1.conversation_id
        FROM conversation_participants cp1
        JOIN conversation_participants cp2 ON cp1.conversation_id = cp2.conversation_id
        WHERE cp1.user_id = ? AND cp2.user_id = ?
        LIMIT 1
    ");
    if (!$stmt) {
        if (defined('APP_DEBUG') && APP_DEBUG) {
            error_log('Messaging: failed to prepare conversation lookup: ' . $conn->error);
        }
        return null;
    }
    $stmt->bind_param('ii', $user_a, $user_b);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if ($row) {
        // Un-delete for both participants
        $upd = $conn->prepare("UPDATE conversation_participants SET is_deleted = 0 WHERE conversation_id = ? AND user_id IN (?, ?)");
        if ($upd) {
            $upd->bind_param('iii', $row['conversation_id'], $user_a, $user_b);
            $upd->execute();
            $upd->close();
        }
        return (int)$row['conversation_id'];
    }

    // Create new conversation
    $conn->query("INSERT INTO conversations (last_message_at) VALUES (NOW())");
    $conv_id = (int)$conn->insert_id;
    if ($conv_id <= 0) return null;

    $ins = $conn->prepare("INSERT INTO conversation_participants (conversation_id, user_id) VALUES (?, ?), (?, ?)");
    if (!$ins) {
        if (defined('APP_DEBUG') && APP_DEBUG) {
            error_log('Messaging: failed to prepare participants insert: ' . $conn->error);
        }
        // Best effort cleanup
        @$conn->query("DELETE FROM conversations WHERE conversation_id = " . (int)$conv_id);
        return null;
    }
    $ins->bind_param('iiii', $conv_id, $user_a, $conv_id, $user_b);
    $ins->execute();
    $ins->close();

    return $conv_id;
}

/**
 * Send a text message.
 */
function ss_send_message(mysqli $conn, int $conversation_id, int $sender_id, string $content, string $type = 'text'): ?int {
    $content = trim($content);
    if ($content === '' && $type === 'text') return null;

    $stmt = $conn->prepare("INSERT INTO messages (conversation_id, sender_id, content, message_type) VALUES (?, ?, ?, ?)");
    $stmt->bind_param('iiss', $conversation_id, $sender_id, $content, $type);
    $stmt->execute();
    $msg_id = (int)$conn->insert_id;
    $stmt->close();

    if ($msg_id > 0) {
        // Update conversation timestamp
        $upd = $conn->prepare("UPDATE conversations SET last_message_at = NOW() WHERE conversation_id = ?");
        $upd->bind_param('i', $conversation_id);
        $upd->execute();
        $upd->close();

        // Un-delete the conversation for both participants (in case either soft-deleted)
        $und = $conn->prepare("UPDATE conversation_participants SET is_deleted = 0 WHERE conversation_id = ?");
        $und->bind_param('i', $conversation_id);
        $und->execute();
        $und->close();
    }

    return $msg_id > 0 ? $msg_id : null;
}

/**
 * Get conversations list for a user.
 */
function ss_get_conversations(mysqli $conn, int $user_id): array {
    $stmt = $conn->prepare("
        SELECT 
            c.conversation_id,
            c.last_message_at,
            cp.last_read_message_id,
            o.user_id AS other_user_id,
            o_u.username AS other_username,
            o_u.full_name AS other_full_name,
            o_u.profile_picture AS other_avatar,
            o_u.user_type AS other_user_type,
            o_u.is_anonymous AS other_is_anonymous,
            m.content AS last_message_content,
            m.message_type AS last_message_type,
            m.sender_id AS last_sender_id,
            m.created_at AS last_message_created_at,
            (SELECT COUNT(*) FROM messages mx 
             WHERE mx.conversation_id = c.conversation_id 
             AND mx.message_id > COALESCE(cp.last_read_message_id, 0)
             AND mx.sender_id != ?
             AND mx.is_deleted = 0) AS unread_count
        FROM conversation_participants cp
        JOIN conversations c ON c.conversation_id = cp.conversation_id
        JOIN conversation_participants o ON o.conversation_id = c.conversation_id AND o.user_id != ?
        JOIN users o_u ON o_u.user_id = o.user_id
        LEFT JOIN messages m ON m.conversation_id = c.conversation_id 
            AND m.created_at = c.last_message_at AND m.is_deleted = 0
        WHERE cp.user_id = ? AND cp.is_deleted = 0
        ORDER BY c.last_message_at DESC
    ");
    $stmt->bind_param('iii', $user_id, $user_id, $user_id);
    $stmt->execute();
    $res = $stmt->get_result();
    $conversations = [];
    while ($row = $res->fetch_assoc()) {
        $conversations[] = $row;
    }
    $stmt->close();
    return $conversations;
}

/**
 * Get messages for a conversation (paginated).
 */
function ss_get_messages(mysqli $conn, int $conversation_id, int $limit = 50, int $before_id = 0): array {
    if ($before_id > 0) {
        $stmt = $conn->prepare("
            SELECT m.*, u.username, u.full_name, u.profile_picture, u.user_type, u.is_anonymous,
                   mm.file_path AS media_path, mm.file_name AS media_name, mm.file_type AS media_type, mm.file_size AS media_size
            FROM messages m
            JOIN users u ON u.user_id = m.sender_id
            LEFT JOIN message_media mm ON mm.message_id = m.message_id
            WHERE m.conversation_id = ? AND m.message_id < ? AND m.is_deleted = 0
            ORDER BY m.created_at DESC
            LIMIT ?
        ");
        $stmt->bind_param('iii', $conversation_id, $before_id, $limit);
    } else {
        $stmt = $conn->prepare("
            SELECT m.*, u.username, u.full_name, u.profile_picture, u.user_type, u.is_anonymous,
                   mm.file_path AS media_path, mm.file_name AS media_name, mm.file_type AS media_type, mm.file_size AS media_size
            FROM messages m
            JOIN users u ON u.user_id = m.sender_id
            LEFT JOIN message_media mm ON mm.message_id = m.message_id
            WHERE m.conversation_id = ? AND m.is_deleted = 0
            ORDER BY m.created_at DESC
            LIMIT ?
        ");
        $stmt->bind_param('ii', $conversation_id, $limit);
    }
    $stmt->execute();
    $res = $stmt->get_result();
    $msgs = [];
    while ($row = $res->fetch_assoc()) {
        $msgs[] = $row;
    }
    $stmt->close();
    return array_reverse($msgs); // chronological order
}

/**
 * Mark all messages in conversation as read for a user.
 */
function ss_mark_conversation_read(mysqli $conn, int $conversation_id, int $user_id): void {
    // Get the latest message_id
    $stmt = $conn->prepare("SELECT MAX(message_id) AS max_id FROM messages WHERE conversation_id = ? AND is_deleted = 0");
    $stmt->bind_param('i', $conversation_id);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    $max_id = (int)($row['max_id'] ?? 0);
    if ($max_id > 0) {
        $upd = $conn->prepare("UPDATE conversation_participants SET last_read_message_id = ? WHERE conversation_id = ? AND user_id = ?");
        $upd->bind_param('iii', $max_id, $conversation_id, $user_id);
        $upd->execute();
        $upd->close();
    }
}

/**
 * Get total unread message count across all conversations for a user.
 */
function ss_get_total_unread_count(mysqli $conn, int $user_id): int {
    $stmt = $conn->prepare("
        SELECT COALESCE(SUM(sub.cnt), 0) AS total
        FROM (
            SELECT COUNT(*) AS cnt
            FROM conversation_participants cp
            JOIN messages m ON m.conversation_id = cp.conversation_id
                AND m.message_id > COALESCE(cp.last_read_message_id, 0)
                AND m.sender_id != ?
                AND m.is_deleted = 0
            WHERE cp.user_id = ? AND cp.is_deleted = 0
            GROUP BY cp.conversation_id
        ) sub
    ");
    $stmt->bind_param('ii', $user_id, $user_id);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    return (int)($row['total'] ?? 0);
}

/**
 * Check if user is a participant in a conversation.
 */
function ss_is_conversation_participant(mysqli $conn, int $conversation_id, int $user_id): bool {
    $stmt = $conn->prepare("SELECT 1 FROM conversation_participants WHERE conversation_id = ? AND user_id = ? LIMIT 1");
    $stmt->bind_param('ii', $conversation_id, $user_id);
    $stmt->execute();
    $found = (bool)$stmt->get_result()->fetch_assoc();
    $stmt->close();
    return $found;
}

/**
 * Soft delete a conversation for a user.
 */
function ss_delete_conversation(mysqli $conn, int $conversation_id, int $user_id): bool {
    $stmt = $conn->prepare("UPDATE conversation_participants SET is_deleted = 1 WHERE conversation_id = ? AND user_id = ?");
    $stmt->bind_param('ii', $conversation_id, $user_id);
    $result = $stmt->execute();
    $stmt->close();
    return $result;
}

/**
 * Professional disables messaging from a client.
 */
function ss_professional_disable_messaging(mysqli $conn, int $professional_uid, int $client_uid): bool {
    $stmt = $conn->prepare("INSERT INTO messaging_permissions (professional_user_id, client_user_id, is_disabled, disabled_at) VALUES (?, ?, 1, NOW()) ON DUPLICATE KEY UPDATE is_disabled = 1, disabled_at = NOW()");
    $stmt->bind_param('ii', $professional_uid, $client_uid);
    $result = $stmt->execute();
    $stmt->close();
    return $result;
}

/**
 * Professional re-enables messaging from a client.
 */
function ss_professional_enable_messaging(mysqli $conn, int $professional_uid, int $client_uid): bool {
    $stmt = $conn->prepare("UPDATE messaging_permissions SET is_disabled = 0 WHERE professional_user_id = ? AND client_user_id = ?");
    $stmt->bind_param('ii', $professional_uid, $client_uid);
    $result = $stmt->execute();
    $stmt->close();
    return $result;
}

/* ──────────────────────────────────────────────
   File upload helpers
   ────────────────────────────────────────────── */

define('SS_MSG_UPLOAD_DIR', __DIR__ . '/../uploads/messages/');
define('SS_MSG_MAX_FILE_SIZE', 10 * 1024 * 1024); // 10 MB
define('SS_MSG_ALLOWED_TYPES', [
    'image/jpeg', 'image/png', 'image/gif', 'image/webp',
    'video/mp4', 'video/webm', 'video/quicktime'
]);

/**
 * Handle message media upload. Returns array with file info or null on failure.
 */
function ss_handle_message_upload(array $file): ?array {
    if (!isset($file['tmp_name']) || $file['error'] !== UPLOAD_ERR_OK) {
        return null;
    }

    if ($file['size'] > SS_MSG_MAX_FILE_SIZE) {
        return null;
    }

    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime = $finfo->file($file['tmp_name']);

    if (!in_array($mime, SS_MSG_ALLOWED_TYPES, true)) {
        return null;
    }

    // Determine type
    $type = 'file';
    if (str_starts_with($mime, 'image/')) $type = 'image';
    elseif (str_starts_with($mime, 'video/')) $type = 'video';

    // Create upload directory
    if (!is_dir(SS_MSG_UPLOAD_DIR)) {
        mkdir(SS_MSG_UPLOAD_DIR, 0755, true);
    }

    $ext = pathinfo($file['name'], PATHINFO_EXTENSION);
    $safe_name = bin2hex(random_bytes(16)) . '.' . strtolower($ext);
    $dest = SS_MSG_UPLOAD_DIR . $safe_name;

    if (!move_uploaded_file($file['tmp_name'], $dest)) {
        return null;
    }

    return [
        'file_path'  => 'uploads/messages/' . $safe_name,
        'file_name'  => basename($file['name']),
        'file_type'  => $mime,
        'file_size'  => $file['size'],
        'msg_type'   => $type,
    ];
}

/**
 * Save media record to database.
 */
function ss_save_message_media(mysqli $conn, int $message_id, array $media): bool {
    $stmt = $conn->prepare("INSERT INTO message_media (message_id, file_path, file_name, file_type, file_size) VALUES (?, ?, ?, ?, ?)");
    $stmt->bind_param('isssi', $message_id, $media['file_path'], $media['file_name'], $media['file_type'], $media['file_size']);
    $result = $stmt->execute();
    $stmt->close();
    return $result;
}
