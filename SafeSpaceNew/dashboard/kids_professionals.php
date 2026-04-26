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

$db = Database::getInstance();
$conn = $db->getConnection();

$rows = [];
$stmt = $conn->prepare("SELECT p.user_id, p.full_name, p.specialization, p.bio, p.consultation_fee, p.years_of_experience, p.languages, p.verification_status, p.is_accepting_patients
    FROM professionals p
    JOIN users u ON u.user_id = p.user_id
    WHERE u.user_type = 'professional' AND u.is_active = 1 AND p.works_with_kids = 1
    ORDER BY (p.verification_status = 'verified') DESC, p.full_name ASC");
if ($stmt) {
    $stmt->execute();
    $res = $stmt->get_result();
    while ($r = $res->fetch_assoc()) {
        $rows[] = $r;
    }
    $stmt->close();
}

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Kids Professionals | Safe Space</title>
    <link rel="stylesheet" href="../assets/css/styles.css">
    <link rel="stylesheet" href="includes/dashboard-layout.css">
    <link rel="stylesheet" href="includes/kids-ui.css">
    <style>
        .grid { display:grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 12px; }
        .card { background: #FFFDF5; border: 1px solid rgba(96, 108, 56, 0.20); border-radius: 16px; padding: 16px; box-shadow: 0 10px 30px rgba(40, 54, 24, 0.06); }
        .name { font-weight: 900; margin:0; color: #283618; }
        .spec { color: #606C38; font-weight: 800; margin-top: 6px; }
        .meta { color: rgba(40, 54, 24, 0.75); margin-top: 8px; font-size: 13px; }
        .actions { display:flex; gap: 10px; flex-wrap: wrap; margin-top: 12px; }
        .btn-link { text-decoration:none; display:inline-flex; align-items:center; justify-content:center; padding: 10px 12px; border-radius: 12px; font-weight: 900; }
        .btn-primary { background: #606C38; color: #FEFAE0; border: 1px solid rgba(96, 108, 56, 0.20); }
        .btn-secondary { background: rgba(254, 250, 224, 0.75); color: #283618; border: 1px solid rgba(96, 108, 56, 0.18); }

        /* Professional modal */
        .pro-modal-overlay { position: fixed; inset: 0; background: rgba(40, 54, 24, 0.55); display:none; align-items:center; justify-content:center; padding: 18px; z-index: 9999; }
        .pro-modal-shell { width: min(820px, 100%); max-height: 86vh; overflow:auto; background: #FFFDF5; border: 1px solid rgba(96, 108, 56, 0.20); border-radius: 16px; box-shadow: 0 24px 70px rgba(40, 54, 24, 0.35); }
        .pro-modal { padding: 16px; }
        .pro-modal-head { display:flex; align-items:flex-start; justify-content:space-between; gap: 12px; }
        .pro-modal-name { font-size: 1.25rem; font-weight: 900; color: #283618; }
        .pro-modal-spec { color: rgba(40, 54, 24, 0.75); margin-top: 2px; }
        .pro-modal-close { border: 1px solid rgba(96, 108, 56, 0.20); background: rgba(254, 250, 224, 0.85); border-radius: 10px; padding: 6px 10px; font-weight: 900; cursor:pointer; color: #283618; }
        .pro-modal-badges { display:flex; gap: 10px; flex-wrap: wrap; margin-top: 12px; }
        .tag { display:inline-flex; align-items:center; gap: 8px; padding: 6px 10px; border-radius: 999px; font-weight: 800; font-size: 12px; border: 1px solid rgba(96, 108, 56, 0.18); background: rgba(96, 108, 56, 0.08); color: #283618; }
        .tag.ok { background: rgba(96, 108, 56, 0.18); border-color: rgba(96, 108, 56, 0.35); color: #283618; }
        .tag.warn { background: rgba(40, 54, 24, 0.14); border-color: rgba(40, 54, 24, 0.28); color: #283618; }
        .pro-modal-bio { margin-top: 12px; color: rgba(40, 54, 24, 0.75); line-height: 1.65; }
        .pro-modal-grid { margin-top: 14px; display:grid; grid-template-columns: repeat(auto-fit, minmax(180px, 1fr)); gap: 12px; }
        .kv { border: 1px solid rgba(96, 108, 56, 0.20); border-radius: 12px; padding: 10px 12px; background: rgba(254, 250, 224, 0.55); }
        .kv .k { font-size: 12px; font-weight: 800; color: rgba(40, 54, 24, 0.75); }
        .kv .v { margin-top: 3px; font-weight: 800; color: #283618; }
        @media (max-width: 980px){ .grid{ grid-template-columns: 1fr; } }
    </style>
</head>
<body class="kids-app-bg">
<div class="dashboard-wrapper">
    <?php include 'includes/sidebar.php'; ?>

    <main class="main-content">
        <div class="top-bar">
            <h2 style="margin:0; font-size:18px; color: var(--shell-text, rgba(255,255,255,0.92));">Kids Professionals</h2>
            <div class="top-bar-right"></div>
        </div>

        <div class="content-area">
            <div class="kids-page">
                <?php
                    $kids_intro_title = 'Kids Professionals';
                    $kids_intro_subtitle = 'Pick a kids-friendly professional and book a session.';
                    $kids_intro_badges = ['🧑‍⚕️ Verified professionals', '🧒 Works with kids', '📅 Request a session'];
                    include __DIR__ . '/includes/kids_intro.php';
                ?>

                <div class="grid">
                    <?php foreach ($rows as $r): ?>
                        <div class="card">
                            <h3 class="name"><?php echo htmlspecialchars((string)($r['full_name'] ?? '')); ?></h3>
                            <div class="spec"><?php echo htmlspecialchars((string)($r['specialization'] ?? '')); ?></div>
                            <?php if (!empty($r['bio'])): ?>
                                <p style="margin-top: 10px; line-height: 1.6;"><?php echo htmlspecialchars((string)$r['bio']); ?></p>
                            <?php endif; ?>
                            <div class="meta">
                                <?php if (($r['verification_status'] ?? '') === 'verified'): ?>✅ Verified<br><?php endif; ?>
                                💳 Fee: <?php echo number_format((float)($r['consultation_fee'] ?? 0), 2); ?><br>
                                🧠 Experience: <?php echo (int)($r['years_of_experience'] ?? 0); ?> years<br>
                                <?php if (!empty($r['languages'])): ?>🗣️ Languages: <?php echo htmlspecialchars((string)$r['languages']); ?><?php endif; ?>
                            </div>

                            <div class="actions">
                                <a class="btn-link btn-secondary js-open-pro-modal" href="#" data-professional-id="<?php echo (int)($r['user_id'] ?? 0); ?>">View Profile</a>
                                <?php if ((int)($r['is_accepting_patients'] ?? 0) === 1): ?>
                                    <a class="btn-link btn-primary" href="kids_book_session.php?professional_id=<?php echo (int)($r['user_id'] ?? 0); ?>">Book Session</a>
                                <?php else: ?>
                                    <span class="btn-link btn-secondary" style="opacity:.7;">Not accepting</span>
                                <?php endif; ?>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>

                <div id="pro-modal-overlay" class="pro-modal-overlay" role="dialog" aria-modal="true" aria-label="Professional profile">
                    <div class="pro-modal-shell">
                        <div id="pro-modal-content" class="pro-modal">Loading…</div>
                    </div>
                </div>
            </div>
        </div>
    </main>
</div>

<script>
    // Professional profile modal (floating)
    (function () {
        const overlay = document.getElementById('pro-modal-overlay');
        const content = document.getElementById('pro-modal-content');
        if (!overlay || !content) return;

        function closeModal() {
            overlay.style.display = 'none';
            content.innerHTML = 'Loading…';
            document.body.style.overflow = '';
        }

        function openModalFor(id) {
            const pid = parseInt(id, 10);
            if (!pid || pid <= 0) return;
            overlay.style.display = 'flex';
            document.body.style.overflow = 'hidden';
            content.innerHTML = 'Loading…';

            fetch('professional_profile_modal.php?professional_id=' + encodeURIComponent(pid), {
                credentials: 'same-origin'
            }).then(function (r) {
                if (!r.ok) throw new Error('Failed');
                return r.text();
            }).then(function (html) {
                content.innerHTML = html;
                const closeBtn = content.querySelector('[data-close="1"]');
                if (closeBtn) closeBtn.addEventListener('click', closeModal);
            }).catch(function () {
                content.innerHTML = '<div class="pro-modal">Could not load profile.</div>';
            });
        }

        overlay.addEventListener('click', function (e) {
            if (e.target === overlay) closeModal();
        });

        document.addEventListener('keydown', function (e) {
            if (e.key === 'Escape' && overlay.style.display === 'flex') closeModal();
        });

        document.addEventListener('click', function (e) {
            const a = e.target && e.target.closest ? e.target.closest('.js-open-pro-modal') : null;
            if (!a) return;
            e.preventDefault();
            openModalFor(a.getAttribute('data-professional-id'));
        });
    })();
</script>
</body>
</html>
