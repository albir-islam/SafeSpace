<?php
/**
 * Find & Message Users
 * Allows volunteers and professionals to search for users and send messages.
 */
require_once '../config/config.php';
require_login();
check_session_timeout();

$user_id = (int)get_user_id();
$user_type = get_user_type();

// Only volunteers and professionals can access this page
if (!in_array($user_type, ['volunteer', 'professional'], true)) {
    set_flash_message('error', 'Only volunteers and professionals can access this feature.');
    redirect('index.php');
}

$db = Database::getInstance();
$conn = $db->getConnection();

// Get current user info
$user_stmt = $conn->prepare("SELECT full_name FROM users WHERE user_id = ? LIMIT 1");
$user_stmt->bind_param('i', $user_id);
$user_stmt->execute();
$my_user = $user_stmt->get_result()->fetch_assoc();
$user_stmt->close();

$search_results = [];
$search_query = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['search_query'])) {
    $search_query = sanitize_input($_POST['search_query'] ?? '');
    
    if (!empty($search_query) && strlen($search_query) >= 2) {
        // Search by username or full name
        $search_term = '%' . $search_query . '%';
        $stmt = $conn->prepare("
            SELECT user_id, username, full_name, user_type, profile_picture, country
            FROM users
            WHERE is_active = 1 
            AND user_id != ?
            AND (username LIKE ? OR full_name LIKE ?)
            ORDER BY (username LIKE ?) DESC, full_name ASC
            LIMIT 20
        ");
        if ($stmt) {
            $exact_match = $search_query . '%';
            $stmt->bind_param('isss', $user_id, $search_term, $search_term, $exact_match);
            $stmt->execute();
            $res = $stmt->get_result();
            while ($row = $res->fetch_assoc()) {
                $search_results[] = $row;
            }
            $stmt->close();
        }
    }
}

$flash = get_flash_message();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Find & Message Users | Safe Space</title>
    <link rel="stylesheet" href="../assets/css/styles.css">
    <link rel="stylesheet" href="includes/dashboard-layout.css">
    <style>
        .find-users-container {
            max-width: 900px;
            margin: 0 auto;
            padding: 20px;
        }

        .find-header {
            display: flex;
            align-items: center;
            gap: 12px;
            margin-bottom: 24px;
        }

        .find-header h1 {
            margin: 0;
            font-size: 1.8rem;
            color: var(--text-primary);
        }

        .search-card {
            background: var(--bg-card);
            border: 1px solid var(--border-soft);
            border-radius: 14px;
            padding: 24px;
            margin-bottom: 24px;
            box-shadow: var(--shadow-sm);
        }

        .search-form {
            display: flex;
            gap: 12px;
        }

        .search-form input {
            flex: 1;
            padding: 12px 16px;
            border: 2px solid var(--border-soft);
            border-radius: 10px;
            background: var(--bg-soft);
            color: var(--text-primary);
            font-size: 1rem;
            font-family: inherit;
        }

        .search-form input:focus {
            outline: none;
            border-color: var(--accent-primary);
            box-shadow: 0 0 0 3px rgba(127, 175, 163, 0.1);
        }

        .search-form button {
            padding: 12px 24px;
            background: var(--accent-primary);
            color: white;
            border: none;
            border-radius: 10px;
            font-weight: 900;
            cursor: pointer;
            transition: all 0.18s ease;
        }

        .search-form button:hover {
            transform: translateY(-1px);
            box-shadow: 0 4px 12px rgba(127, 175, 163, 0.3);
        }

        .results-section {
            margin-top: 24px;
        }

        .results-header {
            font-size: 1.1rem;
            font-weight: 900;
            color: var(--text-primary);
            margin-bottom: 16px;
        }

        .user-card {
            background: var(--bg-card);
            border: 1px solid var(--border-soft);
            border-radius: 12px;
            padding: 16px;
            margin-bottom: 12px;
            display: flex;
            align-items: center;
            gap: 16px;
            transition: all 0.18s ease;
        }

        .user-card:hover {
            border-color: var(--accent-primary);
            box-shadow: 0 2px 8px rgba(127, 175, 163, 0.15);
        }

        .user-avatar {
            width: 56px;
            height: 56px;
            border-radius: 50%;
            overflow: hidden;
            flex-shrink: 0;
            background: var(--bg-soft);
            display: flex;
            align-items: center;
            justify-content: center;
            color: var(--text-secondary);
            font-weight: 900;
            font-size: 1.3rem;
        }

        .user-avatar img {
            width: 100%;
            height: 100%;
            object-fit: cover;
        }

        .user-info {
            flex: 1;
        }

        .user-name {
            font-weight: 900;
            color: var(--text-primary);
            margin-bottom: 4px;
        }

        .user-username {
            color: var(--text-secondary);
            font-size: 0.9rem;
            margin-bottom: 4px;
        }

        .user-meta {
            font-size: 0.85rem;
            color: var(--text-secondary);
            display: flex;
            gap: 12px;
            flex-wrap: wrap;
        }

        .user-type-badge {
            display: inline-flex;
            align-items: center;
            padding: 4px 10px;
            border-radius: 20px;
            font-size: 0.8rem;
            font-weight: 800;
        }

        .user-type-badge.volunteer {
            background: rgba(59, 130, 246, 0.2);
            color: #3B82F6;
        }

        .user-type-badge.professional {
            background: rgba(147, 51, 234, 0.2);
            color: #9333EA;
        }

        .user-type-badge.patient {
            background: rgba(107, 114, 128, 0.2);
            color: #6B7280;
        }

        .user-actions {
            display: flex;
            gap: 8px;
        }

        .message-btn {
            padding: 8px 16px;
            background: var(--accent-primary);
            color: white;
            border: none;
            border-radius: 8px;
            font-weight: 800;
            cursor: pointer;
            font-size: 0.85rem;
            transition: all 0.18s ease;
        }

        .message-btn:hover {
            transform: translateY(-1px);
            box-shadow: 0 2px 8px rgba(127, 175, 163, 0.3);
        }

        .no-results {
            background: var(--bg-card);
            border: 1px solid var(--border-soft);
            border-radius: 12px;
            padding: 32px;
            text-align: center;
            color: var(--text-secondary);
        }

        .no-results svg {
            width: 48px;
            height: 48px;
            margin-bottom: 12px;
            opacity: 0.5;
        }

        .no-search {
            background: var(--bg-card);
            border: 1px solid var(--border-soft);
            border-radius: 12px;
            padding: 32px;
            text-align: center;
            color: var(--text-secondary);
        }

        .alert {
            padding: 12px 16px;
            border-radius: 10px;
            margin-bottom: 16px;
        }

        .alert-error {
            background: rgba(239, 68, 68, 0.1);
            color: #EF4444;
            border: 1px solid rgba(239, 68, 68, 0.3);
        }

        .alert-success {
            background: rgba(34, 197, 94, 0.1);
            color: #22C55E;
            border: 1px solid rgba(34, 197, 94, 0.3);
        }
    </style>
</head>
<body>
    <div class="dashboard-wrapper">
        <?php include 'includes/sidebar.php'; ?>
        
        <main class="main-content">
            <div class="top-bar">
                <h2 style="margin: 0; font-size: 18px; color: var(--text-primary);">
                    <svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2" style="display: inline-block; margin-right: 8px; vertical-align: middle;">
                        <circle cx="11" cy="11" r="8"></circle>
                        <path d="m21 21-4.35-4.35"></path>
                    </svg>
                    Find & Message Users
                </h2>
                <div class="top-bar-right">
                    <a href="inbox.php" style="text-decoration: none; color: var(--text-primary); font-weight: 600; padding: 8px 16px; background: var(--light-bg); border-radius: 8px;">
                        <svg class="icon icon--sm" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/></svg>
                        Inbox
                    </a>
                </div>
            </div>

            <div class="content-area">
                <div class="find-users-container">
                    <?php if ($flash): ?>
                        <div class="alert alert-<?php echo htmlspecialchars($flash['type']); ?>">
                            <?php echo htmlspecialchars($flash['message']); ?>
                        </div>
                    <?php endif; ?>

                    <div class="find-header">
                        <svg viewBox="0 0 24 24" width="28" height="28" fill="none" stroke="var(--accent-primary)" stroke-width="2">
                            <circle cx="11" cy="11" r="8"></circle>
                            <path d="m21 21-4.35-4.35"></path>
                        </svg>
                        <h1>Find & Message Users</h1>
                    </div>

                    <div class="search-card">
                        <form method="POST" class="search-form">
                            <input 
                                type="text" 
                                name="search_query" 
                                placeholder="Search by username or name (e.g., 'john' or '@john_doe')" 
                                value="<?php echo htmlspecialchars($search_query); ?>"
                                minlength="2"
                                autocomplete="off"
                            >
                            <button type="submit">Search</button>
                        </form>
                    </div>

                    <?php if (!empty($search_query)): ?>
                        <div class="results-section">
                            <div class="results-header">
                                <?php echo count($search_results) > 0 ? count($search_results) . ' result' . (count($search_results) !== 1 ? 's' : '') . ' found' : 'No results found'; ?>
                            </div>

                            <?php if (count($search_results) > 0): ?>
                                <?php foreach ($search_results as $result): ?>
                                    <?php
                                        $profile_pic = $result['profile_picture'];
                                        if ($profile_pic && !str_starts_with($profile_pic, 'http')) {
                                            $profile_pic = '../' . $profile_pic;
                                        }
                                        $avatar_initial = strtoupper(substr($result['full_name'] ?? $result['username'] ?? 'U', 0, 1));
                                    ?>
                                    <div class="user-card">
                                        <div class="user-avatar">
                                            <?php if ($profile_pic): ?>
                                                <img src="<?php echo htmlspecialchars($profile_pic); ?>" alt="<?php echo htmlspecialchars($result['full_name']); ?>">
                                            <?php else: ?>
                                                <?php echo htmlspecialchars($avatar_initial); ?>
                                            <?php endif; ?>
                                        </div>

                                        <div class="user-info">
                                            <div class="user-name"><?php echo htmlspecialchars($result['full_name'] ?? $result['username']); ?></div>
                                            <div class="user-username">@<?php echo htmlspecialchars($result['username']); ?></div>
                                            <div class="user-meta">
                                                <?php
                                                    $user_type_raw = (string)($result['user_type'] ?? '');
                                                    $user_type_class = $user_type_raw !== '' ? $user_type_raw : 'unknown';
                                                    if ($user_type_raw === 'patient') {
                                                        $user_type_label = 'Community Member';
                                                    } elseif ($user_type_raw === 'volunteer') {
                                                        $user_type_label = 'Volunteer';
                                                    } elseif ($user_type_raw === 'professional') {
                                                        $user_type_label = 'Professional';
                                                    } else {
                                                        $user_type_label = $user_type_raw !== '' ? ucfirst($user_type_raw) : 'Member';
                                                    }
                                                ?>
                                                <span class="user-type-badge <?php echo htmlspecialchars($user_type_class); ?>">
                                                    <?php echo htmlspecialchars($user_type_label); ?>
                                                </span>
                                                <?php if (!empty($result['country'])): ?>
                                                    <span><?php echo htmlspecialchars($result['country']); ?></span>
                                                <?php endif; ?>
                                            </div>
                                        </div>

                                        <div class="user-actions">
                                            <form method="POST" style="display: inline;">
                                                <input type="hidden" name="message_user_id" value="<?php echo (int)$result['user_id']; ?>">
                                                <button type="submit" name="send_message" class="message-btn">Message</button>
                                            </form>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            <?php else: ?>
                                <div class="no-results">
                                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                        <circle cx="11" cy="11" r="8"></circle>
                                        <path d="m21 21-4.35-4.35"></path>
                                    </svg>
                                    <p>No users found matching "<?php echo htmlspecialchars($search_query); ?>"</p>
                                </div>
                            <?php endif; ?>
                        </div>
                    <?php else: ?>
                        <div class="no-search">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                <circle cx="11" cy="11" r="8"></circle>
                                <path d="m21 21-4.35-4.35"></path>
                            </svg>
                            <p>Enter a username or name to search for users. Minimum 2 characters.</p>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </main>
    </div>

    <script>
        // Handle message button clicks
        document.querySelectorAll('form[method="POST"]').forEach(form => {
            if (form.querySelector('input[name="message_user_id"]')) {
                form.addEventListener('submit', function(e) {
                    e.preventDefault();
                    const userId = this.querySelector('input[name="message_user_id"]').value;
                    // Redirect to inbox with the user ID to start a conversation
                    window.location.href = 'inbox.php?start_with=' + userId;
                });
            }
        });
    </script>
</body>
</html>
