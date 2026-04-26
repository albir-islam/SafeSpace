<?php
require_once __DIR__ . '/../config/config.php';

header('Content-Type: application/json; charset=utf-8');

if (!is_logged_in()) {
    echo json_encode(['success' => false, 'message' => 'Authentication required']);
    exit;
}

check_session_timeout();

if (function_exists('ensure_professional_availability_table')) {
    ensure_professional_availability_table();
}
if (function_exists('ensure_professional_sessions_table')) {
    ensure_professional_sessions_table();
}

$professional_user_id = (int)($_GET['professional_id'] ?? 0);
$day = (int)($_GET['day'] ?? 0);

if ($professional_user_id <= 0) {
    echo json_encode(['success' => false, 'message' => 'Invalid professional']);
    exit;
}

if ($day !== 0 && ($day < 1 || $day > 7)) {
    echo json_encode(['success' => false, 'message' => 'Invalid day']);
    exit;
}

function ss_day_label(int $dayOfWeek): string {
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

function ss_time_to_hm(string $his): string {
    $his = trim($his);
    if ($his === '') {
        return '';
    }
    $dt = DateTime::createFromFormat('H:i:s', $his) ?: DateTime::createFromFormat('H:i', $his);
    if (!$dt) {
        return '';
    }
    return $dt->format('H:i');
}

function ss_parse_legacy_availability_events(?string $availability_schedule_raw): array {
    $availability_schedule_raw = trim((string)$availability_schedule_raw);
    if ($availability_schedule_raw === '') {
        return [];
    }

    $decoded = json_decode($availability_schedule_raw, true);
    if (!is_array($decoded) || json_last_error() !== JSON_ERROR_NONE) {
        return [];
    }

    // Legacy format: { timezone: '...', events: [ { start, end, title? } ] }
    if (isset($decoded['events']) && is_array($decoded['events'])) {
        return $decoded['events'];
    }

    // Back-compat: stored directly as an array of events
    if (function_exists('array_is_list') && array_is_list($decoded)) {
        return $decoded;
    }

    return [];
}

function ss_dt_from_iso(string $iso): ?DateTime {
    $iso = trim($iso);
    if ($iso === '') {
        return null;
    }
    try {
        return new DateTime($iso);
    } catch (Exception $e) {
        return null;
    }
}

$db = Database::getInstance();
$conn = $db->getConnection();

// If the professional is still using the legacy calendar-based availability (stored in professionals.availability_schedule),
// automatically translate it into weekly slots in professional_availability so the booking UI can work.
$hasAvailabilityRows = false;
$chk = $conn->prepare('SELECT 1 FROM professional_availability WHERE professional_id = ? LIMIT 1');
if ($chk) {
    $chk->bind_param('i', $professional_user_id);
    @$chk->execute();
    $hasAvailabilityRows = (bool)@$chk->get_result()->fetch_row();
    $chk->close();
}

if (!$hasAvailabilityRows) {
    $legacyRaw = '';
    $ps = $conn->prepare('SELECT availability_schedule FROM professionals WHERE user_id = ? LIMIT 1');
    if ($ps) {
        $ps->bind_param('i', $professional_user_id);
        @$ps->execute();
        $row = @$ps->get_result()->fetch_assoc();
        $legacyRaw = (string)($row['availability_schedule'] ?? '');
        $ps->close();
    }

    $events = ss_parse_legacy_availability_events($legacyRaw);
    if (!empty($events)) {
        $ins = $conn->prepare('INSERT IGNORE INTO professional_availability (professional_id, day_of_week, start_time, end_time) VALUES (?, ?, ?, ?)');
        if ($ins) {
            $seen = [];
            foreach ($events as $ev) {
                if (!is_array($ev)) {
                    continue;
                }
                $startIso = (string)($ev['start'] ?? '');
                $endIso = (string)($ev['end'] ?? '');
                $startDt = ss_dt_from_iso($startIso);
                $endDt = ss_dt_from_iso($endIso);
                if (!$startDt || !$endDt) {
                    continue;
                }

                $dayOfWeek = (int)$startDt->format('N'); // 1..7 (Mon..Sun)
                if ($dayOfWeek < 1 || $dayOfWeek > 7) {
                    continue;
                }

                $startTime = $startDt->format('H:i:s');
                $endTime = $endDt->format('H:i:s');
                if ($endTime <= $startTime) {
                    // Skip cross-midnight or invalid ranges in this weekly-slot model.
                    continue;
                }

                $key = $dayOfWeek . '|' . $startTime . '|' . $endTime;
                if (isset($seen[$key])) {
                    continue;
                }
                $seen[$key] = true;

                $ins->bind_param('iiss', $professional_user_id, $dayOfWeek, $startTime, $endTime);
                @$ins->execute();
            }
            $ins->close();
        }
    }
}

// Booked slots are reserved when requested or accepted.
$booked = [];
$bookStmt = $conn->prepare("SELECT selected_day, selected_slot_start, selected_slot_end
    FROM professional_sessions
    WHERE professional_user_id = ?
      AND status IN ('requested','accepted')
      AND selected_day IS NOT NULL
      AND selected_slot_start IS NOT NULL
      AND selected_slot_end IS NOT NULL");
if ($bookStmt) {
    $bookStmt->bind_param('i', $professional_user_id);
    $bookStmt->execute();
    $res = $bookStmt->get_result();
    while ($row = $res->fetch_assoc()) {
        $d = (int)($row['selected_day'] ?? 0);
        $s = ss_time_to_hm((string)($row['selected_slot_start'] ?? ''));
        $e = ss_time_to_hm((string)($row['selected_slot_end'] ?? ''));
        if ($d >= 1 && $d <= 7 && $s !== '' && $e !== '') {
            $booked[$d . '|' . $s . '|' . $e] = true;
        }
    }
    $bookStmt->close();
}

$sql = 'SELECT day_of_week, start_time, end_time FROM professional_availability WHERE professional_id = ?';
$types = 'i';
$params = [$professional_user_id];
if ($day !== 0) {
    $sql .= ' AND day_of_week = ?';
    $types .= 'i';
    $params[] = $day;
}
$sql .= ' ORDER BY day_of_week ASC, start_time ASC';

$stmt = $conn->prepare($sql);
if (!$stmt) {
    echo json_encode(['success' => false, 'message' => 'Database error']);
    exit;
}

$stmt->bind_param($types, ...$params);
$stmt->execute();
$res = $stmt->get_result();

$byDay = [];
while ($row = $res->fetch_assoc()) {
    $d = (int)($row['day_of_week'] ?? 0);
    if ($d < 1 || $d > 7) {
        continue;
    }

    $start = ss_time_to_hm((string)($row['start_time'] ?? ''));
    $end = ss_time_to_hm((string)($row['end_time'] ?? ''));
    if ($start === '' || $end === '') {
        continue;
    }

    $key = $d . '|' . $start . '|' . $end;
    if (isset($booked[$key])) {
        continue;
    }

    if (!isset($byDay[$d])) {
        $byDay[$d] = [];
    }

    $byDay[$d][] = [
        'start' => $start,
        'end' => $end,
    ];
}
$stmt->close();

$days = [];
ksort($byDay);
foreach ($byDay as $d => $slots) {
    if (empty($slots)) {
        continue;
    }
    $days[] = [
        'day' => (int)$d,
        'label' => ss_day_label((int)$d),
        'short' => ss_day_short((int)$d),
        'slots' => array_values($slots),
    ];
}

echo json_encode([
    'success' => true,
    'professional_id' => $professional_user_id,
    'days' => $days,
]);
