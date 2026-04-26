<?php
require_once '../config/config.php';

header('Content-Type: application/json; charset=utf-8');

try {
    ss_require_kids_mode();
    ensure_kids_tables();

    $db = Database::getInstance();
    $conn = $db->getConnection();

    $raw = file_get_contents('php://input');
    $payload = json_decode($raw, true);
    if (!is_array($payload)) {
        throw new Exception('Invalid request.');
    }

    $game_id = (int)($payload['game_id'] ?? 0);
    $score = (int)($payload['score'] ?? -1);
    $moves = isset($payload['moves']) ? (int)$payload['moves'] : null;
    $seconds = isset($payload['seconds']) ? (int)$payload['seconds'] : null;
    $completed = !empty($payload['completed']) ? 1 : 0;
    if ($game_id <= 0 || $score < 0) {
        throw new Exception('Invalid data.');
    }

    $kids_account_id = ss_kids_account_id();
    $child_id = ss_kids_active_child_id();
    if ($kids_account_id <= 0 || $child_id <= 0) {
        throw new Exception('No active child selected.');
    }

    // Validate child belongs to this kids account
    $cstmt = $conn->prepare("SELECT child_id FROM kids_children WHERE child_id = ? AND kids_account_id = ? LIMIT 1");
    if (!$cstmt) {
        throw new Exception('Database error.');
    }
    $cstmt->bind_param('ii', $child_id, $kids_account_id);
    $cstmt->execute();
    $ok_child = (bool)$cstmt->get_result()->fetch_assoc();
    $cstmt->close();
    if (!$ok_child) {
        throw new Exception('Invalid child.');
    }

    // Validate game + fetch series/level for progression.
    $gstmt = $conn->prepare("SELECT game_id, series_key, level_number FROM kids_games WHERE game_id = ? AND is_active = 1 LIMIT 1");
    if (!$gstmt) {
        throw new Exception('Database error.');
    }
    $gstmt->bind_param('i', $game_id);
    $gstmt->execute();
    $game = $gstmt->get_result()->fetch_assoc();
    $gstmt->close();
    if (!$game) {
        throw new Exception('Game not found.');
    }

    $series_key = (string)($game['series_key'] ?? 'memory_match');
    $level_number = (int)($game['level_number'] ?? 1);
    if ($level_number < 1) {
        $level_number = 1;
    }

    // Enforce locked levels (must be <= max_unlocked_level).
    $max_unlocked = 1;
    $pstmt = $conn->prepare("SELECT max_unlocked_level FROM kids_game_progress WHERE child_id = ? AND series_key = ? LIMIT 1");
    if ($pstmt) {
        $pstmt->bind_param('is', $child_id, $series_key);
        $pstmt->execute();
        $row = $pstmt->get_result()->fetch_assoc();
        $pstmt->close();
        if ($row) {
            $max_unlocked = max(1, (int)$row['max_unlocked_level']);
        }
    }

    if ($level_number > $max_unlocked) {
        throw new Exception('This level is locked.');
    }

    $stmt = $conn->prepare("INSERT INTO kids_game_scores (child_id, game_id, score, moves, seconds, completed) VALUES (?, ?, ?, ?, ?, ?)");
    if (!$stmt) {
        throw new Exception('Database error.');
    }
    $m = is_null($moves) ? null : $moves;
    $s = is_null($seconds) ? null : $seconds;
    $stmt->bind_param('iiiiii', $child_id, $game_id, $score, $m, $s, $completed);
    $stmt->execute();
    $stmt->close();

    $next_game_id = 0;
    $new_max_unlocked = $max_unlocked;

    if ($completed) {
        // Determine the max active level in this series (so we don't unlock past it).
        $max_level = 1;
        $mx = $conn->prepare("SELECT MAX(level_number) AS m FROM kids_games WHERE series_key = ? AND is_active = 1");
        if ($mx) {
            $mx->bind_param('s', $series_key);
            $mx->execute();
            $max_level = max(1, (int)($mx->get_result()->fetch_assoc()['m'] ?? 1));
            $mx->close();
        }

        // Unlock the next level only if it exists.
        $unlock = min($max_level, $level_number + 1);

        // Upsert progress.
        $up = $conn->prepare("INSERT INTO kids_game_progress (child_id, series_key, max_unlocked_level) VALUES (?, ?, ?)\n            ON DUPLICATE KEY UPDATE max_unlocked_level = GREATEST(max_unlocked_level, VALUES(max_unlocked_level))");
        if ($up) {
            $up->bind_param('isi', $child_id, $series_key, $unlock);
            @$up->execute();
            $up->close();
        }

        $new_max_unlocked = max($max_unlocked, $unlock);

        if ($unlock > $level_number) {
            // Find the next level game id (if any).
            $n = $conn->prepare("SELECT game_id FROM kids_games WHERE series_key = ? AND level_number = ? AND is_active = 1 LIMIT 1");
            if ($n) {
                $n->bind_param('si', $series_key, $unlock);
                $n->execute();
                $next_game_id = (int)($n->get_result()->fetch_assoc()['game_id'] ?? 0);
                $n->close();
            }
        }
    }

    echo json_encode([
        'ok' => true,
        'series_key' => $series_key,
        'level_number' => $level_number,
        'max_unlocked_level' => $new_max_unlocked,
        'next_game_id' => $next_game_id,
        'next_url' => $next_game_id > 0 ? ('kids_game_play.php?game_id=' . $next_game_id) : null,
    ]);
} catch (Exception $e) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => $e->getMessage()]);
}
