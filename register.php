<?php

session_start();

require_once 'db.php';

/* =========================================
   REDIRECT ALREADY AUTHENTICATED USERS
========================================= */

if (isset($_SESSION['user_id'])) {

    $userCheck = $pdo->prepare(
        "SELECT user_id, role, account_status
         FROM users
         WHERE user_id = ?
         LIMIT 1"
    );

    $userCheck->execute([$_SESSION['user_id']]);

    $loggedInUser = $userCheck->fetch();

    if (
        $loggedInUser &&
        $loggedInUser['account_status'] === 'active'
    ) {

        if ($loggedInUser['role'] === 'admin') {
            header("Location: admin-dashboard.php");
            exit;
        }

        if ($loggedInUser['role'] === 'citizen') {
            header("Location: profile.php");
            exit;
        }

        if ($loggedInUser['role'] === 'responder') {
            header("Location: responder-dashboard.php");
            exit;
        }

    }

    session_unset();
    session_destroy();

    header("Location: login.php");
    exit;
}

/* =========================================
   INITIALISE FORM VARIABLES
========================================= */

$errors = [];
$successMessage = '';

$fullName = '';
$email = '';
$phone = '';
$county = '';

/* =========================================
   CSRF TOKEN
========================================= */

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

/* =========================================
   COUNTY LIST
========================================= */

$counties = [
    'Mombasa', 'Kwale', 'Kilifi', 'Tana River', 'Lamu',
    'Taita Taveta', 'Garissa', 'Wajir', 'Mandera',
    'Marsabit', 'Isiolo', 'Meru', 'Tharaka-Nithi',
    'Embu', 'Kitui', 'Machakos', 'Makueni',
    'Nyandarua', 'Nyeri', 'Kirinyaga', 'Murang\'a',
    'Kiambu', 'Turkana', 'West Pokot', 'Samburu',
    'Trans Nzoia', 'Uasin Gishu', 'Elgeyo-Marakwet',
    'Nandi', 'Baringo', 'Laikipia', 'Nakuru',
    'Narok', 'Kajiado', 'Kericho', 'Bomet',
    'Kakamega', 'Vihiga', 'Bungoma', 'Busia',
    'Siaya', 'Kisumu', 'Homa Bay', 'Migori',
    'Kisii', 'Nyamira', 'Nairobi'
];

/* =========================================
   PROCESS REGISTRATION
========================================= */

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $fullName = trim($_POST['fullName'] ?? '');
    $email = strtolower(trim($_POST['email'] ?? ''));
    $phone = trim($_POST['phone'] ?? '');
    $county = trim($_POST['county'] ?? '');

    $password = $_POST['password'] ?? '';
    $confirmPassword = $_POST['confirmPassword'] ?? '';

    /* =====================================
       VERIFY CSRF TOKEN
    ===================================== */

    $submittedToken = $_POST['csrf_token'] ?? '';

    if (
        !is_string($submittedToken) ||
        !hash_equals($_SESSION['csrf_token'], $submittedToken)
    ) {
        $errors[] = "Your session has expired. Please refresh the page and try again.";
    }

    /* =====================================
       VALIDATE FULL NAME
    ===================================== */

    if (strlen($fullName) < 3 || strlen($fullName) > 100) {
        $errors[] = "Your full name must contain between 3 and 100 characters.";
    }

    /* =====================================
       VALIDATE EMAIL
    ===================================== */

    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $errors[] = "Please enter a valid email address.";
    }

    if (strlen($email) > 254) {
        $errors[] = "Your email address is too long.";
    }

    /* =====================================
       NORMALISE KENYAN PHONE NUMBER
    ===================================== */

    $cleanPhone = preg_replace('/[\s\-\(\)]/', '', $phone);

    if (preg_match('/^0([71][0-9]{8})$/', $cleanPhone, $matches)) {

        $cleanPhone = '+254' . $matches[1];

    } elseif (preg_match('/^254([71][0-9]{8})$/', $cleanPhone, $matches)) {

        $cleanPhone = '+254' . $matches[1];

    } elseif (!preg_match('/^\+254[71][0-9]{8}$/', $cleanPhone)) {

        $errors[] = "Enter a valid Kenyan mobile number, for example 0712345678 or +254712345678.";

    }

    /* =====================================
       VALIDATE COUNTY
    ===================================== */

    if (!in_array($county, $counties, true)) {
        $errors[] = "Please select a valid county.";
    }

    /* =====================================
       VALIDATE PASSWORD
    ===================================== */

    if (strlen($password) < 8) {
        $errors[] = "Your password must contain at least 8 characters.";
    }

    if (
        !preg_match('/[A-Z]/', $password) ||
        !preg_match('/[a-z]/', $password) ||
        !preg_match('/[0-9]/', $password)
    ) {
        $errors[] = "Your password must include an uppercase letter, a lowercase letter and a number.";
    }

    if ($password !== $confirmPassword) {
        $errors[] = "Your passwords do not match.";
    }

    /* =====================================
       VALIDATE TERMS ACCEPTANCE
    ===================================== */

    if (!isset($_POST['terms'])) {
        $errors[] = "You must accept the Terms of Service and Privacy Policy.";
    }

    /* =====================================
       CHECK DUPLICATE EMAIL AND PHONE
    ===================================== */

    if (empty($errors)) {

        try {

            $checkQuery = $pdo->prepare(
                "SELECT email, phone
                 FROM users
                 WHERE email = :email OR phone = :phone"
            );

            $checkQuery->execute([
                ':email' => $email,
                ':phone' => $cleanPhone
            ]);

            $existingUser = $checkQuery->fetch();

            if ($existingUser) {

                if (strcasecmp($existingUser['email'], $email) === 0) {
                    $errors[] = "This email address is already registered. Please sign in instead.";
                }

                if ($existingUser['phone'] === $cleanPhone) {
                    $errors[] = "This phone number is already registered. Please use another number.";
                }

            }

        } catch (PDOException $e) {

            error_log("CrimeWatch registration check error: " . $e->getMessage());

            $errors[] = "We could not process your registration. Please try again.";

        }

    }

    /* =====================================
       SAVE NEW USER
    ===================================== */

    if (empty($errors)) {

        try {

            $passwordHash = password_hash($password, PASSWORD_DEFAULT);

            $insertQuery = $pdo->prepare(
                "INSERT INTO users
                (
                    full_name,
                    email,
                    phone,
                    county,
                    password_hash,
                    role,
                    account_status
                )
                VALUES
                (
                    :full_name,
                    :email,
                    :phone,
                    :county,
                    :password_hash,
                    'citizen',
                    'active'
                )"
            );

            $insertQuery->execute([
                ':full_name' => $fullName,
                ':email' => $email,
                ':phone' => $cleanPhone,
                ':county' => $county,
                ':password_hash' => $passwordHash
            ]);

            $successMessage = "Your CrimeWatch account has been created successfully. You can now sign in.";

            $fullName = '';
            $email = '';
            $phone = '';
            $county = '';

            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));

        } catch (PDOException $e) {

            error_log("CrimeWatch registration error: " . $e->getMessage());

            if ($e->getCode() === '23000') {

                $errors[] = "An account with this email address or phone number already exists.";

            } else {

                $errors[] = "Account creation failed. Please try again later.";

            }

        }

    }

}

?>

<!DOCTYPE html>
<html lang="en">

<head>

<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>Create Account | CrimeWatch</title>

<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>

<link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&family=Plus+Jakarta+Sans:wght@500;600;700;800&display=swap" rel="stylesheet">

<link rel="stylesheet"
href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">

<style>

* {
    margin: 0;
    padding: 0;
    box-sizing: border-box;
}

:root {
    --primary: #6941C6;
    --primary-dark: #5232A3;
    --secondary: #2563EB;
    --dark: #101828;
    --text: #475467;
    --light: #F8F9FC;
    --white: #FFFFFF;
    --lavender: #F3F0FF;
    --red: #DC2626;
    --green: #16A34A;
    --border: #EAECF0;
}

body {
    font-family: 'DM Sans', sans-serif;
    background: var(--light);
    color: var(--text);
    line-height: 1.7;
    min-height: 100vh;
    display: flex;
    flex-direction: column;
}

h1, h2, h3 {
    font-family: 'Plus Jakarta Sans', sans-serif;
    color: var(--dark);
    line-height: 1.3;
}

a {
    text-decoration: none;
    color: inherit;
}

button, input, select {
    font-family: inherit;
}

button {
    cursor: pointer;
}

.container {
    width: 90%;
    max-width: 1200px;
    margin: auto;
}

/* NAVIGATION */

header {
    background: white;
    border-bottom: 1px solid var(--border);
}

nav {
    min-height: 78px;
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 20px;
}

.logo {
    display: flex;
    align-items: center;
    gap: 10px;
    font-family: 'Plus Jakarta Sans', sans-serif;
    font-size: 22px;
    font-weight: 800;
    color: var(--dark);
}

.logo-icon {
    width: 40px;
    height: 40px;
    border-radius: 11px;
    display: flex;
    align-items: center;
    justify-content: center;
    background: linear-gradient(135deg, #6941C6, #2563EB);
    color: white;
    font-size: 22px;
}

.logo span {
    color: var(--primary);
}

.nav-links {
    display: flex;
    align-items: center;
    gap: 28px;
}

.nav-links a {
    font-size: 14px;
    font-weight: 600;
    color: var(--text);
    transition: 0.3s;
}

.nav-links a:hover {
    color: var(--primary);
}

.nav-actions a {
    font-size: 13px;
    font-weight: 700;
    background: var(--primary);
    color: white;
    padding: 11px 19px;
    border-radius: 8px;
}

.menu-toggle {
    display: none;
    background: none;
    border: none;
    font-size: 24px;
    color: var(--dark);
}

/* REGISTRATION SECTION */

.register-section {
    flex: 1;
    padding: 55px 0;
}

.register-container {
    width: 100%;
    max-width: 1100px;
    margin: auto;
    display: grid;
    grid-template-columns: 0.85fr 1.15fr;
    background: white;
    border-radius: 22px;
    overflow: hidden;
    box-shadow: 0 15px 45px rgba(16,24,40,0.07);
    border: 1px solid var(--border);
}

/* LEFT PANEL */

.register-left {
    background:
        radial-gradient(circle at 80% 15%, rgba(255,255,255,0.15), transparent 30%),
        linear-gradient(145deg, #6941C6, #2563EB);
    padding: 50px 40px;
    color: white;
    display: flex;
    flex-direction: column;
    justify-content: space-between;
}

.register-left h1 {
    color: white;
    font-size: 34px;
    margin-bottom: 18px;
}

.register-left p {
    color: rgba(255,255,255,0.88);
    font-size: 14px;
}

.welcome-label {
    display: inline-block;
    font-size: 12px;
    font-weight: 700;
    letter-spacing: 1px;
    text-transform: uppercase;
    margin-bottom: 20px;
    color: #E9D5FF;
}

.register-illustration {
    min-height: 230px;
    display: flex;
    align-items: center;
    justify-content: center;
    position: relative;
}

.illustration-circle {
    width: 175px;
    height: 175px;
    background: rgba(255,255,255,0.15);
    border: 1px solid rgba(255,255,255,0.3);
    border-radius: 50%;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 70px;
    position: relative;
}

.illustration-circle::before {
    content: "";
    position: absolute;
    width: 220px;
    height: 220px;
    border: 1px dashed rgba(255,255,255,0.35);
    border-radius: 50%;
}

.illustration-tag {
    position: absolute;
    background: white;
    color: var(--primary);
    padding: 10px 14px;
    border-radius: 9px;
    font-size: 11px;
    font-weight: 700;
    box-shadow: 0 5px 20px rgba(0,0,0,0.1);
}

.illustration-tag i {
    margin-right: 5px;
}

.tag-one {
    top: 25px;
    right: 0;
}

.tag-two {
    bottom: 25px;
    left: 0;
}

.register-left-footer {
    font-size: 12px;
    color: rgba(255,255,255,0.8);
}

/* RIGHT PANEL */

.register-right {
    padding: 45px;
}

.form-header {
    margin-bottom: 25px;
}

.form-header h2 {
    font-size: 27px;
    margin-bottom: 8px;
}

.form-header p {
    font-size: 13px;
}

/* FORM */

.form-row {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 17px;
}

.form-group {
    margin-bottom: 17px;
}

.form-group label {
    display: block;
    color: var(--dark);
    font-size: 12px;
    font-weight: 700;
    margin-bottom: 7px;
}

.form-group input,
.form-group select {
    width: 100%;
    padding: 12px 13px;
    border: 1px solid #D0D5DD;
    border-radius: 8px;
    font-size: 12px;
    color: var(--dark);
    outline: none;
    background: white;
    transition: 0.3s;
}

.form-group input:focus,
.form-group select:focus {
    border-color: var(--primary);
    box-shadow: 0 0 0 3px rgba(105,65,198,0.10);
}

.form-group input::placeholder {
    color: #98A2B3;
}

.input-wrapper {
    position: relative;
}

.password-input {
    padding-right: 65px !important;
}

.toggle-password {
    position: absolute;
    right: 12px;
    top: 50%;
    transform: translateY(-50%);
    border: none;
    background: none;
    color: var(--primary);
    font-size: 11px;
    font-weight: 700;
}

/* FIELD HINT */

.field-hint {
    font-size: 10px;
    color: #667085;
    margin-top: 5px;
}

/* PASSWORD STRENGTH */

.password-strength {
    margin-top: 9px;
}

.strength-bars {
    display: flex;
    gap: 5px;
    margin-bottom: 5px;
}

.strength-bars span {
    height: 4px;
    flex: 1;
    border-radius: 5px;
    background: #EAECF0;
}

.strength-text {
    font-size: 10px;
    color: #667085;
}

/* TERMS */

.terms-group {
    display: flex;
    align-items: flex-start;
    gap: 9px;
    margin: 12px 0 20px;
}

.terms-group input {
    margin-top: 5px;
    accent-color: var(--primary);
    width: 15px;
    height: 15px;
    flex-shrink: 0;
}

.terms-group label {
    font-size: 11px;
    line-height: 1.6;
}

.terms-group a {
    color: var(--primary);
    font-weight: 700;
}

/* BUTTON */

.register-button {
    width: 100%;
    padding: 14px;
    border: none;
    border-radius: 9px;
    background: var(--primary);
    color: white;
    font-size: 14px;
    font-weight: 700;
    transition: 0.3s;
}

.register-button:hover {
    background: var(--primary-dark);
    transform: translateY(-2px);
}

.login-prompt {
    text-align: center;
    margin-top: 20px;
    font-size: 12px;
}

.login-prompt a {
    color: var(--primary);
    font-weight: 700;
}

/* FORM MESSAGES */

.form-message {
    padding: 12px;
    border-radius: 8px;
    margin-bottom: 17px;
    font-size: 12px;
}

.form-message.error {
    background: #FEE2E2;
    color: #991B1B;
}

.form-message.success {
    background: #DCFCE7;
    color: #166534;
}

.form-message ul {
    padding-left: 18px;
}

.form-message li {
    margin: 3px 0;
}

/* FOOTER */

footer {
    background: #101828;
    color: #D0D5DD;
    padding: 22px 0;
}

.footer-content {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 15px;
    font-size: 12px;
}

.footer-links {
    display: flex;
    gap: 20px;
}

.footer-links a:hover {
    color: #A78BFA;
}

/* RESPONSIVE */

@media(max-width: 1000px) {

    .register-left {
        padding: 40px 30px;
    }

    .register-right {
        padding: 40px 30px;
    }

    .nav-links {
        gap: 15px;
    }

}

@media(max-width: 768px) {

    .menu-toggle {
        display: block;
    }

    .nav-links {
        display: none;
        position: absolute;
        top: 78px;
        left: 0;
        width: 100%;
        background: white;
        flex-direction: column;
        align-items: stretch;
        padding: 20px 5%;
        gap: 0;
        box-shadow: 0 10px 20px rgba(0,0,0,0.08);
        z-index: 1000;
    }

    .nav-links.show {
        display: flex;
    }

    .nav-links a {
        padding: 13px 0;
        border-bottom: 1px solid var(--border);
        font-size: 14px;
    }

    .nav-actions {
        display: none;
    }

    .register-section {
        padding: 40px 0;
    }

    .register-container {
        grid-template-columns: 1fr;
        max-width: 550px;
    }

    .register-left {
        padding: 35px;
    }

    .register-left h1 {
        font-size: 29px;
    }

    .register-illustration {
        min-height: 180px;
    }

    .illustration-circle {
        width: 130px;
        height: 130px;
        font-size: 55px;
    }

    .illustration-circle::before {
        width: 165px;
        height: 165px;
    }

    .register-left-footer {
        margin-top: 15px;
    }

    .register-right {
        padding: 40px 35px;
    }

}

@media(max-width: 500px) {

    .logo {
        font-size: 19px;
    }

    .logo-icon {
        width: 36px;
        height: 36px;
    }

    .register-left {
        padding: 30px 23px;
    }

    .register-right {
        padding: 32px 23px;
    }

    .form-row {
        grid-template-columns: 1fr;
        gap: 0;
    }

    .form-header h2 {
        font-size: 24px;
    }

    .footer-content {
        flex-direction: column;
        text-align: center;
    }

    .footer-links {
        flex-wrap: wrap;
        justify-content: center;
    }

}

</style>

</head>

<body>

<header>

<div class="container">

<nav>

<a href="index.php" class="logo">

    <div class="logo-icon">
        <i class="fa-solid fa-shield-halved"></i>
    </div>

    <div>Crime<span>Watch</span></div>

</a>

<div class="nav-links" id="navLinks">

<a href="index.php">Home</a>
<a href="about.html">About</a>
<a href="how-it-works.html">How It Works</a>
<a href="emergency-services.html">Emergency Services</a>
<a href="contact.html">Contact</a>

</div>

<div class="nav-actions">
    <a href="login.php">Sign In</a>
</div>

<button
    class="menu-toggle"
    id="menuToggle"
    aria-label="Toggle navigation"
    aria-expanded="false">

    <i class="fa-solid fa-bars"></i>

</button>

</nav>

</div>

</header>

<main class="register-section">

<div class="container">

<div class="register-container">

<!-- LEFT PANEL -->

<div class="register-left">

<div>

<span class="welcome-label">Join CrimeWatch</span>

<h1>Be Part of a Safer Community.</h1>

<p>
Create your account to manage your reports,
follow up on submissions and access your
CrimeWatch citizen profile.
</p>

</div>

<div class="register-illustration">

<div class="illustration-circle">
    <i class="fa-solid fa-shield-halved"></i>
</div>

<div class="illustration-tag tag-one">
    <i class="fa-solid fa-lock"></i>
    Account Security
</div>

<div class="illustration-tag tag-two">
    <i class="fa-solid fa-users"></i>
    Safer Communities
</div>

</div>

<div class="register-left-footer">
Your voice matters. Help build safer communities.
</div>

</div>

<!-- RIGHT PANEL -->

<div class="register-right">

<div class="form-header">

<h2>Create Your Account</h2>

<p>
Enter your details to get started with CrimeWatch.
</p>

</div>

<?php if (!empty($errors)): ?>

<div class="form-message error" role="alert">

<strong>Please correct the following:</strong>

<ul>

<?php foreach ($errors as $error): ?>

<li><?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?></li>

<?php endforeach; ?>

</ul>

</div>

<?php endif; ?>

<?php if ($successMessage): ?>

<div class="form-message success" role="status">

<?= htmlspecialchars($successMessage, ENT_QUOTES, 'UTF-8') ?>

<br><br>

<a href="login.php" style="font-weight:700; color:#166534;">
    Continue to Sign In
    <i class="fa-solid fa-arrow-right"></i>
</a>

</div>

<?php endif; ?>

<form id="registerForm" method="POST" action="register.php">

<input
    type="hidden"
    name="csrf_token"
    value="<?= htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8') ?>"
>

<div class="form-row">

<div class="form-group">

<label for="fullName">Full Name</label>

<input
    type="text"
    id="fullName"
    name="fullName"
    placeholder="Enter your full name"
    autocomplete="name"
    minlength="3"
    maxlength="100"
    value="<?= htmlspecialchars($fullName, ENT_QUOTES, 'UTF-8') ?>"
    required
>

</div>

<div class="form-group">

<label for="email">Email Address</label>

<input
    type="email"
    id="email"
    name="email"
    placeholder="Enter your email"
    autocomplete="email"
    maxlength="254"
    value="<?= htmlspecialchars($email, ENT_QUOTES, 'UTF-8') ?>"
    required
>

</div>

</div>

<div class="form-row">

<div class="form-group">

<label for="phone">Phone Number</label>

<input
    type="tel"
    id="phone"
    name="phone"
    placeholder="e.g. 0712345678"
    autocomplete="tel"
    pattern="(?:\+254|254|0)7[0-9]{8}|(?:\+254|254|0)1[0-9]{8}"
    title="Enter a valid Kenyan mobile number."
    value="<?= htmlspecialchars($phone, ENT_QUOTES, 'UTF-8') ?>"
    required
>

</div>

<div class="form-group">

<label for="county">County</label>

<select id="county" name="county" required>

<option value="">Select your county</option>

<?php foreach ($counties as $countyOption): ?>

<option
    value="<?= htmlspecialchars($countyOption, ENT_QUOTES, 'UTF-8') ?>"
    <?= $county === $countyOption ? 'selected' : '' ?>
>
    <?= htmlspecialchars($countyOption, ENT_QUOTES, 'UTF-8') ?>
</option>

<?php endforeach; ?>

</select>

</div>

</div>

<div class="form-group">

<label for="password">Create Password</label>

<div class="input-wrapper">

<input
    type="password"
    id="password"
    name="password"
    class="password-input"
    placeholder="Create a strong password"
    autocomplete="new-password"
    minlength="8"
    required
>

<button
    type="button"
    class="toggle-password"
    data-target="password"
    aria-label="Show password">

    Show

</button>

</div>

<div class="password-strength">

<div class="strength-bars">
    <span></span>
    <span></span>
    <span></span>
    <span></span>
</div>

<p class="strength-text" id="strengthText">
    Use at least 8 characters.
</p>

</div>

</div>

<div class="form-group">

<label for="confirmPassword">Confirm Password</label>

<div class="input-wrapper">

<input
    type="password"
    id="confirmPassword"
    name="confirmPassword"
    class="password-input"
    placeholder="Enter your password again"
    autocomplete="new-password"
    required
>

<button
    type="button"
    class="toggle-password"
    data-target="confirmPassword"
    aria-label="Show password">

    Show

</button>

</div>

</div>

<div class="terms-group">

<input
    type="checkbox"
    id="terms"
    name="terms"
    value="accepted"
    required
>

<label for="terms">

I agree to the
<a href="terms.php">Terms of Service</a>
and
<a href="privacy.php">Privacy Policy</a>
of CrimeWatch.

</label>

</div>

<button type="submit" class="register-button">
    Create Account
    <i class="fa-solid fa-arrow-right"></i>
</button>

</form>

<div class="login-prompt">

Already have an account?

<a href="login.php">Sign In</a>

</div>

</div>

</div>

</div>

</main>

<footer>

<div class="container">

<div class="footer-content">

<p>
© 2026 CrimeWatch. All rights reserved.
</p>

<div class="footer-links">

<a href="index.php">Home</a>
<a href="about.html">About</a>
<a href="contact.html">Contact</a>

</div>

</div>

</div>

</footer>

<script>

/* =========================================
   MOBILE NAVIGATION
========================================= */

const menuToggle = document.getElementById("menuToggle");
const navLinks = document.getElementById("navLinks");

menuToggle.addEventListener("click", function() {

    navLinks.classList.toggle("show");

    const isOpen = navLinks.classList.contains("show");

    menuToggle.innerHTML = isOpen
        ? '<i class="fa-solid fa-xmark"></i>'
        : '<i class="fa-solid fa-bars"></i>';

    menuToggle.setAttribute("aria-expanded", isOpen);

});

document.querySelectorAll(".nav-links a").forEach(link => {

    link.addEventListener("click", function() {

        navLinks.classList.remove("show");

        menuToggle.innerHTML = '<i class="fa-solid fa-bars"></i>';

        menuToggle.setAttribute("aria-expanded", "false");

    });

});

/* =========================================
   SHOW / HIDE PASSWORD
========================================= */

document.querySelectorAll(".toggle-password").forEach(button => {

    button.addEventListener("click", function() {

        const target = document.getElementById(this.dataset.target);

        const isPassword = target.type === "password";

        target.type = isPassword ? "text" : "password";

        this.textContent = isPassword ? "Hide" : "Show";

        this.setAttribute(
            "aria-label",
            isPassword ? "Hide password" : "Show password"
        );

    });

});

/* =========================================
   PASSWORD STRENGTH
========================================= */

const password = document.getElementById("password");

const strengthText = document.getElementById("strengthText");

const strengthBars = document.querySelectorAll(".strength-bars span");

password.addEventListener("input", function() {

    const value = password.value;

    let strength = 0;

    if (value.length >= 8) strength++;
    if (/[A-Z]/.test(value)) strength++;
    if (/[a-z]/.test(value)) strength++;
    if (/[0-9]/.test(value)) strength++;
    if (/[^A-Za-z0-9]/.test(value)) strength++;

    let level = 0;
    let message = "Use at least 8 characters.";

    if (value.length > 0) {

        if (strength <= 2) {
            level = 1;
            message = "Weak password";
        } else if (strength <= 3) {
            level = 2;
            message = "Fair password";
        } else if (strength === 4) {
            level = 3;
            message = "Good password";
        } else {
            level = 4;
            message = "Strong password";
        }

    }

    strengthBars.forEach((bar, index) => {

        bar.style.background = index < level
            ? (
                level === 1 ? "#DC2626" :
                level === 2 ? "#F59E0B" :
                level === 3 ? "#2563EB" :
                "#16A34A"
            )
            : "#EAECF0";

    });

    strengthText.textContent = message;

});

/* =========================================
   PASSWORD CONFIRMATION
========================================= */

const registerForm = document.getElementById("registerForm");

const confirmPassword = document.getElementById("confirmPassword");

registerForm.addEventListener("submit", function(event) {

    if (password.value !== confirmPassword.value) {

        event.preventDefault();

        alert("Your passwords do not match. Please try again.");

        confirmPassword.focus();

    }

});

</script>

</body>
</html>