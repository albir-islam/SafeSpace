<?php
/**
 * Admin Quick Message Handler
 * Allows admins to send messages to users through the regular inbox
 * Uses a special "Admin System" user account as the sender
 */

require_once '../config/config.php';

header('Content-Type: application/json');

if (!is_admin_logged_in()) {
    http_response_code(401);
    echo json_encode(['success' => false, 'error' => 'Not authenticated.']);
    exit;
}

$admin_id = (int)get_admin_id();
$user_id = (int)($_POST['user_id'] ?? 0);
$content = trim((string)($_POST['content'] ?? ''));

// Validate inputs
if ($user_id <= 0) {
    echo json_encode(['success' => false, 'error' => 'Invalid user ID.']);
    exit;
}

if ($content === '' || strlen($content) > 5000) {
    echo json_encode(['success' => false, 'error' => 'Message must be between 1 and 5000 characters.']);
    exit;
}

$conn = Database::getInstance()->getConnection();

// Verify user exists
$user_check = $conn->prepare("SELECT user_id, full_name FROM users WHERE user_id = ? AND is_active = 1 LIMIT 1");
if (!$user_check) {
    echo json_encode(['success' => false, 'error' => 'Database error.']);
    exit;
}

$user_check->bind_param('i', $user_id);
$user_check->execute();
$user_row = $user_check->get_result()->fetch_assoc();
$user_check->close();

if (!$user_row) {
    echo json_encode(['success' => false, 'error' => 'User not found or inactive.']);
    exit;
}

// Check if messaging tables exist
if (!function_exists('ss_db_table_exists')) {
    require_once __DIR__ . '/../config/config.php';
}

if (!ss_db_table_exists($conn, 'conversations') || !ss_db_table_exists($conn, 'messages')) {
    echo json_encode(['success' => false, 'error' => 'Messaging system not configured. Import database/migrations_messaging.sql.']);
    exit;
}

try {
    // Find or create system admin user for messaging
    $admin_system_user_id = 0;
    $system_user_email = 'admin@system.safespace.local';
    $system_user_name = 'SafeSpace Admin';
    
    $admin_user_check = $conn->prepare("
        SELECT user_id FROM users 
        WHERE email = ? LIMIT 1
    ");
    
    if ($admin_user_check) {
        $admin_user_check->bind_param('s', $system_user_email);
        $admin_user_check->execute();
        $check_result = $admin_user_check->get_result()->fetch_assoc();
        if ($check_result) {
            $admin_system_user_id = (int)$check_result['user_id'];
        }
        $admin_user_check->close();
    }
    
    // If system user doesn't exist, create it
    if ($admin_system_user_id <= 0) {
        $system_user_type = 'admin';
        $system_is_active = 1;
        $random_hash = hash('sha256', 'system_admin_' . time() . uniqid());
        $system_user_username = 'safespace_admin_system_' . uniqid();
        
        $create_admin_user = $conn->prepare("
            INSERT INTO users (username, email, full_name, password_hash, user_type, is_active)
            VALUES (?, ?, ?, ?, ?, ?)
        ");
        
        if (!$create_admin_user) {
            throw new Exception('Could not prepare system user creation: ' . $conn->error);
        }
        
        $create_admin_user->bind_param('sssssi', 
            $system_user_username,
            $system_user_email, 
            $system_user_name, 
            $random_hash, 
            $system_user_type, 
            $system_is_active
        );
        
        if (!$create_admin_user->execute()) {
            throw new Exception('Could not create system user: ' . $create_admin_user->error);
        }
        
        $admin_system_user_id = (int)$conn->insert_id;
        $create_admin_user->close();
        
        if ($admin_system_user_id <= 0) {
            throw new Exception('System user creation returned invalid ID');
        }
    }
    
    $now = date('Y-m-d H:i:s');
    $conversation_id = 0;
    
    // Check if conversation already exists between admin system user and recipient
    $conv_stmt = $conn->prepare("
        SELECT DISTINCT c.conversation_id
        FROM conversations c
        INNER JOIN conversation_participants p1 
            ON c.conversation_id = p1.conversation_id 
            AND p1.user_id = ?
        INNER JOIN conversation_participants p2 
            ON c.conversation_id = p2.conversation_id 
            AND p2.user_id = ?
        LIMIT 1
    ");
    
    if (!$conv_stmt) {
        throw new Exception('Could not prepare conversation check: ' . $conn->error);
    }
    
    $conv_stmt->bind_param('ii', $admin_system_user_id, $user_id);
    $conv_stmt->execute();
    $conv_result = $conv_stmt->get_result()->fetch_assoc();
    if ($conv_result) {
        $conversation_id = (int)$conv_result['conversation_id'];
    }
    $conv_stmt->close();
    
    // If no conversation exists, create one
    if ($conversation_id <= 0) {
        $create_conv = $conn->prepare("INSERT INTO conversations (created_at, last_message_at) VALUES (?, ?)");
        if (!$create_conv) {
            throw new Exception('Could not prepare conversation creation: ' . $conn->error);
        }
        
        $create_conv->bind_param('ss', $now, $now);
        if (!$create_conv->execute()) {
            throw new Exception('Could not create conversation: ' . $create_conv->error);
        }
        
        $conversation_id = (int)$conn->insert_id;
        $create_conv->close();
        
        if ($conversation_id <= 0) {
            throw new Exception('Conversation creation returned invalid ID');
        }
        
        // Add admin system user as first participant
        $add_p1 = $conn->prepare("INSERT INTO conversation_participants (conversation_id, user_id, joined_at) VALUES (?, ?, NOW())");
        if (!$add_p1) {
            throw new Exception('Could not prepare admin participant addition: ' . $conn->error);
        }
        $add_p1->bind_param('ii', $conversation_id, $admin_system_user_id);
        if (!$add_p1->execute()) {
            throw new Exception('Could not add admin to conversation: ' . $add_p1->error);
        }
        $add_p1->close();
        
        // Add recipient user as second participant
        $add_p2 = $conn->prepare("INSERT INTO conversation_participants (conversation_id, user_id, joined_at) VALUES (?, ?, NOW())");
        if (!$add_p2) {
            throw new Exception('Could not prepare user participant addition: ' . $conn->error);
        }
        $add_p2->bind_param('ii', $conversation_id, $user_id);
        if (!$add_p2->execute()) {
            throw new Exception('Could not add user to conversation: ' . $add_p2->error);
        }
        $add_p2->close();
    }
    
    // Insert message from admin system user
    $insert_msg = $conn->prepare("
        INSERT INTO messages (conversation_id, sender_id, content, message_type, created_at, is_deleted)
        VALUES (?, ?, ?, 'text', ?, 0)
    ");
    
    if (!$insert_msg) {
        throw new Exception('Could not prepare message insertion: ' . $conn->error);
    }
    
    $insert_msg->bind_param('iiss', $conversation_id, $admin_system_user_id, $content, $now);
    if (!$insert_msg->execute()) {
        throw new Exception('Could not insert message: ' . $insert_msg->error);
    }
    $insert_msg->close();
    
    // Update conversation last_message_at timestamp
    $update_conv = $conn->prepare("UPDATE conversations SET last_message_at = ? WHERE conversation_id = ?");
    if (!$update_conv) {
        throw new Exception('Could not prepare conversation update: ' . $conn->error);
    }
    $update_conv->bind_param('si', $now, $conversation_id);
    $update_conv->execute();
    $update_conv->close();
    
    echo json_encode([
        'success' => true, 
        'message' => 'Message sent successfully.',
        'conversation_id' => $conversation_id
    ]);
    
} catch (Exception $e) {
    echo json_encode([
        'success' => false, 
        'error' => $e->getMessage()
    ]);
}
