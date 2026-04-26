<?php
/**
 * Community Members Page
 * Displays all members of a community with role badges, search, and profile links.
 */
require_once '../config/config.php';
require_login();
check_session_timeout();

$db = Database::getInstance();
$conn = $db->getConnection();

require_once __DIR__ . '/community/community_lib.php';
ss_require_community_tables($conn);

$user_id = (int)get_user_id();
$community_id = (int)($_GET['community_id'] ?? 0);
if ($community_id <= 0) {
    redirect('community.php');
}

$community = ss_get_community($conn, $community_id);
if (!$community) {
    set_flash_message('error', 'Community not found.');
    redirect('community.php');
}

$is_member = ss_is_community_member($conn, $community_id, $user_id);
$my_role = ss_get_member_role($conn, $community_id, $user_id);

// Restrict member list to joined users only.
if (!$is_member) {
    set_flash_message('info', 'Join the community to view member list.');
    redirect('community_view.php?community_id=' . $community_id);
}

// Search filter
$search_query = trim((string)($_GET['q'] ?? ''));

// Fetch members
$members_sql = "
    SELECT cm.user_id, cm.role, cm.joined_at,
           u.username, u.full_name, u.user_type, u.profile_picture, u.country, u.created_at AS member_since
    FROM community_members cm
    JOIN users u ON cm.user_id = u.user_id
    WHERE cm.community_id = ?
";
$params = [$community_id];
$types = 'i';

if ($search_query !== '') {
    $members_sql .= " AND (u.full_name LIKE ? OR u.username LIKE ?)";
    $like = '%' . $search_query . '%';
    $params[] = $like;
    $params[] = $like;
    $types .= 'ss';
}

$members_sql .= " ORDER BY FIELD(cm.role, 'creator', 'moderator', 'volunteer', 'member'), cm.joined_at ASC";

$stmt = $conn->prepare($members_sql);
if ($stmt) {
    $stmt->bind_param($types, ...$params);
    $stmt->execute();
    $members = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
} else {
    $members = [];
}

$total_members = count($members);

$role_colors = [
    'creator' => ['bg' => 'rgba(57, 255, 20, 0.16)', 'text' => 'var(--accent-primary)', 'label' => 'Creator'],
    'moderator' => ['bg' => 'rgba(123,93,255,0.12)', 'text' => '#7B5DFF', 'label' => 'Moderator'],
    'volunteer' => ['bg' => 'rgba(59,130,246,0.12)', 'text' => '#3B82F6', 'label' => 'Volunteer'],
    'member' => ['bg' => 'var(--bg-soft)', 'text' => 'var(--text-secondary)', 'label' => 'Member'],
];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Members — <?php echo htmlspecialchars($community['name']); ?> | Safe Space</title>
    <link rel="stylesheet" href="../assets/css/styles.css">
    <link rel="stylesheet" href="includes/dashboard-layout.css">
    <style>
        .members-page { max-width: 900px; margin: 0 auto; }
        .members-header {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 14px;
            flex-wrap: wrap;
            margin-bottom: 20px;
        }
        .members-header h1 {
            margin: 0;
            font-size: 1.4rem;
            color: var(--text-primary);
        }
        .members-header .member-count {
            background: rgba(57, 255, 20, 0.12);
            color: var(--text-primary);
            border: 1px solid rgba(57, 255, 20, 0.20);
            padding: 4px 12px;
            border-radius: 999px;
            font-weight: 800;
            font-size: 0.85rem;
            margin-left: 8px;
        }
        .members-search {
            display: flex;
            gap: 8px;
        }
        .members-search input {
            padding: 8px 14px;
            border: 1px solid var(--border-soft);
            border-radius: 10px;
            font-family: inherit;
            font-size: 14px;
            min-width: 200px;
            background: var(--bg-soft);
            color: var(--text-primary);
        }
        .members-search input:focus {
            outline: none;
            border-color: var(--accent-primary);
        }
        .members-card {
            background: var(--bg-card);
            border: 1px solid var(--border-soft);
            border-radius: 16px;
            box-shadow: var(--shadow-md);
            overflow: hidden;
        }
        .member-row {
            display: flex;
            align-items: center;
            gap: 14px;
            padding: 14px 20px;
            border-bottom: 1px solid var(--border-soft);
            transition: background 0.12s;
        }
        .member-row:last-child { border-bottom: none; }
        .member-row:hover { background: rgba(57, 255, 20, 0.06); }
        .member-avatar {
            width: 44px;
            height: 44px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            background: linear-gradient(135deg, rgba(57, 255, 20, 0.92), rgba(57, 255, 20, 0.60));
            color: #071009;
            border: 1px solid rgba(57, 255, 20, 0.28);
            font-weight: 800;
            font-size: 16px;
            flex-shrink: 0;
            overflow: hidden;
        }
        .member-avatar img {
            width: 100%;
            height: 100%;
            object-fit: cover;
        }
        .member-info { flex: 1; min-width: 0; }
        .member-name {
            font-weight: 700;
            font-size: 14px;
            color: var(--text-primary);
            text-decoration: none;
        }
        .member-name:hover { text-decoration: underline; }
        .member-sub {
            font-size: 12.5px;
            color: var(--text-secondary);
            margin-top: 2px;
            display: flex;
            gap: 8px;
            flex-wrap: wrap;
        }
        .role-badge {
            display: inline-flex;
            align-items: center;
            padding: 3px 10px;
            border-radius: 999px;
            font-weight: 800;
            font-size: 11.5px;
            white-space: nowrap;
        }
        .member-actions {
            display: flex;
            gap: 8px;
            flex-shrink: 0;
        }
        .member-msg-btn {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            padding: 6px 14px;
            border: 1px solid var(--border-soft);
            border-radius: 8px;
            background: var(--bg-soft);
            color: var(--text-primary);
            font-weight: 700;
            font-size: 12px;
            text-decoration: none;
            transition: background 0.12s;
        }
        .member-msg-btn:hover { background: rgba(57, 255, 20, 0.08); }
        .members-empty {
            text-align: center;
            padding: 50px 20px;
            color: var(--text-secondary);
        }
        .members-empty p { margin: 8px 0 0; font-size: 14px; }
        .back-link {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            margin-bottom: 16px;
            color: var(--accent-primary);
            font-weight: 700;
            font-size: 14px;
            text-decoration: none;
        }
        .back-link:hover { text-decoration: underline; }
    </style>
</head>
<body>
    <div class="dashboard-wrapper">
        <?php include 'includes/sidebar.php'; ?>

        <main class="main-content">
            <div class="top-bar">
                <h2 style="margin: 0; font-size: 18px; color: var(--shell-text, rgba(240, 247, 244, 0.92));">
                    <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" style="vertical-align:middle;margin-right:6px;"><path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/></svg>
                    Community Members
                </h2>
                <div class="top-bar-right">
                    <?php include 'includes/notification_dropdown.php'; ?>
                </div>
            </div>

            <div class="content-area">
                <div class="members-page">
                    <a href="community_view.php?community_id=<?php echo $community_id; ?>" class="back-link">
                        <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2"><polyline points="15 18 9 12 15 6"/></svg>
                        Back to <?php echo htmlspecialchars($community['name']); ?>
                    </a>

                    <div class="members-header">
                        <div style="display:flex;align-items:center;">
                            <h1>Members</h1>
                            <span class="member-count"><?php echo $total_members; ?> total</span>
                        </div>
                        <form method="GET" class="members-search">
                            <input type="hidden" name="community_id" value="<?php echo $community_id; ?>">
                            <input type="text" name="q" value="<?php echo htmlspecialchars($search_query); ?>" placeholder="Search members…" autocomplete="off">
                        </form>
                    </div>

                    <?php if (empty($members)): ?>
                        <div class="members-card">
                            <div class="members-empty">
                                <svg viewBox="0 0 24 24" width="40" height="40" fill="none" stroke="currentColor" stroke-width="1.5" style="opacity:.35;"><path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/></svg>
                                <p><?php echo $search_query !== '' ? 'No members match your search.' : 'No members yet.'; ?></p>
                            </div>
                        </div>
                    <?php else: ?>
                        <div class="members-card">
                            <?php foreach ($members as $m):
                                $name = function_exists('ss_signup_display_name')
                                    ? ss_signup_display_name($m['full_name'] ?? null, (int)$m['user_id'], false)
                                    : ($m['full_name'] ?: $m['username']);
                                $initial = strtoupper(mb_substr($name, 0, 1));
                                $role = $m['role'] ?? 'member';
                                $rc = $role_colors[$role] ?? $role_colors['member'];
                                $pp = !empty($m['profile_picture']) ? (string)$m['profile_picture'] : '';
                                if ($pp && !str_starts_with($pp, 'http') && !str_starts_with($pp, '../') && !str_starts_with($pp, '/')) {
                                    $pp = '../' . $pp;
                                }
                            ?>
                                <div class="member-row">
                                    <div class="member-avatar">
                                        <?php if ($pp): ?>
                                            <img src="<?php echo htmlspecialchars($pp); ?>" alt="">
                                        <?php else: ?>
                                            <?php echo htmlspecialchars($initial); ?>
                                        <?php endif; ?>
                                    </div>
                                    <div class="member-info">
                                        <a class="member-name" href="profile.php?user_id=<?php echo (int)$m['user_id']; ?>"><?php echo htmlspecialchars($name); ?></a>
                                        <div class="member-sub">
                                            <span class="role-badge" style="background:<?php echo $rc['bg']; ?>;color:<?php echo $rc['text']; ?>;"><?php echo $rc['label']; ?></span>
                                            <?php if (!empty($m['country'])): ?>
                                                <span><?php echo htmlspecialchars($m['country']); ?></span>
                                            <?php endif; ?>
                                            <span>Joined <?php echo date('M j, Y', strtotime($m['joined_at'])); ?></span>
                                        </div>
                                    </div>
                                    <?php if ((int)$m['user_id'] !== $user_id): ?>
                                        <div class="member-actions">
                                            <a href="inbox.php?start_with=<?php echo (int)$m['user_id']; ?>" class="member-msg-btn" title="Send message">
                                                <svg viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/></svg>
                                                Message
                                            </a>
                                        </div>
                                    <?php endif; ?>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </main>
    </div>
</body>
</html>
