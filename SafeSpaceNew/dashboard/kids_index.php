<?php
require_once '../config/config.php';

ss_require_kids_mode();
ensure_kids_tables();
seed_kids_demo_data_if_empty();

$db = Database::getInstance();
$conn = $db->getConnection();

$kids_account_id = ss_kids_account_id();
$child_id = ss_kids_active_child_id();

$kids = null;
$children = [];

$stmt = $conn->prepare("SELECT username FROM kids_accounts WHERE kids_account_id = ? LIMIT 1");
if ($stmt) {
    $stmt->bind_param('i', $kids_account_id);
    $stmt->execute();
    $kids = $stmt->get_result()->fetch_assoc();
    $stmt->close();
}

$cstmt = $conn->prepare("SELECT child_id, child_name, child_age FROM kids_children WHERE kids_account_id = ? ORDER BY child_id ASC");
if ($cstmt) {
    $cstmt->bind_param('i', $kids_account_id);
    $cstmt->execute();
    $children = $cstmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $cstmt->close();
}

$active_child = null;
foreach ($children as $c) {
    if ((int)$c['child_id'] === (int)$child_id) { $active_child = $c; break; }
}
if (!$active_child && !empty($children)) {
    $active_child = $children[0];
    $_SESSION['kids_child_id'] = (int)$active_child['child_id'];
}

// -------------------------
// Kids Dashboard Trackers
// - Fun Tracker (Yes/No per habit)
// -------------------------

$today = date('Y-m-d');

$habits = [
    ['key' => 'water_5', 'label' => 'Did you drink enough water today?', 'emoji' => '💧'],
    ['key' => 'veggies', 'label' => 'Did you eat some veggies today?', 'emoji' => '🥦'],
    ['key' => 'fruit', 'label' => 'Did you eat a fruit today?', 'emoji' => '🍎'],
    ['key' => 'played_game', 'label' => 'Did you play a kids game today?', 'emoji' => '🎮'],
    ['key' => 'outdoor', 'label' => 'Did you go outside / get fresh air?', 'emoji' => '🌤️'],
    ['key' => 'exercise', 'label' => 'Did you move your body a little?', 'emoji' => '🏃'],
    ['key' => 'reading', 'label' => 'Did you read for 10 minutes?', 'emoji' => '📖'],
    ['key' => 'kindness', 'label' => 'Did you do something kind?', 'emoji' => '🤝'],
    ['key' => 'brush_teeth', 'label' => 'Did you brush your teeth?', 'emoji' => '🪥'],
    ['key' => 'sleep_early', 'label' => 'Will you sleep on time tonight?', 'emoji' => '🛌'],
    ['key' => 'breathing', 'label' => 'Did you do 3 deep breaths today?', 'emoji' => '🌬️'],
    ['key' => 'drawing', 'label' => 'Did you draw or color something?', 'emoji' => '🎨'],
];

$fun_flash = '';
$fun_feedback = '';
$fun_state = [];
$fun_done_count = 0;

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $active_child) {
    // Fun Tracker
    if (isset($_POST['save_fun_tracker'])) {
        $posted = $_POST['habit'] ?? [];
        if (!is_array($posted)) $posted = [];

        $stmt = $conn->prepare(
            "INSERT INTO kids_habit_logs (child_id, habit_key, habit_label, habit_emoji, completed, log_date)\n             VALUES (?, ?, ?, ?, ?, ?)\n             ON DUPLICATE KEY UPDATE completed = VALUES(completed), habit_label = VALUES(habit_label), habit_emoji = VALUES(habit_emoji)"
        );
        if ($stmt) {
            $cid = (int)$active_child['child_id'];
            foreach ($habits as $h) {
                $key = (string)$h['key'];
                $label = (string)$h['label'];
                $emoji = (string)$h['emoji'];
                $val = isset($posted[$key]) ? (string)$posted[$key] : '0';
                $completed = ($val === '1') ? 1 : 0;
                $stmt->bind_param('isssis', $cid, $key, $label, $emoji, $completed, $today);
                @$stmt->execute();
            }
            $stmt->close();
        }

        $fun_flash = 'Saved your Fun Tracker for today!';
    }
}

// Load today's state for Fun Tracker
if ($active_child) {
    $cid = (int)$active_child['child_id'];
    $s = $conn->prepare('SELECT habit_key, completed FROM kids_habit_logs WHERE child_id = ? AND log_date = ?');
    if ($s) {
        $s->bind_param('is', $cid, $today);
        $s->execute();
        $rows = $s->get_result()->fetch_all(MYSQLI_ASSOC);
        $s->close();
        foreach ($rows as $r) {
            $fun_state[(string)$r['habit_key']] = ((int)$r['completed'] === 1);
        }
    }
    foreach ($habits as $h) {
        if (!empty($fun_state[$h['key']])) $fun_done_count++;
    }
}

// Constructive feedback for Fun Tracker (after save or if already filled)
if ($active_child) {
    $ratio = count($habits) > 0 ? ($fun_done_count / count($habits)) : 0;
    $tips = [];
    if (empty($fun_state['water_5'])) $tips[] = 'Try drinking some water.';
    if (empty($fun_state['fruit']) && empty($fun_state['veggies'])) $tips[] = 'Add a fruit or veggie if you can.';
    if (empty($fun_state['outdoor'])) $tips[] = 'A little fresh air can help.';
    if (empty($fun_state['breathing'])) $tips[] = 'Do 3 deep breaths when you feel big feelings.';

    if ($ratio >= 0.75) {
        $fun_feedback = 'Awesome job today! Keep going — small wins add up.';
    } elseif ($ratio >= 0.4) {
        $fun_feedback = 'Nice effort! Tomorrow, try one more small habit.';
    } else {
        $fun_feedback = 'That’s okay. Let’s pick 1 small win for today.';
    }
    if (!empty($tips)) {
        $fun_feedback .= ' ' . implode(' ', array_slice($tips, 0, 2));
    }
}

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Kids Dashboard | Safe Space</title>
    <link rel="stylesheet" href="../assets/css/styles.css">
    <link rel="stylesheet" href="includes/dashboard-layout.css">
    <link rel="stylesheet" href="includes/kids-ui.css">
    <style>
        .grid { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 14px; margin-top: 14px; }
        .card { background: var(--bg-card, #FFFDF5); border: 1px solid var(--border-soft, rgba(96,108,56,0.20)); border-radius: 16px; padding: 16px; box-shadow: 0 10px 30px rgba(40,54,24,.04); }
        .muted { color: var(--text-secondary); margin: 6px 0 0; }
        .pill { display:inline-flex; align-items:center; gap:8px; padding: 8px 12px; border-radius: 999px; background: rgba(96,108,56,.25); border: 1px solid var(--border-soft, rgba(96,108,56,0.20)); }
        .trackers { display:grid; grid-template-columns: 1fr; gap: 14px; margin-top: 14px; }
        .yn-row { display:flex; align-items:center; justify-content:space-between; gap: 10px; padding: 10px 12px; border: 1px solid var(--border-soft, rgba(96,108,56,0.20)); border-radius: 14px; background: rgba(96,108,56,.08); }
        .yn-left { display:flex; align-items:center; gap: 10px; }
        .yn-emoji { font-size: 18px; }
        .yn-q { font-weight: 900; }
        .yn-buttons { display:flex; gap: 8px; flex-wrap: wrap; }
        .yn-btn { border: 1px solid var(--border-soft, rgba(96,108,56,0.20)); background: var(--bg-card, #FFFDF5); border-radius: 999px; padding: 8px 12px; cursor:pointer; font-weight: 900; }
        .yn-btn.active { background: rgba(96,108,56,.22); outline: 2px solid rgba(96,108,56,.35); }
        .flash { background: rgba(96,108,56,.15); color: #283618; padding: 10px 12px; border: 1px solid rgba(96,108,56,.35); border-radius: 12px; margin: 10px 0; font-weight: 800; }
        .hint { margin-top: 8px; color: var(--text-secondary); }
        @media (max-width: 1024px){ .grid{ grid-template-columns: 1fr; } }
    </style>
</head>
<body class="kids-app-bg">
<div class="dashboard-wrapper">
    <?php include 'includes/sidebar.php'; ?>

    <main class="main-content">
        <div class="top-bar">
            <h2 style="margin:0; font-size:18px; color: var(--shell-text, rgba(255,255,255,0.92));">Kids Dashboard</h2>
            <div class="top-bar-right"></div>
        </div>

        <div class="content-area">
            <div class="kids-page">
                <?php
                    $kids_intro_title = 'Kids Dashboard';
                    $kids_intro_subtitle = 'Track small wins, play games, and log your mood.';
                    $kids_intro_badges = ['✅ Fun Tracker habits', '😊 Mood Tracker', '🎮 Games & levels'];
                    include __DIR__ . '/includes/kids_intro.php';
                ?>

                <?php if ($active_child): ?>
                    <div class="card">
                        <h3 style="margin-top:0;">Active Child</h3>
                        <p class="muted" style="margin: 6px 0 0;">Current: <strong><?php echo htmlspecialchars($active_child['child_name']); ?></strong> (<?php echo (int)$active_child['child_age']; ?>)</p>
                        <a class="btn btn-secondary" href="kids_profile.php" style="display:inline-flex; margin-top: 10px;">Switch Child</a>
                    </div>

                    <div class="trackers">
                        <div class="card" id="fun-tracker">
                            <h3 style="margin:0;">✅ Fun Tracker (Yes / No)</h3>
                            <p class="muted">Answer the questions — then Save.</p>

                            <?php if ($fun_flash): ?>
                                <div class="flash"><?php echo htmlspecialchars($fun_flash . ' ' . $fun_feedback); ?></div>
                            <?php elseif ($fun_feedback !== ''): ?>
                                <div class="hint"><?php echo htmlspecialchars($fun_feedback); ?></div>
                            <?php endif; ?>

                            <form method="post" id="funTrackerForm" style="margin-top: 10px;">
                                <input type="hidden" name="save_fun_tracker" value="1">

                                <?php foreach ($habits as $h): ?>
                                    <?php
                                        $key = (string)$h['key'];
                                        $val = !empty($fun_state[$key]) ? '1' : '0';
                                    ?>
                                    <div class="yn-row" data-habit-row>
                                        <div class="yn-left">
                                            <span class="yn-emoji"><?php echo htmlspecialchars((string)$h['emoji']); ?></span>
                                            <span class="yn-q"><?php echo htmlspecialchars((string)$h['label']); ?></span>
                                        </div>
                                        <div class="yn-buttons">
                                            <button type="button" class="yn-btn" data-habit-yn="1">Yes</button>
                                            <button type="button" class="yn-btn" data-habit-yn="0">No</button>
                                        </div>
                                        <input type="hidden" name="habit[<?php echo htmlspecialchars($key); ?>]" value="<?php echo htmlspecialchars($val); ?>">
                                    </div>
                                <?php endforeach; ?>

                                <button class="btn btn-primary" type="submit" style="margin-top: 10px;">Save</button>
                                <div class="hint">Today: <?php echo (int)$fun_done_count; ?>/<?php echo (int)count($habits); ?> “Yes” answers</div>
                            </form>
                        </div>
                    </div>
                <?php else: ?>
                    <div class="card" style="margin-top: 14px;">
                        <h3 style="margin:0;">Create a Child Profile</h3>
                        <p class="muted">Kids trackers need a child profile first.</p>
                        <a class="btn btn-primary" href="kids_profile.php" style="display:inline-flex; margin-top: 10px;">Open Profile</a>
                    </div>
                <?php endif; ?>

                <div class="grid">
                    <div class="card">
                        <h3 style="margin:0;">😊 Mood Tracker</h3>
                        <p class="muted">Pick a feeling and learn calm skills.</p>
                        <a class="btn btn-primary" href="kids_mood_tracker.php" style="display:inline-flex; margin-top: 10px;">Open</a>
                    </div>
                    <div class="card">
                        <h3 style="margin:0;">🎮 Games</h3>
                        <p class="muted">Play fun games and unlock new levels.</p>
                        <a class="btn btn-primary" href="kids_games.php" style="display:inline-flex; margin-top: 10px;">Open</a>
                    </div>
                    <div class="card">
                        <h3 style="margin:0;">📚 Kids Blogs</h3>
                        <p class="muted">Kid-friendly tips and stories.</p>
                        <a class="btn btn-primary" href="kids_blogs.php" style="display:inline-flex; margin-top: 10px;">Open</a>
                    </div>
                </div>
            </div>
        </div>
    </main>
</div>

<script>
(function () {
    function setActive(row, value) {
        row.querySelectorAll('.yn-btn[data-habit-yn]').forEach(function (b) {
            var v = b.getAttribute('data-habit-yn');
            b.classList.toggle('active', String(v) === String(value));
        });
    }

    var funForm = document.getElementById('funTrackerForm');
    if (funForm) {
        funForm.querySelectorAll('[data-habit-row]').forEach(function (row) {
            var hidden = row.querySelector('input[type="hidden"]');
            var init = hidden ? hidden.value : '0';
            setActive(row, init);
            row.querySelectorAll('.yn-btn[data-habit-yn]').forEach(function (btn) {
                btn.addEventListener('click', function () {
                    var val = btn.getAttribute('data-habit-yn');
                    if (hidden) hidden.value = val;
                    setActive(row, val);
                });
            });
        });
    }
})();
</script>
</body>
</html>
