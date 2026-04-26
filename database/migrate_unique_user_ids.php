<?php
/**
 * Migration script to generate unique_user_id for all existing users
 * This script should be run once to populate the unique_user_id column
 * Access: /database/migrate_unique_user_ids.php
 */

require_once '../config/config.php';
require_admin();

$db = Database::getInstance();
$conn = $db->getConnection();

// Check if column exists
$col_check = $conn->query("SHOW COLUMNS FROM users LIKE 'unique_user_id'");
if (!$col_check || $col_check->num_rows === 0) {
    die('Error: unique_user_id column does not exist in users table. Add it first to the schema.');
}

// Get all users without unique_user_id
$stmt = $conn->prepare("SELECT user_id, full_name FROM users WHERE unique_user_id IS NULL ORDER BY user_id ASC");
$stmt->execute();
$result = $stmt->get_result();
$users = [];
while ($row = $result->fetch_assoc()) {
    $users[] = $row;
}
$stmt->close();

if (count($users) === 0) {
    echo "All users already have unique_user_id assigned. No migration needed.";
    exit;
}

$migrated = 0;
$failed = 0;

foreach ($users as $user) {
    $user_id = $user['user_id'];
    $full_name = $user['full_name'] ?? '';
    
    // Generate unique User ID
    $unique_user_id = generate_unique_user_id($full_name, $user_id);
    
    // Update the user
    $update_stmt = $conn->prepare("UPDATE users SET unique_user_id = ? WHERE user_id = ?");
    if ($update_stmt) {
        $update_stmt->bind_param("si", $unique_user_id, $user_id);
        if ($update_stmt->execute()) {
            $migrated++;
        } else {
            $failed++;
            echo "Failed to update user {$user_id}<br>";
        }
        $update_stmt->close();
    } else {
        $failed++;
        echo "Failed to prepare statement for user {$user_id}<br>";
    }
}

echo "Migration completed!<br>";
echo "Migrated: {$migrated} users<br>";
echo "Failed: {$failed} users<br>";

// Log the migration
$admin_id = get_admin_id();
$action = "Migrated {$migrated} users with unique_user_id";
ss_admin_audit_log('user_migration', 'users', 'unique_user_id', ['migrated' => $migrated, 'failed' => $failed]);
?>
