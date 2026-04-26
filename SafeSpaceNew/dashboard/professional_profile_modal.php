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
</div>
