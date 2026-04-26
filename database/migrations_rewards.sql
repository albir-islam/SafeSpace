-- Safe Space Rewards Module Migration
-- Creates rewards-related schema without touching auth/core user tables.

CREATE TABLE IF NOT EXISTS user_profiles (
    user_id INT NOT NULL PRIMARY KEY,
    monthly_points INT NOT NULL DEFAULT 0,
    tier_status ENUM('Bronze','Silver','Gold') NOT NULL DEFAULT 'Bronze',
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT fk_user_profiles_user FOREIGN KEY (user_id) REFERENCES users(user_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS points_ledger (
    ledger_id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    action VARCHAR(120) NOT NULL,
    points INT NOT NULL,
    `timestamp` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    metadata_json TEXT NULL,
    INDEX idx_points_ledger_user_time (user_id, `timestamp`),
    INDEX idx_points_ledger_action (action),
    CONSTRAINT fk_points_ledger_user FOREIGN KEY (user_id) REFERENCES users(user_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS badges (
    badge_id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(100) NOT NULL,
    description TEXT NOT NULL,
    points_required INT NOT NULL,
    UNIQUE KEY uq_badges_name (name),
    INDEX idx_badges_points_required (points_required)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS user_badges (
    user_id INT NOT NULL,
    badge_id INT NOT NULL,
    earned_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (user_id, badge_id),
    INDEX idx_user_badges_earned_at (earned_at),
    CONSTRAINT fk_user_badges_user FOREIGN KEY (user_id) REFERENCES users(user_id) ON DELETE CASCADE,
    CONSTRAINT fk_user_badges_badge FOREIGN KEY (badge_id) REFERENCES badges(badge_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS rewards_catalog (
    reward_id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(120) NOT NULL,
    description TEXT NOT NULL,
    points_cost INT NOT NULL,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_rewards_catalog_name (name),
    INDEX idx_rewards_catalog_active (is_active, points_cost)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS reward_redemptions (
    redemption_id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    reward_id INT NOT NULL,
    points_spent INT NOT NULL,
    status ENUM('granted','pending','rejected') NOT NULL DEFAULT 'granted',
    granted_payload TEXT NULL,
    redeemed_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_reward_redemptions_user_time (user_id, redeemed_at),
    CONSTRAINT fk_reward_redemptions_user FOREIGN KEY (user_id) REFERENCES users(user_id) ON DELETE CASCADE,
    CONSTRAINT fk_reward_redemptions_reward FOREIGN KEY (reward_id) REFERENCES rewards_catalog(reward_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS reward_event_logs (
    event_id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
    user_id INT NULL,
    event_type VARCHAR(80) NOT NULL,
    message VARCHAR(255) NOT NULL,
    payload_json TEXT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_reward_event_logs_user_time (user_id, created_at),
    INDEX idx_reward_event_logs_type_time (event_type, created_at),
    CONSTRAINT fk_reward_event_logs_user FOREIGN KEY (user_id) REFERENCES users(user_id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO badges (name, description, points_required) VALUES
('First Spark', 'Earn your first reward point.', 1),
('Helpful Heart', 'Reach 250 lifetime points.', 250),
('Community Star', 'Reach 750 lifetime points.', 750),
('Guiding Light', 'Reach 1500 lifetime points.', 1500),
('Safe Space Legend', 'Reach 3000 lifetime points.', 3000)
ON DUPLICATE KEY UPDATE
description = VALUES(description),
points_required = VALUES(points_required);

INSERT INTO rewards_catalog (name, description, points_cost, is_active) VALUES
('Profile Highlight (7 days)', 'Highlighted profile card for one week.', 300, 1),
('Community Shout-out', 'Pinned recognition in community feed.', 500, 1),
('Priority Session Request', 'Priority flag for one professional session request.', 800, 1),
('Wellness Pack Voucher', 'Digital wellness resource pack.', 1200, 1)
ON DUPLICATE KEY UPDATE
description = VALUES(description),
points_cost = VALUES(points_cost),
is_active = VALUES(is_active);
