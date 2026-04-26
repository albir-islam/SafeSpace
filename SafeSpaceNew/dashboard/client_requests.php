<?php
require_once '../config/config.php';

if (!is_logged_in()) {
    redirect('../auth/login.php');
}

check_session_timeout();

// Professional-only.
if (!function_exists('is_professional') || !is_professional()) {
    redirect('index.php');
}

$user_id = get_user_id();
$db = Database::getInstance();
$conn = $db->getConnection();

if (function_exists('ensure_professionals_table')) {
    ensure_professionals_table();
}
if (function_exists('ensure_professional_sessions_table')) {
    ensure_professional_sessions_table();
}

// Workflow actions (accept/decline/complete/cancel/no-show/update_notes)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['session_action'], $_POST['session_id'])) {
    $session_id = (int)($_POST['session_id'] ?? 0);
    $action = (string)($_POST['session_action'] ?? '');

    if ($session_id > 0) {
        $session_payment = null;
        $sel = $conn->prepare("SELECT client_user_id, payment_method, payment_status, payment_points FROM professional_sessions WHERE session_id = ? AND professional_user_id = ? LIMIT 1");
        if ($sel) {
            $sel->bind_param('ii', $session_id, $user_id);
            $sel->execute();
            $session_payment = $sel->get_result()->fetch_assoc() ?: null;
            $sel->close();
        }

        $allowed = ['accept', 'decline', 'complete', 'cancel', 'no_show', 'update_notes'];
        if (in_array($action, $allowed, true)) {
            if ($action === 'update_notes') {
                $private_notes = sanitize_input($_POST['private_notes'] ?? '');
                $risk_assessment = sanitize_input($_POST['risk_assessment'] ?? 'low');
                $follow_up_required = isset($_POST['follow_up_required']) ? 1 : 0;
                $scheduled_at = trim((string)($_POST['scheduled_at'] ?? ''));
                $scheduled_at_val = ($scheduled_at !== '') ? date('Y-m-d H:i:s', strtotime($scheduled_at)) : null;

                $upd = $conn->prepare("UPDATE professional_sessions SET private_notes = ?, risk_assessment = ?, follow_up_required = ?, scheduled_at = COALESCE(?, scheduled_at) WHERE session_id = ? AND professional_user_id = ?");
                if ($upd) {
                    $upd->bind_param('ssisii', $private_notes, $risk_assessment, $follow_up_required, $scheduled_at_val, $session_id, $user_id);
                    $upd->execute();
                    $upd->close();
                    set_flash_message('success', 'Session notes updated.');
                }
            } else {
                $map = [
                    'accept' => 'accepted',
                    'decline' => 'declined',
                    'complete' => 'completed',
                    'cancel' => 'cancelled',
                    'no_show' => 'no_show'
                ];
                $new_status = $map[$action] ?? null;
                if ($new_status) {
                    $upd = $conn->prepare("UPDATE professional_sessions SET status = ? WHERE session_id = ? AND professional_user_id = ?");
                    if ($upd) {
                        $upd->bind_param('sii', $new_status, $session_id, $user_id);
                        $upd->execute();
                        $upd->close();
                        set_flash_message('success', 'Session updated.');
                    }

                    // Payment side-effects (points reservations)
                    if ($session_payment && (($session_payment['payment_method'] ?? '') === 'points')) {
                        $p_status = (string)($session_payment['payment_status'] ?? '');
                        $p_points = (int)($session_payment['payment_points'] ?? 0);
                        $client_user_id = (int)($session_payment['client_user_id'] ?? 0);

                        if ($new_status === 'accepted' && $p_status === 'reserved') {
                            $pupd = $conn->prepare("UPDATE professional_sessions SET payment_status = 'paid' WHERE session_id = ? AND professional_user_id = ?");
                            if ($pupd) {
                                $pupd->bind_param('ii', $session_id, $user_id);
                                $pupd->execute();
                                $pupd->close();
                            }
                        } elseif (in_array($new_status, ['declined', 'cancelled'], true) && $p_status === 'reserved' && $p_points > 0 && $client_user_id > 0) {
                            if (function_exists('ss_points_add')) {
                                ss_points_add($client_user_id, $p_points);
                            }
                            $pupd = $conn->prepare("UPDATE professional_sessions SET payment_status = 'refunded' WHERE session_id = ? AND professional_user_id = ?");
                            if ($pupd) {
                                $pupd->bind_param('ii', $session_id, $user_id);
                                $pupd->execute();
                                $pupd->close();
                            }
                        }
                    }
                }
            }
        }
    }

    redirect('client_requests.php');
}

// Fetch queue
$my_session_requests = [];
$my_upcoming_sessions = [];
$req_stmt = $conn->prepare("SELECT session_id, client_user_id, client_alias, child_id, is_kids_session, primary_concern, risk_level, preferred_session_type, preferred_duration_minutes, preferred_days, preferred_time_of_day, contact_preference, is_emergency, scheduled_at, status, intake_problem, intake_goals, intake_symptoms, intake_context, client_notes, private_notes, risk_assessment, follow_up_required, payment_method, payment_status, payment_amount_taka, payment_points, created_at
    FROM professional_sessions
    WHERE professional_user_id = ? AND status IN ('requested','accepted')
    ORDER BY (status='requested') DESC, COALESCE(scheduled_at, created_at) ASC
    LIMIT 30");
if ($req_stmt) {
    $req_stmt->bind_param('i', $user_id);
    $req_stmt->execute();
    $rows = $req_stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    foreach ($rows as $r) {
        if (($r['status'] ?? '') === 'requested') {
            $my_session_requests[] = $r;
        } else {
            $my_upcoming_sessions[] = $r;
        }
    }
    $req_stmt->close();
}

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Client Requests | Safe Space</title>
    <link rel="stylesheet" href="../assets/css/styles.css">
    <link rel="stylesheet" href="includes/dashboard-layout.css">
    <style>
        .page { max-width: 1200px; margin: 0 auto; padding: 2rem 1rem; }
        .header { background: linear-gradient(135deg, var(--primary-color), var(--secondary-color)); color: white; padding: 2rem; border-radius: var(--radius-lg); margin-bottom: 2rem; }
        .header h1 { font-size: 2rem; margin-bottom: 0.5rem; }
        .card { background: var(--bg-card, #fff); border-radius: var(--radius-lg); padding: 1.5rem; box-shadow: var(--shadow-sm); margin-bottom: 1rem; }
        .card h3 { margin: 0 0 10px; }
        .row { display:flex; gap: 10px; flex-wrap: wrap; align-items:center; }
        .muted { color: var(--text-secondary); }
        .divider { height: 1px; background: var(--border-soft, #E6DFD5); margin: 14px 0; }
    </style>
</head>
<body>
<div class="dashboard-wrapper">
    <?php include 'includes/sidebar.php'; ?>

    <main class="main-content">
        <div class="top-bar">
            <h2 style="margin: 0; font-size: 18px; color: var(--shell-text, rgba(255,255,255,0.92));">Client Requests</h2>
            <div class="top-bar-right">
                <a class="top-bar-btn" href="availability.php">Availability</a>
                <a class="top-bar-btn" href="notifications.php">Notifications</a>
            </div>
        </div>

        <div class="content-area">
            <div class="page">
                <div class="header">
                    <h1>Client Requests</h1>
                    <p>Review requests, schedule sessions, and keep private notes.</p>
                </div>

                <div class="card">
                    <h3>New Requests (<?php echo (int)count($my_session_requests); ?>)</h3>
                    <?php if (count($my_session_requests) === 0): ?>
                        <div class="muted">No new requests right now.</div>
                    <?php endif; ?>

                    <?php foreach ($my_session_requests as $s): ?>
                        <div class="divider"></div>
                        <div>
                            <strong><?php echo htmlspecialchars($s['client_alias'] ?? 'Client'); ?></strong>
                            <span class="muted">• Risk: <?php echo htmlspecialchars($s['risk_level'] ?? 'low'); ?></span>
                            <?php if (!empty($s['primary_concern'])): ?>
                                <span class="muted">• Concern: <?php echo htmlspecialchars($s['primary_concern']); ?></span>
                            <?php endif; ?>
                            <?php if (!empty($s['is_kids_session'])): ?>
                                <span class="muted">• Kids session</span>
                            <?php endif; ?>
                            <?php if (!empty($s['is_emergency'])): ?>
                                <span class="muted">• Emergency</span>
                            <?php endif; ?>

                            <?php if (!empty($s['payment_method'])): ?>
                                <div class="muted" style="margin-top: 6px;">
                                    Payment: <?php echo htmlspecialchars((string)$s['payment_method']); ?>
                                    <?php if (!empty($s['payment_status'])): ?> • <?php echo htmlspecialchars((string)$s['payment_status']); ?><?php endif; ?>
                                    <?php if (($s['payment_method'] ?? '') === 'points' && !empty($s['payment_points'])): ?> • <?php echo (int)$s['payment_points']; ?> pts<?php endif; ?>
                                    <?php if (($s['payment_method'] ?? '') === 'taka' && !empty($s['payment_amount_taka'])): ?> • <?php echo htmlspecialchars(number_format((float)$s['payment_amount_taka'], 2)); ?> taka<?php endif; ?>
                                </div>
                            <?php endif; ?>

                            <?php if (!empty($s['intake_problem'])): ?>
                                <div style="margin-top: 10px;" class="muted">
                                    <strong style="color: var(--text-primary);">Intake:</strong>
                                    <?php echo htmlspecialchars(mb_strimwidth((string)$s['intake_problem'], 0, 220, '…')); ?>
                                </div>
                            <?php endif; ?>

                            <div class="row" style="margin-top: 12px;">
                                <?php if (!empty($s['is_kids_session'])): ?>
                                    <a class="btn btn-secondary btn-small" style="text-decoration:none;" href="kids_session_client_view.php?session_id=<?php echo (int)($s['session_id'] ?? 0); ?>">View Kid Profile</a>
                                <?php else: ?>
                                    <a class="btn btn-secondary btn-small" style="text-decoration:none;" href="profile.php?user_id=<?php echo (int)($s['client_user_id'] ?? 0); ?>&session_id=<?php echo (int)($s['session_id'] ?? 0); ?>">View Client Profile</a>
                                <?php endif; ?>

                                <form method="POST" style="margin:0;">
                                    <input type="hidden" name="session_id" value="<?php echo (int)($s['session_id'] ?? 0); ?>">
                                    <input type="hidden" name="session_action" value="accept">
                                    <button type="submit" class="btn btn-primary btn-small">Accept</button>
                                </form>

                                <form method="POST" style="margin:0;">
                                    <input type="hidden" name="session_id" value="<?php echo (int)($s['session_id'] ?? 0); ?>">
                                    <input type="hidden" name="session_action" value="decline">
                                    <button type="submit" class="btn btn-secondary btn-small">Decline</button>
                                </form>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>

                <div class="card">
                    <h3>Upcoming / Active (<?php echo (int)count($my_upcoming_sessions); ?>)</h3>
                    <?php if (count($my_upcoming_sessions) === 0): ?>
                        <div class="muted">No accepted sessions yet.</div>
                    <?php endif; ?>

                    <?php foreach ($my_upcoming_sessions as $s): ?>
                        <div class="divider"></div>
                        <div>
                            <strong><?php echo htmlspecialchars($s['client_alias'] ?? 'Client'); ?></strong>
                            <span class="muted">• Status: <?php echo htmlspecialchars($s['status'] ?? 'accepted'); ?></span>
                            <?php if (!empty($s['scheduled_at'])): ?>
                                <span class="muted">• Scheduled: <?php echo htmlspecialchars(date('M j, Y g:i A', strtotime($s['scheduled_at']))); ?></span>
                            <?php endif; ?>
                            <?php if (!empty($s['is_kids_session'])): ?>
                                <span class="muted">• Kids session</span>
                            <?php endif; ?>

                            <div class="row" style="margin-top: 12px;">
                                <?php if (!empty($s['is_kids_session'])): ?>
                                    <a class="btn btn-secondary btn-small" style="text-decoration:none;" href="kids_session_client_view.php?session_id=<?php echo (int)($s['session_id'] ?? 0); ?>">View Kid Profile</a>
                                <?php else: ?>
                                    <a class="btn btn-secondary btn-small" style="text-decoration:none;" href="profile.php?user_id=<?php echo (int)($s['client_user_id'] ?? 0); ?>&session_id=<?php echo (int)($s['session_id'] ?? 0); ?>">View Client Profile</a>
                                <?php endif; ?>
                            </div>

                            <form method="POST" style="margin: 12px 0 0; display:grid; gap: 10px;">
                                <input type="hidden" name="session_id" value="<?php echo (int)($s['session_id'] ?? 0); ?>">
                                <input type="hidden" name="session_action" value="update_notes">
                                <input type="datetime-local" name="scheduled_at" class="filter-input" style="max-width: 320px;" value="<?php echo !empty($s['scheduled_at']) ? htmlspecialchars(date('Y-m-d\TH:i', strtotime($s['scheduled_at']))) : ''; ?>">
                                <textarea name="private_notes" class="filter-input" style="min-height: 90px;" placeholder="Private professional notes..."><?php echo htmlspecialchars($s['private_notes'] ?? ''); ?></textarea>
                                <select name="risk_assessment" class="filter-input" style="max-width: 250px;">
                                    <option value="low" <?php echo (($s['risk_assessment'] ?? 'low') === 'low') ? 'selected' : ''; ?>>Risk assessment: low</option>
                                    <option value="medium" <?php echo (($s['risk_assessment'] ?? '') === 'medium') ? 'selected' : ''; ?>>Risk assessment: medium</option>
                                    <option value="high" <?php echo (($s['risk_assessment'] ?? '') === 'high') ? 'selected' : ''; ?>>Risk assessment: high</option>
                                    <option value="critical" <?php echo (($s['risk_assessment'] ?? '') === 'critical') ? 'selected' : ''; ?>>Risk assessment: critical</option>
                                </select>
                                <label style="display:flex; align-items:center; gap: 10px; color: var(--text-secondary); font-size: 0.95rem;">
                                    <input type="checkbox" name="follow_up_required" <?php echo !empty($s['follow_up_required']) ? 'checked' : ''; ?>> Follow-up recommended
                                </label>
                                <button type="submit" class="btn btn-secondary btn-small" style="justify-self:start;">Save Notes</button>
                            </form>

                            <div class="row" style="margin-top: 12px;">
                                <form method="POST" style="margin:0;">
                                    <input type="hidden" name="session_id" value="<?php echo (int)($s['session_id'] ?? 0); ?>">
                                    <input type="hidden" name="session_action" value="complete">
                                    <button type="submit" class="btn btn-primary btn-small">Mark Completed</button>
                                </form>
                                <form method="POST" style="margin:0;">
                                    <input type="hidden" name="session_id" value="<?php echo (int)($s['session_id'] ?? 0); ?>">
                                    <input type="hidden" name="session_action" value="cancel">
                                    <button type="submit" class="btn btn-secondary btn-small">Cancel</button>
                                </form>
                                <form method="POST" style="margin:0;">
                                    <input type="hidden" name="session_id" value="<?php echo (int)($s['session_id'] ?? 0); ?>">
                                    <input type="hidden" name="session_action" value="no_show">
                                    <button type="submit" class="btn btn-secondary btn-small">No-show</button>
                                </form>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>

            </div>
        </div>
    </main>
</div>
</body>
</html>
