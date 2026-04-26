<?php
// updated by shuvo (start)
/**
 * Dashboard Sidebar Navigation
 * Reusable sidebar component for all dashboard pages
 */

require_once __DIR__ . '/../../config/config.php';

// Refresh user session data in case role/type changed (e.g., volunteer approval)
if (function_exists('refresh_user_session_from_db')) {
    refresh_user_session_from_db();
}

// Get current page to highlight active link
$current_page = basename($_SERVER['PHP_SELF']);

// Kids mode flag (parent must already be logged in)
$__ss_is_kids_mode = false;
if (function_exists('ss_is_kids_mode')) {
    $__ss_is_kids_mode = ss_is_kids_mode();
} elseif (isset($_SESSION)) {
    $__ss_is_kids_mode = !empty($_SESSION['kids_mode']);
}

// Hide volunteer application link if the user is already an approved volunteer
$show_volunteer_apply_link = true;
$is_professional_user = false;
$uid = 0;
// Updated by Shuvo - START
$show_community_volunteer_apply = false;
// Updated by Shuvo - END
if (function_exists('get_user_id') && function_exists('get_user_type')) {
    $uid = get_user_id();
    $utype = get_user_type();
    $is_professional_user = ($utype === 'professional');

    // Updated by Shuvo - START
    // Verified volunteers can apply for community-specific volunteer roles.
    if ($utype === 'volunteer') {
        $show_community_volunteer_apply = true;
    } elseif (!empty($uid) && function_exists('user_has_volunteer_permission') && user_has_volunteer_permission((int)$uid)) {
        $show_community_volunteer_apply = true;
    }
    // Updated by Shuvo - END

    // Professionals should not see volunteer surfaces.
    if ($is_professional_user) {
        $show_volunteer_apply_link = false;
    }

    if (!empty($uid)) {
        if ($utype === 'volunteer') {
            $show_volunteer_apply_link = false;
        } elseif (function_exists('user_has_volunteer_permission') && user_has_volunteer_permission((int)$uid)) {
            $show_volunteer_apply_link = false;
        }
    }
}

$__ss_allow_kids_entry = !$is_professional_user;

// Inbox unread count (for badge) — only non-kids
$__ss_inbox_unread = 0;
if (!$__ss_is_kids_mode && !empty($uid)) {
    try {
        require_once __DIR__ . '/../messaging_lib.php';
        $__ss_inbox_conn = db_connect();
        $__ss_inbox_unread = ss_get_total_unread_count($__ss_inbox_conn, (int)$uid);
    } catch (Throwable $e) {
        $__ss_inbox_unread = 0;
    }
}

// Sidebar Mood Calendar (non-professional, non-kids)
$__ss_sidebar_show_mood_calendar = false;
$__ss_sidebar_month_start = new DateTime('first day of this month');
$__ss_sidebar_month_end = new DateTime('last day of this month');
$__ss_sidebar_mood_map = [];

if (!$__ss_is_kids_mode && !$is_professional_user && !empty($uid)) {
    $__ss_sidebar_show_mood_calendar = true;
    try {
        $conn = db_connect();
        $start_dt = $__ss_sidebar_month_start->format('Y-m-01 00:00:00');
        $end_dt = (clone $__ss_sidebar_month_start)->modify('+1 month')->format('Y-m-01 00:00:00');

        // Map: date (Y-m-d) -> latest mood emoji for that day (matches mood_tracker.php)
        $stmt = $conn->prepare("
            SELECT t.d AS d, m.mood_emoji AS mood_emoji
            FROM (
                SELECT DATE(logged_at) AS d, MAX(logged_at) AS max_at
                FROM mood_logs
                WHERE user_id = ? AND logged_at >= ? AND logged_at < ?
                GROUP BY DATE(logged_at)
            ) t
            JOIN mood_logs m
              ON m.user_id = ? AND DATE(m.logged_at) = t.d AND m.logged_at = t.max_at
        ");
        if ($stmt) {
            $uid_i = (int) $uid;
            $stmt->bind_param('issi', $uid_i, $start_dt, $end_dt, $uid_i);
            $stmt->execute();
            $res = $stmt->get_result();
            if ($res) {
                while ($row = $res->fetch_assoc()) {
                    $d = (string)($row['d'] ?? '');
                    if ($d !== '') {
                        $__ss_sidebar_mood_map[$d] = (string)($row['mood_emoji'] ?? '');
                    }
                }
            }
            $stmt->close();
        }
    } catch (Throwable $e) {
        $__ss_sidebar_show_mood_calendar = false;
        $__ss_sidebar_mood_map = [];
    }
}
?>

<aside class="sidebar">
    <a href="index.php" class="nav-brand">
        <img src="../images/logo.png" alt="Safe Space Logo" style="width: 40px; height: 40px; border-radius: 12px; object-fit: cover; object-position: center;">
        Safe Space
    </a>
    <nav class="nav-links">
        <?php if ($__ss_is_kids_mode): ?>
            <a href="kids_index.php" class="<?php echo $current_page === 'kids_index.php' ? 'active' : ''; ?>">
                <svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2">
                    <rect x="3" y="3" width="7" height="7"/><rect x="14" y="3" width="7" height="7"/><rect x="14" y="14" width="7" height="7"/><rect x="3" y="14" width="7" height="7"/>
                </svg>
                Kids Dashboard
            </a>
            <a href="kids_mood_tracker.php" class="<?php echo $current_page === 'kids_mood_tracker.php' ? 'active' : ''; ?>">
                <svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2">
                    <circle cx="12" cy="12" r="10"/><path d="M8 14s1.5 2 4 2 4-2 4-2"/><path d="M9 9h.01"/><path d="M15 9h.01"/>
                </svg>
                Mood Tracker
            </a>
            <a href="kids_blogs.php" class="<?php echo $current_page === 'kids_blogs.php' || $current_page === 'kids_blog_view.php' ? 'active' : ''; ?>">
                <svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2">
                    <rect x="3" y="4" width="18" height="18" rx="2" ry="2"/>
                    <path d="M7 8h10"/><path d="M7 12h10"/><path d="M7 16h6"/>
                </svg>
                Kids Blogs
            </a>
            <a href="kids_games.php" class="<?php echo $current_page === 'kids_games.php' || $current_page === 'kids_game_play.php' ? 'active' : ''; ?>">
                <svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2">
                    <path d="M6 12h12"/><path d="M12 6v12"/><rect x="3" y="8" width="18" height="8" rx="4"/>
                </svg>
                Games
            </a>
            <a href="kids_stories.php" class="<?php echo $current_page === 'kids_stories.php' ? 'active' : ''; ?>">
                <svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2">
                    <path d="M4 19.5A2.5 2.5 0 0 1 6.5 17H20"/><path d="M6.5 2H20v20H6.5A2.5 2.5 0 0 1 4 19.5V4.5A2.5 2.5 0 0 1 6.5 2z"/>
                </svg>
                Stories
            </a>
            <a href="kids_professionals.php" class="<?php echo $current_page === 'kids_professionals.php' ? 'active' : ''; ?>">
                <svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2">
                    <path d="M20 21v-2a4 4 0 00-4-4H8a4 4 0 00-4 4v2"/><path d="M12 3a4 4 0 100 8 4 4 0 000-8z"/>
                </svg>
                Professionals
            </a>
            <a href="kids_profile.php" class="<?php echo $current_page === 'kids_profile.php' ? 'active' : ''; ?>">
                <svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2">
                    <path d="M20 21v-2a4 4 0 00-4-4H8a4 4 0 00-4 4v2"/><path d="M12 3a4 4 0 100 8 4 4 0 000-8z"/>
                </svg>
                Profile
            </a>
        <?php else: ?>
        <a href="index.php" class="<?php echo $current_page === 'index.php' ? 'active' : ''; ?>">
            <svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2">
                <rect x="3" y="3" width="7" height="7"/><rect x="14" y="3" width="7" height="7"/><rect x="14" y="14" width="7" height="7"/><rect x="3" y="14" width="7" height="7"/>
            </svg>
            Dashboard
        </a>
        <?php if (!$is_professional_user): ?>
            <a href="mood_tracker.php" class="<?php echo $current_page === 'mood_tracker.php' ? 'active' : ''; ?>">
                <svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2">
                    <circle cx="12" cy="12" r="10"/><path d="M8 12h8M12 8v8"/>
                </svg>
                Mood Tracker
            </a>
            <a href="mental_health_tests.php" class="<?php echo $current_page === 'mental_health_tests.php' || $current_page === 'take_test.php' || $current_page === 'test_results.php' ? 'active' : ''; ?>">
                <svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2">
                    <path d="M9 11l3 3L22 4M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/>
                </svg>
                Mental Health Tests
            </a>
        <?php endif; ?>
        <a href="forum.php" class="<?php echo $current_page === 'forum.php' ? 'active' : ''; ?>">
            <svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2">
                <path d="M21 15a2 2 0 01-2 2H7l-4 4V5a2 2 0 012-2h14a2 2 0 012 2z"/>
            </svg>
            Forum
        </a>
        <!-- Updated by Shuvo - START -->
        <a href="community.php" class="<?php echo $current_page === 'community.php' || $current_page === 'community_view.php' ? 'active' : ''; ?>">
            <svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2">
                <path d="M21 15a4 4 0 0 1-4 4H8l-5 3V7a4 4 0 0 1 4-4h10a4 4 0 0 1 4 4z"/>
            </svg>
            Community
        </a>
        <!-- Updated by Shuvo - END -->
        <a href="blogs.php" class="<?php echo $current_page === 'blogs.php' || $current_page === 'blog_view.php' || $current_page === 'blog_edit.php' ? 'active' : ''; ?>">
            <svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2">
                <rect x="3" y="4" width="18" height="18" rx="2" ry="2"/>
                <path d="M7 8h10"/>
                <path d="M7 12h10"/>
                <path d="M7 16h6"/>
            </svg>
            Blog
        </a>
        <?php if (!$is_professional_user): ?>
            <a href="rewards_dashboard.php" class="<?php echo in_array($current_page, ['rewards_dashboard.php', 'badges.php', 'leaderboard.php']) ? 'active' : ''; ?>">
                <svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2">
                    <path d="M8 21h8"/><path d="M12 17v4"/><path d="M7 4h10"/><path d="M17 4v6a5 5 0 0 1-10 0V4"/><path d="M5 6H3a2 2 0 0 0 0 4h2"/><path d="M19 6h2a2 2 0 0 1 0 4h-2"/>
                </svg>
                Rewards
            </a>
        <?php endif; ?>
        <a href="inbox.php" class="<?php echo $current_page === 'inbox.php' ? 'active' : ''; ?>">
            <svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2">
                <path d="M4 4h16c1.1 0 2 .9 2 2v12c0 1.1-.9 2-2 2H4c-1.1 0-2-.9-2-2V6c0-1.1.9-2 2-2z"/><polyline points="22,6 12,13 2,6"/>
            </svg>
            Inbox
            <?php if ($__ss_inbox_unread > 0): ?>
                <span id="inboxBadge" style="background:var(--accent-primary);color:#071009;border-radius:999px;padding:1px 7px;font-size:0.72rem;font-weight:900;margin-left:auto;"><?php echo $__ss_inbox_unread; ?></span>
            <?php else: ?>
                <span id="inboxBadge" style="display:none;background:var(--accent-primary);color:#071009;border-radius:999px;padding:1px 7px;font-size:0.72rem;font-weight:900;margin-left:auto;"></span>
            <?php endif; ?>
        </a>
        <?php if ($is_professional_user): ?>
            <a href="client_requests.php" class="<?php echo $current_page === 'client_requests.php' ? 'active' : ''; ?>">
                <svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2">
                    <path d="M21 11.5a8.38 8.38 0 0 1-.9 3.8 8.5 8.5 0 0 1-7.6 4.7 8.38 8.38 0 0 1-3.8-.9L3 21l1.9-5.7a8.38 8.38 0 0 1-.9-3.8 8.5 8.5 0 0 1 4.7-7.6 8.38 8.38 0 0 1 3.8-.9h.5a8.48 8.48 0 0 1 8 8z"/>
                </svg>
                Client Requests
            </a>
        <?php else: ?>
            <a href="professionals.php" class="<?php echo $current_page === 'professionals.php' ? 'active' : ''; ?>">
                <svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2">
                    <path d="M20 21v-2a4 4 0 00-4-4H8a4 4 0 00-4 4v2M12 3a4 4 0 100 8 4 4 0 000-8z"/>
                </svg>
                Professionals
            </a>
        <?php endif; ?>
        <?php if ($show_volunteer_apply_link): ?>
            <a href="volunteer_apply.php" class="<?php echo $current_page === 'volunteer_apply.php' ? 'active' : ''; ?>">
                <svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2">
                    <path d="M17 21v-2a4 4 0 00-4-4H5a4 4 0 00-4 4v2M16 11a2 2 0 100-4 2 2 0 000 4zM9 7a4 4 0 100 8 4 4 0 000-8z"/>
                </svg>
                Apply to Volunteer
            </a>
        <?php endif; ?>
        <!-- Updated by Shuvo - START -->
        <?php if ($show_community_volunteer_apply): ?>
            <a href="community_volunteer_apply.php" class="<?php echo $current_page === 'community_volunteer_apply.php' ? 'active' : ''; ?>">
                <svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2">
                    <path d="M12 21s-7-4.35-7-10a4 4 0 0 1 7-2 4 4 0 0 1 7 2c0 5.65-7 10-7 10z"/>
                </svg>
                Apply for Community Volunteer
            </a>
        <?php endif; ?>
        <!-- Updated by Shuvo - END -->
        <?php if ($is_professional_user): ?>
            <a href="availability.php" class="<?php echo $current_page === 'availability.php' ? 'active' : ''; ?>">
                <svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2">
                    <rect x="3" y="4" width="18" height="18" rx="2" ry="2"/>
                    <path d="M16 2v4M8 2v4"/>
                    <path d="M3 10h18"/>
                </svg>
                Availability
            </a>
        <?php endif; ?>
        <a href="settings_unified.php" class="<?php echo in_array($current_page, ['settings_unified.php', 'settings.php', 'profile_settings.php']) ? 'active' : ''; ?>">
            <svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2">
                <circle cx="12" cy="12" r="3"/><path d="M12 1v6m0 6v6M4.22 4.22l4.24 4.24m5.08 0l4.24-4.24M1 12h6m6 0h6M4.22 19.78l4.24-4.24m5.08 0l4.24 4.24M19 12a7 7 0 11-14 0 7 7 0 0114 0z"/>
            </svg>
            Settings
        </a>
        <?php if (!$is_professional_user): ?>
            <a href="emergency.php" class="<?php echo $current_page === 'emergency.php' ? 'active' : ''; ?>">
                <svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2">
                    <path d="M12 2l7 4v6c0 5-3 9-7 10-4-1-7-5-7-10V6l7-4z"/>
                </svg>
                Emergency
            </a>
        <?php endif; ?>
        <a href="logout.php" onclick="return confirm('Are you sure you want to logout?');">
            <svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2">
                <path d="M19 12H5m7-7l-7 7 7 7"/>
            </svg>
            Logout
        </a>
        <?php endif; ?>
    </nav>

    <?php if ($__ss_sidebar_show_mood_calendar): ?>
        <?php
            $first_day_dow = (int) $__ss_sidebar_month_start->format('N'); // 1 (Mon) ... 7 (Sun)
            $days_in_month = (int) $__ss_sidebar_month_start->format('t');
            $today = (new DateTime('today'))->format('Y-m-d');
            $label = $__ss_sidebar_month_start->format('M Y');
        ?>
        <div class="sidebar-widget" aria-label="Mood calendar">
            <div class="widget-title">
                <span><?php echo htmlspecialchars($label); ?></span>
                <a href="mood_tracker.php">Open</a>
            </div>

            <div class="mood-mini">
                <?php for ($i = 1; $i < $first_day_dow; $i++): ?>
                    <div class="cell is-empty" aria-hidden="true"></div>
                <?php endfor; ?>

                <?php for ($d = 1; $d <= $days_in_month; $d++): ?>
                    <?php
                        $date_key = $__ss_sidebar_month_start->format('Y-m-') . str_pad((string)$d, 2, '0', STR_PAD_LEFT);
                        $emoji = $__ss_sidebar_mood_map[$date_key] ?? null;
                        $is_today = ($date_key === $today);
                    ?>
                    <div class="cell <?php echo $is_today ? 'is-today' : ''; ?>" title="<?php echo htmlspecialchars($date_key . ($emoji ? ' • ' . $emoji : '')); ?>">
                        <?php if ($emoji): ?>
                            <span aria-hidden="true" style="font-size:12px;line-height:1;"><?php echo htmlspecialchars($emoji); ?></span>
                        <?php endif; ?>
                    </div>
                <?php endfor; ?>
            </div>
        </div>
    <?php endif; ?>
</aside>

<script>
    // If the dashboard is rendered inside the forum overlay iframe,
    // force sidebar navigation to open as a full page (top window).
    (function () {
        if (window.self === window.top) return;

        document.querySelectorAll('.sidebar .nav-links a[href]').forEach(function (a) {
            a.setAttribute('target', '_top');
        });
    })();

    // Inject Kids Section / Return button into the top bar (marked area) across dashboard pages.
    (function () {
        function injectKidsModeButton() {
            if (!<?php echo $__ss_allow_kids_entry ? 'true' : 'false'; ?>) return true;
            // Avoid duplicates if multiple includes exist.
            if (document.getElementById('ss-kids-mode-btn')) return true;

            var host = document.querySelector('.top-bar-right');

            // Some pages render the sidebar before the top bar; wait until it's present.
            if (!host) {
                var topBar = document.querySelector('.top-bar');
                if (!topBar) return false;
                host = document.createElement('div');
                host.className = 'top-bar-right';
                topBar.appendChild(host);
            }

            var a = document.createElement('a');
            a.id = 'ss-kids-mode-btn';
            a.href = <?php echo json_encode($__ss_is_kids_mode ? 'kids_exit.php' : 'kids_enter.php'); ?>;
            a.textContent = <?php echo json_encode($__ss_is_kids_mode ? 'Return' : 'Kids Section'); ?>;
            a.className = 'top-bar-btn';
            a.style.marginRight = '10px';

            // If inside an iframe (forum overlay), always navigate the top window.
            if (window.self !== window.top) {
                a.setAttribute('target', '_top');
            }

            a.addEventListener('click', function (e) {
                if (<?php echo $__ss_is_kids_mode ? 'true' : 'false'; ?>) {
                    if (!confirm('Return to the normal dashboard?')) {
                        e.preventDefault();
                    }
                }
            });

            // Insert before notifications link if present.
            host.insertBefore(a, host.firstChild);
            return true;
        }

        // Try now, then after DOM is ready, then one last short retry.
        if (!injectKidsModeButton()) {
            document.addEventListener('DOMContentLoaded', function () {
                injectKidsModeButton();
                setTimeout(injectKidsModeButton, 50);
            });
        }
    })();

    // Real-time presence ping (keeps "Active Users" accurate in admin dashboard)
    (function () {
        var pingUrl = <?php echo json_encode(SITE_URL . 'dashboard/activity_ping.php'); ?>;
        if (!pingUrl) return;

        var lastPingAt = 0;
        function getPath() {
            try {
                return window.location.pathname + window.location.search;
            } catch (e) {
                return '';
            }
        }

        function ping() {
            var now = Date.now();
            if (now - lastPingAt < 8000) return;
            lastPingAt = now;

            var payload = JSON.stringify({ path: getPath() });
            try {
                fetch(pingUrl, {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    credentials: 'same-origin',
                    body: payload,
                    keepalive: true
                }).catch(function () {});
            } catch (e) {
                // ignore
            }
        }

        // Initial ping + keepalive interval
        ping();
        setInterval(ping, 25000);
        document.addEventListener('visibilitychange', function () {
            if (!document.hidden) ping();
        });

        // Best-effort leave ping
        window.addEventListener('beforeunload', function () {
            try {
                if (navigator.sendBeacon) {
                    navigator.sendBeacon(pingUrl, JSON.stringify({ path: getPath() }));
                }
            } catch (e) {}
        });
    })();
</script>

<?php
// updated by shuvo (end)
