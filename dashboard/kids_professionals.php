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

// Filter/search handling
$q = trim($_GET['q'] ?? '');
$spec = trim($_GET['spec'] ?? '');

// Get unique specializations from available professionals
$unique_specializations = [];
foreach ($rows as $p) {
    $s = trim((string)($p['specialization'] ?? ''));
    if ($s !== '' && !in_array($s, $unique_specializations, true)) {
        $unique_specializations[] = $s;
    }
}
sort($unique_specializations);

if ($q !== '' || ($spec !== '' && $spec !== 'All Specializations')) {
    $filtered = [];
    $qLower = mb_strtolower($q);
    foreach ($rows as $p) {
        $matchesQ = true;
        $matchesSpec = true;

        if ($q !== '') {
            $nameLower = mb_strtolower($p['full_name']);
            $specLower = mb_strtolower($p['specialization']);
            $matchesQ = (mb_strpos($nameLower, $qLower) !== false) || (mb_strpos($specLower, $qLower) !== false);
        }

        if ($spec !== '' && $spec !== 'All Specializations') {
            $matchesSpec = ($p['specialization'] === $spec);
        }

        if ($matchesQ && $matchesSpec) {
            $filtered[] = $p;
        }
    }

    $rows = $filtered;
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
        .card { background: var(--bg-card); border: 1px solid var(--border-soft); border-radius: 16px; padding: 16px; box-shadow: var(--shadow-sm); }
        .name { font-weight: 900; margin:0; color: var(--text-primary); }
        .spec { color: var(--accent-primary); font-weight: 800; margin-top: 6px; }
        .meta { color: var(--text-muted); margin-top: 8px; font-size: 13px; }
        .actions { display:flex; gap: 10px; flex-wrap: wrap; margin-top: 12px; }
        .btn-link { text-decoration:none; display:inline-flex; align-items:center; justify-content:center; padding: 10px 12px; border-radius: 12px; font-weight: 900; transition: transform 0.18s ease, box-shadow 0.18s ease; box-shadow: var(--shadow-sm); }
        .btn-link:hover { transform: translateY(-1px); box-shadow: var(--shadow-md); }
        .btn-primary { background: linear-gradient(180deg, rgba(57, 255, 20, 0.20), rgba(16, 27, 21, 0.92)); color: var(--text-primary); border: 1px solid rgba(57, 255, 20, 0.26); }
        .btn-secondary { background: var(--bg-soft); color: var(--text-primary); border: 1px solid var(--border-soft); }

        /* Search & Filter Styles */
        .filters {
            display: flex;
            gap: 1rem;
            margin-bottom: 2rem;
            flex-wrap: wrap;
        }

        .filter-input {
            padding: 12px 16px;
            border: 2px solid var(--border-soft);
            border-radius: var(--radius-sm);
            font-size: 1rem;
            flex: 1;
            min-width: 200px;
            background: var(--bg-card);
            color: var(--text-primary);
            height: 48px;
            display: flex;
            align-items: center;
        }

        #prof-search {
            font-size: 1.3rem;
            padding: 18px 24px;
            height: 70px;
        }

        .filter-input::placeholder {
            color: var(--text-muted);
        }

        .filter-input:focus {
            outline: none;
            border-color: var(--accent-primary);
            box-shadow: 0 0 0 3px rgba(57, 255, 20, 0.1);
        }

        .search-wrap {
            position: relative;
            flex: 1;
        }

        .suggestions-list {
            position: absolute;
            background: var(--bg-card);
            border: 1px solid var(--border-soft);
            border-radius: 8px;
            box-shadow: var(--shadow-sm);
            top: calc(100% + 6px);
            left: 0;
            right: 0;
            width: 100%;
            max-height: 240px;
            overflow: auto;
            z-index: 60;
            box-sizing: border-box;
        }

        .suggestion-item {
            padding: 8px 12px;
            cursor: pointer;
            font-size: 0.95rem;
            color: var(--text-primary);
        }

        .suggestion-item:hover,
        .suggestion-item.active {
            background: rgba(57, 255, 20, 0.08);
        }

        /* Professional modal */
        .pro-modal-overlay { position: fixed; inset: 0; background: rgba(0, 0, 0, 0.60); display:none; align-items:center; justify-content:center; padding: 18px; z-index: 9999; }
        .pro-modal-shell { width: min(820px, 100%); max-height: 86vh; overflow:auto; background: var(--bg-card); border: 1px solid var(--border-soft); border-radius: 16px; box-shadow: var(--shadow-lg); }
        .pro-modal { padding: 16px; }
        .pro-modal-head { display:flex; align-items:flex-start; justify-content:space-between; gap: 12px; }
        .pro-modal-name { font-size: 1.25rem; font-weight: 900; color: var(--text-primary); }
        .pro-modal-spec { color: var(--text-secondary); margin-top: 2px; }
        .pro-modal-close { border: 1px solid rgba(57, 255, 20, 0.24); background: linear-gradient(180deg, rgba(57, 255, 20, 0.18), rgba(16, 27, 21, 0.92)); border-radius: 10px; padding: 6px 10px; font-weight: 900; cursor:pointer; color: var(--text-primary); box-shadow: var(--shadow-sm); }
        .pro-modal-badges { display:flex; gap: 10px; flex-wrap: wrap; margin-top: 12px; }
        .tag { display:inline-flex; align-items:center; gap: 8px; padding: 6px 10px; border-radius: 999px; font-weight: 800; font-size: 12px; border: 1px solid var(--border-soft); background: rgba(16, 27, 21, 0.62); color: var(--text-primary); }
        .tag.ok { background: rgba(57, 255, 20, 0.12); border-color: rgba(57, 255, 20, 0.26); color: var(--text-primary); }
        .tag.warn { background: rgba(246, 201, 69, 0.12); border-color: rgba(246, 201, 69, 0.26); color: var(--text-primary); }
        .pro-modal-bio { margin-top: 12px; color: var(--text-secondary); line-height: 1.65; }
        .pro-modal-grid { margin-top: 14px; display:grid; grid-template-columns: repeat(auto-fit, minmax(180px, 1fr)); gap: 12px; }
        .kv { border: 1px solid var(--border-soft); border-radius: 12px; padding: 10px 12px; background: var(--bg-soft); }
        .kv .k { font-size: 12px; font-weight: 800; color: var(--text-muted); }
        .kv .v { margin-top: 3px; font-weight: 800; color: var(--text-primary); }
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

                <!-- Search & Filters -->
                <form class="filters" method="GET" action="kids_professionals.php">
                    <div class="search-wrap">
                        <input id="prof-search" type="text" name="q" class="filter-input" placeholder="Search by name or specialization..." autocomplete="off" value="<?php echo htmlspecialchars($q ?? ''); ?>">
                        <div id="suggestions" class="suggestions-list" style="display:none;"></div>
                    </div>
                    <select id="prof-spec" name="spec" class="filter-input" style="max-width: 300px;">
                        <option<?php echo ($spec === '' || $spec === 'All Specializations') ? ' selected' : ''; ?>>All Specializations</option>
                        <?php foreach ($unique_specializations as $s): ?>
                            <option value="<?php echo htmlspecialchars($s); ?>"<?php echo ($spec === $s) ? ' selected' : ''; ?>><?php echo htmlspecialchars($s); ?></option>
                        <?php endforeach; ?>
                    </select>
                </form>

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

    // Build suggestion source from server-side data
    const suggestionSource = <?php
        $items = [];
        foreach ($rows as $p) {
            $items[] = $p['full_name'];
            $items[] = $p['specialization'];
        }
        $items = array_values(array_unique($items));
        echo json_encode($items, JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT);
    ?>;

    const searchInput = document.getElementById('prof-search');
    const specSelect = document.getElementById('prof-spec');
    const suggestionsEl = document.getElementById('suggestions');
    let activeIndex = -1;
    let currentList = [];

    function debounce(fn, wait){
        let t; return function(...args){ clearTimeout(t); t = setTimeout(()=>fn.apply(this,args), wait); };
    }

    function renderSuggestions(list){
        currentList = list;
        activeIndex = -1;
        if (!list || list.length === 0) {
            suggestionsEl.style.display = 'none';
            suggestionsEl.innerHTML = '';
            return;
        }
        suggestionsEl.style.display = 'block';
        suggestionsEl.innerHTML = list.map((it, idx) =>
            `<div class="suggestion-item" data-idx="${idx}" role="option">${it}</div>`
        ).join('');
    }

    function pickSuggestion(value){
        searchInput.value = value;
        suggestionsEl.style.display = 'none';
        searchInput.form.submit();
    }

    const update = debounce(function(){
        const q = (searchInput.value || '').trim().toLowerCase();
        if (q === '') { renderSuggestions([]); return; }
        const matches = suggestionSource.filter(s => s.toLowerCase().includes(q));
        renderSuggestions(matches.slice(0,8));
    }, 150);

    searchInput?.addEventListener('input', () => {
        update();
    });

    // Live filter on specialization change
    specSelect?.addEventListener('change', () => {
        searchInput.form.submit();
    });

    // Click suggestions
    suggestionsEl?.addEventListener('click', function(e){
        const item = e.target.closest('.suggestion-item');
        if (item) pickSuggestion(item.textContent.trim());
    });

    // Keyboard navigation
    searchInput?.addEventListener('keydown', function(e){
        const items = suggestionsEl.querySelectorAll('.suggestion-item');
        if (items.length === 0) return;
        if (e.key === 'ArrowDown'){
            e.preventDefault(); activeIndex = Math.min(activeIndex + 1, items.length -1);
            items.forEach(i=>i.classList.remove('active'));
            items[activeIndex].classList.add('active');
            items[activeIndex].scrollIntoView({block:'nearest'});
        } else if (e.key === 'ArrowUp'){
            e.preventDefault(); activeIndex = Math.max(activeIndex - 1, 0);
            items.forEach(i=>i.classList.remove('active'));
            items[activeIndex].classList.add('active');
            items[activeIndex].scrollIntoView({block:'nearest'});
        } else if (e.key === 'Enter'){
            e.preventDefault();
            if (activeIndex >= 0 && items[activeIndex]){
                pickSuggestion(items[activeIndex].textContent.trim());
            } else {
                searchInput.form.submit();
            }
        } else if (e.key === 'Escape'){
            suggestionsEl.style.display = 'none';
        }
    });

    // Hide on outside click
    document.addEventListener('click', function(e){
        if (!e.target.closest('.search-wrap')) {
            suggestionsEl.style.display = 'none';
        }
    });
</script>
</body>
</html>
