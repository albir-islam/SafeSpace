<?php
require_once '../config/config.php';

ss_require_kids_mode();
ensure_kids_tables();
seed_kids_demo_data_if_empty();

if (function_exists('ensure_professionals_table')) {
    ensure_professionals_table();
}
if (function_exists('seed_professionals_demo_data_if_empty')) {
    seed_professionals_demo_data_if_empty();
}
if (function_exists('ensure_professional_sessions_table')) {
    ensure_professional_sessions_table();
}
if (function_exists('ensure_professional_availability_table')) {
    ensure_professional_availability_table();
}

$parent_user_id = (int)(get_user_id() ?? 0);
$child_id = (int)ss_kids_active_child_id();
$professional_user_id = (int)($_GET['professional_id'] ?? 0);

$db = Database::getInstance();
$conn = $db->getConnection();

// Load child
$child = null;
if ($child_id > 0) {
    $c = $conn->prepare("SELECT c.child_id, c.child_name, c.child_age
        FROM kids_children c
        JOIN kids_accounts a ON a.kids_account_id = c.kids_account_id
        WHERE c.child_id = ? AND a.parent_user_id = ? LIMIT 1");
    if ($c) {
        $c->bind_param('ii', $child_id, $parent_user_id);
        $c->execute();
        $child = $c->get_result()->fetch_assoc() ?: null;
        $c->close();
    }
}

if (!$child) {
    set_flash_message('error', 'Kids profile not found.');
    redirect('kids_index.php');
}

// Load professional (must work with kids)
$professional = null;
if ($professional_user_id > 0) {
    $stmt = $conn->prepare("SELECT p.user_id, p.full_name, p.specialization, p.bio, p.consultation_fee, p.languages, p.years_of_experience, p.degree, p.degree_type, p.education_institution, p.works_with_kids, p.is_accepting_patients, p.verification_status
        FROM professionals p
        JOIN users u ON u.user_id = p.user_id
        WHERE p.user_id = ? AND u.is_active = 1 AND u.user_type = 'professional' AND p.works_with_kids = 1");
    if ($stmt) {
        $stmt->bind_param('i', $professional_user_id);
        $stmt->execute();
        $professional = $stmt->get_result()->fetch_assoc() ?: null;
        $stmt->close();
    }
}

if (!$professional) {
    set_flash_message('error', 'Kids professional not found.');
    redirect('kids_professionals.php');
}

if ((int)($professional['is_accepting_patients'] ?? 0) !== 1) {
    set_flash_message('error', 'This professional is not currently accepting new clients.');
    redirect('kids_professionals.php');
}

$errors = [];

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

function ss_day_short(int $dayOfWeek): string {
    return match ($dayOfWeek) {
        1 => 'Mon',
        2 => 'Tue',
        3 => 'Wed',
        4 => 'Thu',
        5 => 'Fri',
        6 => 'Sat',
        7 => 'Sun',
        default => ''
    };
}

$consultation_fee_taka = (float)($professional['consultation_fee'] ?? 0);
if ($consultation_fee_taka < 0) {
    $consultation_fee_taka = 0;
}
$required_points_for_fee = (int)ceil($consultation_fee_taka * 100);

$parent_points_balance = 0;
if (function_exists('ss_points_ensure_row') && function_exists('ss_points_get_total')) {
    ss_points_ensure_row((int)$parent_user_id);
    $parent_points_balance = ss_points_get_total((int)$parent_user_id);
}

$__prefill = [
    'primary_concern' => (string)($_GET['primary_concern'] ?? ''),
    'risk_level' => (string)($_GET['risk_level'] ?? 'low'),
];

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['submit_booking'])) {
    $primary_concern = sanitize_input($_POST['primary_concern'] ?? '');
    $risk_level = sanitize_input($_POST['risk_level'] ?? 'low');
    $preferred_session_type = sanitize_input($_POST['preferred_session_type'] ?? 'video');
    $preferred_duration_minutes = (int)($_POST['preferred_duration_minutes'] ?? 45);
    $selected_day = (int)($_POST['selected_day'] ?? 0);
    $selected_slot_start_raw = sanitize_input($_POST['selected_slot_start'] ?? '');
    $selected_slot_end_raw = sanitize_input($_POST['selected_slot_end'] ?? '');
    $contact_preference = sanitize_input($_POST['contact_preference'] ?? 'in_app');

    $payment_method = sanitize_input($_POST['payment_method'] ?? 'taka');
    $allowed_payment_methods = ['taka', 'points'];
    if (!in_array($payment_method, $allowed_payment_methods, true)) {
        $payment_method = 'taka';
    }

    $intake_problem = sanitize_input($_POST['intake_problem'] ?? '');
    $intake_goals = sanitize_input($_POST['intake_goals'] ?? '');
    $intake_symptoms = sanitize_input($_POST['intake_symptoms'] ?? '');
    $intake_context = sanitize_input($_POST['intake_context'] ?? '');
    $client_notes = sanitize_input($_POST['client_notes'] ?? '');

    $selected_slot_start = ss_time_to_his($selected_slot_start_raw);
    $selected_slot_end = ss_time_to_his($selected_slot_end_raw);

    if ($selected_day < 1 || $selected_day > 7) {
        $errors[] = 'Please select an available day.';
    }
    if ($selected_slot_start === null || $selected_slot_end === null) {
        $errors[] = 'Please select an available time slot.';
    }

    $preferred_days_str = ss_day_short((int)$selected_day);
    $preferred_time_of_day = '';
    if ($selected_slot_start !== null && $selected_slot_end !== null) {
        $preferred_time_of_day = substr($selected_slot_start, 0, 5) . '-' . substr($selected_slot_end, 0, 5);
    }

    if ($primary_concern === '') {
        $errors[] = 'Please enter the main concern.';
    }
    if ($intake_problem === '') {
        $errors[] = 'Please describe what is happening.';
    }

    $allowed_risk = ['low','medium','high','critical'];
    if (!in_array($risk_level, $allowed_risk, true)) {
        $risk_level = 'low';
    }

    $allowed_type = ['call','video'];
    if (!in_array($preferred_session_type, $allowed_type, true)) {
        $preferred_session_type = 'video';
    }

    $allowed_duration = [30, 45, 50, 60];
    if (!in_array($preferred_duration_minutes, $allowed_duration, true)) {
        $preferred_duration_minutes = 45;
    }

    $allowed_contact = ['in_app','email','phone'];
    if (!in_array($contact_preference, $allowed_contact, true)) {
        $contact_preference = 'in_app';
    }

    // Slot revalidation + double booking protection (before payment reservation)
    if (empty($errors)) {
        $slotExists = false;
        if ($selected_slot_start !== null && $selected_slot_end !== null) {
            $check = $conn->prepare('SELECT 1 FROM professional_availability WHERE professional_id = ? AND day_of_week = ? AND start_time = ? AND end_time = ? LIMIT 1');
            if ($check) {
                $check->bind_param('iiss', $professional_user_id, $selected_day, $selected_slot_start, $selected_slot_end);
                $check->execute();
                $slotExists = (bool)($check->get_result()->fetch_row());
                $check->close();
            }
        }

        if (!$slotExists) {
            $errors[] = 'That time slot is no longer available. Please pick another.';
        } else {
            $taken = false;
            $t = $conn->prepare("SELECT session_id FROM professional_sessions
                WHERE professional_user_id = ?
                  AND status IN ('requested','accepted')
                  AND selected_day = ?
                  AND selected_slot_start = ?
                  AND selected_slot_end = ?
                LIMIT 1");
            if ($t) {
                $t->bind_param('iiss', $professional_user_id, $selected_day, $selected_slot_start, $selected_slot_end);
                $t->execute();
                $taken = (bool)($t->get_result()->fetch_row());
                $t->close();
            }

            if ($taken) {
                $errors[] = 'That time slot was just booked by someone else. Please select another slot.';
            }
        }
    }

    if (empty($errors)) {
        $points_reserved = 0;
        $payment_status = 'unpaid';

        if ($payment_method === 'points') {
            $points_reserved = max(0, (int)$required_points_for_fee);
            if ($points_reserved > 0) {
                if (!function_exists('ss_points_try_spend') || !ss_points_try_spend((int)$parent_user_id, (int)$points_reserved)) {
                    $errors[] = 'Not enough points to pay for this session. Please choose another method or earn more points.';
                } else {
                    $payment_status = 'reserved';
                }
            } else {
                $payment_status = 'paid';
            }
        }

        if (!empty($errors)) {
            if ($payment_method === 'points' && $points_reserved > 0 && function_exists('ss_points_add')) {
                ss_points_add((int)$parent_user_id, (int)$points_reserved);
            }
        }

        if (!empty($errors)) {
            // fallthrough
        } else {
        // Final slot check right before creating the request.
        $taken = false;
        $t2 = $conn->prepare("SELECT session_id FROM professional_sessions
            WHERE professional_user_id = ?
              AND status IN ('requested','accepted')
              AND selected_day = ?
              AND selected_slot_start = ?
              AND selected_slot_end = ?
            LIMIT 1");
        if ($t2 && $selected_slot_start !== null && $selected_slot_end !== null) {
            $t2->bind_param('iiss', $professional_user_id, $selected_day, $selected_slot_start, $selected_slot_end);
            $t2->execute();
            $taken = (bool)($t2->get_result()->fetch_row());
            $t2->close();
        }
        if ($taken) {
            if ($payment_method === 'points' && $points_reserved > 0 && function_exists('ss_points_add')) {
                ss_points_add((int)$parent_user_id, (int)$points_reserved);
            }
            $errors[] = 'That time slot was just booked by someone else. Please select another slot.';
        } else {
        $alias = 'Kid-' . substr(md5('ss-kid:' . (int)$child['child_id']), 0, 6);

        $ins = $conn->prepare("INSERT INTO professional_sessions
            (professional_user_id, client_user_id, client_alias, child_id, is_kids_session, status, primary_concern, risk_level, preferred_session_type, preferred_duration_minutes, is_emergency, intake_problem, intake_goals, intake_symptoms, intake_context, preferred_days, preferred_time_of_day, selected_day, selected_slot_start, selected_slot_end, contact_preference, client_notes, payment_method, payment_status, payment_amount_taka, payment_points)
            VALUES
            (?, ?, ?, ?, 1, 'requested', ?, ?, ?, ?, 0, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");

        if ($ins) {
            $ins->bind_param(
                'iisisssissssssissssssdi',
                $professional_user_id,
                $parent_user_id,
                $alias,
                $child_id,
                $primary_concern,
                $risk_level,
                $preferred_session_type,
                $preferred_duration_minutes,
                $intake_problem,
                $intake_goals,
                $intake_symptoms,
                $intake_context,
                $preferred_days_str,
                $preferred_time_of_day,
                $selected_day,
                $selected_slot_start,
                $selected_slot_end,
                $contact_preference,
                $client_notes,
                $payment_method,
                $payment_status,
                $consultation_fee_taka,
                $points_reserved
            );

            if (@$ins->execute()) {
                $session_id = (int)$conn->insert_id;

                if (function_exists('add_notification')) {
                    $msg = 'New kids session request for ' . (string)$child['child_name'] . ' (' . $alias . '). Concern: ' . $primary_concern;
                    add_notification($professional_user_id, 'session_request', 'New kids session request', $msg, 'system', 'high', true);
                }

                set_flash_message('success', 'Kids session request submitted. The professional will review it.');
                redirect('kids_professionals.php?requested=1&session_id=' . $session_id);
            } else {
                if ($payment_method === 'points' && $points_reserved > 0 && function_exists('ss_points_add')) {
                    ss_points_add((int)$parent_user_id, (int)$points_reserved);
                }
                $errors[] = 'Could not submit the request. Please try again.';
            }

            $ins->close();
        } else {
            if ($payment_method === 'points' && $points_reserved > 0 && function_exists('ss_points_add')) {
                ss_points_add((int)$parent_user_id, (int)$points_reserved);
            }
            $errors[] = 'Booking is not available right now.';
        }
        }
        }
    }
}

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Book Kids Session | Safe Space</title>
    <link rel="stylesheet" href="../assets/css/styles.css">
    <link rel="stylesheet" href="includes/dashboard-layout.css">
    <link rel="stylesheet" href="includes/kids-ui.css">
    <style>
        .wrap { max-width: 900px; margin: 0 auto; }
        .card { background: rgba(255,255,255,0.92); border: 1px solid rgba(12,27,51,0.10); border-radius: 18px; box-shadow: 0 18px 45px rgba(12,27,51,0.12); padding: 18px; }
        .grid { display:grid; grid-template-columns: 1fr 1fr; gap: 12px; margin-top: 14px; }
        .field { display:flex; flex-direction:column; gap: 6px; }
        label { font-weight: 800; color: rgba(12,27,51,0.86); font-size: 13px; }
        input, select, textarea { width: 100%; padding: 12px 12px; border-radius: 12px; border: 1px solid rgba(12,27,51,0.14); background: rgba(255,255,255,0.9); font-family: inherit; }
        textarea { min-height: 110px; resize: vertical; }
        .days { display:flex; flex-wrap: wrap; gap: 8px; }
        .day { display:inline-flex; align-items:center; gap: 8px; padding: 10px 12px; border-radius: 12px; border: 1px solid rgba(12,27,51,0.10); background: rgba(255,255,255,0.65); }
        .day input { width: auto; }
        .actions { display:flex; gap: 10px; justify-content:flex-end; margin-top: 14px; flex-wrap: wrap; }
        .msg { padding: 12px 14px; border-radius: 14px; margin-bottom: 12px; }
        .msg.error { background: rgba(198,106,122,0.14); border: 1px solid rgba(198,106,122,0.22); }
        .slot-cards { display:flex; flex-wrap: wrap; gap: 10px; margin-top: 6px; }
        .slot-card { display:inline-flex; align-items:center; justify-content:center; padding: 10px 12px; border-radius: 12px; border: 1px solid rgba(12,27,51,0.10); background: rgba(255,255,255,0.65); font-weight: 900; font-size: 12.5px; cursor: pointer; }
        .slot-card[aria-pressed="true"] { border-color: rgba(12,27,51,0.28); background: rgba(255,255,255,0.92); }
        .slot-help { margin-top: 6px; color: rgba(12,27,51,0.7); font-size: 12.5px; line-height: 1.5; }
        @media (max-width: 900px){ .grid{ grid-template-columns: 1fr; } }
    </style>
</head>
<body class="kids-app-bg">
<div class="dashboard-wrapper">
    <?php include 'includes/sidebar.php'; ?>

    <main class="main-content">
        <div class="top-bar">
            <h2 style="margin:0; font-size:18px; color: var(--shell-text, rgba(255,255,255,0.92));">Book Kids Session</h2>
            <div class="top-bar-right"></div>
        </div>

        <div class="content-area">
            <div class="wrap">
                <?php if (!empty($errors)): ?>
                    <div class="msg error">
                        <strong>Please fix:</strong>
                        <ul style="margin: 8px 0 0; padding-left: 18px;">
                            <?php foreach ($errors as $e): ?><li><?php echo htmlspecialchars($e); ?></li><?php endforeach; ?>
                        </ul>
                    </div>
                <?php endif; ?>

                <div class="card">
                    <div style="display:flex; align-items:flex-start; justify-content:space-between; gap: 12px; flex-wrap: wrap;">
                        <div>
                            <p style="margin:0; font-size: 18px; font-weight: 1000;"><?php echo htmlspecialchars((string)$professional['full_name']); ?></p>
                            <div style="margin-top: 6px; color: var(--text-secondary);">
                                <?php echo htmlspecialchars((string)$professional['specialization']); ?> • Kids specialist
                            </div>
                            <div style="margin-top: 10px; color: rgba(12,27,51,0.86); font-weight: 900;">For: <?php echo htmlspecialchars((string)$child['child_name']); ?> (Age <?php echo (int)$child['child_age']; ?>)</div>
                        </div>
                        <div style="display:flex; gap: 8px; flex-wrap: wrap; justify-content:flex-end;">
                            <span style="display:inline-flex; padding: 8px 10px; border-radius: 999px; border: 1px solid rgba(12,27,51,0.10); background: rgba(255,255,255,0.60); font-weight: 800; font-size: 12px;">Fee: <?php echo number_format((float)($professional['consultation_fee'] ?? 0), 2); ?></span>
                            <span style="display:inline-flex; padding: 8px 10px; border-radius: 999px; border: 1px solid rgba(12,27,51,0.10); background: rgba(255,255,255,0.60); font-weight: 800; font-size: 12px;">Exp: <?php echo (int)($professional['years_of_experience'] ?? 0); ?> yrs</span>
                        </div>
                    </div>

                    <form method="POST" style="margin-top: 14px;">
                        <div class="grid">
                            <div class="field">
                                <label for="primary_concern">Main concern</label>
                                <input id="primary_concern" name="primary_concern" value="<?php echo htmlspecialchars($_POST['primary_concern'] ?? ($__prefill['primary_concern'] ?? '')); ?>" placeholder="Example: anger, anxiety, school stress" required>
                            </div>
                            <div class="field">
                                <label for="risk_level">Urgency / risk level</label>
                                <?php $rv = $_POST['risk_level'] ?? ($__prefill['risk_level'] ?? 'low'); ?>
                                <select id="risk_level" name="risk_level">
                                    <option value="low" <?php echo ($rv==='low')?'selected':''; ?>>Low</option>
                                    <option value="medium" <?php echo ($rv==='medium')?'selected':''; ?>>Medium</option>
                                    <option value="high" <?php echo ($rv==='high')?'selected':''; ?>>High</option>
                                    <option value="critical" <?php echo ($rv==='critical')?'selected':''; ?>>Critical (Emergency)</option>
                                </select>
                            </div>
                        </div>

                        <div class="grid" style="margin-top: 10px;">
                            <div class="field">
                                <label for="preferred_session_type">Preferred session type</label>
                                <?php $tv = $_POST['preferred_session_type'] ?? 'video'; ?>
                                <select id="preferred_session_type" name="preferred_session_type">
                                    <option value="video" <?php echo ($tv==='video')?'selected':''; ?>>Video</option>
                                    <option value="call" <?php echo ($tv==='call')?'selected':''; ?>>Call</option>
                                </select>
                            </div>
                            <div class="field">
                                <label for="preferred_duration_minutes">Preferred duration</label>
                                <?php $dv = (int)($_POST['preferred_duration_minutes'] ?? 45); ?>
                                <select id="preferred_duration_minutes" name="preferred_duration_minutes">
                                    <?php foreach ([30,45,50,60] as $d): ?>
                                        <option value="<?php echo (int)$d; ?>" <?php echo ($dv===$d)?'selected':''; ?>><?php echo (int)$d; ?> minutes</option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                        </div>

                        <div class="grid" style="margin-top: 10px;">
                            <div class="field">
                                <label for="payment_method">Payment method</label>
                                <?php $pm = $_POST['payment_method'] ?? 'taka'; ?>
                                <select id="payment_method" name="payment_method">
                                    <option value="taka" <?php echo ($pm==='taka')?'selected':''; ?>>Pay in Taka</option>
                                    <option value="points" <?php echo ($pm==='points')?'selected':''; ?>>Pay with Points (100 points = 1 taka)</option>
                                </select>
                                <div style="margin-top: 6px; color: rgba(12,27,51,0.7); font-size: 12.5px; line-height: 1.5;">
                                    Fee: <?php echo number_format((float)$consultation_fee_taka, 2); ?> taka •
                                    Points needed: <?php echo (int)$required_points_for_fee; ?> •
                                    Parent points: <?php echo (int)$parent_points_balance; ?>
                                </div>
                            </div>
                            <div class="field"></div>
                        </div>

                        <div class="grid" style="margin-top: 10px;">
                            <div class="field">
                                <label for="selected_day">Preferred day</label>
                                <select id="selected_day" name="selected_day" required>
                                    <option value="">Loading availability…</option>
                                </select>
                                <div style="margin-top: 6px; color: rgba(12,27,51,0.7); font-size: 12.5px; line-height: 1.5;">Only days with availability are shown.</div>
                            </div>
                            <div class="field">
                                <label>Preferred time slot</label>
                                <input type="hidden" id="selected_slot_start" name="selected_slot_start" value="<?php echo htmlspecialchars($_POST['selected_slot_start'] ?? ''); ?>">
                                <input type="hidden" id="selected_slot_end" name="selected_slot_end" value="<?php echo htmlspecialchars($_POST['selected_slot_end'] ?? ''); ?>">
                                <div id="slot-cards" class="slot-cards"></div>
                                <div class="slot-help" id="slot-help">Select a day to see available time slots.</div>
                            </div>
                        </div>

                        <div class="field" style="margin-top: 10px;">
                            <label for="intake_problem">Describe what is happening</label>
                            <textarea id="intake_problem" name="intake_problem" placeholder="What behaviors or feelings are you seeing? When does it happen?" required><?php echo htmlspecialchars($_POST['intake_problem'] ?? ''); ?></textarea>
                        </div>

                        <div class="grid" style="margin-top: 10px;">
                            <div class="field">
                                <label for="intake_goals">Goals (optional)</label>
                                <textarea id="intake_goals" name="intake_goals" placeholder="Example: better sleep, fewer meltdowns, calmer mornings"><?php echo htmlspecialchars($_POST['intake_goals'] ?? ''); ?></textarea>
                            </div>
                            <div class="field">
                                <label for="intake_symptoms">Patterns / symptoms (optional)</label>
                                <textarea id="intake_symptoms" name="intake_symptoms" placeholder="Example: nightmares, social anxiety, attention issues"><?php echo htmlspecialchars($_POST['intake_symptoms'] ?? ''); ?></textarea>
                            </div>
                        </div>

                        <div class="field" style="margin-top: 10px;">
                            <label for="intake_context">Context (optional)</label>
                            <textarea id="intake_context" name="intake_context" placeholder="School, home changes, bullying, family events, previous help..."><?php echo htmlspecialchars($_POST['intake_context'] ?? ''); ?></textarea>
                        </div>

                        <div class="grid" style="margin-top: 10px;">
                            <div class="field">
                                <label for="contact_preference">Contact preference</label>
                                <?php $cp = $_POST['contact_preference'] ?? 'in_app'; ?>
                                <select id="contact_preference" name="contact_preference">
                                    <option value="in_app" <?php echo ($cp==='in_app')?'selected':''; ?>>In-app</option>
                                    <option value="email" <?php echo ($cp==='email')?'selected':''; ?>>Email</option>
                                    <option value="phone" <?php echo ($cp==='phone')?'selected':''; ?>>Phone</option>
                                </select>
                            </div>
                            <div class="field">
                                <label for="client_notes">Extra notes (optional)</label>
                                <textarea id="client_notes" name="client_notes" placeholder="Optional"><?php echo htmlspecialchars($_POST['client_notes'] ?? ''); ?></textarea>
                            </div>
                        </div>

                        <div class="actions">
                            <a class="btn btn-secondary" href="kids_professionals.php" style="text-decoration:none;">Back</a>
                            <button class="btn btn-primary" type="submit" name="submit_booking" value="1">Send request</button>
                        </div>

                        <div style="margin-top: 10px; color: var(--text-secondary); font-size: 12.5px; line-height: 1.5;">
                            If you are in immediate danger, contact local emergency services now.
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </main>
</div>

<script>
    document.addEventListener('DOMContentLoaded', function(){
        const professionalId = <?php echo json_encode((int)$professional_user_id); ?>;
        const daySelect = document.getElementById('selected_day');
        const cards = document.getElementById('slot-cards');
        const slotHelp = document.getElementById('slot-help');
        const startInput = document.getElementById('selected_slot_start');
        const endInput = document.getElementById('selected_slot_end');

        const postedDay = <?php echo json_encode((string)($_POST['selected_day'] ?? '')); ?>;
        const postedStart = <?php echo json_encode((string)($_POST['selected_slot_start'] ?? '')); ?>;
        const postedEnd = <?php echo json_encode((string)($_POST['selected_slot_end'] ?? '')); ?>;

        function formatTime(hm){
            const parts = String(hm || '').split(':');
            const h = parseInt(parts[0] || '0', 10);
            const m = parseInt(parts[1] || '0', 10);
            const d = new Date();
            d.setHours(h, m, 0, 0);
            return d.toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' });
        }

        function clearSelection(){
            startInput.value = '';
            endInput.value = '';
            cards.querySelectorAll('.slot-card').forEach(function(btn){
                btn.setAttribute('aria-pressed', 'false');
            });
        }

        function renderSlots(slots){
            cards.innerHTML = '';
            clearSelection();
            if (!slots || !slots.length){
                slotHelp.textContent = 'No available slots for this day.';
                return;
            }
            slotHelp.textContent = 'Choose one available time slot.';
            slots.forEach(function(s){
                const btn = document.createElement('button');
                btn.type = 'button';
                btn.className = 'slot-card';
                btn.dataset.start = s.start;
                btn.dataset.end = s.end;
                btn.setAttribute('aria-pressed', 'false');
                btn.textContent = formatTime(s.start) + ' – ' + formatTime(s.end);
                btn.addEventListener('click', function(){
                    clearSelection();
                    btn.setAttribute('aria-pressed', 'true');
                    startInput.value = s.start;
                    endInput.value = s.end;
                });
                cards.appendChild(btn);
            });
        }

        function loadAvailability(){
            return fetch('professional_availability_api.php?professional_id=' + encodeURIComponent(String(professionalId)))
                .then(function(r){ return r.json(); });
        }

        loadAvailability().then(function(data){
            if (!data || !data.success){
                daySelect.innerHTML = '<option value="">No availability</option>';
                daySelect.disabled = true;
                slotHelp.textContent = 'Availability could not be loaded.';
                return;
            }

            const days = data.days || [];
            if (!days.length){
                daySelect.innerHTML = '<option value="">No available days</option>';
                daySelect.disabled = true;
                slotHelp.textContent = 'This professional has no available time slots right now.';
                return;
            }

            daySelect.disabled = false;
            daySelect.innerHTML = '<option value="">Select a day…</option>';
            days.forEach(function(d){
                const opt = document.createElement('option');
                opt.value = String(d.day);
                opt.textContent = d.label;
                daySelect.appendChild(opt);
            });

            if (postedDay) {
                daySelect.value = postedDay;
            }

            daySelect.addEventListener('change', function(){
                const sel = parseInt(daySelect.value || '0', 10);
                const match = days.find(function(x){ return parseInt(x.day, 10) === sel; });
                renderSlots(match ? (match.slots || []) : []);
            });

            if (daySelect.value) {
                const sel = parseInt(daySelect.value || '0', 10);
                const match = days.find(function(x){ return parseInt(x.day, 10) === sel; });
                renderSlots(match ? (match.slots || []) : []);

                if (postedStart && postedEnd) {
                    cards.querySelectorAll('.slot-card').forEach(function(btn){
                        if (btn.dataset.start === postedStart && btn.dataset.end === postedEnd){
                            btn.click();
                        }
                    });
                }
            }
        }).catch(function(){
            daySelect.innerHTML = '<option value="">No availability</option>';
            daySelect.disabled = true;
            slotHelp.textContent = 'Availability could not be loaded.';
        });
    });
</script>
</body>
</html>
