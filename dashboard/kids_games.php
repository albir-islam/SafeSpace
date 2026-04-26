<?php
require_once '../config/config.php';

ss_require_kids_mode();
ensure_kids_tables();
seed_kids_demo_data_if_empty();

$db = Database::getInstance();
$conn = $db->getConnection();

$child_id = ss_kids_active_child_id();

$games = [];
$res = $conn->query(
    "SELECT g.game_id, g.title, g.description, g.difficulty_level, g.game_type, g.series_key, g.level_number\n"
    . "FROM kids_games g\n"
    . "JOIN (\n"
    . "  SELECT series_key, level_number, MIN(game_id) AS game_id\n"
    . "  FROM kids_games\n"
    . "  WHERE is_active = 1\n"
    . "  GROUP BY series_key, level_number\n"
    . ") x ON x.game_id = g.game_id\n"
    . "ORDER BY g.series_key ASC, g.level_number ASC"
);
if ($res) {
    while ($row = $res->fetch_assoc()) {
        $games[] = $row;
    }
}

// Progress per series (default unlock level 1).
$progress = [];
if ($child_id > 0) {
    $p = $conn->prepare("SELECT series_key, max_unlocked_level FROM kids_game_progress WHERE child_id = ?");
    if ($p) {
        $p->bind_param('i', $child_id);
        $p->execute();
        $rows = $p->get_result()->fetch_all(MYSQLI_ASSOC);
        $p->close();
        foreach ($rows as $r) {
            $progress[(string)$r['series_key']] = max(1, (int)$r['max_unlocked_level']);
        }
    }
}

// Group games by series.
$games_by_series = [];
foreach ($games as $g) {
    $sk = (string)($g['series_key'] ?? 'memory_match');
    if (!isset($games_by_series[$sk])) {
        $games_by_series[$sk] = [];
    }
    $games_by_series[$sk][] = $g;
}

$series_meta = [
    'memory_match' => ['name' => 'Memory Match', 'desc' => 'Match the cards and train your memory.'],
    'star_catcher' => ['name' => 'Star Catcher', 'desc' => 'Catch falling stars and dodge storm clouds.'],
    'whack_a_mole' => ['name' => 'Whack-a-Mole', 'desc' => 'Tap the mole when it appears.'],
    'math_quiz' => ['name' => 'Math Sprint', 'desc' => 'Quick math questions — fast brains win.'],
    'simon_says' => ['name' => 'Simon Says', 'desc' => 'Repeat the color pattern correctly.'],
];

$series_order = ['math_quiz', 'memory_match', 'simon_says', 'whack_a_mole', 'star_catcher'];

$best = [];
if ($child_id > 0) {
    $stmt = $conn->prepare("SELECT game_id, MAX(score) AS best_score FROM kids_game_scores WHERE child_id = ? GROUP BY game_id");
    if ($stmt) {
        $stmt->bind_param('i', $child_id);
        $stmt->execute();
        $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();
        foreach ($rows as $r) {
            $best[(int)$r['game_id']] = (int)$r['best_score'];
        }
    }
}

function ss_kids_game_header_image(array $slugs): string {
    $exts = ['.png', '.jpg', '.jpeg', '.webp', '.svg'];
    foreach ($slugs as $slug) {
        $slug = trim((string)$slug);
        if ($slug === '') continue;
        foreach ($exts as $ext) {
            $abs = __DIR__ . '/../images/' . $slug . $ext;
            if (is_file($abs)) {
                return '../images/' . $slug . $ext;
            }
        }
    }
    return '';
}

$series_image_slugs = [
    'memory_match' => ['memory-match', 'memory-watch'],
    'star_catcher' => ['star-catcher'],
    'whack_a_mole' => ['wack', 'whack'],
    'math_quiz' => ['math-sprint'],
    'simon_says' => ['simon-says'],
];

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Kids Games | Safe Space</title>
    <link rel="stylesheet" href="../assets/css/styles.css">
    <link rel="stylesheet" href="includes/dashboard-layout.css">
    <link rel="stylesheet" href="includes/kids-ui.css">
    <style>
        .games-grid {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 14px;
            margin-top: 14px;
        }

        .game-card {
            background: var(--bg-card);
            border: 1px solid var(--border-soft);
            border-radius: 18px;
            overflow: hidden;
            box-shadow: var(--shadow-md);
            transition: transform 0.18s ease, box-shadow 0.18s ease;
        }
        .game-card:hover { transform: translateY(-2px); box-shadow: var(--shadow-lg); }

        .game-media { position: relative; background: linear-gradient(135deg, rgba(57, 255, 20, 0.10), rgba(16, 27, 21, 0.18)); }
        .game-media img { width: 100%; height: auto; display: block; object-fit: contain; }
        .game-chip {
            position: absolute;
            top: 12px;
            left: 12px;
            padding: 7px 10px;
            border-radius: 999px;
            font-weight: 900;
            font-size: 12px;
            color: #071009;
            background: linear-gradient(135deg, rgba(57, 255, 20, 0.92), rgba(57, 255, 20, 0.74));
            border: 1px solid rgba(57, 255, 20, 0.30);
            backdrop-filter: none;
        }

        .game-body { display:flex; align-items:flex-end; justify-content:space-between; gap: 12px; padding: 14px 14px 16px; }
        .game-title { margin:0; font-weight: 1000; font-size: 15px; letter-spacing: -0.01em; }
        .game-desc { margin: 6px 0 0; color: var(--text-secondary); font-size: 13px; line-height: 1.35; }
        .game-meta { margin-top: 8px; color: var(--text-secondary); font-size: 12px; font-weight: 800; }
        .game-actions { display:flex; align-items:center; gap: 10px; }
        .btn.btn-play { white-space: nowrap; padding: 10px 14px; border-radius: 12px; }

        @media (max-width: 1024px){ .games-grid{ grid-template-columns: 1fr; } }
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
                    $kids_intro_title = 'Kids Games';
                    $kids_intro_subtitle = 'Pick a game and press Play.';
                    $kids_intro_badges = ['🎮 5 games', '🏆 Best scores saved', '⭐ Keep improving'];
                    include __DIR__ . '/includes/kids_intro.php';
                ?>

                <div class="games-grid">
                    <?php foreach ($series_order as $sk):
                        if (!isset($games_by_series[$sk])) { continue; }

                        $list = $games_by_series[$sk];
                        $meta = $series_meta[$sk] ?? ['name' => ucfirst(str_replace('_', ' ', $sk)), 'desc' => ''];

                        $max_level = 0;
                        foreach ($list as $g) { $max_level = max($max_level, (int)$g['level_number']); }
                        $max_unlocked = (int)($progress[$sk] ?? 1);
                        $max_unlocked = max(1, min($max_unlocked, $max_level));

                        $play_game_id = 0;
                        foreach ($list as $g) {
                            $lvl = (int)$g['level_number'];
                            if ($lvl === $max_unlocked) {
                                $play_game_id = (int)$g['game_id'];
                                break;
                            }
                        }
                        if ($play_game_id <= 0) {
                            $play_game_id = (int)($list[0]['game_id'] ?? 0);
                        }

                        $series_best = 0;
                        foreach ($list as $g) {
                            $gid = (int)$g['game_id'];
                            $series_best = max($series_best, (int)($best[$gid] ?? 0));
                        }

                        $img = ss_kids_game_header_image($series_image_slugs[$sk] ?? []);
                    ?>
                        <div class="game-card">
                            <div class="game-media">
                                <?php if ($img !== ''): ?>
                                    <img src="<?php echo htmlspecialchars($img); ?>" alt="<?php echo htmlspecialchars($meta['name']); ?>">
                                <?php endif; ?>
                                <div class="game-chip">
                                    Level <?php echo (int)$max_unlocked; ?> / <?php echo (int)$max_level; ?>
                                </div>
                            </div>

                            <div class="game-body">
                                <div>
                                    <p class="game-title"><?php echo htmlspecialchars($meta['name']); ?></p>
                                    <p class="game-desc"><?php echo htmlspecialchars((string)($meta['desc'] ?? '')); ?></p>
                                    <div class="game-meta">Best: <?php echo (int)$series_best; ?></div>
                                </div>

                                <div class="game-actions">
                                    <?php if ($play_game_id > 0): ?>
                                        <a class="btn btn-primary btn-play" href="kids_game_play.php?game_id=<?php echo (int)$play_game_id; ?>">Play</a>
                                    <?php else: ?>
                                        <button class="btn btn-primary btn-play" type="button" disabled>Play</button>
                                    <?php endif; ?>
                                </div>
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
