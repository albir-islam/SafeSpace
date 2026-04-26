<?php
require_once '../config/config.php';

if (!is_logged_in()) {
    redirect('../auth/login.php');
}

check_session_timeout();

// Booking is for community members only.
if (function_exists('is_professional') && is_professional()) {
    set_flash_message('info', 'Booking is available for community member accounts.');
    redirect('index.php');
}

if (function_exists('ensure_professionals_table')) {
    ensure_professionals_table();
}
if (function_exists('seed_professionals_demo_data_if_empty')) {
    seed_professionals_demo_data_if_empty();
}
if (function_exists('ensure_professional_sessions_table')) {
    ensure_professional_sessions_table();
}

$user_id = (int)(get_user_id() ?? 0);
$professional_user_id = (int)($_GET['professional_id'] ?? 0);

$db = Database::getInstance();
$conn = $db->getConnection();

// Load professional
$professional = null;
if ($professional_user_id > 0) {
    $stmt = $conn->prepare("SELECT p.user_id, p.full_name, p.specialization, p.bio, p.consultation_fee, p.languages, p.years_of_experience, p.degree, p.degree_type, p.education_institution, p.works_with_kids, p.is_accepting_patients, p.verification_status
        FROM professionals p
        JOIN users u ON u.user_id = p.user_id
        WHERE p.user_id = ? AND u.is_active = 1 AND u.user_type = 'professional'");
    if ($stmt) {
        $stmt->bind_param('i', $professional_user_id);
        $stmt->execute();
        $professional = $stmt->get_result()->fetch_assoc() ?: null;
        $stmt->close();
    }
}

if (!$professional) {
    set_flash_message('error', 'Professional not found.');
    redirect('professionals.php');
}

if ((int)($professional['is_accepting_patients'] ?? 0) !== 1) {
    set_flash_message('error', 'This professional is not currently accepting new clients.');
    redirect('professionals.php');
}

$errors = [];
$success = '';

$consultation_fee_taka = (float)($professional['consultation_fee'] ?? 0);
if ($consultation_fee_taka < 0) {
    $consultation_fee_taka = 0;
}
$required_points_for_fee = (int)ceil($consultation_fee_taka * 100);

$user_points_balance = 0;
if (function_exists('ss_points_ensure_row') && function_exists('ss_points_get_total')) {
    ss_points_ensure_row((int)$user_id);
    $user_points_balance = ss_points_get_total((int)$user_id);
}

// Prefill support (GET -> initial values)
$__prefill = [
    'primary_concern' => (string)($_GET['primary_concern'] ?? ''),
    'risk_level' => (string)($_GET['risk_level'] ?? 'low'),
    'preferred_session_type' => (string)($_GET['preferred_session_type'] ?? 'video'),
    'preferred_duration_minutes' => (string)($_GET['preferred_duration_minutes'] ?? '50'),
];

// Handle submission
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['submit_booking'])) {
    $primary_concern = sanitize_input($_POST['primary_concern'] ?? '');
    $risk_level = sanitize_input($_POST['risk_level'] ?? 'low');
    $preferred_session_type = sanitize_input($_POST['preferred_session_type'] ?? 'video');
    $preferred_duration_minutes = (int)($_POST['preferred_duration_minutes'] ?? 50);
    $preferred_time_of_day = sanitize_input($_POST['preferred_time_of_day'] ?? '');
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

    $preferred_days = $_POST['preferred_days'] ?? [];
    if (!is_array($preferred_days)) {
        $preferred_days = [];
    }
    $preferred_days = array_values(array_filter(array_map('sanitize_input', $preferred_days)));
    $preferred_days_str = implode(', ', $preferred_days);

    if ($primary_concern === '') {
        $errors[] = 'Please tell us what you want help with.';
    }

    $allowed_risk = ['low','medium','high','critical'];
    if (!in_array($risk_level, $allowed_risk, true)) {
        $risk_level = 'low';
    }

    $allowed_type = ['call','video'];
    if (!in_array($preferred_session_type, $allowed_type, true)) {
        $preferred_session_type = 'video';
    }

    $allowed_duration = [30, 45, 50, 60, 75, 90];
    if (!in_array($preferred_duration_minutes, $allowed_duration, true)) {
        $preferred_duration_minutes = 50;
    }

    $allowed_contact = ['in_app','email','phone'];
    if (!in_array($contact_preference, $allowed_contact, true)) {
        $contact_preference = 'in_app';
    }

    if (empty($errors)) {
        $points_reserved = 0;
        $payment_status = 'unpaid';

        if ($payment_method === 'points') {
            $points_reserved = max(0, (int)$required_points_for_fee);
            if ($points_reserved > 0) {
                if (!function_exists('ss_points_try_spend') || !ss_points_try_spend((int)$user_id, (int)$points_reserved)) {
                    $errors[] = 'Not enough points to pay for this session. Please choose another method or earn more points.';
                } else {
                    $payment_status = 'reserved';
                }
            } else {
                $payment_status = 'paid';
            }
        }

        if (!empty($errors)) {
            // Refund on validation failure after reservation.
            if ($payment_method === 'points' && $points_reserved > 0 && function_exists('ss_points_add')) {
                ss_points_add((int)$user_id, (int)$points_reserved);
            }
        }

        if (!empty($errors)) {
            // fallthrough to show errors
        } else {
        $alias = function_exists('professional_client_alias') ? professional_client_alias($user_id) : ('Client-' . $user_id);

        $ins = $conn->prepare("INSERT INTO professional_sessions
            (professional_user_id, client_user_id, client_alias, status, primary_concern, risk_level, preferred_session_type, preferred_duration_minutes, is_emergency, intake_problem, intake_goals, intake_symptoms, intake_context, preferred_days, preferred_time_of_day, contact_preference, client_notes, payment_method, payment_status, payment_amount_taka, payment_points)
            VALUES
            (?, ?, ?, 'requested', ?, ?, ?, ?, 0, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");

        if ($ins) {
            $ins->bind_param(
                'iissssissssssssssdi',
                $professional_user_id,
                $user_id,
                $alias,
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
                $contact_preference,
                $client_notes,
                $payment_method,
                $payment_status,
                $consultation_fee_taka,
                $points_reserved
            );

            if (@$ins->execute()) {
                $session_id = (int)$conn->insert_id;
                $success = 'Session request submitted. The professional will review it.';

                if (function_exists('add_notification')) {
                    $msg = 'New session request from ' . $alias . '. Concern: ' . $primary_concern;
                    add_notification($professional_user_id, 'session_request', 'New session request', $msg, 'system', 'high', true);
                }

                // Optional: also notify the client
                if (function_exists('add_notification')) {
                    add_notification($user_id, 'session_request', 'Request sent', 'Your session request has been sent. You can check status in Professionals.', 'system', 'low', false);
                }

                // Redirect to keep refresh-safe
                redirect('professionals.php?requested=1&session_id=' . $session_id);
            } else {
                // Refund points if we reserved them but couldn't create the session.
                if ($payment_method === 'points' && $points_reserved > 0 && function_exists('ss_points_add')) {
                    ss_points_add((int)$user_id, (int)$points_reserved);
                }
                $errors[] = 'Could not submit your request. Please try again.';
            }
            $ins->close();
        } else {
            if ($payment_method === 'points' && $points_reserved > 0 && function_exists('ss_points_add')) {
                ss_points_add((int)$user_id, (int)$points_reserved);
            }
            $errors[] = 'Booking is not available right now.';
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
    <title>Book Session | Safe Space</title>
    <link rel="stylesheet" href="../assets/css/styles.css">
    <link rel="stylesheet" href="includes/dashboard-layout.css">
    <style>
        .wrap { max-width: 900px; margin: 0 auto; }
        .card { background: rgba(255,255,255,0.92); border: 1px solid rgba(12,27,51,0.10); border-radius: 18px; box-shadow: 0 18px 45px rgba(12,27,51,0.12); padding: 18px; }
        .pro-head { display:flex; align-items:flex-start; justify-content:space-between; gap: 14px; flex-wrap: wrap; }
        .pro-name { margin: 0; font-size: 18px; font-weight: 1000; }
        .pro-meta { margin-top: 6px; color: var(--text-secondary); }
        .pill { display:inline-flex; align-items:center; gap: 8px; padding: 8px 10px; border-radius: 999px; border: 1px solid rgba(12,27,51,0.10); background: rgba(255,255,255,0.60); font-weight: 800; font-size: 12px; color: rgba(12,27,51,0.80); }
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
        .msg.success { background: rgba(127,175,163,0.18); border: 1px solid rgba(127,175,163,0.28); }
        @media (max-width: 900px){ .grid{ grid-template-columns: 1fr; } }
    </style>
</head>
<body>
<div class="dashboard-wrapper">
    <?php include 'includes/sidebar.php'; ?>

    <main class="main-content">
        <div class="top-bar">
            <h2 style="margin:0; font-size:18px; color: var(--shell-text, rgba(255,255,255,0.92));">Book a Session</h2>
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
                <?php elseif ($success !== ''): ?>
                    <div class="msg success"><?php echo htmlspecialchars($success); ?></div>
                <?php endif; ?>

                <div class="card">
                    <div class="pro-head">
                        <div>
                            <p class="pro-name"><?php echo htmlspecialchars((string)$professional['full_name']); ?></p>
                            <div class="pro-meta">
                                <?php echo htmlspecialchars((string)$professional['specialization']); ?>
                                <?php if (($professional['verification_status'] ?? '') === 'verified'): ?> • Verified<?php endif; ?>
                            </div>
                            <?php if (!empty($professional['bio'])): ?>
                                <div class="pro-meta" style="margin-top: 8px; line-height: 1.6;">
                                    <?php echo nl2br(htmlspecialchars((string)$professional['bio'])); ?>
                                </div>
                            <?php endif; ?>
                        </div>
                        <div style="display:flex; gap: 8px; flex-wrap: wrap; justify-content:flex-end;">
                            <span class="pill">💳 Fee: <?php echo number_format((float)($professional['consultation_fee'] ?? 0), 2); ?></span>
                            <span class="pill">🧠 Exp: <?php echo (int)($professional['years_of_experience'] ?? 0); ?> yrs</span>
                        </div>
                    </div>

                    <form method="POST" style="margin-top: 14px;">
                        <div class="grid">
                            <div class="field">
                                <label for="primary_concern">What do you want help with?</label>
                                <input id="primary_concern" name="primary_concern" placeholder="Example: anxiety, stress, panic, relationship issues" value="<?php echo htmlspecialchars($_POST['primary_concern'] ?? ($__prefill['primary_concern'] ?? '')); ?>" required>
                            </div>

                            <div class="field">
                                <label for="risk_level">Urgency / risk level</label>
                                <select id="risk_level" name="risk_level">
                                    <?php $rv = $_POST['risk_level'] ?? ($__prefill['risk_level'] ?? 'low'); ?>
                                    <option value="low" <?php echo ($rv==='low')?'selected':''; ?>>Low</option>
                                    <option value="medium" <?php echo ($rv==='medium')?'selected':''; ?>>Medium</option>
                                    <option value="high" <?php echo ($rv==='high')?'selected':''; ?>>High</option>
                                    <option value="critical" <?php echo ($rv==='critical')?'selected':''; ?>>Critical (Emergency)</option>
                                </select>
                            </div>

                            <div class="field">
                                <label for="preferred_session_type">Preferred session type</label>
                                <?php $tv = $_POST['preferred_session_type'] ?? ($__prefill['preferred_session_type'] ?? 'video'); ?>
                                <select id="preferred_session_type" name="preferred_session_type">
                                    <option value="video" <?php echo ($tv==='video')?'selected':''; ?>>Video</option>
                                    <option value="call" <?php echo ($tv==='call')?'selected':''; ?>>Call</option>
                                </select>
                            </div>

                            <div class="field">
                                <label for="preferred_duration_minutes">Preferred duration</label>
                                <?php $dv = (int)($_POST['preferred_duration_minutes'] ?? (int)($__prefill['preferred_duration_minutes'] ?? 50)); ?>
                                <select id="preferred_duration_minutes" name="preferred_duration_minutes">
                                    <?php foreach ([30,45,50,60,75,90] as $d): ?>
                                        <option value="<?php echo (int)$d; ?>" <?php echo ($dv===$d)?'selected':''; ?>><?php echo (int)$d; ?> minutes</option>
                                    <?php endforeach; ?>
                                </select>
                            </div>

                            <div class="field">
                                <label for="payment_method">Payment method</label>
                                <?php $pm = $_POST['payment_method'] ?? 'taka'; ?>
                                <select id="payment_method" name="payment_method">
                                    <option value="taka" <?php echo ($pm==='taka')?'selected':''; ?>>Pay in Taka</option>
                                    <option value="points" <?php echo ($pm==='points')?'selected':''; ?>>Pay with Points (100 points = 1 taka)</option>
                                </select>
                                <div style="margin-top: 6px; color: var(--text-secondary); font-size: 12.5px; line-height: 1.5;">
                                    Fee: <?php echo number_format((float)$consultation_fee_taka, 2); ?> taka •
                                    Points needed: <?php echo (int)$required_points_for_fee; ?> •
                                    Your points: <?php echo (int)$user_points_balance; ?>
                                </div>
                            </div>
                        </div>

                        <div class="grid" style="margin-top: 10px;">
                            <div class="field">
                                <label>Preferred days</label>
                                <?php $pd = $_POST['preferred_days'] ?? []; if (!is_array($pd)) $pd = []; ?>
                                <div class="days">
                                    <?php foreach (['Mon','Tue','Wed','Thu','Fri','Sat','Sun'] as $d): ?>
                                        <label class="day"><input type="checkbox" name="preferred_days[]" value="<?php echo $d; ?>" <?php echo in_array($d, $pd, true) ? 'checked' : ''; ?>> <?php echo $d; ?></label>
                                    <?php endforeach; ?>
                                </div>
                            </div>
                            <div class="field">
                                <label for="preferred_time_of_day">Preferred time of day</label>
                                <?php $tod = $_POST['preferred_time_of_day'] ?? ''; ?>
                                <select id="preferred_time_of_day" name="preferred_time_of_day">
                                    <option value="" <?php echo ($tod==='')?'selected':''; ?>>No preference</option>
                                    <option value="morning" <?php echo ($tod==='morning')?'selected':''; ?>>Morning</option>
                                    <option value="afternoon" <?php echo ($tod==='afternoon')?'selected':''; ?>>Afternoon</option>
                                    <option value="evening" <?php echo ($tod==='evening')?'selected':''; ?>>Evening</option>
                                </select>
                            </div>
                        </div>

                        <div class="field" style="margin-top: 10px;">
                            <label for="intake_problem">Tell us more about the problem</label>
                            <textarea id="intake_problem" name="intake_problem" placeholder="What’s been going on? When did it start? What triggers it?" required><?php echo htmlspecialchars($_POST['intake_problem'] ?? ''); ?></textarea>
                        </div>

                        <div class="grid" style="margin-top: 10px;">
                            <div class="field">
                                <label for="intake_goals">What are your goals?</label>
                                <textarea id="intake_goals" name="intake_goals" placeholder="Example: reduce panic attacks, sleep better, manage stress"><?php echo htmlspecialchars($_POST['intake_goals'] ?? ''); ?></textarea>
                            </div>
                            <div class="field">
                                <label for="intake_symptoms">Symptoms / patterns</label>
                                <textarea id="intake_symptoms" name="intake_symptoms" placeholder="Example: racing thoughts, low energy, irritability"><?php echo htmlspecialchars($_POST['intake_symptoms'] ?? ''); ?></textarea>
                            </div>
                        </div>

                        <div class="field" style="margin-top: 10px;">
                            <label for="intake_context">Context (optional)</label>
                            <textarea id="intake_context" name="intake_context" placeholder="Anything important: school/work, family, medical context, previous therapy experience..."><?php echo htmlspecialchars($_POST['intake_context'] ?? ''); ?></textarea>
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
                                <label for="client_notes">Any extra notes for the professional?</label>
                                <textarea id="client_notes" name="client_notes" placeholder="Optional"><?php echo htmlspecialchars($_POST['client_notes'] ?? ''); ?></textarea>
                            </div>
                        </div>

                        <div class="actions">
                            <a class="btn btn-secondary" href="professionals.php" style="text-decoration:none;">Back</a>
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
</body>
</html>
