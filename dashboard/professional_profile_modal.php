<?php
require_once '../config/config.php';

if (!is_logged_in()) {
    http_response_code(403);
    echo 'Not authorized.';
    exit;
}

check_session_timeout();

if (function_exists('ensure_professionals_table')) {
    ensure_professionals_table();
}
if (function_exists('ensure_professional_availability_table')) {
    ensure_professional_availability_table();
}

$professional_id = (int)($_GET['professional_id'] ?? 0);
if ($professional_id <= 0) {
    http_response_code(400);
    echo 'Invalid professional.';
    exit;
}

$db = Database::getInstance();
$conn = $db->getConnection();

$stmt = $conn->prepare("SELECT p.user_id, p.full_name, p.specialization, p.bio, p.consultation_fee, p.years_of_experience, p.languages, p.therapy_approaches, p.works_with_kids, p.verification_status, p.is_accepting_patients
    FROM professionals p
    JOIN users u ON u.user_id = p.user_id
    WHERE u.user_id = ? AND u.user_type = 'professional' AND u.is_active = 1
    LIMIT 1");
if (!$stmt) {
    http_response_code(500);
    echo 'Could not load profile.';
    exit;
}
$stmt->bind_param('i', $professional_id);
$stmt->execute();
$pro = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$pro) {
    http_response_code(404);
    echo 'Professional not found.';
    exit;
}

$name = (string)($pro['full_name'] ?? '');
$spec = (string)($pro['specialization'] ?? '');
$bio = (string)($pro['bio'] ?? '');
$fee = (float)($pro['consultation_fee'] ?? 0);
$yrs = (int)($pro['years_of_experience'] ?? 0);
$lang = (string)($pro['languages'] ?? '');
$approaches = (string)($pro['therapy_approaches'] ?? '');
$kids = (int)($pro['works_with_kids'] ?? 0) === 1;
$verified = (($pro['verification_status'] ?? '') === 'verified');
$accepting = (int)($pro['is_accepting_patients'] ?? 0) === 1;

$availability_rows = [];
$slot_stmt = $conn->prepare('SELECT day_of_week, start_time, end_time FROM professional_availability WHERE professional_id = ? ORDER BY day_of_week ASC, start_time ASC');
if ($slot_stmt) {
    $slot_stmt->bind_param('i', $professional_id);
    $slot_stmt->execute();
    $res = $slot_stmt->get_result();
    while ($row = $res->fetch_assoc()) {
        $availability_rows[] = [
            'day' => (int)($row['day_of_week'] ?? 0),
            'start' => (string)($row['start_time'] ?? ''),
            'end' => (string)($row['end_time'] ?? ''),
        ];
    }
    $slot_stmt->close();
}

function ss_format_time_range(string $start, string $end): string {
    $start = trim($start);
    $end = trim($end);
    $s = DateTime::createFromFormat('H:i:s', $start) ?: DateTime::createFromFormat('H:i', $start);
    $e = DateTime::createFromFormat('H:i:s', $end) ?: DateTime::createFromFormat('H:i', $end);
    if (!$s || !$e) {
        return $start . '–' . $end;
    }
    return $s->format('g:i A') . '–' . $e->format('g:i A');
}

function ss_day_name_modal(int $dayOfWeek): string {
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

?>
<div class="pro-modal">
    <div class="pro-modal-head">
        <div>
            <div class="pro-modal-name"><?php echo htmlspecialchars($name); ?></div>
            <div class="pro-modal-spec"><?php echo htmlspecialchars($spec); ?></div>
        </div>
        <button class="pro-modal-close" type="button" data-close="1">✕</button>
    </div>

    <div class="pro-modal-badges">
        <?php if ($verified): ?><span class="tag ok">Verified</span><?php endif; ?>
        <?php if ($kids): ?><span class="tag">Works with kids</span><?php endif; ?>
        <?php if ($accepting): ?><span class="tag ok">Accepting community members</span><?php else: ?><span class="tag warn">Not accepting</span><?php endif; ?>
    </div>

    <?php if ($bio !== ''): ?>
        <div class="pro-modal-bio"><?php echo nl2br(htmlspecialchars($bio)); ?></div>
    <?php else: ?>
        <div class="pro-modal-bio" style="opacity:.85;">No bio provided yet.</div>
    <?php endif; ?>

    <div class="pro-modal-grid">
        <div class="kv"><div class="k">Fee</div><div class="v">৳<?php echo number_format($fee, 2); ?>/session</div></div>
        <div class="kv"><div class="k">Experience</div><div class="v"><?php echo (int)$yrs; ?> years</div></div>
        <div class="kv"><div class="k">Languages</div><div class="v"><?php echo htmlspecialchars($lang !== '' ? $lang : '—'); ?></div></div>
        <div class="kv"><div class="k">Approaches</div><div class="v"><?php echo htmlspecialchars($approaches !== '' ? $approaches : '—'); ?></div></div>
    </div>

    <div style="margin-top:14px; padding-top:14px; border-top:1px solid var(--border-soft, rgba(235, 244, 239, 0.14));">
        <div style="font-weight:800; margin-bottom:10px;">Availability</div>

        <?php if (count($availability_rows) === 0): ?>
            <div style="opacity:.85;">No availability posted yet.</div>
        <?php else: ?>
            <?php
                $byDay = [];
                foreach ($availability_rows as $r) {
                    $day = (int)($r['day'] ?? 0);
                    if ($day < 1 || $day > 7) { continue; }
                    $byDay[$day] = $byDay[$day] ?? [];
                    $byDay[$day][] = ss_format_time_range((string)$r['start'], (string)$r['end']);
                }
            ?>
            <div style="display:grid; grid-template-columns: 1fr; gap:8px;">
                <?php for ($d = 1; $d <= 7; $d++): ?>
                    <?php if (!isset($byDay[$d]) || count($byDay[$d]) === 0) { continue; } ?>
                    <div style="display:flex; gap:10px; align-items:flex-start;">
                        <div style="min-width:100px; opacity:.9; font-weight:700;"><?php echo htmlspecialchars(ss_day_name_modal($d)); ?></div>
                        <div style="opacity:.92;"><?php echo htmlspecialchars(implode(', ', $byDay[$d])); ?></div>
                    </div>
                <?php endfor; ?>
            </div>
        <?php endif; ?>
    </div>
</div>
