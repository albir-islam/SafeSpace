<?php
require_once '../config/config.php';

ss_require_kids_mode();
ensure_kids_tables();
seed_kids_demo_data_if_empty();

$game_id = (int)($_GET['game_id'] ?? 0);
if ($game_id <= 0) {
    redirect('kids_games.php');
}

$db = Database::getInstance();
$conn = $db->getConnection();

$game = null;
$stmt = $conn->prepare("SELECT game_id, title, description, difficulty_level, game_type, series_key, level_number FROM kids_games WHERE game_id = ? AND is_active = 1 LIMIT 1");
if ($stmt) {
    $stmt->bind_param('i', $game_id);
    $stmt->execute();
    $game = $stmt->get_result()->fetch_assoc();
    $stmt->close();
}

if (!$game) {
    redirect('kids_games.php');
}

// Enforce locked levels.
$kids_account_id = ss_kids_account_id();
$child_id = ss_kids_active_child_id();
$series_key = (string)($game['series_key'] ?? 'memory_match');
$level_number = (int)($game['level_number'] ?? 1);
if ($level_number < 1) { $level_number = 1; }

$max_unlocked = 1;
if ($child_id > 0) {
    $p = $conn->prepare("SELECT max_unlocked_level FROM kids_game_progress WHERE child_id = ? AND series_key = ? LIMIT 1");
    if ($p) {
        $p->bind_param('is', $child_id, $series_key);
        $p->execute();
        $row = $p->get_result()->fetch_assoc();
        $p->close();
        if ($row) {
            $max_unlocked = max(1, (int)$row['max_unlocked_level']);
        }
    }
}
if ($level_number > $max_unlocked) {
    redirect('kids_games.php');
}

$difficulty = (int)($game['difficulty_level'] ?? 1);
$difficulty = max(1, min(12, $difficulty));
$pairs = min(6 + $difficulty, 18);

// Leaderboard (top 10)
$leaders = [];
$lstmt = $conn->prepare("SELECT c.child_name, MAX(s.score) AS best_score
    FROM kids_game_scores s
    JOIN kids_children c ON c.child_id = s.child_id
    WHERE s.game_id = ?
    GROUP BY c.child_id, c.child_name
    ORDER BY best_score DESC
    LIMIT 10");
if ($lstmt) {
    $lstmt->bind_param('i', $game_id);
    $lstmt->execute();
    $leaders = $lstmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $lstmt->close();
}

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo htmlspecialchars($game['title']); ?> | Kids Games</title>
    <link rel="stylesheet" href="../assets/css/styles.css">
    <link rel="stylesheet" href="includes/dashboard-layout.css">
    <link rel="stylesheet" href="includes/kids-ui.css">
    <style>
        .wrap { display:grid; grid-template-columns: 1.3fr .7fr; gap: 14px; max-width: 1200px; }
        .card { background: var(--bg-card); border: 1px solid var(--border-soft, #D8E2DD); border-radius: 16px; padding: 16px; box-shadow: 0 10px 30px rgba(0,0,0,.04); }
        .board { display:grid; grid-template-columns: repeat(6, minmax(0,1fr)); gap: 10px; margin-top: 12px; }
        .tile { height: 74px; border-radius: 14px; border: 1px solid var(--border-soft, #D8E2DD); background: rgba(127,175,163,.10); display:flex; align-items:center; justify-content:center; font-size: 30px; cursor:pointer; user-select:none; }
        .tile.revealed { background: rgba(127,175,163,.22); }
        .tile.matched { background: rgba(34,197,94,.18); cursor: default; }
        .hud { display:flex; gap: 12px; flex-wrap:wrap; margin-top: 10px; }
        .pill { padding: 8px 12px; border-radius: 999px; background: var(--light-bg); border: 1px solid var(--border-soft, #D8E2DD); font-weight: 800; }
        .status { margin-top: 10px; font-weight: 800; }
        .game-root { margin-top: 12px; }
        .actions { display:flex; gap: 10px; flex-wrap: wrap; margin-top: 12px; }

        /* Star Catcher */
        .catcher-wrap { margin-top: 12px; }
        .catcher-canvas { width: 100%; height: 420px; border-radius: 16px; border: 1px solid var(--border-soft, #D8E2DD); background: radial-gradient(circle at 30% 20%, rgba(12,27,51,.22), rgba(12,27,51,.06)), rgba(255,255,255,.65); display:block; }
        .catcher-hint { margin: 8px 0 0; color: var(--text-secondary); font-size: 13px; }

        /* Whack-a-mole */
        .mole-grid { display:grid; grid-template-columns: repeat(3, minmax(0,1fr)); gap: 12px; margin-top: 12px; }
        .hole { height: 110px; border-radius: 18px; border: 1px solid var(--border-soft, #D8E2DD); background: rgba(127,175,163,.08); display:flex; align-items:center; justify-content:center; font-size: 44px; cursor:pointer; user-select:none; }
        .hole.active { background: rgba(34,197,94,.16); }

        /* Math quiz */
        .quiz { margin-top: 12px; }
        .quiz-q { font-size: 22px; font-weight: 900; }
        .quiz-row { display:flex; gap: 10px; flex-wrap: wrap; margin-top: 10px; }
        .quiz-row input { padding: 12px 14px; border-radius: 12px; border: 1px solid var(--border-soft, #D8E2DD); width: 220px; }

        /* Simon says */
        .simon { display:grid; grid-template-columns: repeat(2, minmax(0,1fr)); gap: 12px; margin-top: 12px; }
        .pad { height: 120px; border-radius: 18px; border: 1px solid rgba(12,27,51,.10); cursor:pointer; user-select:none; box-shadow: inset 0 1px 0 rgba(255,255,255,.55); }
        .pad.flash { filter: brightness(2.55) saturate(1.35); outline: 4px solid rgba(255,255,255,.92); box-shadow: 0 0 0 6px rgba(255,255,255,.28), 0 16px 46px rgba(12,27,51,.38); }
        .pad.red { background: radial-gradient(circle at 30% 25%, rgba(255,255,255,.45), rgba(255,255,255,0) 45%), linear-gradient(135deg, rgba(239,68,68,.72), rgba(248,113,113,.58)); }
        .pad.blue { background: radial-gradient(circle at 30% 25%, rgba(255,255,255,.45), rgba(255,255,255,0) 45%), linear-gradient(135deg, rgba(59,130,246,.68), rgba(96,165,250,.52)); }
        .pad.green { background: radial-gradient(circle at 30% 25%, rgba(255,255,255,.45), rgba(255,255,255,0) 45%), linear-gradient(135deg, rgba(34,197,94,.62), rgba(74,222,128,.50)); }
        .pad.yellow { background: radial-gradient(circle at 30% 25%, rgba(255,255,255,.45), rgba(255,255,255,0) 45%), linear-gradient(135deg, rgba(245,158,11,.70), rgba(251,191,36,.56)); }

        @media (max-width: 1100px){ .wrap{ grid-template-columns: 1fr; } .board{ grid-template-columns: repeat(4, minmax(0,1fr)); } }
    </style>
</head>
<body class="kids-app-bg">
<div class="dashboard-wrapper">
    <?php include 'includes/sidebar.php'; ?>

    <main class="main-content">
        <div class="top-bar">
            <h2 style="margin:0; font-size:18px; color: var(--shell-text, rgba(255,255,255,0.92));">Games</h2>
            <div class="top-bar-right"></div>
        </div>

        <div class="content-area">
            <div class="kids-page">
                <?php
                    $kids_intro_title = $game['title'];
                    $kids_intro_subtitle = 'Finish the level to unlock the next one.';
                    $kids_intro_badges = ['🏆 Best scores saved', '🔓 Next level unlocks on win'];
                    include __DIR__ . '/includes/kids_intro.php';
                ?>

                <a href="kids_games.php" class="btn btn-secondary" style="display:inline-flex;">← Back to Games</a>

                <div class="wrap" style="margin-top: 12px;">
                <div class="card">
                    <h3 style="margin:0;"><?php echo htmlspecialchars($game['title']); ?></h3>
                    <p style="margin: 6px 0 0; color: var(--text-secondary);"><?php echo htmlspecialchars($game['description'] ?? ''); ?></p>
                    <div class="hud">
                        <div class="pill">Pairs: <span id="pairs"><?php echo (int)$pairs; ?></span></div>
                        <div class="pill">Moves: <span id="moves">0</span></div>
                        <div class="pill">Time: <span id="time">0</span>s</div>
                        <div class="pill">Score: <span id="score">0</span></div>
                    </div>

                    <div id="gameRoot" class="game-root"></div>
                    <div id="status" class="status"></div>
                    <div id="actions" class="actions" style="display:none;"></div>
                </div>

                <div class="card">
                    <h3 style="margin-top:0;">🏆 Top Scores</h3>
                    <?php if (empty($leaders)): ?>
                        <p style="color: var(--text-secondary);">No scores yet. Be the first!</p>
                    <?php else: ?>
                        <ol style="margin: 0; padding-left: 18px;">
                            <?php foreach ($leaders as $l): ?>
                                <li style="margin: 8px 0;">
                                    <strong><?php echo htmlspecialchars($l['child_name']); ?></strong>
                                    <span style="color: var(--text-secondary);">— <?php echo (int)$l['best_score']; ?></span>
                                </li>
                            <?php endforeach; ?>
                        </ol>
                    <?php endif; ?>

                    <hr style="border:none; border-top:1px solid var(--border-soft, #D8E2DD); margin: 14px 0;">
                    <p style="margin:0; color: var(--text-secondary); font-size: 13px;">Tip: Take your time. Your brain gets stronger when you practice remembering!</p>
                </div>
                </div>
            </div>
        </div>
    </main>
</div>

<script>
(function () {
    var GAME_ID = <?php echo (int)$game_id; ?>;
    var GAME_TYPE = <?php echo json_encode((string)($game['game_type'] ?? 'memory_match')); ?>;
    var SERIES_KEY = <?php echo json_encode((string)($game['series_key'] ?? 'memory_match')); ?>;
    var LEVEL = <?php echo (int)$level_number; ?>;
    var PAIRS = <?php echo (int)$pairs; ?>;
    var DIFF = <?php echo (int)$difficulty; ?>;

    // Memory Match should be animals-only (fixes fruits/animals mismatch).
    var EMOJIS = ['🐶','🐱','🐭','🐹','🐰','🦊','🐻','🐼','🐻‍❄️','🐨','🐯','🦁','🐮','🐷','🐸','🐵','🐔','🐧','🐦','🦉','🦆','🦄','🐝','🦋','🐞','🦀','🐙','🦑','🐠','🐟','🐬','🐳','🦈','🐊','🦖','🐢','🦓','🦒','🐘','🦛','🦘','🦥','🦦'];

    var picked = EMOJIS.slice(0, PAIRS);
    var deck = [];
    picked.forEach(function (e) { deck.push(e); deck.push(e); });

    // Shuffle
    for (var i = deck.length - 1; i > 0; i--) {
        var j = Math.floor(Math.random() * (i + 1));
        var t = deck[i]; deck[i] = deck[j]; deck[j] = t;
    }

    var root = document.getElementById('gameRoot');
    var movesEl = document.getElementById('moves');
    var timeEl = document.getElementById('time');
    var scoreEl = document.getElementById('score');
    var statusEl = document.getElementById('status');
    var actionsEl = document.getElementById('actions');

    var tiles = [];
    var first = null;
    var lock = false;
    var moves = 0;
    var matched = 0;
    var seconds = 0;
    var timer = null;

    function startTimer() {
        if (timer) return;
        timer = setInterval(function () {
            seconds += 1;
            timeEl.textContent = String(seconds);
            updateScore();
        }, 1000);
    }

    function currentScore() {
        // Higher is better.
        var base = 1200 + (DIFF * 60);
        var penalty = (moves * 8) + (seconds * 3);
        return Math.max(0, Math.floor(base - penalty));
    }

    function updateScore() {
        scoreEl.textContent = String(currentScore());
    }

    function showActions(nextUrl) {
        actionsEl.innerHTML = '';
            var retry = document.createElement('a');
            retry.className = 'btn btn-secondary';
            retry.href = window.location.href;
            retry.textContent = 'Retry';
            actionsEl.appendChild(retry);

        var back = document.createElement('a');
        back.className = 'btn btn-secondary';
        back.href = 'kids_games.php';
        back.textContent = 'Back to Levels';
        actionsEl.appendChild(back);

        if (nextUrl) {
            var next = document.createElement('a');
            next.className = 'btn btn-primary';
            next.href = nextUrl;
            next.textContent = 'Next Level →';
            actionsEl.appendChild(next);
        }

        actionsEl.style.display = 'flex';
    }

    function postScore(finalScore, meta) {
        var payload = {
            game_id: GAME_ID,
            score: finalScore,
            moves: meta && typeof meta.moves === 'number' ? meta.moves : null,
            seconds: meta && typeof meta.seconds === 'number' ? meta.seconds : null,
            completed: meta && meta.completed ? true : false
        };

        return fetch('kids_game_score_handler.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify(payload)
        }).then(function (r) { return r.json(); }).catch(function () { return null; });
    }

    function reveal(tile) {
        tile.classList.add('revealed');
        tile.textContent = tile.dataset.value;
    }

    function hide(tile) {
        tile.classList.remove('revealed');
        tile.textContent = '❓';
    }

    function markMatched(a, b) {
        a.classList.add('matched');
        b.classList.add('matched');
        a.textContent = a.dataset.value;
        b.textContent = b.dataset.value;
    }

    function memoryGoals() {
        // A simple, kid-friendly win condition that tightens as levels go up.
        var moveLimit = (PAIRS * 2) + Math.max(2, Math.floor(PAIRS / 2)) + Math.floor(LEVEL / 2);
        var timeLimit = Math.max(25, 120 - (LEVEL * 4));
        return { moveLimit: moveLimit, timeLimit: timeLimit };
    }

    function finishMemoryMatch() {
        clearInterval(timer);
        timer = null;

        var finalScore = currentScore();
        var goals = memoryGoals();
        var won = (moves <= goals.moveLimit) && (seconds <= goals.timeLimit);

        statusEl.textContent = won
            ? ('You did it! 🎉 Score: ' + finalScore)
            : ('So close! Try again. Goal was ≤ ' + goals.moveLimit + ' moves and ≤ ' + goals.timeLimit + 's. Score: ' + finalScore);

        postScore(finalScore, { moves: moves, seconds: seconds, completed: won }).then(function (data) {
            if (won && data && data.ok && data.next_url) {
                showActions(data.next_url);
            } else {
                showActions(null);
            }
        });
    }

    function onClick(tile) {
        if (lock) return;
        if (tile.classList.contains('matched')) return;
        if (first === tile) return;

        startTimer();
        reveal(tile);

        if (!first) {
            first = tile;
            return;
        }

        moves += 1;
        movesEl.textContent = String(moves);
        updateScore();

        if (first.dataset.value === tile.dataset.value) {
            markMatched(first, tile);
            matched += 1;
            first = null;
            if (matched === PAIRS) {
                finishMemoryMatch();
            }
        } else {
            lock = true;
            setTimeout(function () {
                hide(first);
                hide(tile);
                first = null;
                lock = false;
            }, 650);
        }
    }

    function mountMemoryMatch() {
        actionsEl.style.display = 'none';
        actionsEl.innerHTML = '';

        // Reset state
        tiles = [];
        first = null;
        lock = false;
        moves = 0;
        matched = 0;
        seconds = 0;
        movesEl.textContent = '0';
        timeEl.textContent = '0';
        updateScore();
        if (timer) { clearInterval(timer); timer = null; }

        root.innerHTML = '<div id="board" class="board" aria-label="Memory match board"></div>';
        var board = document.getElementById('board');
        var goals = memoryGoals();
        statusEl.textContent = 'Goal: finish in ≤ ' + goals.moveLimit + ' moves and ≤ ' + goals.timeLimit + 's.';

        deck.forEach(function (val) {
            var tile = document.createElement('div');
            tile.className = 'tile';
            tile.textContent = '❓';
            tile.dataset.value = val;
            tile.addEventListener('click', function () { onClick(tile); });
            board.appendChild(tile);
            tiles.push(tile);
        });
    }

    function mountStarCatcher() {
        actionsEl.style.display = 'none';
        actionsEl.innerHTML = '';

        root.innerHTML = ''
            + '<div class="catcher-wrap">'
            + '  <canvas id="catcher" class="catcher-canvas" width="900" height="420" aria-label="Star Catcher game"></canvas>'
            + '  <div class="catcher-hint">Move the basket to catch ⭐ and avoid ☁️. Mouse/touch to move.</div>'
            + '</div>';

        var canvas = document.getElementById('catcher');
        var ctx = canvas.getContext('2d');
        var w = canvas.width;
        var h = canvas.height;

        var basketW = Math.max(90, 160 - (DIFF * 6));
        var basketH = 22;
        var basketX = (w - basketW) / 2;
        var basketY = h - 40;
        var score = 0;
        var caught = 0;
        var missed = 0;
        var hazardsHit = 0;

        var totalSeconds = 24 + Math.min(12, Math.floor(LEVEL / 3));
        var targetCaught = 10 + Math.floor(LEVEL / 2);
        var maxHazards = 2 + Math.floor(LEVEL / 6);
        var startAt = Date.now();
        var done = false;

        var objects = []; // {x,y,v,kind:'star'|'cloud',r}

        function clamp(v, a, b) { return Math.max(a, Math.min(b, v)); }
        function rand(a, b) { return a + Math.random() * (b - a); }

        function spawn() {
            var isCloud = Math.random() < Math.min(0.28, 0.10 + (LEVEL * 0.01));
            objects.push({
                x: rand(16, w - 16),
                y: -20,
                v: rand(1.2, 2.4) + (LEVEL * 0.05),
                kind: isCloud ? 'cloud' : 'star',
                r: isCloud ? rand(16, 22) : rand(10, 14)
            });
        }

        function updateHUD(remaining) {
            movesEl.textContent = String(caught);
            timeEl.textContent = String(Math.max(0, remaining));
            scoreEl.textContent = String(Math.max(0, score));
        }

        function draw() {
            ctx.clearRect(0, 0, w, h);

            // subtle stars
            ctx.fillStyle = 'rgba(255,255,255,0.35)';
            for (var i = 0; i < 40; i++) {
                var sx = (i * 97) % w;
                var sy = (i * 53) % h;
                ctx.fillRect(sx, sy, 2, 2);
            }

            // basket
            ctx.fillStyle = 'rgba(19,43,79,0.92)';
            ctx.fillRect(basketX, basketY, basketW, basketH);
            ctx.fillStyle = 'rgba(255,255,255,0.9)';
            ctx.fillRect(basketX + 8, basketY + 6, basketW - 16, 4);

            // objects
            objects.forEach(function (o) {
                ctx.font = o.kind === 'cloud' ? '26px sans-serif' : '24px sans-serif';
                ctx.textAlign = 'center';
                ctx.textBaseline = 'middle';
                ctx.fillText(o.kind === 'cloud' ? '☁️' : '⭐', o.x, o.y);
            });
        }

        function finish() {
            done = true;
            if (timer) { clearInterval(timer); timer = null; }
            var won = (caught >= targetCaught) && (hazardsHit <= maxHazards);
            statusEl.textContent = won
                ? ('You win! 🎉 Stars: ' + caught + ' • Clouds hit: ' + hazardsHit + ' • Score: ' + score)
                : ('Nice try! Stars: ' + caught + '/' + targetCaught + ' • Clouds hit: ' + hazardsHit + '/' + maxHazards + ' • Score: ' + score);
            postScore(score, { moves: caught, seconds: totalSeconds, completed: won }).then(function (data) {
                showActions(won && data && data.ok ? data.next_url : null);
            });
        }

        function step() {
            if (done) return;
            var elapsed = Math.floor((Date.now() - startAt) / 1000);
            var remaining = totalSeconds - elapsed;
            if (remaining <= 0) {
                finish();
                return;
            }

            // spawn rate increases with level
            if (Math.random() < (0.06 + (LEVEL * 0.002))) {
                spawn();
            }

            // update objects
            var keep = [];
            for (var i = 0; i < objects.length; i++) {
                var o = objects[i];
                o.y += o.v;
                var inBasketX = (o.x >= basketX && o.x <= (basketX + basketW));
                var inBasketY = (o.y >= basketY - 10 && o.y <= (basketY + basketH));

                if (inBasketX && inBasketY) {
                    if (o.kind === 'star') {
                        caught += 1;
                        score += 20 + (DIFF * 4);
                    } else {
                        hazardsHit += 1;
                        score = Math.max(0, score - (15 + DIFF * 3));
                    }
                } else if (o.y > h + 20) {
                    if (o.kind === 'star') {
                        missed += 1;
                        score = Math.max(0, score - 5);
                    }
                } else {
                    keep.push(o);
                }
            }
            objects = keep;

            // win early if target reached
            if (caught >= targetCaught && hazardsHit <= maxHazards) {
                score += 40;
                finish();
                return;
            }

            updateHUD(remaining);
            draw();
            requestAnimationFrame(step);
        }

        function setBasketByClientX(clientX) {
            var rect = canvas.getBoundingClientRect();
            var x = ((clientX - rect.left) / rect.width) * w;
            basketX = clamp(x - (basketW / 2), 6, w - basketW - 6);
        }

        canvas.addEventListener('mousemove', function (e) { setBasketByClientX(e.clientX); });
        canvas.addEventListener('touchstart', function (e) {
            if (e.touches && e.touches[0]) setBasketByClientX(e.touches[0].clientX);
        }, { passive: true });
        canvas.addEventListener('touchmove', function (e) {
            if (e.touches && e.touches[0]) setBasketByClientX(e.touches[0].clientX);
        }, { passive: true });

        // init HUD
        movesEl.textContent = '0';
        seconds = 0;
        timeEl.textContent = String(totalSeconds);
        scoreEl.textContent = '0';
        statusEl.textContent = 'Goal: catch ' + targetCaught + ' stars and hit ≤ ' + maxHazards + ' clouds.';

        if (timer) { clearInterval(timer); timer = null; }
        timer = setInterval(function () { /* HUD updates in RAF */ }, 1000);

        requestAnimationFrame(step);
    }

    function mountWhackAMole() {
        root.innerHTML = '<p style="margin:0; color: var(--text-secondary);">Tap the mole when it pops up. Don\'t tap empty holes!</p>'
            + '<div class="mole-grid" id="moleGrid" aria-label="Whack a mole grid"></div>';

        var grid = document.getElementById('moleGrid');
        var holes = [];
        var hits = 0;
        var misses = 0;
        var totalSeconds = 25 + Math.min(10, Math.floor(LEVEL / 3));
        var targetHits = 8 + Math.floor(LEVEL / 2);
        var active = -1;
        var tick = null;

        function scoreNow() {
            return Math.max(0, (hits * 15) - (misses * 4) + (DIFF * 10));
        }

        for (var i = 0; i < 9; i++) {
            (function (idx) {
                var d = document.createElement('div');
                d.className = 'hole';
                d.textContent = '🕳️';
                d.addEventListener('click', function () {
                    if (idx === active) {
                        hits += 1;
                        d.textContent = '💥';
                        d.classList.remove('active');
                        active = -1;
                        setTimeout(function () { d.textContent = '🕳️'; }, 120);
                    } else {
                        misses += 1;
                    }
                    movesEl.textContent = String(hits);
                    scoreEl.textContent = String(scoreNow());
                });
                grid.appendChild(d);
                holes.push(d);
            })(i);
        }

        movesEl.textContent = '0';
        scoreEl.textContent = '0';
        seconds = 0;
        timeEl.textContent = String(totalSeconds);
        statusEl.textContent = 'Goal: hit ' + targetHits + ' moles!';

        if (timer) { clearInterval(timer); timer = null; }
        timer = setInterval(function () {
            seconds += 1;
            var remaining = totalSeconds - seconds;
            timeEl.textContent = String(Math.max(0, remaining));
            scoreEl.textContent = String(scoreNow());
            if (remaining <= 0) {
                clearInterval(timer);
                timer = null;
                clearInterval(tick);
                tick = null;
                var finalScore = scoreNow();
                var won = hits >= targetHits;
                statusEl.textContent = won
                    ? ('You did it! 🎉 Hits: ' + hits + ' • Score: ' + finalScore)
                    : ('Nice try! Hits: ' + hits + '/' + targetHits + ' • Score: ' + finalScore);
                postScore(finalScore, { moves: hits, seconds: totalSeconds, completed: won }).then(function (data) {
                    showActions(won && data && data.ok ? data.next_url : null);
                });
            }
        }, 1000);

        function pick() {
            // clear old
            if (active >= 0 && holes[active]) {
                holes[active].classList.remove('active');
                holes[active].textContent = '🕳️';
            }
            active = Math.floor(Math.random() * 9);
            holes[active].classList.add('active');
            holes[active].textContent = '🐹';
        }

        tick = setInterval(pick, Math.max(350, 1100 - (LEVEL * 35)));
        pick();
    }

    function mountMathQuiz() {
        root.innerHTML = '<p style="margin:0; color: var(--text-secondary);">Answer 10 questions. Faster + correct = higher score.</p>'
            + '<div class="quiz" id="quiz"></div>';

        var quiz = document.getElementById('quiz');
        var qEl = document.createElement('div');
        qEl.className = 'quiz-q';
        var row = document.createElement('div');
        row.className = 'quiz-row';
        var input = document.createElement('input');
        input.type = 'number';
        input.placeholder = 'Type answer…';
        var btn = document.createElement('button');
        btn.className = 'btn btn-primary';
        btn.type = 'button';
        btn.textContent = 'Submit';
        row.appendChild(input);
        row.appendChild(btn);
        quiz.appendChild(qEl);
        quiz.appendChild(row);

        var total = 10;
        var idx = 0;
        var correct = 0;
        var targetCorrect = Math.min(10, 6 + Math.floor(LEVEL / 3));
        var startedAt = Date.now();

        function nextQuestion() {
            idx += 1;
            if (idx > total) {
                var elapsed = Math.max(1, Math.round((Date.now() - startedAt) / 1000));
                var finalScore = Math.max(0, (correct * 120) + (DIFF * 20) - (elapsed * 2));
                var won = correct >= targetCorrect;
                statusEl.textContent = won
                    ? ('Done! ✅ Correct: ' + correct + '/' + total + ' • Score: ' + finalScore)
                    : ('Nice try! ✅ Correct: ' + correct + '/' + total + ' (Goal: ' + targetCorrect + ') • Score: ' + finalScore);
                postScore(finalScore, { moves: correct, seconds: elapsed, completed: won }).then(function (data) {
                    showActions(won && data && data.ok ? data.next_url : null);
                });
                btn.disabled = true;
                input.disabled = true;
                return;
            }

            var max = 10 + (LEVEL * 2);
            var a = Math.floor(Math.random() * max) + 1;
            var b = Math.floor(Math.random() * max) + 1;
            var ops = ['+', '-'];
            if (LEVEL >= 6) ops.push('×');
            if (LEVEL >= 10) ops.push('÷');
            var op = ops[Math.floor(Math.random() * ops.length)];

            var ans;
            if (op === '+') ans = a + b;
            if (op === '-') { ans = Math.max(a, b) - Math.min(a, b); a = Math.max(a, b); b = Math.min(a, b); }
            if (op === '×') ans = a * b;
            if (op === '÷') { ans = a; a = a * b; }

            qEl.textContent = 'Q' + idx + ': ' + a + ' ' + op + ' ' + b + ' = ?';
            qEl.dataset.answer = String(ans);
            input.value = '';
            input.focus();
            movesEl.textContent = String(correct);
            seconds = Math.round((Date.now() - startedAt) / 1000);
            timeEl.textContent = String(seconds);
            scoreEl.textContent = String(Math.max(0, (correct * 120) + (DIFF * 20) - (seconds * 2)));
        }

        function submit() {
            var expected = parseInt(qEl.dataset.answer || '0', 10);
            var got = parseInt(input.value || '0', 10);
            if (got === expected) {
                correct += 1;
                statusEl.textContent = 'Nice! ✅';
            } else {
                statusEl.textContent = 'Good try! The answer was ' + expected + '.';
            }
            nextQuestion();
        }

        btn.addEventListener('click', submit);
        input.addEventListener('keydown', function (e) { if (e.key === 'Enter') submit(); });

        startedAt = Date.now();
        seconds = 0;
        timeEl.textContent = '0';
        scoreEl.textContent = '0';
        statusEl.textContent = 'Goal: get ' + targetCorrect + '/10 correct.';
        nextQuestion();
    }

    function mountSimonSays() {
        root.innerHTML = '<p style="margin:0; color: var(--text-secondary);">Watch the pattern, then repeat it. One mistake ends the round.</p>'
            + '<div class="simon" id="simon"></div>';

        var simon = document.getElementById('simon');
        var colors = ['red', 'blue', 'green', 'yellow'];
        var pads = {};
        colors.forEach(function (c) {
            var p = document.createElement('div');
            p.className = 'pad ' + c;
            p.dataset.color = c;
            simon.appendChild(p);
            pads[c] = p;
        });

        var seqLen = Math.min(4 + LEVEL, 25);
        var seq = [];
        for (var i = 0; i < seqLen; i++) {
            seq.push(colors[Math.floor(Math.random() * colors.length)]);
        }

        var idx = 0;
        var startedAt = Date.now();
        var accepting = false;

        function flash(color) {
            var p = pads[color];
            if (!p) return Promise.resolve();
            p.classList.add('flash');
            return new Promise(function (res) {
                setTimeout(function () {
                    p.classList.remove('flash');
                    setTimeout(res, 140);
                }, 240);
            });
        }

        function playSequence() {
            accepting = false;
            statusEl.textContent = 'Watch…';
            var chain = Promise.resolve();
            seq.forEach(function (c) { chain = chain.then(function () { return flash(c); }); });
            chain.then(function () {
                accepting = true;
                statusEl.textContent = 'Your turn!';
            });
        }

        function fail() {
            accepting = false;
            var elapsed = Math.max(1, Math.round((Date.now() - startedAt) / 1000));
            var finalScore = Math.max(0, (idx * 80) - (elapsed * 2));
            statusEl.textContent = 'Oops! You got ' + idx + '/' + seqLen + '. Score: ' + finalScore;
            postScore(finalScore, { moves: idx, seconds: elapsed, completed: false }).then(function () {
                showActions(null);
            });
        }

        function win() {
            accepting = false;
            var elapsed = Math.max(1, Math.round((Date.now() - startedAt) / 1000));
            var finalScore = Math.max(0, (seqLen * 120) + (DIFF * 20) - (elapsed * 2));
            statusEl.textContent = 'Amazing! 🎉 Pattern complete. Score: ' + finalScore;
            postScore(finalScore, { moves: seqLen, seconds: elapsed, completed: true }).then(function (data) {
                showActions(data && data.ok ? data.next_url : null);
            });
        }

        colors.forEach(function (c) {
            pads[c].addEventListener('click', function () {
                if (!accepting) return;
                flash(c);
                if (seq[idx] !== c) {
                    fail();
                    return;
                }
                idx += 1;
                movesEl.textContent = String(idx);
                seconds = Math.round((Date.now() - startedAt) / 1000);
                timeEl.textContent = String(seconds);
                scoreEl.textContent = String(Math.max(0, (idx * 120) - (seconds * 2)));
                if (idx >= seqLen) {
                    win();
                }
            });
        });

        movesEl.textContent = '0';
        seconds = 0;
        timeEl.textContent = '0';
        scoreEl.textContent = '0';
        startedAt = Date.now();
        playSequence();
    }

    // Mount the right game type
    if (GAME_TYPE === 'star_catcher') {
        mountStarCatcher();
    } else if (GAME_TYPE === 'balloon_pop') {
        root.innerHTML = '<p style="margin:0; color: var(--text-secondary);">This game has been retired. Please choose another game from the list.</p>';
        showActions(null);
    } else if (GAME_TYPE === 'whack_a_mole') {
        mountWhackAMole();
    } else if (GAME_TYPE === 'math_quiz') {
        mountMathQuiz();
    } else if (GAME_TYPE === 'simon_says') {
        mountSimonSays();
    } else {
        mountMemoryMatch();
    }
})();
</script>
</body>
</html>
