<?php
require_once '../config/config.php';

if (!is_logged_in()) {
    redirect('../auth/login.php');
}

check_session_timeout();

// Availability management is professional-only.
if (!function_exists('is_professional') || !is_professional()) {
    redirect('index.php');
}

if (function_exists('ensure_professionals_table')) {
    ensure_professionals_table();
}
if (function_exists('ensure_professional_availability_table')) {
    ensure_professional_availability_table();
}

$user_id = get_user_id();
$db = Database::getInstance();
$conn = $db->getConnection();

$message = '';
$error = '';

$pro_stmt = $conn->prepare("SELECT is_accepting_patients, consultation_fee, availability_schedule FROM professionals WHERE user_id = ? LIMIT 1");
$pro_stmt->bind_param('i', $user_id);
$pro_stmt->execute();
$professional_settings = $pro_stmt->get_result()->fetch_assoc();
$pro_stmt->close();

if (!$professional_settings) {
    // Should not happen if professional signup created a row, but handle gracefully.
    redirect('index.php');
}

function ss_time_to_his(string $timeRaw): ?string {
    $timeRaw = trim($timeRaw);
    if ($timeRaw === '') {
        return null;
    }

    // Support both 24-hour ("14:30") and 12-hour ("2:30 PM") inputs
    $formats = ['H:i', 'H:i:s', 'g:i A', 'g:i a', 'h:i A', 'h:i a'];
    foreach ($formats as $fmt) {
        $dt = DateTime::createFromFormat($fmt, $timeRaw);
        if ($dt instanceof DateTime) {
            return $dt->format('H:i:s');
        }
    }

    return null;
}

function ss_time_seconds(string $his): int {
    $parts = explode(':', $his);
    $h = (int)($parts[0] ?? 0);
    $m = (int)($parts[1] ?? 0);
    $s = (int)($parts[2] ?? 0);
    return ($h * 3600) + ($m * 60) + $s;
}

function ss_day_name(int $dayOfWeek): string {
    // ISO: 1=Mon ... 7=Sun
    return match ($dayOfWeek) {
        1 => 'Monday',
        2 => 'Tuesday',
        3 => 'Wednesday',
        4 => 'Thursday',
        5 => 'Friday',
        6 => 'Saturday',
        7 => 'Sunday',
        default => '—'
    };
}

function ss_validate_no_overlaps(array $slots): ?string {
    // $slots: list of ['day'=>int,'start'=>H:i:s,'end'=>H:i:s]
    $byDay = [];
    foreach ($slots as $s) {
        $d = (int)($s['day'] ?? 0);
        if ($d < 1 || $d > 7) {
            continue;
        }
        if (!isset($byDay[$d])) {
            $byDay[$d] = [];
        }
        $byDay[$d][] = $s;
    }

    foreach ($byDay as $d => $daySlots) {
        usort($daySlots, function ($a, $b) {
            return ss_time_seconds((string)$a['start']) <=> ss_time_seconds((string)$b['start']);
        });

        $prevEnd = null;
        foreach ($daySlots as $s) {
            $start = (string)($s['start'] ?? '');
            $end = (string)($s['end'] ?? '');
            if ($prevEnd !== null && ss_time_seconds($start) < ss_time_seconds((string)$prevEnd)) {
                return 'Availability time slots cannot overlap on the same day.';
            }
            $prevEnd = $end;
        }
    }

    return null;
}

// Save
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_availability'])) {
    $is_accepting_patients = (int)($_POST['is_accepting_patients'] ?? 0);

    $consultation_fee_raw = trim((string)($_POST['consultation_fee'] ?? ''));
    $consultation_fee = 0.0;
    if ($consultation_fee_raw !== '') {
        if (!is_numeric($consultation_fee_raw)) {
            $error = 'Consultation fee must be a valid number.';
        } else {
            $consultation_fee = (float)$consultation_fee_raw;
            if ($consultation_fee < 0) {
                $error = 'Consultation fee cannot be negative.';
            }
        }
    }

    if ($error === '') {
        $slot_starts_by_day = $_POST['slot_start'] ?? [];
        $slot_ends_by_day = $_POST['slot_end'] ?? [];

        $validated_slots = [];
        $seen = [];

        for ($day = 1; $day <= 7; $day++) {
            $starts = $slot_starts_by_day[$day] ?? [];
            $ends = $slot_ends_by_day[$day] ?? [];
            $count = max(count((array)$starts), count((array)$ends));
            for ($i = 0; $i < $count; $i++) {
                $startRaw = (string)($starts[$i] ?? '');
                $endRaw = (string)($ends[$i] ?? '');

                $start = ss_time_to_his($startRaw);
                $end = ss_time_to_his($endRaw);
                if ($start === null || $end === null) {
                    continue;
                }

                if (ss_time_seconds($end) <= ss_time_seconds($start)) {
                    $error = 'Each availability slot must have an end time after the start time.';
                    break 2;
                }

                $key = $day . '|' . $start . '|' . $end;
                if (isset($seen[$key])) {
                    continue;
                }
                $seen[$key] = true;
                $validated_slots[] = ['day' => $day, 'start' => $start, 'end' => $end];
            }
        }

        if ($error === '') {
            $overlapError = ss_validate_no_overlaps($validated_slots);
            if ($overlapError !== null) {
                $error = $overlapError;
            }
        }

        $availability_store = $professional_settings['availability_schedule'] ?? null;

        $upd = $conn->prepare("UPDATE professionals SET is_accepting_patients = ?, consultation_fee = ? WHERE user_id = ?");
        if ($upd) {
            $upd->bind_param('idi', $is_accepting_patients, $consultation_fee, $user_id);

            $conn->begin_transaction();
            $ok = $upd->execute();

            if ($ok) {
                $del = $conn->prepare('DELETE FROM professional_availability WHERE professional_id = ?');
                if ($del) {
                    $del->bind_param('i', $user_id);
                    $ok = $del->execute();
                    $del->close();
                } else {
                    $ok = false;
                }
            }

            if ($ok) {
                $ins = $conn->prepare('INSERT INTO professional_availability (professional_id, day_of_week, start_time, end_time) VALUES (?, ?, ?, ?)');
                if ($ins) {
                    foreach ($validated_slots as $slot) {
                        $day = (int)$slot['day'];
                        $start = (string)$slot['start'];
                        $end = (string)$slot['end'];
                        $ins->bind_param('iiss', $user_id, $day, $start, $end);
                        if (!$ins->execute()) {
                            $ok = false;
                            break;
                        }
                    }
                    $ins->close();
                } else {
                    $ok = false;
                }
            }

            if ($ok) {
                $conn->commit();
                $message = 'Availability saved successfully!';
                $professional_settings['is_accepting_patients'] = $is_accepting_patients;
                $professional_settings['consultation_fee'] = $consultation_fee;
            } else {
                $conn->rollback();
                $error = 'Could not save availability. Please try again.';
            }

            $upd->close();
        } else {
            $error = 'Could not save availability. Please try again.';
        }
    }
}

$existing_slots = [];
$slot_stmt = $conn->prepare('SELECT day_of_week, start_time, end_time FROM professional_availability WHERE professional_id = ? ORDER BY day_of_week ASC, start_time ASC');
if ($slot_stmt) {
    $slot_stmt->bind_param('i', $user_id);
    $slot_stmt->execute();
    $res = $slot_stmt->get_result();
    while ($row = $res->fetch_assoc()) {
        $existing_slots[] = [
            'day' => (int)($row['day_of_week'] ?? 0),
            'start' => (string)($row['start_time'] ?? ''),
            'end' => (string)($row['end_time'] ?? ''),
        ];
    }
    $slot_stmt->close();
}

$slots_by_day = [];
for ($d = 1; $d <= 7; $d++) {
    $slots_by_day[$d] = [];
}
foreach ($existing_slots as $s) {
    $d = (int)($s['day'] ?? 0);
    if ($d < 1 || $d > 7) {
        continue;
    }
    $slots_by_day[$d][] = $s;
}

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Availability | Safe Space</title>
    <link rel="stylesheet" href="../assets/css/styles.css">
    <link rel="stylesheet" href="includes/dashboard-layout.css">

    <style>
        .settings-container {
            max-width: 1000px;
            margin: 0 auto;
            padding: 2rem 1rem;
        }

        .settings-header {
            background: linear-gradient(135deg, rgba(18, 28, 23, 0.95), rgba(10, 17, 14, 0.95));
            color: var(--text-primary);
            border: 1px solid rgba(57, 255, 20, 0.18);
            padding: 2rem;
            border-radius: var(--radius-lg);
            margin-bottom: 2rem;
        }

        .settings-card {
            background: var(--bg-card, #F8F9F7);
            padding: 2rem;
            border-radius: var(--radius-lg);
            margin-bottom: 2rem;
            box-shadow: var(--shadow-sm);
        }

        .card-title {
            font-size: 1.3rem;
            font-weight: 700;
            color: var(--text-primary);
            margin-bottom: 1.5rem;
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .setting-group {
            margin-bottom: 1.5rem;
            padding-bottom: 1.5rem;
            border-bottom: 1px solid var(--light-gray);
        }

        .setting-group:last-child {
            border-bottom: none;
            margin-bottom: 0;
            padding-bottom: 0;
        }

        .setting-label {
            font-weight: 600;
            color: var(--text-primary);
            margin-bottom: 0.5rem;
        }

        .setting-description {
            font-size: 0.9rem;
            color: var(--text-secondary);
            margin-bottom: 1rem;
        }

        .form-group {
            margin-bottom: 1rem;
        }

        .form-group input,
        .form-group select {
            width: 100%;
            padding: 10px;
            border: 2px solid var(--light-gray);
            border-radius: var(--radius-sm);
            font-family: inherit;
        }

        .button-group {
            display: flex;
            gap: 1rem;
            flex-wrap: wrap;
            align-items: center;
        }

        .slot-row {
            display: flex;
            gap: 10px;
            align-items: center;
            flex-wrap: wrap;
            padding: 10px;
            border: 1px solid var(--border-soft);
            border-radius: var(--radius-sm);
            background: rgba(18, 28, 23, 0.40);
            margin-bottom: 10px;
        }

        .day-block {
            border: 1px solid var(--border-soft);
            border-radius: var(--radius-sm);
            padding: 12px;
            background: rgba(18, 28, 23, 0.25);
            margin-bottom: 12px;
        }

        .day-head {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
            flex-wrap: wrap;
            margin-bottom: 10px;
        }

        .day-title {
            font-weight: 800;
            color: var(--text-primary);
        }

        .slot-row select,
        .slot-row input[type="time"] {
            width: auto;
            min-width: 160px;
        }

        .slot-row .slot-remove {
            margin-left: auto;
        }

        .hint {
            font-size: 0.9rem;
            color: var(--text-secondary);
            margin-top: 0.5rem;
        }

        .alert {
            padding: 1rem;
            border-radius: var(--radius-sm);
            margin-bottom: 1rem;
            border-left: 4px solid;
        }

        .alert-success {
            background: rgba(57, 255, 20, 0.12);
            color: var(--text-primary);
            border-left-color: var(--success);
        }

        .alert-error {
            background: rgba(255, 77, 109, 0.12);
            color: var(--text-primary);
            border-left-color: var(--error);
        }
    </style>
</head>
<body>
    <div class="dashboard-wrapper">
        <?php include 'includes/sidebar.php'; ?>

        <main class="main-content">
            <div class="top-bar">
                <h2 style="margin: 0; font-size: 18px;">Availability</h2>
                <div class="top-bar-right">
                    <a href="notifications.php" class="top-bar-btn">
                        <svg class="icon icon--sm" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M18 8a6 6 0 0 0-12 0c0 7-3 9-3 9h18s-3-2-3-9"/><path d="M13.73 21a2 2 0 0 1-3.46 0"/></svg>
                        Notifications
                    </a>
                </div>
            </div>

            <div class="content-area">
                <div class="settings-container">
                    <div class="settings-header">
                        <h1 style="margin:0 0 8px 0;">Availability & Intake</h1>
                        <p style="margin:0; opacity:0.9;">Post weekly availability time slots and control new client requests.</p>
                    </div>

                    <?php if ($message !== ''): ?>
                        <div class="alert alert-success"><?php echo htmlspecialchars($message); ?></div>
                    <?php endif; ?>
                    <?php if ($error !== ''): ?>
                        <div class="alert alert-error"><?php echo htmlspecialchars($error); ?></div>
                    <?php endif; ?>

                    <div class="settings-card">
                        <div class="card-title">
                            <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" style="display: inline-block; margin-right: 8px; vertical-align: middle;"><path d="M12 2l7 4v6c0 5-3 9-7 10-4-1-7-5-7-10V6l7-4z"/></svg>
                            Availability & Intake
                        </div>

                        <form method="POST" action="">
                            <div class="setting-group">
                                <div class="setting-label">Accepting New Clients</div>
                                <div class="setting-description">Controls whether community members can request sessions with you from the Professionals page.</div>
                                <div class="form-group">
                                    <label for="is_accepting_patients" style="display:none;">Accepting New Clients</label>
                                    <select id="is_accepting_patients" name="is_accepting_patients">
                                        <option value="1" <?php echo !empty($professional_settings['is_accepting_patients']) ? 'selected' : ''; ?>>Yes — Accepting requests</option>
                                        <option value="0" <?php echo empty($professional_settings['is_accepting_patients']) ? 'selected' : ''; ?>>No — Pause requests</option>
                                    </select>
                                </div>
                            </div>

                            <div class="setting-group">
                                <div class="setting-label">Consultation Fee (per session)</div>
                                <div class="setting-description">This is shown to community members on the Professionals page.</div>
                                <div class="form-group">
                                    <label for="consultation_fee" style="display:none;">Consultation Fee</label>
                                    <input id="consultation_fee" name="consultation_fee" type="number" min="0" step="0.01" value="<?php echo htmlspecialchars((string)($professional_settings['consultation_fee'] ?? '0')); ?>">
                                </div>
                            </div>

                            <div class="setting-group">
                                <div class="setting-label">Weekly Availability</div>
                                <div class="setting-description">Add one or more weekly time slots. Community members will see these on your profile.</div>

                                <div id="availability-days">
                                    <?php for ($d = 1; $d <= 7; $d++): ?>
                                        <div class="day-block" data-day="<?php echo (int)$d; ?>">
                                            <div class="day-head">
                                                <div class="day-title"><?php echo htmlspecialchars(ss_day_name($d)); ?></div>
                                                <button type="button" class="btn btn-secondary add-slot-day" data-day="<?php echo (int)$d; ?>">+ Add Time Slot</button>
                                            </div>

                                            <div class="day-slots" id="day-slots-<?php echo (int)$d; ?>">
                                                <?php foreach (($slots_by_day[$d] ?? []) as $slot): ?>
                                                    <?php
                                                        $startVal = substr((string)($slot['start'] ?? ''), 0, 5);
                                                        $endVal = substr((string)($slot['end'] ?? ''), 0, 5);
                                                    ?>
                                                    <div class="slot-row" data-day="<?php echo (int)$d; ?>">
                                                        <input type="time" name="slot_start[<?php echo (int)$d; ?>][]" value="<?php echo htmlspecialchars($startVal); ?>" aria-label="Start time">
                                                        <input type="time" name="slot_end[<?php echo (int)$d; ?>][]" value="<?php echo htmlspecialchars($endVal); ?>" aria-label="End time">
                                                        <button type="button" class="btn btn-ghost slot-remove">Remove</button>
                                                    </div>
                                                <?php endforeach; ?>
                                            </div>

                                            <?php if (empty($slots_by_day[$d] ?? [])): ?>
                                                <div class="hint">No time slots yet. Click “+ Add Time Slot”.</div>
                                            <?php endif; ?>
                                        </div>
                                    <?php endfor; ?>
                                </div>

                                <template id="slot-template">
                                    <div class="slot-row">
                                        <input type="time" value="09:00" aria-label="Start time">
                                        <input type="time" value="17:00" aria-label="End time">
                                        <button type="button" class="btn btn-ghost slot-remove">Remove</button>
                                    </div>
                                </template>

                                <div class="hint">Tip: Add slots like “Monday 09:00–12:00”. Remove slots you don’t want.</div>
                            </div>

                            <div class="button-group">
                                <button type="submit" name="save_availability" class="btn btn-primary">Save Availability</button>
                                <a href="professionals.php" class="btn btn-secondary" style="text-decoration:none; display:inline-flex; align-items:center;">Open Session Workspace</a>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
        </main>
    </div>

    <script>
        document.addEventListener('DOMContentLoaded', function() {
            const template = document.getElementById('slot-template');
            const dayButtons = document.querySelectorAll('.add-slot-day');

            function wireRow(row) {
                const btn = row.querySelector('.slot-remove');
                if (btn) {
                    btn.addEventListener('click', function() {
                        row.remove();
                    });
                }
            }

            document.querySelectorAll('.slot-row').forEach(wireRow);

            function addRowForDay(day) {
                const container = document.getElementById('day-slots-' + String(day));
                if (!container) {
                    return;
                }
                const node = template.content.cloneNode(true);
                const row = node.querySelector('.slot-row');
                if (!row) {
                    return;
                }
                row.dataset.day = String(day);
                const inputs = row.querySelectorAll('input[type="time"]');
                const start = inputs[0];
                const end = inputs[1];
                if (start) start.name = 'slot_start[' + String(day) + '][]';
                if (end) end.name = 'slot_end[' + String(day) + '][]';
                wireRow(row);
                container.appendChild(node);
            }

            dayButtons.forEach(function(btn) {
                btn.addEventListener('click', function() {
                    const day = parseInt(btn.dataset.day || '0', 10);
                    if (!day || day < 1 || day > 7) {
                        return;
                    }
                    addRowForDay(day);
                });
            });
        });
    </script>
</body>
</html>
