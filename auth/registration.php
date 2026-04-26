<?php
/**
 * Safe Space - User Registration Page
 * Create Account – Signup with role selection (Community Member or Professional)
 */

require_once '../config/config.php';

// Redirect if already logged in
if (is_logged_in()) {
    redirect('../dashboard/index.php');
}

$errors = [];
$success = '';
$form_data = [];

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Sanitize inputs
    $full_name = sanitize_input($_POST['full_name'] ?? '');
    $phone = sanitize_input($_POST['phone'] ?? '');
    $email = sanitize_input($_POST['email'] ?? '');
    $gender = sanitize_input($_POST['gender'] ?? '');
    $password = $_POST['password'] ?? '';
    $confirm_password = $_POST['confirm_password'] ?? '';
    $user_type = sanitize_input($_POST['user_type'] ?? '');
    $terms_accepted = isset($_POST['terms_accepted']);

    // Professional-only fields
    $pro_specialization = sanitize_input($_POST['pro_specialization'] ?? '');
    $pro_license_number = sanitize_input($_POST['pro_license_number'] ?? '');
    $pro_license_state = sanitize_input($_POST['pro_license_state'] ?? '');
    $pro_license_country = sanitize_input($_POST['pro_license_country'] ?? '');
    $pro_degree = sanitize_input($_POST['pro_degree'] ?? '');
    $pro_degree_type = sanitize_input($_POST['pro_degree_type'] ?? '');
    $pro_education_institution = sanitize_input($_POST['pro_education_institution'] ?? '');
    $pro_graduation_year = sanitize_input($_POST['pro_graduation_year'] ?? '');
    $pro_years_experience = sanitize_input($_POST['pro_years_experience'] ?? '');
    $pro_consultation_fee = sanitize_input($_POST['pro_consultation_fee'] ?? '');
    $pro_languages = sanitize_input($_POST['pro_languages'] ?? '');
    $pro_therapy_approaches = sanitize_input($_POST['pro_therapy_approaches'] ?? '');
    $pro_bio = sanitize_input($_POST['pro_bio'] ?? '');
    $pro_works_with_kids = isset($_POST['pro_works_with_kids']) ? 1 : 0;
    
    // Store form data for repopulation
    $form_data = [
        'full_name' => $full_name,
        'phone' => $phone,
        'email' => $email,
        'gender' => $gender,
        'user_type' => $user_type,
        'pro_specialization' => $pro_specialization,
        'pro_license_number' => $pro_license_number,
        'pro_license_state' => $pro_license_state,
        'pro_license_country' => $pro_license_country,
        'pro_degree' => $pro_degree,
        'pro_degree_type' => $pro_degree_type,
        'pro_education_institution' => $pro_education_institution,
        'pro_graduation_year' => $pro_graduation_year,
        'pro_years_experience' => $pro_years_experience,
        'pro_consultation_fee' => $pro_consultation_fee,
        'pro_languages' => $pro_languages,
        'pro_therapy_approaches' => $pro_therapy_approaches,
        'pro_bio' => $pro_bio,
        'pro_works_with_kids' => $pro_works_with_kids
    ];
    
    // Validation
    if (empty($full_name)) {
        $errors[] = "Full Name is required.";
    } elseif (strlen($full_name) > 100) {
        $errors[] = "Full Name must be at most 100 characters.";
    }

    if (empty($phone)) {
        $errors[] = "Phone is required.";
    } elseif (strlen($phone) > 30) {
        $errors[] = "Phone must be at most 30 characters.";
    }
    
    if (empty($email)) {
        $errors[] = "Email is required.";
    } elseif (!validate_email($email)) {
        $errors[] = "Invalid email format.";
    }
    
    if (empty($password)) {
        $errors[] = "Password is required.";
    } elseif (strlen($password) < PASSWORD_MIN_LENGTH) {
        $errors[] = "Password must be at least " . PASSWORD_MIN_LENGTH . " characters long.";
    } elseif (!validate_password($password)) {
        $errors[] = "Password must contain at least one uppercase letter, one lowercase letter, one number, and one special character.";
    }
    
    if ($password !== $confirm_password) {
        $errors[] = "Passwords do not match.";
    }
    
    if (!in_array($user_type, ['patient', 'professional'])) {
        $errors[] = "Please select a valid role.";
    }

    if ($user_type === 'professional') {
        if ($pro_specialization === '') {
            $errors[] = 'Specialization is required for professional accounts.';
        }
        if ($pro_license_number === '') {
            $errors[] = 'License number is required for professional accounts.';
        }
        if ($pro_degree === '') {
            $errors[] = 'Degree is required for professional accounts.';
        }
        if ($pro_years_experience === '' || !is_numeric($pro_years_experience) || (int)$pro_years_experience < 0 || (int)$pro_years_experience > 80) {
            $errors[] = 'Please enter a valid years of experience (0-80).';
        }
        if ($pro_consultation_fee === '' || !is_numeric($pro_consultation_fee) || (float)$pro_consultation_fee < 0) {
            $errors[] = 'Please enter a valid consultation fee.';
        }
        if ($pro_graduation_year !== '' && (!ctype_digit($pro_graduation_year) || (int)$pro_graduation_year < 1950 || (int)$pro_graduation_year > ((int)date('Y') + 1))) {
            $errors[] = 'Please enter a valid graduation year.';
        }
    }
    
    if (!$terms_accepted) {
        $errors[] = "You must accept the terms and conditions.";
    }
    
    // Check if username or email already exists
    if (empty($errors)) {
        $db = Database::getInstance();
        $conn = $db->getConnection();
        
        $stmt = $conn->prepare("SELECT user_id FROM users WHERE email = ?");
        $stmt->bind_param("s", $email);
        $stmt->execute();
        $result = $stmt->get_result();
        
        if ($result->num_rows > 0) {
            $errors[] = "Email already exists.";
        }
        $stmt->close();
    }
    
    // If no errors, create the user
    if (empty($errors)) {
        $db = Database::getInstance();
        $conn = $db->getConnection();
        
        // Hash password
        $password_hash = hash_password($password);
        
        // Generate verification token
        $verification_token = generate_token(32);
        
        // Generate unique User ID
        $unique_user_id = generate_unique_user_id($full_name);
        
        // Generate username from email (everything before @)
        $username = explode('@', $email)[0];
        // Make username unique by appending random numbers if needed
        $check_stmt = $conn->prepare("SELECT COUNT(*) as count FROM users WHERE username = ?");
        $check_stmt->bind_param("s", $username);
        $check_stmt->execute();
        $result = $check_stmt->get_result();
        $row = $result->fetch_assoc();
        if ($row['count'] > 0) {
            $username = $username . rand(1000, 9999);
        }
        $check_stmt->close();
        
        // Insert user
        $stmt = $conn->prepare("INSERT INTO users (username, email, password_hash, full_name, phone, gender, user_type, unique_user_id, verification_token) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)");
        $stmt->bind_param("sssssssss", $username, $email, $password_hash, $full_name, $phone, $gender, $user_type, $unique_user_id, $verification_token);
        
        if ($stmt->execute()) {
            $user_id = $db->getLastInsertId();
            
            // If user is a professional, auto-verify and create entry in professionals table.
            if ($user_type === 'professional') {
                // Mark the account verified immediately.
                $verify_user = $conn->prepare("UPDATE users SET is_verified = 1, email_verified_at = NOW(), verification_token = NULL WHERE user_id = ?");
                if ($verify_user) {
                    $verify_user->bind_param('i', $user_id);
                    $verify_user->execute();
                    $verify_user->close();
                }

                // Ensure professional profile exists and is verified.
                if (function_exists('ensure_professionals_table')) {
                    ensure_professionals_table();
                }

                $specialization = $pro_specialization;
                $license_number = $pro_license_number;
                $license_state = $pro_license_state;
                $license_country = ($pro_license_country !== '') ? $pro_license_country : 'BD';
                $degree = $pro_degree;
                $degree_type = $pro_degree_type;
                $education_institution = $pro_education_institution;
                $graduation_year = $pro_graduation_year;
                $years = (int)$pro_years_experience;
                $fee = (float)$pro_consultation_fee;
                $languages = $pro_languages;
                $approaches = $pro_therapy_approaches;
                // Availability is configured after signup from the Availability page.
                $availability = '';
                $bio = $pro_bio;
                $works_with_kids = (int)$pro_works_with_kids;

                $is_accepting = 1;
                $status = 'verified';

                $stmt_prof = $conn->prepare(
                    "INSERT INTO professionals (
                        user_id, full_name, specialization, bio, consultation_fee, works_with_kids,
                        license_number, license_state, license_country,
                        degree, degree_type, education_institution, graduation_year,
                        years_of_experience, languages, therapy_approaches, availability_schedule,
                        is_accepting_patients, verification_status, verified_at
                    ) VALUES (
                        ?, ?, ?, NULLIF(?, ''), ?, ?,
                        ?, NULLIF(?, ''), NULLIF(?, ''),
                        ?, NULLIF(?, ''), NULLIF(?, ''), NULLIF(?, ''),
                        ?, NULLIF(?, ''), NULLIF(?, ''), NULLIF(?, ''),
                        ?, ?, NOW()
                    )"
                );
                if ($stmt_prof) {
                    $stmt_prof->bind_param(
                        'isssdisssssssisssis',
                        $user_id,
                        $full_name,
                        $specialization,
                        $bio,
                        $fee,
                        $works_with_kids,
                        $license_number,
                        $license_state,
                        $license_country,
                        $degree,
                        $degree_type,
                        $education_institution,
                        $graduation_year,
                        $years,
                        $languages,
                        $approaches,
                        $availability,
                        $is_accepting,
                        $status
                    );
                    $stmt_prof->execute();
                    $stmt_prof->close();
                }
            }
            
            // Log activity
            log_activity($user_id, 'registration', "User registered as $user_type");
            
            if ($user_type === 'professional') {
                set_flash_message('success', 'Registration successful! Your professional account is ready.');
                redirect('login.php');
            }

            set_flash_message('success', 'Registration successful! Please check your email to verify your account.');
            redirect('login.php');
        } else {
            $errors[] = "Registration failed. Please try again.";
        }
        
        $stmt->close();
    }
}

$page_title = "Create an Account";
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="description" content="Join Safe Space - A supportive mental health community for everyone">
    <title><?php echo $page_title; ?> | Safe Space</title>
    <link rel="stylesheet" href="../assets/css/styles.css">
    <style>
        :root {
            /* Map auth page tokens to the premium dark palette */
            --primary: var(--accent-primary);
            --primary-dark: rgba(57, 255, 20, 0.72);
            --text: var(--text-primary);
            --muted: var(--text-muted);
            --bg: var(--bg-primary);
            --accent-primary: var(--accent-primary);
        }
        * { box-sizing: border-box; }
        body {
            margin: 0;
            font-family: 'Manrope', 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            background:
                        radial-gradient(700px 360px at 18% 10%, rgba(57, 255, 20, 0.06), rgba(57, 255, 20, 0.0) 60%),
                        radial-gradient(720px 420px at 82% 18%, rgba(240, 247, 244, 0.04), rgba(240, 247, 244, 0.0) 64%),
                        linear-gradient(180deg, #0A1912 0%, #07110D 55%, #06100C 100%);
            color: var(--text);
            min-height: 100vh;
        }
        .page-shell {
            max-width: 1200px;
            margin: 0 auto;
            /* Offset for fixed header */
            padding: 118px 20px 60px;
        }
        header {
            /* Full-width, tall, stable header (matches landing header structure) */
            position: fixed;
            top: 0;
            left: 0;
            right: 0;
            width: 100%;
            height: 92px;
            background: var(--shell-bg);
            backdrop-filter: none;
            z-index: 50;
            border-bottom: 1px solid var(--shell-border);
        }
        .header-inner {
            height: 100%;
            max-width: 1200px;
            margin: 0 auto;
            padding: 0 20px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 18px;
        }
        .brand {
            display: flex;
            align-items: center;
            gap: 12px;
            font-weight: 700;
            font-size: 20px;
            color: var(--shell-text);
            text-decoration: none;
        }
        nav { display: flex; align-items: center; gap: 30px; }
        nav a { color: var(--shell-text-muted); text-decoration: none; font-weight: 600; font-size: 15px; transition: color 0.2s; }
        nav a:hover { color: var(--shell-text); }
        .nav-actions { display: flex; align-items: center; gap: 12px; }
        .header-btn {
            border: 0;
            cursor: pointer;
            border-radius: 14px;
            font-weight: 700;
            font-size: 15px;
            padding: 12px 18px;
            text-decoration: none;
            transition: transform 0.2s ease, box-shadow 0.2s ease, background 0.2s ease;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            white-space: nowrap;
        }
        .header-btn-ghost { background: transparent; color: rgba(254, 250, 224, 0.92); }
        .header-btn-primary {
            background: linear-gradient(135deg, rgba(57, 255, 20, 0.92), rgba(57, 255, 20, 0.74));
            color: #071009;
            box-shadow: 0 16px 34px rgba(0, 0, 0, 0.28);
        }
        .header-btn:hover { transform: translateY(-2px); }
        .auth-container {
            display: flex;
            justify-content: center;
            align-items: center;
            min-height: calc(100vh - 200px);
            padding: 40px 0;
        }
        .auth-card {
            background: var(--bg-card);
            border: 1px solid var(--border-soft);
            border-radius: 24px;
            padding: 40px;
            box-shadow: 0 18px 44px rgba(0, 0, 0, 0.28);
            width: 100%;
            max-width: 480px;
        }
        .auth-header {
            text-align: center;
            margin-bottom: 32px;
        }
        .auth-header h1 {
            font-size: 32px;
            margin: 0 0 8px;
            font-weight: 800;
            color: var(--text-primary);
        }
        .auth-header p {
            color: var(--text-muted);
            margin: 0;
            font-size: 16px;
        }
        .btn {
            border: 0;
            cursor: pointer;
            border-radius: 14px;
            font-weight: 700;
            font-size: 15px;
            padding: 14px 18px;
            text-decoration: none;
            transition: transform 0.2s ease, box-shadow 0.2s ease, background 0.2s ease;
            width: 100%;
            display: block;
            text-align: center;
        }
        .btn-primary {
            background: linear-gradient(135deg, rgba(57, 255, 20, 0.92), rgba(57, 255, 20, 0.74));
            color: #071009;
            box-shadow: 0 16px 34px rgba(0, 0, 0, 0.28);
        }
        .btn-primary:hover { transform: translateY(-2px); }
        .text-link {
            color: var(--text-secondary);
            text-decoration: none;
            font-weight: 600;
        }
        .text-link:hover { color: var(--accent-primary); text-decoration: underline; }
        .page-header { text-align: center; margin-bottom: 24px; }
        .page-header h1 { font-weight: 800; margin: 0; }
        .page-header p { color: var(--text-secondary); margin-top: 8px; }
        .role-selection { display: grid; grid-template-columns: 1fr 1fr; gap: 16px; margin-bottom: 24px; }
        .role-card { background: rgba(16, 27, 21, 0.72); border: 2px solid rgba(240, 247, 244, 0.14); border-radius: 16px; padding: 16px; cursor: pointer; transition: all var(--transition-fast); }
        .role-card.active, .role-card:hover { border-color: rgba(57, 255, 20, 0.45); box-shadow: 0 16px 34px rgba(0, 0, 0, 0.26); }
        .role-title { font-weight: 700; color: var(--text-primary); }
        .role-description { color: var(--text-muted); font-size: 0.9rem; }

        /* Override legacy mobile header rules (keeps updated header fixed) */
        @media (max-width: 768px) {
            header { position: fixed; height: 92px; }
            .header-inner { flex-wrap: wrap; justify-content: center; row-gap: 10px; padding: 10px 16px; }
            nav { width: 100%; justify-content: center; }
            .nav-actions { width: 100%; justify-content: center; }
        }
    </style>
</head>
<body>
    <div class="page-shell">
        <header>
            <div class="header-inner">
                <a class="brand" href="<?php echo is_logged_in() ? '../dashboard/index.php' : '../index.php'; ?>">
                    <img src="../images/logo.png" alt="Safe Space" style="width: 40px; height: 40px; border-radius: 12px; object-fit: cover; object-position: center;">
                    Safe Space
                </a>
                <nav>
                    <a href="../index.php#features">Features</a>
                    <a href="../index.php#about">About</a>
                    <a href="../index.php#stories">Stories</a>
                </nav>
                <div class="nav-actions">
                    <a class="header-btn header-btn-ghost" href="login.php">Sign In</a>
                    <a class="header-btn header-btn-primary" href="registration.php" aria-current="page">Get Started</a>
                </div>
            </div>
        </header>

        <div class="auth-container">
            <div class="auth-card">
                <div class="auth-header">
                    <h1>Create an Account</h1>
                    <p>Let's get started on a new journey</p>
                </div>

            <!-- Error Messages -->
            <?php if (!empty($errors)): ?>
                <div class="alert alert-error">
                    <?php foreach ($errors as $error): ?>
                        <p><?php echo htmlspecialchars($error); ?></p>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>

            <!-- Registration Form -->
            <form method="POST" action="" id="registrationForm" novalidate>
                <!-- Role Selection -->
                <div class="form-group">
                    <label class="form-label">I am joining as <span class="required">*</span></label>
                    <div class="role-selection">
                        <div class="role-card <?php echo ($form_data['user_type'] ?? '') === 'patient' ? 'active' : ''; ?>" onclick="selectRole('patient', event)">
                            <div class="role-icon">
                                <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24">
                                    <path d="M12 12c2.21 0 4-1.79 4-4s-1.79-4-4-4-4 1.79-4 4 1.79 4 4 4zm0 2c-2.67 0-8 1.34-8 4v2h16v-2c0-2.66-5.33-4-8-4z"/>
                                </svg>
                            </div>
                            <div class="role-title">Community Member</div>
                            <div class="role-description">Seek support, share experiences, and help others</div>
                        </div>
                        
                        <div class="role-card <?php echo ($form_data['user_type'] ?? '') === 'professional' ? 'active' : ''; ?>" onclick="selectRole('professional', event)">
                            <div class="role-icon">
                                <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24">
                                    <path d="M19 3H5c-1.1 0-2 .9-2 2v14c0 1.1.9 2 2 2h14c1.1 0 2-.9 2-2V5c0-1.1-.9-2-2-2zM9 17H7v-7h2v7zm4 0h-2V7h2v10zm4 0h-2v-4h2v4z"/>
                                </svg>
                            </div>
                            <div class="role-title">Professional</div>
                            <div class="role-description">Licensed mental health expert</div>
                        </div>
                    </div>
                    <input type="hidden" name="user_type" id="user_type" value="<?php echo htmlspecialchars($form_data['user_type'] ?? ''); ?>">
                </div>

                <!-- Professional Details (only for Professional role) -->
                <div id="professionalFields" style="display:none;">
                    <div class="form-group">
                        <label for="pro_specialization" class="form-label">Specialization <span class="required">*</span></label>
                        <div class="input-wrapper">
                            <input type="text" id="pro_specialization" name="pro_specialization" class="form-input" placeholder="e.g., Anxiety, Depression, Trauma" value="<?php echo htmlspecialchars($form_data['pro_specialization'] ?? ''); ?>">
                        </div>
                    </div>

                    <div class="form-group">
                        <label for="pro_bio" class="form-label">Short Bio</label>
                        <div class="input-wrapper">
                            <textarea id="pro_bio" name="pro_bio" class="form-input" style="min-height: 110px;" placeholder="A short introduction clients will see..."><?php echo htmlspecialchars($form_data['pro_bio'] ?? ''); ?></textarea>
                        </div>
                    </div>

                    <div class="form-group" style="display:grid; grid-template-columns: 1fr 1fr; gap: 12px;">
                        <div>
                            <label for="pro_consultation_fee" class="form-label">Consultation Fee <span class="required">*</span></label>
                            <div class="input-wrapper">
                                <input type="number" step="0.01" min="0" id="pro_consultation_fee" name="pro_consultation_fee" class="form-input" placeholder="e.g., 800" value="<?php echo htmlspecialchars($form_data['pro_consultation_fee'] ?? ''); ?>">
                            </div>
                        </div>
                        <div>
                            <label for="pro_years_experience" class="form-label">Years of Experience <span class="required">*</span></label>
                            <div class="input-wrapper">
                                <input type="number" min="0" max="80" id="pro_years_experience" name="pro_years_experience" class="form-input" placeholder="e.g., 5" value="<?php echo htmlspecialchars($form_data['pro_years_experience'] ?? ''); ?>">
                            </div>
                        </div>
                    </div>

                    <div class="form-group" style="display:grid; grid-template-columns: 1fr 1fr; gap: 12px;">
                        <div>
                            <label for="pro_license_number" class="form-label">License Number <span class="required">*</span></label>
                            <div class="input-wrapper">
                                <input type="text" id="pro_license_number" name="pro_license_number" class="form-input" placeholder="e.g., BD-PSY-12345" value="<?php echo htmlspecialchars($form_data['pro_license_number'] ?? ''); ?>">
                            </div>
                        </div>
                        <div>
                            <label for="pro_license_state" class="form-label">License State/Region</label>
                            <div class="input-wrapper">
                                <input type="text" id="pro_license_state" name="pro_license_state" class="form-input" placeholder="e.g., Dhaka" value="<?php echo htmlspecialchars($form_data['pro_license_state'] ?? ''); ?>">
                            </div>
                        </div>
                    </div>

                    <div class="form-group">
                        <label for="pro_license_country" class="form-label">License Country</label>
                        <div class="input-wrapper">
                            <input type="text" id="pro_license_country" name="pro_license_country" class="form-input" placeholder="e.g., BD" value="<?php echo htmlspecialchars($form_data['pro_license_country'] ?? ''); ?>">
                        </div>
                    </div>

                    <div class="form-group" style="display:grid; grid-template-columns: 1fr 1fr; gap: 12px;">
                        <div>
                            <label for="pro_degree" class="form-label">Degree <span class="required">*</span></label>
                            <div class="input-wrapper">
                                <input type="text" id="pro_degree" name="pro_degree" class="form-input" placeholder="e.g., MSc Psychology" value="<?php echo htmlspecialchars($form_data['pro_degree'] ?? ''); ?>">
                            </div>
                        </div>
                        <div>
                            <label for="pro_degree_type" class="form-label">Degree Type</label>
                            <div class="input-wrapper">
                                <input type="text" id="pro_degree_type" name="pro_degree_type" class="form-input" placeholder="e.g., Masters" value="<?php echo htmlspecialchars($form_data['pro_degree_type'] ?? ''); ?>">
                            </div>
                        </div>
                    </div>

                    <div class="form-group" style="display:grid; grid-template-columns: 1fr 1fr; gap: 12px;">
                        <div>
                            <label for="pro_education_institution" class="form-label">Education Institution</label>
                            <div class="input-wrapper">
                                <input type="text" id="pro_education_institution" name="pro_education_institution" class="form-input" placeholder="e.g., University of ..." value="<?php echo htmlspecialchars($form_data['pro_education_institution'] ?? ''); ?>">
                            </div>
                        </div>
                        <div>
                            <label for="pro_graduation_year" class="form-label">Graduation Year</label>
                            <div class="input-wrapper">
                                <input type="number" min="1950" max="<?php echo (int)date('Y') + 1; ?>" id="pro_graduation_year" name="pro_graduation_year" class="form-input" placeholder="e.g., 2020" value="<?php echo htmlspecialchars($form_data['pro_graduation_year'] ?? ''); ?>">
                            </div>
                        </div>
                    </div>

                    <div class="form-group">
                        <label for="pro_languages" class="form-label">Languages</label>
                        <div class="input-wrapper">
                            <input type="text" id="pro_languages" name="pro_languages" class="form-input" placeholder="e.g., English, Bangla" value="<?php echo htmlspecialchars($form_data['pro_languages'] ?? ''); ?>">
                        </div>
                    </div>

                    <div class="form-group">
                        <label for="pro_therapy_approaches" class="form-label">Therapy Approaches</label>
                        <div class="input-wrapper">
                            <textarea id="pro_therapy_approaches" name="pro_therapy_approaches" class="form-input" style="min-height: 110px;" placeholder="e.g., CBT, DBT, ACT, Mindfulness..."><?php echo htmlspecialchars($form_data['pro_therapy_approaches'] ?? ''); ?></textarea>
                        </div>
                    </div>

                    <div class="checkbox-wrapper" style="margin-top: 8px;">
                        <input type="checkbox" id="pro_works_with_kids" name="pro_works_with_kids" <?php echo ((int)($form_data['pro_works_with_kids'] ?? 0) === 1) ? 'checked' : ''; ?>>
                        <label for="pro_works_with_kids">I work with kids / teens</label>
                    </div>
                </div>
                <!-- Full Name -->
                <div class="form-group">
                    <label for="full_name" class="form-label">Full Name <span class="required">*</span></label>
                    <div class="input-wrapper">
                        <input type="text" id="full_name" name="full_name" class="form-input" placeholder="Your full name" value="<?php echo htmlspecialchars($form_data['full_name'] ?? ''); ?>" required>
                    </div>
                </div>

                <!-- Phone -->
                <div class="form-group">
                    <label for="phone" class="form-label">Phone <span class="required">*</span></label>
                    <div class="input-wrapper">
                        <input type="text" id="phone" name="phone" class="form-input" placeholder="e.g., +8801XXXXXXXXX" value="<?php echo htmlspecialchars($form_data['phone'] ?? ''); ?>" required>
                    </div>
                </div>

                <!-- Email -->
                <div class="form-group">
                    <label for="email" class="form-label">Email <span class="required">*</span></label>
                    <div class="input-wrapper">
                        <span class="input-icon">
                            <svg width="18" height="18" viewBox="0 0 24 24" fill="currentColor">
                                <path d="M20 4H4c-1.1 0-1.99.9-1.99 2L2 18c0 1.1.9 2 2 2h16c1.1 0 2-.9 2-2V6c0-1.1-.9-2-2-2zm0 4l-8 5-8-5V6l8 5 8-5v2z"/>
                            </svg>
                        </span>
                        <input 
                            type="email" 
                            id="email" 
                            name="email" 
                            class="form-input" 
                            placeholder="your.email@example.com"
                            value="<?php echo htmlspecialchars($form_data['email'] ?? ''); ?>"
                            required
                        >
                    </div>
                    <p class="helper-text">For account recovery only. We respect your privacy.</p>
                </div>

                <!-- Gender -->
                <div class="form-group">
                    <label class="form-label">Gender <span class="required">*</span></label>
                    <div style="display:flex; gap:12px; flex-wrap:wrap;">
                        <label><input type="radio" name="gender" value="male" <?php echo (($form_data['gender'] ?? '')==='male') ? 'checked' : ''; ?>> Male</label>
                        <label><input type="radio" name="gender" value="female" <?php echo (($form_data['gender'] ?? '')==='female') ? 'checked' : ''; ?>> Female</label>
                        <label><input type="radio" name="gender" value="other" <?php echo (($form_data['gender'] ?? '')==='other') ? 'checked' : ''; ?>> Other</label>
                    </div>
                </div>

                <!-- Password -->
                <div class="form-group">
                    <label for="password" class="form-label">Password <span class="required">*</span></label>
                    <div class="input-wrapper">
                        <span class="input-icon">
                            <svg width="18" height="18" viewBox="0 0 24 24" fill="currentColor">
                                <path d="M18 8h-1V6c0-2.76-2.24-5-5-5S7 3.24 7 6v2H6c-1.1 0-2 .9-2 2v10c0 1.1.9 2 2 2h12c1.1 0 2-.9 2-2V10c0-1.1-.9-2-2-2zm-6 9c-1.1 0-2-.9-2-2s.9-2 2-2 2 .9 2 2-.9 2-2 2zm3.1-9H8.9V6c0-1.71 1.39-3.1 3.1-3.1 1.71 0 3.1 1.39 3.1 3.1v2z"/>
                            </svg>
                        </span>
                        <input 
                            type="password" 
                            id="password" 
                            name="password" 
                            class="form-input" 
                            placeholder="Create a strong password"
                            required
                        >
                        <button type="button" class="password-toggle" onclick="togglePassword('password')">
                            <svg width="20" height="20" viewBox="0 0 24 24" fill="currentColor">
                                <path d="M12 4.5C7 4.5 2.73 7.61 1 12c1.73 4.39 6 7.5 11 7.5s9.27-3.11 11-7.5c-1.73-4.39-6-7.5-11-7.5zM12 17c-2.76 0-5-2.24-5-5s2.24-5 5-5 5 2.24 5 5-2.24 5-5 5zm0-8c-1.66 0-3 1.34-3 3s1.34 3 3 3 3-1.34 3-3-1.34-3-3-3z"/>
                            </svg>
                        </button>
                    </div>
                    <p class="helper-text">Min. 8 characters with uppercase, lowercase, number & special character</p>
                </div>

                <!-- Confirm Password -->
                <div class="form-group">
                    <label for="confirm_password" class="form-label">Confirm Password <span class="required">*</span></label>
                    <div class="input-wrapper">
                        <span class="input-icon">
                            <svg width="18" height="18" viewBox="0 0 24 24" fill="currentColor">
                                <path d="M18 8h-1V6c0-2.76-2.24-5-5-5S7 3.24 7 6v2H6c-1.1 0-2 .9-2 2v10c0 1.1.9 2 2 2h12c1.1 0 2-.9 2-2V10c0-1.1-.9-2-2-2zm-6 9c-1.1 0-2-.9-2-2s.9-2 2-2 2 .9 2 2-.9 2-2 2zm3.1-9H8.9V6c0-1.71 1.39-3.1 3.1-3.1 1.71 0 3.1 1.39 3.1 3.1v2z"/>
                            </svg>
                        </span>
                        <input 
                            type="password" 
                            id="confirm_password" 
                            name="confirm_password" 
                            class="form-input" 
                            placeholder="Re-enter your password"
                            required
                        >
                        <button type="button" class="password-toggle" onclick="togglePassword('confirm_password')">
                            <svg width="20" height="20" viewBox="0 0 24 24" fill="currentColor">
                                <path d="M12 4.5C7 4.5 2.73 7.61 1 12c1.73 4.39 6 7.5 11 7.5s9.27-3.11 11-7.5c-1.73-4.39-6-7.5-11-7.5zM12 17c-2.76 0-5-2.24-5-5s2.24-5 5-5 5 2.24 5 5-2.24 5-5 5zm0-8c-1.66 0-3 1.34-3 3s1.34 3 3 3 3-1.34 3-3-1.34-3-3-3z"/>
                            </svg>
                        </button>
                    </div>
                </div>

                <!-- Terms and Conditions -->
                <div class="checkbox-wrapper">
                    <input type="checkbox" id="terms_accepted" name="terms_accepted" required>
                    <label for="terms_accepted">
                        I agree to the <a href="#" class="text-link">Terms & Conditions</a> and <a href="#" class="text-link">Privacy Policy</a>
                    </label>
                </div>

                <!-- Submit Button -->
                <button type="submit" class="btn btn-primary btn-block">Create Account</button>

                <!-- Divider -->
                <div class="divider">Already have an account?</div>

                <!-- Login Link -->
                <div class="text-center">
                    <a href="login.php" class="text-link">Sign in to Safe Space</a>
                </div>
            </form>
        </div>
    </div>

    <script>
        // Role selection
        function selectRole(role, event) {
            // Remove active class from all cards
            document.querySelectorAll('.role-card').forEach(card => {
                card.classList.remove('active');
            });
            
            // Add active class to selected card
            event.currentTarget.classList.add('active');
            
            // Set hidden input value
            document.getElementById('user_type').value = role;

            // Toggle professional fields
            updateProfessionalFields();
        }

        function updateProfessionalFields() {
            const userType = document.getElementById('user_type').value;
            const proBox = document.getElementById('professionalFields');
            if (!proBox) return;
            proBox.style.display = (userType === 'professional') ? 'block' : 'none';
        }

        // Password toggle
        function togglePassword(fieldId) {
            const field = document.getElementById(fieldId);
            const type = field.getAttribute('type') === 'password' ? 'text' : 'password';
            field.setAttribute('type', type);
        }

        // Form validation
        document.getElementById('registrationForm').addEventListener('submit', function(e) {
            const userType = document.getElementById('user_type').value;
            if (!userType) {
                e.preventDefault();
                alert('Please select your role to continue');
                return false;
            }

            if (!confirm('Create your Safe Space account now?')) {
                e.preventDefault();
                return false;
            }
        });

        // Initial toggle on page load
        updateProfessionalFields();
    </script>
    </div>
</body>
</html>
