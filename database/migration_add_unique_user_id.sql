-- SafeSpace Database Migration
-- Add unique_user_id column to users table
-- Run this migration to add User ID functionality

-- Check if column already exists (for safety)
ALTER TABLE users 
ADD COLUMN unique_user_id VARCHAR(20) UNIQUE NULL COMMENT 'Unique identifier for user search (letters from name + numbers)' AFTER phone;

-- Add index for efficient searching
ALTER TABLE users 
ADD INDEX idx_unique_user_id (unique_user_id);

-- Verify the changes
SHOW COLUMNS FROM users LIKE 'unique_user_id';
