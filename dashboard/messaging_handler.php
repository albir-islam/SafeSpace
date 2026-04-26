<?php
/**
 * SafeSpace Messaging AJAX Handler
 * Handles: send, fetch, poll, delete, block, disable actions via JSON.
 */

require_once '../config/config.php';
require_once __DIR__ . '/messaging_lib.php';

header('Content-Type: application/json');

if (!is_logged_in()) {
    http_response_code(401);
    echo json_encode(['error' => 'Not authenticated.']);
    exit;
}

// Refresh user session data in case role/type changed (e.g., volunteer approval)
if (function_exists('refresh_user_session_from_db')) {
    refresh_user_session_from_db();
}

$user_id = (int)get_user_id();
$conn = Database::getInstance()->getConnection();

// Ensure messaging schema exists to avoid fatal errors when prepare() fails.
$__ss_required_tables = ['conversations', 'conversation_participants', 'messages'];
$__ss_missing_tables = [];
if (function_exists('ss_db_table_exists')) {
    foreach ($__ss_required_tables as $t) {
        if (!ss_db_table_exists($conn, $t)) {
            $__ss_missing_tables[] = $t;
        }
    }
}

if (!empty($__ss_missing_tables)) {
    http_response_code(500);
    echo json_encode([
        'error' => 'Messaging is not configured. Missing tables: ' . implode(', ', $__ss_missing_tables) . '. Import database/migrations_messaging.sql then retry.',
    ]);
    exit;
}

$action = $_POST['action'] ?? $_GET['action'] ?? '';

switch ($action) {

    /* ─── Fetch conversation list ─── */
    case 'get_conversations':
        $conversations = ss_get_conversations($conn, $user_id);
        $formatted = [];
        foreach ($conversations as $c) {
            $display = ss_signup_display_name(
                $c['other_full_name'] ?? null,
                (int)$c['other_user_id'],
                false // always show real name in DM context
            );
            $formatted[] = [
                'conversation_id' => (int)$c['conversation_id'],
                'other_user_id'   => (int)$c['other_user_id'],
                'other_name'      => $display,
                'other_avatar'    => $c['other_avatar'] ?? null,
                'other_user_type' => $c['other_user_type'] ?? '',
                'last_message'    => $c['last_message_type'] !== 'text'
                    ? '📎 Media' 
                    : mb_strimwidth($c['last_message_content'] ?? '', 0, 80, '…'),
                'last_time'       => $c['last_message_created_at'] ?? $c['last_message_at'],
                'unread_count'    => (int)($c['unread_count'] ?? 0),
            ];
        }
        echo json_encode(['conversations' => $formatted]);
        break;

    /* ─── Fetch messages for a conversation ─── */
    case 'get_messages':
        $conv_id = (int)($_GET['conversation_id'] ?? $_POST['conversation_id'] ?? 0);
        $before = (int)($_GET['before_id'] ?? 0);
        if ($conv_id <= 0 || !ss_is_conversation_participant($conn, $conv_id, $user_id)) {
            echo json_encode(['error' => 'Access denied.']);
            break;
        }

        // Determine the other participant for permission/status checks
        $other_user_id = 0;
        $pstmt = $conn->prepare("SELECT user_id FROM conversation_participants WHERE conversation_id = ? AND user_id != ? LIMIT 1");
        if ($pstmt) {
            $pstmt->bind_param('ii', $conv_id, $user_id);
            $pstmt->execute();
            $pr = $pstmt->get_result()->fetch_assoc();
            $pstmt->close();
            $other_user_id = (int)($pr['user_id'] ?? 0);
        }

        $perm = ['allowed' => true, 'reason' => ''];
        if ($other_user_id > 0) {
            $perm = ss_can_message($conn, $user_id, $other_user_id);
        }

        ss_mark_conversation_read($conn, $conv_id, $user_id);
        $messages = ss_get_messages($conn, $conv_id, 50, $before);
        $formatted = [];
        foreach ($messages as $m) {
            $formatted[] = [
                'message_id'  => (int)$m['message_id'],
                'sender_id'   => (int)$m['sender_id'],
                'is_me'       => ((int)$m['sender_id'] === $user_id),
                'sender_name' => ss_signup_display_name($m['full_name'] ?? null, (int)$m['sender_id'], false),
                'avatar'      => $m['profile_picture'] ?? null,
                'content'     => htmlspecialchars($m['content'] ?? '', ENT_QUOTES, 'UTF-8'),
                'type'        => $m['message_type'],
                'media_path'  => $m['media_path'] ?? null,
                'media_name'  => $m['media_name'] ?? null,
                'media_type'  => $m['media_type'] ?? null,
                'time'        => $m['created_at'],
            ];
        }
        echo json_encode([
            'messages' => $formatted,
            'messaging_allowed' => (bool)($perm['allowed'] ?? true),
            'messaging_reason'  => (string)($perm['reason'] ?? ''),
        ]);
        break;

    /* ─── Send a message ─── */
    case 'send_message':
        $to_user = (int)($_POST['to_user_id'] ?? 0);
        $content = trim($_POST['content'] ?? '');
        $conv_id = (int)($_POST['conversation_id'] ?? 0);

        // If we have a conversation_id, get the other user from it
        if ($conv_id > 0 && $to_user <= 0) {
            $pstmt = $conn->prepare("SELECT user_id FROM conversation_participants WHERE conversation_id = ? AND user_id != ? LIMIT 1");
            $pstmt->bind_param('ii', $conv_id, $user_id);
            $pstmt->execute();
            $pr = $pstmt->get_result()->fetch_assoc();
            $pstmt->close();
            $to_user = (int)($pr['user_id'] ?? 0);
        }

        if ($to_user <= 0) {
            echo json_encode(['error' => 'Invalid recipient.']);
            break;
        }

        // Permission check
        $perm = ss_can_message($conn, $user_id, $to_user);
        if (!$perm['allowed']) {
            echo json_encode(['error' => $perm['reason']]);
            break;
        }

        // Handle file upload if present
        $media = null;
        if (!empty($_FILES['media']) && $_FILES['media']['error'] === UPLOAD_ERR_OK) {
            $media = ss_handle_message_upload($_FILES['media']);
            if (!$media) {
                echo json_encode(['error' => 'File upload failed. Check file type and size (max 10MB).']);
                break;
            }
        }

        if ($content === '' && !$media) {
            echo json_encode(['error' => 'Message cannot be empty.']);
            break;
        }

        $conversation_id = ss_get_or_create_conversation($conn, $user_id, $to_user);
        if (!$conversation_id) {
            echo json_encode(['error' => 'Could not create conversation.']);
            break;
        }

        $msg_type = $media ? $media['msg_type'] : 'text';
        $msg_id = ss_send_message($conn, $conversation_id, $user_id, $content, $msg_type);
        if (!$msg_id) {
            echo json_encode(['error' => 'Failed to send message.']);
            break;
        }

        // Save media
        if ($media) {
            ss_save_message_media($conn, $msg_id, $media);
        }

        echo json_encode([
            'success'         => true,
            'message_id'      => $msg_id,
            'conversation_id' => $conversation_id,
        ]);
        break;

    /* ─── Poll for new messages (lightweight) ─── */
    case 'poll':
        $conv_id = (int)($_GET['conversation_id'] ?? 0);
        $after_id = (int)($_GET['after_id'] ?? 0);

        if ($conv_id <= 0 || !ss_is_conversation_participant($conn, $conv_id, $user_id)) {
            echo json_encode(['messages' => []]);
            break;
        }

        $stmt = $conn->prepare("
            SELECT m.*, u.username, u.full_name, u.profile_picture, u.user_type,
                   mm.file_path AS media_path, mm.file_name AS media_name, mm.file_type AS media_type
            FROM messages m
            JOIN users u ON u.user_id = m.sender_id
            LEFT JOIN message_media mm ON mm.message_id = m.message_id
            WHERE m.conversation_id = ? AND m.message_id > ? AND m.is_deleted = 0
            ORDER BY m.created_at ASC
            LIMIT 50
        ");
        $stmt->bind_param('ii', $conv_id, $after_id);
        $stmt->execute();
        $res = $stmt->get_result();
        $new_msgs = [];
        while ($row = $res->fetch_assoc()) {
            $new_msgs[] = [
                'message_id'  => (int)$row['message_id'],
                'sender_id'   => (int)$row['sender_id'],
                'is_me'       => ((int)$row['sender_id'] === $user_id),
                'sender_name' => ss_signup_display_name($row['full_name'] ?? null, (int)$row['sender_id'], false),
                'avatar'      => $row['profile_picture'] ?? null,
                'content'     => htmlspecialchars($row['content'] ?? '', ENT_QUOTES, 'UTF-8'),
                'type'        => $row['message_type'],
                'media_path'  => $row['media_path'] ?? null,
                'media_name'  => $row['media_name'] ?? null,
                'media_type'  => $row['media_type'] ?? null,
                'time'        => $row['created_at'],
            ];
        }
        $stmt->close();

        // Mark as read
        if (!empty($new_msgs)) {
            ss_mark_conversation_read($conn, $conv_id, $user_id);
        }

        // Also return total unread for badge
        $total_unread = ss_get_total_unread_count($conn, $user_id);

        echo json_encode(['messages' => $new_msgs, 'total_unread' => $total_unread]);
        break;

    /* ─── Get unread count (for sidebar badge) ─── */
    case 'unread_count':
        echo json_encode(['total_unread' => ss_get_total_unread_count($conn, $user_id)]);
        break;

    /* ─── Delete conversation (soft) ─── */
    case 'delete_conversation':
        $conv_id = (int)($_POST['conversation_id'] ?? 0);
        if ($conv_id > 0 && ss_is_conversation_participant($conn, $conv_id, $user_id)) {
            ss_delete_conversation($conn, $conv_id, $user_id);
            echo json_encode(['success' => true]);
        } else {
            echo json_encode(['error' => 'Invalid conversation.']);
        }
        break;

    /* ─── Block user ─── */
    case 'block_user':
        $target = (int)($_POST['target_user_id'] ?? 0);
        if ($target > 0 && $target !== $user_id) {
            ss_block_user($conn, $user_id, $target);
            echo json_encode(['success' => true]);
        } else {
            echo json_encode(['error' => 'Invalid user.']);
        }
        break;

    /* ─── Unblock user ─── */
    case 'unblock_user':
        $target = (int)($_POST['target_user_id'] ?? 0);
        if ($target > 0) {
            ss_unblock_user($conn, $user_id, $target);
            echo json_encode(['success' => true]);
        } else {
            echo json_encode(['error' => 'Invalid user.']);
        }
        break;

    /* ─── Professional: disable messaging from client ─── */
    case 'disable_messaging':
        if (!function_exists('is_professional') || !is_professional()) {
            echo json_encode(['error' => 'Only professionals can do this.']);
            break;
        }
        $client = (int)($_POST['client_user_id'] ?? 0);
        if ($client > 0) {
            ss_professional_disable_messaging($conn, $user_id, $client);
            echo json_encode(['success' => true]);
        } else {
            echo json_encode(['error' => 'Invalid client.']);
        }
        break;

    /* ─── Professional: re-enable messaging from client ─── */
    case 'enable_messaging':
        if (!function_exists('is_professional') || !is_professional()) {
            echo json_encode(['error' => 'Only professionals can do this.']);
            break;
        }
        $client = (int)($_POST['client_user_id'] ?? 0);
        if ($client > 0) {
            ss_professional_enable_messaging($conn, $user_id, $client);
            echo json_encode(['success' => true]);
        } else {
            echo json_encode(['error' => 'Invalid client.']);
        }
        break;

    /* ─── Start conversation (initiate from booking page etc.) ─── */
    case 'start_conversation':
        $to_user = (int)($_POST['to_user_id'] ?? 0);
        if ($to_user <= 0 || $to_user === $user_id) {
            echo json_encode(['error' => 'Invalid recipient.']);
            break;
        }
        $perm = ss_can_message($conn, $user_id, $to_user);
        if (!$perm['allowed']) {
            echo json_encode(['error' => $perm['reason']]);
            break;
        }
        $conv_id = ss_get_or_create_conversation($conn, $user_id, $to_user);
        echo json_encode(['success' => true, 'conversation_id' => $conv_id]);
        break;

    /* ─── Search users for messaging ─── */
    case 'search_users':
        $query = trim((string)($_GET['q'] ?? ''));
        if (strlen($query) < 2) {
            echo json_encode(['users' => []]);
            break;
        }

        // Check if unique_user_id column exists
        $columns = ss_db_columns($conn, 'users');
        $has_unique_user_id = isset($columns['unique_user_id']);

        // Search by name, email, username, or unique_user_id
        $like = '%' . $conn->real_escape_string($query) . '%';
        
        if ($has_unique_user_id) {
            $sql = "SELECT u.user_id, u.full_name, u.username, u.email, u.unique_user_id, u.user_type, u.is_active 
                    FROM users u 
                    WHERE u.is_active = 1 AND u.user_id != ? 
                    AND (u.full_name LIKE ? OR u.email LIKE ? OR u.username LIKE ? OR u.unique_user_id LIKE ?)
                    LIMIT 15";
            $stmt = $conn->prepare($sql);
            if ($stmt) {
                $stmt->bind_param('issss', $user_id, $like, $like, $like, $like);
            }
        } else {
            $sql = "SELECT u.user_id, u.full_name, u.username, u.email, u.user_type, u.is_active 
                    FROM users u 
                    WHERE u.is_active = 1 AND u.user_id != ? 
                    AND (u.full_name LIKE ? OR u.email LIKE ? OR u.username LIKE ?)
                    LIMIT 15";
            $stmt = $conn->prepare($sql);
            if ($stmt) {
                $stmt->bind_param('isss', $user_id, $like, $like, $like);
            }
        }

        $users = [];
        if ($stmt) {
            $stmt->execute();
            $result = $stmt->get_result();
            while ($row = $result->fetch_assoc()) {
                $found_user_id = (int)$row['user_id'];
                $perm = ss_can_message($conn, $user_id, $found_user_id);
                
                $display_name = ss_signup_display_name(
                    $row['full_name'] ?? null,
                    $found_user_id,
                    false
                );

                $users[] = [
                    'user_id' => $found_user_id,
                    'display_name' => $display_name,
                    'username' => $row['username'] ?? '',
                    'email' => $row['email'] ?? '',
                    'unique_user_id' => $row['unique_user_id'] ?? '',
                    'user_type' => $row['user_type'] ?? '',
                    'can_message' => $perm['allowed']
                ];
            }
            $stmt->close();
        }

        echo json_encode(['users' => $users]);
        break;

    default:
        echo json_encode(['error' => 'Unknown action.']);
}
