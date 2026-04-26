<?php
/**
 * Safe Space - Mood Tracker Module
 * Allows users to track their daily mood and view mood history
 */

require_once '../config/config.php';
require_once __DIR__ . '/rewards_lib.php';

// Check if user is logged in
if (!is_logged_in()) {
    redirect('../auth/login.php');
}

check_session_timeout();

// Professionals do not use self-help modules
if (function_exists('is_professional') && is_professional()) {
    set_flash_message('info', 'Mood Tracker is disabled for professional accounts.');
    redirect('index.php');
}

$user_id = get_user_id();
$db = Database::getInstance();
$conn = $db->getConnection();

// Ensure rewards schema/profile row exists for points & tier display.
if (function_exists('ss_rewards_ensure_schema')) {
    ss_rewards_ensure_schema();
}

// Build a month calendar map: day -> mood emoji (latest entry that day).
$calendar_year = (int)date('Y');
$calendar_month = (int)date('n');
$month_start = date('Y-m-01 00:00:00');
$month_end = date('Y-m-d 00:00:00', strtotime(date('Y-m-01') . ' +1 month'));
$month_moods = [];

$cal_stmt = $conn->prepare("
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
if ($cal_stmt) {
    $cal_stmt->bind_param('issi', $user_id, $month_start, $month_end, $user_id);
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

// Get current user info
// Start of updated code:
$user_stmt = $conn->prepare("SELECT full_name, username, user_type FROM users WHERE user_id = ?");
// End of updated code.
$user_stmt->bind_param("i", $user_id);
$user_stmt->execute();
$user_result = $user_stmt->get_result();
$user = $user_result->fetch_assoc();
$user_stmt->close();

// Handle mood submission
$mood_saved = false;
$mood_points_awarded = false;
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_mood'])) {
    $mood_level = (int)$_POST['mood_level'] ?? 5;
    $energy_level = (int)$_POST['energy_level'] ?? 3;
    $stress_level = (int)$_POST['stress_level'] ?? 5;
    $notes = sanitize_input($_POST['mood_notes'] ?? '');
    $activities = isset($_POST['activities']) ? json_encode($_POST['activities']) : null;
    $medication_taken = isset($_POST['medication_taken']) ? 1 : 0;
    
    // Mood emoji mapping
    $mood_emojis = [
        1 => '😭', 2 => '😢', 3 => '😟', 4 => '😕', 5 => '😐',
        6 => '🙂', 7 => '😊', 8 => '😄', 9 => '😃', 10 => '😍'
    ];
    
    $mood_labels = [
        1 => 'Very Bad', 2 => 'Bad', 3 => 'Poor', 4 => 'Below Average',
        5 => 'Okay', 6 => 'Good', 7 => 'Very Good', 8 => 'Great',
        9 => 'Excellent', 10 => 'Perfect'
    ];
    
    $mood_emoji = $mood_emojis[$mood_level] ?? '😐';
    $mood_label = $mood_labels[$mood_level] ?? 'Okay';
    
    $insert_stmt = $conn->prepare("
        INSERT INTO mood_logs (user_id, mood_level, mood_emoji, mood_label, notes, activities, energy_level, stress_level, medication_taken)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
    ");
    
    $insert_stmt->bind_param(
        "iissssiii",
        $user_id, $mood_level, $mood_emoji, $mood_label, $notes, $activities, $energy_level, $stress_level, $medication_taken
    );
    
    if ($insert_stmt->execute()) {
        $mood_saved = true;
        // Award reward points for mood tracking (once per day only).
        if (function_exists('ss_rewards_grant_action_once_per_day')) {
            $award_result = ss_rewards_grant_action_once_per_day((int)$user_id, 'mood_tracker_entry', 5, [
                'module' => 'mood_tracker',
                'mood_level' => (int)$mood_level,
            ]);
            $mood_points_awarded = (bool)($award_result['success'] ?? false) && !(bool)($award_result['already_granted'] ?? false);
        } elseif (function_exists('ss_rewards_apply_points')) {
            $award_result = ss_rewards_apply_points((int)$user_id, 'mood_tracker_entry', 5, [
                'module' => 'mood_tracker',
                'mood_level' => (int)$mood_level,
            ]);
            $mood_points_awarded = (bool)($award_result['success'] ?? false);
        }
    }
    $insert_stmt->close();
}

// Get mood history for current week
$week_ago = date('Y-m-d H:i:s', strtotime('-7 days'));
$mood_history_stmt = $conn->prepare("
    SELECT mood_id, mood_level, mood_emoji, mood_label, notes, energy_level, stress_level, logged_at
    FROM mood_logs
    WHERE user_id = ? AND logged_at >= ?
    ORDER BY logged_at DESC
    LIMIT 50
");
$mood_history_stmt->bind_param("is", $user_id, $week_ago);
$mood_history_stmt->execute();
$mood_history_result = $mood_history_stmt->get_result();
$mood_history = [];
while ($row = $mood_history_result->fetch_assoc()) {
    $mood_history[] = $row;
}
$mood_history_stmt->close();

// Get mood statistics
$today = date('Y-m-d');
$stats_stmt = $conn->prepare("
    SELECT 
        AVG(mood_level) as avg_mood,
        MAX(mood_level) as best_mood,
        MIN(mood_level) as worst_mood,
        COUNT(*) as mood_entries,
        AVG(energy_level) as avg_energy,
        AVG(stress_level) as avg_stress
    FROM mood_logs
    WHERE user_id = ? AND DATE(logged_at) = ?
");
$stats_stmt->bind_param("is", $user_id, $today);
$stats_stmt->execute();
$stats_result = $stats_stmt->get_result();
$today_stats = $stats_result->fetch_assoc();
$stats_stmt->close();

// Get mood distribution for chart
$chart_stmt = $conn->prepare("
    SELECT DATE(logged_at) as mood_date, AVG(mood_level) as avg_mood
    FROM mood_logs
    WHERE user_id = ? AND logged_at >= ? - INTERVAL 6 DAY
    GROUP BY DATE(logged_at)
    ORDER BY mood_date ASC
");
$chart_stmt->bind_param("is", $user_id, $week_ago);
$chart_stmt->execute();
$chart_result = $chart_stmt->get_result();
$mood_chart = [];
while ($row = $chart_result->fetch_assoc()) {
    $mood_chart[] = $row;
}
$chart_stmt->close();

// Get current user reward points + tier
$user_points = [
    'total_points' => 0,
    'tier_level' => 'Bronze',
];
if (function_exists('ss_rewards_get_user_summary')) {
    $reward_summary = ss_rewards_get_user_summary((int)$user_id);
    $user_points['total_points'] = (int)($reward_summary['total_points'] ?? 0);
    $user_points['tier_level'] = (string)($reward_summary['tier_status'] ?? 'Bronze');
}

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Mood Tracker | Safe Space</title>
    <link rel="stylesheet" href="../assets/css/styles.css">
    <link rel="stylesheet" href="includes/dashboard-layout.css">
    <style>
        .dashboard-header {
            background: linear-gradient(135deg, var(--primary-color), var(--secondary-color));
            color: white;
            padding: 2rem;
            border-radius: var(--radius-lg);
            margin-bottom: 2rem;
            box-shadow: var(--shadow-md);
        }
        
        .user-greeting {
            font-size: 1.5rem;
            font-weight: 700;
            margin-bottom: 0.5rem;
        }
        
        .stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(150px, 1fr));
            gap: 1rem;
            margin-top: 1rem;
        }
        
        .stat-box {
            background: rgba(255, 255, 255, 0.15);
            padding: 1rem;
            border-radius: var(--radius-md);
            text-align: center;
            backdrop-filter: blur(10px);
        }
        
        .stat-box-number {
            font-size: 2rem;
            font-weight: 700;
        }
        
        .stat-box-label {
            font-size: 0.9rem;
            opacity: 0.9;
        }
        
        .dashboard-grid {
            display: grid;
            grid-template-columns: 1fr;
            gap: 2rem;
            margin-bottom: 2rem;
        }
        
        @media (min-width: 1200px) {
            .dashboard-grid {
                grid-template-columns: 2fr 1fr;
            }
        }
        
        .section-title {
            font-size: 1.3rem;
            font-weight: 700;
            color: var(--text-primary);
            margin-bottom: 1.5rem;
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .mood-calendar-card {
            background: var(--bg-card, #F8F9F7);
            border: 1px solid var(--border-soft, #D8E2DD);
            border-radius: var(--radius-lg);
            padding: 1.25rem;
            box-shadow: var(--shadow-sm);
            margin-bottom: 1.5rem;
        }
        .mood-calendar-title { font-weight: 800; color: var(--text-primary); margin: 0 0 10px; display:flex; align-items:center; gap: 10px; }
        .cal-head { display:grid; grid-template-columns: repeat(7, minmax(0,1fr)); gap: 6px; margin-bottom: 6px; }
        .cal-head div { text-align:center; font-size: 12px; color: var(--text-secondary); font-weight: 800; }
        .cal-grid { display:grid; grid-template-columns: repeat(7, minmax(0,1fr)); gap: 6px; }
        .cal-cell { height: 44px; border-radius: 12px; border: 1px solid var(--border-soft, #D8E2DD); background: rgba(127,175,163,.06); display:flex; align-items:center; justify-content:center; font-weight: 900; color: var(--text-primary); }
        .cal-cell.empty { background: transparent; border: 1px dashed var(--border-soft); color: var(--text-muted); font-weight: 700; }
        .cal-cell.today { outline: 2px solid rgba(127,175,163,.55); background: rgba(127,175,163,.12); }
        .cal-cell .emoji { font-size: 22px; }
        
        .modal {
            display: none;
            position: fixed;
            z-index: 1000;
            left: 0;
            top: 0;
            width: 100%;
            height: 100%;
            background: rgba(0, 0, 0, 0.5);
        }
        
        .modal.show {
            display: flex;
            align-items: center;
            justify-content: center;
        }
        
        .modal-content {
            background: var(--bg-card, #F8F9F7);
            padding: 2rem;
            border-radius: var(--radius-lg);
            max-width: 600px;
            width: 90%;
            max-height: 90vh;
            overflow-y: auto;
        }
        
        .success-message {
            background: rgba(111, 207, 151, 0.15);
            color: var(--text-primary);
            padding: 1rem;
            border-radius: var(--radius-sm);
            border-left: 4px solid var(--success);
            margin-bottom: 1rem;
            display: none;
        }
        
        .success-message.show {
            display: block;
            animation: slideDown 0.3s ease;
        }
    </style>
</head>
<body>
    <div class="dashboard-wrapper">
        <?php include 'includes/sidebar.php'; ?>
        
        <main class="main-content">
            <div class="top-bar">
                <h2 style="margin: 0; font-size: 18px; color: var(--text-primary);"><svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2" style="display: inline-block; margin-right: 8px; vertical-align: middle;"><circle cx="12" cy="12" r="10"/><path d="M8 14a4 4 0 0 0 8 0"/><circle cx="9" cy="9" r="1" fill="currentColor"/><circle cx="15" cy="9" r="1" fill="currentColor"/></svg>Mood Tracker</h2>
                <div class="top-bar-right">
                    <a href="notifications.php" style="text-decoration: none; color: var(--text-primary); font-weight: 600; padding: 8px 16px; background: var(--light-bg); border-radius: 8px;">
                        🔔 Notifications
                    </a>
                </div>
            </div>
            
            <div class="content-area">
    <div class="page-container" style="max-width: 1200px;">
        
        <!-- Header -->
        <div class="dashboard-header">
            <div class="user-greeting">👋 Welcome, <?php // Start of updated code: ?><?php echo htmlspecialchars(ss_signup_display_name($user['full_name'] ?? null, (int)$user_id, false)); ?><?php // End of updated code. ?></div>
            <p style="opacity: 0.9; margin-bottom: 1rem;">Track your mood and wellbeing journey</p>
            
            <div class="stats-grid">
                <div class="stat-box">
                    <div class="stat-box-number"><?php echo isset($today_stats['mood_entries']) && $today_stats['mood_entries'] > 0 ? round($today_stats['avg_mood'], 1) : '—'; ?></div>
                    <div class="stat-box-label">Today's Mood</div>
                </div>
                <div class="stat-box">
                    <div class="stat-box-number"><?php echo $user_points['total_points'] ?? 0; ?></div>
                    <div class="stat-box-label">Points</div>
                </div>
                <div class="stat-box">
                    <div class="stat-box-number"><?php echo count($mood_history); ?></div>
                    <div class="stat-box-label">Entries (7d)</div>
                </div>
                <div class="stat-box">
                    <div class="stat-box-number"><?php echo ucfirst($user_points['tier_level'] ?? 'bronze'); ?></div>
                    <div class="stat-box-label">Tier</div>
                </div>
            </div>
        </div>

        <!-- Success Message -->
        <div class="success-message <?php echo $mood_saved ? 'show' : ''; ?>">
            ✓ Your mood has been recorded successfully! <?php echo $mood_points_awarded ? '+5 points earned.' : ''; ?>
        </div>

        <!-- Main Dashboard Grid -->
        <div class="dashboard-grid">
            
            <!-- Left Column: Mood Meter -->
            <div>
                <div class="mood-meter-container">
                    <div class="mood-meter-title">
                        <svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2" style="display: inline-block;"><line x1="12" y1="2" x2="12" y2="22"/><polyline points="4 7 12 2 20 7"/><polyline points="4 17 12 22 20 17"/><line x1="2" y1="12" x2="22" y2="12"/></svg>
                        <span>How are you feeling today?</span>
                    </div>

                    <form method="POST" action="">
                        <!-- Mood Selector -->
                        <div class="mood-selector" id="moodSelector">
                            <?php for ($i = 1; $i <= 10; $i++): 
                                $emojis = ['😭', '😢', '😟', '😕', '😐', '🙂', '😊', '😄', '😃', '😍'];
                                $labels = ['Very Bad', 'Bad', 'Poor', 'Below Avg', 'Okay', 'Good', 'Very Good', 'Great', 'Excellent', 'Perfect'];
                            ?>
                                <label class="mood-option" onclick="selectMood(<?php echo $i; ?>)">
                                    <div class="mood-emoji"><?php echo $emojis[$i-1]; ?></div>
                                    <div class="mood-label"><?php echo $labels[$i-1]; ?></div>
                                </label>
                            <?php endfor; ?>
                        </div>
                        <input type="hidden" id="moodLevel" name="mood_level" value="5">

                        <!-- Sliders -->
                        <div class="mood-sliders">
                            <div class="slider-group">
                                <div class="slider-label">
                                    <svg viewBox="0 0 24 24" width="18" height="18" fill="currentColor" style="display: inline-block; margin-right: 6px;"><path d="M13 2H6a2 2 0 00-2 2v16a2 2 0 002 2h12a2 2 0 002-2V9z"/><polyline points="13 2 13 9 20 9"/></svg>
                                    Energy Level
                                    <span class="slider-value" id="energyValue">3/5</span>
                                </div>
                                <input type="range" id="energySlider" name="energy_level" class="mood-slider" min="1" max="5" value="3" 
                                       oninput="updateSliderValue('energy')">
                            </div>

                            <div class="slider-group">
                                <div class="slider-label">
                                    <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" style="display: inline-block; margin-right: 6px;"><path d="M20.84 4.61a5.5 5.5 0 0 0-7.78 0L12 5.67l-1.06-1.06a5.5 5.5 0 0 0-7.78 7.78l1.06 1.06L12 21.23l7.78-7.78 1.06-1.06a5.5 5.5 0 0 0 0-7.78z"/></svg>
                                    Stress Level
                                    <span class="slider-value" id="stressValue">5/10</span>
                                </div>
                                <input type="range" id="stressSlider" name="stress_level" class="mood-slider" min="1" max="10" value="5"
                                       oninput="updateSliderValue('stress')">
                            </div>
                        </div>

                        <!-- Mood Notes -->
                        <div class="mood-notes">
                            <label><svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" style="display: inline-block; margin-right: 6px;"><path d="M11 4H4a2 2 0 00-2 2v14a2 2 0 002 2h14a2 2 0 002-2v-7"/><path d="M18.5 2.5a2.121 2.121 0 013 3L12 15H9v-3L18.5 2.5z"/></svg>Additional Notes (Optional)</label>
                            <textarea name="mood_notes" placeholder="What happened today? Any triggers or positives?"></textarea>
                        </div>

                        <!-- Activities -->
                        <div class="mood-activities">
                            <div class="activities-title"><svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" style="display: inline-block; margin-right: 6px;"><circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/></svg>Today's Activities</div>
                            <div class="activity-tags">
                                <label class="activity-tag">
                                    <input type="checkbox" name="activities[]" value="exercise" style="display:none;">
                                    🏃 Exercise
                                </label>
                                <label class="activity-tag">
                                    <input type="checkbox" name="activities[]" value="meditation" style="display:none;">
                                    🧘 Meditation
                                </label>
                                <label class="activity-tag">
                                    <input type="checkbox" name="activities[]" value="socializing" style="display:none;">
                                    👥 Socializing
                                </label>
                                <label class="activity-tag">
                                    <input type="checkbox" name="activities[]" value="therapy" style="display:none;">
                                    💬 Therapy
                                </label>
                                <label class="activity-tag">
                                    <input type="checkbox" name="activities[]" value="sleep" style="display:none;">
                                    😴 Good Sleep
                                </label>
                                <label class="activity-tag">
                                    <input type="checkbox" name="activities[]" value="hobby" style="display:none;">
                                    🎨 Hobby
                                </label>
                                <label class="activity-tag">
                                    <input type="checkbox" name="activities[]" value="healthy_eating" style="display:none;">
                                    🥗 Healthy Eating
                                </label>
                                <label class="activity-tag">
                                    <input type="checkbox" name="activities[]" value="reading" style="display:none;">
                                    📚 Reading
                                </label>
                            </div>
                        </div>

                        <!-- Medication Checkbox -->
                        <div class="checkbox-wrapper" style="margin: 1.5rem 0;">
                            <input type="checkbox" id="medicationCheck" name="medication_taken">
                            <label for="medicationCheck">💊 I took my medication today</label>
                        </div>

                        <!-- Submit Button -->
                        <input type="hidden" name="save_mood" value="1">
                        <button type="submit" class="mood-submit-btn">Save Mood Entry ✓</button>
                    </form>
                </div>

                <!-- Mood Chart -->
                <?php if (count($mood_chart) > 0): ?>
                <div class="mood-chart">
                    <div class="chart-title">📈 Your Mood Trend (Last 7 Days)</div>
                    <div class="mood-chart-bars" id="moodChart">
                        <?php 
                        $max_mood = 10;
                        foreach ($mood_chart as $index => $data): 
                            $height = ($data['avg_mood'] / $max_mood) * 100;
                            $day = date('D', strtotime($data['mood_date']));
                        ?>
                            <div class="chart-bar" style="height: <?php echo $height; ?>%;" title="<?php echo $data['avg_mood']; ?>">
                                <div class="chart-bar-label"><?php echo $day; ?></div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>
                <?php endif; ?>
            </div>

            <!-- Right Column: Recent Entries -->
            <div>
                <div class="mood-calendar-card">
                    <div class="mood-calendar-title">🗓️ Mood Calendar</div>
                    <?php
                        $first_day_ts = strtotime(sprintf('%04d-%02d-01', $calendar_year, $calendar_month));
                        $days_in_month = (int)date('t', $first_day_ts);
                        // Monday=1..Sunday=7. We want Mon as first column.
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
                            // leading empty cells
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

                <div class="mood-history">
                    <div class="section-title">📋 Recent Entries</div>

                    <?php if (count($mood_history) > 0): ?>
                        <?php foreach ($mood_history as $entry): ?>
                            <div class="mood-entry">
                                <div class="mood-entry-left">
                                    <div class="mood-entry-emoji"><?php echo htmlspecialchars($entry['mood_emoji']); ?></div>
                                    <div class="mood-entry-info">
                                        <h4><?php echo htmlspecialchars($entry['mood_label']); ?></h4>
                                        <div class="mood-entry-time"><?php echo date('M j, Y g:i A', strtotime($entry['logged_at'])); ?></div>
                                    </div>
                                </div>
                                <div class="mood-entry-right">
                                    <div class="mood-entry-stats">
                                        <div class="mood-stat">
                                            <div class="mood-stat-label">Energy</div>
                                            <div class="mood-stat-value"><?php echo $entry['energy_level']; ?>/5</div>
                                        </div>
                                        <div class="mood-stat">
                                            <div class="mood-stat-label">Stress</div>
                                            <div class="mood-stat-value"><?php echo $entry['stress_level']; ?>/10</div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <div style="text-align: center; padding: 2rem; color: var(--text-secondary);">
                            <p style="font-size: 3rem; margin-bottom: 1rem;">📊</p>
                            <p>No mood entries yet. Start tracking your mood above!</p>
                        </div>
                    <?php endif; ?>
                </div>
            </div>

        </div>

        <!-- Navigation Buttons -->
        <div style="display: flex; gap: 1rem; margin-top: 2rem; flex-wrap: wrap;">
            <a href="index.php" class="btn btn-primary">Back to Dashboard</a>
            <a href="forum.php" class="btn btn-secondary">Visit Forum</a>
            <a href="../dashboard/logout.php" class="btn btn-secondary">Logout</a>
        </div>

    </div>

    <script>
        function selectMood(level) {
            document.getElementById('moodLevel').value = level;
            const options = document.querySelectorAll('.mood-option');
            options.forEach(opt => opt.classList.remove('active'));
            options[level - 1].classList.add('active');
        }

        function updateSliderValue(type) {
            if (type === 'energy') {
                const val = document.getElementById('energySlider').value;
                document.getElementById('energyValue').textContent = val + '/5';
            } else if (type === 'stress') {
                const val = document.getElementById('stressSlider').value;
                document.getElementById('stressValue').textContent = val + '/10';
            }
        }

        // Activity tag selection
        document.querySelectorAll('.activity-tag').forEach(tag => {
            tag.addEventListener('click', function(e) {
                e.preventDefault();
                const checkbox = this.querySelector('input[type="checkbox"]');
                checkbox.checked = !checkbox.checked;
                this.classList.toggle('selected');
            });
        });

        // Set default mood
        selectMood(5);
    </script>
    </div><!-- End page-container -->
            </div><!-- End content-area -->
        </main><!-- End main-content -->
    </div><!-- End dashboard-wrapper -->
</body>
</html>
