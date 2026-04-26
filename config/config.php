<?php

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (!function_exists('ss_env')) {
    function ss_env($key, $default = null) {
        $val = getenv($key);
        return ($val === false) ? $default : $val;
    }
}

$__ss_local_config_file = __DIR__ . '/config.local.php';
$__ss_local_config = [];
if (is_file($__ss_local_config_file)) {
    $maybe = require $__ss_local_config_file;
    if (is_array($maybe)) {
        $__ss_local_config = $maybe;
    }
}

if (!defined('APP_DEBUG')) {
    $debugRaw = ss_env('SAFESPACE_DEBUG', '1');
    define('APP_DEBUG', in_array(strtolower((string)$debugRaw), ['1', 'true', 'yes', 'on'], true));
}

if (!defined('SS_ENABLE_DEMO_SEEDING')) {
    $demoSeedRaw = ss_env('SAFESPACE_DEMO_SEED', APP_DEBUG ? '1' : '0');
    define('SS_ENABLE_DEMO_SEEDING', in_array(strtolower((string)$demoSeedRaw), ['1', 'true', 'yes', 'on'], true));
}

if (!defined('DB_HOST')) {
    define('DB_HOST', $__ss_local_config['DB_HOST'] ?? ss_env('SAFESPACE_DB_HOST', 'localhost'));
}
if (!defined('DB_USER')) {
    define('DB_USER', $__ss_local_config['DB_USER'] ?? ss_env('SAFESPACE_DB_USER', 'root'));
}
if (!defined('DB_PASS')) {

    define('DB_PASS', $__ss_local_config['DB_PASS'] ?? ss_env('SAFESPACE_DB_PASS', ''));
}
if (!defined('DB_NAME')) {
    define('DB_NAME', $__ss_local_config['DB_NAME'] ?? ss_env('SAFESPACE_DB_NAME', 'safe_space_db'));
}
if (!defined('DB_PORT')) {
    define('DB_PORT', (int)($__ss_local_config['DB_PORT'] ?? ss_env('SAFESPACE_DB_PORT', '3306')));
}

define('SITE_NAME', 'Safe Space');
define('SITE_URL', 'http://localhost/SafeSpaceNew/');
define('SITE_EMAIL', 'support@safespace.com');

define('PASSWORD_MIN_LENGTH', 8);
define('SESSION_LIFETIME', 3600);
define('MAX_LOGIN_ATTEMPTS', 5);

define('UPLOAD_PATH', __DIR__ . '/../uploads/');
define('MAX_FILE_SIZE', 5242880);

date_default_timezone_set('UTC');

error_reporting(APP_DEBUG ? E_ALL : 0);
ini_set('display_errors', APP_DEBUG ? '1' : '0');

class Database {
    private static $instance = null;
    private $conn;
    
    private function __construct() {
        try {
            // Prevent raw mysqli warnings leaking to the page; we'll handle errors ourselves.
            mysqli_report(MYSQLI_REPORT_OFF);
            $this->conn = @new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME, (int)DB_PORT);
            
            if ($this->conn->connect_errno) {
                // Keep details only for debug.
                $errno = $this->conn->connect_errno;
                $detail = $this->conn->connect_error;

                // 1045 = ER_ACCESS_DENIED_ERROR (bad user/pass or host).
                if ($errno === 1045) {
                    $hint = "Access denied for database user. Check DB_USER/DB_PASS (and DB_HOST/DB_PORT) in config/config.local.php.";
                    if (APP_DEBUG) {
                        $hint .= " Effective: host=" . DB_HOST . "; port=" . DB_PORT . "; user=" . DB_USER . "; db=" . DB_NAME . ".";
                    }
                    throw new Exception($hint . (APP_DEBUG ? (" (MySQL: " . $detail . ")") : ""));
                }

                throw new Exception(APP_DEBUG ? ("Connection failed: " . $detail) : "Connection failed.");
            }
            
            $this->conn->set_charset("utf8mb4");
        } catch (Exception $e) {
            if (APP_DEBUG) {
                die("Database Connection Error: " . $e->getMessage());
            }
            die("Database Connection Error. Please check database credentials.");
        }
    }
    
    public static function getInstance() {
        if (self::$instance === null) {
            self::$instance = new Database();
        }
        return self::$instance;
    }
    
    public function getConnection() {
        return $this->conn;
    }
    
    public function escape($string) {
        return $this->conn->real_escape_string($string);
    }
    
    public function query($sql) {
        return $this->conn->query($sql);
    }
    
    public function prepare($sql) {
        return $this->conn->prepare($sql);
    }
    
    public function getLastInsertId() {
        return $this->conn->insert_id;
    }
}

// Helper Functions
function sanitize_input($data) {
    $data = trim($data);
    $data = stripslashes($data);
    $data = htmlspecialchars($data, ENT_QUOTES, 'UTF-8');
    return $data;
}

function get_anonymous_display_name($user_id) {
    $user_id = (int)$user_id;
    if ($user_id <= 0) {
        return 'Anonymous';
    }

    $salt = defined('SITE_URL') ? SITE_URL : 'SafeSpace';
    $hash = hash('sha256', $salt . '|anon|' . $user_id);
    $tag = strtoupper(substr($hash, 0, 6));
    return 'Anonymous-' . $tag;
}

function ss_signup_display_name(?string $signup_full_name, int $user_id = 0, bool $is_anonymous = false, ?string $secondary_name = null): string {
    if ($is_anonymous) {
        return get_anonymous_display_name((int)$user_id);
    }

    $primary = trim((string)($signup_full_name ?? ''));
    if ($primary !== '') {
        return $primary;
    }

    $secondary = trim((string)($secondary_name ?? ''));
    if ($secondary !== '') {
        return $secondary;
    }

    return 'User';
}
// End of updated code.

function validate_email($email) {
    return filter_var($email, FILTER_VALIDATE_EMAIL);
}

function validate_password($password) {
    // At least 8 characters, 1 uppercase, 1 lowercase, 1 number, 1 special character
    $pattern = '/^(?=.*[a-z])(?=.*[A-Z])(?=.*\d)(?=.*[@$!%*?&])[A-Za-z\d@$!%*?&]{8,}$/';
    return preg_match($pattern, $password);
}

function hash_password($password) {
    return password_hash($password, PASSWORD_BCRYPT, ['cost' => 12]);
}

function verify_password($password, $hash) {
    return password_verify($password, $hash);
}

function generate_token($length = 32) {
    return bin2hex(random_bytes($length));
}

function generate_unique_user_id($full_name, $user_id = null) {
    /**
     * Generate a unique User ID using letters from the name + random numbers
     * Format: [Letters from name][5 digits] e.g., "JD18452"
     */
    $db = Database::getInstance();
    $conn = $db->getConnection();
    
    // Extract letters from full name
    $name_letters = '';
    if (!empty($full_name)) {
        // Get first letter of first and last name, or just first name
        $parts = explode(' ', trim($full_name));
        if (count($parts) >= 2) {
            $name_letters = strtoupper($parts[0][0] . $parts[count($parts)-1][0]);
        } else {
            // Single name - take first 2 letters
            $name_letters = strtoupper(substr($parts[0], 0, 2));
        }
    }
    
    // If we couldn't get letters from name, use default
    if (strlen($name_letters) < 2) {
        $name_letters = 'US'; // Default for 'User'
    }
    
    // Generate unique ID with random numbers
    $max_attempts = 100;
    for ($i = 0; $i < $max_attempts; $i++) {
        $random_nums = str_pad(rand(0, 99999), 5, '0', STR_PAD_LEFT);
        $candidate = $name_letters . $random_nums;
        
        // Check if this unique_user_id already exists
        $stmt = $conn->prepare("SELECT user_id FROM users WHERE unique_user_id = ? LIMIT 1");
        $stmt->bind_param("s", $candidate);
        $stmt->execute();
        $result = $stmt->get_result();
        $stmt->close();
        
        if ($result->num_rows === 0) {
            return $candidate; // Found unique ID
        }
    }
    
    // Fallback: use a more unique format with timestamp
    return $name_letters . time() % 100000;
}

function redirect($url) {
    header("Location: $url");
    exit();
}

function is_logged_in() {
    return isset($_SESSION['user_id']) && isset($_SESSION['user_type']);
}

function is_admin_logged_in() {
    return isset($_SESSION['admin_id']) && isset($_SESSION['admin_role']);
}

function get_user_id() {
    return $_SESSION['user_id'] ?? null;
}

function get_user_type() {
    return $_SESSION['user_type'] ?? null;
}

/**
 * Refresh user session data from database
 * Ensures that user_type and other session data stay in sync with database
 * This is called on page load to catch role changes made by admins
 */
function refresh_user_session_from_db() {
    if (!isset($_SESSION['user_id'])) {
        return false;
    }
    
    try {
        $conn = Database::getInstance()->getConnection();
        $user_id = (int)$_SESSION['user_id'];
        
        $stmt = $conn->prepare("SELECT user_id, user_type, full_name, username, email, is_active FROM users WHERE user_id = ? LIMIT 1");
        if (!$stmt) {
            return false;
        }
        
        $stmt->bind_param('i', $user_id);
        $stmt->execute();
        $result = $stmt->get_result();
        $user = $result->fetch_assoc();
        $stmt->close();
        
        if (!$user) {
            return false;
        }
        
        // Update session with current database values
        $_SESSION['user_type'] = $user['user_type'] ?? 'patient';
        $_SESSION['full_name'] = $user['full_name'] ?? '';
        $_SESSION['username'] = $user['username'] ?? '';
        $_SESSION['email'] = $user['email'] ?? '';
        
        return true;
    } catch (Exception $e) {
        // Silently fail - don't break page load if database query fails
        return false;
    }
}

function get_admin_id() {
    return $_SESSION['admin_id'] ?? null;
}

function set_flash_message($type, $message) {
    $_SESSION['flash_type'] = $type;
    $_SESSION['flash_message'] = $message;
}

function get_flash_message() {
    if (isset($_SESSION['flash_message'])) {
        $type = $_SESSION['flash_type'];
        $message = $_SESSION['flash_message'];
        unset($_SESSION['flash_type']);
        unset($_SESSION['flash_message']);
        return ['type' => $type, 'message' => $message];
    }
    return null;
}

function log_activity($user_id, $activity_type, $description, $ip_address = null, $user_agent = null) {
    $db = Database::getInstance();
    $conn = $db->getConnection();
    
    $ip_address = $ip_address ?? $_SERVER['REMOTE_ADDR'];
    $user_agent = $user_agent ?? $_SERVER['HTTP_USER_AGENT'];
    
    $stmt = $conn->prepare("INSERT INTO activity_log (user_id, activity_type, activity_description, ip_address, user_agent) VALUES (?, ?, ?, ?, ?)");
    $stmt->bind_param("issss", $user_id, $activity_type, $description, $ip_address, $user_agent);
    $stmt->execute();
    $stmt->close();
}

// Notifications
// updated by shuvo starts
function add_notification(
    $user_id,
    $type,
    $title,
    $message,
    $category = 'system',
    $priority = 'low',
    $is_important = false,
    $scheduled_at = null,
    $expires_at = null,
    $sent_by_admin_id = null,
    $batch_id = null
) {
    $db = Database::getInstance();
    $conn = $db->getConnection();

    $category = in_array($category, ['system', 'announcement', 'direct_message'], true) ? $category : 'system';
    $priority = in_array($priority, ['low', 'medium', 'high'], true) ? $priority : 'low';
    $is_important = !empty($is_important) ? 1 : 0;
    $sent_by_admin_id = !empty($sent_by_admin_id) ? (int)$sent_by_admin_id : null;
    $batch_id = ($batch_id !== null && $batch_id !== '') ? (string)$batch_id : null;
    $scheduled_at = ($scheduled_at !== null && $scheduled_at !== '') ? (string)$scheduled_at : null;
    $expires_at = ($expires_at !== null && $expires_at !== '') ? (string)$expires_at : null;

    $stmt = $conn->prepare(
        "INSERT INTO notifications\n            (user_id, type, category, batch_id, priority, is_important, scheduled_at, expires_at, sent_by_admin_id, title, message)\n         VALUES\n            (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)"
    );
    $stmt->bind_param(
        "issssississ",
        $user_id,
        $type,
        $category,
        $batch_id,
        $priority,
        $is_important,
        $scheduled_at,
        $expires_at,
        $sent_by_admin_id,
        $title,
        $message
    );
    $stmt->execute();
    $stmt->close();
}

function ss_notification_is_active_sql(): string {
    return "(scheduled_at IS NULL OR scheduled_at <= NOW()) AND (expires_at IS NULL OR expires_at > NOW())";
}

function ss_get_notifications_by_category($user_id, $category, $limit = 20, $only_unread = false) {
    $db = Database::getInstance();
    $conn = $db->getConnection();

    $category = in_array($category, ['system', 'announcement', 'direct_message'], true) ? $category : 'system';
    $limit = (int)$limit;
    if ($limit <= 0) { $limit = 20; }

    $sql = "SELECT notification_id, type, category, batch_id, priority, is_important, title, message, is_read, created_at, read_at, scheduled_at, expires_at\n            FROM notifications\n            WHERE user_id = ? AND category = ? AND " . ss_notification_is_active_sql();
    if ($only_unread) {
        $sql .= " AND is_read = FALSE";
    }
    $sql .= " ORDER BY created_at DESC LIMIT ?";

    $stmt = $conn->prepare($sql);
    $stmt->bind_param('isi', $user_id, $category, $limit);
    $stmt->execute();
    $result = $stmt->get_result();
    $rows = [];
    while ($row = $result->fetch_assoc()) { $rows[] = $row; }
    $stmt->close();
    return $rows;
}
// updated by shuvo ends

// updated by shuvo starts
function get_notifications($user_id, $limit = 20) {
    $db = Database::getInstance();
    $conn = $db->getConnection();
    $stmt = $conn->prepare(
        "SELECT notification_id, type, category, batch_id, priority, is_important, title, message, is_read, created_at, read_at, scheduled_at, expires_at\n         FROM notifications\n         WHERE user_id = ? AND " . ss_notification_is_active_sql() . "\n         ORDER BY created_at DESC\n         LIMIT ?"
    );
    $stmt->bind_param("ii", $user_id, $limit);
    $stmt->execute();
    $result = $stmt->get_result();
    $notifications = [];
    while ($row = $result->fetch_assoc()) { $notifications[] = $row; }
    $stmt->close();
    return $notifications;
}

function ss_get_unread_notification_count($user_id): int {
    $db = Database::getInstance();
    $conn = $db->getConnection();
    $stmt = $conn->prepare(
        "SELECT COUNT(*) AS c\n         FROM notifications\n         WHERE user_id = ? AND is_read = FALSE AND " . ss_notification_is_active_sql()
    );
    $stmt->bind_param('i', $user_id);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    return (int)($row['c'] ?? 0);
}
// updated by shuvo ends

// updated by shuvo starts
function mark_notification_read($notification_id, $user_id = null) {
    $db = Database::getInstance();
    $conn = $db->getConnection();

    $notification_id = (int)$notification_id;
    $user_id = ($user_id !== null) ? (int)$user_id : null;
    if ($notification_id <= 0) { return; }

    if (!empty($user_id)) {
        $stmt = $conn->prepare("UPDATE notifications SET is_read = TRUE, read_at = NOW() WHERE notification_id = ? AND user_id = ?");
        $stmt->bind_param("ii", $notification_id, $user_id);
    } else {
        $stmt = $conn->prepare("UPDATE notifications SET is_read = TRUE, read_at = NOW() WHERE notification_id = ?");
        $stmt->bind_param("i", $notification_id);
    }
    $stmt->execute();
    $stmt->close();
}
// updated by shuvo ends

// Access control helpers
function require_login() {
    if (!is_logged_in()) { redirect('../auth/login.php'); }
}

function require_admin() {
    if (!is_admin_logged_in()) { redirect('../auth/admin_login.php'); }
}

// updated by shuvo (start)
function ss_admin_audit_log(string $action, ?string $target_type = null, $target_ref = null, ?array $metadata = null): void {
    if (!is_admin_logged_in()) { return; }

    $db = Database::getInstance();
    $conn = $db->getConnection();

    $action = trim($action);
    if ($action === '') { return; }

    $admin_id = (int)(get_admin_id() ?? 0);
    $target_type = ($target_type !== null) ? trim($target_type) : null;
    $target_ref_str = ($target_ref === null) ? null : trim((string)$target_ref);
    $ip = $_SERVER['REMOTE_ADDR'] ?? null;
    $ua = $_SERVER['HTTP_USER_AGENT'] ?? null;

    $tblRes = @$conn->query("SHOW TABLES LIKE 'admin_audit_logs'");
    $has = ($tblRes && $tblRes->num_rows > 0);
    if ($tblRes) { $tblRes->free(); }
    if (!$has) { return; }

    $meta_json = null;
    if (is_array($metadata) && !empty($metadata)) {
        $encoded = json_encode($metadata, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if (is_string($encoded) && $encoded !== 'null') {
            $meta_json = $encoded;
        }
    }

    $stmt = @$conn->prepare(
        'INSERT INTO admin_audit_logs (admin_id, action, target_type, target_ref, metadata_json, ip_address, user_agent) VALUES (?, ?, ?, ?, ?, ?, ?)'
    );
    if (!$stmt) { return; }

    $admin_id_param = ($admin_id > 0) ? $admin_id : null;
    $stmt->bind_param(
        'issssss',
        $admin_id_param,
        $action,
        $target_type,
        $target_ref_str,
        $meta_json,
        $ip,
        $ua
    );
    @$stmt->execute();
    $stmt->close();
}

function ss_platform_setting_get(string $key, $default = null) {
    $key = trim($key);
    if ($key === '') { return $default; }

    $db = Database::getInstance();
    $conn = $db->getConnection();

    $tblRes = @$conn->query("SHOW TABLES LIKE 'platform_settings'");
    $has = ($tblRes && $tblRes->num_rows > 0);
    if ($tblRes) { $tblRes->free(); }
    if (!$has) { return $default; }

    $stmt = @$conn->prepare('SELECT setting_value FROM platform_settings WHERE setting_key = ? LIMIT 1');
    if (!$stmt) { return $default; }
    $stmt->bind_param('s', $key);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    if (!$row) { return $default; }
    return $row['setting_value'];
}

function ss_platform_setting_set(string $key, ?string $value, ?int $admin_id = null): bool {
    if (!is_admin_logged_in()) { return false; }

    $key = trim($key);
    if ($key === '') { return false; }

    $db = Database::getInstance();
    $conn = $db->getConnection();

    $tblRes = @$conn->query("SHOW TABLES LIKE 'platform_settings'");
    $has = ($tblRes && $tblRes->num_rows > 0);
    if ($tblRes) { $tblRes->free(); }
    if (!$has) { return false; }

    $admin_id = $admin_id ?? (int)(get_admin_id() ?? 0);
    $admin_id_param = ($admin_id > 0) ? $admin_id : null;

    $stmt = @$conn->prepare(
        'INSERT INTO platform_settings (setting_key, setting_value, updated_by) VALUES (?, ?, ?) '
        . 'ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value), updated_by = VALUES(updated_by), updated_at = CURRENT_TIMESTAMP'
    );
    if (!$stmt) { return false; }
    $stmt->bind_param('ssi', $key, $value, $admin_id_param);
    $ok = @$stmt->execute();
    $stmt->close();

    if ($ok) {
        ss_admin_audit_log('platform_setting_set', 'platform_setting', $key, ['value' => $value]);
    }

    return (bool)$ok;
}
// updated by shuvo (end)

function require_role($role) {
    if (!is_logged_in()) { redirect('../auth/login.php'); }
    if (get_user_type() !== $role) { redirect('../dashboard/index.php'); }
}

// Professional role helpers
function is_professional() {
    return get_user_type() === 'professional';
}

function require_not_professional($redirectUrl = '../dashboard/index.php', $flashMessage = 'This feature is not available for professional accounts.') {
    if (is_logged_in() && is_professional()) {
        set_flash_message('info', $flashMessage);
        redirect($redirectUrl);
    }
}

function get_professional_profile($user_id) {
    $user_id = (int)$user_id;
    if ($user_id <= 0) { return null; }

    $db = Database::getInstance();
    $conn = $db->getConnection();
    $stmt = $conn->prepare("SELECT full_name, specialization, bio, consultation_fee, works_with_kids, license_number, license_state, license_country, degree, degree_type, education_institution, graduation_year, years_of_experience, credentials, languages, therapy_approaches, availability_schedule, is_accepting_patients, verification_status FROM professionals WHERE user_id = ? LIMIT 1");
    if (!$stmt) { return null; }
    $stmt->bind_param('i', $user_id);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    return $row ?: null;
}

// -------------------------
// DB migration helpers (best-effort)
// -------------------------

function ss_db_table_exists(mysqli $conn, string $table): bool {
    $table = trim($table);
    if ($table === '') { return false; }
    $res = @$conn->query("SHOW TABLES LIKE '" . $conn->real_escape_string($table) . "'");
    if (!$res) { return false; }
    $ok = $res->num_rows > 0;
    $res->free();
    return $ok;
}

function ss_db_columns(mysqli $conn, string $table): array {
    $cols = [];
    if (!ss_db_table_exists($conn, $table)) { return $cols; }
    $res = @$conn->query('SHOW COLUMNS FROM ' . $table);
    if (!$res) { return $cols; }
    while ($r = $res->fetch_assoc()) {
        $field = strtolower((string)($r['Field'] ?? ''));
        if ($field !== '') {
            $cols[$field] = true;
        }
    }
    $res->free();
    return $cols;
}

function ss_db_add_column_if_missing(mysqli $conn, string $table, string $column, string $definitionSql): void {
    $table = trim($table);
    $column = trim($column);
    if ($table === '' || $column === '' || $definitionSql === '') { return; }

    $cols = ss_db_columns($conn, $table);
    if (isset($cols[strtolower($column)])) { return; }

    // Best-effort; ignore failures (shared hosting / limited privileges).
    @$conn->query('ALTER TABLE ' . $table . ' ADD COLUMN ' . $column . ' ' . $definitionSql);
}

function ensure_professionals_table(): void {
    $db = Database::getInstance();
    $conn = $db->getConnection();

    $sql = "CREATE TABLE IF NOT EXISTS professionals (
        professional_id INT AUTO_INCREMENT PRIMARY KEY,
        user_id INT NOT NULL,
        full_name VARCHAR(120) NOT NULL,
        specialization VARCHAR(120) NOT NULL,
        bio TEXT NULL,
        consultation_fee DECIMAL(10,2) NOT NULL DEFAULT 0.00,
        works_with_kids TINYINT(1) NOT NULL DEFAULT 0,
        license_number VARCHAR(80) NOT NULL,
        license_state VARCHAR(80) NULL,
        license_country VARCHAR(80) NULL,
        degree VARCHAR(120) NOT NULL,
        degree_type VARCHAR(80) NULL,
        education_institution VARCHAR(140) NULL,
        graduation_year INT NULL,
        years_of_experience INT NOT NULL DEFAULT 0,
        credentials TEXT NULL,
        languages VARCHAR(255) NULL,
        therapy_approaches TEXT NULL,
        availability_schedule TEXT NULL,
        is_accepting_patients TINYINT(1) NOT NULL DEFAULT 1,
        verification_status ENUM('pending','verified','rejected') NOT NULL DEFAULT 'pending',
        verified_at DATETIME NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        UNIQUE KEY uq_user (user_id),
        INDEX idx_spec (specialization),
        INDEX idx_verified (verification_status),
        FOREIGN KEY (user_id) REFERENCES users(user_id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";
    @$conn->query($sql);

    // Backfill new fields for older installs.
    ss_db_add_column_if_missing($conn, 'professionals', 'bio', 'TEXT NULL');
    ss_db_add_column_if_missing($conn, 'professionals', 'consultation_fee', 'DECIMAL(10,2) NOT NULL DEFAULT 0.00');
    ss_db_add_column_if_missing($conn, 'professionals', 'works_with_kids', 'TINYINT(1) NOT NULL DEFAULT 0');
    ss_db_add_column_if_missing($conn, 'professionals', 'license_state', 'VARCHAR(80) NULL');
    ss_db_add_column_if_missing($conn, 'professionals', 'license_country', 'VARCHAR(80) NULL');
    ss_db_add_column_if_missing($conn, 'professionals', 'degree_type', 'VARCHAR(80) NULL');
    ss_db_add_column_if_missing($conn, 'professionals', 'education_institution', 'VARCHAR(140) NULL');
    ss_db_add_column_if_missing($conn, 'professionals', 'graduation_year', 'INT NULL');
    ss_db_add_column_if_missing($conn, 'professionals', 'languages', 'VARCHAR(255) NULL');
    ss_db_add_column_if_missing($conn, 'professionals', 'therapy_approaches', 'TEXT NULL');
    ss_db_add_column_if_missing($conn, 'professionals', 'credentials', 'TEXT NULL');
    ss_db_add_column_if_missing($conn, 'professionals', 'availability_schedule', 'TEXT NULL');
    ss_db_add_column_if_missing($conn, 'professionals', 'verified_at', 'DATETIME NULL');
}

function ensure_professional_availability_table(): void {
    $db = Database::getInstance();
    $conn = $db->getConnection();

    $sql = "CREATE TABLE IF NOT EXISTS professional_availability (
        id INT AUTO_INCREMENT PRIMARY KEY,
        professional_id INT NOT NULL,
        day_of_week TINYINT NOT NULL,
        start_time TIME NOT NULL,
        end_time TIME NOT NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        UNIQUE KEY uq_prof_slot (professional_id, day_of_week, start_time, end_time),
        INDEX idx_prof_day (professional_id, day_of_week),
        FOREIGN KEY (professional_id) REFERENCES users(user_id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";
    @$conn->query($sql);
}

function seed_professionals_demo_data_if_empty(int $targetCount = 12): void {
    if (!defined('SS_ENABLE_DEMO_SEEDING') || !SS_ENABLE_DEMO_SEEDING) {
        return;
    }

    if (function_exists('ensure_professionals_table')) {
        ensure_professionals_table();
    }

    $db = Database::getInstance();
    $conn = $db->getConnection();

    $totalCount = 0;
    $kidsCount = 0;
    $res = @$conn->query("SELECT COUNT(*) AS c, SUM(CASE WHEN works_with_kids = 1 THEN 1 ELSE 0 END) AS kids_c FROM professionals");
    if ($res) {
        $row = $res->fetch_assoc() ?: [];
        $totalCount = (int)($row['c'] ?? 0);
        $kidsCount = (int)($row['kids_c'] ?? 0);
        $res->free();
    }

    $minKids = 4;
    if ($totalCount >= $targetCount && $kidsCount >= $minKids) {
        return;
    }

    $demoPassword = 'Pro@12345';
    $passwordHash = password_hash($demoPassword, PASSWORD_BCRYPT, ['cost' => 12]);

    $profiles = [
        ['name' => 'Dr. Aisha Rahman', 'spec' => 'Clinical Psychology', 'kids' => 1, 'fee' => 900, 'years' => 8, 'languages' => 'English, Bangla', 'bio' => 'Gentle, evidence-based support for anxiety, mood, and stress. Kids-friendly sessions available.', 'license' => 'DEMO-AISHA-001', 'country' => 'BD', 'degree' => 'MSc Psychology'],
        ['name' => 'Dr. Farhan Ahmed', 'spec' => 'Child & Adolescent Therapy', 'kids' => 1, 'fee' => 850, 'years' => 6, 'languages' => 'English, Bangla', 'bio' => 'Supports children with big feelings, school stress, and confidence building.', 'license' => 'DEMO-FARHAN-002', 'country' => 'BD', 'degree' => 'MA Counseling'],
        ['name' => 'Nusrat Jahan', 'spec' => 'Counseling Psychology', 'kids' => 0, 'fee' => 700, 'years' => 5, 'languages' => 'English', 'bio' => 'Warm, structured sessions focused on coping skills and daily routines.', 'license' => 'DEMO-NUSRAT-003', 'country' => 'BD', 'degree' => 'MSc Counseling'],
        ['name' => 'Dr. Tanvir Hasan', 'spec' => 'Trauma-Informed Care', 'kids' => 0, 'fee' => 1100, 'years' => 10, 'languages' => 'English, Bangla', 'bio' => 'Trauma-informed approach for recovery, grounding, and safer coping.', 'license' => 'DEMO-TANVIR-004', 'country' => 'BD', 'degree' => 'PhD Psychology'],
        ['name' => 'Sadia Karim', 'spec' => 'Family Therapy', 'kids' => 1, 'fee' => 950, 'years' => 7, 'languages' => 'English, Bangla', 'bio' => 'Family sessions that focus on communication, boundaries, and support at home.', 'license' => 'DEMO-SADIA-005', 'country' => 'BD', 'degree' => 'MSc Family Therapy'],
        ['name' => 'Dr. Mehedi Islam', 'spec' => 'Behavioral Therapy', 'kids' => 1, 'fee' => 800, 'years' => 6, 'languages' => 'English', 'bio' => 'Practical tools for behavior change, routines, and calm problem-solving.', 'license' => 'DEMO-MEHEDI-006', 'country' => 'BD', 'degree' => 'MSc Psychology'],
        ['name' => 'Riya Chowdhury', 'spec' => 'Mindfulness & Stress', 'kids' => 0, 'fee' => 650, 'years' => 4, 'languages' => 'English, Bangla', 'bio' => 'Mindfulness, breathing, and gentle structure for stress relief.', 'license' => 'DEMO-RIYA-007', 'country' => 'BD', 'degree' => 'MA Counseling'],
        ['name' => 'Dr. Kamal Hossain', 'spec' => 'Sleep & Anxiety', 'kids' => 0, 'fee' => 750, 'years' => 9, 'languages' => 'English', 'bio' => 'Sleep routines, anxiety coping plans, and supportive goal setting.', 'license' => 'DEMO-KAMAL-008', 'country' => 'BD', 'degree' => 'MSc Psychology'],
        ['name' => 'Maliha Sultana', 'spec' => 'School Counseling', 'kids' => 1, 'fee' => 600, 'years' => 5, 'languages' => 'English, Bangla', 'bio' => 'School stress, friendships, confidence, and healthy habits for kids.', 'license' => 'DEMO-MALIHA-009', 'country' => 'BD', 'degree' => 'MA Education'],
        ['name' => 'Dr. Imran Kabir', 'spec' => 'Depression Support', 'kids' => 0, 'fee' => 950, 'years' => 11, 'languages' => 'English', 'bio' => 'Supportive sessions focused on mood, motivation, and daily functioning.', 'license' => 'DEMO-IMRAN-010', 'country' => 'BD', 'degree' => 'PhD Psychology'],
        ['name' => 'Sara Nayeem', 'spec' => 'Relationship Counseling', 'kids' => 0, 'fee' => 780, 'years' => 6, 'languages' => 'English, Bangla', 'bio' => 'Communication skills, conflict repair, and healthy boundaries.', 'license' => 'DEMO-SARA-011', 'country' => 'BD', 'degree' => 'MA Counseling'],
        ['name' => 'Dr. Zarin Haque', 'spec' => 'ADHD Support', 'kids' => 1, 'fee' => 880, 'years' => 7, 'languages' => 'English', 'bio' => 'Focus skills, routines, and kid-friendly strategies for attention challenges.', 'license' => 'DEMO-ZARIN-012', 'country' => 'BD', 'degree' => 'MSc Clinical Psychology'],
        ['name' => 'Dr. Omar Faruk', 'spec' => 'Anger Management', 'kids' => 1, 'fee' => 720, 'years' => 6, 'languages' => 'English, Bangla', 'bio' => 'Tools for calming, problem-solving, and repairing after conflict.', 'license' => 'DEMO-OMAR-013', 'country' => 'BD', 'degree' => 'MSc Psychology'],
        ['name' => 'Fahima Akter', 'spec' => 'Self-Esteem Coaching', 'kids' => 1, 'fee' => 550, 'years' => 3, 'languages' => 'English', 'bio' => 'Confidence building and gentle goal-setting for teens and kids.', 'license' => 'DEMO-FAHIMA-014', 'country' => 'BD', 'degree' => 'BA Psychology'],
        ['name' => 'Dr. Nabil Hasan', 'spec' => 'Crisis Support', 'kids' => 0, 'fee' => 1200, 'years' => 12, 'languages' => 'English', 'bio' => 'Short, structured support sessions focused on safety planning and next steps.', 'license' => 'DEMO-NABIL-015', 'country' => 'BD', 'degree' => 'PhD Clinical Psychology'],
    ];

    $selUser = $conn->prepare('SELECT user_id FROM users WHERE email = ? LIMIT 1');
    $insUser = $conn->prepare('INSERT INTO users (username, email, password_hash, full_name, user_type, is_anonymous, is_verified, is_active) VALUES (?, ?, ?, ?, \'professional\', 0, 1, 1)');
    $updUser = $conn->prepare('UPDATE users SET user_type = \'professional\', is_verified = 1, is_active = 1, password_hash = COALESCE(NULLIF(?, \'\'), password_hash), full_name = COALESCE(NULLIF(?, \'\'), full_name) WHERE user_id = ?');

    $upsertProSql = "INSERT INTO professionals (user_id, full_name, specialization, bio, consultation_fee, works_with_kids, license_number, license_country, degree, years_of_experience, languages, therapy_approaches, availability_schedule, is_accepting_patients, verification_status, verified_at)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 1, 'verified', NOW())
        ON DUPLICATE KEY UPDATE
            full_name = VALUES(full_name),
            specialization = VALUES(specialization),
            bio = VALUES(bio),
            consultation_fee = VALUES(consultation_fee),
            works_with_kids = VALUES(works_with_kids),
            license_number = VALUES(license_number),
            license_country = VALUES(license_country),
            degree = VALUES(degree),
            years_of_experience = VALUES(years_of_experience),
            languages = VALUES(languages),
            therapy_approaches = VALUES(therapy_approaches),
            availability_schedule = VALUES(availability_schedule),
            is_accepting_patients = 1,
            verification_status = 'verified',
            verified_at = COALESCE(verified_at, NOW())";

    $upsertPro = $conn->prepare($upsertProSql);
    if (!$selUser || !$insUser || !$updUser || !$upsertPro) {
        return;
    }

    foreach ($profiles as $i => $p) {
        $n = (string)$p['name'];
        $emailLocal = 'demo.pro.' . ($i + 1) . '@safespace.local';
        $username = 'demo_pro_' . ($i + 1);

        $userId = 0;
        $selUser->bind_param('s', $emailLocal);
        @$selUser->execute();
        $row = @$selUser->get_result()->fetch_assoc();
        if ($row) {
            $userId = (int)($row['user_id'] ?? 0);
        }

        if ($userId <= 0) {
            $insUser->bind_param('ssss', $username, $emailLocal, $passwordHash, $n);
            @$insUser->execute();
            $userId = (int)$conn->insert_id;
        } else {
            // Refresh password + name for demo accounts.
            $updUser->bind_param('ssi', $passwordHash, $n, $userId);
            @$updUser->execute();
        }

        if ($userId <= 0) {
            continue;
        }

        $spec = (string)$p['spec'];
        $bio = (string)$p['bio'];
        $fee = (float)$p['fee'];
        $kids = (int)$p['kids'];
        $license = (string)$p['license'];
        $country = (string)$p['country'];
        $degree = (string)$p['degree'];
        $years = (int)$p['years'];
        $languages = (string)$p['languages'];
        $approaches = 'CBT, Mindfulness';
        $availability = '{"timezone":"UTC","events":[{"day":"Mon","from":"10:00","to":"13:00"},{"day":"Thu","from":"15:00","to":"18:00"}]}' ;

        $upsertPro->bind_param('isssdisssisss', $userId, $n, $spec, $bio, $fee, $kids, $license, $country, $degree, $years, $languages, $approaches, $availability);
        @$upsertPro->execute();
    }

    $selUser->close();
    $insUser->close();
    $updUser->close();
    $upsertPro->close();
}

function professional_authority_label($specialization = '', $verification_status = '') {
    $specialization = trim((string)$specialization);
    $verification_status = trim((string)$verification_status);

    // Product rule: professional interactions carry authority; prefer 'Verified' when available.
    $base = ($verification_status === 'verified') ? 'Verified Mental Health Professional' : 'Mental Health Professional';
    if ($specialization !== '') {
        return $base . ' • ' . $specialization;
    }
    return $base;
}

function professional_expert_content_label($specialization = '', $verification_status = '') {
    // Blog-specific labeling; keeps forum labels separate.
    return 'Expert Content • ' . professional_authority_label($specialization, $verification_status);
}

function ensure_professional_disclaimer($content) {
    $content = (string)$content;
    $prefix = "General Guidance (Not Medical Advice):";

    // Idempotent: do not double-prefix.
    if (stripos($content, $prefix) !== false) {
        return $content;
    }

    $disclaimer = $prefix . " This is informational and not a medical diagnosis.\n" .
        "If you are in immediate danger or feel you might harm yourself, call your local emergency number or a crisis hotline.\n\n";

    return $disclaimer . $content;
}

function professional_content_has_prohibited_claims($content) {
    $content = (string)$content;

    // Basic enforcement for diagnosis/prescription claims (heuristic, not perfect).
    $patterns = [
        '/\bdiagnos(e|is|ing|ed)\b/i',
        '/\bprescrib(e|es|ing|ed)\b/i',
        '/\bI\s+prescribe\b/i',
        '/\bRx\b/i',
        '/\bmg\b/i',
        '/\b(increase|decrease)\s+your\s+dose\b/i'
    ];

    foreach ($patterns as $p) {
        if (preg_match($p, $content)) {
            return true;
        }
    }
    return false;
}

function content_has_crisis_keywords($content) {
    $content = mb_strtolower((string)$content);
    $needles = [
        'suicide',
        'kill myself',
        'end my life',
        'self harm',
        'self-harm',
        'hurt myself',
        'overdose'
    ];
    foreach ($needles as $n) {
        if (mb_strpos($content, $n) !== false) {
            return true;
        }
    }
    return false;
}

function professional_client_alias($client_user_id) {
    $client_user_id = (int)$client_user_id;
    if ($client_user_id <= 0) {
        return 'Client';
    }
    return 'Client-' . substr(md5('ss-client:' . $client_user_id), 0, 6);
}

function ensure_professional_sessions_table() {
    $db = Database::getInstance();
    $conn = $db->getConnection();

    // Minimal scheduling/session table to support professional workspace flows.
    $sql = "CREATE TABLE IF NOT EXISTS professional_sessions (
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
        INDEX idx_professional_status (professional_user_id, status),
        INDEX idx_professional_schedule (professional_user_id, scheduled_at)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";

    // Best-effort; if the DB user lacks privileges, features will degrade gracefully.
    @$conn->query($sql);

    // Backfill intake + kids-booking fields for older installs.
    ss_db_add_column_if_missing($conn, 'professional_sessions', 'child_id', 'INT NULL');
    ss_db_add_column_if_missing($conn, 'professional_sessions', 'is_kids_session', 'TINYINT(1) NOT NULL DEFAULT 0');

    ss_db_add_column_if_missing($conn, 'professional_sessions', 'intake_problem', 'TEXT NULL');
    ss_db_add_column_if_missing($conn, 'professional_sessions', 'intake_goals', 'TEXT NULL');
    ss_db_add_column_if_missing($conn, 'professional_sessions', 'intake_symptoms', 'TEXT NULL');
    ss_db_add_column_if_missing($conn, 'professional_sessions', 'intake_context', 'TEXT NULL');
    ss_db_add_column_if_missing($conn, 'professional_sessions', 'preferred_days', 'VARCHAR(120) NULL');
    ss_db_add_column_if_missing($conn, 'professional_sessions', 'preferred_time_of_day', 'VARCHAR(60) NULL');

    // Structured booking selection (availability-based booking).
    ss_db_add_column_if_missing($conn, 'professional_sessions', 'selected_day', 'TINYINT NULL');
    ss_db_add_column_if_missing($conn, 'professional_sessions', 'selected_slot_start', 'TIME NULL');
    ss_db_add_column_if_missing($conn, 'professional_sessions', 'selected_slot_end', 'TIME NULL');
    ss_db_add_column_if_missing($conn, 'professional_sessions', 'contact_preference', "ENUM('in_app','email','phone') NOT NULL DEFAULT 'in_app'");
    ss_db_add_column_if_missing($conn, 'professional_sessions', 'client_notes', 'TEXT NULL');

    // Payments (best-effort; used by booking forms)
    ss_db_add_column_if_missing($conn, 'professional_sessions', 'payment_method', "ENUM('taka','points') NOT NULL DEFAULT 'taka'");
    ss_db_add_column_if_missing($conn, 'professional_sessions', 'payment_status', "ENUM('unpaid','reserved','paid','refunded') NOT NULL DEFAULT 'unpaid'");
    ss_db_add_column_if_missing($conn, 'professional_sessions', 'payment_amount_taka', 'DECIMAL(10,2) NOT NULL DEFAULT 0');
    ss_db_add_column_if_missing($conn, 'professional_sessions', 'payment_points', 'INT NOT NULL DEFAULT 0');
}

function user_has_volunteer_permission($user_id) {
    $db = Database::getInstance();
    $conn = $db->getConnection();
    $stmt = $conn->prepare("SELECT approval_status FROM volunteers WHERE user_id = ?");
    $stmt->bind_param("i", $user_id);
    $stmt->execute();
    $result = $stmt->get_result();
    $approved = false;
    if ($row = $result->fetch_assoc()) { $approved = ($row['approval_status'] === 'approved'); }
    $stmt->close();
    return $approved;
}

// Logo navigation target
function logo_target_url() {
    if (is_logged_in()) { return SITE_URL . 'dashboard/index.php'; }
    return SITE_URL . 'index.php';
}

// Session Security
function regenerate_session() {
    session_regenerate_id(true);
}

// Check session timeout
function check_session_timeout() {
    if (isset($_SESSION['last_activity'])) {
        if (time() - $_SESSION['last_activity'] > SESSION_LIFETIME) {
            session_unset();
            session_destroy();
            return false;
        }
    }
    $_SESSION['last_activity'] = time();
    return true;
}

function ss_is_kids_mode() {
    return !empty($_SESSION['kids_mode']);
}

function ss_kids_account_id() {
    return isset($_SESSION['kids_account_id']) ? (int)$_SESSION['kids_account_id'] : 0;
}

function ss_kids_active_child_id() {
    return isset($_SESSION['kids_child_id']) ? (int)$_SESSION['kids_child_id'] : 0;
}

function ss_require_parent_login() {
    if (!is_logged_in()) {
        redirect('../auth/login.php');
    }

    // Product rule: professional accounts do not have access to Kids Section.
    if (function_exists('require_not_professional')) {
        require_not_professional('index.php', 'Kids Section is not available for professional accounts.');
    }
}

function ss_require_kids_mode() {
    ss_require_parent_login();

    // Prevent kids session leakage across accounts.
    $expected_parent = (int)($_SESSION['kids_parent_user_id'] ?? 0);
    if ($expected_parent > 0 && (int)get_user_id() !== $expected_parent) {
        ss_exit_kids_mode();
        redirect('kids_enter.php');
    }

    if (!ss_is_kids_mode()) {
        redirect('kids_enter.php');
    }
}

function ss_exit_kids_mode() {
    // Preserve kid-auth so user can re-enter without re-login (until full logout).
    if (isset($_SESSION['kids_child_id'])) {
        $_SESSION['kids_last_child_id'] = (int)$_SESSION['kids_child_id'];
    }
    if (isset($_SESSION['kids_account_id'])) {
        $_SESSION['kids_last_account_id'] = (int)$_SESSION['kids_account_id'];
    }

    // Be explicit: some pages only check truthiness/emptiness.
    $_SESSION['kids_mode'] = false;
    unset($_SESSION['kids_mode'], $_SESSION['kids_child_id']);
}

function ss_kids_can_quick_enter(): bool {
    if (!is_logged_in()) {
        return false;
    }
    if (!empty($_SESSION['kids_auth_ok']) && (int)($_SESSION['kids_parent_user_id'] ?? 0) === (int)get_user_id()) {
        return ((int)($_SESSION['kids_account_id'] ?? 0)) > 0;
    }
    return false;
}

function ss_points_ensure_row(int $user_id): void {
    if ($user_id <= 0) {
        return;
    }
    $db = Database::getInstance();
    $conn = $db->getConnection();

    // Best-effort create if missing
    $chk = $conn->prepare('SELECT user_id FROM user_points WHERE user_id = ? LIMIT 1');
    if (!$chk) {
        return;
    }
    $chk->bind_param('i', $user_id);
    @$chk->execute();
    $exists = (bool)@$chk->get_result()->fetch_assoc();
    $chk->close();
    if ($exists) {
        return;
    }

    $ins = $conn->prepare("INSERT INTO user_points (user_id, total_points, tier_level, streak_days) VALUES (?, 0, 'bronze', 0)");
    if ($ins) {
        $ins->bind_param('i', $user_id);
        @$ins->execute();
        $ins->close();
    }
}

function ss_rank_definitions(): array {
    // Thresholds are inclusive.
    return [
        ['tier' => 'bronze', 'min' => 0,   'name' => 'Bronze Trophy',   'icon' => '🥉', 'desc' => 'You started your journey.'],
        ['tier' => 'silver', 'min' => 50,  'name' => 'Silver Trophy',   'icon' => '🥈', 'desc' => 'Consistency is showing up.'],
        ['tier' => 'gold',   'min' => 150, 'name' => 'Gold Trophy',     'icon' => '🥇', 'desc' => 'Great momentum — keep going.'],
        // Keep tier_level compatible with the DB enum (bronze/silver/gold).
        // Higher milestones still award trophy badges.
        ['tier' => 'gold', 'min' => 300, 'name' => 'Platinum Trophy', 'icon' => '🏆', 'desc' => 'Strong habits unlocked.'],
        ['tier' => 'gold', 'min' => 600, 'name' => 'Diamond Trophy',  'icon' => '💎', 'desc' => 'Top-tier commitment.'],
    ];
}

function ss_points_get_total(int $user_id): int {
    if ($user_id <= 0) {
        return 0;
    }
    $db = Database::getInstance();
    $conn = $db->getConnection();
    $stmt = $conn->prepare('SELECT total_points FROM user_points WHERE user_id = ? LIMIT 1');
    if (!$stmt) {
        return 0;
    }
    $stmt->bind_param('i', $user_id);
    @$stmt->execute();
    $row = @$stmt->get_result()->fetch_assoc();
    $stmt->close();
    return (int)($row['total_points'] ?? 0);
}

function ss_points_sync_rank_badges(int $user_id, ?int $points = null): void {
    if ($user_id <= 0) {
        return;
    }

    ss_points_ensure_row($user_id);
    $points = ($points === null) ? ss_points_get_total($user_id) : (int)$points;
    if ($points < 0) {
        $points = 0;
    }

    $defs = ss_rank_definitions();
    $current_tier = 'bronze';
    foreach ($defs as $d) {
        if ($points >= (int)$d['min']) {
            $current_tier = (string)$d['tier'];
        }
    }

    $db = Database::getInstance();
    $conn = $db->getConnection();

    // Keep tier_level in sync.
    $upd = $conn->prepare('UPDATE user_points SET tier_level = ? WHERE user_id = ?');
    if ($upd) {
        $upd->bind_param('si', $current_tier, $user_id);
        @$upd->execute();
        $upd->close();
    }

    // Award any badges the user qualifies for (avoid duplicates).
    $chk = $conn->prepare('SELECT badge_id FROM user_badges WHERE user_id = ? AND badge_name = ? LIMIT 1');
    $ins = $conn->prepare('INSERT INTO user_badges (user_id, badge_name, badge_description, badge_icon) VALUES (?, ?, ?, ?)');
    if (!$chk || !$ins) {
        if ($chk) { $chk->close(); }
        if ($ins) { $ins->close(); }
        return;
    }

    foreach ($defs as $d) {
        $min = (int)$d['min'];
        if ($points < $min) {
            continue;
        }
        $name = (string)$d['name'];
        $desc = (string)$d['desc'];
        $icon = (string)$d['icon'];

        $chk->bind_param('is', $user_id, $name);
        @$chk->execute();
        $exists = (bool)@$chk->get_result()->fetch_assoc();
        if ($exists) {
            continue;
        }
        $ins->bind_param('isss', $user_id, $name, $desc, $icon);
        @$ins->execute();
    }

    $chk->close();
    $ins->close();
}

function ss_points_add(int $user_id, int $delta_points): void {
    if ($user_id <= 0 || $delta_points === 0) {
        return;
    }
    ss_points_ensure_row($user_id);
    $db = Database::getInstance();
    $conn = $db->getConnection();
    $stmt = $conn->prepare('UPDATE user_points SET total_points = GREATEST(0, total_points + ?) WHERE user_id = ?');
    if (!$stmt) {
        return;
    }
    $stmt->bind_param('ii', $delta_points, $user_id);
    @$stmt->execute();
    $stmt->close();

    ss_points_sync_rank_badges($user_id);
}

function ss_points_try_spend(int $user_id, int $points): bool {
    $user_id = (int)$user_id;
    $points = (int)$points;
    if ($user_id <= 0) {
        return false;
    }
    if ($points <= 0) {
        return true;
    }

    ss_points_ensure_row($user_id);
    $db = Database::getInstance();
    $conn = $db->getConnection();

    $stmt = $conn->prepare('UPDATE user_points SET total_points = total_points - ? WHERE user_id = ? AND total_points >= ?');
    if (!$stmt) {
        return false;
    }

    $stmt->bind_param('iii', $points, $user_id, $points);
    @$stmt->execute();
    $ok = ($stmt->affected_rows === 1);
    $stmt->close();

    if ($ok) {
        ss_points_sync_rank_badges($user_id);
    }
    return $ok;
}

function ensure_kids_tables() {
    $db = Database::getInstance();
    $conn = $db->getConnection();

    // Best-effort; if the DB user lacks privileges, the kids section will show a friendly error later.
    $sql = [];

    $sql[] = "CREATE TABLE IF NOT EXISTS kids_accounts (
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
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";

    $sql[] = "CREATE TABLE IF NOT EXISTS kids_children (
        child_id INT AUTO_INCREMENT PRIMARY KEY,
        kids_account_id INT NOT NULL,
        child_name VARCHAR(80) NOT NULL,
        child_age INT NOT NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        INDEX idx_kids_account (kids_account_id),
        FOREIGN KEY (kids_account_id) REFERENCES kids_accounts(kids_account_id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";

    $sql[] = "CREATE TABLE IF NOT EXISTS kids_mood_logs (
        kids_mood_id INT AUTO_INCREMENT PRIMARY KEY,
        child_id INT NOT NULL,
        mood_key VARCHAR(30) NOT NULL,
        mood_label VARCHAR(50) NOT NULL,
        mood_emoji VARCHAR(10) NOT NULL,
        mood_intensity TINYINT NULL,
        energy_level TINYINT NULL,
        activity_key VARCHAR(40) NULL,
        activity_label VARCHAR(80) NULL,
        notes TEXT NULL,
        logged_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        INDEX idx_child_logged (child_id, logged_at),
        FOREIGN KEY (child_id) REFERENCES kids_children(child_id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";

    $sql[] = "CREATE TABLE IF NOT EXISTS kids_habit_logs (
        habit_log_id INT AUTO_INCREMENT PRIMARY KEY,
        child_id INT NOT NULL,
        habit_key VARCHAR(40) NOT NULL,
        habit_label VARCHAR(80) NOT NULL,
        habit_emoji VARCHAR(10) NULL,
        completed TINYINT(1) NOT NULL DEFAULT 0,
        log_date DATE NOT NULL,
        updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        UNIQUE KEY uq_child_habit_date (child_id, habit_key, log_date),
        INDEX idx_child_date (child_id, log_date),
        FOREIGN KEY (child_id) REFERENCES kids_children(child_id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";

    $sql[] = "CREATE TABLE IF NOT EXISTS kids_blog_posts (
        kids_post_id INT AUTO_INCREMENT PRIMARY KEY,
        title VARCHAR(200) NOT NULL,
        content MEDIUMTEXT NOT NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        is_published BOOLEAN DEFAULT TRUE,
        INDEX idx_created (created_at),
        INDEX idx_published (is_published)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";

    $sql[] = "CREATE TABLE IF NOT EXISTS kids_blog_post_reactions (
        kids_reaction_id INT AUTO_INCREMENT PRIMARY KEY,
        kids_post_id INT NOT NULL,
        child_id INT NOT NULL,
        reaction_type VARCHAR(20) NOT NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        UNIQUE KEY uq_kids_post_child (kids_post_id, child_id),
        INDEX idx_post (kids_post_id),
        INDEX idx_child (child_id),
        FOREIGN KEY (kids_post_id) REFERENCES kids_blog_posts(kids_post_id) ON DELETE CASCADE,
        FOREIGN KEY (child_id) REFERENCES kids_children(child_id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";

    $sql[] = "CREATE TABLE IF NOT EXISTS kids_blog_comments (
        kids_comment_id INT AUTO_INCREMENT PRIMARY KEY,
        kids_post_id INT NOT NULL,
        child_id INT NOT NULL,
        child_name VARCHAR(80) NOT NULL,
        content TEXT NOT NULL,
        is_deleted TINYINT(1) NOT NULL DEFAULT 0,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        INDEX idx_post_created (kids_post_id, created_at),
        INDEX idx_child_created (child_id, created_at),
        FOREIGN KEY (kids_post_id) REFERENCES kids_blog_posts(kids_post_id) ON DELETE CASCADE,
        FOREIGN KEY (child_id) REFERENCES kids_children(child_id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";

    $sql[] = "CREATE TABLE IF NOT EXISTS kids_specialists (
        kids_specialist_id INT AUTO_INCREMENT PRIMARY KEY,
        full_name VARCHAR(120) NOT NULL,
        specialization VARCHAR(120) NOT NULL,
        bio TEXT NULL,
        location VARCHAR(120) NULL,
        contact_email VARCHAR(120) NULL,
        phone VARCHAR(50) NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        INDEX idx_spec (specialization)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";

    $sql[] = "CREATE TABLE IF NOT EXISTS kids_games (
        game_id INT AUTO_INCREMENT PRIMARY KEY,
        title VARCHAR(120) NOT NULL,
        description VARCHAR(255) NULL,
        difficulty_level INT NOT NULL DEFAULT 1,
        game_type VARCHAR(30) NOT NULL DEFAULT 'memory_match',
        series_key VARCHAR(40) NOT NULL DEFAULT 'memory_match',
        level_number INT NOT NULL DEFAULT 1,
        is_active BOOLEAN DEFAULT TRUE,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        INDEX idx_active (is_active),
        UNIQUE KEY uq_series_level (series_key, level_number),
        INDEX idx_series_level (series_key, level_number)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";

    $sql[] = "CREATE TABLE IF NOT EXISTS kids_game_scores (
        score_id INT AUTO_INCREMENT PRIMARY KEY,
        child_id INT NOT NULL,
        game_id INT NOT NULL,
        score INT NOT NULL,
        moves INT NULL,
        seconds INT NULL,
        completed TINYINT(1) NOT NULL DEFAULT 0,
        achieved_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        INDEX idx_game_score (game_id, score),
        INDEX idx_child_game (child_id, game_id),
        FOREIGN KEY (child_id) REFERENCES kids_children(child_id) ON DELETE CASCADE,
        FOREIGN KEY (game_id) REFERENCES kids_games(game_id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";

    $sql[] = "CREATE TABLE IF NOT EXISTS kids_game_progress (
        progress_id INT AUTO_INCREMENT PRIMARY KEY,
        child_id INT NOT NULL,
        series_key VARCHAR(40) NOT NULL,
        max_unlocked_level INT NOT NULL DEFAULT 1,
        updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        UNIQUE KEY uq_child_series (child_id, series_key),
        INDEX idx_child_series (child_id, series_key),
        FOREIGN KEY (child_id) REFERENCES kids_children(child_id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";

    foreach ($sql as $q) {
        @$conn->query($q);
    }
    try {
        $cols = [];
        $cres = @$conn->query("SHOW COLUMNS FROM kids_games");
        if ($cres) {
            while ($r = $cres->fetch_assoc()) {
                $cols[strtolower((string)($r['Field'] ?? ''))] = true;
            }
        }

        if (!isset($cols['game_type'])) {
            @$conn->query("ALTER TABLE kids_games ADD COLUMN game_type VARCHAR(30) NOT NULL DEFAULT 'memory_match'");
        }
        if (!isset($cols['series_key'])) {
            @$conn->query("ALTER TABLE kids_games ADD COLUMN series_key VARCHAR(40) NOT NULL DEFAULT 'memory_match'");
        }
        if (!isset($cols['level_number'])) {
            @$conn->query("ALTER TABLE kids_games ADD COLUMN level_number INT NOT NULL DEFAULT 1");
        }
        // Add index if missing (best-effort; ignore failures if it already exists).
        @$conn->query("ALTER TABLE kids_games ADD INDEX idx_series_level (series_key, level_number)");

        $dupes = @$conn->query(
            "SELECT series_key, level_number, MIN(game_id) AS keep_id, GROUP_CONCAT(game_id ORDER BY game_id ASC) AS ids, COUNT(*) AS c\n"
            . "FROM kids_games\n"
            . "GROUP BY series_key, level_number\n"
            . "HAVING c > 1"
        );

        if ($dupes) {
            $updScore = $conn->prepare('UPDATE kids_game_scores SET game_id = ? WHERE game_id = ?');
            $delGame = $conn->prepare('DELETE FROM kids_games WHERE game_id = ?');

            while ($d = $dupes->fetch_assoc()) {
                $keep_id = (int)($d['keep_id'] ?? 0);
                $ids = (string)($d['ids'] ?? '');
                if ($keep_id <= 0 || $ids === '') continue;

                $parts = array_filter(array_map('trim', explode(',', $ids)));
                foreach ($parts as $pid) {
                    $gid = (int)$pid;
                    if ($gid <= 0 || $gid === $keep_id) continue;

                    if ($updScore) {
                        $updScore->bind_param('ii', $keep_id, $gid);
                        @$updScore->execute();
                    }
                    if ($delGame) {
                        $delGame->bind_param('i', $gid);
                        @$delGame->execute();
                    }
                }
            }

            if (isset($updScore) && $updScore) $updScore->close();
            if (isset($delGame) && $delGame) $delGame->close();
        }

        // After cleanup, enforce uniqueness going forward.
        @$conn->query("ALTER TABLE kids_games ADD UNIQUE KEY uq_series_level (series_key, level_number)");

        // Backfill existing rows to be a single series (memory_match) with sequential levels.
        @$conn->query("UPDATE kids_games SET game_type = 'memory_match' WHERE game_type IS NULL OR game_type = ''");
        @$conn->query("UPDATE kids_games SET series_key = 'memory_match' WHERE series_key IS NULL OR series_key = ''");
        // Use game_id as a stable increasing sequence for legacy rows.
        @$conn->query("UPDATE kids_games SET level_number = game_id WHERE (level_number IS NULL OR level_number = 0) AND series_key = 'memory_match'");

        // kids_game_scores older installs may miss new columns.
        $scols = [];
        $sres = @$conn->query("SHOW COLUMNS FROM kids_game_scores");
        if ($sres) {
            while ($r = $sres->fetch_assoc()) {
                $scols[strtolower((string)($r['Field'] ?? ''))] = true;
            }
        }
        if (!isset($scols['moves'])) {
            @$conn->query("ALTER TABLE kids_game_scores ADD COLUMN moves INT NULL");
        }
        if (!isset($scols['seconds'])) {
            @$conn->query("ALTER TABLE kids_game_scores ADD COLUMN seconds INT NULL");
        }
        if (!isset($scols['completed'])) {
            @$conn->query("ALTER TABLE kids_game_scores ADD COLUMN completed TINYINT(1) NOT NULL DEFAULT 0");
        }

        // kids_mood_logs older installs may miss richer fields.
        $mcols = [];
        $mres = @$conn->query("SHOW COLUMNS FROM kids_mood_logs");
        if ($mres) {
            while ($r = $mres->fetch_assoc()) {
                $mcols[strtolower((string)($r['Field'] ?? ''))] = true;
            }
        }
        if (!isset($mcols['mood_intensity'])) {
            @$conn->query("ALTER TABLE kids_mood_logs ADD COLUMN mood_intensity TINYINT NULL");
        }
        if (!isset($mcols['energy_level'])) {
            @$conn->query("ALTER TABLE kids_mood_logs ADD COLUMN energy_level TINYINT NULL");
        }
        if (!isset($mcols['activity_key'])) {
            @$conn->query("ALTER TABLE kids_mood_logs ADD COLUMN activity_key VARCHAR(40) NULL");
        }
        if (!isset($mcols['activity_label'])) {
            @$conn->query("ALTER TABLE kids_mood_logs ADD COLUMN activity_label VARCHAR(80) NULL");
        }
    } catch (Exception $e) {
        // ignore
    }
}

function seed_kids_demo_data_if_empty() {
    $db = Database::getInstance();
    $conn = $db->getConnection();

    ensure_kids_tables();

    $series = [
        [
            'series_key' => 'memory_match',
            'game_type' => 'memory_match',
            'levels' => 20,
            'title_prefix' => 'Memory Match',
            'desc' => 'Match the cards! Each level gets a bit harder.',
        ],
        [
            'series_key' => 'star_catcher',
            'game_type' => 'star_catcher',
            'levels' => 20,
            'title_prefix' => 'Star Catcher',
            'desc' => 'Catch falling stars and avoid the storm clouds. Fast and fun!',
        ],
        [
            'series_key' => 'whack_a_mole',
            'game_type' => 'whack_a_mole',
            'levels' => 20,
            'title_prefix' => 'Whack-a-Mole',
            'desc' => 'Tap the mole when it pops up. Quick hands win!',
        ],
        [
            'series_key' => 'math_quiz',
            'game_type' => 'math_quiz',
            'levels' => 20,
            'title_prefix' => 'Math Sprint',
            'desc' => 'Answer quick math questions and earn points.',
        ],
        [
            'series_key' => 'simon_says',
            'game_type' => 'simon_says',
            'levels' => 20,
            'title_prefix' => 'Simon Says',
            'desc' => 'Remember the color pattern and repeat it.',
        ],
    ];

    // Ensure levels 1..N exist for each series; deactivate any levels beyond N.
    $exists = $conn->prepare("SELECT game_id FROM kids_games WHERE series_key = ? AND level_number = ? LIMIT 1");
    $ins = $conn->prepare("INSERT INTO kids_games (title, description, difficulty_level, game_type, series_key, level_number, is_active) VALUES (?, ?, ?, ?, ?, ?, 1)");
    $act = $conn->prepare("UPDATE kids_games SET is_active = 1, game_type = ?, title = ?, description = ?, difficulty_level = ? WHERE series_key = ? AND level_number = ?");
    $deact = $conn->prepare("UPDATE kids_games SET is_active = 0 WHERE series_key = ? AND level_number > ?");

    if ($exists && $ins && $act && $deact) {
        foreach ($series as $s) {
            $sk = (string)$s['series_key'];
            $gt = (string)$s['game_type'];
            $max = (int)$s['levels'];

            // Create/activate levels 1..max
            for ($lvl = 1; $lvl <= $max; $lvl++) {
                $title = $s['title_prefix'] . " (Level $lvl)";
                $desc = (string)$s['desc'];
                $diff = (int)ceil($lvl / 5);

                $exists->bind_param('si', $sk, $lvl);
                @$exists->execute();
                $row = @$exists->get_result()->fetch_assoc();
                if ($row) {
                    $act->bind_param('sssisi', $gt, $title, $desc, $diff, $sk, $lvl);
                    @$act->execute();
                } else {
                    $ins->bind_param('ssissi', $title, $desc, $diff, $gt, $sk, $lvl);
                    @$ins->execute();
                }
            }

            // Deactivate extra levels so each game has exactly max levels.
            $deact->bind_param('si', $sk, $max);
            @$deact->execute();
        }

        $exists->close();
        $ins->close();
        $act->close();
        $deact->close();
    }

    // Balloon Pop was removed; deactivate it on existing installs.
    @$conn->query("UPDATE kids_games SET is_active = 0 WHERE series_key = 'balloon_pop' OR game_type = 'balloon_pop'");

    // Seed kids blogs if none exist.
    $res = @$conn->query("SELECT COUNT(*) AS c FROM kids_blog_posts");
    $count = $res ? (int)($res->fetch_assoc()['c'] ?? 0) : 0;
    if ($count === 0) {
        $stmt = $conn->prepare("INSERT INTO kids_blog_posts (title, content, is_published) VALUES (?, ?, 1)");
        if ($stmt) {
            $posts = [
                ["Big Feelings Are Okay", "Sometimes feelings feel BIG. Try: name it, breathe 3 times, talk to a trusted grown-up."],
                ["Worry Jar", "Write your worries on paper and put them in a jar. Pick one later and solve it with help."],
                ["Calm Down Toolbox", "Try a hug, a sip of water, counting to 10, or drawing what you feel."],
            ];
            foreach ($posts as $p) {
                $stmt->bind_param('ss', $p[0], $p[1]);
                @$stmt->execute();
            }
            $stmt->close();
        }
    }

    // Seed a demo parent + kids account + child (optional; DEV only)
    if (defined('SS_ENABLE_DEMO_SEEDING') && SS_ENABLE_DEMO_SEEDING) {
        $accCount = 0;
        $accRes = @$conn->query('SELECT COUNT(*) AS c FROM kids_accounts');
        if ($accRes) {
            $accCount = (int)($accRes->fetch_assoc()['c'] ?? 0);
            $accRes->free();
        }

        if ($accCount === 0) {
            // Ensure a demo parent user
            $parentEmail = 'demo.parent@safespace.local';
            $parentUsername = 'demo_parent';
            $parentPassHash = password_hash('Parent@123', PASSWORD_BCRYPT, ['cost' => 12]);

            $parentId = 0;
            $sel = $conn->prepare('SELECT user_id FROM users WHERE email = ? LIMIT 1');
            if ($sel) {
                $sel->bind_param('s', $parentEmail);
                @$sel->execute();
                $r = @$sel->get_result()->fetch_assoc();
                $sel->close();
                $parentId = (int)($r['user_id'] ?? 0);
            }

            if ($parentId <= 0) {
                $ins = $conn->prepare("INSERT INTO users (username, email, password_hash, full_name, user_type, is_anonymous, is_verified, is_active) VALUES (?, ?, ?, 'Demo Parent', 'patient', 0, 1, 1)");
                if ($ins) {
                    $ins->bind_param('sss', $parentUsername, $parentEmail, $parentPassHash);
                    @$ins->execute();
                    $ins->close();
                    $parentId = (int)$conn->insert_id;
                }
            }

            if ($parentId > 0) {
                // Create kids account
                $kidsUsername = 'kids_demo';
                $kidsPassHash = password_hash('Kids@123', PASSWORD_BCRYPT, ['cost' => 12]);
                $acc = $conn->prepare('INSERT INTO kids_accounts (parent_user_id, username, password_hash) VALUES (?, ?, ?)');
                if ($acc) {
                    $acc->bind_param('iss', $parentId, $kidsUsername, $kidsPassHash);
                    @$acc->execute();
                    $acc->close();
                    $kidsAccountId = (int)$conn->insert_id;

                    if ($kidsAccountId > 0) {
                        $childName = 'Ava';
                        $childAge = 9;
                        $ch = $conn->prepare('INSERT INTO kids_children (kids_account_id, child_name, child_age) VALUES (?, ?, ?)');
                        if ($ch) {
                            $ch->bind_param('isi', $kidsAccountId, $childName, $childAge);
                            @$ch->execute();
                            $childId = (int)$conn->insert_id;
                            $ch->close();

                            // A couple of starter logs (optional)
                            if ($childId > 0) {
                                $m = $conn->prepare('INSERT INTO kids_mood_logs (child_id, mood_key, mood_label, mood_emoji, mood_intensity, energy_level, notes) VALUES (?, ?, ?, ?, ?, ?, ?)');
                                if ($m) {
                                    $mk = 'happy'; $ml = 'Happy'; $me = '🙂'; $mi = 4; $en = 4; $note = 'Had a calm day and played a game.';
                                    $m->bind_param('isssiis', $childId, $mk, $ml, $me, $mi, $en, $note);
                                    @$m->execute();
                                    $m->close();
                                }
                            }
                        }
                    }
                }
            }
        }
    }
}

$__ss_self = $_SERVER['PHP_SELF'] ?? '';
if (ss_is_kids_mode() && is_string($__ss_self) && strpos($__ss_self, '/dashboard/') !== false) {
    $base = basename($__ss_self);
    $is_kids_page = (strpos($base, 'kids_') === 0);
    if (!$is_kids_page) {
        // Allow a small set of shared endpoints if needed.
        $allow = ['notifications.php'];
        if (!in_array($base, $allow, true)) {
            redirect('kids_index.php');
        }
    }
}

// Initialize database connection
$db = Database::getInstance();
?>
