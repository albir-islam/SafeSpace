<?php
/**
 * Safe Space Rewards Module Library
 * Modular reward services: schema, points, tiers, badges, redemptions, leaderboards.
 */

require_once __DIR__ . '/../config/config.php';

if (!function_exists('ss_rewards_user_is_professional')) {
    function ss_rewards_user_is_professional(int $userId): bool {
        if ($userId <= 0) {
            return false;
        }

        $conn = Database::getInstance()->getConnection();
        $stmt = $conn->prepare('SELECT user_type FROM users WHERE user_id = ? LIMIT 1');
        if (!$stmt) {
            return false;
        }

        $stmt->bind_param('i', $userId);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        return ((string)($row['user_type'] ?? '') === 'professional');
    }
}

if (!function_exists('ss_rewards_tier_thresholds')) {
    function ss_rewards_tier_thresholds(): array {
        $bronze = (int)ss_env('SS_REWARD_TIER_BRONZE_MIN', 0);
        $silver = (int)ss_env('SS_REWARD_TIER_SILVER_MIN', 500);
        $gold = (int)ss_env('SS_REWARD_TIER_GOLD_MIN', 1500);

        if ($silver < $bronze) { $silver = $bronze; }
        if ($gold < $silver) { $gold = $silver; }

        return [
            'Bronze' => $bronze,
            'Silver' => $silver,
            'Gold' => $gold,
        ];
    }
}

if (!function_exists('ss_rewards_tier_for_points')) {
    function ss_rewards_tier_for_points(int $monthlyPoints): string {
        $t = ss_rewards_tier_thresholds();
        if ($monthlyPoints >= $t['Gold']) { return 'Gold'; }
        if ($monthlyPoints >= $t['Silver']) { return 'Silver'; }
        return 'Bronze';
    }
}

if (!function_exists('ss_rewards_default_badges')) {
    function ss_rewards_default_badges(): array {
        return [
            ['First Spark', 'Earn your first reward point.', 1],
            ['Helpful Heart', 'Reach 250 lifetime points.', 250],
            ['Community Star', 'Reach 750 lifetime points.', 750],
            ['Guiding Light', 'Reach 1500 lifetime points.', 1500],
            ['Safe Space Legend', 'Reach 3000 lifetime points.', 3000],
        ];
    }
}

if (!function_exists('ss_rewards_default_catalog')) {
    function ss_rewards_default_catalog(): array {
        return [
            ['Profile Highlight (7 days)', 'Highlighted profile card for one week.', 300],
            ['Community Shout-out', 'Pinned recognition in community feed.', 500],
            ['Priority Session Request', 'Priority flag for one professional session request.', 800],
            ['Wellness Pack Voucher', 'Digital wellness resource pack.', 1200],
        ];
    }
}

if (!function_exists('ss_rewards_ensure_schema')) {
    function ss_rewards_ensure_schema(): void {
        $conn = Database::getInstance()->getConnection();

        $sqlList = [];

        $sqlList[] = "CREATE TABLE IF NOT EXISTS user_profiles (
            user_id INT NOT NULL PRIMARY KEY,
            monthly_points INT NOT NULL DEFAULT 0,
            tier_status ENUM('Bronze','Silver','Gold') NOT NULL DEFAULT 'Bronze',
            updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            CONSTRAINT fk_user_profiles_user FOREIGN KEY (user_id) REFERENCES users(user_id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";

        $sqlList[] = "CREATE TABLE IF NOT EXISTS points_ledger (
            ledger_id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
            user_id INT NOT NULL,
            action VARCHAR(120) NOT NULL,
            points INT NOT NULL,
            `timestamp` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            metadata_json TEXT NULL,
            INDEX idx_points_ledger_user_time (user_id, `timestamp`),
            INDEX idx_points_ledger_action (action),
            CONSTRAINT fk_points_ledger_user FOREIGN KEY (user_id) REFERENCES users(user_id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";

        $sqlList[] = "CREATE TABLE IF NOT EXISTS badges (
            badge_id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
            name VARCHAR(100) NOT NULL,
            description TEXT NOT NULL,
            points_required INT NOT NULL,
            UNIQUE KEY uq_badges_name (name),
            INDEX idx_badges_points_required (points_required)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";

        $sqlList[] = "CREATE TABLE IF NOT EXISTS user_badges (
            user_id INT NOT NULL,
            badge_id INT NOT NULL,
            earned_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (user_id, badge_id),
            INDEX idx_user_badges_earned_at (earned_at),
            CONSTRAINT fk_user_badges_user FOREIGN KEY (user_id) REFERENCES users(user_id) ON DELETE CASCADE,
            CONSTRAINT fk_user_badges_badge FOREIGN KEY (badge_id) REFERENCES badges(badge_id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";

        $sqlList[] = "CREATE TABLE IF NOT EXISTS rewards_catalog (
            reward_id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
            name VARCHAR(120) NOT NULL,
            description TEXT NOT NULL,
            points_cost INT NOT NULL,
            is_active TINYINT(1) NOT NULL DEFAULT 1,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            UNIQUE KEY uq_rewards_catalog_name (name),
            INDEX idx_rewards_catalog_active (is_active, points_cost)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";

        $sqlList[] = "CREATE TABLE IF NOT EXISTS reward_redemptions (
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
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";

        $sqlList[] = "CREATE TABLE IF NOT EXISTS reward_event_logs (
            event_id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
            user_id INT NULL,
            event_type VARCHAR(80) NOT NULL,
            message VARCHAR(255) NOT NULL,
            payload_json TEXT NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_reward_event_logs_user_time (user_id, created_at),
            INDEX idx_reward_event_logs_type_time (event_type, created_at),
            CONSTRAINT fk_reward_event_logs_user FOREIGN KEY (user_id) REFERENCES users(user_id) ON DELETE SET NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";

        foreach ($sqlList as $sql) {
            @$conn->query($sql);
        }

        ss_rewards_seed_defaults($conn);
    }
}

if (!function_exists('ss_rewards_seed_defaults')) {
    function ss_rewards_seed_defaults(mysqli $conn): void {
        $badges = ss_rewards_default_badges();
        $stmt = $conn->prepare('INSERT INTO badges (name, description, points_required) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE description = VALUES(description), points_required = VALUES(points_required)');
        if ($stmt) {
            foreach ($badges as $b) {
                $name = (string)$b[0];
                $desc = (string)$b[1];
                $required = (int)$b[2];
                $stmt->bind_param('ssi', $name, $desc, $required);
                @$stmt->execute();
            }
            $stmt->close();
        }

        $rewards = ss_rewards_default_catalog();
        $rstmt = $conn->prepare('INSERT INTO rewards_catalog (name, description, points_cost, is_active) VALUES (?, ?, ?, 1) ON DUPLICATE KEY UPDATE description = VALUES(description), points_cost = VALUES(points_cost), is_active = 1');
        if ($rstmt) {
            foreach ($rewards as $r) {
                $name = (string)$r[0];
                $desc = (string)$r[1];
                $cost = (int)$r[2];
                $rstmt->bind_param('ssi', $name, $desc, $cost);
                @$rstmt->execute();
            }
            $rstmt->close();
        }
    }
}

if (!function_exists('ss_rewards_ensure_user_profile')) {
    function ss_rewards_ensure_user_profile(mysqli $conn, int $userId): void {
        $tier = ss_rewards_tier_for_points(0);
        $stmt = $conn->prepare('INSERT INTO user_profiles (user_id, monthly_points, tier_status) VALUES (?, 0, ?) ON DUPLICATE KEY UPDATE user_id = user_id');
        if ($stmt) {
            $stmt->bind_param('is', $userId, $tier);
            @$stmt->execute();
            $stmt->close();
        }
    }
}

if (!function_exists('ss_rewards_total_points_tx')) {
    function ss_rewards_total_points_tx(mysqli $conn, int $userId): int {
        $stmt = $conn->prepare('SELECT COALESCE(SUM(points), 0) AS total_points FROM points_ledger WHERE user_id = ?');
        if (!$stmt) { return 0; }
        $stmt->bind_param('i', $userId);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        return (int)($row['total_points'] ?? 0);
    }
}

if (!function_exists('ss_rewards_refresh_tier_tx')) {
    function ss_rewards_refresh_tier_tx(mysqli $conn, int $userId): string {
        $stmt = $conn->prepare('SELECT monthly_points FROM user_profiles WHERE user_id = ? LIMIT 1');
        if (!$stmt) { return 'Bronze'; }
        $stmt->bind_param('i', $userId);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        $monthly = (int)($row['monthly_points'] ?? 0);
        $tier = ss_rewards_tier_for_points($monthly);

        $up = $conn->prepare('UPDATE user_profiles SET tier_status = ? WHERE user_id = ?');
        if ($up) {
            $up->bind_param('si', $tier, $userId);
            @$up->execute();
            $up->close();
        }

        return $tier;
    }
}

if (!function_exists('ss_rewards_log_event_tx')) {
    function ss_rewards_log_event_tx(mysqli $conn, ?int $userId, string $eventType, string $message, array $payload = []): void {
        $payloadJson = empty($payload) ? null : json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        $stmt = $conn->prepare('INSERT INTO reward_event_logs (user_id, event_type, message, payload_json) VALUES (?, ?, ?, ?)');
        if (!$stmt) { return; }
        $uid = ($userId !== null && $userId > 0) ? $userId : null;
        $stmt->bind_param('isss', $uid, $eventType, $message, $payloadJson);
        @$stmt->execute();
        $stmt->close();
    }
}

if (!function_exists('ss_rewards_award_eligible_badges_tx')) {
    function ss_rewards_award_eligible_badges_tx(mysqli $conn, int $userId, int $lifetimePoints): array {
        $awarded = [];

        $stmt = $conn->prepare('SELECT badge_id, name, description, points_required FROM badges WHERE points_required <= ? ORDER BY points_required ASC');
        if (!$stmt) { return $awarded; }

        $stmt->bind_param('i', $lifetimePoints);
        $stmt->execute();
        $res = $stmt->get_result();

        $ins = $conn->prepare('INSERT IGNORE INTO user_badges (user_id, badge_id, earned_at) VALUES (?, ?, NOW())');
        if (!$ins) {
            $stmt->close();
            return $awarded;
        }

        while ($row = $res->fetch_assoc()) {
            $badgeId = (int)($row['badge_id'] ?? 0);
            if ($badgeId <= 0) { continue; }

            $ins->bind_param('ii', $userId, $badgeId);
            @$ins->execute();
            if ($ins->affected_rows > 0) {
                $awarded[] = [
                    'badge_id' => $badgeId,
                    'name' => (string)$row['name'],
                    'description' => (string)$row['description'],
                    'points_required' => (int)$row['points_required'],
                ];
            }
        }

        $ins->close();
        $stmt->close();

        return $awarded;
    }
}

if (!function_exists('ss_rewards_apply_points')) {
    function ss_rewards_apply_points(int $userId, string $action, int $points, array $metadata = []): array {
        ss_rewards_ensure_schema();

        if (ss_rewards_user_is_professional($userId)) {
            return ['success' => false, 'message' => 'Rewards are disabled for professional accounts.'];
        }

        if ($userId <= 0) {
            return ['success' => false, 'message' => 'Invalid user.'];
        }
        $action = trim($action);
        if ($action === '') {
            return ['success' => false, 'message' => 'Action is required.'];
        }
        if ($points === 0) {
            return ['success' => false, 'message' => 'Points cannot be zero.'];
        }

        $conn = Database::getInstance()->getConnection();

        try {
            $conn->begin_transaction();

            ss_rewards_ensure_user_profile($conn, $userId);

            $metaJson = empty($metadata) ? null : json_encode($metadata, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
            $ins = $conn->prepare('INSERT INTO points_ledger (user_id, action, points, metadata_json) VALUES (?, ?, ?, ?)');
            if (!$ins) {
                throw new Exception('Failed to create ledger entry.');
            }
            $ins->bind_param('isis', $userId, $action, $points, $metaJson);
            if (!$ins->execute()) {
                $ins->close();
                throw new Exception('Failed to write points ledger.');
            }
            $ledgerId = (int)$conn->insert_id;
            $ins->close();

            $up = $conn->prepare('UPDATE user_profiles SET monthly_points = monthly_points + ? WHERE user_id = ?');
            if (!$up) {
                throw new Exception('Failed to update monthly points.');
            }
            $up->bind_param('ii', $points, $userId);
            if (!$up->execute()) {
                $up->close();
                throw new Exception('Failed to update profile points.');
            }
            $up->close();

            $tier = ss_rewards_refresh_tier_tx($conn, $userId);
            $totalPoints = ss_rewards_total_points_tx($conn, $userId);
            $awardedBadges = ss_rewards_award_eligible_badges_tx($conn, $userId, $totalPoints);

            ss_rewards_log_event_tx($conn, $userId, 'points_transaction', 'Points transaction recorded.', [
                'ledger_id' => $ledgerId,
                'action' => $action,
                'points' => $points,
                'tier_status' => $tier,
                'total_points' => $totalPoints,
            ]);

            foreach ($awardedBadges as $b) {
                ss_rewards_log_event_tx($conn, $userId, 'badge_awarded', 'Badge awarded automatically.', [
                    'badge_id' => (int)$b['badge_id'],
                    'badge_name' => (string)$b['name'],
                    'points_required' => (int)$b['points_required'],
                ]);
            }

            $conn->commit();

            $profileStmt = $conn->prepare('SELECT monthly_points, tier_status FROM user_profiles WHERE user_id = ? LIMIT 1');
            $monthlyPoints = 0;
            if ($profileStmt) {
                $profileStmt->bind_param('i', $userId);
                $profileStmt->execute();
                $pRow = $profileStmt->get_result()->fetch_assoc();
                $profileStmt->close();
                $monthlyPoints = (int)($pRow['monthly_points'] ?? 0);
                $tier = (string)($pRow['tier_status'] ?? $tier);
            }

            return [
                'success' => true,
                'ledger_id' => $ledgerId,
                'total_points' => $totalPoints,
                'monthly_points' => $monthlyPoints,
                'tier_status' => $tier,
                'awarded_badges' => $awardedBadges,
            ];
        } catch (Throwable $e) {
            @$conn->rollback();
            return ['success' => false, 'message' => $e->getMessage()];
        }
    }
}

if (!function_exists('ss_rewards_grant_daily_checkin')) {
    function ss_rewards_grant_daily_checkin(int $userId, int $points = 20): array {
        ss_rewards_ensure_schema();
        if (ss_rewards_user_is_professional($userId)) {
            return ['success' => false, 'message' => 'Rewards are disabled for professional accounts.'];
        }
        if ($userId <= 0) {
            return ['success' => false, 'message' => 'Invalid user.'];
        }

        $conn = Database::getInstance()->getConnection();
        $stmt = $conn->prepare("SELECT ledger_id FROM points_ledger WHERE user_id = ? AND action = 'daily_checkin' AND DATE(`timestamp`) = UTC_DATE() LIMIT 1");
        if ($stmt) {
            $stmt->bind_param('i', $userId);
            $stmt->execute();
            $exists = $stmt->get_result()->fetch_assoc();
            $stmt->close();
            if ($exists) {
                return ['success' => true, 'already_granted' => true, 'message' => 'Daily check-in already granted today.'];
            }
        }

        return ss_rewards_apply_points($userId, 'daily_checkin', $points, ['source' => 'rewards_dashboard']);
    }
}

if (!function_exists('ss_rewards_grant_action_once_per_day')) {
    function ss_rewards_grant_action_once_per_day(int $userId, string $action, int $points, array $metadata = []): array {
        ss_rewards_ensure_schema();
        if (ss_rewards_user_is_professional($userId)) {
            return ['success' => false, 'message' => 'Rewards are disabled for professional accounts.'];
        }
        if ($userId <= 0) {
            return ['success' => false, 'message' => 'Invalid user.'];
        }
        if ($action === '') {
            return ['success' => false, 'message' => 'Invalid action.'];
        }

        $conn = Database::getInstance()->getConnection();
        $stmt = $conn->prepare('SELECT ledger_id FROM points_ledger WHERE user_id = ? AND action = ? AND DATE(`timestamp`) = UTC_DATE() LIMIT 1');
        if ($stmt) {
            $stmt->bind_param('is', $userId, $action);
            $stmt->execute();
            $exists = $stmt->get_result()->fetch_assoc();
            $stmt->close();
            if ($exists) {
                return ['success' => true, 'already_granted' => true, 'message' => 'Points already granted for this action today.'];
            }
        }

        return ss_rewards_apply_points($userId, $action, $points, $metadata);
    }
}

if (!function_exists('ss_rewards_get_user_summary')) {
    function ss_rewards_get_user_summary(int $userId): array {
        ss_rewards_ensure_schema();
        $conn = Database::getInstance()->getConnection();
        ss_rewards_ensure_user_profile($conn, $userId);

        $totalPoints = ss_rewards_total_points_tx($conn, $userId);

        $stmt = $conn->prepare('SELECT monthly_points, tier_status FROM user_profiles WHERE user_id = ? LIMIT 1');
        $monthlyPoints = 0;
        $tier = 'Bronze';
        if ($stmt) {
            $stmt->bind_param('i', $userId);
            $stmt->execute();
            $row = $stmt->get_result()->fetch_assoc();
            $stmt->close();
            $monthlyPoints = (int)($row['monthly_points'] ?? 0);
            $tier = (string)($row['tier_status'] ?? 'Bronze');
        }

        $badgeCount = 0;
        $bstmt = $conn->prepare('SELECT COUNT(*) AS c FROM user_badges WHERE user_id = ?');
        if ($bstmt) {
            $bstmt->bind_param('i', $userId);
            $bstmt->execute();
            $bRow = $bstmt->get_result()->fetch_assoc();
            $bstmt->close();
            $badgeCount = (int)($bRow['c'] ?? 0);
        }

        return [
            'user_id' => $userId,
            'total_points' => $totalPoints,
            'monthly_points' => $monthlyPoints,
            'tier_status' => $tier,
            'badge_count' => $badgeCount,
        ];
    }
}

if (!function_exists('ss_rewards_get_recent_ledger')) {
    function ss_rewards_get_recent_ledger(int $userId, int $limit = 25): array {
        ss_rewards_ensure_schema();
        $conn = Database::getInstance()->getConnection();
        $limit = max(1, min(100, $limit));

        $sql = "SELECT ledger_id, action, points, `timestamp`, metadata_json
                FROM points_ledger
                WHERE user_id = ?
                ORDER BY `timestamp` DESC, ledger_id DESC
                LIMIT {$limit}";

        $stmt = $conn->prepare($sql);
        if (!$stmt) { return []; }
        $stmt->bind_param('i', $userId);
        $stmt->execute();
        $res = $stmt->get_result();

        $rows = [];
        while ($row = $res->fetch_assoc()) {
            $row['ledger_id'] = (int)($row['ledger_id'] ?? 0);
            $row['points'] = (int)($row['points'] ?? 0);
            $rows[] = $row;
        }

        $stmt->close();
        return $rows;
    }
}

if (!function_exists('ss_rewards_get_badges_for_user')) {
    function ss_rewards_get_badges_for_user(int $userId): array {
        ss_rewards_ensure_schema();
        $conn = Database::getInstance()->getConnection();

        $sql = "SELECT b.badge_id, b.name, b.description, b.points_required,
                       ub.earned_at,
                       CASE WHEN ub.user_id IS NULL THEN 0 ELSE 1 END AS earned
                FROM badges b
                LEFT JOIN user_badges ub
                    ON ub.badge_id = b.badge_id AND ub.user_id = ?
                ORDER BY b.points_required ASC, b.badge_id ASC";

        $stmt = $conn->prepare($sql);
        if (!$stmt) { return []; }

        $stmt->bind_param('i', $userId);
        $stmt->execute();
        $res = $stmt->get_result();

        $badges = [];
        while ($row = $res->fetch_assoc()) {
            $badges[] = [
                'badge_id' => (int)($row['badge_id'] ?? 0),
                'name' => (string)($row['name'] ?? ''),
                'description' => (string)($row['description'] ?? ''),
                'points_required' => (int)($row['points_required'] ?? 0),
                'earned' => (int)($row['earned'] ?? 0) === 1,
                'earned_at' => $row['earned_at'] ?? null,
            ];
        }

        $stmt->close();
        return $badges;
    }
}

if (!function_exists('ss_rewards_get_rewards_catalog')) {
    function ss_rewards_get_rewards_catalog(bool $includeInactive = false): array {
        ss_rewards_ensure_schema();
        $conn = Database::getInstance()->getConnection();

        $sql = 'SELECT reward_id, name, description, points_cost, is_active, created_at FROM rewards_catalog';
        if (!$includeInactive) {
            $sql .= ' WHERE is_active = 1';
        }
        $sql .= ' ORDER BY points_cost ASC, reward_id ASC';

        $res = $conn->query($sql);
        if (!$res) { return []; }

        $rows = [];
        while ($row = $res->fetch_assoc()) {
            $rows[] = [
                'reward_id' => (int)($row['reward_id'] ?? 0),
                'name' => (string)($row['name'] ?? ''),
                'description' => (string)($row['description'] ?? ''),
                'points_cost' => (int)($row['points_cost'] ?? 0),
                'is_active' => (int)($row['is_active'] ?? 0) === 1,
                'created_at' => $row['created_at'] ?? null,
            ];
        }
        $res->free();

        return $rows;
    }
}

if (!function_exists('ss_rewards_get_user_redemptions')) {
    function ss_rewards_get_user_redemptions(int $userId, int $limit = 20): array {
        ss_rewards_ensure_schema();
        $conn = Database::getInstance()->getConnection();
        $limit = max(1, min(100, $limit));

        $sql = "SELECT rr.redemption_id, rr.points_spent, rr.status, rr.granted_payload, rr.redeemed_at,
                       rc.reward_id, rc.name AS reward_name
                FROM reward_redemptions rr
                JOIN rewards_catalog rc ON rc.reward_id = rr.reward_id
                WHERE rr.user_id = ?
                ORDER BY rr.redeemed_at DESC, rr.redemption_id DESC
                LIMIT {$limit}";

        $stmt = $conn->prepare($sql);
        if (!$stmt) { return []; }

        $stmt->bind_param('i', $userId);
        $stmt->execute();
        $res = $stmt->get_result();

        $rows = [];
        while ($row = $res->fetch_assoc()) {
            $rows[] = [
                'redemption_id' => (int)($row['redemption_id'] ?? 0),
                'reward_id' => (int)($row['reward_id'] ?? 0),
                'reward_name' => (string)($row['reward_name'] ?? ''),
                'points_spent' => (int)($row['points_spent'] ?? 0),
                'status' => (string)($row['status'] ?? 'granted'),
                'granted_payload' => $row['granted_payload'] ?? null,
                'redeemed_at' => $row['redeemed_at'] ?? null,
            ];
        }

        $stmt->close();
        return $rows;
    }
}

if (!function_exists('ss_rewards_redeem_reward')) {
    function ss_rewards_redeem_reward(int $userId, int $rewardId): array {
        ss_rewards_ensure_schema();
        if (ss_rewards_user_is_professional($userId)) {
            return ['success' => false, 'message' => 'Rewards are disabled for professional accounts.'];
        }
        if ($userId <= 0 || $rewardId <= 0) {
            return ['success' => false, 'message' => 'Invalid redemption request.'];
        }

        $conn = Database::getInstance()->getConnection();

        try {
            $conn->begin_transaction();
            ss_rewards_ensure_user_profile($conn, $userId);

            $rewardStmt = $conn->prepare('SELECT reward_id, name, description, points_cost, is_active FROM rewards_catalog WHERE reward_id = ? LIMIT 1 FOR UPDATE');
            if (!$rewardStmt) {
                throw new Exception('Reward lookup failed.');
            }
            $rewardStmt->bind_param('i', $rewardId);
            $rewardStmt->execute();
            $reward = $rewardStmt->get_result()->fetch_assoc();
            $rewardStmt->close();

            if (!$reward || (int)($reward['is_active'] ?? 0) !== 1) {
                throw new Exception('Reward is unavailable.');
            }

            $cost = (int)($reward['points_cost'] ?? 0);
            if ($cost <= 0) {
                throw new Exception('Reward cost is invalid.');
            }

            $totalPoints = ss_rewards_total_points_tx($conn, $userId);
            if ($totalPoints < $cost) {
                throw new Exception('Insufficient points for this reward.');
            }

            $payload = json_encode([
                'reward_name' => (string)($reward['name'] ?? ''),
                'grant_mode' => 'instant',
                'granted_note' => 'Reward granted successfully.'
            ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

            $redStmt = $conn->prepare('INSERT INTO reward_redemptions (user_id, reward_id, points_spent, status, granted_payload, redeemed_at) VALUES (?, ?, ?, \"granted\", ?, NOW())');
            if (!$redStmt) {
                throw new Exception('Failed to create redemption record.');
            }
            $redStmt->bind_param('iiis', $userId, $rewardId, $cost, $payload);
            if (!$redStmt->execute()) {
                $redStmt->close();
                throw new Exception('Failed to save redemption.');
            }
            $redemptionId = (int)$conn->insert_id;
            $redStmt->close();

            $action = 'reward_redeem:' . (string)($reward['name'] ?? ('reward_' . $rewardId));
            $metaJson = json_encode(['reward_id' => $rewardId, 'redemption_id' => $redemptionId], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
            $ledgerStmt = $conn->prepare('INSERT INTO points_ledger (user_id, action, points, metadata_json) VALUES (?, ?, ?, ?)');
            if (!$ledgerStmt) {
                throw new Exception('Failed to write redemption ledger.');
            }
            $negative = -1 * abs($cost);
            $ledgerStmt->bind_param('isis', $userId, $action, $negative, $metaJson);
            if (!$ledgerStmt->execute()) {
                $ledgerStmt->close();
                throw new Exception('Failed to save redemption transaction.');
            }
            $ledgerStmt->close();

            $up = $conn->prepare('UPDATE user_profiles SET monthly_points = monthly_points - ? WHERE user_id = ?');
            if (!$up) {
                throw new Exception('Failed to update monthly profile points.');
            }
            $up->bind_param('ii', $cost, $userId);
            if (!$up->execute()) {
                $up->close();
                throw new Exception('Failed to apply monthly deduction.');
            }
            $up->close();

            $tier = ss_rewards_refresh_tier_tx($conn, $userId);
            $newTotal = ss_rewards_total_points_tx($conn, $userId);

            ss_rewards_log_event_tx($conn, $userId, 'reward_redeemed', 'Reward redeemed successfully.', [
                'redemption_id' => $redemptionId,
                'reward_id' => $rewardId,
                'reward_name' => (string)($reward['name'] ?? ''),
                'points_spent' => $cost,
                'remaining_points' => $newTotal,
                'tier_status' => $tier,
            ]);

            $conn->commit();

            return [
                'success' => true,
                'redemption_id' => $redemptionId,
                'reward' => [
                    'reward_id' => (int)$reward['reward_id'],
                    'name' => (string)$reward['name'],
                    'description' => (string)$reward['description'],
                    'points_cost' => $cost,
                ],
                'remaining_points' => $newTotal,
                'tier_status' => $tier,
            ];
        } catch (Throwable $e) {
            @$conn->rollback();
            return ['success' => false, 'message' => $e->getMessage()];
        }
    }
}

if (!function_exists('ss_rewards_get_leaderboard')) {
    function ss_rewards_get_leaderboard(string $period = 'all', string $category = 'all', int $limit = 20): array {
        ss_rewards_ensure_schema();
        $conn = Database::getInstance()->getConnection();

        $period = strtolower(trim($period));
        $category = strtolower(trim($category));
        $limit = max(1, min(100, $limit));

        $where = [];
        $bindTypes = '';
        $bindValues = [];

        if ($period === 'daily') {
            $where[] = 'DATE(pl.`timestamp`) = UTC_DATE()';
        } elseif ($period === 'weekly') {
            $where[] = 'pl.`timestamp` >= DATE_SUB(UTC_TIMESTAMP(), INTERVAL 7 DAY)';
        } elseif ($period === 'monthly') {
            $where[] = 'pl.`timestamp` >= DATE_SUB(UTC_TIMESTAMP(), INTERVAL 30 DAY)';
        }

        if ($category === 'members') {
            $where[] = "u.user_type IN ('patient','volunteer','community_healer')";
        } elseif ($category === 'supporters') {
            $where[] = "u.user_type IN ('supporter')";
        } elseif ($category === 'professionals') {
            $where[] = "u.user_type = 'professional'";
        }

        $whereSql = '';
        if (!empty($where)) {
            $whereSql = 'WHERE ' . implode(' AND ', $where);
        }

        $sql = "SELECT u.user_id, u.username, u.full_name, u.user_type, COALESCE(SUM(pl.points),0) AS points_total
                FROM users u
                LEFT JOIN points_ledger pl ON pl.user_id = u.user_id
                {$whereSql}
                GROUP BY u.user_id, u.username, u.full_name, u.user_type
                HAVING points_total <> 0
                ORDER BY points_total DESC, u.user_id ASC
                LIMIT {$limit}";

        $stmt = $conn->prepare($sql);
        if (!$stmt) { return []; }

        if ($bindTypes !== '') {
            $stmt->bind_param($bindTypes, ...$bindValues);
        }
        $stmt->execute();
        $res = $stmt->get_result();

        $rows = [];
        $rank = 0;
        while ($row = $res->fetch_assoc()) {
            $rank++;
            $uid = (int)($row['user_id'] ?? 0);
            $displayName = ss_signup_display_name((string)($row['full_name'] ?? ''), $uid, false, (string)($row['username'] ?? ''));

            $rows[] = [
                'rank' => $rank,
                'user_id' => $uid,
                'display_name' => $displayName,
                'username' => (string)($row['username'] ?? ''),
                'user_type' => (string)($row['user_type'] ?? ''),
                'points_total' => (int)($row['points_total'] ?? 0),
            ];
        }

        $stmt->close();
        return $rows;
    }
}

if (!function_exists('ss_rewards_monthly_reset')) {
    function ss_rewards_monthly_reset(): array {
        ss_rewards_ensure_schema();
        $conn = Database::getInstance()->getConnection();

        try {
            $conn->begin_transaction();

            $sql = "UPDATE user_profiles SET monthly_points = 0, tier_status = 'Bronze'";
            $ok = @$conn->query($sql);
            if (!$ok) {
                throw new Exception('Failed to reset monthly points.');
            }

            $affected = (int)$conn->affected_rows;

            ss_rewards_log_event_tx($conn, null, 'monthly_reset', 'Monthly points reset completed.', [
                'affected_profiles' => $affected,
                'executed_at_utc' => gmdate('Y-m-d H:i:s'),
            ]);

            $conn->commit();
            return ['success' => true, 'affected_profiles' => $affected];
        } catch (Throwable $e) {
            @$conn->rollback();
            return ['success' => false, 'message' => $e->getMessage()];
        }
    }
}
