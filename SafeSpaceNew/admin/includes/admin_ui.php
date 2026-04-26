<?php
// updated by shuvo starts

declare(strict_types=1);

/**
 * UI-only admin layout helpers.
 * IMPORTANT: Do not add backend logic, DB queries, or change routes.
 */

function ss_admin_ui_nav_groups(): array {
    return [
        'Dashboard' => [
            ['key' => 'dashboard.php', 'label' => 'Dashboard', 'href' => 'dashboard.php', 'icon' => 'home'],
            ['key' => 'active_users.php', 'label' => 'Active Users', 'href' => 'active_users.php', 'icon' => 'pulse'],
        ],
        'User & Admin Management' => [
            ['key' => 'users.php', 'label' => 'Users', 'href' => 'users.php', 'icon' => 'users'],
            ['key' => 'admins.php', 'label' => 'Admin Accounts', 'href' => 'admins.php', 'icon' => 'shield'],
            ['key' => 'volunteer_applications.php', 'label' => 'Volunteer Applications', 'href' => 'volunteer_applications.php', 'icon' => 'hand'],
        ],
        'Community & Moderation' => [
            ['key' => 'community_requests.php', 'label' => 'Community Requests', 'href' => 'community_requests.php', 'icon' => 'community', 'badgeKey' => 'community_requests'],
            ['key' => 'community_volunteer_needs.php', 'label' => 'Volunteer Needs', 'href' => 'community_volunteer_needs.php', 'icon' => 'spark'],
        ],
        'Content Management' => [
            ['key' => 'forum_posts.php', 'label' => 'Forum Posts', 'href' => 'forum_posts.php', 'icon' => 'chat'],
            ['key' => 'blog_posts.php', 'label' => 'Blog Posts', 'href' => 'blog_posts.php', 'icon' => 'doc'],
        ],
        'Reports & Analytics' => [
            ['key' => 'reports.php', 'label' => 'Reports', 'href' => 'reports.php', 'icon' => 'flag', 'badgeKey' => 'reports'],
            ['key' => 'analytics.php', 'label' => 'Analytics', 'href' => 'analytics.php', 'icon' => 'chart'],
            ['key' => 'recent_activity.php', 'label' => 'Recent Activity', 'href' => 'recent_activity.php', 'icon' => 'pulse'],
        ],
        'Platform' => [
            ['key' => 'system_settings.php', 'label' => 'System Settings', 'href' => 'system_settings.php', 'icon' => 'wrench'],
        ],
        'Messaging & Announcements' => [
            ['key' => 'announcements.php', 'label' => 'Announcements', 'href' => 'announcements.php', 'icon' => 'megaphone'],
            ['key' => 'direct_messages.php', 'label' => 'Direct Messages', 'href' => 'direct_messages.php', 'icon' => 'mail'],
        ],
    ];
}

function ss_admin_ui_icon(string $name): string {
    $common = 'width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"';
    switch ($name) {
        case 'menu':
            return "<svg {$common}><path d=\"M4 6h16\"/><path d=\"M4 12h16\"/><path d=\"M4 18h16\"/></svg>";
        case 'home':
            return "<svg {$common}><path d=\"M3 11l9-8 9 8\"/><path d=\"M9 22V12h6v10\"/></svg>";
        case 'pulse':
            return "<svg {$common}><path d=\"M4 14h4l2-6 4 12 2-6h4\"/></svg>";
        case 'users':
            return "<svg {$common}><path d=\"M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2\"/><circle cx=\"9\" cy=\"7\" r=\"4\"/><path d=\"M23 21v-2a4 4 0 0 0-3-3.87\"/><path d=\"M16 3.13a4 4 0 0 1 0 7.75\"/></svg>";
        case 'shield':
            return "<svg {$common}><path d=\"M12 2l8 4v6c0 5-3.5 9.7-8 10-4.5-.3-8-5-8-10V6l8-4z\"/></svg>";
        case 'hand':
            return "<svg {$common}><path d=\"M7 11v-1a2 2 0 0 1 4 0v1\"/><path d=\"M11 11V9a2 2 0 0 1 4 0v2\"/><path d=\"M15 11V8a2 2 0 0 1 4 0v6a6 6 0 0 1-6 6H9a4 4 0 0 1-4-4v-5a2 2 0 0 1 2-2h0\"/></svg>";
        case 'community':
            return "<svg {$common}><path d=\"M16 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2\"/><circle cx=\"8.5\" cy=\"7\" r=\"4\"/><path d=\"M20 8v6\"/><path d=\"M23 11h-6\"/></svg>";
        case 'spark':
            return "<svg {$common}><path d=\"M12 2l1.5 5L19 9l-5.5 2  -1.5 5-1.5-5L5 9l5.5-2L12 2z\"/></svg>";
        case 'chat':
            return "<svg {$common}><path d=\"M21 15a4 4 0 0 1-4 4H7l-4 3V7a4 4 0 0 1 4-4h10a4 4 0 0 1 4 4z\"/></svg>";
        case 'doc':
            return "<svg {$common}><path d=\"M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z\"/><path d=\"M14 2v6h6\"/><path d=\"M16 13H8\"/><path d=\"M16 17H8\"/><path d=\"M10 9H8\"/></svg>";
        case 'flag':
            return "<svg {$common}><path d=\"M4 22V4\"/><path d=\"M4 4h13l-1 5 1 5H4\"/></svg>";
        case 'chart':
            return "<svg {$common}><path d=\"M3 3v18h18\"/><path d=\"M7 14l3-3 4 4 6-7\"/></svg>";
        case 'megaphone':
            return "<svg {$common}><path d=\"M3 11v2a2 2 0 0 0 2 2h2l5 5V6L7 11H5a2 2 0 0 0-2 2z\"/><path d=\"M16 8a5 5 0 0 1 0 8\"/><path d=\"M19 5a9 9 0 0 1 0 14\"/></svg>";
        case 'mail':
            return "<svg {$common}><path d=\"M4 4h16v16H4z\"/><path d=\"M4 6l8 7 8-7\"/></svg>";
        case 'wrench':
            return "<svg {$common}><path d=\"M14.7 6.3a5 5 0 0 0-6.4 6.4L3 18l3 3 5.3-5.3a5 5 0 0 0 6.4-6.4l-3 3-2-2 3-3z\"/></svg>";
        default:
            return "<svg {$common}><circle cx=\"12\" cy=\"12\" r=\"10\"/></svg>";
    }
}

// updated by shuvo starts
function ss_admin_ui__render_shell(string $pageTitle, array $opts, bool $withDocument): void {
    $active = basename((string)($_SERVER['PHP_SELF'] ?? ''));
    $badges = is_array($opts['badges'] ?? null) ? $opts['badges'] : [];
    $adminName = htmlspecialchars((string)($opts['adminName'] ?? ''));

    if ($withDocument) {
        header('Content-Type: text/html; charset=UTF-8');

        echo "<!DOCTYPE html>\n";
        echo "<html lang=\"en\">\n";
        echo "<head>\n";
        echo "  <meta charset=\"UTF-8\">\n";
        echo "  <meta name=\"viewport\" content=\"width=device-width, initial-scale=1.0\">\n";
        echo '  <title>' . htmlspecialchars($pageTitle) . " | Safe Space Admin</title>\n";
        echo "  <link rel=\"stylesheet\" href=\"../assets/css/styles.css\">\n";
        echo "  <link rel=\"stylesheet\" href=\"../assets/css/admin-ui.css\">\n";
        echo "</head>\n";
        echo "<body class=\"ss-admin-body\">\n";
    }

    echo "<div class=\"ss-admin\" data-nav=\"expanded\">\n";

    // Sidebar
    echo "  <aside class=\"ss-admin-sidebar\">\n";
    echo "    <a class=\"ss-admin-brand\" href=\"dashboard.php\" style=\"text-decoration:none;\">\n";
    echo "      <img class=\"ss-admin-logo\" src=\"../images/logo.png\" alt=\"Safe Space\">\n";
    echo "      <div class=\"ss-admin-brand-text\">\n";
    echo "        <div class=\"ss-admin-brand-title\">Safe Space</div>\n";
    echo "        <div class=\"ss-admin-brand-sub\">Admin Panel</div>\n";
    echo "      </div>\n";
    echo "    </a>\n";

    echo "    <nav class=\"ss-admin-nav\">\n";
    foreach (ss_admin_ui_nav_groups() as $groupName => $items) {
        echo '      <div class="ss-admin-nav-group">' . htmlspecialchars($groupName) . "</div>\n";
        echo "      <ul class=\"ss-admin-nav-list\">\n";
        foreach ($items as $it) {
            $key = (string)($it['key'] ?? '');
            $isActive = ($key !== '' && $key === $active);
            $href = (string)($it['href'] ?? '#');
            $label = (string)($it['label'] ?? '');
            $icon = ss_admin_ui_icon((string)($it['icon'] ?? ''));

            $badgeHtml = '';
            $badgeKey = (string)($it['badgeKey'] ?? '');
            if ($badgeKey !== '' && isset($badges[$badgeKey])) {
                $n = (int)$badges[$badgeKey];
                if ($n > 0) {
                    $badgeHtml = '<span class="ss-admin-badge">' . $n . '</span>';
                }
            }

            echo '        <li><a class="ss-admin-nav-item' . ($isActive ? ' is-active' : '') . '" href="' . htmlspecialchars($href) . '">' . $icon . '<span>' . htmlspecialchars($label) . '</span>' . $badgeHtml . "</a></li>\n";
        }
        echo "      </ul>\n";
    }
    echo "    </nav>\n";

    echo "    <div class=\"ss-admin-sidebar-footer\">\n";
    if ($adminName !== '') {
        echo '      <div class="ss-admin-sidebar-user">Signed in as <strong>' . $adminName . '</strong></div>' . "\n";
    }
    echo "      <a class=\"ss-admin-logout\" href=\"../dashboard/logout.php\">Logout</a>\n";
    echo "    </div>\n";
    echo "  </aside>\n";

    // Main
    echo "  <main class=\"ss-admin-main\">\n";
    echo "    <header class=\"ss-admin-topbar\">\n";
    echo "      <button type=\"button\" class=\"ss-admin-nav-toggle\" id=\"ssAdminNavToggle\" aria-label=\"Toggle navigation\">" . ss_admin_ui_icon('menu') . "</button>\n";
    echo "      <div class=\"ss-admin-topbar-title\">" . htmlspecialchars($pageTitle) . "</div>\n";
    echo "      <div class=\"ss-admin-topbar-actions\">\n";
    echo "        <a class=\"ss-admin-topbar-link\" href=\"dashboard.php\">Dashboard</a>\n";
    echo "      </div>\n";
    echo "    </header>\n";

    echo "    <div class=\"ss-admin-content\">\n";

    // UI-only script for nav collapse
    echo "    <script>\n";
    echo "      (function(){\n";
    echo "        var root = document.querySelector('.ss-admin');\n";
    echo "        var btn = document.getElementById('ssAdminNavToggle');\n";
    echo "        if(!root || !btn) return;\n";
    echo "        var key = 'ss_admin_nav';\n";
    echo "        try {\n";
    echo "          var saved = localStorage.getItem(key);\n";
    echo "          if(saved === 'collapsed') root.setAttribute('data-nav','collapsed');\n";
    echo "        } catch(e) {}\n";
    echo "        btn.addEventListener('click', function(){\n";
    echo "          var v = root.getAttribute('data-nav') === 'collapsed' ? 'expanded' : 'collapsed';\n";
    echo "          root.setAttribute('data-nav', v);\n";
    echo "          try { localStorage.setItem(key, v === 'collapsed' ? 'collapsed' : 'expanded'); } catch(e) {}\n";
    echo "        });\n";
    echo "      })();\n";
    echo "    </script>\n";
}

function ss_admin_ui_start(string $pageTitle = 'Admin', array $opts = []): void {
    ss_admin_ui__render_shell($pageTitle, $opts, true);
}

/**
 * Use inside pages that already output their own <!DOCTYPE>/<head>.
 * Call right after <body> to inject the shared sidebar/topbar wrapper.
 */
function ss_admin_ui_body_open(string $pageTitle = 'Admin', array $opts = []): void {
    ss_admin_ui__render_shell($pageTitle, $opts, false);
}

function ss_admin_ui_body_close(): void {
    echo "    </div>\n"; // content
    echo "  </main>\n"; // main
    echo "</div>\n"; // ss-admin
}
// updated by shuvo ends

function ss_admin_ui_end(): void {
    echo "    </div>\n"; // content
    echo "  </main>\n"; // main
    echo "</div>\n"; // ss-admin
    echo "</body>\n";
    echo "</html>\n";
}

// updated by shuvo ends
