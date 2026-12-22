
<?php

// Configure session security before starting the session.
ini_set('session.use_strict_mode', '1');

session_start();

require_once 'db.php';


/*
|--------------------------------------------------------------------------
| REDIRECT ALREADY AUTHENTICATED USERS
|--------------------------------------------------------------------------
*/

if (isset($_SESSION['user_id'], $_SESSION['user_role'])) {

    if ($_SESSION['user_role'] === 'admin') {

        header("Location: admin-dashboard.php");
        exit;

    } elseif ($_SESSION['user_role'] === 'citizen') {

        header("Location: profile.php");
        exit;

    } else {

        // Clear sessions with unexpected account roles.
        session_unset();
        session_destroy();

        header("Location: login.php");
        exit;
    }
}


/*
|--------------------------------------------------------------------------
| GENERATE CSRF TOKEN
|--------------------------------------------------------------------------
*/

if (empty($_SESSION['csrf_token'])) {

    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));

}


$email = '';
$errorMessage = '';
$infoMessage = '';


/*
|--------------------------------------------------------------------------
| LOGIN PROCESSING
|--------------------------------------------------------------------------
*/

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $submittedToken = $_POST['csrf_token'] ?? '';

    $email = strtolower(trim($_POST['email'] ?? ''));

    $password = $_POST['password'] ?? '';


    // Verify CSRF token.
    if (
        !is_string($submittedToken) ||
        !hash_equals($_SESSION['csrf_token'], $submittedToken)
    ) {

        $errorMessage = "Your session has expired. Please refresh the page and try again.";

    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {

        $errorMessage = "Please enter a valid email address.";

    } elseif ($password === '') {

        $errorMessage = "Please enter your password.";

    } else {

        try {

            /*
            |--------------------------------------------------------------------------
            | FIND USER ACCOUNT
            |--------------------------------------------------------------------------
            */

            $stmt = $pdo->prepare("
                SELECT
                    user_id,
                    full_name,
                    email,
                    password_hash,
                    role,
                    account_status
                FROM users
                WHERE email = :email
                LIMIT 1
            ");

            $stmt->execute([
                ':email' => $email
            ]);

            $user = $stmt->fetch();


            /*
            |--------------------------------------------------------------------------
            | VERIFY PASSWORD
            |--------------------------------------------------------------------------
            */

            if (!$user || !password_verify($password, $user['password_hash'])) {

                $errorMessage = "Invalid email address or password.";

            } elseif ($user['account_status'] !== 'active') {

                $errorMessage = "Your account is currently unavailable. Please contact CrimeWatch support.";

            } elseif (!in_array($user['role'], ['citizen', 'admin'], true)) {

                $errorMessage = "Your account role is not authorized to access CrimeWatch dashboards.";

            } else {

                /*
                |--------------------------------------------------------------------------
                | CREATE AUTHENTICATED SESSION
                |--------------------------------------------------------------------------
                */

                session_regenerate_id(true);

                $_SESSION['user_id'] = $user['user_id'];

                $_SESSION['user_name'] = $user['full_name'];

                $_SESSION['user_email'] = $user['email'];

                $_SESSION['user_role'] = $user['role'];

                $_SESSION['logged_in'] = true;


                // Generate a fresh CSRF token after authentication.
                $_SESSION['csrf_token'] = bin2hex(random_bytes(32));


                /*
                |--------------------------------------------------------------------------
                | UPDATE LAST LOGIN
                |--------------------------------------------------------------------------
                */

                $updateLogin = $pdo->prepare("
                    UPDATE users
                    SET last_login = NOW()
                    WHERE user_id = :user_id
                ");

                $updateLogin->execute([
                    ':user_id' => $user['user_id']
                ]);


                /*
                |--------------------------------------------------------------------------
                | ROLE-BASED DASHBOARD REDIRECTION
                |--------------------------------------------------------------------------
                */

                if ($user['role'] === 'admin') {

                    header("Location: admin-dashboard.php");
                    exit;

                } elseif ($user['role'] === 'citizen') {

                    header("Location: profile.php");
                    exit;

                }

            }

        } catch (PDOException $e) {

            error_log("CrimeWatch Login Error: " . $e->getMessage());

            $errorMessage = "We are unable to process your login right now. Please try again later.";

        }

    }

}

?>


<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">

    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Login | CrimeWatch</title>

    <link rel="preconnect" href="https://fonts.googleapis.com">

    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>

    <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&family=Plus+Jakarta+Sans:wght@500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">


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

        h1, h2, h3, h4 {
            font-family: 'Plus Jakarta Sans', sans-serif;
            color: var(--dark);
            line-height: 1.3;
        }

        a {
            text-decoration: none;
            color: inherit;
        }

        button, input {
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
            height: 78px;
            display: flex;
            align-items: center;
            justify-content: space-between;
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

        .nav-actions {
            display: flex;
            align-items: center;
            gap: 12px;
        }

        .nav-actions a {
            font-size: 13px;
            font-weight: 700;
        }

        .nav-register {
            background: var(--primary);
            color: white;
            padding: 11px 19px;
            border-radius: 8px;
            transition: 0.3s;
        }

        .nav-register:hover {
            background: var(--primary-dark);
        }

        .menu-toggle {
            display: none;
            background: none;
            border: none;
            font-size: 27px;
            color: var(--dark);
        }


        /* LOGIN SECTION */

        .login-section {
            flex: 1;
            padding: 65px 0;
            display: flex;
            align-items: center;
            justify-content: center;
        }

        .login-container {
            width: 100%;
            max-width: 1050px;
            display: grid;
            grid-template-columns: 1fr 1fr;
            background: white;
            border-radius: 22px;
            overflow: hidden;
            box-shadow: 0 15px 45px rgba(16,24,40,0.07);
            border: 1px solid var(--border);
        }


        /* LEFT PANEL */

        .login-left {
            background:
                radial-gradient(circle at 80% 15%, rgba(255,255,255,0.15), transparent 30%),
                linear-gradient(145deg, #6941C6, #2563EB);

            padding: 55px 45px;
            color: white;
            display: flex;
            flex-direction: column;
            justify-content: space-between;
            position: relative;
            overflow: hidden;
        }

        .login-left h1 {
            color: white;
            font-size: 35px;
            margin-bottom: 18px;
        }

        .login-left > div > p {
            color: rgba(255,255,255,0.88);
            font-size: 14px;
            max-width: 380px;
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

        .login-illustration {
            min-height: 230px;
            display: flex;
            align-items: center;
            justify-content: center;
            position: relative;
        }

        .illustration-circle {
            width: 180px;
            height: 180px;
            background: rgba(255,255,255,0.15);
            border: 1px solid rgba(255,255,255,0.3);
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 75px;
            position: relative;
        }

        .illustration-circle::before {
            content: "";
            position: absolute;
            width: 225px;
            height: 225px;
            border: 1px dashed rgba(255,255,255,0.35);
            border-radius: 50%;
        }

        .illustration-tag {
            position: absolute;
            background: white;
            color: var(--primary);
            padding: 10px 15px;
            border-radius: 9px;
            font-size: 11px;
            font-weight: 700;
            box-shadow: 0 5px 20px rgba(0,0,0,0.1);
        }

        .illustration-tag i {
            margin-right: 5px;
        }

        .security-note span {
            color: var(--primary);
        }

        .tag-one {
            top: 25px;
            right: 10px;
        }

        .tag-two {
            bottom: 25px;
            left: 5px;
        }

        .login-left-footer {
            font-size: 12px;
            color: rgba(255,255,255,0.8);
        }


        /* RIGHT PANEL */

        .login-right {
            padding: 55px 45px;
        }

        .form-header {
            margin-bottom: 30px;
        }

        .form-header h2 {
            font-size: 28px;
            margin-bottom: 9px;
        }

        .form-header p {
            font-size: 13px;
        }

        .form-group {
            margin-bottom: 21px;
        }

        .form-group label {
            display: block;
            color: var(--dark);
            font-size: 13px;
            font-weight: 700;
            margin-bottom: 8px;
        }

        .input-wrapper {
            position: relative;
        }

        .input-wrapper input {
            width: 100%;
            padding: 14px 15px;
            border: 1px solid #D0D5DD;
            border-radius: 9px;
            font-size: 13px;
            color: var(--dark);
            outline: none;
            transition: 0.3s;
        }

        .input-wrapper input:focus {
            border-color: var(--primary);
            box-shadow: 0 0 0 3px rgba(105,65,198,0.10);
        }

        .input-wrapper input::placeholder {
            color: #98A2B3;
        }

        .password-input {
            padding-right: 75px !important;
        }

        .toggle-password {
            position: absolute;
            right: 13px;
            top: 50%;
            transform: translateY(-50%);
            border: none;
            background: none;
            color: var(--primary);
            font-size: 12px;
            font-weight: 700;
        }


        /* FORM OPTIONS */

        .form-options {
            display: flex;
            align-items: center;
            justify-content: flex-end;
            gap: 12px;
            margin: 5px 0 25px;
        }

        .forgot-password {
            color: var(--primary);
            font-size: 12px;
            font-weight: 700;
            border: none;
            background: none;
        }

        .forgot-password:hover {
            color: var(--primary-dark);
        }


        /* LOGIN BUTTON */

        .login-button {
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

        .login-button:hover {
            background: var(--primary-dark);
            transform: translateY(-2px);
        }

        .register-prompt {
            text-align: center;
            margin-top: 25px;
            font-size: 13px;
        }

        .register-prompt a {
            color: var(--primary);
            font-weight: 700;
        }

        .register-prompt a:hover {
            text-decoration: underline;
        }

        .security-note {
            display: flex;
            gap: 10px;
            align-items: flex-start;
            background: #F3F0FF;
            padding: 13px;
            border-radius: 9px;
            margin-top: 25px;
            font-size: 11px;
        }

        .security-note span {
            font-size: 17px;
        }


        /* MESSAGE AREA */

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

        .form-message.info {
            background: #EFF6FF;
            color: #1E40AF;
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


        /* RESPONSIVE DESIGN */

        @media(max-width: 1000px) {

            .nav-links {
                gap: 15px;
            }

            .nav-links a {
                font-size: 12px;
            }

            .login-left {
                padding: 45px 30px;
            }

            .login-right {
                padding: 45px 30px;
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

            .login-section {
                padding: 45px 0;
            }

            .login-container {
                grid-template-columns: 1fr;
                max-width: 520px;
            }

            .login-left {
                padding: 35px;
            }

            .login-left h1 {
                font-size: 29px;
            }

            .login-illustration {
                min-height: 170px;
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

            .login-left-footer {
                margin-top: 15px;
            }

            .login-right {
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

            .login-left {
                padding: 30px 23px;
            }

            .login-right {
                padding: 32px 23px;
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

                <div class="logo-icon">C</div>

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

                <a href="register.php" class="nav-register">
                    Create Account
                </a>

            </div>


            <button class="menu-toggle"
                id="menuToggle"
                aria-label="Toggle navigation"
                aria-expanded="false">

                <i class="fa-solid fa-bars" aria-hidden="true"></i>

            </button>

        </nav>

    </div>

</header>



<main class="login-section">

    <div class="container">

        <div class="login-container">


            <!-- LEFT PANEL -->

            <div class="login-left">

                <div>

                    <span class="welcome-label">
                        Welcome Back
                    </span>


                    <h1>
                        Your Safety.
                        Your Community.
                        Your Platform.
                    </h1>


                    <p>
                        Sign in to your CrimeWatch account to access
                        your dashboard, manage your reports and stay
                        informed about your submissions.
                    </p>

                </div>


                <div class="login-illustration">

                    <div class="illustration-circle">
                        <i class="fa-solid fa-shield-halved" aria-hidden="true"></i>
                    </div>

                    <div class="illustration-tag tag-one">
                        <i class="fa-solid fa-lock" aria-hidden="true"></i>
                        Secure Access
                    </div>

                    <div class="illustration-tag tag-two">
                        <i class="fa-solid fa-users" aria-hidden="true"></i>
                        Community Safety
                    </div>

                </div>


                <div class="login-left-footer">

                    Building safer communities through technology.

                </div>

            </div>



            <!-- RIGHT PANEL -->

            <div class="login-right">


                <div class="form-header">

                    <h2>Sign In</h2>

                    <p>
                        Enter your account details to continue.
                    </p>

                </div>



                <?php if ($errorMessage !== ''): ?>

                    <div class="form-message error" role="alert">

                        <?= htmlspecialchars($errorMessage, ENT_QUOTES, 'UTF-8') ?>

                    </div>

                <?php endif; ?>


                <?php if ($infoMessage !== ''): ?>

                    <div class="form-message info" role="status">

                        <?= htmlspecialchars($infoMessage, ENT_QUOTES, 'UTF-8') ?>

                    </div>

                <?php endif; ?>



                <form id="loginForm" method="POST" action="login.php">


                    <input
                        type="hidden"
                        name="csrf_token"
                        value="<?= htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8') ?>"
                    >


                    <!-- EMAIL -->

                    <div class="form-group">

                        <label for="email">
                            Email Address
                        </label>

                        <div class="input-wrapper">

                            <input
                                type="email"
                                id="email"
                                name="email"
                                placeholder="Enter your email address"
                                autocomplete="username"
                                value="<?= htmlspecialchars($email, ENT_QUOTES, 'UTF-8') ?>"
                                required
                            >

                        </div>

                    </div>



                    <!-- PASSWORD -->

                    <div class="form-group">

                        <label for="password">
                            Password
                        </label>

                        <div class="input-wrapper">

                            <input
                                type="password"
                                id="password"
                                name="password"
                                class="password-input"
                                placeholder="Enter your password"
                                autocomplete="current-password"
                                required
                            >

                            <button
                                type="button"
                                class="toggle-password"
                                id="togglePassword"
                                aria-label="Show password">

                                Show

                            </button>

                        </div>

                    </div>



                    <!-- FORGOT PASSWORD -->

                    <div class="form-options">

                        <button
                            type="button"
                            class="forgot-password"
                            id="forgotPassword">

                            Forgot password?

                        </button>

                    </div>



                    <!-- LOGIN BUTTON -->

                    <button type="submit" class="login-button">

                        Sign In →

                    </button>


                </form>



                <!-- REGISTER LINK -->

                <div class="register-prompt">

                    Don't have an account?

                    <a href="register.php">
                        Create an account
                    </a>

                </div>



                <!-- SECURITY NOTE -->

                <div class="security-note">

                    <span><i class="fa-solid fa-lock" aria-hidden="true"></i></span>

                    <p>
                        Your account credentials should remain private.
                        Never share your password with anyone.
                    </p>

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


/* MOBILE NAVIGATION */

const menuToggle = document.getElementById("menuToggle");

const navLinks = document.getElementById("navLinks");


menuToggle.addEventListener("click", function() {

    navLinks.classList.toggle("show");

    const isOpen = navLinks.classList.contains("show");

    menuToggle.innerHTML = isOpen
        ? '<i class="fa-solid fa-xmark" aria-hidden="true"></i>'
        : '<i class="fa-solid fa-bars" aria-hidden="true"></i>';

    menuToggle.setAttribute("aria-expanded", isOpen);

});


document.querySelectorAll(".nav-links a").forEach(link => {

    link.addEventListener("click", function() {

        navLinks.classList.remove("show");

        menuToggle.innerHTML = '<i class="fa-solid fa-bars" aria-hidden="true"></i>';

        menuToggle.setAttribute("aria-expanded", "false");

    });

});



/* SHOW / HIDE PASSWORD */

const passwordInput = document.getElementById("password");

const togglePassword = document.getElementById("togglePassword");


togglePassword.addEventListener("click", function() {

    const isPassword = passwordInput.type === "password";

    passwordInput.type = isPassword ? "text" : "password";

    togglePassword.textContent = isPassword ? "Hide" : "Show";

    togglePassword.setAttribute(
        "aria-label",
        isPassword ? "Hide password" : "Show password"
    );

});



/* FORGOT PASSWORD */

const forgotPassword = document.getElementById("forgotPassword");

const formMessage = document.querySelector(".form-message");


forgotPassword.addEventListener("click", function() {

    if (formMessage) {

        formMessage.textContent =
            "Password recovery is not available yet. Please contact CrimeWatch support for assistance.";

        formMessage.className = "form-message info";

    } else {

        const message = document.createElement("div");

        message.className = "form-message info";

        message.textContent =
            "Password recovery is not available yet. Please contact CrimeWatch support for assistance.";

        document.querySelector(".form-header").after(message);

    }

});

</script>


</body>

</html>
