<?php
require_once '../config/config.php';

ss_require_kids_mode();
ensure_kids_tables();

// Fun Tracker is now part of the Kids Dashboard.
redirect('kids_index.php#fun-tracker');

$db = Database::getInstance();
$conn = $db->getConnection();

$kids_account_id = ss_kids_account_id();
$child_id = ss_kids_active_child_id();

$children = [];
$cstmt = $conn->prepare("SELECT child_id, child_name, child_age FROM kids_children WHERE kids_account_id = ? ORDER BY child_id ASC");
if ($cstmt) {
    $cstmt->bind_param('i', $kids_account_id);
    $cstmt->execute();
    $children = $cstmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $cstmt->close();
}

$valid_child_ids = array_map(function ($c) { return (int)$c['child_id']; }, $children);
if (!in_array((int)$child_id, $valid_child_ids, true) && !empty($valid_child_ids)) {
    $child_id = (int)$valid_child_ids[0];
    $_SESSION['kids_child_id'] = $child_id;
}

$habits = [
    ['key' => 'water_5', 'label' => 'Drank 5 glasses of water', 'emoji' => '💧'],
    ['key' => 'veggies', 'label' => 'Ate some veggies', 'emoji' => '🥦'],
    ['key' => 'fruit', 'label' => 'Ate a fruit', 'emoji' => '🍎'],
    ['key' => 'played_game', 'label' => 'Played a kids game', 'emoji' => '🎮'],
    ['key' => 'outdoor', 'label' => 'Went outside / fresh air', 'emoji' => '🌤️'],
    ['key' => 'exercise', 'label' => 'Did a little exercise', 'emoji' => '🏃'],
    ['key' => 'reading', 'label' => 'Read for 10 minutes', 'emoji' => '📖'],
    ['key' => 'kindness', 'label' => 'Did something kind', 'emoji' => '🤝'],
    ['key' => 'chores', 'label' => 'Helped with chores', 'emoji' => '🧹'],
    ['key' => 'brush_teeth', 'label' => 'Brushed teeth', 'emoji' => '🪥'],
    ['key' => 'sleep_early', 'label' => 'Slept on time', 'emoji' => '🛌'],
    ['key' => 'breathing', 'label' => 'Did 3 deep breaths', 'emoji' => '🌬️'],
    ['key' => 'stretch', 'label' => 'Stretched body', 'emoji' => '🤸'],
    ['key' => 'music', 'label' => 'Listened to calm music', 'emoji' => '🎵'],
    ['key' => 'drawing', 'label' => 'Drew / colored something', 'emoji' => '🎨'],
];

$flash = '';

$today = date('Y-m-d');
$log_date = (string)($_POST['log_date'] ?? ($_GET['date'] ?? $today));
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $log_date)) {
    $log_date = $today;
}
// don't allow future dates
if ($log_date > $today) {
    $log_date = $today;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $selected_child_id = (int)($_POST['child_id'] ?? $child_id);
    if (in_array($selected_child_id, $valid_child_ids, true)) {
        $_SESSION['kids_child_id'] = $selected_child_id;
        $child_id = $selected_child_id;
    }

    $posted = $_POST['habit'] ?? [];
    if (!is_array($posted)) {
        $posted = [];
    }

    if ($child_id > 0) {
        $stmt = $conn->prepare(
            "INSERT INTO kids_habit_logs (child_id, habit_key, habit_label, habit_emoji, completed, log_date)\n             VALUES (?, ?, ?, ?, ?, ?)\n             ON DUPLICATE KEY UPDATE completed = VALUES(completed), habit_label = VALUES(habit_label), habit_emoji = VALUES(habit_emoji)"
        );

        if ($stmt) {
            foreach ($habits as $h) {
                $key = (string)$h['key'];
                $label = (string)$h['label'];
                $emoji = (string)$h['emoji'];
                $completed = !empty($posted[$key]) ? 1 : 0;
                $stmt->bind_param('isssis', $child_id, $key, $label, $emoji, $completed, $log_date);
                @$stmt->execute();
            }
            $stmt->close();
            $flash = 'Saved your checklist for ' . date('M j, Y', strtotime($log_date)) . '!';
        }
    }
}

// Load existing state for the selected day
$state = [];
if ($child_id > 0) {
    $s = $conn->prepare("SELECT habit_key, completed FROM kids_habit_logs WHERE child_id = ? AND log_date = ?");
    if ($s) {
        $s->bind_param('is', $child_id, $log_date);
        $s->execute();
        $rows = $s->get_result()->fetch_all(MYSQLI_ASSOC);
        $s->close();
        foreach ($rows as $r) {
            $state[(string)$r['habit_key']] = (int)$r['completed'] === 1;
        }
    }
}

$done_count = 0;
foreach ($habits as $h) {
    if (!empty($state[$h['key']])) $done_count++;
}

// Recent summary (last 7 days)
$recent_days = [];
if ($child_id > 0) {
    $q = $conn->prepare(
        "SELECT log_date, SUM(completed) AS done\n         FROM kids_habit_logs\n         WHERE child_id = ?\n         GROUP BY log_date\n         ORDER BY log_date DESC\n         LIMIT 7"
    );
    if ($q) {
        $q->bind_param('i', $child_id);
        $q->execute();
        $recent_days = $q->get_result()->fetch_all(MYSQLI_ASSOC);
        $q->close();
    }
}

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Kids Fun Tracker | Safe Space</title>
    <link rel="stylesheet" href="../assets/css/styles.css">
    <link rel="stylesheet" href="includes/dashboard-layout.css">
    <link rel="stylesheet" href="includes/kids-ui.css">
    <style>
        .layout { display:grid; grid-template-columns: 1.25fr .75fr; gap: 14px; }
        .card { background: #FFFDF5; border: 1px solid var(--border-soft, rgba(96,108,56,0.20)); border-radius: 16px; padding: 16px; box-shadow: 0 10px 30px rgba(40,54,24,.04); }
        .row { display:flex; gap: 12px; flex-wrap: wrap; }
        .field { flex: 1; min-width: 220px; }
        select, input[type="date"] { width:100%; padding: 12px; border-radius: 12px; border: 1px solid var(--border-soft, rgba(96,108,56,0.20)); }

        .habits { display:grid; grid-template-columns: repeat(2, minmax(0,1fr)); gap: 10px; margin-top: 12px; }
        .habit { border: 1px solid var(--border-soft, rgba(96,108,56,0.20)); background: rgba(96,108,56,.08); border-radius: 14px; padding: 12px; cursor:pointer; display:flex; align-items:center; gap: 10px; }
        .habit.selected { background: rgba(96,108,56,.18); outline: 2px solid rgba(96,108,56,.45); }
        .habit .emoji { font-size: 20px; }
        .habit .txt { font-weight: 900; }
        .flash { background: rgba(96,108,56,.15); color: #283618; padding: 10px 12px; border: 1px solid rgba(96,108,56,.35); border-radius: 12px; margin: 12px 0; }

        .day { display:flex; justify-content:space-between; gap: 12px; padding: 10px 0; border-top: 1px solid var(--border-soft, rgba(96,108,56,0.20)); }
        .day:first-child { border-top:none; }

        @media (max-width: 1100px) { .layout { grid-template-columns: 1fr; } }
        @media (max-width: 900px) { .habits { grid-template-columns: 1fr; } }
    </style>
</head>
<body class="kids-app-bg">
<div class="dashboard-wrapper">
    <?php include 'includes/sidebar.php'; ?>

    <main class="main-content">
        <div class="top-bar">
            <h2 style="margin:0; font-size: 18px; color: var(--shell-text, rgba(255,255,255,0.92));">Fun Tracker</h2>
            <div class="top-bar-right"></div>
        </div>

        <div class="content-area">
            <div class="kids-page">
                <?php
                    $kids_intro_title = 'Fun Tracker';
                    $kids_intro_subtitle = 'A simple daily checklist: healthy habits + fun activities.';
                    $kids_intro_badges = [
                        '✅ Today: ' . (int)$done_count . '/' . count($habits),
                        '📅 Pick a day',
                        '💚 Small wins matter'
                    ];
                    include __DIR__ . '/includes/kids_intro.php';
                ?>

                <div class="layout">
                    <div class="card">
                        <h3 style="margin-top:0;">Daily checklist</h3>

                        <?php if ($flash): ?>
                            <div class="flash"><?php echo htmlspecialchars($flash); ?></div>
                        <?php endif; ?>

                        <?php if (empty($children)): ?>
                            <p style="margin:0; color: var(--text-secondary);">No child profile found for this Kids account yet.</p>
                            <a class="btn btn-primary" href="kids_profile.php" style="display:inline-flex; margin-top: 10px;">Create a Child Profile</a>
                        <?php else: ?>
                        <form method="post" id="habitForm">
                            <div class="row">
                                <div class="field">
                                    <label style="font-weight:800; display:block; margin-bottom:6px;">Who is using Kids Section?</label>
                                    <select name="child_id" required>
                                        <?php foreach ($children as $c): ?>
                                            <option value="<?php echo (int)$c['child_id']; ?>" <?php echo ((int)$c['child_id'] === (int)$child_id) ? 'selected' : ''; ?>>
                                                <?php echo htmlspecialchars($c['child_name']); ?> (<?php echo (int)$c['child_age']; ?>)
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <div class="field">
                                    <label style="font-weight:800; display:block; margin-bottom:6px;">Day</label>
                                    <input type="date" name="log_date" value="<?php echo htmlspecialchars($log_date); ?>" max="<?php echo htmlspecialchars($today); ?>">
                                </div>
                            </div>

                            <div class="habits" aria-label="Habits">
                                <?php foreach ($habits as $h): ?>
                                    <?php $isOn = !empty($state[$h['key']]); ?>
                                    <button type="button" class="habit<?php echo $isOn ? ' selected' : ''; ?>" data-key="<?php echo htmlspecialchars($h['key']); ?>">
                                        <span class="emoji"><?php echo htmlspecialchars($h['emoji']); ?></span>
                                        <span class="txt"><?php echo htmlspecialchars($h['label']); ?></span>
                                    </button>
                                    <input type="hidden" name="habit[<?php echo htmlspecialchars($h['key']); ?>]" value="<?php echo $isOn ? '1' : '0'; ?>">
                                <?php endforeach; ?>
                            </div>

                            <button class="btn btn-primary" type="submit" style="margin-top: 12px;">Save</button>
                        </form>
                        <?php endif; ?>
                    </div>

                    <div class="card">
                        <h3 style="margin-top:0;">Last 7 days</h3>
                        <?php if (empty($recent_days)): ?>
                            <p style="margin:0; color: var(--text-secondary);">No tracker logs yet.</p>
                        <?php else: ?>
                            <?php foreach ($recent_days as $d): ?>
                                <div class="day">
                                    <div style="font-weight:900;">
                                        <?php echo htmlspecialchars(date('M j, Y', strtotime($d['log_date']))); ?>
                                    </div>
                                    <div style="color: var(--text-secondary); font-weight:800;">
                                        ✅ <?php echo (int)$d['done']; ?> / <?php echo (int)count($habits); ?>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
    </main>
</div>

<script>
(function () {
    var form = document.getElementById('habitForm');
    if (!form) return;

    var buttons = form.querySelectorAll('.habit[data-key]');
    buttons.forEach(function (btn) {
        btn.addEventListener('click', function () {
            var hidden = btn.nextElementSibling;
            if (!hidden || hidden.tagName !== 'INPUT' || hidden.type !== 'hidden') return;
            var selected = btn.classList.toggle('selected');
            hidden.value = selected ? '1' : '0';
        });
    });
})();
</script>
</body>
</html>
