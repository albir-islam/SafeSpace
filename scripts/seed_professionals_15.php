<?php
/**
 * CLI-only seeder for local/dev.
 * - Creates/updates 15 dummy professional accounts with rich public profiles
 * - Creates a few demo client accounts and parents/kids
 * - Seeds a handful of adult + kids session requests for the professional inbox
 *
 * Usage (PowerShell):
 *   C:\xampp\php\php.exe .\scripts\seed_professionals_15.php
 */

require_once __DIR__ . '/../config/config.php';

if (php_sapi_name() !== 'cli') {
    http_response_code(404);
    exit("Not found\n");
}

function cli_out(string $msg): void {
    echo $msg . PHP_EOL;
}

function get_user_by_email(mysqli $conn, string $email): ?array {
    $stmt = $conn->prepare('SELECT user_id, username, user_type, is_verified, is_active FROM users WHERE email = ? LIMIT 1');
    if (!$stmt) return null;
    $stmt->bind_param('s', $email);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    return $row ?: null;
}

function ensure_user(mysqli $conn, string $email, string $username, string $passwordPlain, string $userType, string $fullName): int {
    $existing = get_user_by_email($conn, $email);
    $hash = password_hash($passwordPlain, PASSWORD_BCRYPT, ['cost' => 12]);

    if (!$existing) {
        $stmt = $conn->prepare('INSERT INTO users (username, email, password_hash, full_name, user_type, is_anonymous, is_verified, is_active) VALUES (?, ?, ?, ?, ?, 0, 1, 1)');
        if (!$stmt) throw new Exception('Failed to prepare INSERT users');
        $stmt->bind_param('sssss', $username, $email, $hash, $fullName, $userType);
        $stmt->execute();
        $stmt->close();
        return (int)$conn->insert_id;
    }

    $userId = (int)$existing['user_id'];
    $stmt = $conn->prepare('UPDATE users SET user_type = ?, is_verified = 1, is_active = 1, password_hash = ?, full_name = COALESCE(NULLIF(?, \'\'), full_name) WHERE user_id = ?');
    if (!$stmt) throw new Exception('Failed to prepare UPDATE users');
    $stmt->bind_param('sssi', $userType, $hash, $fullName, $userId);
    $stmt->execute();
    $stmt->close();

    return $userId;
}

function upsert_professional(mysqli $conn, array $p): void {
    $sql = "INSERT INTO professionals (
                user_id, full_name, specialization, bio, consultation_fee, works_with_kids,
                license_number, license_state, license_country,
                degree, degree_type, education_institution, graduation_year,
                years_of_experience, languages, therapy_approaches, availability_schedule,
                is_accepting_patients, verification_status, verified_at
            ) VALUES (
                ?, ?, ?, ?, ?, ?,
                ?, ?, ?,
                ?, ?, ?, ?,
                ?, ?, ?, ?,
                1, 'verified', NOW()
            )
            ON DUPLICATE KEY UPDATE
                full_name = VALUES(full_name),
                specialization = VALUES(specialization),
                bio = VALUES(bio),
                consultation_fee = VALUES(consultation_fee),
                works_with_kids = VALUES(works_with_kids),
                license_number = VALUES(license_number),
                license_state = VALUES(license_state),
                license_country = VALUES(license_country),
                degree = VALUES(degree),
                degree_type = VALUES(degree_type),
                education_institution = VALUES(education_institution),
                graduation_year = VALUES(graduation_year),
                years_of_experience = VALUES(years_of_experience),
                languages = VALUES(languages),
                therapy_approaches = VALUES(therapy_approaches),
                availability_schedule = VALUES(availability_schedule),
                is_accepting_patients = 1,
                verification_status = 'verified',
                verified_at = COALESCE(verified_at, NOW())";

    $stmt = $conn->prepare($sql);
    if (!$stmt) throw new Exception('Failed to prepare UPSERT professionals');

    $userId = (int)$p['user_id'];
    $fullName = (string)$p['full_name'];
    $spec = (string)$p['specialization'];
    $bio = (string)$p['bio'];
    $fee = (float)$p['consultation_fee'];
    $kids = (int)$p['works_with_kids'];

    $licenseNumber = (string)$p['license_number'];
    $licenseState = (string)$p['license_state'];
    $licenseCountry = (string)$p['license_country'];

    $degree = (string)$p['degree'];
    $degreeType = (string)$p['degree_type'];
    $edu = (string)$p['education_institution'];
    $gradYear = (int)$p['graduation_year'];

    $years = (int)$p['years_of_experience'];
    $languages = (string)$p['languages'];
    $approaches = (string)$p['therapy_approaches'];
    $availability = (string)$p['availability_schedule'];

    $stmt->bind_param(
        'isssdissssssiisss',
        $userId,
        $fullName,
        $spec,
        $bio,
        $fee,
        $kids,
        $licenseNumber,
        $licenseState,
        $licenseCountry,
        $degree,
        $degreeType,
        $edu,
        $gradYear,
        $years,
        $languages,
        $approaches,
        $availability
    );
    $stmt->execute();
    $stmt->close();
}

function ensure_demo_patient(mysqli $conn, string $email, string $username): int {
    $row = get_user_by_email($conn, $email);
    if ($row) return (int)$row['user_id'];

    $hash = password_hash('Client@123', PASSWORD_BCRYPT, ['cost' => 12]);
    $fullName = $username;
    $userType = 'patient';
    $stmt = $conn->prepare('INSERT INTO users (username, email, password_hash, full_name, user_type, is_anonymous, is_verified, is_active) VALUES (?, ?, ?, ?, ?, 0, 1, 1)');
    if (!$stmt) throw new Exception('Failed to prepare INSERT demo patient');
    $stmt->bind_param('sssss', $username, $email, $hash, $fullName, $userType);
    $stmt->execute();
    $stmt->close();
    return (int)$conn->insert_id;
}

function ensure_demo_parent_and_child(mysqli $conn, string $parentEmail, string $parentUsername, string $childName, int $childAge): array {
    $parentId = ensure_demo_patient($conn, $parentEmail, $parentUsername);

    // kids_accounts unique per parent
    $accStmt = $conn->prepare('SELECT kids_account_id FROM kids_accounts WHERE parent_user_id = ? LIMIT 1');
    if (!$accStmt) throw new Exception('Failed to prepare SELECT kids_accounts');
    $accStmt->bind_param('i', $parentId);
    $accStmt->execute();
    $accRow = $accStmt->get_result()->fetch_assoc();
    $accStmt->close();

    if (!$accRow) {
        $kidsUsername = 'kids_' . $parentUsername;
        $kidsPassHash = password_hash('Kids@123', PASSWORD_BCRYPT, ['cost' => 12]);
        $ins = $conn->prepare('INSERT INTO kids_accounts (parent_user_id, username, password_hash) VALUES (?, ?, ?)');
        if (!$ins) throw new Exception('Failed to prepare INSERT kids_accounts');
        $ins->bind_param('iss', $parentId, $kidsUsername, $kidsPassHash);
        $ins->execute();
        $ins->close();
        $kidsAccountId = (int)$conn->insert_id;
    } else {
        $kidsAccountId = (int)$accRow['kids_account_id'];
    }

    $childStmt = $conn->prepare('SELECT child_id FROM kids_children WHERE kids_account_id = ? AND child_name = ? LIMIT 1');
    if (!$childStmt) throw new Exception('Failed to prepare SELECT kids_children');
    $childStmt->bind_param('is', $kidsAccountId, $childName);
    $childStmt->execute();
    $childRow = $childStmt->get_result()->fetch_assoc();
    $childStmt->close();

    if (!$childRow) {
        $insC = $conn->prepare('INSERT INTO kids_children (kids_account_id, child_name, child_age) VALUES (?, ?, ?)');
        if (!$insC) throw new Exception('Failed to prepare INSERT kids_children');
        $insC->bind_param('isi', $kidsAccountId, $childName, $childAge);
        $insC->execute();
        $insC->close();
        $childId = (int)$conn->insert_id;
    } else {
        $childId = (int)$childRow['child_id'];
    }

    return ['parent_user_id' => $parentId, 'child_id' => $childId];
}

function demo_session_exists(mysqli $conn, int $proUserId, int $clientUserId, string $primaryConcern): bool {
    $stmt = $conn->prepare('SELECT session_id FROM professional_sessions WHERE professional_user_id = ? AND client_user_id = ? AND primary_concern = ? LIMIT 1');
    if (!$stmt) return false;
    $stmt->bind_param('iis', $proUserId, $clientUserId, $primaryConcern);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    return (bool)$row;
}

function insert_demo_session(mysqli $conn, array $s): void {
    $sql = 'INSERT INTO professional_sessions (
                professional_user_id, client_user_id, client_alias, child_id, is_kids_session,
                status, primary_concern, risk_level, preferred_session_type, preferred_duration_minutes,
                preferred_days, preferred_time_of_day, contact_preference,
                intake_problem, intake_goals, intake_symptoms, intake_context, client_notes
            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)';

    $stmt = $conn->prepare($sql);
    if (!$stmt) throw new Exception('Failed to prepare INSERT professional_sessions (demo)');

    $stmt->bind_param(
        'iisiissssissssssss',
        $s['professional_user_id'],
        $s['client_user_id'],
        $s['client_alias'],
        $s['child_id'],
        $s['is_kids_session'],
        $s['status'],
        $s['primary_concern'],
        $s['risk_level'],
        $s['preferred_session_type'],
        $s['preferred_duration_minutes'],
        $s['preferred_days'],
        $s['preferred_time_of_day'],
        $s['contact_preference'],
        $s['intake_problem'],
        $s['intake_goals'],
        $s['intake_symptoms'],
        $s['intake_context'],
        $s['client_notes']
    );

    $stmt->execute();
    $stmt->close();
}

try {
    $db = Database::getInstance();
    $conn = $db->getConnection();

    if (function_exists('ensure_professionals_table')) {
        ensure_professionals_table();
    }
    if (function_exists('ensure_professional_sessions_table')) {
        ensure_professional_sessions_table();
    }
    if (function_exists('ensure_kids_tables')) {
        ensure_kids_tables();
    }

    cli_out('Seeding 15 dummy professionals...');

    $password = 'Pro@12345';
    $seed = [
        ['name' => 'Dr. Amina Rahman', 'spec' => 'Anxiety & Stress', 'kids' => 1],
        ['name' => 'Dr. Faisal Hossain', 'spec' => 'Depression & Mood', 'kids' => 0],
        ['name' => 'Dr. Nabila Khan', 'spec' => 'Trauma & PTSD', 'kids' => 1],
        ['name' => 'Dr. Omar Siddique', 'spec' => 'Couples & Relationships', 'kids' => 0],
        ['name' => 'Dr. Samira Ahmed', 'spec' => 'OCD & Intrusive Thoughts', 'kids' => 0],
        ['name' => 'Dr. Rafiq Islam', 'spec' => 'Grief & Loss', 'kids' => 1],
        ['name' => 'Dr. Tania Chowdhury', 'spec' => 'Self-esteem & Confidence', 'kids' => 1],
        ['name' => 'Dr. Hasan Mahmud', 'spec' => 'Addiction Recovery', 'kids' => 0],
        ['name' => 'Dr. Zara Jahan', 'spec' => 'Teen Mental Health', 'kids' => 1],
        ['name' => 'Dr. Imran Ali', 'spec' => 'Workplace Burnout', 'kids' => 0],
        ['name' => 'Dr. Shreya Sen', 'spec' => 'Mindfulness & ACT', 'kids' => 1],
        ['name' => 'Dr. Karim Uddin', 'spec' => 'Anger & Emotion Regulation', 'kids' => 1],
        ['name' => 'Dr. Lina Sultana', 'spec' => 'Sleep & Lifestyle', 'kids' => 0],
        ['name' => 'Dr. Nadim Rahman', 'spec' => 'Social Anxiety', 'kids' => 0],
        ['name' => 'Dr. Farah Noor', 'spec' => 'Family Therapy', 'kids' => 1],
    ];

    $proUserIds = [];
    foreach ($seed as $i => $p) {
        $idx = $i + 1;
        $email = 'pro' . $idx . '@safespace.local';
        $username = 'pro' . $idx;
        $userId = ensure_user($conn, $email, $username, $password, 'professional', $p['name']);

        $fee = 600 + ($idx * 25);
        $years = min(18, 2 + $idx);
        $grad = 2010 + ($idx % 12);

        upsert_professional($conn, [
            'user_id' => $userId,
            'full_name' => $p['name'],
            'specialization' => $p['spec'],
            'bio' => "Hi, I’m {$p['name']}. I provide evidence-based, compassionate support for {$p['spec']}. Sessions are collaborative and goal-focused.",
            'consultation_fee' => (float)$fee,
            'works_with_kids' => (int)$p['kids'],
            'license_number' => 'SS-DEMO-' . str_pad((string)$idx, 3, '0', STR_PAD_LEFT),
            'license_state' => 'Dhaka',
            'license_country' => 'BD',
            'degree' => 'MSc Psychology',
            'degree_type' => 'Masters',
            'education_institution' => 'Safe Space Demo University',
            'graduation_year' => (int)$grad,
            'years_of_experience' => (int)$years,
            'languages' => 'English, Bangla',
            'therapy_approaches' => "CBT\nDBT skills\nMindfulness\nSolution-focused",
            'availability_schedule' => 'Mon–Thu (6pm–10pm), Sat (10am–2pm)',
        ]);

        $proUserIds[] = $userId;
        cli_out(" - Ensured {$email} (user_id={$userId})");
    }

    cli_out('Seeding demo clients...');
    $clientIds = [];
    for ($i = 1; $i <= 5; $i++) {
        $email = 'client' . $i . '@safespace.local';
        $username = 'client' . $i;
        $cid = ensure_demo_patient($conn, $email, $username);
        $clientIds[] = $cid;
        cli_out(" - Ensured {$email} (user_id={$cid})");
    }

    cli_out('Seeding demo parents/kids...');
    $kid1 = ensure_demo_parent_and_child($conn, 'parent1@safespace.local', 'parent1', 'Ari', 9);
    $kid2 = ensure_demo_parent_and_child($conn, 'parent2@safespace.local', 'parent2', 'Maya', 11);

    cli_out('Seeding session requests (adult + kids)...');
    $demoSessions = [];

    // Adult sessions
    $demoSessions[] = [
        'professional_user_id' => $proUserIds[0],
        'client_user_id' => $clientIds[0],
        'client_alias' => function_exists('professional_client_alias') ? professional_client_alias($clientIds[0]) : ('Client-' . $clientIds[0]),
        'child_id' => null,
        'is_kids_session' => 0,
        'status' => 'requested',
        'primary_concern' => 'Demo: Anxiety at work',
        'risk_level' => 'medium',
        'preferred_session_type' => 'video',
        'preferred_duration_minutes' => 50,
        'preferred_days' => 'Mon, Wed',
        'preferred_time_of_day' => 'Evening',
        'contact_preference' => 'in_app',
        'intake_problem' => 'Feeling overwhelmed with deadlines and constant worry.',
        'intake_goals' => 'Reduce anxiety and build coping tools.',
        'intake_symptoms' => 'Racing thoughts, trouble sleeping, tension.',
        'intake_context' => 'Started after a role change at work.',
        'client_notes' => 'Prefer gentle pacing and homework reminders.'
    ];

    $demoSessions[] = [
        'professional_user_id' => $proUserIds[2],
        'client_user_id' => $clientIds[1],
        'client_alias' => function_exists('professional_client_alias') ? professional_client_alias($clientIds[1]) : ('Client-' . $clientIds[1]),
        'child_id' => null,
        'is_kids_session' => 0,
        'status' => 'requested',
        'primary_concern' => 'Demo: Panic episodes',
        'risk_level' => 'high',
        'preferred_session_type' => 'call',
        'preferred_duration_minutes' => 45,
        'preferred_days' => 'Tue, Thu',
        'preferred_time_of_day' => 'Afternoon',
        'contact_preference' => 'email',
        'intake_problem' => 'Sudden panic with chest tightness and fear of losing control.',
        'intake_goals' => 'Learn grounding techniques and understand triggers.',
        'intake_symptoms' => 'Shortness of breath, dizziness, fear of going out.',
        'intake_context' => 'Happened after a stressful family event.',
        'client_notes' => 'Email is easiest for scheduling.'
    ];

    // Kids sessions (only for kids-friendly pros)
    $demoSessions[] = [
        'professional_user_id' => $proUserIds[0],
        'client_user_id' => $kid1['parent_user_id'],
        'client_alias' => 'Parent-' . $kid1['parent_user_id'],
        'child_id' => $kid1['child_id'],
        'is_kids_session' => 1,
        'status' => 'requested',
        'primary_concern' => 'Demo: School anxiety (kid)',
        'risk_level' => 'low',
        'preferred_session_type' => 'video',
        'preferred_duration_minutes' => 45,
        'preferred_days' => 'Sat',
        'preferred_time_of_day' => 'Morning',
        'contact_preference' => 'in_app',
        'intake_problem' => 'Worries a lot before school and avoids homework.',
        'intake_goals' => 'Build confidence and routines that feel safe.',
        'intake_symptoms' => 'Stomach aches before school, irritability.',
        'intake_context' => 'Started after changing classes.',
        'client_notes' => 'Please include parent in first 10 minutes.'
    ];

    $demoSessions[] = [
        'professional_user_id' => $proUserIds[8],
        'client_user_id' => $kid2['parent_user_id'],
        'client_alias' => 'Parent-' . $kid2['parent_user_id'],
        'child_id' => $kid2['child_id'],
        'is_kids_session' => 1,
        'status' => 'requested',
        'primary_concern' => 'Demo: Low mood (teen)',
        'risk_level' => 'medium',
        'preferred_session_type' => 'call',
        'preferred_duration_minutes' => 50,
        'preferred_days' => 'Mon, Thu',
        'preferred_time_of_day' => 'Evening',
        'contact_preference' => 'in_app',
        'intake_problem' => 'Feels down and withdrawn after social conflicts.',
        'intake_goals' => 'Improve mood and healthy coping strategies.',
        'intake_symptoms' => 'Low energy, less interest in hobbies.',
        'intake_context' => 'Bullying concerns at school.',
        'client_notes' => 'Kid prefers phone over video.'
    ];

    $inserted = 0;
    foreach ($demoSessions as $s) {
        $pc = (string)$s['primary_concern'];
        $proId = (int)$s['professional_user_id'];
        $clientId = (int)$s['client_user_id'];
        if (demo_session_exists($conn, $proId, $clientId, $pc)) {
            continue;
        }
        insert_demo_session($conn, $s);
        $inserted++;
    }

    cli_out("Inserted {$inserted} new demo session request(s).");
    cli_out('Done.');

} catch (Throwable $e) {
    cli_out('Seed failed: ' . $e->getMessage());
    exit(1);
}
