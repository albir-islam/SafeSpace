<?php
require_once '../config/config.php';

if (!is_logged_in()) {
    redirect('../auth/login.php');
}

check_session_timeout();

if (!function_exists('is_professional') || !is_professional()) {
    set_flash_message('info', 'This page is only available to professional accounts.');
    redirect('index.php');
}

if (function_exists('ensure_professional_sessions_table')) {
    ensure_professional_sessions_table();
}
ensure_kids_tables();

$user_id = (int)(get_user_id() ?? 0);
$session_id = (int)($_GET['session_id'] ?? 0);

$db = Database::getInstance();
$conn = $db->getConnection();

$session = null;
if ($session_id > 0) {
    $stmt = $conn->prepare("SELECT session_id, professional_user_id, client_user_id, client_alias, child_id, is_kids_session, status,
            primary_concern, risk_level, preferred_session_type, preferred_duration_minutes, preferred_days, preferred_time_of_day, contact_preference,
            intake_problem, intake_goals, intake_symptoms, intake_context, client_notes, private_notes, risk_assessment, follow_up_required, created_at
        FROM professional_sessions
        WHERE session_id = ? AND professional_user_id = ? AND is_kids_session = 1
        LIMIT 1");
    if ($stmt) {
        $stmt->bind_param('ii', $session_id, $user_id);
        $stmt->execute();
        $session = $stmt->get_result()->fetch_assoc() ?: null;
        $stmt->close();
    }
}

if (!$session) {
    set_flash_message('error', 'Session not found.');
    redirect('professionals.php');
}

$child = null;
$child_id = (int)($session['child_id'] ?? 0);
$parent_user_id = (int)($session['client_user_id'] ?? 0);
if ($child_id > 0) {
    $c = $conn->prepare("SELECT c.child_id, c.child_name, c.child_age
        FROM kids_children c
        JOIN kids_accounts a ON a.kids_account_id = c.kids_account_id
        WHERE c.child_id = ? AND a.parent_user_id = ?");
    if ($c) {
        $c->bind_param('ii', $child_id, $parent_user_id);
        $c->execute();
        $child = $c->get_result()->fetch_assoc() ?: null;
        $c->close();
    }
}

// Build month calendar map for kid: day -> emoji (latest entry that day)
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

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Kids Client View | Safe Space</title>
    <link rel="stylesheet" href="../assets/css/styles.css">
    <link rel="stylesheet" href="includes/dashboard-layout.css">
    <link rel="stylesheet" href="includes/kids-ui.css">
    <style>
        .wrap { max-width: 1100px; margin: 0 auto; }
        .grid { display:grid; grid-template-columns: 1.2fr 0.8fr; gap: 14px; }
        .card { background: rgba(255,255,255,0.92); border: 1px solid rgba(12,27,51,0.10); border-radius: 18px; box-shadow: 0 18px 45px rgba(12,27,51,0.12); padding: 16px; }
        .title { margin:0; font-size: 16px; font-weight: 1000; }
        .meta { color: var(--text-secondary); margin-top: 6px; }
        .row { display:flex; gap: 10px; flex-wrap: wrap; align-items:center; margin-top: 10px; }

        .kv { display:grid; grid-template-columns: 180px 1fr; gap: 10px; margin-top: 10px; }
        .k { color: var(--text-secondary); font-weight: 900; }
        .v { color: var(--text-primary); }

        .cal-head { display:grid; grid-template-columns: repeat(7, 1fr); gap: 6px; font-weight: 900; color: rgba(12,27,51,0.62); font-size: 12px; margin-top: 8px; }
        .cal-grid { display:grid; grid-template-columns: repeat(7, 1fr); gap: 6px; margin-top: 8px; }
        .cal-cell { height: 44px; border-radius: 12px; border: 1px solid rgba(12,27,51,0.08); background: rgba(255,255,255,0.75); display:flex; align-items:center; justify-content:center; font-weight: 900; color: rgba(12,27,51,0.78); }
        .cal-cell.empty { opacity: 0.0; border-color: transparent; background: transparent; }
        .emoji { font-size: 20px; }

        @media (max-width: 980px){ .grid{ grid-template-columns: 1fr; } .kv{ grid-template-columns: 1fr; } }
    </style>
</head>
<body>
<div class="dashboard-wrapper">
    <?php include 'includes/sidebar.php'; ?>

    <main class="main-content">
        <div class="top-bar">
            <h2 style="margin:0; font-size:18px; color: var(--shell-text, rgba(255,255,255,0.92));">Kids Session Request</h2>
            <div class="top-bar-right"></div>
        </div>

        <div class="content-area">
            <div class="wrap">
                <div class="grid">
                    <div class="card">
                        <p class="title"><?php echo htmlspecialchars((string)($child['child_name'] ?? ($session['client_alias'] ?? 'Kid'))); ?> — Session Details</p>
                        <div class="meta">Status: <strong><?php echo htmlspecialchars((string)($session['status'] ?? 'requested')); ?></strong> • Risk: <?php echo htmlspecialchars((string)($session['risk_level'] ?? 'low')); ?></div>

                        <div class="row">
                            <a class="btn btn-secondary btn-small" style="text-decoration:none;" href="profile.php?user_id=<?php echo (int)$parent_user_id; ?>">View Parent Profile</a>
                            <a class="btn btn-secondary btn-small" style="text-decoration:none;" href="professionals.php">Back to Workspace</a>
                        </div>

                        <div class="kv">
                            <div class="k">Concern</div><div class="v"><?php echo htmlspecialchars((string)($session['primary_concern'] ?? '')); ?></div>
                            <div class="k">Preferred</div><div class="v"><?php echo htmlspecialchars((string)($session['preferred_session_type'] ?? 'video')); ?> • <?php echo (int)($session['preferred_duration_minutes'] ?? 45); ?> min</div>
                            <div class="k">Availability</div><div class="v"><?php echo htmlspecialchars((string)($session['preferred_days'] ?? '')); ?> <?php if (!empty($session['preferred_time_of_day'])): ?> • <?php echo htmlspecialchars((string)$session['preferred_time_of_day']); ?><?php endif; ?></div>
                            <div class="k">Contact</div><div class="v"><?php echo htmlspecialchars((string)($session['contact_preference'] ?? 'in_app')); ?></div>
                        </div>

                        <?php if (!empty($session['intake_problem'])): ?>
                            <div style="margin-top: 14px;">
                                <div class="k" style="margin-bottom: 6px;">What is happening?</div>
                                <div class="v" style="white-space: pre-wrap; line-height: 1.6;"><?php echo htmlspecialchars((string)$session['intake_problem']); ?></div>
                            </div>
                        <?php endif; ?>

                        <?php if (!empty($session['intake_goals'])): ?>
                            <div style="margin-top: 14px;">
                                <div class="k" style="margin-bottom: 6px;">Goals</div>
                                <div class="v" style="white-space: pre-wrap; line-height: 1.6;"><?php echo htmlspecialchars((string)$session['intake_goals']); ?></div>
                            </div>
                        <?php endif; ?>

                        <?php if (!empty($session['intake_symptoms'])): ?>
                            <div style="margin-top: 14px;">
                                <div class="k" style="margin-bottom: 6px;">Patterns / symptoms</div>
                                <div class="v" style="white-space: pre-wrap; line-height: 1.6;"><?php echo htmlspecialchars((string)$session['intake_symptoms']); ?></div>
                            </div>
                        <?php endif; ?>

                        <?php if (!empty($session['intake_context'])): ?>
                            <div style="margin-top: 14px;">
                                <div class="k" style="margin-bottom: 6px;">Context</div>
                                <div class="v" style="white-space: pre-wrap; line-height: 1.6;"><?php echo htmlspecialchars((string)$session['intake_context']); ?></div>
                            </div>
                        <?php endif; ?>

                        <?php if (!empty($session['client_notes'])): ?>
                            <div style="margin-top: 14px;">
                                <div class="k" style="margin-bottom: 6px;">Extra notes</div>
                                <div class="v" style="white-space: pre-wrap; line-height: 1.6;"><?php echo htmlspecialchars((string)$session['client_notes']); ?></div>
                            </div>
                        <?php endif; ?>

                        <div class="row" style="margin-top: 16px;">
                            <?php if (($session['status'] ?? 'requested') === 'requested'): ?>
                                <form method="POST" action="professionals.php" style="margin:0;">
                                    <input type="hidden" name="session_id" value="<?php echo (int)$session_id; ?>">
                                    <input type="hidden" name="session_action" value="accept">
                                    <button type="submit" class="btn btn-primary btn-small">Accept</button>
                                </form>
                                <form method="POST" action="professionals.php" style="margin:0;">
                                    <input type="hidden" name="session_id" value="<?php echo (int)$session_id; ?>">
                                    <input type="hidden" name="session_action" value="decline">
                                    <button type="submit" class="btn btn-secondary btn-small">Decline</button>
                                </form>
                            <?php endif; ?>
                        </div>

                        <form method="POST" action="professionals.php" style="margin-top: 14px;">
                            <input type="hidden" name="session_id" value="<?php echo (int)$session_id; ?>">
                            <input type="hidden" name="session_action" value="update_notes">
                            <div style="display:grid; grid-template-columns: 1fr 1fr; gap: 10px;">
                                <div>
                                    <label style="display:block; font-weight: 900; color: var(--text-secondary); margin-bottom: 6px;">Risk assessment</label>
                                    <?php $ra = (string)($session['risk_assessment'] ?? 'low'); ?>
                                    <select name="risk_assessment" class="form-input" style="width:100%;">
                                        <option value="low" <?php echo $ra==='low'?'selected':''; ?>>Low</option>
                                        <option value="medium" <?php echo $ra==='medium'?'selected':''; ?>>Medium</option>
                                        <option value="high" <?php echo $ra==='high'?'selected':''; ?>>High</option>
                                        <option value="critical" <?php echo $ra==='critical'?'selected':''; ?>>Critical</option>
                                    </select>
                                </div>
                                <div>
                                    <label style="display:block; font-weight: 900; color: var(--text-secondary); margin-bottom: 6px;">Schedule (optional)</label>
                                    <input type="datetime-local" name="scheduled_at" class="form-input" style="width:100%;" value="<?php echo !empty($session['scheduled_at']) ? date('Y-m-d\TH:i', strtotime((string)$session['scheduled_at'])) : ''; ?>">
                                </div>
                            </div>
                            <div style="margin-top: 10px;">
                                <label style="display:block; font-weight: 900; color: var(--text-secondary); margin-bottom: 6px;">Private notes</label>
                                <textarea name="private_notes" class="form-input" style="width:100%; min-height: 110px;"><?php echo htmlspecialchars((string)($session['private_notes'] ?? '')); ?></textarea>
                            </div>
                            <label style="display:flex; gap: 10px; align-items:center; margin-top: 10px; font-weight: 800;">
                                <input type="checkbox" name="follow_up_required" value="1" <?php echo ((int)($session['follow_up_required'] ?? 0) === 1) ? 'checked' : ''; ?>> Follow-up required
                            </label>
                            <button type="submit" class="btn btn-secondary btn-small" style="margin-top: 10px;">Save Notes</button>
                        </form>
                    </div>

                    <div class="card">
                        <p class="title">🗓️ Mood Calendar</p>
                        <div class="meta">This month • Latest mood each day</div>

                        <?php
                            $first_day_ts = strtotime(sprintf('%04d-%02d-01', $calendar_year, $calendar_month));
                            $days_in_month = (int)date('t', $first_day_ts);
                            $first_weekday = (int)date('N', $first_day_ts);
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
                                    echo '<div class="cal-cell">';
                                    if ($emoji !== '') {
                                        echo '<span class="emoji">' . htmlspecialchars($emoji) . '</span>';
                                    } else {
                                        echo (int)$day;
                                    }
                                    echo '</div>';
                                }
                            ?>
                        </div>

                        <?php if ($child): ?>
                            <div style="margin-top: 14px; color: var(--text-secondary); font-size: 12.5px; line-height: 1.5;">
                                Child: <strong><?php echo htmlspecialchars((string)$child['child_name']); ?></strong> • Age <?php echo (int)$child['child_age']; ?>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
    </main>
</div>
</body>
</html>
