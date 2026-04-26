DROP DATABASE IF EXISTS safe_space_db;
CREATE DATABASE safe_space_db;
USE safe_space_db;

CREATE TABLE admins (
    admin_id INT AUTO_INCREMENT PRIMARY KEY,
    username VARCHAR(50) UNIQUE NOT NULL,
    email VARCHAR(100) UNIQUE NOT NULL,
    password_hash VARCHAR(255) NOT NULL,
    full_name VARCHAR(100) NOT NULL,
    role ENUM('super_admin', 'moderator', 'content_manager') DEFAULT 'moderator',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    last_login TIMESTAMP NULL,
    is_active BOOLEAN DEFAULT TRUE,
    INDEX idx_username (username), 
    INDEX idx_email (email)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE admin_audit_logs (
    audit_id BIGINT AUTO_INCREMENT PRIMARY KEY,
    admin_id INT NULL,
    action VARCHAR(100) NOT NULL,
    target_type VARCHAR(50) NULL,
    target_ref VARCHAR(80) NULL,
    metadata_json JSON NULL,
    ip_address VARCHAR(64) NULL,
    user_agent VARCHAR(255) NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (admin_id) REFERENCES admins(admin_id) ON DELETE SET NULL,
    INDEX idx_admin_created (admin_id, created_at),
    INDEX idx_action_created (action, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE platform_settings (
    setting_key VARCHAR(64) PRIMARY KEY,
    setting_value TEXT NULL,
    updated_by INT NULL,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (updated_by) REFERENCES admins(admin_id) ON DELETE SET NULL,
    INDEX idx_updated_at (updated_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE users (
    user_id INT AUTO_INCREMENT PRIMARY KEY,
    username VARCHAR(50) UNIQUE NOT NULL,
    email VARCHAR(100) UNIQUE NOT NULL,
    password_hash VARCHAR(255) NOT NULL,
    full_name VARCHAR(100) NULL,
    phone VARCHAR(30) NULL,
    user_type ENUM('patient', 'professional', 'volunteer', 'supporter', 'community_healer') NOT NULL,
    is_anonymous BOOLEAN DEFAULT TRUE,
    is_verified BOOLEAN DEFAULT FALSE,
    is_active BOOLEAN DEFAULT TRUE,
    profile_picture VARCHAR(255) NULL,
    bio TEXT NULL,
    date_of_birth DATE NULL,
    gender ENUM('male', 'female', 'non_binary', 'prefer_not_to_say', 'other') NULL,
    country VARCHAR(100) NULL,
    timezone VARCHAR(50) DEFAULT 'UTC',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    last_login TIMESTAMP NULL,
    email_verified_at TIMESTAMP NULL,
    verification_token VARCHAR(100) NULL,
    reset_token VARCHAR(100) NULL,
    reset_token_expiry TIMESTAMP NULL,
    INDEX idx_username (username),
    INDEX idx_email (email),
    INDEX idx_user_type (user_type),
    INDEX idx_is_active (is_active)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE user_health_metrics (
    user_id INT PRIMARY KEY,
    age_years INT NULL,
    height_cm DECIMAL(5,2) NULL,
    weight_kg DECIMAL(6,2) NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(user_id) ON DELETE CASCADE,
    INDEX idx_updated_at (updated_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE professionals (
    professional_id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT UNIQUE NOT NULL,
    full_name VARCHAR(100) NOT NULL,
    specialization VARCHAR(100) NOT NULL,
    license_number VARCHAR(50) NOT NULL,
    license_state VARCHAR(50) NULL,
    license_country VARCHAR(50) NOT NULL,
    degree VARCHAR(100) NOT NULL,
    years_of_experience INT DEFAULT 0,
    credentials TEXT NULL COMMENT 'JSON array of credentials',
    consultation_fee DECIMAL(10, 2) DEFAULT 0.00,
    bio_detailed TEXT NULL,
    languages_spoken VARCHAR(255) NULL COMMENT 'Comma-separated languages',
    availability_schedule TEXT NULL COMMENT 'JSON schedule object',
    is_accepting_patients BOOLEAN DEFAULT TRUE,
    verification_status ENUM('pending', 'verified', 'rejected') DEFAULT 'pending',
    verification_documents TEXT NULL COMMENT 'JSON array of document URLs',
    verified_at TIMESTAMP NULL,
    verified_by INT NULL COMMENT 'Admin ID who verified',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(user_id) ON DELETE CASCADE,
    INDEX idx_verification_status (verification_status),
    INDEX idx_specialization (specialization),
    INDEX idx_is_accepting (is_accepting_patients)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE professional_availability (
    id INT AUTO_INCREMENT PRIMARY KEY,
    professional_id INT NOT NULL COMMENT 'References users.user_id for professional accounts',
    day_of_week TINYINT NOT NULL COMMENT '1=Mon ... 7=Sun',
    start_time TIME NOT NULL,
    end_time TIME NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (professional_id) REFERENCES users(user_id) ON DELETE CASCADE,
    UNIQUE KEY uq_prof_slot (professional_id, day_of_week, start_time, end_time),
    INDEX idx_prof_day (professional_id, day_of_week)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE professional_sessions (
    session_id INT AUTO_INCREMENT PRIMARY KEY,
    professional_user_id INT NOT NULL,
    client_user_id INT NOT NULL,
    client_alias VARCHAR(32) NOT NULL,
    primary_concern VARCHAR(120) NULL,
    risk_level ENUM('low','medium','high','critical') DEFAULT 'low',
    preferred_session_type ENUM('call','video') DEFAULT 'video',
    preferred_duration_minutes INT DEFAULT 50,
    is_emergency BOOLEAN DEFAULT FALSE,
    scheduled_at DATETIME NULL,
    status ENUM('requested','accepted','declined','completed','cancelled','no_show') DEFAULT 'requested',
    private_notes TEXT NULL,
    risk_assessment ENUM('low','medium','high','critical') DEFAULT 'low',
    follow_up_required BOOLEAN DEFAULT FALSE,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (professional_user_id) REFERENCES users(user_id) ON DELETE CASCADE,
    FOREIGN KEY (client_user_id) REFERENCES users(user_id) ON DELETE CASCADE,
    INDEX idx_professional_status (professional_user_id, status),
    INDEX idx_professional_schedule (professional_user_id, scheduled_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE volunteers (
    volunteer_id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT UNIQUE NOT NULL,
    full_name VARCHAR(100) NOT NULL,
    age INT NULL,
    education_level VARCHAR(100) NULL,
    motivation TEXT NULL COMMENT 'Why they want to volunteer',
    lived_experience TEXT NULL COMMENT 'Personal mental health journey (optional)',
    availability_hours_per_week INT DEFAULT 5,
    preferred_support_areas VARCHAR(255) NULL COMMENT 'Comma-separated areas (anxiety, depression, etc.)',
    training_completed BOOLEAN DEFAULT FALSE,
    training_completion_date TIMESTAMP NULL,
    is_active_volunteer BOOLEAN DEFAULT FALSE,
    approval_status ENUM('pending', 'approved', 'rejected', 'suspended') DEFAULT 'pending',
    approved_at TIMESTAMP NULL,
    approved_by INT NULL COMMENT 'Admin ID who approved',
    background_check_status ENUM('not_started', 'in_progress', 'completed', 'failed') DEFAULT 'not_started',
    total_support_hours DECIMAL(10, 2) DEFAULT 0.00,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(user_id) ON DELETE CASCADE,
    INDEX idx_approval_status (approval_status),
    INDEX idx_is_active (is_active_volunteer),
    INDEX idx_training_completed (training_completed)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE volunteer_applications (
    application_id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    full_name VARCHAR(100) NOT NULL,
    education TEXT NULL,
    training_certifications TEXT NULL,
    trainee_organization VARCHAR(150) NULL,
    experience TEXT NULL,
    motivation TEXT NULL,
    document_paths TEXT NULL COMMENT 'JSON array of uploaded certificate/proof file paths',
    status ENUM('pending', 'approved', 'declined') DEFAULT 'pending',
    admin_notes TEXT NULL,
    reviewed_by INT NULL COMMENT 'Admin ID who reviewed',
    submitted_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    approved_at TIMESTAMP NULL,
    declined_at TIMESTAMP NULL,
    FOREIGN KEY (user_id) REFERENCES users(user_id) ON DELETE CASCADE,
    FOREIGN KEY (reviewed_by) REFERENCES admins(admin_id) ON DELETE SET NULL,
    INDEX idx_user_status (user_id, status),
    INDEX idx_status (status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE notifications (
    notification_id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    type VARCHAR(50) NOT NULL COMMENT 'volunteer_submitted, volunteer_approved, volunteer_declined, etc.',
    category ENUM('system','announcement','direct_message') NOT NULL DEFAULT 'system' COMMENT 'system|announcement|direct_message',
    batch_id VARCHAR(64) NULL COMMENT 'Groups a broadcast/bulk send into a single campaign',
    priority ENUM('low','medium','high') NOT NULL DEFAULT 'low',
    is_important BOOLEAN NOT NULL DEFAULT FALSE,
    scheduled_at DATETIME NULL,
    expires_at DATETIME NULL,
    sent_by_admin_id INT NULL,
    title VARCHAR(150) NOT NULL,
    message TEXT NOT NULL,
    is_read BOOLEAN DEFAULT FALSE,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    read_at TIMESTAMP NULL,
    FOREIGN KEY (user_id) REFERENCES users(user_id) ON DELETE CASCADE,
    FOREIGN KEY (sent_by_admin_id) REFERENCES admins(admin_id) ON DELETE SET NULL,
    INDEX idx_user_read (user_id, is_read),
    INDEX idx_category_read (category, is_read),
    INDEX idx_batch (batch_id),
    INDEX idx_schedule (scheduled_at, expires_at),
    INDEX idx_type (type)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE user_points (
    point_id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    total_points INT DEFAULT 0,
    tier_level ENUM('bronze', 'silver', 'gold') DEFAULT 'bronze',
    points_spent INT DEFAULT 0,
    last_activity_date DATE NULL,
    streak_days INT DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(user_id) ON DELETE CASCADE,
    INDEX idx_total_points (total_points),
    INDEX idx_tier_level (tier_level)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE user_badges (
    badge_id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    badge_name VARCHAR(100) NOT NULL,
    badge_description TEXT NULL,
    earned_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    badge_icon VARCHAR(255) NULL,
    FOREIGN KEY (user_id) REFERENCES users(user_id) ON DELETE CASCADE,
    INDEX idx_user_badge (user_id, badge_name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE activity_log (
    log_id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NULL,
    activity_type VARCHAR(50) NOT NULL,
    activity_description TEXT NULL,
    ip_address VARCHAR(45) NULL,
    user_agent TEXT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(user_id) ON DELETE SET NULL,
    INDEX idx_user_activity (user_id, created_at),
    INDEX idx_activity_type (activity_type)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE user_presence (
    presence_id BIGINT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    session_id VARCHAR(128) NOT NULL,
    first_seen TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    last_activity TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    last_path VARCHAR(255) NULL,
    ip_address VARCHAR(45) NULL,
    user_agent VARCHAR(255) NULL,
    UNIQUE KEY uq_session (session_id),
    INDEX idx_last_activity (last_activity),
    INDEX idx_user_last_activity (user_id, last_activity),
    FOREIGN KEY (user_id) REFERENCES users(user_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE mood_logs (
    mood_id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    mood_level TINYINT NOT NULL COMMENT '1–10 validated in app layer',
    mood_emoji VARCHAR(10) NULL,
    mood_label VARCHAR(50) NULL,
    notes TEXT NULL,
    activities VARCHAR(255) NULL COMMENT 'JSON array of activities',
    energy_level TINYINT NOT NULL DEFAULT 3 COMMENT '1–5 validated in app layer',
    stress_level TINYINT NOT NULL DEFAULT 5 COMMENT '1–10 validated in app layer',
    triggers VARCHAR(255) NULL COMMENT 'Comma-separated mood triggers',
    medication_taken BOOLEAN DEFAULT FALSE,
    logged_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(user_id) ON DELETE CASCADE,
    INDEX idx_user_mood (user_id, logged_at),
    INDEX idx_mood_level (mood_level)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE kids_accounts (
    kids_account_id INT AUTO_INCREMENT PRIMARY KEY,
    parent_user_id INT NOT NULL,
    username VARCHAR(50) NOT NULL,
    password_hash VARCHAR(255) NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    last_login TIMESTAMP NULL,
    UNIQUE KEY uq_kids_username (username),
    UNIQUE KEY uq_parent_account (parent_user_id),
    INDEX idx_parent (parent_user_id),
    FOREIGN KEY (parent_user_id) REFERENCES users(user_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE kids_children (
    child_id INT AUTO_INCREMENT PRIMARY KEY,
    kids_account_id INT NOT NULL,
    child_name VARCHAR(80) NOT NULL,
    child_age INT NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_kids_account (kids_account_id),
    FOREIGN KEY (kids_account_id) REFERENCES kids_accounts(kids_account_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE kids_mood_logs (
    kids_mood_id INT AUTO_INCREMENT PRIMARY KEY,
    child_id INT NOT NULL,
    mood_key VARCHAR(30) NOT NULL,
    mood_label VARCHAR(50) NOT NULL,
    mood_emoji VARCHAR(10) NOT NULL,
    notes TEXT NULL,
    logged_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_child_logged (child_id, logged_at),
    FOREIGN KEY (child_id) REFERENCES kids_children(child_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE kids_blog_posts (
    kids_post_id INT AUTO_INCREMENT PRIMARY KEY,
    title VARCHAR(200) NOT NULL,
    content MEDIUMTEXT NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    is_published BOOLEAN DEFAULT TRUE,
    INDEX idx_created (created_at),
    INDEX idx_published (is_published)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE kids_specialists (
    kids_specialist_id INT AUTO_INCREMENT PRIMARY KEY,
    full_name VARCHAR(120) NOT NULL,
    specialization VARCHAR(120) NOT NULL,
    bio TEXT NULL,
    location VARCHAR(120) NULL,
    contact_email VARCHAR(120) NULL,
    phone VARCHAR(50) NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_spec (specialization)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE kids_games (
    game_id INT AUTO_INCREMENT PRIMARY KEY,
    title VARCHAR(120) NOT NULL,
    description VARCHAR(255) NULL,
    difficulty_level INT NOT NULL DEFAULT 1,
    is_active BOOLEAN DEFAULT TRUE,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_active (is_active)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE kids_game_scores (
    score_id INT AUTO_INCREMENT PRIMARY KEY,
    child_id INT NOT NULL,
    game_id INT NOT NULL,
    score INT NOT NULL,
    achieved_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_game_score (game_id, score),
    INDEX idx_child_game (child_id, game_id),
    FOREIGN KEY (child_id) REFERENCES kids_children(child_id) ON DELETE CASCADE,
    FOREIGN KEY (game_id) REFERENCES kids_games(game_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE community_healers (
    healer_id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT UNIQUE NOT NULL,
    healing_level ENUM('beginner', 'experienced', 'master') DEFAULT 'beginner',
    total_people_helped INT DEFAULT 0,
    helpful_responses INT DEFAULT 0,
    rating DECIMAL(3, 2) DEFAULT 0.00,
    is_active BOOLEAN DEFAULT TRUE,
    badges_earned INT DEFAULT 0,
    total_points_earned INT DEFAULT 0,
    started_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(user_id) ON DELETE CASCADE,
    INDEX idx_healing_level (healing_level),
    INDEX idx_is_active (is_active),
    INDEX idx_rating (rating)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE forum_posts (
    post_id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    category VARCHAR(100) NOT NULL,
    title VARCHAR(255) NOT NULL,
    content LONGTEXT NOT NULL,
    is_encrypted BOOLEAN DEFAULT TRUE,
    view_count INT DEFAULT 0,
    reply_count INT DEFAULT 0,
    is_pinned BOOLEAN DEFAULT FALSE,
    is_locked BOOLEAN DEFAULT FALSE,
    status ENUM('published', 'draft', 'deleted', 'flagged') DEFAULT 'published',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(user_id) ON DELETE CASCADE,
    INDEX idx_category (category),
    INDEX idx_status (status),
    INDEX idx_created_at (created_at),
    INDEX idx_user_posts (user_id, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE forum_replies (
    reply_id INT AUTO_INCREMENT PRIMARY KEY,
    post_id INT NOT NULL,
    user_id INT NOT NULL,
    content LONGTEXT NOT NULL,
    is_encrypted BOOLEAN DEFAULT TRUE,
    is_helpful_marked BOOLEAN DEFAULT FALSE,
    helpful_count INT DEFAULT 0,
    status ENUM('published', 'deleted', 'flagged') DEFAULT 'published',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (post_id) REFERENCES forum_posts(post_id) ON DELETE CASCADE,
    FOREIGN KEY (user_id) REFERENCES users(user_id) ON DELETE CASCADE,
    INDEX idx_post_replies (post_id, created_at),
    INDEX idx_is_helpful (is_helpful_marked)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE forum_comment_replies (
    comment_reply_id INT AUTO_INCREMENT PRIMARY KEY,
    parent_reply_id INT NOT NULL,
    user_id INT NOT NULL,
    content LONGTEXT NOT NULL,
    is_encrypted BOOLEAN DEFAULT TRUE,
    status ENUM('published', 'deleted', 'flagged') DEFAULT 'published',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (parent_reply_id) REFERENCES forum_replies(reply_id) ON DELETE CASCADE,
    FOREIGN KEY (user_id) REFERENCES users(user_id) ON DELETE CASCADE,
    INDEX idx_parent_created (parent_reply_id, created_at),
    INDEX idx_status (status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE forum_post_reactions (
    reaction_id INT AUTO_INCREMENT PRIMARY KEY,
    post_id INT NOT NULL,
    user_id INT NOT NULL,
    reaction_type ENUM('like', 'celebrate', 'support', 'love', 'insightful', 'curious') NOT NULL DEFAULT 'like',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_post_user (post_id, user_id),
    INDEX idx_post_reaction (post_id, reaction_type),
    FOREIGN KEY (post_id) REFERENCES forum_posts(post_id) ON DELETE CASCADE,
    FOREIGN KEY (user_id) REFERENCES users(user_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE community_requests (
    request_id INT AUTO_INCREMENT PRIMARY KEY,
    requested_by_user_id INT NOT NULL,
    community_name VARCHAR(120) NOT NULL,
    focus_tag ENUM('support','awareness','recovery','learning','discussion') NOT NULL DEFAULT 'support',
    sensitivity_level ENUM('low','medium','high') NOT NULL DEFAULT 'medium',
    allow_anonymous_posts BOOLEAN DEFAULT FALSE,
    purpose_who_for TEXT NOT NULL,
    purpose_support_expected TEXT NOT NULL,
    why_needed TEXT NOT NULL,
    how_help TEXT NOT NULL,
    engagement_plan TEXT NOT NULL,
    safety_considerations TEXT NOT NULL,
    status ENUM('pending','approved','declined') DEFAULT 'pending',
    admin_notes TEXT NULL,
    reviewed_by INT NULL COMMENT 'Admin ID who reviewed',
    reviewed_at TIMESTAMP NULL,
    community_id INT NULL COMMENT 'Set when approved and community is created',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (requested_by_user_id) REFERENCES users(user_id) ON DELETE CASCADE,
    FOREIGN KEY (reviewed_by) REFERENCES admins(admin_id) ON DELETE SET NULL,
    INDEX idx_status_created (status, created_at),
    INDEX idx_requested_by (requested_by_user_id, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE communities (
    community_id INT AUTO_INCREMENT PRIMARY KEY,
    creator_user_id INT NOT NULL,
    name VARCHAR(120) NOT NULL,
    focus_tag ENUM('support','awareness','recovery','learning','discussion') NOT NULL DEFAULT 'support',
    sensitivity_level ENUM('low','medium','high') NOT NULL DEFAULT 'medium',
    allow_anonymous_posts BOOLEAN DEFAULT FALSE,
    purpose_who_for TEXT NOT NULL,
    purpose_support_expected TEXT NOT NULL,
    safety_considerations TEXT NULL,
    status ENUM('approved','archived') DEFAULT 'approved',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (creator_user_id) REFERENCES users(user_id) ON DELETE CASCADE,
    UNIQUE KEY uq_community_name (name),
    INDEX idx_status_created (status, created_at),
    INDEX idx_creator (creator_user_id, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE community_members (
    community_id INT NOT NULL,
    user_id INT NOT NULL,
    role ENUM('member','creator','volunteer') DEFAULT 'member',
    join_reason VARCHAR(160) NULL,
    joined_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (community_id, user_id),
    FOREIGN KEY (community_id) REFERENCES communities(community_id) ON DELETE CASCADE,
    FOREIGN KEY (user_id) REFERENCES users(user_id) ON DELETE CASCADE,
    INDEX idx_role (community_id, role),
    INDEX idx_joined (community_id, joined_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE community_posts (
    post_id INT AUTO_INCREMENT PRIMARY KEY,
    community_id INT NOT NULL,
    user_id INT NOT NULL,
    title VARCHAR(255) NOT NULL,
    content LONGTEXT NOT NULL,
    is_anonymous BOOLEAN DEFAULT FALSE,
    status ENUM('published','deleted','flagged') DEFAULT 'published',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    view_count INT DEFAULT 0,
    FOREIGN KEY (community_id) REFERENCES communities(community_id) ON DELETE CASCADE,
    FOREIGN KEY (user_id) REFERENCES users(user_id) ON DELETE CASCADE,
    INDEX idx_comm_created (community_id, created_at),
    INDEX idx_user_created (user_id, created_at),
    INDEX idx_status (status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE community_comments (
    comment_id INT AUTO_INCREMENT PRIMARY KEY,
    post_id INT NOT NULL,
    community_id INT NOT NULL,
    user_id INT NOT NULL,
    content LONGTEXT NOT NULL,
    is_anonymous BOOLEAN DEFAULT FALSE,
    is_highlighted BOOLEAN DEFAULT FALSE,
    status ENUM('published','deleted','flagged') DEFAULT 'published',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (post_id) REFERENCES community_posts(post_id) ON DELETE CASCADE,
    FOREIGN KEY (community_id) REFERENCES communities(community_id) ON DELETE CASCADE,
    FOREIGN KEY (user_id) REFERENCES users(user_id) ON DELETE CASCADE,
    INDEX idx_post_created (post_id, created_at),
    INDEX idx_comm_highlight (community_id, is_highlighted)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE community_comment_replies (
    reply_id INT AUTO_INCREMENT PRIMARY KEY,
    comment_id INT NOT NULL,
    community_id INT NOT NULL,
    user_id INT NOT NULL,
    content LONGTEXT NOT NULL,
    is_anonymous BOOLEAN DEFAULT FALSE,
    status ENUM('published','deleted','flagged') DEFAULT 'published',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (comment_id) REFERENCES community_comments(comment_id) ON DELETE CASCADE,
    FOREIGN KEY (community_id) REFERENCES communities(community_id) ON DELETE CASCADE,
    FOREIGN KEY (user_id) REFERENCES users(user_id) ON DELETE CASCADE,
    INDEX idx_comment_created (comment_id, created_at),
    INDEX idx_status (status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE community_reactions (
    reaction_id INT AUTO_INCREMENT PRIMARY KEY,
    community_id INT NOT NULL,
    user_id INT NOT NULL,
    target_type ENUM('post','comment') NOT NULL,
    target_id INT NOT NULL,
    reaction_type ENUM('like', 'celebrate', 'support', 'love', 'insightful', 'curious') NOT NULL DEFAULT 'support',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_comm_user_target (community_id, user_id, target_type, target_id),
    FOREIGN KEY (community_id) REFERENCES communities(community_id) ON DELETE CASCADE,
    FOREIGN KEY (user_id) REFERENCES users(user_id) ON DELETE CASCADE,
    INDEX idx_target_reaction (community_id, target_type, target_id, reaction_type)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE community_weekly_prompts (
    prompt_id INT AUTO_INCREMENT PRIMARY KEY,
    community_id INT NOT NULL,
    prompt_text VARCHAR(500) NOT NULL,
    week_start_date DATE NOT NULL,
    created_by_user_id INT NOT NULL,
    status ENUM('active','archived') DEFAULT 'active',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (community_id) REFERENCES communities(community_id) ON DELETE CASCADE,
    FOREIGN KEY (created_by_user_id) REFERENCES users(user_id) ON DELETE CASCADE,
    UNIQUE KEY uq_comm_week (community_id, week_start_date),
    INDEX idx_comm_status_created (community_id, status, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE community_reports (
    report_id INT AUTO_INCREMENT PRIMARY KEY,
    community_id INT NOT NULL,
    reporter_user_id INT NOT NULL,
    target_type ENUM('post','comment','reply') NOT NULL,
    target_id INT NOT NULL,
    reason ENUM('harassment','self_harm','hate','spam','misinformation','other') NOT NULL DEFAULT 'other',
    details TEXT NULL,
    status ENUM('pending','reviewed','escalated','closed') DEFAULT 'pending',
    reviewed_by INT NULL COMMENT 'Admin ID',
    creator_reviewed_by_user_id INT NULL COMMENT 'Community creator/volunteer user id',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (community_id) REFERENCES communities(community_id) ON DELETE CASCADE,
    FOREIGN KEY (reporter_user_id) REFERENCES users(user_id) ON DELETE CASCADE,
    FOREIGN KEY (reviewed_by) REFERENCES admins(admin_id) ON DELETE SET NULL,
    FOREIGN KEY (creator_reviewed_by_user_id) REFERENCES users(user_id) ON DELETE SET NULL,
    INDEX idx_comm_status (community_id, status, created_at),
    INDEX idx_status (status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE content_reports (
    report_id INT AUTO_INCREMENT PRIMARY KEY,
    content_type ENUM('forum_post','forum_reply','forum_comment_reply','community_post','community_comment','community_reply') NOT NULL,
    content_id INT NOT NULL,
    community_id INT NULL,
    reporter_user_id INT NOT NULL,
    reported_user_id INT NULL,
    category ENUM(
        'spam_misleading',
        'not_supportive',
        'hate_harassment',
        'misinformation',
        'self_harm',
        'sexual_inappropriate',
        'violent_abusive',
        'privacy_violation',
        'other'
    ) NOT NULL,
    other_explanation TEXT NULL,
    additional_context TEXT NULL,
    priority ENUM('low','medium','high','urgent') NOT NULL DEFAULT 'medium',
    status ENUM('pending','reviewed','action_taken','dismissed') DEFAULT 'pending',
    reviewed_by INT NULL COMMENT 'Admin ID',
    reviewed_at TIMESTAMP NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_reporter_content (reporter_user_id, content_type, content_id),
    INDEX idx_status_created (status, created_at),
    INDEX idx_content (content_type, content_id),
    INDEX idx_reported_user (reported_user_id, created_at),
    INDEX idx_community (community_id, created_at),
    FOREIGN KEY (reporter_user_id) REFERENCES users(user_id) ON DELETE CASCADE,
    FOREIGN KEY (reported_user_id) REFERENCES users(user_id) ON DELETE SET NULL,
    FOREIGN KEY (reviewed_by) REFERENCES admins(admin_id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE content_report_actions (
    action_id BIGINT AUTO_INCREMENT PRIMARY KEY,
    content_type ENUM('forum_post','forum_reply','forum_comment_reply','community_post','community_comment','community_reply') NOT NULL,
    content_id INT NOT NULL,
    community_id INT NULL,
    admin_id INT NULL,
    action ENUM('status_update','delete_content','flag_content','set_priority','dismiss','note','escalate_crisis') NOT NULL,
    from_status ENUM('pending','reviewed','action_taken','dismissed') NULL,
    to_status ENUM('pending','reviewed','action_taken','dismissed') NULL,
    priority ENUM('low','medium','high','urgent') NULL,
    notes TEXT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (admin_id) REFERENCES admins(admin_id) ON DELETE SET NULL,
    INDEX idx_content (content_type, content_id, community_id, created_at),
    INDEX idx_admin_created (admin_id, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE crisis_escalations (
    escalation_id BIGINT AUTO_INCREMENT PRIMARY KEY,
    content_type ENUM('forum_post','forum_reply','forum_comment_reply','community_post','community_comment','community_reply') NOT NULL,
    content_id INT NOT NULL,
    community_id INT NULL,
    source ENUM('content_report','manual') NOT NULL DEFAULT 'content_report',
    risk_level ENUM('low','medium','high','critical') NOT NULL DEFAULT 'high',
    status ENUM('open','in_progress','resolved') NOT NULL DEFAULT 'open',
    assigned_to INT NULL COMMENT 'Admin ID',
    admin_notes TEXT NULL,
    resolved_at TIMESTAMP NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (assigned_to) REFERENCES admins(admin_id) ON DELETE SET NULL,
    UNIQUE KEY uq_crisis_item (content_type, content_id, community_id),
    INDEX idx_status_created (status, created_at),
    INDEX idx_assigned (assigned_to, status, updated_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE community_volunteer_needs (
    need_id INT AUTO_INCREMENT PRIMARY KEY,
    community_id INT NOT NULL,
    requested_by_user_id INT NOT NULL,
    justification TEXT NOT NULL,
    status ENUM('pending','approved','declined') DEFAULT 'pending',
    admin_notes TEXT NULL,
    reviewed_by INT NULL COMMENT 'Admin ID',
    reviewed_at TIMESTAMP NULL,
    approved_at TIMESTAMP NULL,
    declined_at TIMESTAMP NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (community_id) REFERENCES communities(community_id) ON DELETE CASCADE,
    FOREIGN KEY (requested_by_user_id) REFERENCES users(user_id) ON DELETE CASCADE,
    FOREIGN KEY (reviewed_by) REFERENCES admins(admin_id) ON DELETE SET NULL,
    INDEX idx_comm_status_created (community_id, status, created_at),
    INDEX idx_status (status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE community_volunteer_applications (
    application_id INT AUTO_INCREMENT PRIMARY KEY,
    community_id INT NOT NULL,
    volunteer_user_id INT NOT NULL,
    message TEXT NULL,
    status ENUM('pending','approved','declined') DEFAULT 'pending',
    decided_by_user_id INT NULL COMMENT 'Creator user id',
    decided_at TIMESTAMP NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_comm_volunteer (community_id, volunteer_user_id),
    FOREIGN KEY (community_id) REFERENCES communities(community_id) ON DELETE CASCADE,
    FOREIGN KEY (volunteer_user_id) REFERENCES users(user_id) ON DELETE CASCADE,
    FOREIGN KEY (decided_by_user_id) REFERENCES users(user_id) ON DELETE SET NULL,
    INDEX idx_comm_status (community_id, status, created_at),
    INDEX idx_status (status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO admins (username, email, password_hash, full_name, role, is_active) 
VALUES 
    ('admin', 'admin@safespace.com', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'System Administrator', 'super_admin', TRUE),
    ('moderator1', 'moderator@safespace.com', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'Content Moderator', 'moderator', TRUE);

CREATE TABLE blog_posts (
    blog_id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    category VARCHAR(120) NOT NULL,
    title VARCHAR(255) NOT NULL,
    content LONGTEXT NOT NULL,
    is_professional_post BOOLEAN DEFAULT FALSE,
    view_count INT DEFAULT 0,
    comment_count INT DEFAULT 0,
    status ENUM('published', 'draft', 'deleted', 'flagged') DEFAULT 'published',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(user_id) ON DELETE CASCADE,
    INDEX idx_category (category),
    INDEX idx_status (status),
    INDEX idx_created_at (created_at),
    INDEX idx_user_blogs (user_id, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE blog_comments (
    comment_id INT AUTO_INCREMENT PRIMARY KEY,
    blog_id INT NOT NULL,
    user_id INT NOT NULL,
    content LONGTEXT NOT NULL,
    status ENUM('published', 'deleted', 'flagged') DEFAULT 'published',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (blog_id) REFERENCES blog_posts(blog_id) ON DELETE CASCADE,
    FOREIGN KEY (user_id) REFERENCES users(user_id) ON DELETE CASCADE,
    INDEX idx_blog_comments (blog_id, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE blog_post_reactions (
    reaction_id INT AUTO_INCREMENT PRIMARY KEY,
    blog_id INT NOT NULL,
    user_id INT NOT NULL,
    reaction_type ENUM('like', 'celebrate', 'support', 'love', 'insightful', 'curious') NOT NULL DEFAULT 'like',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_blog_user (blog_id, user_id),
    INDEX idx_blog_reaction (blog_id, reaction_type),
    FOREIGN KEY (blog_id) REFERENCES blog_posts(blog_id) ON DELETE CASCADE,
    FOREIGN KEY (user_id) REFERENCES users(user_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE mental_health_tests (
    test_id INT AUTO_INCREMENT PRIMARY KEY,
    test_name VARCHAR(100) NOT NULL,
    test_slug VARCHAR(100) UNIQUE NOT NULL,
    description TEXT NOT NULL,
    test_icon VARCHAR(50) NOT NULL,
    color_code VARCHAR(20) NOT NULL,
    instructions TEXT NOT NULL,
    ethical_disclaimer TEXT NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    is_active BOOLEAN DEFAULT TRUE,
    INDEX idx_test_slug (test_slug)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE test_questions (
    question_id INT AUTO_INCREMENT PRIMARY KEY,
    test_id INT NOT NULL,
    question_text VARCHAR(255) NOT NULL,
    question_number INT NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (test_id) REFERENCES mental_health_tests(test_id) ON DELETE CASCADE,
    INDEX idx_test_id (test_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE user_test_results (
    result_id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    test_id INT NOT NULL,
    total_score INT NOT NULL,
    result_category VARCHAR(50) NOT NULL,
    result_message TEXT NOT NULL,
    individual_answers JSON NULL,
    completed_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(user_id) ON DELETE CASCADE,
    FOREIGN KEY (test_id) REFERENCES mental_health_tests(test_id) ON DELETE CASCADE,
    INDEX idx_user_id (user_id),
    INDEX idx_test_id (test_id),
    INDEX idx_completed_at (completed_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO mental_health_tests (test_name, test_slug, description, test_icon, color_code, instructions, ethical_disclaimer) VALUES
(
    'Stress Level Test',
    'stress-test',
    'Assess your daily-life stress from workload, emotions, and environment',
    '⚠️',
    '#FF9800',
    'Answer the following 10 questions honestly based on how you''ve been feeling recently. There are no right or wrong answers.',
    'This assessment is not a medical diagnosis. It is intended for self-reflection only. If you feel distressed, please seek professional help.'
),
(
    'Anxiety Test',
    'anxiety-test',
    'Detect persistent worry, nervousness, and fear patterns',
    '😰',
    '#FFC107',
    'Answer the following 10 questions honestly based on how you''ve been feeling recently. There are no right or wrong answers.',
    'This assessment is not a medical diagnosis. It is intended for self-reflection only. If you feel distressed, please seek professional help.'
),
(
    'OCD Tendencies Test',
    'ocd-test',
    'Identify obsessive thoughts and compulsive behaviors (non-diagnostic)',
    '🔄',
    '#2196F3',
    'Answer the following 10 questions honestly based on how you''ve been feeling recently. There are no right or wrong answers.',
    'This assessment is not a medical diagnosis. It is intended for self-reflection only. If you feel distressed, please seek professional help.'
),
(
    'Depression Screening Test',
    'depression-test',
    'Screen emotional well-being and depressive symptoms',
    '😔',
    '#F44336',
    'Answer the following 10 questions honestly based on how you''ve been feeling recently. There are no right or wrong answers.',
    'This assessment is not a medical diagnosis. It is intended for self-reflection only. If you feel distressed, please seek professional help.'
);

INSERT INTO test_questions (test_id, question_number, question_text) VALUES
(1, 1, 'I feel overwhelmed by my daily responsibilities'),
(1, 2, 'I find it difficult to relax even during free time'),
(1, 3, 'I feel pressure to meet expectations'),
(1, 4, 'I feel tired even after resting'),
(1, 5, 'I get irritated over small issues'),
(1, 6, 'I worry about unfinished tasks'),
(1, 7, 'I feel mentally exhausted'),
(1, 8, 'I feel stressed thinking about the future'),
(1, 9, 'I have trouble focusing due to stress'),
(1, 10, 'I feel I have too many things to handle at once');

INSERT INTO test_questions (test_id, question_number, question_text) VALUES
(2, 1, 'I feel nervous without a clear reason'),
(2, 2, 'I worry excessively about future events'),
(2, 3, 'I feel restless or on edge'),
(2, 4, 'I experience sudden feelings of fear'),
(2, 5, 'My heart races when I feel anxious'),
(2, 6, 'I avoid situations due to fear'),
(2, 7, 'I overthink small problems'),
(2, 8, 'I feel tense most of the time'),
(2, 9, 'I struggle to control anxious thoughts'),
(2, 10, 'Anxiety interferes with my daily activities');

INSERT INTO test_questions (test_id, question_number, question_text) VALUES
(3, 1, 'I repeatedly check things (locks, switches, etc.)'),
(3, 2, 'I feel anxious if things are not arranged properly'),
(3, 3, 'I have thoughts that I can''t easily get rid of'),
(3, 4, 'I repeat actions to feel relieved'),
(3, 5, 'I feel uncomfortable with disorder'),
(3, 6, 'I overthink cleanliness or contamination'),
(3, 7, 'I feel a strong urge to do things a certain way'),
(3, 8, 'I repeat tasks even when unnecessary'),
(3, 9, 'I feel distress if routines are interrupted'),
(3, 10, 'These thoughts or behaviors take significant time');

INSERT INTO test_questions (test_id, question_number, question_text) VALUES
(4, 1, 'I feel sad or low most of the time'),
(4, 2, 'I have lost interest in activities I used to enjoy'),
(4, 3, 'I feel hopeless about the future'),
(4, 4, 'I struggle to find motivation'),
(4, 5, 'I feel worthless or guilty'),
(4, 6, 'I have trouble sleeping'),
(4, 7, 'I feel tired most days'),
(4, 8, 'I find it hard to concentrate'),
(4, 9, 'I feel emotionally numb'),
(4, 10, 'My mood affects my daily functioning');

DELIMITER //

CREATE TRIGGER after_user_insert
AFTER INSERT ON users
FOR EACH ROW
BEGIN
    INSERT INTO user_points (user_id, total_points, tier_level)
    VALUES (NEW.user_id, 0, 'bronze');
    
    INSERT INTO activity_log (user_id, activity_type, activity_description)
    VALUES (NEW.user_id, 'registration', CONCAT('New user registered as ', NEW.user_type));
END//

DELIMITER ;

INSERT INTO users (username, email, password_hash, full_name, user_type, is_anonymous, is_verified, is_active, bio, country, timezone)
VALUES
('ava_patient', 'ava.patient@example.com', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'Ava Patel', 'patient', TRUE, TRUE, TRUE, 'Trying to build steadier routines and ask for help sooner.', 'US', 'UTC'),
('noah_patient', 'noah.patient@example.com', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'Noah Kim', 'patient', TRUE, TRUE, TRUE, 'Working on anxiety management and sleep hygiene.', 'US', 'UTC'),
('mina_supporter', 'mina.supporter@example.com', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'Mina Rahman', 'supporter', FALSE, TRUE, TRUE, 'Here to support friends and learn healthier communication.', 'UK', 'UTC'),
('liam_patient', 'liam.patient@example.com', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'Liam Chen', 'patient', TRUE, TRUE, TRUE, 'Taking small steps: journaling, walks, and reaching out.', 'CA', 'UTC'),
('sam_volunteer', 'sam.volunteer@example.com', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'Sam Okoye', 'volunteer', FALSE, TRUE, TRUE, 'Peer support volunteer focusing on listening and validation.', 'NG', 'UTC'),
('dr_faye', 'dr.faye@example.com', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'Dr. Faye Morgan', 'professional', FALSE, TRUE, TRUE, 'Licensed therapist sharing practical, evidence-informed guidance.', 'US', 'UTC');

INSERT INTO professionals (user_id, full_name, specialization, license_number, license_state, license_country, degree, years_of_experience, verification_status)
SELECT u.user_id, 'Dr. Faye Morgan', 'Cognitive Behavioral Therapy (CBT)', 'LIC-FA-10293', 'CA', 'US', 'PhD Clinical Psychology', 9, 'verified'
FROM users u
WHERE u.username = 'dr_faye'
LIMIT 1;

INSERT IGNORE INTO communities (
    creator_user_id, name, focus_tag, sensitivity_level, allow_anonymous_posts,
    purpose_who_for, purpose_support_expected, safety_considerations, status, created_at
)
SELECT u.user_id,
       'Demo Community: Depression Support',
       'support','medium', TRUE,
       'People seeking peer support for low mood, burnout, and loss of interest.',
       'Gentle check-ins, coping ideas, and supportive listening. No medical advice.',
       'Be kind and non-judgmental. If you feel unsafe, use the Emergency page or local services.',
       'approved', (NOW() - INTERVAL 20 DAY)
FROM users u WHERE u.username = 'sam_volunteer'
UNION ALL
SELECT u.user_id,
       'Anxiety Reset Circle',
       'support','medium', TRUE,
       'People dealing with worry, panic spikes, and racing thoughts.',
       'Share coping tools, grounding ideas, and small wins from week to week.',
       'No harassment, no medical directives. If you feel in danger, contact local services.',
       'approved', (NOW() - INTERVAL 19 DAY)
FROM users u WHERE u.username = 'sam_volunteer'
UNION ALL
SELECT u.user_id,
       'OCD & Intrusive Thoughts',
       'awareness','high', TRUE,
       'People navigating intrusive thoughts, compulsions, and reassurance loops.',
       'Support, education, and peer strategies (not a substitute for therapy).',
       'Avoid sharing triggering details. Focus on support and coping steps.',
       'approved', (NOW() - INTERVAL 18 DAY)
FROM users u WHERE u.username = 'dr_faye'
UNION ALL
SELECT u.user_id,
       'Sleep & Reset Routine',
       'learning','low', TRUE,
       'Anyone trying to improve sleep and nighttime routines.',
       'Practical sleep hygiene, gentle accountability, and realistic routines.',
       'Be respectful. Keep advice practical and non-judgmental.',
       'approved', (NOW() - INTERVAL 17 DAY)
FROM users u WHERE u.username = 'noah_patient'
UNION ALL
SELECT u.user_id,
       'Burnout Recovery Lab',
       'recovery','medium', TRUE,
       'People experiencing burnout from work/school and constant pressure.',
       'Boundaries, recovery habits, pacing strategies, and supportive check-ins.',
       'No blame. Encourage rest and professional support when needed.',
       'approved', (NOW() - INTERVAL 16 DAY)
FROM users u WHERE u.username = 'liam_patient'
UNION ALL
SELECT u.user_id,
       'Grief & Loss Support',
       'support','high', TRUE,
       'People coping with grief, loss, and big life transitions.',
       'Compassionate listening, remembrance, and gentle support.',
       'Keep language sensitive. No graphic details. Offer support, not judgment.',
       'approved', (NOW() - INTERVAL 15 DAY)
FROM users u WHERE u.username = 'mina_supporter'
UNION ALL
SELECT u.user_id,
       'Social Anxiety Practice',
       'discussion','medium', TRUE,
       'People who want to practice social confidence in small, safe steps.',
       'Weekly challenges, gentle exposure ideas, and encouragement.',
       'No shaming. Celebrate small progress. Respect boundaries.',
       'approved', (NOW() - INTERVAL 14 DAY)
FROM users u WHERE u.username = 'ava_patient'
UNION ALL
SELECT u.user_id,
       'Trauma-Informed Grounding',
       'learning','high', FALSE,
       'People learning grounding skills and nervous-system regulation.',
       'Trauma-informed coping tools and safety planning resources.',
       'Avoid explicit trauma details. Focus on safety and supportive coping.',
       'approved', (NOW() - INTERVAL 13 DAY)
FROM users u WHERE u.username = 'dr_faye'
UNION ALL
SELECT u.user_id,
       'Mindful Habits & Routines',
       'learning','low', FALSE,
       'Anyone building mindful habits like journaling, walks, and hydration.',
       'Simple routines, tracking ideas, and encouragement.',
       'Keep it practical and kind. No perfectionism culture.',
       'approved', (NOW() - INTERVAL 12 DAY)
FROM users u WHERE u.username = 'sam_volunteer'
UNION ALL
SELECT u.user_id,
       'Student Stress Corner',
       'discussion','medium', TRUE,
       'Students balancing stress, exams, and life responsibilities.',
       'Study routines, stress coping, and peer support.',
       'Be respectful. Avoid harmful advice. Encourage rest and support.',
       'approved', (NOW() - INTERVAL 11 DAY)
FROM users u WHERE u.username = 'liam_patient';

INSERT IGNORE INTO community_members (community_id, user_id, role, join_reason)
SELECT c.community_id, u.user_id, 'creator', 'Seed creator'
FROM communities c JOIN users u ON u.username = 'sam_volunteer'
WHERE c.name IN ('Demo Community: Depression Support','Anxiety Reset Circle','Mindful Habits & Routines')
UNION ALL
SELECT c.community_id, u.user_id, 'creator', 'Seed creator'
FROM communities c JOIN users u ON u.username = 'dr_faye'
WHERE c.name IN ('OCD & Intrusive Thoughts','Trauma-Informed Grounding')
UNION ALL
SELECT c.community_id, u.user_id, 'creator', 'Seed creator'
FROM communities c JOIN users u ON u.username = 'noah_patient'
WHERE c.name IN ('Sleep & Reset Routine')
UNION ALL
SELECT c.community_id, u.user_id, 'creator', 'Seed creator'
FROM communities c JOIN users u ON u.username = 'liam_patient'
WHERE c.name IN ('Burnout Recovery Lab','Student Stress Corner')
UNION ALL
SELECT c.community_id, u.user_id, 'creator', 'Seed creator'
FROM communities c JOIN users u ON u.username = 'mina_supporter'
WHERE c.name IN ('Grief & Loss Support')
UNION ALL
SELECT c.community_id, u.user_id, 'creator', 'Seed creator'
FROM communities c JOIN users u ON u.username = 'ava_patient'
WHERE c.name IN ('Social Anxiety Practice');

INSERT IGNORE INTO community_members (community_id, user_id, role, join_reason)
SELECT c.community_id, u.user_id, 'member', 'Seed member'
FROM communities c
JOIN users u ON u.username = 'ava_patient'
WHERE c.name IN (
    'Demo Community: Depression Support','Anxiety Reset Circle','OCD & Intrusive Thoughts','Sleep & Reset Routine',
    'Burnout Recovery Lab','Grief & Loss Support','Social Anxiety Practice','Trauma-Informed Grounding',
    'Mindful Habits & Routines','Student Stress Corner'
);

INSERT IGNORE INTO community_members (community_id, user_id, role, join_reason)
SELECT c.community_id, u.user_id, 'member', 'Seed member'
FROM communities c
JOIN users u ON u.username = 'noah_patient'
WHERE c.name IN (
    'Demo Community: Depression Support','Anxiety Reset Circle','OCD & Intrusive Thoughts','Sleep & Reset Routine',
    'Burnout Recovery Lab','Grief & Loss Support','Social Anxiety Practice','Trauma-Informed Grounding',
    'Mindful Habits & Routines','Student Stress Corner'
);

INSERT IGNORE INTO community_members (community_id, user_id, role, join_reason)
SELECT c.community_id, u.user_id, 'member', 'Seed member'
FROM communities c
JOIN users u ON u.username = 'dr_faye'
WHERE c.name IN (
    'Demo Community: Depression Support','Anxiety Reset Circle','OCD & Intrusive Thoughts','Sleep & Reset Routine',
    'Burnout Recovery Lab','Grief & Loss Support','Social Anxiety Practice','Trauma-Informed Grounding',
    'Mindful Habits & Routines','Student Stress Corner'
);

INSERT INTO community_posts (community_id, user_id, title, content, is_anonymous, status, created_at, view_count)
SELECT c.community_id, u.user_id,
       'Hard to enjoy things I used to like',
       'I am not feeling excitement for hobbies lately. If you have been there, what helped you reconnect with enjoyment over time?',
       TRUE, 'published', (NOW() - INTERVAL 1 DAY), 34
FROM communities c JOIN users u ON u.username = 'ava_patient'
WHERE c.name = 'Demo Community: Depression Support'
LIMIT 1;

INSERT INTO community_posts (community_id, user_id, title, content, is_anonymous, status, created_at, view_count)
SELECT c.community_id, u.user_id,
       'Low energy and feeling stuck',
       'Some days it takes all my effort to do basic tasks. What is one tiny habit that helped you regain momentum when motivation is low?',
       TRUE, 'published', (NOW() - INTERVAL 3 DAY), 18
FROM communities c JOIN users u ON u.username = 'noah_patient'
WHERE c.name = 'Demo Community: Depression Support'
LIMIT 1;

INSERT INTO community_posts (community_id, user_id, title, content, is_anonymous, status, created_at, view_count)
SELECT c.community_id, u.user_id,
       'Panic spikes in the middle of the day',
       'When anxiety hits suddenly, what is your fastest grounding trick? I want something I can do at work without drawing attention.',
       TRUE, 'published', (NOW() - INTERVAL 2 DAY), 52
FROM communities c JOIN users u ON u.username = 'noah_patient'
WHERE c.name = 'Anxiety Reset Circle'
LIMIT 1;

INSERT INTO community_posts (community_id, user_id, title, content, is_anonymous, status, created_at, view_count)
SELECT c.community_id, u.user_id,
       'Reframing worry without forcing positivity',
       'A practical CBT approach: notice the thought, name the pattern, and choose a small action. What patterns do you catch most often (catastrophizing, mind-reading, etc.)?',
       FALSE, 'published', (NOW() - INTERVAL 6 DAY), 41
FROM communities c JOIN users u ON u.username = 'dr_faye'
WHERE c.name = 'Anxiety Reset Circle'
LIMIT 1;

INSERT INTO community_posts (community_id, user_id, title, content, is_anonymous, status, created_at, view_count)
SELECT c.community_id, u.user_id,
       'Intrusive thoughts feel so convincing',
       'How do you respond when your mind throws scary “what if” thoughts? I struggle not to engage or seek reassurance.',
       TRUE, 'published', (NOW() - INTERVAL 4 DAY), 27
FROM communities c JOIN users u ON u.username = 'ava_patient'
WHERE c.name = 'OCD & Intrusive Thoughts'
LIMIT 1;

INSERT INTO community_posts (community_id, user_id, title, content, is_anonymous, status, created_at, view_count)
SELECT c.community_id, u.user_id,
       'Night routine that actually sticks?',
       'I want a simple wind-down routine I can do even on busy nights. What are your “minimum viable” steps?',
       TRUE, 'published', (NOW() - INTERVAL 5 DAY), 22
FROM communities c JOIN users u ON u.username = 'noah_patient'
WHERE c.name = 'Sleep & Reset Routine'
LIMIT 1;

INSERT INTO community_posts (community_id, user_id, title, content, is_anonymous, status, created_at, view_count)
SELECT c.community_id, u.user_id,
       'Waking up at 3am with racing thoughts',
       'When I wake up in the middle of the night, my brain starts listing problems. How do you get back to sleep without scrolling?',
       TRUE, 'published', (NOW() - INTERVAL 8 DAY), 31
FROM communities c JOIN users u ON u.username = 'ava_patient'
WHERE c.name = 'Sleep & Reset Routine'
LIMIT 1;

INSERT INTO community_posts (community_id, user_id, title, content, is_anonymous, status, created_at, view_count)
SELECT c.community_id, u.user_id,
       'Burnout creeping back in',
       'I keep pushing through, then crashing. What boundaries helped you protect energy without feeling guilty?',
       TRUE, 'published', (NOW() - INTERVAL 7 DAY), 46
FROM communities c JOIN users u ON u.username = 'liam_patient'
WHERE c.name = 'Burnout Recovery Lab'
LIMIT 1;

INSERT INTO community_posts (community_id, user_id, title, content, is_anonymous, status, created_at, view_count)
SELECT c.community_id, u.user_id,
       'How to rest without feeling “lazy”',
       'I want to learn how to rest intentionally. What helped you see rest as necessary rather than failure?',
       FALSE, 'published', (NOW() - INTERVAL 9 DAY), 15
FROM communities c JOIN users u ON u.username = 'mina_supporter'
WHERE c.name = 'Burnout Recovery Lab'
LIMIT 1;

INSERT INTO community_posts (community_id, user_id, title, content, is_anonymous, status, created_at, view_count)
SELECT c.community_id, u.user_id,
       'Grief comes in waves',
       'Some days I feel okay and then something small triggers tears. How do you handle the waves without judging yourself?',
       TRUE, 'published', (NOW() - INTERVAL 10 DAY), 24
FROM communities c JOIN users u ON u.username = 'ava_patient'
WHERE c.name = 'Grief & Loss Support'
LIMIT 1;

INSERT INTO community_posts (community_id, user_id, title, content, is_anonymous, status, created_at, view_count)
SELECT c.community_id, u.user_id,
       'Tiny exposure idea for this week',
       'My goal: say hello to one person per day. What is your tiny exposure goal that feels challenging but doable?',
       TRUE, 'published', (NOW() - INTERVAL 2 DAY), 19
FROM communities c JOIN users u ON u.username = 'ava_patient'
WHERE c.name = 'Social Anxiety Practice'
LIMIT 1;

INSERT INTO community_posts (community_id, user_id, title, content, is_anonymous, status, created_at, view_count)
SELECT c.community_id, u.user_id,
       'After a conversation I replay everything',
       'I keep analyzing what I said and cringe. What helps you stop the replay loop?',
       TRUE, 'published', (NOW() - INTERVAL 6 DAY), 28
FROM communities c JOIN users u ON u.username = 'noah_patient'
WHERE c.name = 'Social Anxiety Practice'
LIMIT 1;

INSERT INTO community_posts (community_id, user_id, title, content, is_anonymous, status, created_at, view_count)
SELECT c.community_id, u.user_id,
       'Grounding: 5-4-3-2-1 but simpler',
       'If counting senses feels too much, try: feel your feet, name one color, sip water, slow exhale. What grounding steps work best for you?',
       FALSE, 'published', (NOW() - INTERVAL 5 DAY), 37
FROM communities c JOIN users u ON u.username = 'dr_faye'
WHERE c.name = 'Trauma-Informed Grounding'
LIMIT 1;

INSERT INTO community_posts (community_id, user_id, title, content, is_anonymous, status, created_at, view_count)
SELECT c.community_id, u.user_id,
       'Creating a “safe place” routine',
       'A routine can signal safety to the body: dim light, warm drink, familiar scent, gentle music. What elements help you feel safe?',
       FALSE, 'published', (NOW() - INTERVAL 11 DAY), 21
FROM communities c JOIN users u ON u.username = 'dr_faye'
WHERE c.name = 'Trauma-Informed Grounding'
LIMIT 1;

INSERT INTO community_posts (community_id, user_id, title, content, is_anonymous, status, created_at, view_count)
SELECT c.community_id, u.user_id,
       'One habit you are building this week',
       'Pick one small habit: 10-minute walk, journal 3 lines, drink water. Share your habit and your “fallback version” for hard days.',
       FALSE, 'published', (NOW() - INTERVAL 3 DAY), 14
FROM communities c JOIN users u ON u.username = 'sam_volunteer'
WHERE c.name = 'Mindful Habits & Routines'
LIMIT 1;

INSERT INTO community_posts (community_id, user_id, title, content, is_anonymous, status, created_at, view_count)
SELECT c.community_id, u.user_id,
       'Exam stress is making me freeze',
       'I stare at my notes and my brain shuts down. What helps you start when you feel overwhelmed?',
       TRUE, 'published', (NOW() - INTERVAL 1 DAY), 63
FROM communities c JOIN users u ON u.username = 'liam_patient'
WHERE c.name = 'Student Stress Corner'
LIMIT 1;

INSERT INTO community_posts (community_id, user_id, title, content, is_anonymous, status, created_at, view_count)
SELECT c.community_id, u.user_id,
       'Procrastination spiral',
       'When I avoid one task, everything piles up. What is your smallest “first step” rule to break the spiral?',
       TRUE, 'published', (NOW() - INTERVAL 4 DAY), 29
FROM communities c JOIN users u ON u.username = 'ava_patient'
WHERE c.name = 'Student Stress Corner'
LIMIT 1;

INSERT INTO community_posts (community_id, user_id, title, content, is_anonymous, status, created_at, view_count)
SELECT c.community_id, u.user_id,
       'Studying with compassion (not pressure)',
       'Try a 25-minute focus block, then a short reset. Progress > perfection. What study rhythm works for you?',
       FALSE, 'published', (NOW() - INTERVAL 12 DAY), 17
FROM communities c JOIN users u ON u.username = 'dr_faye'
WHERE c.name = 'Student Stress Corner'
LIMIT 1;

INSERT INTO forum_posts (user_id, category, title, content, is_encrypted, status, created_at)
SELECT u.user_id, 'Anxiety', 'Feeling tense for no clear reason',
'Has anyone found a simple way to calm down when anxiety hits without warning? I am trying breathing exercises but I still feel on edge. Any practical routines that helped you over time?',
TRUE, 'published', (NOW() - INTERVAL 14 DAY)
FROM users u WHERE u.username = 'ava_patient' LIMIT 1;

INSERT INTO forum_posts (user_id, category, title, content, is_encrypted, status, created_at)
SELECT u.user_id, 'Sleep', 'Trouble sleeping after stressful days',
'I notice that my thoughts keep looping at night. What are your best wind-down habits that actually stick? I am aiming for something realistic, not perfect.',
TRUE, 'published', (NOW() - INTERVAL 13 DAY)
FROM users u WHERE u.username = 'noah_patient' LIMIT 1;

INSERT INTO forum_posts (user_id, category, title, content, is_encrypted, status, created_at)
SELECT u.user_id, 'Work/School', 'Burnout creeping in again',
'I keep pushing through and then crash. How do you set boundaries when deadlines are constant? Looking for small changes I can start this week.',
TRUE, 'published', (NOW() - INTERVAL 12 DAY)
FROM users u WHERE u.username = 'liam_patient' LIMIT 1;

INSERT INTO forum_posts (user_id, category, title, content, is_encrypted, status, created_at)
SELECT u.user_id, 'General Support', 'Trying to be kinder to myself',
'I would like to reduce self-criticism and stop replaying mistakes. What helped you build self-compassion without feeling like you are making excuses?',
TRUE, 'published', (NOW() - INTERVAL 11 DAY)
FROM users u WHERE u.username = 'mina_supporter' LIMIT 1;

INSERT INTO forum_posts (user_id, category, title, content, is_encrypted, status, created_at)
SELECT u.user_id, 'Depression', 'Low energy and feeling stuck',
'Some days it takes all my effort to do basic tasks. What is one tiny habit that helped you regain momentum when motivation is low?',
TRUE, 'published', (NOW() - INTERVAL 10 DAY)
FROM users u WHERE u.username = 'ava_patient' LIMIT 1;

INSERT INTO forum_posts (user_id, category, title, content, is_encrypted, status, created_at)
SELECT u.user_id, 'Relationships', 'How to ask for support without guilt',
'I want to talk to my partner about how I feel, but I worry I am a burden. How do you start that conversation in a healthy way?',
TRUE, 'published', (NOW() - INTERVAL 9 DAY)
FROM users u WHERE u.username = 'noah_patient' LIMIT 1;

INSERT INTO forum_posts (user_id, category, title, content, is_encrypted, status, created_at)
SELECT u.user_id, 'Stress', 'Overthinking every decision',
'I second-guess myself constantly, even for small choices. If you have dealt with this, what helped you trust your judgment again?',
TRUE, 'published', (NOW() - INTERVAL 8 DAY)
FROM users u WHERE u.username = 'liam_patient' LIMIT 1;

INSERT INTO forum_posts (user_id, category, title, content, is_encrypted, status, created_at)
SELECT u.user_id, 'Self-Care', 'Self-care that is not expensive',
'What are your favorite low-cost self-care ideas that actually reduce stress? I am looking for options I can do at home.',
TRUE, 'published', (NOW() - INTERVAL 7 DAY)
FROM users u WHERE u.username = 'sam_volunteer' LIMIT 1;

INSERT INTO forum_posts (user_id, category, title, content, is_encrypted, status, created_at)
SELECT u.user_id, 'Anxiety', 'Panic-like symptoms while commuting',
'I sometimes feel my heart race on public transport. Any tips for grounding in the moment so I can get where I need to go?',
TRUE, 'published', (NOW() - INTERVAL 6 DAY)
FROM users u WHERE u.username = 'ava_patient' LIMIT 1;

INSERT INTO forum_posts (user_id, category, title, content, is_encrypted, status, created_at)
SELECT u.user_id, 'General Support', 'Checking in: what helped today?',
'Sharing a small win: I took a short walk and drank water. What is one thing that helped you today, even if it was small?',
TRUE, 'published', (NOW() - INTERVAL 5 DAY)
FROM users u WHERE u.username = 'mina_supporter' LIMIT 1;

INSERT INTO forum_posts (user_id, category, title, content, is_encrypted, status, created_at)
SELECT u.user_id, 'Sleep', 'Waking up too early',
'I wake up at 4–5am and cannot fall back asleep. Have you found a strategy that helps you return to sleep without spiraling?',
TRUE, 'published', (NOW() - INTERVAL 4 DAY)
FROM users u WHERE u.username = 'noah_patient' LIMIT 1;

INSERT INTO forum_posts (user_id, category, title, content, is_encrypted, status, created_at)
SELECT u.user_id, 'Relationships', 'Friends do not understand mental health days',
'I struggle to explain why I need to cancel plans sometimes. How do you communicate boundaries without losing friendships?',
TRUE, 'published', (NOW() - INTERVAL 3 DAY)
FROM users u WHERE u.username = 'liam_patient' LIMIT 1;

INSERT INTO forum_posts (user_id, category, title, content, is_encrypted, status, created_at)
SELECT u.user_id, 'Work/School', 'Imposter syndrome in a new role',
'I got a new role and now I feel like I will be exposed as not good enough. What helped you manage imposter thoughts?',
TRUE, 'published', (NOW() - INTERVAL 2 DAY)
FROM users u WHERE u.username = 'ava_patient' LIMIT 1;

INSERT INTO forum_posts (user_id, category, title, content, is_encrypted, status, created_at)
SELECT u.user_id, 'Stress', 'Too many tabs open in my brain',
'When everything feels urgent, I freeze. What planning methods help you prioritize without feeling overwhelmed?',
TRUE, 'published', (NOW() - INTERVAL 1 DAY)
FROM users u WHERE u.username = 'sam_volunteer' LIMIT 1;

INSERT INTO forum_posts (user_id, category, title, content, is_encrypted, status, created_at)
SELECT u.user_id, 'Depression', 'Hard to enjoy things I used to like',
'I am not feeling excitement for hobbies lately. If you have been there, what helped you reconnect with enjoyment over time?',
TRUE, 'published', (NOW() - INTERVAL 0 DAY)
FROM users u WHERE u.username = 'noah_patient' LIMIT 1;

INSERT INTO blog_posts (user_id, category, title, content, is_professional_post, status, created_at)
SELECT u.user_id, 'Self-Care & Habits', 'Small habits that reduce stress',
'I started with one habit: a 5-minute reset after lunch. I step away from screens, stretch, and name three things I can control today. It is simple, but it helps me return calmer.',
FALSE, 'published', (NOW() - INTERVAL 20 DAY)
FROM users u WHERE u.username = 'ava_patient' LIMIT 1;

INSERT INTO blog_posts (user_id, category, title, content, is_professional_post, status, created_at)
SELECT u.user_id, 'Sleep & Lifestyle', 'A realistic evening routine',
'I used to aim for a perfect routine and fail. Now I do a “minimum routine”: dim lights, one cup of tea, and write tomorrow’s top three tasks. Consistency beats intensity.',
FALSE, 'published', (NOW() - INTERVAL 19 DAY)
FROM users u WHERE u.username = 'noah_patient' LIMIT 1;

INSERT INTO blog_posts (user_id, category, title, content, is_professional_post, status, created_at)
SELECT u.user_id, 'Mindfulness & Meditation', 'Mindfulness for people who overthink',
'If sitting still makes your mind louder, try mindful movement. A slow walk and focusing on sounds or footsteps can be easier than silent meditation.',
FALSE, 'published', (NOW() - INTERVAL 18 DAY)
FROM users u WHERE u.username = 'liam_patient' LIMIT 1;

INSERT INTO blog_posts (user_id, category, title, content, is_professional_post, status, created_at)
SELECT u.user_id, 'Relationships & Family', 'How I started asking for support',
'I practiced one sentence: “I don’t need you to fix it, I just need you to listen.” It reduced my fear of being a burden and made conversations clearer.',
FALSE, 'published', (NOW() - INTERVAL 17 DAY)
FROM users u WHERE u.username = 'mina_supporter' LIMIT 1;

INSERT INTO blog_posts (user_id, category, title, content, is_professional_post, status, created_at)
SELECT u.user_id, 'Stress & Burnout', 'Noticing burnout early',
'For me, burnout starts with irritability and skipping meals. I made a checklist of early warning signs and set reminders to take short breaks before I crash.',
FALSE, 'published', (NOW() - INTERVAL 16 DAY)
FROM users u WHERE u.username = 'sam_volunteer' LIMIT 1;

INSERT INTO blog_posts (user_id, category, title, content, is_professional_post, status, created_at)
SELECT u.user_id, 'Anxiety & Worry', 'My “worry window” experiment',
'I set a 10-minute slot each day to write worries down. Outside that time, I tell myself: “Not now, later.” It does not erase anxiety, but it contains it.',
FALSE, 'published', (NOW() - INTERVAL 15 DAY)
FROM users u WHERE u.username = 'ava_patient' LIMIT 1;

INSERT INTO blog_posts (user_id, category, title, content, is_professional_post, status, created_at)
SELECT u.user_id, 'Depression & Mood', 'Doing the next smallest thing',
'When everything feels heavy, I focus on the next smallest action: open the curtains, drink water, sit up. Momentum builds from tiny, repeatable steps.',
FALSE, 'published', (NOW() - INTERVAL 14 DAY)
FROM users u WHERE u.username = 'noah_patient' LIMIT 1;

INSERT INTO blog_posts (user_id, category, title, content, is_professional_post, status, created_at)
SELECT u.user_id, 'Self-Care & Habits', 'A gentle checklist for hard days',
'My checklist is short: eat something, hydrate, shower or wash face, text one person, and step outside. If I do two items, I count it as progress.',
FALSE, 'published', (NOW() - INTERVAL 13 DAY)
FROM users u WHERE u.username = 'liam_patient' LIMIT 1;

INSERT INTO blog_posts (user_id, category, title, content, is_professional_post, status, created_at)
SELECT u.user_id, 'Recovery Stories', 'What helped me stay consistent',
'I stopped trying to change everything at once. I picked one habit per month. The slow pace felt boring, but it actually worked.',
FALSE, 'published', (NOW() - INTERVAL 12 DAY)
FROM users u WHERE u.username = 'mina_supporter' LIMIT 1;

INSERT INTO blog_posts (user_id, category, title, content, is_professional_post, status, created_at)
SELECT u.user_id, 'Sleep & Lifestyle', 'Phone settings that improved sleep',
'I set my phone to grayscale at night and moved social apps off the home screen. It reduced doomscrolling and made it easier to put the phone down.',
FALSE, 'published', (NOW() - INTERVAL 11 DAY)
FROM users u WHERE u.username = 'sam_volunteer' LIMIT 1;

INSERT INTO blog_posts (user_id, category, title, content, is_professional_post, status, created_at)
SELECT u.user_id, 'Relationships & Family', 'Boundaries: a simple script',
'I use: “I can’t do that today, but I can do X.” Offering an alternative helps me feel less guilty while still protecting my energy.',
FALSE, 'published', (NOW() - INTERVAL 10 DAY)
FROM users u WHERE u.username = 'ava_patient' LIMIT 1;

INSERT INTO blog_posts (user_id, category, title, content, is_professional_post, status, created_at)
SELECT u.user_id, 'Mindfulness & Meditation', 'Breathing that works for me',
'I prefer box breathing: inhale 4, hold 4, exhale 4, hold 4. I do three rounds and then check if my shoulders dropped even a little.',
FALSE, 'published', (NOW() - INTERVAL 9 DAY)
FROM users u WHERE u.username = 'noah_patient' LIMIT 1;

INSERT INTO blog_posts (user_id, category, title, content, is_professional_post, status, created_at)
SELECT u.user_id, 'Stress & Burnout', 'Reducing overwhelm with a “done list”',
'Instead of only tracking tasks, I track what I completed. It gives my brain evidence of progress and reduces the feeling that nothing changes.',
FALSE, 'published', (NOW() - INTERVAL 8 DAY)
FROM users u WHERE u.username = 'liam_patient' LIMIT 1;

INSERT INTO blog_posts (user_id, category, title, content, is_professional_post, status, created_at)
SELECT u.user_id, 'Kids & Teen Mental Health', 'Supporting a younger sibling',
'I learned to listen first and avoid immediate advice. Asking “Do you want help, comfort, or space?” made conversations safer and calmer.',
FALSE, 'published', (NOW() - INTERVAL 7 DAY)
FROM users u WHERE u.username = 'mina_supporter' LIMIT 1;

INSERT INTO blog_posts (user_id, category, title, content, is_professional_post, status, created_at)
SELECT u.user_id, 'Therapy & Counseling', 'How I prepared for my first session',
'I wrote down three goals and a few examples of what I was struggling with. It helped me feel less nervous and made the first session more focused.',
FALSE, 'published', (NOW() - INTERVAL 6 DAY)
FROM users u WHERE u.username = 'sam_volunteer' LIMIT 1;

INSERT INTO blog_posts (user_id, category, title, content, is_professional_post, status, created_at)
SELECT u.user_id, 'Professional Insights', 'A practical grounding routine in 60 seconds',
'Try the 5-4-3-2-1 method: name 5 things you see, 4 you feel, 3 you hear, 2 you smell, and 1 you taste. Pair it with slow exhales to downshift your nervous system.',
TRUE, 'published', (NOW() - INTERVAL 5 DAY)
FROM users u WHERE u.username = 'dr_faye' LIMIT 1;

INSERT INTO blog_posts (user_id, category, title, content, is_professional_post, status, created_at)
SELECT u.user_id, 'Professional Insights', 'Thoughts vs facts: a CBT mini-exercise',
'Write one anxious thought, then write the evidence for and against it. End with a balanced statement that is realistic, not overly positive. Repeat daily to build the skill.',
TRUE, 'published', (NOW() - INTERVAL 4 DAY)
FROM users u WHERE u.username = 'dr_faye' LIMIT 1;

INSERT INTO blog_posts (user_id, category, title, content, is_professional_post, status, created_at)
SELECT u.user_id, 'Professional Insights', 'Sleep basics that actually matter',
'If you only change two things: keep a consistent wake time and get morning light within an hour of waking. These anchor your body clock and often improve sleep quality.',
TRUE, 'published', (NOW() - INTERVAL 3 DAY)
FROM users u WHERE u.username = 'dr_faye' LIMIT 1;

INSERT INTO blog_posts (user_id, category, title, content, is_professional_post, status, created_at)
SELECT u.user_id, 'Professional Insights', 'Behavioral activation: starting when motivation is low',
'Motivation often follows action. Pick a 2-minute task that matches your values (tidy one surface, step outside, text a friend). Track the action, not the mood.',
TRUE, 'published', (NOW() - INTERVAL 2 DAY)
FROM users u WHERE u.username = 'dr_faye' LIMIT 1;

INSERT INTO blog_posts (user_id, category, title, content, is_professional_post, status, created_at)
SELECT u.user_id, 'Professional Insights', 'A calmer way to set boundaries',
'Use a clear, respectful boundary plus a brief reason: “I can’t take calls after 9pm because I’m protecting sleep.” Then offer an alternative time when possible.',
TRUE, 'published', (NOW() - INTERVAL 1 DAY)
FROM users u WHERE u.username = 'dr_faye' LIMIT 1;

SHOW TABLES LIKE 'user_presence';

SHOW TABLES LIKE 'admins';

SELECT admin_id, username, email, password_hash, full_name, role, is_active FROM admins WHERE username = 'admin';

SELECT admin_id, username, email, role, is_active FROM admins;

UPDATE admins SET is_active = 0 WHERE admin_id = ?;

UPDATE admins SET is_active = 1 WHERE admin_id = ?;

UPDATE admins SET role = ? WHERE admin_id = ?;

SELECT a.admin_id, a.username, a.email, a.full_name, a.role, a.is_active, a.created_at, a.last_login FROM admins a;

SHOW TABLES LIKE '{$safe}';

SELECT user_id FROM users WHERE is_active = 1 AND user_type = ?;

SELECT blog_id, title, category, content, status, is_professional_post FROM blog_posts WHERE blog_id = ? LIMIT 1;

UPDATE blog_posts SET title = ?, category = ?, content = ?, status = ? WHERE blog_id = ?;

UPDATE blog_posts SET status = 'deleted' WHERE blog_id = ?;

SELECT bp.blog_id, bp.title, bp.category, bp.status, bp.created_at, bp.is_professional_post,
           u.username, u.user_type
    FROM blog_posts bp
    JOIN users u ON bp.user_id = u.user_id
    WHERE bp.status = ?;

SELECT * FROM community_requests WHERE request_id = ? LIMIT 1;

INSERT INTO communities (
                            creator_user_id, name, focus_tag, sensitivity_level, allow_anonymous_posts,
                            purpose_who_for, purpose_support_expected, safety_considerations, status
                        ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'approved');

INSERT INTO community_members (community_id, user_id, role) VALUES (?, ?, 'creator');

UPDATE community_requests SET status='approved', reviewed_by=?, reviewed_at=NOW(), admin_notes=?, community_id=? WHERE request_id=?;

UPDATE community_requests SET status='declined', reviewed_by=?, reviewed_at=NOW(), admin_notes=? WHERE request_id=?;

SELECT r.*, u.username, u.full_name
     FROM community_requests r
     JOIN users u ON u.user_id = r.requested_by_user_id;

SELECT n.*, c.name AS community_name
             FROM community_volunteer_needs n
             JOIN communities c ON c.community_id = n.community_id
             WHERE n.need_id = ? LIMIT 1;

UPDATE community_volunteer_needs SET status='approved', reviewed_by=?, reviewed_at=NOW(), approved_at=NOW(), admin_notes=? WHERE need_id=?;

UPDATE community_volunteer_needs SET status='declined', reviewed_by=?, reviewed_at=NOW(), declined_at=NOW(), admin_notes=? WHERE need_id=?;

SELECT n.*, c.name AS community_name, u.username, u.full_name,
            (SELECT COUNT(*) FROM community_volunteer_applications a WHERE a.community_id = n.community_id AND a.status = 'pending') AS pending_apps
     FROM community_volunteer_needs n
     JOIN communities c ON c.community_id = n.community_id
     JOIN users u ON u.user_id = n.requested_by_user_id
     WHERE n.status = ?
     ORDER BY n.created_at DESC;

SELECT COUNT(*) AS c FROM admins;

SELECT COUNT(*) AS c FROM users;

SELECT COUNT(*) AS c FROM users WHERE user_type = 'professional';

SELECT COUNT(*) AS c FROM users WHERE user_type = 'volunteer';

SELECT COUNT(*) AS c FROM forum_posts WHERE status <> 'deleted';

SELECT COUNT(*) AS c FROM blog_posts WHERE status <> 'deleted';

SELECT COUNT(*) AS c FROM content_reports WHERE status = 'pending';

SELECT COUNT(*) AS c FROM community_requests WHERE (status = 'pending' OR status IS NULL);

SELECT user_id, full_name, username, email, user_type FROM users WHERE user_id = ? AND user_type = ? LIMIT 1;

SELECT user_id, full_name, username, email, user_type FROM users WHERE user_id = ? LIMIT 1;

SELECT user_id, full_name, username, email, user_type FROM users WHERE email = ? AND user_type = ? LIMIT 1;

SELECT user_id, full_name, username, email, user_type FROM users WHERE email = ? LIMIT 1;

SELECT post_id, title, category, content, status FROM forum_posts WHERE post_id = ? LIMIT 1;

UPDATE forum_posts SET title = ?, category = ?, content = ?, status = ? WHERE post_id = ?;

UPDATE forum_posts SET status = 'deleted' WHERE post_id = ?;

SELECT fp.post_id, fp.title, fp.category, fp.status, fp.created_at,
           u.username, u.user_type
    FROM forum_posts fp
    JOIN users u ON fp.user_id = u.user_id
    WHERE fp.status = ?;

SHOW TABLES LIKE 'content_reports';

UPDATE content_reports SET status = ?, reviewed_by = ?, reviewed_at = NOW() WHERE content_type = ? AND content_id = ? AND (community_id <=> ?);

UPDATE forum_replies SET status = 'deleted' WHERE reply_id = ?;

UPDATE forum_comment_replies SET status = 'deleted' WHERE comment_reply_id = ?;

UPDATE community_posts SET status = 'deleted' WHERE post_id = ? AND community_id = ?;

UPDATE community_comments SET status = 'deleted' WHERE comment_id = ? AND community_id = ?;

UPDATE community_comment_replies SET status = 'deleted' WHERE reply_id = ? AND community_id = ?;

UPDATE forum_posts SET status = 'flagged' WHERE post_id = ?;

UPDATE forum_replies SET status = 'flagged' WHERE reply_id = ?;

UPDATE forum_comment_replies SET status = 'flagged' WHERE comment_reply_id = ?;

UPDATE community_posts SET status = 'flagged' WHERE post_id = ? AND community_id = ?;

UPDATE community_comments SET status = 'flagged' WHERE comment_id = ? AND community_id = ?;

UPDATE community_comment_replies SET status = 'flagged' WHERE reply_id = ? AND community_id = ?;

SELECT COUNT(*) AS c FROM content_reports;

SELECT
        g.content_type,
        g.content_id,
        g.community_id,
        g.report_count,
        g.reporters_count,
        g.categories_used,
        g.last_reported_at,
        lr.category AS last_category,
        lr.other_explanation AS last_other_explanation,
        lr.additional_context AS last_additional_context,
        u.username AS last_reporter_username,
        a.username AS reviewed_by_name,
        lr.status AS status,
        lr.reviewed_at AS reviewed_at,
        fp.title AS forum_title,
        fp.content AS forum_content,
        fp.status AS forum_status,
        cp.title AS community_title,
        cp.content AS community_content,
        cp.status AS community_status
    FROM (
        SELECT
            content_type,
            content_id,
            community_id,
            COUNT(*) AS report_count,
            COUNT(DISTINCT reporter_user_id) AS reporters_count,
            GROUP_CONCAT(DISTINCT category ORDER BY category SEPARATOR ', ') AS categories_used,
            MAX(created_at) AS last_reported_at
        FROM content_reports;

UPDATE users SET is_active = 0 WHERE user_id = ?;

UPDATE users SET is_active = 1 WHERE user_id = ?;

SELECT user_id FROM professionals WHERE user_id = ? LIMIT 1;

UPDATE users SET user_type = ? WHERE user_id = ?;

SELECT username, full_name FROM users WHERE user_id = ? LIMIT 1;

UPDATE users SET user_type = 'volunteer', is_active = 1 WHERE user_id = ?;

SELECT volunteer_id FROM volunteers WHERE user_id = ? LIMIT 1;

UPDATE volunteers SET full_name = COALESCE(NULLIF(?, ''), full_name), approval_status = 'approved', is_active_volunteer = TRUE, approved_at = COALESCE(approved_at, NOW()), approved_by = ? WHERE user_id = ?;

INSERT INTO volunteers (user_id, full_name, approval_status, is_active_volunteer, approved_at, approved_by) VALUES (?, ?, 'approved', TRUE, NOW(), ?);

UPDATE users SET user_type = 'professional', is_active = 1 WHERE user_id = ?;

UPDATE professionals SET verification_status = 'verified', verified_at = COALESCE(verified_at, NOW()), verified_by = ? WHERE user_id = ?;

SELECT u.*, v.approval_status AS volunteer_approval_status, v.is_active_volunteer, v.approved_at, v.approved_by,
            p.specialization, p.license_number, p.license_country, p.verification_status AS professional_verification_status, p.verified_at, p.verified_by
     FROM users u
     LEFT JOIN volunteers v ON v.user_id = u.user_id
     LEFT JOIN professionals p ON p.user_id = u.user_id
     WHERE u.user_id = ?;

SELECT va.*, u.email, u.full_name AS account_full_name, u.username AS account_username FROM volunteer_applications va JOIN users u ON va.user_id = u.user_id WHERE va.application_id = ?;

UPDATE volunteer_applications SET status='approved', admin_notes=?, reviewed_by=?, approved_at=NOW() WHERE application_id=?;

SELECT volunteer_id FROM volunteers WHERE user_id = ?;

UPDATE volunteers SET full_name=?, approval_status='approved', is_active_volunteer=TRUE, approved_at=NOW(), approved_by=? WHERE user_id = ?;

UPDATE volunteer_applications SET status='declined', admin_notes=?, reviewed_by=?, declined_at=NOW() WHERE application_id=?;

SELECT va.*, u.email, u.full_name AS account_full_name, u.username AS account_username FROM volunteer_applications va JOIN users u ON va.user_id = u.user_id WHERE va.status = ? ORDER BY submitted_at DESC;

SELECT admin_id, username, email, password_hash, full_name, role, is_active FROM admins WHERE username = ?;

UPDATE admins SET last_login = NOW() WHERE admin_id = ?;

SELECT user_id, username, email, password_hash, user_type, is_active, is_verified FROM users WHERE $field = ?;

UPDATE users SET last_login = NOW() WHERE user_id = ?;

SELECT user_id FROM users WHERE email = ?;

SELECT COUNT(*) as count FROM users WHERE username = ?;

INSERT INTO users (username, email, password_hash, full_name, phone, gender, user_type, verification_token) VALUES (?, ?, ?, ?, ?, ?, ?, ?);

UPDATE users SET is_verified = 1, email_verified_at = NOW(), verification_token = NULL WHERE user_id = ?;

INSERT INTO professionals (
                        user_id, full_name, specialization, bio, consultation_fee, works_with_kids,
                        license_number, license_state, license_country,
                        degree, degree_type, education_institution, graduation_year,
                        years_of_experience, languages, therapy_approaches, availability_schedule,
                        is_accepting_patients, verification_status, verified_at
                    ) VALUES (
                        ?, ?, ?, NULLIF(?, ''), ?, ?,
                        ?, NULLIF(?, ''), NULLIF(?, ''),
                        ?, NULLIF(?, ''), NULLIF(?, ''), NULLIF(?, ''),
                        ?, NULLIF(?, ''), NULLIF(?, ''), NULLIF(?, ''),
                        ?, ?, NOW()
                    );

ALTER TABLE kids_games ADD COLUMN level_number INT NOT NULL DEFAULT 1;

ALTER TABLE kids_games ADD INDEX idx_series_level (series_key, level_number);

SELECT is_accepting_patients, consultation_fee, availability_schedule FROM professionals WHERE user_id = ? LIMIT 1;

UPDATE professionals SET is_accepting_patients = ?, consultation_fee = ?, availability_schedule = ? WHERE user_id = ?;

SELECT 1 FROM blog_posts WHERE blog_id = ? AND status = 'published' LIMIT 1;

INSERT INTO blog_comments (blog_id, user_id, content, status) VALUES (?, ?, ?, ?);

UPDATE blog_posts SET comment_count = comment_count + 1 WHERE blog_id = ?;

SELECT comment_count FROM blog_posts WHERE blog_id = ? LIMIT 1;

SELECT blog_id, title, category, content, status FROM blog_posts WHERE blog_id = ? AND user_id = ? LIMIT 1;

SELECT blog_id, title, category, content, status FROM blog_posts WHERE blog_id = ? AND user_id = ? AND status = 'published' LIMIT 1;

UPDATE blog_posts SET title = ?, category = ?, content = ?, status = ?, is_professional_post = 1 WHERE blog_id = ? AND user_id = ?;

UPDATE blog_posts SET title = ?, category = ?, content = ? WHERE blog_id = ? AND user_id = ?;

INSERT INTO blog_post_reactions (blog_id, user_id, reaction_type)
    VALUES (?, ?, ?)
    ON DUPLICATE KEY UPDATE reaction_type = VALUES(reaction_type), updated_at = CURRENT_TIMESTAMP;

SELECT reaction_type, COUNT(*) AS total FROM blog_post_reactions WHERE blog_id = ? GROUP BY reaction_type;

SELECT bp.blog_id, bp.title, bp.category, bp.content, bp.created_at, bp.view_count, bp.comment_count,
           bp.user_id, bp.is_professional_post,
           u.username, u.full_name AS user_full_name, u.user_type,
           p.specialization AS professional_specialization, p.verification_status AS professional_verification_status
    FROM blog_posts bp
    JOIN users u ON bp.user_id = u.user_id
    LEFT JOIN professionals p ON p.user_id = u.user_id
    WHERE bp.blog_id = ? AND bp.status = 'published';

UPDATE blog_posts SET view_count = view_count + 1 WHERE blog_id = ?;

SELECT reaction_type FROM blog_post_reactions WHERE blog_id = ? AND user_id = ? LIMIT 1;

SELECT reaction_type, COUNT(*) as total FROM blog_post_reactions WHERE blog_id = ? GROUP BY reaction_type;

SELECT bc.comment_id, bc.content, bc.created_at,
           u.username, u.full_name AS user_full_name, u.user_type,
           p.specialization AS professional_specialization, p.verification_status AS professional_verification_status
    FROM blog_comments bc
    JOIN users u ON bc.user_id = u.user_id
    LEFT JOIN professionals p ON p.user_id = u.user_id
    WHERE bc.blog_id = ? AND bc.status = 'published'
    ORDER BY bc.created_at ASC;

SELECT p.user_id, p.full_name, p.specialization, p.bio, p.consultation_fee, p.languages, p.years_of_experience, p.degree, p.degree_type, p.education_institution, p.works_with_kids, p.is_accepting_patients, p.verification_status
        FROM professionals p
        JOIN users u ON u.user_id = p.user_id
        WHERE p.user_id = ? AND u.is_active = 1 AND u.user_type = 'professional';

INSERT INTO professional_sessions
            (professional_user_id, client_user_id, client_alias, status, primary_concern, risk_level, preferred_session_type, preferred_duration_minutes, is_emergency, intake_problem, intake_goals, intake_symptoms, intake_context, preferred_days, preferred_time_of_day, contact_preference, client_notes, payment_method, payment_status, payment_amount_taka, payment_points)
            VALUES
            (?, ?, ?, 'requested', ?, ?, ?, ?, 0, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?);

SELECT client_user_id, payment_method, payment_status, payment_points FROM professional_sessions WHERE session_id = ? AND professional_user_id = ? LIMIT 1;

UPDATE professional_sessions SET private_notes = ?, risk_assessment = ?, follow_up_required = ?, scheduled_at = COALESCE(?, scheduled_at) WHERE session_id = ? AND professional_user_id = ?;

UPDATE professional_sessions SET status = ? WHERE session_id = ? AND professional_user_id = ?;

UPDATE professional_sessions SET payment_status = 'paid' WHERE session_id = ? AND professional_user_id = ?;

UPDATE professional_sessions SET payment_status = 'refunded' WHERE session_id = ? AND professional_user_id = ?;

SELECT session_id, client_user_id, client_alias, child_id, is_kids_session, primary_concern, risk_level, preferred_session_type, preferred_duration_minutes, preferred_days, preferred_time_of_day, contact_preference, is_emergency, scheduled_at, status, intake_problem, intake_goals, intake_symptoms, intake_context, client_notes, private_notes, risk_assessment, follow_up_required, payment_method, payment_status, payment_amount_taka, payment_points, created_at
    FROM professional_sessions
    WHERE professional_user_id = ? AND status IN ('requested','accepted')
    ORDER BY (status='requested') DESC, COALESCE(scheduled_at, created_at) ASC
    LIMIT 30;

SELECT 1
         FROM INFORMATION_SCHEMA.COLUMNS
         WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?
         LIMIT 1;

SELECT * FROM communities WHERE community_id = ? AND status = 'approved' LIMIT 1;

SELECT role FROM community_members WHERE community_id = ? AND user_id = ? LIMIT 1;

SELECT request_id, status, join_reason, answers_json, created_at, reviewed_at FROM community_join_requests WHERE community_id = ? AND user_id = ? ORDER BY created_at DESC LIMIT 1;

SELECT request_id, status, join_reason, created_at, reviewed_at FROM community_join_requests WHERE community_id = ? AND user_id = ? ORDER BY created_at DESC LIMIT 1;

SELECT c.community_id, c.name, c.focus_tag, c.sensitivity_level, c.allow_anonymous_posts,
            c.purpose_who_for, c.purpose_support_expected, c.created_at,
            (SELECT COUNT(*) FROM community_members m WHERE m.community_id = c.community_id) AS member_count
     FROM communities c
     WHERE c.status = 'approved'
     ORDER BY c.created_at DESC;

SELECT COUNT(*) AS c FROM community_members WHERE community_id = ?;

SELECT COUNT(*) AS c FROM community_posts WHERE community_id = ?;

SELECT prompt_text, week_start_date, created_at FROM community_weekly_prompts WHERE community_id = ? AND status = 'active' ORDER BY week_start_date DESC, created_at DESC LIMIT 1;

UPDATE community_weekly_prompts SET status = 'archived' WHERE community_id = ? AND status = 'active';

INSERT INTO community_weekly_prompts (community_id, prompt_text, week_start_date, created_by_user_id, status) VALUES (?, ?, ?, ?, 'active');

INSERT INTO community_requests (requested_by_user_id, community_name, focus_tag, sensitivity_level, allow_anonymous_posts, purpose_who_for, purpose_support_expected, why_needed, how_help, engagement_plan, safety_considerations, status)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'pending');

SELECT request_id, user_id, status FROM community_join_requests WHERE request_id = ? AND community_id = ? LIMIT 1;

INSERT INTO community_members (community_id, user_id, role, join_reason)
                                               VALUES (?, ?, 'member', NULL)
                                               ON DUPLICATE KEY UPDATE role = IF(role IN ('creator','volunteer','moderator'), role, 'member');

UPDATE community_join_requests SET status = 'approved', reviewed_by_user_id = ?, reviewed_at = NOW() WHERE request_id = ?;

DELETE FROM community_members WHERE community_id = ? AND user_id = ? AND role <> 'creator';

DELETE FROM community_join_requests WHERE community_id = ? AND user_id = ? AND status = 'pending';

INSERT INTO community_join_requests (community_id, user_id, join_reason, answers_json, status) VALUES (?, ?, ?, ?, 'pending') ON DUPLICATE KEY UPDATE join_reason = VALUES(join_reason), answers_json = VALUES(answers_json), status = IF(status = 'approved', status, 'pending'), updated_at = CURRENT_TIMESTAMP;

INSERT INTO community_members (community_id, user_id, role, join_reason) VALUES (?, ?, 'member', ?) ON DUPLICATE KEY UPDATE join_reason = VALUES(join_reason);

SELECT reaction_type, COUNT(*) AS total FROM community_reactions WHERE community_id = ? AND target_type = ? AND target_id = ? GROUP BY reaction_type;

SELECT reaction_type FROM community_reactions WHERE community_id = ? AND user_id = ? AND target_type = ? AND target_id = ? LIMIT 1;

SELECT p.post_id, p.title, p.content, p.is_anonymous, p.created_at, p.user_id,
        p.view_count,
        u.username, u.full_name, u.user_type
    FROM community_posts p
    JOIN users u ON u.user_id = p.user_id
    WHERE p.community_id = ? AND p.post_id = ? AND p.status = 'published'
    LIMIT 1;

SELECT p.post_id, p.title, p.content, p.is_anonymous, p.created_at, p.user_id,
        0 AS view_count,
        u.username, u.full_name, u.user_type
    FROM community_posts p
    JOIN users u ON u.user_id = p.user_id
    WHERE p.community_id = ? AND p.post_id = ? AND p.status = 'published'
    LIMIT 1;

UPDATE community_posts SET view_count = view_count + 1 WHERE community_id = ? AND post_id = ? AND status = 'published';

INSERT INTO community_comments (post_id, community_id, user_id, content, is_anonymous, status) VALUES (?, ?, ?, ?, ?, 'published');

SELECT 1 FROM community_comments WHERE comment_id = ? AND community_id = ? AND post_id = ? AND status = 'published' LIMIT 1;

INSERT INTO community_comment_replies (comment_id, community_id, user_id, content, is_anonymous, status) VALUES (?, ?, ?, ?, ?, 'published');

UPDATE community_comments SET is_highlighted = NOT is_highlighted WHERE comment_id = ? AND community_id = ? AND post_id = ?;

SELECT c.comment_id, c.content, c.created_at, c.user_id, c.is_anonymous, c.is_highlighted,
            u.username, u.full_name, u.user_type
     FROM community_comments c
     JOIN users u ON u.user_id = c.user_id
     WHERE c.community_id = ? AND c.post_id = ? AND c.status = 'published'
     ORDER BY c.is_highlighted DESC, c.created_at ASC;

SELECT r.reply_id, r.comment_id, r.content, r.created_at, r.user_id, r.is_anonymous,
                   u.username, u.full_name, u.user_type
            FROM community_comment_replies r
            JOIN users u ON u.user_id = r.user_id
            WHERE r.community_id =;

SELECT 1 FROM community_posts WHERE post_id = ? AND community_id = ? AND status = 'published' LIMIT 1;

SELECT 1 FROM community_comments WHERE comment_id = ? AND community_id = ? AND status = 'published' LIMIT 1;

INSERT INTO community_reactions (community_id, user_id, target_type, target_id, reaction_type)
     VALUES (?, ?, ?, ?, ?)
     ON DUPLICATE KEY UPDATE reaction_type = VALUES(reaction_type), updated_at = CURRENT_TIMESTAMP;

SELECT reaction_type, COUNT(*) AS total
     FROM community_reactions
     WHERE community_id = ? AND target_type = ? AND target_id = ?
     GROUP BY reaction_type;

INSERT INTO community_reports (community_id, reporter_user_id, target_type, target_id, reason, details)
     VALUES (?, ?, ?, ?, ?, ?);

INSERT INTO community_posts (community_id, user_id, title, content, is_anonymous, status) VALUES (?, ?, ?, ?, ?, 'published');

SELECT post_id FROM community_comments WHERE comment_id = ? AND community_id = ? AND status = 'published' LIMIT 1;

UPDATE community_comments SET is_highlighted = NOT is_highlighted WHERE comment_id = ? AND community_id = ?;

SELECT p.post_id, p.title, p.content, p.is_anonymous, p.created_at, p.user_id,
                  p.view_count,
                  u.username, u.full_name, u.user_type,
                  (SELECT COUNT(*) FROM community_comments cc WHERE cc.community_id = p.community_id AND cc.post_id = p.post_id AND cc.status = 'published') AS comment_count
           FROM community_posts p
           JOIN users u ON u.user_id = p.user_id
           WHERE p.community_id = ? AND p.status = 'published'
           ORDER BY p.created_at DESC
           LIMIT 20;

SELECT p.post_id, p.title, p.content, p.is_anonymous, p.created_at, p.user_id,
                  0 AS view_count,
                  u.username, u.full_name, u.user_type,
                  (SELECT COUNT(*) FROM community_comments cc WHERE cc.community_id = p.community_id AND cc.post_id = p.post_id AND cc.status = 'published') AS comment_count
           FROM community_posts p
           JOIN users u ON u.user_id = p.user_id
           WHERE p.community_id = ? AND p.status = 'published'
           ORDER BY p.created_at DESC
           LIMIT 20;

SELECT full_name FROM users WHERE user_id = ? LIMIT 1;

SELECT c.community_id
             FROM communities c
             WHERE c.community_id = ? AND c.status = 'approved'
             LIMIT 1;

SELECT 1 FROM community_volunteer_needs WHERE community_id = ? AND status = 'approved' LIMIT 1;

INSERT INTO community_volunteer_applications (community_id, volunteer_user_id, message, status) VALUES (?, ?, ?, 'pending');

SELECT c.community_id, c.name AS community_name,
                        (SELECT n2.justification FROM community_volunteer_needs n2 WHERE n2.community_id = c.community_id AND n2.status = 'approved' ORDER BY n2.approved_at DESC, n2.created_at DESC LIMIT 1) AS latest_justification,
                        (SELECT COUNT(*) FROM community_volunteer_needs n3 WHERE n3.community_id = c.community_id AND n3.status = 'approved') AS approved_need_count,
                        (SELECT COUNT(*) FROM community_volunteer_applications a WHERE a.community_id = c.community_id AND a.status = 'pending') AS pending_apps
         FROM communities c
         WHERE c.status = 'approved'
             AND EXISTS (SELECT 1 FROM community_volunteer_needs n WHERE n.community_id = c.community_id AND n.status = 'approved')
         ORDER BY c.created_at DESC;

INSERT INTO forum_posts (user_id, category, title, content, is_encrypted, status, is_pinned)
            VALUES (?, ?, ?, ?, 1, ?, ?);

SELECT fp.post_id, fp.user_id, fp.title, fp.category, fp.content, fp.view_count, fp.reply_count, fp.created_at,
        u.username, u.full_name AS user_full_name, u.is_anonymous, u.user_type,
           p.full_name AS professional_full_name, p.specialization AS professional_specialization, p.verification_status AS professional_verification_status,
           (SELECT COUNT(*) FROM forum_post_reactions fpr WHERE fpr.post_id = fp.post_id) AS total_reactions,
           (SELECT reaction_type FROM forum_post_reactions fpr2 WHERE fpr2.post_id = fp.post_id AND fpr2.user_id = ? LIMIT 1) AS my_reaction
    FROM forum_posts fp
    JOIN users u ON fp.user_id = u.user_id
    LEFT JOIN professionals p ON p.user_id = u.user_id
    WHERE fp.status = 'published';

SELECT post_id, title, category, content, status FROM forum_posts WHERE post_id = ? AND user_id = ? AND status = 'published' LIMIT 1;

UPDATE forum_posts SET title = ?, category = ?, content = ? WHERE post_id = ? AND user_id = ?;

SELECT 1 FROM forum_posts WHERE post_id = ? AND status = 'published' LIMIT 1;

INSERT INTO forum_post_reactions (post_id, user_id, reaction_type) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE reaction_type = VALUES(reaction_type), updated_at = CURRENT_TIMESTAMP;

SELECT reaction_type, COUNT(*) AS total FROM forum_post_reactions WHERE post_id = ? GROUP BY reaction_type;

SELECT fp.post_id, fp.title, fp.category, fp.content, fp.created_at,
           fp.view_count, fp.user_id, u.username, u.full_name AS user_full_name, u.is_anonymous, u.user_type,
           p.full_name AS professional_full_name, p.specialization AS professional_specialization, p.verification_status AS professional_verification_status
    FROM forum_posts fp
    JOIN users u ON fp.user_id = u.user_id
    LEFT JOIN professionals p ON p.user_id = u.user_id
    WHERE fp.post_id = ? AND fp.status = 'published';

UPDATE forum_posts SET view_count = view_count + 1 WHERE post_id = ?;

SELECT reaction_type FROM forum_post_reactions WHERE post_id = ? AND user_id = ? LIMIT 1;

SELECT reaction_type, COUNT(*) as total FROM forum_post_reactions WHERE post_id = ? GROUP BY reaction_type;

SELECT mood_date, mood FROM mood_logs WHERE user_id = ? AND mood_date BETWEEN ? AND ?;

SELECT user_id, full_name, username, user_type, profile_picture, bio, country FROM users WHERE user_id = ?;

SELECT total_points, tier_level FROM user_points WHERE user_id = ?;

SELECT mood_level, mood_emoji, mood_label, logged_at FROM mood_logs
        WHERE user_id = ? AND DATE(logged_at) = ?
        ORDER BY logged_at DESC LIMIT 1;

SELECT post_id, title, category, created_at FROM forum_posts
    WHERE user_id = ?
    ORDER BY created_at DESC LIMIT 5;

SELECT child_name FROM kids_children WHERE child_id = ? AND kids_account_id = ? LIMIT 1;

INSERT INTO kids_blog_comments (kids_post_id, child_id, child_name, content) VALUES (?, ?, ?, ?);

SELECT kids_post_id FROM kids_blog_posts WHERE kids_post_id = ? AND is_published = 1 LIMIT 1;

SELECT reaction_type FROM kids_blog_post_reactions WHERE kids_post_id = ? AND child_id = ? LIMIT 1;

DELETE FROM kids_blog_post_reactions WHERE kids_post_id = ? AND child_id = ?;

INSERT INTO kids_blog_post_reactions (kids_post_id, child_id, reaction_type) VALUES (?, ?, ?);

SELECT reaction_type, COUNT(*) AS total FROM kids_blog_post_reactions WHERE kids_post_id = ? GROUP BY reaction_type;

SELECT kids_post_id, title, content, created_at FROM kids_blog_posts WHERE kids_post_id = ? AND is_published = 1 LIMIT 1;

SELECT child_name, content, created_at FROM kids_blog_comments WHERE kids_post_id = ? AND is_deleted = 0 ORDER BY created_at ASC LIMIT 200;

SELECT c.child_id, c.child_name, c.child_age
        FROM kids_children c
        JOIN kids_accounts a ON a.kids_account_id = c.kids_account_id
        WHERE c.child_id = ? AND a.parent_user_id = ? LIMIT 1;

SELECT p.user_id, p.full_name, p.specialization, p.bio, p.consultation_fee, p.languages, p.years_of_experience, p.degree, p.degree_type, p.education_institution, p.works_with_kids, p.is_accepting_patients, p.verification_status
        FROM professionals p
        JOIN users u ON u.user_id = p.user_id
        WHERE p.user_id = ? AND u.is_active = 1 AND u.user_type = 'professional' AND p.works_with_kids = 1;

INSERT INTO professional_sessions
            (professional_user_id, client_user_id, client_alias, child_id, is_kids_session, status, primary_concern, risk_level, preferred_session_type, preferred_duration_minutes, is_emergency, intake_problem, intake_goals, intake_symptoms, intake_context, preferred_days, preferred_time_of_day, contact_preference, client_notes, payment_method, payment_status, payment_amount_taka, payment_points)
            VALUES
            (?, ?, ?, ?, 1, 'requested', ?, ?, ?, ?, 0, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?);

SELECT kids_account_id FROM kids_accounts WHERE kids_account_id = ? AND parent_user_id = ? LIMIT 1;

SELECT child_id FROM kids_children WHERE kids_account_id = ? ORDER BY child_id ASC LIMIT 1;

SELECT kids_account_id FROM kids_accounts WHERE parent_user_id = ? LIMIT 1;

SELECT child_id, child_name, child_age FROM kids_children WHERE kids_account_id = ? ORDER BY child_id ASC;

SELECT game_id, title, description, difficulty_level, game_type, series_key, level_number FROM kids_games WHERE game_id = ? AND is_active = 1 LIMIT 1;

SELECT max_unlocked_level FROM kids_game_progress WHERE child_id = ? AND series_key = ? LIMIT 1;

SELECT c.child_name, MAX(s.score) AS best_score
    FROM kids_game_scores s
    JOIN kids_children c ON c.child_id = s.child_id
    WHERE s.game_id = ?
    GROUP BY c.child_id, c.child_name
    ORDER BY best_score DESC
    LIMIT 10;

SELECT child_id FROM kids_children WHERE child_id = ? AND kids_account_id = ? LIMIT 1;

SELECT game_id, series_key, level_number FROM kids_games WHERE game_id = ? AND is_active = 1 LIMIT 1;

INSERT INTO kids_game_scores (child_id, game_id, score, moves, seconds, completed) VALUES (?, ?, ?, ?, ?, ?);

SELECT username FROM kids_accounts WHERE kids_account_id = ? LIMIT 1;

SELECT kids_account_id, password_hash FROM kids_accounts WHERE username = ? AND parent_user_id = ? LIMIT 1;

UPDATE kids_accounts SET last_login = NOW() WHERE kids_account_id = ?;

SELECT t.d AS d, m.mood_emoji AS mood_emoji
        FROM (
            SELECT DATE(logged_at) AS d, MAX(logged_at) AS max_at
            FROM kids_mood_logs
            WHERE child_id = ? AND logged_at >= ? AND logged_at < ?
            GROUP BY DATE(logged_at)
        ) t
        JOIN kids_mood_logs m
          ON m.child_id = ? AND DATE(m.logged_at) = t.d AND m.logged_at = t.max_at;

INSERT INTO kids_mood_logs (child_id, mood_key, mood_label, mood_emoji, mood_intensity, energy_level, activity_key, activity_label, notes) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?);

SELECT mood_emoji, mood_label, mood_intensity, energy_level, activity_label, notes, logged_at FROM kids_mood_logs WHERE child_id = ? ORDER BY logged_at DESC LIMIT 10;

SELECT DATE(logged_at) AS d FROM kids_mood_logs WHERE child_id = ? GROUP BY DATE(logged_at) ORDER BY d DESC LIMIT 60;

SELECT p.user_id, p.full_name, p.specialization, p.bio, p.consultation_fee, p.years_of_experience, p.languages, p.verification_status, p.is_accepting_patients
    FROM professionals p
    JOIN users u ON u.user_id = p.user_id
    WHERE u.user_type = 'professional' AND u.is_active = 1 AND p.works_with_kids = 1
    ORDER BY (p.verification_status = 'verified') DESC, p.full_name ASC;

SELECT username, created_at FROM kids_accounts WHERE kids_account_id = ? LIMIT 1;

SELECT kids_account_id FROM kids_accounts WHERE username = ? LIMIT 1;

INSERT INTO kids_accounts (parent_user_id, username, password_hash) VALUES (?, ?, ?);

INSERT INTO kids_children (kids_account_id, child_name, child_age) VALUES (?, ?, ?);

SELECT session_id, professional_user_id, client_user_id, client_alias, child_id, is_kids_session, status,
            primary_concern, risk_level, preferred_session_type, preferred_duration_minutes, preferred_days, preferred_time_of_day, contact_preference,
            intake_problem, intake_goals, intake_symptoms, intake_context, client_notes, private_notes, risk_assessment, follow_up_required, created_at
        FROM professional_sessions
        WHERE session_id = ? AND professional_user_id = ? AND is_kids_session = 1
        LIMIT 1;

SELECT c.child_id, c.child_name, c.child_age
        FROM kids_children c
        JOIN kids_accounts a ON a.kids_account_id = c.kids_account_id
        WHERE c.child_id = ? AND a.parent_user_id = ?;

SELECT test_id, test_name, test_slug, description, test_icon, color_code, instructions, ethical_disclaimer
    FROM mental_health_tests
    WHERE is_active = TRUE
    ORDER BY test_id ASC;

SELECT t.d AS d, m.mood_emoji AS mood_emoji
    FROM (
        SELECT DATE(logged_at) AS d, MAX(logged_at) AS max_at
        FROM mood_logs
        WHERE user_id = ? AND logged_at >= ? AND logged_at < ?
        GROUP BY DATE(logged_at)
    ) t
    JOIN mood_logs m
      ON m.user_id = ? AND DATE(m.logged_at) = t.d AND m.logged_at = t.max_at;

SELECT full_name, username, user_type FROM users WHERE user_id = ?;

INSERT INTO mood_logs (user_id, mood_level, mood_emoji, mood_label, notes, activities, energy_level, stress_level, medication_taken)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?);

SELECT mood_id, mood_level, mood_emoji, mood_label, notes, energy_level, stress_level, logged_at
    FROM mood_logs
    WHERE user_id = ? AND logged_at >= ?
    ORDER BY logged_at DESC
    LIMIT 50;

SELECT
        AVG(mood_level) as avg_mood,
        MAX(mood_level) as best_mood,
        MIN(mood_level) as worst_mood,
        COUNT(*) as mood_entries,
        AVG(energy_level) as avg_energy,
        AVG(stress_level) as avg_stress
    FROM mood_logs
    WHERE user_id = ? AND DATE(logged_at) = ?;

SELECT DATE(logged_at) as mood_date, AVG(mood_level) as avg_mood
    FROM mood_logs
    WHERE user_id = ? AND logged_at >= ? - INTERVAL 6 DAY
    GROUP BY DATE(logged_at)
    ORDER BY mood_date ASC;

SELECT p.user_id, p.full_name, p.specialization, p.bio, p.consultation_fee, p.years_of_experience, p.languages, p.therapy_approaches, p.works_with_kids, p.verification_status, p.is_accepting_patients
    FROM professionals p
    JOIN users u ON u.user_id = p.user_id
    WHERE u.user_id = ? AND u.user_type = 'professional' AND u.is_active = 1
    LIMIT 1;

SELECT p.user_id AS id, p.full_name AS name, p.specialization, p.bio, p.works_with_kids, p.consultation_fee AS fee, p.years_of_experience, p.languages, p.verification_status, p.is_accepting_patients FROM professionals p JOIN users u ON u.user_id = p.user_id WHERE u.user_type = 'professional' AND u.is_active = 1 ORDER BY (p.verification_status = 'verified') DESC, p.full_name ASC;

SELECT p.user_id AS id, p.full_name AS name, p.specialization, p.bio, p.consultation_fee AS fee, p.verification_status, p.is_accepting_patients
        FROM professionals p
        JOIN users u ON u.user_id = p.user_id
        WHERE u.user_type = 'professional' AND u.is_active = 1 AND p.works_with_kids = 1
        ORDER BY (p.verification_status = 'verified') DESC, p.full_name ASC
        LIMIT 12;

SELECT session_id, client_user_id, client_alias, child_id, is_kids_session, primary_concern, risk_level, preferred_session_type, preferred_duration_minutes, preferred_days, preferred_time_of_day, contact_preference, is_emergency, scheduled_at, status, intake_problem, intake_goals, intake_symptoms, intake_context, client_notes, private_notes, risk_assessment, follow_up_required, created_at
            FROM professional_sessions
            WHERE professional_user_id = ? AND status IN ('requested','accepted')
            ORDER BY (status='requested') DESC, COALESCE(scheduled_at, created_at) ASC
            LIMIT 20;

SELECT specialization, verification_status, is_accepting_patients, consultation_fee, works_with_kids, availability_schedule FROM professionals WHERE user_id = ? LIMIT 1;

SELECT COUNT(*) AS c FROM forum_posts WHERE user_id = ? AND status <> 'deleted';

SELECT COUNT(*) AS c FROM forum_replies WHERE user_id = ? AND status <> 'deleted';

SELECT SUM(status='published') AS published_count, SUM(status='draft') AS draft_count FROM blog_posts WHERE user_id = ? AND status IN ('published','draft');

SELECT age_years, height_cm, weight_kg, updated_at FROM user_health_metrics WHERE user_id = ? LIMIT 1;

INSERT INTO user_health_metrics (user_id, age_years, height_cm, weight_kg)
                 VALUES (?, NULLIF(?, ''), NULLIF(?, ''), NULLIF(?, ''))
                 ON DUPLICATE KEY UPDATE
                    age_years = VALUES(age_years),
                    height_cm = VALUES(height_cm),
                    weight_kg = VALUES(weight_kg),
                    updated_at = CURRENT_TIMESTAMP;

UPDATE users SET bio = ?, country = ? WHERE user_id = ?;

UPDATE forum_posts SET status = 'deleted' WHERE post_id = ? AND user_id = ?;

UPDATE blog_posts SET status = 'deleted' WHERE blog_id = ? AND user_id = ?;

SELECT blog_id, title, category, view_count, comment_count, created_at, status
    FROM blog_posts
    WHERE user_id = ? AND status <> 'deleted'
    ORDER BY created_at DESC
    LIMIT 50;

SELECT user_id, full_name, username, user_type, bio, country, is_anonymous, profile_picture, password_hash FROM users WHERE user_id = ?;

UPDATE users SET bio = ?, country = ?, is_anonymous = ? WHERE user_id = ?;

UPDATE users SET password_hash = ? WHERE user_id = ?;

SELECT report_id FROM community_reports WHERE community_id = ? AND reporter_user_id = ? AND target_type = ? AND target_id = ? LIMIT 1;

INSERT INTO community_reports (community_id, reporter_user_id, target_type, target_id, reason, details) VALUES (?, ?, ?, ?, ?, ?);

SELECT * FROM users WHERE user_id = ?;

UPDATE users SET is_anonymous = ? WHERE user_id = ?;

SELECT test_id, test_name, test_slug, description, test_icon, ethical_disclaimer, instructions
    FROM mental_health_tests
    WHERE test_id = ? AND is_active = TRUE;

SELECT question_id, question_text, question_number
    FROM test_questions
    WHERE test_id = ?
    ORDER BY question_number ASC;

INSERT INTO user_test_results (user_id, test_id, total_score, result_category, result_message, individual_answers)
        VALUES (?, ?, ?, ?, ?, ?);

SELECT utr.result_id, utr.test_id, utr.total_score, utr.result_category, utr.result_message,
           utr.completed_at, mht.test_name, mht.test_slug, mht.test_icon
    FROM user_test_results utr
    JOIN mental_health_tests mht ON utr.test_id = mht.test_id
    WHERE utr.result_id = ? AND utr.user_id = ?;

SELECT user_id, username, user_type, is_verified, is_active FROM users WHERE email = ? LIMIT 1;

INSERT INTO users (username, email, password_hash, full_name, user_type, is_anonymous, is_verified, is_active) VALUES (?, ?, ?, ?, ?, 0, 1, 1);

SELECT professional_id FROM professionals WHERE user_id = ? LIMIT 1;

INSERT INTO professionals (user_id, full_name, specialization, license_number, license_country, degree, years_of_experience, consultation_fee, is_accepting_patients, verification_status, verified_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, 1, 'verified', NOW());

UPDATE professionals SET full_name = ?, specialization = ?, is_accepting_patients = 1, verification_status = 'verified', verified_at = COALESCE(verified_at, NOW()) WHERE user_id = ?;

INSERT INTO professional_sessions (professional_user_id, client_user_id, client_alias, status, primary_concern, risk_level, scheduled_at, private_notes, risk_assessment, follow_up_required, is_emergency) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?);

SELECT COUNT(*) AS c FROM professional_sessions WHERE professional_user_id = ?;

INSERT INTO professionals (
                user_id, full_name, specialization, bio, consultation_fee, works_with_kids,
                license_number, license_state, license_country,
                degree, degree_type, education_institution, graduation_year,
                years_of_experience, languages, therapy_approaches, availability_schedule,
                is_accepting_patients, verification_status, verified_at
            ) VALUES (
                ?, ?, ?, ?, ?, ?,
                ?, ?, ?,
                ?, ?, ?, ?,
                ?, ?, ?, ?,
                1, 'verified', NOW()
            )
            ON DUPLICATE KEY UPDATE
                full_name = VALUES(full_name),
                specialization = VALUES(specialization),
                bio = VALUES(bio),
                consultation_fee = VALUES(consultation_fee),
                works_with_kids = VALUES(works_with_kids),
                license_number = VALUES(license_number),
                license_state = VALUES(license_state),
                license_country = VALUES(license_country),
                degree = VALUES(degree),
                degree_type = VALUES(degree_type),
                education_institution = VALUES(education_institution),
                graduation_year = VALUES(graduation_year),
                years_of_experience = VALUES(years_of_experience),
                languages = VALUES(languages),
                therapy_approaches = VALUES(therapy_approaches),
                availability_schedule = VALUES(availability_schedule),
                is_accepting_patients = 1,
                verification_status = 'verified',
                verified_at = COALESCE(verified_at, NOW());

SELECT child_id FROM kids_children WHERE kids_account_id = ? AND child_name = ? LIMIT 1;

SELECT session_id FROM professional_sessions WHERE professional_user_id = ? AND client_user_id = ? AND primary_concern = ? LIMIT 1;

INSERT INTO professional_sessions (
                professional_user_id, client_user_id, client_alias, child_id, is_kids_session,
                status, primary_concern, risk_level, preferred_session_type, preferred_duration_minutes,
                preferred_days, preferred_time_of_day, contact_preference,
                intake_problem, intake_goals, intake_symptoms, intake_context, client_notes
            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?);
