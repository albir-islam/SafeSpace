<?php
/**
 * Notification Dropdown Component
 * Include this in the top-bar-right section of any dashboard page.
 * Requires: config.php already loaded, user logged in.
 */

/**
 * Helper: human-readable relative timestamp
 */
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

$__notif_user_id = function_exists('get_user_id') ? (int)get_user_id() : 0;
$__notif_items = [];
$__notif_unread = 0;

if ($__notif_user_id > 0) {
    $__notif_items = get_notifications($__notif_user_id, 15);
    foreach ($__notif_items as $n) {
        if (empty($n['is_read'])) {
            $__notif_unread++;
        }
    }
}
?>
<!-- Notification Dropdown -->
<div class="ss-notif-dropdown" id="ssNotifDropdown">
    <button type="button" class="top-bar-btn ss-notif-bell" id="ssNotifBell" aria-haspopup="true" aria-expanded="false" title="Notifications">
        <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2"><path d="M18 8A6 6 0 0 0 6 8c0 7-3 9-3 9h18s-3-2-3-9"/><path d="M13.73 21a2 2 0 0 1-3.46 0"/></svg>
        <?php if ($__notif_unread > 0): ?>
            <span class="ss-notif-badge"><?php echo $__notif_unread; ?></span>
        <?php endif; ?>
    </button>

    <div class="ss-notif-panel" id="ssNotifPanel" role="menu" aria-label="Notifications">
        <div class="ss-notif-panel-header">
            <h3>Notifications</h3>
            <?php if ($__notif_unread > 0): ?>
                <form method="POST" action="notifications.php" style="margin:0;">
                    <input type="hidden" name="mark_all_read" value="1">
                    <button type="submit" class="ss-notif-mark-all">Mark all read</button>
                </form>
            <?php endif; ?>
        </div>

        <div class="ss-notif-panel-body">
            <?php if (empty($__notif_items)): ?>
                <div class="ss-notif-empty">
                    <svg viewBox="0 0 24 24" width="36" height="36" fill="none" stroke="currentColor" stroke-width="1.5" style="opacity:.4;margin-bottom:8px;"><path d="M18 8A6 6 0 0 0 6 8c0 7-3 9-3 9h18s-3-2-3-9"/><path d="M13.73 21a2 2 0 0 1-3.46 0"/></svg>
                    <p>No notifications yet</p>
                </div>
            <?php else: ?>
                <?php foreach ($__notif_items as $n): ?>
                    <div class="ss-notif-item <?php echo empty($n['is_read']) ? 'ss-notif-unread' : ''; ?>">
                        <div class="ss-notif-icon-wrap">
                            <?php
                            $icon_type = strtolower($n['type'] ?? 'info');
                            $icon_color = match($icon_type) {
                                'success' => '#16a34a',
                                'warning' => '#d97706',
                                'error' => '#dc2626',
                                default => '#39FF14',
                            };
                            ?>
                            <span class="ss-notif-icon" style="background: <?php echo $icon_color; ?>20; color: <?php echo $icon_color; ?>;">
                                <?php if ($icon_type === 'warning'): ?>
                                    <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2"><path d="M10.29 3.86L1.82 18a2 2 0 001.71 3h16.94a2 2 0 001.71-3L13.71 3.86a2 2 0 00-3.42 0z"/><line x1="12" y1="9" x2="12" y2="13"/><line x1="12" y1="17" x2="12.01" y2="17"/></svg>
                                <?php elseif ($icon_type === 'success'): ?>
                                    <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2"><path d="M22 11.08V12a10 10 0 11-5.93-9.14"/><polyline points="22 4 12 14.01 9 11.01"/></svg>
                                <?php elseif ($icon_type === 'error'): ?>
                                    <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"/><line x1="15" y1="9" x2="9" y2="15"/><line x1="9" y1="9" x2="15" y2="15"/></svg>
                                <?php else: ?>
                                    <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"/><line x1="12" y1="16" x2="12" y2="12"/><line x1="12" y1="8" x2="12.01" y2="8"/></svg>
                                <?php endif; ?>
                            </span>
                        </div>
                        <div class="ss-notif-content">
                            <div class="ss-notif-title"><?php echo htmlspecialchars($n['title']); ?></div>
                            <div class="ss-notif-msg"><?php echo htmlspecialchars($n['message']); ?></div>
                            <div class="ss-notif-time"><?php echo ss_notif_time_ago($n['created_at']); ?></div>
                        </div>
                        <?php if (empty($n['is_read'])): ?>
                            <span class="ss-notif-dot" title="Unread"></span>
                        <?php endif; ?>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>

        <a href="notifications.php" class="ss-notif-panel-footer">
            View all notifications
            <svg viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="currentColor" stroke-width="2"><polyline points="9 18 15 12 9 6"/></svg>
        </a>
    </div>
</div>

<style>
/* ── Notification Dropdown ── */
.ss-notif-dropdown {
    position: relative;
    display: inline-flex;
}
.ss-notif-bell {
    position: relative;
    cursor: pointer;
}
.ss-notif-badge {
    position: absolute;
    top: -4px;
    right: -4px;
    background: #ef4444;
    color: #fff;
    font-size: 11px;
    font-weight: 800;
    min-width: 18px;
    height: 18px;
    line-height: 18px;
    text-align: center;
    border-radius: 999px;
    padding: 0 5px;
    pointer-events: none;
}

.ss-notif-panel {
    position: absolute;
    top: calc(100% + 10px);
    right: 0;
    width: 380px;
    max-height: 500px;
    background: var(--bg-card);
    border: 1px solid var(--border-soft);
    border-radius: 16px;
    box-shadow: var(--shadow-lg);
    z-index: 999;
    display: none;
    flex-direction: column;
    overflow: hidden;
}
.ss-notif-panel.open {
    display: flex;
    animation: ssNotifSlideIn 0.18s ease-out;
}
@keyframes ssNotifSlideIn {
    from { opacity: 0; transform: translateY(-8px); }
    to { opacity: 1; transform: translateY(0); }
}

.ss-notif-panel-header {
    display: flex;
    align-items: center;
    justify-content: space-between;
    padding: 16px 18px 12px;
    border-bottom: 1px solid var(--border-soft);
}
.ss-notif-panel-header h3 {
    margin: 0;
    font-size: 16px;
    font-weight: 800;
    color: var(--text-primary);
}
.ss-notif-mark-all {
    background: none;
    border: none;
    color: var(--accent-primary);
    font-weight: 700;
    font-size: 13px;
    cursor: pointer;
    padding: 4px 8px;
    border-radius: 6px;
    transition: background 0.15s;
}
.ss-notif-mark-all:hover {
    background: rgba(57, 255, 20, 0.10);
}

.ss-notif-panel-body {
    flex: 1;
    overflow-y: auto;
    max-height: 380px;
    padding: 6px 0;
}
.ss-notif-panel-body::-webkit-scrollbar { width: 5px; }
.ss-notif-panel-body::-webkit-scrollbar-thumb { background: rgba(57, 255, 20, 0.22); border-radius: 999px; }

.ss-notif-empty {
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    padding: 40px 20px;
    color: var(--text-muted);
    font-size: 14px;
}
.ss-notif-empty p { margin: 0; }

.ss-notif-item {
    display: flex;
    align-items: flex-start;
    gap: 12px;
    padding: 12px 18px;
    cursor: default;
    transition: background 0.12s ease;
    position: relative;
}
.ss-notif-item:hover {
    background: var(--bg-soft);
}
.ss-notif-unread {
    background: rgba(57, 255, 20, 0.08);
}

.ss-notif-icon-wrap {
    flex-shrink: 0;
    padding-top: 2px;
}
.ss-notif-icon {
    width: 32px;
    height: 32px;
    border-radius: 10px;
    display: flex;
    align-items: center;
    justify-content: center;
}

.ss-notif-content {
    flex: 1;
    min-width: 0;
}
.ss-notif-title {
    font-weight: 700;
    font-size: 13.5px;
    color: var(--text-primary);
    line-height: 1.3;
    margin-bottom: 2px;
}
.ss-notif-msg {
    font-size: 12.5px;
    color: var(--text-secondary);
    line-height: 1.4;
    display: -webkit-box;
    -webkit-line-clamp: 2;
    -webkit-box-orient: vertical;
    overflow: hidden;
}
.ss-notif-time {
    font-size: 11.5px;
    color: var(--text-muted);
    margin-top: 4px;
    font-weight: 600;
}

.ss-notif-dot {
    flex-shrink: 0;
    width: 8px;
    height: 8px;
    border-radius: 50%;
    background: var(--accent-primary);
    margin-top: 6px;
}

.ss-notif-panel-footer {
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 6px;
    padding: 12px;
    text-decoration: none;
    font-weight: 700;
    font-size: 13px;
    color: var(--accent-primary);
    border-top: 1px solid var(--border-soft);
    transition: background 0.12s;
}
.ss-notif-panel-footer:hover {
    background: var(--bg-soft);
}

@media (max-width: 480px) {
    .ss-notif-panel {
        width: calc(100vw - 24px);
        right: -10px;
    }
}
</style>

<script>
(function() {
    const bell = document.getElementById('ssNotifBell');
    const panel = document.getElementById('ssNotifPanel');
    if (!bell || !panel) return;

    bell.addEventListener('click', function(e) {
        e.stopPropagation();
        const isOpen = panel.classList.contains('open');
        panel.classList.toggle('open', !isOpen);
        bell.setAttribute('aria-expanded', !isOpen ? 'true' : 'false');
    });

    document.addEventListener('click', function(e) {
        if (!panel.contains(e.target) && e.target !== bell) {
            panel.classList.remove('open');
            bell.setAttribute('aria-expanded', 'false');
        }
    });

    document.addEventListener('keydown', function(e) {
        if (e.key === 'Escape' && panel.classList.contains('open')) {
            panel.classList.remove('open');
            bell.setAttribute('aria-expanded', 'false');
            bell.focus();
        }
    });
})();
</script>
