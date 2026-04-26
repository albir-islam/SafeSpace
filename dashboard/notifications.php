<?php
/**
 * User Notifications — Full Page View
 */
require_once '../config/config.php';
require_login();

$user_id = get_user_id();
$db = Database::getInstance();
$conn = $db->getConnection();

// Mark single notification read
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['mark_read'])) {
    $nid = intval($_POST['mark_read']);
    mark_notification_read($nid);
    redirect('notifications.php');
}

// Mark all notifications read
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['mark_all_read'])) {
    $stmt = $conn->prepare("UPDATE notifications SET is_read = 1 WHERE user_id = ? AND is_read = 0");
    if ($stmt) {
        $stmt->bind_param('i', $user_id);
        $stmt->execute();
        $stmt->close();
    }
    redirect('notifications.php');
}

$notifications = get_notifications($user_id, 50);

$unread_count = 0;
foreach ($notifications as $n) {
    if (empty($n['is_read'])) $unread_count++;
}

if (!function_exists('ss_notif_time_ago')) {
    function ss_notif_time_ago(string $datetime): string {
        $now = new DateTime();
        $then = new DateTime($datetime);
        $diff = $now->getTimestamp() - $then->getTimestamp();
        if ($diff < 60) return 'Just now';
        if ($diff < 3600) return floor($diff / 60) . 'm ago';
        if ($diff < 86400) return floor($diff / 3600) . 'h ago';
        if ($diff < 604800) return floor($diff / 86400) . 'd ago';
        return $then->format('M j, Y');
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Notifications | Safe Space</title>
    <link rel="stylesheet" href="../assets/css/styles.css">
    <link rel="stylesheet" href="includes/dashboard-layout.css">
    <style>
        .notif-page { max-width: 800px; margin: 0 auto; }
        .notif-page-header {
            display: flex;
            align-items: center;
            justify-content: space-between;
            margin-bottom: 18px;
        }
        .notif-page-header h1 {
            margin: 0;
            font-size: 1.5rem;
            color: var(--text-primary);
        }
        .notif-page-header .notif-count {
            background: var(--accent-soft);
            color: var(--accent-primary);
            padding: 4px 12px;
            border-radius: 999px;
            font-weight: 800;
            font-size: 0.85rem;
            margin-left: 10px;
        }
        .notif-mark-all-btn {
            background: transparent;
            border: 1px solid rgba(57, 255, 20, 0.28);
            color: var(--text-primary);
            font-weight: 700;
            font-size: 13px;
            padding: 8px 16px;
            border-radius: 10px;
            cursor: pointer;
            box-shadow: var(--shadow-glow);
            transition: transform 0.18s ease, background 0.18s ease, border-color 0.18s ease;
        }
        .notif-mark-all-btn:hover {
            transform: translateY(-1px);
            background: linear-gradient(135deg, rgba(57, 255, 20, 0.18), rgba(57, 255, 20, 0.06));
            border-color: rgba(57, 255, 20, 0.38);
        }
        .notif-card {
            background: var(--bg-card);
            border: 1px solid var(--border-soft);
            border-radius: 16px;
            box-shadow: var(--shadow-sm);
            overflow: hidden;
        }
        .notif-row {
            display: flex;
            align-items: flex-start;
            gap: 14px;
            padding: 16px 20px;
            border-bottom: 1px solid var(--border-soft);
            transition: background 0.12s;
        }
        .notif-row:last-child { border-bottom: none; }
        .notif-row:hover { background: rgba(240, 247, 244, 0.04); }
        .notif-row.unread { background: rgba(57, 255, 20, 0.06); }
        .notif-row.unread:hover { background: rgba(57, 255, 20, 0.10); }

        .notif-icon {
            flex-shrink: 0;
            width: 38px;
            height: 38px;
            border-radius: 12px;
            display: flex;
            align-items: center;
            justify-content: center;
        }
        .notif-body { flex: 1; min-width: 0; }
        .notif-body-title {
            font-weight: 700;
            font-size: 14px;
            color: var(--text-primary);
            margin-bottom: 3px;
        }
        .notif-body-msg {
            font-size: 13px;
            color: var(--text-secondary);
            line-height: 1.45;
        }
        .notif-body-time {
            font-size: 12px;
            color: var(--text-muted);
            margin-top: 4px;
            font-weight: 600;
        }
        .notif-actions {
            flex-shrink: 0;
            display: flex;
            align-items: center;
            gap: 8px;
            padding-top: 2px;
        }
        .notif-mark-btn {
            background: linear-gradient(135deg, rgba(57, 255, 20, 0.18), rgba(57, 255, 20, 0.06));
            border: 1px solid rgba(57, 255, 20, 0.28);
            color: var(--text-primary);
            font-weight: 700;
            font-size: 12px;
            padding: 6px 12px;
            border-radius: 8px;
            cursor: pointer;
            box-shadow: var(--shadow-glow);
            transition: transform 0.18s ease, background 0.18s ease, border-color 0.18s ease;
            white-space: nowrap;
        }
        .notif-mark-btn:hover {
            transform: translateY(-1px);
            border-color: rgba(57, 255, 20, 0.38);
            background: linear-gradient(135deg, rgba(57, 255, 20, 0.24), rgba(57, 255, 20, 0.08));
        }
        .notif-read-badge {
            background: rgba(240, 247, 244, 0.08);
            color: var(--text-muted);
            padding: 4px 10px;
            border-radius: 8px;
            font-weight: 700;
            font-size: 11px;
        }
        .notif-empty {
            text-align: center;
            padding: 60px 20px;
            color: var(--text-secondary);
        }
        .notif-empty svg { margin-bottom: 12px; opacity: 0.4; }
        .notif-empty p { margin: 0; font-size: 15px; }
    </style>
</head>
<body>
    <div class="dashboard-wrapper">
        <?php include 'includes/sidebar.php'; ?>

        <main class="main-content">
            <div class="top-bar">
                <h2 style="margin: 0; font-size: 18px; color: var(--shell-text);">
                    <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" style="vertical-align: middle; margin-right: 6px;"><path d="M18 8a6 6 0 0 0-12 0c0 7-3 9-3 9h18s-3-2-3-9"/><path d="M13.73 21a2 2 0 0 1-3.46 0"/></svg>
                    Notifications
                </h2>
            </div>

            <div class="content-area">
                <div class="notif-page">
                    <div class="notif-page-header">
                        <div style="display:flex;align-items:center;">
                            <h1>All Notifications</h1>
                            <?php if ($unread_count > 0): ?>
                                <span class="notif-count"><?php echo $unread_count; ?> unread</span>
                            <?php endif; ?>
                        </div>
                        <?php if ($unread_count > 0): ?>
                            <form method="POST" style="margin:0;">
                                <button type="submit" name="mark_all_read" value="1" class="notif-mark-all-btn">Mark all as read</button>
                            </form>
                        <?php endif; ?>
                    </div>

                    <?php if (empty($notifications)): ?>
                        <div class="notif-card">
                            <div class="notif-empty">
                                <svg viewBox="0 0 24 24" width="48" height="48" fill="none" stroke="currentColor" stroke-width="1.5"><path d="M18 8a6 6 0 0 0-12 0c0 7-3 9-3 9h18s-3-2-3-9"/><path d="M13.73 21a2 2 0 0 1-3.46 0"/></svg>
                                <p>No notifications yet.</p>
                            </div>
                        </div>
                    <?php else: ?>
                        <div class="notif-card">
                            <?php foreach ($notifications as $n):
                                $icon_type = strtolower($n['type'] ?? 'info');
                                $icon_color = match($icon_type) {
                                    'success' => '#16a34a',
                                    'warning' => '#d97706',
                                    'error' => '#dc2626',
                                    default => '#39FF14',
                                };
                            ?>
                                <div class="notif-row <?php echo empty($n['is_read']) ? 'unread' : ''; ?>">
                                    <div class="notif-icon" style="background: <?php echo $icon_color; ?>18; color: <?php echo $icon_color; ?>;">
                                        <?php if ($icon_type === 'warning'): ?>
                                            <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2"><path d="M10.29 3.86L1.82 18a2 2 0 001.71 3h16.94a2 2 0 001.71-3L13.71 3.86a2 2 0 00-3.42 0z"/><line x1="12" y1="9" x2="12" y2="13"/><line x1="12" y1="17" x2="12.01" y2="17"/></svg>
                                        <?php elseif ($icon_type === 'success'): ?>
                                            <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2"><path d="M22 11.08V12a10 10 0 11-5.93-9.14"/><polyline points="22 4 12 14.01 9 11.01"/></svg>
                                        <?php elseif ($icon_type === 'error'): ?>
                                            <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"/><line x1="15" y1="9" x2="9" y2="15"/><line x1="9" y1="9" x2="15" y2="15"/></svg>
                                        <?php else: ?>
                                            <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"/><line x1="12" y1="16" x2="12" y2="12"/><line x1="12" y1="8" x2="12.01" y2="8"/></svg>
                                        <?php endif; ?>
                                    </div>
                                    <div class="notif-body">
                                        <div class="notif-body-title"><?php echo htmlspecialchars($n['title']); ?></div>
                                        <div class="notif-body-msg"><?php echo htmlspecialchars($n['message']); ?></div>
                                        <div class="notif-body-time"><?php echo ss_notif_time_ago($n['created_at']); ?></div>
                                    </div>
                                    <div class="notif-actions">
                                        <?php if (empty($n['is_read'])): ?>
                                            <form method="POST" style="margin:0;">
                                                <input type="hidden" name="mark_read" value="<?php echo intval($n['notification_id']); ?>">
                                                <button type="submit" class="notif-mark-btn">Mark Read</button>
                                            </form>
                                        <?php else: ?>
                                            <span class="notif-read-badge">Read</span>
                                        <?php endif; ?>
                                    </div>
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
