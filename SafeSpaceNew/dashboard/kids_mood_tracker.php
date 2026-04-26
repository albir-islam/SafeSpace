<?php
require_once '../config/config.php';

ss_require_kids_mode();
ensure_kids_tables();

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

// Ensure active child is valid
$valid_child_ids = array_map(function ($c) { return (int)$c['child_id']; }, $children);
if (!in_array((int)$child_id, $valid_child_ids, true) && !empty($valid_child_ids)) {
    $child_id = (int)$valid_child_ids[0];
    $_SESSION['kids_child_id'] = $child_id;
}

$feelings = [
    ['key' => 'happy',   'label' => 'Happy',   'emoji' => '😊', 'tip' => 'Share 1 good thing that happened today.'],
    ['key' => 'okay',    'label' => 'Okay',    'emoji' => '🙂', 'tip' => 'Take 3 slow breaths. In… out…'],
    ['key' => 'sad',     'label' => 'Sad',     'emoji' => '😢', 'tip' => 'It’s okay to feel sad. Talk to a trusted grown-up.'],
    ['key' => 'angry',   'label' => 'Angry',   'emoji' => '😠', 'tip' => 'Try “turtle breath”: breathe in, tuck chin, breathe out.'],
    ['key' => 'worried', 'label' => 'Worried', 'emoji' => '😟', 'tip' => 'Name 3 things you can see, 2 you can touch, 1 you can hear.'],
];

$activities = [
    ['key' => 'breathing', 'label' => '3 deep breaths', 'emoji' => '🌬️'],
    ['key' => 'water', 'label' => 'Drink some water', 'emoji' => '💧'],
    ['key' => 'stretch', 'label' => 'Stretch your body', 'emoji' => '🤸'],
    ['key' => 'draw', 'label' => 'Draw your feeling', 'emoji' => '🎨'],
    ['key' => 'talk', 'label' => 'Talk to a grown-up', 'emoji' => '🗣️'],
    ['key' => 'music', 'label' => 'Listen to calm music', 'emoji' => '🎵'],
];

$flash = '';

// Month calendar: day -> mood emoji (latest entry that day).
$calendar_year = (int)date('Y');
$calendar_month = (int)date('n');
$month_start = date('Y-m-01 00:00:00');
$month_end = date('Y-m-d 00:00:00', strtotime(date('Y-m-01') . ' +1 month'));
$month_moods = [];

if ($child_id > 0) {
    $cal_stmt = $conn->prepare("
        SELECT t.d AS d, m.mood_emoji AS mood_emoji
        FROM (
            SELECT DATE(logged_at) AS d, MAX(logged_at) AS max_at
            FROM kids_mood_logs
            WHERE child_id = ? AND logged_at >= ? AND logged_at < ?
            GROUP BY DATE(logged_at)
        ) t
        JOIN kids_mood_logs m
          ON m.child_id = ? AND DATE(m.logged_at) = t.d AND m.logged_at = t.max_at
    ");
    if ($cal_stmt) {
        $cal_stmt->bind_param('issi', $child_id, $month_start, $month_end, $child_id);
        $cal_stmt->execute();
        $res = $cal_stmt->get_result();
        while ($row = $res->fetch_assoc()) {
            $d = (string)($row['d'] ?? '');
            if ($d !== '') {
                $day_num = (int)date('j', strtotime($d));
                $month_moods[$day_num] = (string)($row['mood_emoji'] ?? '');
            }
        }
        $cal_stmt->close();
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $selected_child_id = (int)($_POST['child_id'] ?? $child_id);
    if (in_array($selected_child_id, $valid_child_ids, true)) {
        $_SESSION['kids_child_id'] = $selected_child_id;
        $child_id = $selected_child_id;
    }

    $mood_key = (string)($_POST['mood_key'] ?? '');
    $mood_intensity = isset($_POST['mood_intensity']) ? (int)$_POST['mood_intensity'] : null;
    $energy_level = isset($_POST['energy_level']) ? (int)$_POST['energy_level'] : null;
    $activity_key = trim((string)($_POST['activity_key'] ?? ''));
    $notes = trim((string)($_POST['notes'] ?? ''));

    if ($mood_intensity !== null && ($mood_intensity < 1 || $mood_intensity > 5)) {
        $mood_intensity = null;
    }
    if ($energy_level !== null && ($energy_level < 1 || $energy_level > 5)) {
        $energy_level = null;
    }

    $activity_label = null;
    if ($activity_key !== '') {
        foreach ($activities as $a) {
            if ($a['key'] === $activity_key) {
                $activity_label = $a['label'];
                break;
            }
        }
        if ($activity_label === null) {
            $activity_key = '';
        }
    }

    $picked = null;
    foreach ($feelings as $f) {
        if ($f['key'] === $mood_key) { $picked = $f; break; }
    }

    if ($picked && $child_id > 0) {
        $stmt = $conn->prepare("INSERT INTO kids_mood_logs (child_id, mood_key, mood_label, mood_emoji, mood_intensity, energy_level, activity_key, activity_label, notes) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)");
        if ($stmt) {
            $mk = $picked['key'];
            $ml = $picked['label'];
            $me = $picked['emoji'];
            $ai = $activity_key !== '' ? $activity_key : null;
            $al = $activity_label;
            $stmt->bind_param('isssiisss', $child_id, $mk, $ml, $me, $mood_intensity, $energy_level, $ai, $al, $notes);
            $stmt->execute();
            $stmt->close();
            $flash = 'Saved! Tip: ' . $picked['tip'];
        }
    }
}

$recent = [];
if ($child_id > 0) {
    $r = $conn->prepare("SELECT mood_emoji, mood_label, mood_intensity, energy_level, activity_label, notes, logged_at FROM kids_mood_logs WHERE child_id = ? ORDER BY logged_at DESC LIMIT 10");
    if ($r) {
        $r->bind_param('i', $child_id);
        $r->execute();
        $recent = $r->get_result()->fetch_all(MYSQLI_ASSOC);
        $r->close();
    }
}

// Simple streak: consecutive days with at least one log.
$streak = 0;
$today_logged = false;
if ($child_id > 0) {
    $dates = [];
    $d = $conn->prepare("SELECT DATE(logged_at) AS d FROM kids_mood_logs WHERE child_id = ? GROUP BY DATE(logged_at) ORDER BY d DESC LIMIT 60");
    if ($d) {
        $d->bind_param('i', $child_id);
        $d->execute();
        $rows = $d->get_result()->fetch_all(MYSQLI_ASSOC);
        $d->close();
        foreach ($rows as $row) {
            if (!empty($row['d'])) {
                $dates[] = (string)$row['d'];
            }
        }
    }
    $today = date('Y-m-d');
    $today_logged = in_array($today, $dates, true);
    $prev = null;
    foreach ($dates as $dt) {
        if ($prev === null) {
            $streak = 1;
            $prev = $dt;
            continue;
        }
        $expected = date('Y-m-d', strtotime($prev . ' -1 day'));
        if ($dt === $expected) {
            $streak += 1;
            $prev = $dt;
        } else {
            break;
        }
    }
}

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Kids Mood Tracker | Safe Space</title>
    <link rel="stylesheet" href="../assets/css/styles.css">
    <link rel="stylesheet" href="includes/dashboard-layout.css">
    <link rel="stylesheet" href="includes/kids-ui.css">
    <style>
        .layout { display:grid; grid-template-columns: 1.25fr .75fr; gap: 14px; }
        .card { background: var(--bg-card, #FFFDF5); border: 1px solid var(--border-soft, rgba(96,108,56,0.20)); border-radius: 16px; padding: 16px; box-shadow: 0 10px 30px rgba(40,54,24,.04); }
        .feelings { display:grid; grid-template-columns: repeat(5, minmax(0,1fr)); gap: 10px; margin-top: 12px; }
        .feel { border: 1px solid var(--border-soft, rgba(96,108,56,0.20)); background: rgba(96,108,56,.08); border-radius: 14px; padding: 14px; cursor: pointer; display:flex; flex-direction:column; align-items:center; gap: 6px; }
        .feel.selected { background: rgba(96,108,56,.18); outline: 2px solid rgba(96,108,56,.45); }
        .feel:hover { background: rgba(96,108,56,.14); }
        .emoji { font-size: 30px; }
        textarea { width:100%; min-height: 90px; padding: 12px; border-radius: 12px; border: 1px solid var(--border-soft, rgba(96,108,56,0.20)); }
        select { width:100%; padding: 12px; border-radius: 12px; border: 1px solid var(--border-soft, rgba(96,108,56,0.20)); }
        .flash { background: rgba(96,108,56,.15); color: #283618; padding: 10px 12px; border: 1px solid rgba(96,108,56,.35); border-radius: 12px; margin: 12px 0; }
        .log { display:flex; gap: 10px; padding: 10px 0; border-top: 1px solid var(--border-soft, rgba(96,108,56,0.20)); }
        .log:first-child { border-top: none; }
        .row { display:flex; gap: 12px; flex-wrap: wrap; }
        .field { flex: 1; min-width: 220px; }
        .slider { width: 100%; }
        .activity-grid { display:grid; grid-template-columns: repeat(3, minmax(0,1fr)); gap: 10px; margin-top: 10px; }
        .act { border: 1px solid var(--border-soft, rgba(96,108,56,0.20)); background: rgba(96,108,56,.08); border-radius: 14px; padding: 12px; cursor: pointer; display:flex; align-items:center; gap: 10px; }
        .act.selected { background: rgba(96,108,56,.18); outline: 2px solid rgba(96,108,56,.45); }

        .mood-calendar { margin-bottom: 14px; }
        .cal-title { font-weight: 900; margin: 0 0 10px; display:flex; align-items:center; gap: 10px; }
        .cal-head { display:grid; grid-template-columns: repeat(7, minmax(0,1fr)); gap: 6px; margin-bottom: 6px; }
        .cal-head div { text-align:center; font-size: 12px; color: var(--text-secondary); font-weight: 900; }
        .cal-grid { display:grid; grid-template-columns: repeat(7, minmax(0,1fr)); gap: 6px; }
        .cal-cell { height: 42px; border-radius: 12px; border: 1px solid var(--border-soft, rgba(96,108,56,0.20)); background: rgba(96,108,56,.06); display:flex; align-items:center; justify-content:center; font-weight: 900; color: var(--text-primary); }
        .cal-cell.empty { background: transparent; border: 1px dashed rgba(96,108,56,.12); color: rgba(96,108,56,.35); font-weight: 700; }
        .cal-cell.today { outline: 2px solid rgba(96,108,56,.55); background: rgba(96,108,56,.12); }
        .cal-cell .emoji { font-size: 22px; }

        @media (max-width: 1100px) { .layout { grid-template-columns: 1fr; } }
        @media (max-width: 980px) { .feelings { grid-template-columns: 1fr 1fr; } .activity-grid { grid-template-columns: 1fr; } }
    </style>
</head>
<body class="kids-app-bg">
<div class="dashboard-wrapper">
    <?php include 'includes/sidebar.php'; ?>

    <main class="main-content">
        <div class="top-bar">
            <h2 style="margin:0; font-size: 18px; color: var(--shell-text, rgba(255,255,255,0.92));">Kids Mood Tracker</h2>
            <div class="top-bar-right"></div>
        </div>

        <div class="content-area">
            <div class="kids-page">
                <?php
                    $kids_intro_title = 'Mood Tracker';
                    $kids_intro_subtitle = 'Check in with your feelings. Every day is a fresh start.';
                    $kids_intro_badges = [
                        $today_logged ? '✅ Checked in today' : '🗓️ Check in today',
                        '🔥 Streak: ' . (int)$streak,
                        '💚 Tips included'
                    ];
                    include __DIR__ . '/includes/kids_intro.php';
                ?>

                <div class="layout">
                    <div class="card">
                        <h3 style="margin-top:0;">How do you feel right now?</h3>

                        <?php if ($flash): ?>
                            <div class="flash"><?php echo htmlspecialchars($flash); ?></div>
                        <?php endif; ?>

                        <form method="post" id="moodForm">
                            <label style="font-weight: 800; display:block; margin: 10px 0 6px;">Who is using Kids Section?</label>
                            <select name="child_id" required>
                                <?php foreach ($children as $c): ?>
                                    <option value="<?php echo (int)$c['child_id']; ?>" <?php echo ((int)$c['child_id'] === (int)$child_id) ? 'selected' : ''; ?>>
                                        <?php echo htmlspecialchars($c['child_name']); ?> (<?php echo (int)$c['child_age']; ?>)
                                    </option>
                                <?php endforeach; ?>
                            </select>

                            <input type="hidden" name="mood_key" id="moodKey" value="<?php echo htmlspecialchars((string)($_POST['mood_key'] ?? '')); ?>">
                            <input type="hidden" name="activity_key" id="activityKey" value="<?php echo htmlspecialchars((string)($_POST['activity_key'] ?? '')); ?>">

                            <div class="feelings" aria-label="Mood choices">
                                <?php foreach ($feelings as $f): ?>
                                    <?php $selected = ((string)($_POST['mood_key'] ?? '') === (string)$f['key']); ?>
                                    <button type="button" class="feel<?php echo $selected ? ' selected' : ''; ?>" data-key="<?php echo htmlspecialchars($f['key']); ?>">
                                        <div class="emoji"><?php echo htmlspecialchars($f['emoji']); ?></div>
                                        <div style="font-weight:900;"><?php echo htmlspecialchars($f['label']); ?></div>
                                    </button>
                                <?php endforeach; ?>
                            </div>

                            <div class="row" style="margin-top: 14px;">
                                <div class="field">
                                    <label style="font-weight:800; display:block; margin-bottom:6px;">How big is the feeling?</label>
                                    <input class="slider" type="range" min="1" max="5" name="mood_intensity" id="intensity" value="<?php echo htmlspecialchars((string)($_POST['mood_intensity'] ?? '3')); ?>">
                                    <div style="color: var(--text-secondary); font-size: 13px;">Level: <span id="intensityLabel">3</span> / 5</div>
                                </div>
                                <div class="field">
                                    <label style="font-weight:800; display:block; margin-bottom:6px;">Energy right now</label>
                                    <input class="slider" type="range" min="1" max="5" name="energy_level" id="energy" value="<?php echo htmlspecialchars((string)($_POST['energy_level'] ?? '3')); ?>">
                                    <div style="color: var(--text-secondary); font-size: 13px;">Level: <span id="energyLabel">3</span> / 5</div>
                                </div>
                            </div>

                            <label style="font-weight: 800; display:block; margin: 14px 0 6px;">Want to try something that helps? (optional)</label>
                            <div class="activity-grid" aria-label="Helpful activity choices">
                                <?php foreach ($activities as $a): ?>
                                    <?php $aselected = ((string)($_POST['activity_key'] ?? '') === (string)$a['key']); ?>
                                    <button type="button" class="act<?php echo $aselected ? ' selected' : ''; ?>" data-activity="<?php echo htmlspecialchars($a['key']); ?>">
                                        <span style="font-size: 20px;"><?php echo htmlspecialchars($a['emoji']); ?></span>
                                        <span style="font-weight:900;"><?php echo htmlspecialchars($a['label']); ?></span>
                                    </button>
                                <?php endforeach; ?>
                            </div>

                            <label style="font-weight: 800; display:block; margin: 14px 0 6px;">Want to say more? (optional)</label>
                            <textarea name="notes" placeholder="You can write a short note..."><?php echo htmlspecialchars($_POST['notes'] ?? ''); ?></textarea>

                            <button class="btn btn-primary" type="submit" style="margin-top: 12px;">Save Check-In</button>
                        </form>
                    </div>

                    <div class="card">
                        <div class="mood-calendar">
                            <h3 class="cal-title">🗓️ Mood Calendar</h3>
                            <?php
                                $first_day_ts = strtotime(sprintf('%04d-%02d-01', $calendar_year, $calendar_month));
                                $days_in_month = (int)date('t', $first_day_ts);
                                $first_weekday = (int)date('N', $first_day_ts);
                                $today_day = (int)date('j');
                                $today_month = (int)date('n');
                                $today_year = (int)date('Y');
                                $is_this_month = ($today_year === $calendar_year && $today_month === $calendar_month);
                                $weekdays = ['Mon','Tue','Wed','Thu','Fri','Sat','Sun'];
                            ?>
                            <div class="cal-head">
                                <?php foreach ($weekdays as $wd): ?><div><?php echo $wd; ?></div><?php endforeach; ?>
                            </div>
                            <div class="cal-grid" aria-label="Mood calendar">
                                <?php
                                    for ($i = 1; $i < $first_weekday; $i++) {
                                        echo '<div class="cal-cell empty" aria-hidden="true"></div>';
                                    }
                                    for ($day = 1; $day <= $days_in_month; $day++) {
                                        $emoji = $month_moods[$day] ?? '';
                                        $classes = 'cal-cell';
                                        if ($is_this_month && $day === $today_day) { $classes .= ' today'; }
                                        $label = sprintf('%04d-%02d-%02d', $calendar_year, $calendar_month, $day);
                                        echo '<div class="' . $classes . '" title="' . htmlspecialchars($label) . '">';
                                        if ($emoji !== '') {
                                            echo '<span class="emoji">' . htmlspecialchars($emoji) . '</span>';
                                        } else {
                                            echo (int)$day;
                                        }
                                        echo '</div>';
                                    }
                                ?>
                            </div>
                        </div>

                        <h3 style="margin-top:0;">Recent check-ins</h3>
                        <?php if (empty($recent)): ?>
                            <p style="color: var(--text-secondary); margin:0;">No mood logs yet.</p>
                        <?php else: ?>
                            <?php foreach ($recent as $r): ?>
                                <div class="log">
                                    <div style="font-size: 26px;"><?php echo htmlspecialchars($r['mood_emoji']); ?></div>
                                    <div>
                                        <div style="font-weight:900;">
                                            <?php echo htmlspecialchars($r['mood_label']); ?>
                                            <?php if (!empty($r['mood_intensity'])): ?>
                                                <span style="color: var(--text-secondary); font-weight:700;">(<?php echo (int)$r['mood_intensity']; ?>/5)</span>
                                            <?php endif; ?>
                                        </div>
                                        <div style="color: var(--text-secondary); font-size: 13px;">
                                            <?php echo htmlspecialchars(date('M j, Y g:i A', strtotime($r['logged_at']))); ?>
                                            <?php if (!empty($r['energy_level'])): ?> • Energy <?php echo (int)$r['energy_level']; ?>/5<?php endif; ?>
                                        </div>
                                        <?php if (!empty($r['activity_label'])): ?>
                                            <div style="margin-top: 4px; color: var(--text-secondary);">Tried: <?php echo htmlspecialchars($r['activity_label']); ?></div>
                                        <?php endif; ?>
                                        <?php if (!empty($r['notes'])): ?>
                                            <div style="margin-top: 6px;"><?php echo nl2br(htmlspecialchars($r['notes'])); ?></div>
                                        <?php endif; ?>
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
    var form = document.getElementById('moodForm');
    var moodKey = document.getElementById('moodKey');
    var activityKey = document.getElementById('activityKey');
    var intensity = document.getElementById('intensity');
    var energy = document.getElementById('energy');
    var intensityLabel = document.getElementById('intensityLabel');
    var energyLabel = document.getElementById('energyLabel');

    function setSelected(selector, el) {
        document.querySelectorAll(selector).forEach(function (b) { b.classList.remove('selected'); });
        if (el) el.classList.add('selected');
    }

    document.querySelectorAll('.feel[data-key]').forEach(function (btn) {
        btn.addEventListener('click', function () {
            moodKey.value = btn.getAttribute('data-key');
            setSelected('.feel[data-key]', btn);
        });
    });

    document.querySelectorAll('.act[data-activity]').forEach(function (btn) {
        btn.addEventListener('click', function () {
            activityKey.value = btn.getAttribute('data-activity');
            setSelected('.act[data-activity]', btn);
        });
    });

    function syncSliders() {
        if (intensityLabel) intensityLabel.textContent = String(intensity ? intensity.value : '');
        if (energyLabel) energyLabel.textContent = String(energy ? energy.value : '');
    }
    if (intensity) intensity.addEventListener('input', syncSliders);
    if (energy) energy.addEventListener('input', syncSliders);
    syncSliders();

    form.addEventListener('submit', function (e) {
        if (!moodKey.value) {
            e.preventDefault();
            alert('Please pick a feeling first.');
        }
    });
})();
</script>
</body>
</html>
