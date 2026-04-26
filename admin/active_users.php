<?php
// updated by shuvo (start)

require_once '../config/config.php';
require_admin();
check_session_timeout();

$page_title = 'Active Users';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Active Users | Admin</title>
    <link rel="stylesheet" href="../assets/css/styles.css">
    <?php // updated by shuvo starts ?>
    <link rel="stylesheet" href="../assets/css/admin-ui.css">
    <?php // updated by shuvo ends ?>
    <style>
        /* updated by shuvo starts */
        body { margin: 0; }
        /* updated by shuvo ends */
        .page { max-width: 1100px; margin: 0 auto; }
        .card { background: var(--bg-card, #F8F9F7); border-radius: 20px; padding: 20px; box-shadow: var(--shadow-sm); }
        .topbar { display:flex; justify-content: space-between; align-items: center; gap: 12px; flex-wrap: wrap; margin-bottom: 14px; }
        .title { margin:0; color: var(--text-primary); }
        .muted { color: var(--text-secondary); }
        .btn-link { text-decoration:none; padding: 10px 14px; border-radius: 12px; border: 1px solid rgba(255, 255, 255, 0.2); background: rgba(255, 255, 255, 0.08); color: rgba(255, 255, 255, 0.9); font-weight: 800; display:inline-flex; align-items:center; gap: 8px; }
        .btn-link:hover { background: rgba(255, 255, 255, 0.15); }
        .pill { display:inline-flex; align-items:center; padding: 6px 10px; border-radius: 999px; font-weight: 900; font-size: 0.85rem; background: rgba(59,130,246,0.2); color: #60A5FA; }
        table { width:100%; border-collapse: collapse; }
        th, td { padding: 12px 10px; border-bottom: 1px solid rgba(255, 255, 255, 0.1); text-align:left; vertical-align: top; color: rgba(255, 255, 255, 0.9); }
        th { background: rgba(20, 25, 30, 0.95); font-weight: 900; font-size: 0.9rem; position: sticky; top: 0; color: rgba(255, 255, 255, 0.85); }
        tbody td { background: rgba(20, 25, 30, 0.5); }
        tbody tr:nth-child(even) td { background: rgba(20, 25, 30, 0.65); }
        tbody tr:hover td { background: rgba(37, 99, 235, 0.2); }
        .nowrap { white-space: nowrap; }
        .empty { padding: 14px 0; }
    </style>
</head>
<body class="ss-admin-body">
<?php
// updated by shuvo starts
require_once __DIR__ . '/includes/admin_ui.php';
ss_admin_ui_body_open((string)($page_title ?? 'Active Users'), [
    'adminName' => (string)($_SESSION['admin_name'] ?? ''),
]);
// updated by shuvo ends
?>
<div class="page">
    <div class="card">
        <div class="topbar">
            <div>
                <h1 class="title">Active Users</h1>
                <div class="muted">Live list of users active recently.</div>
            </div>
            <div style="display:flex; gap: 10px; flex-wrap: wrap; align-items:center;">
                <span class="pill">Now: <span id="ss-active-count">0</span></span>
                <a class="btn-link" href="dashboard.php">← Back to Dashboard</a>
            </div>
        </div>

        <div class="muted" id="ss-tracking-note" style="margin-bottom: 12px; display:none;"></div>

        <div style="overflow:auto;">
            <table>
                <thead>
                    <tr>
                        <th>User</th>
                        <th>Role</th>
                        <th class="nowrap">Last Activity</th>
                    </tr>
                </thead>
                <tbody id="ss-active-users">
                    <tr><td class="muted empty" colspan="3">Loading…</td></tr>
                </tbody>
            </table>
        </div>
    </div>
</div>

<script>
    (function () {
        var apiUrl = 'active_users_api.php';
        var countEl = document.getElementById('ss-active-count');
        var bodyEl = document.getElementById('ss-active-users');
        var noteEl = document.getElementById('ss-tracking-note');

        function escapeHtml(s) {
            return String(s == null ? '' : s)
                .replace(/&/g, '&amp;')
                .replace(/</g, '&lt;')
                .replace(/>/g, '&gt;')
                .replace(/"/g, '&quot;')
                .replace(/'/g, '&#039;');
        }

        function timeAgoFromMysql(mysqlTs) {
            if (!mysqlTs) return '';
            var d = new Date(String(mysqlTs).replace(' ', 'T'));
            if (isNaN(d.getTime())) return String(mysqlTs);
            var s = Math.max(0, Math.floor((Date.now() - d.getTime()) / 1000));
            if (s < 60) return s + 's ago';
            var m = Math.floor(s / 60);
            if (m < 60) return m + 'm ago';
            var h = Math.floor(m / 60);
            if (h < 24) return h + 'h ago';
            var days = Math.floor(h / 24);
            return days + 'd ago';
        }

        function render(users, tracked) {
            if (!bodyEl) return;

            if (!tracked) {
                if (noteEl) {
                    noteEl.style.display = 'block';
                    noteEl.textContent = 'Active user tracking is not enabled yet (missing user_presence table).';
                }
                bodyEl.innerHTML = '<tr><td class="muted empty" colspan="3">Tracking not enabled.</td></tr>';
                return;
            }

            if (noteEl) {
                noteEl.style.display = 'none';
                noteEl.textContent = '';
            }

            if (!users || users.length === 0) {
                bodyEl.innerHTML = '<tr><td class="muted empty" colspan="3">No active users right now.</td></tr>';
                return;
            }

            bodyEl.innerHTML = users.map(function (u) {
                var name = escapeHtml(u.name || 'Unknown');
                var role = escapeHtml(u.role || '');
                var last = escapeHtml(timeAgoFromMysql(u.last_activity));
                return '<tr>'
                    + '<td><div style="font-weight:900;">' + name + '</div><div class="muted">ID: ' + ((u.user_id|0)) + '</div></td>'
                    + '<td>' + role + '</td>'
                    + '<td class="nowrap">' + last + '</td>'
                    + '</tr>';
            }).join('');
        }

        function refresh() {
            fetch(apiUrl, { credentials: 'same-origin', cache: 'no-store' })
                .then(function (r) { return r.json(); })
                .then(function (data) {
                    if (!data || !data.ok) return;
                    if (countEl) countEl.textContent = String(data.count || 0);
                    render(data.users || [], !!data.tracked);
                })
                .catch(function () {
                    if (bodyEl) bodyEl.innerHTML = '<tr><td class="muted empty" colspan="3">Unable to load active users.</td></tr>';
                });
        }

        refresh();
        setInterval(refresh, 10000);
    })();
</script>
<?php
// updated by shuvo starts
ss_admin_ui_body_close();
// updated by shuvo ends
?>
</body>
</html>

<?php
// updated by shuvo (end)
