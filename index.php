
<?php
session_start();

$isLoggedIn = false;
$userRole = null;
$profileUrl = 'login.php';
$userName = '';

// Only connect to the database when a session claims that a user is logged in.
if (isset($_SESSION['user_id'])) {
    require_once __DIR__ . '/db.php';

    $stmt = $pdo->prepare("
        SELECT user_id, full_name, role, account_status
        FROM users
        WHERE user_id = ?
        LIMIT 1
    ");
    $stmt->execute([(int) $_SESSION['user_id']]);
    $currentUser = $stmt->fetch();

    if ($currentUser && $currentUser['account_status'] === 'active') {
        $isLoggedIn = true;
        $userRole = $currentUser['role'];
        $userName = $currentUser['full_name'];

        if ($userRole === 'admin') {
            $profileUrl = 'admin-dashboard.php';
        } elseif ($userRole === 'responder') {
            $profileUrl = 'responder-dashboard.php';
        } else {
            $profileUrl = 'profile.php';
        }
    } else {
        // Clear an invalid or suspended account session.
        $_SESSION = [];

        if (ini_get('session.use_cookies')) {
            $params = session_get_cookie_params();

            setcookie(
                session_name(),
                '',
                time() - 42000,
                $params['path'],
                $params['domain'],
                $params['secure'],
                $params['httponly']
            );
        }

        session_destroy();
    }
}
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>CrimeWatch | Your Safety, Our Priority</title>

    <meta name="description"
        content="CrimeWatch connects citizens with emergency services through accessible crime reporting and emergency assistance.">

    <!-- GOOGLE FONTS -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>

    <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700;800&family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap"
        rel="stylesheet">

    <!-- FONT AWESOME ICONS -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">

    <!-- ================= CSS SECTION ================= -->

    <style>

        /* GENERAL RESET */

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

        html {
            scroll-behavior: smooth;
        }

        body {
            font-family: 'DM Sans', sans-serif;
            color: var(--dark);
            background: var(--white);
            overflow-x: hidden;
        }

        a {
            text-decoration: none;
            color: inherit;
        }

        button {
            font-family: inherit;
            cursor: pointer;
        }

        .container {
            width: 90%;
            max-width: 1200px;
            margin: auto;
        }


        /* NAVIGATION */

        .navbar {
            width: 100%;
            height: 82px;
            display: flex;
            align-items: center;
            position: sticky;
            top: 0;
            z-index: 1000;
            background: rgba(255,255,255,0.96);
            backdrop-filter: blur(15px);
            border-bottom: 1px solid var(--border);
        }

        .nav-content {
            display: flex;
            align-items: center;
            justify-content: space-between;
        }

        .logo {
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .logo-icon {
            width: 43px;
            height: 43px;
            background: linear-gradient(135deg, var(--primary), var(--secondary));
            border-radius: 13px;
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
            font-size: 23px;
            font-weight: 800;
        }

        .logo-text {
            font-family: 'Plus Jakarta Sans', sans-serif;
            font-size: 21px;
            font-weight: 800;
            letter-spacing: -0.8px;
        }

        .logo-text span {
            color: var(--primary);
        }

        .nav-links {
            display: flex;
            align-items: center;
            gap: 32px;
            list-style: none;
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

        .nav-buttons {
            display: flex;
            align-items: center;
            gap: 12px;
        }

        .btn {
            padding: 12px 21px;
            border-radius: 9px;
            font-size: 14px;
            font-weight: 700;
            border: none;
            transition: 0.3s;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
        }

        .btn-outline {
            border: 1px solid var(--border);
            color: var(--dark);
            background: white;
        }

        .btn-outline:hover {
            border-color: var(--primary);
            color: var(--primary);
        }

        .btn-primary {
            background: var(--primary);
            color: white;
            box-shadow: 0 5px 15px rgba(105,65,198,0.2);
        }

        .btn-primary:hover {
            background: var(--primary-dark);
            transform: translateY(-2px);
        }

        .nav-account-link {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
        }

        .profile-icon-link {
            width: 40px;
            height: 40px;
            border: 1px solid var(--border);
            border-radius: 50%;
            background: var(--lavender);
            color: var(--primary) !important;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            font-size: 17px !important;
        }

        .profile-icon-link:hover {
            background: var(--primary);
            color: white !important;
        }

        .menu-toggle {
            display: none;
            font-size: 26px;
            background: none;
            border: none;
            color: var(--dark);
        }


        /* HERO SECTION */

        .hero {
            padding: 90px 0 100px;
            background:
                radial-gradient(circle at 85% 20%, #EEE8FF 0%, transparent 35%),
                linear-gradient(180deg, #FFFFFF, #FAF9FF);
            overflow: hidden;
        }

        .hero-content {
            display: grid;
            grid-template-columns: 1.05fr 0.95fr;
            align-items: center;
            gap: 55px;
        }

        .hero-label {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            padding: 8px 13px;
            border-radius: 30px;
            background: var(--lavender);
            color: var(--primary);
            font-size: 12px;
            font-weight: 800;
            margin-bottom: 25px;
        }

        .hero-label span {
            width: 8px;
            height: 8px;
            background: var(--green);
            border-radius: 50%;
        }

        .hero h1 {
            font-family: 'Plus Jakarta Sans', sans-serif;
            font-size: clamp(40px, 5vw, 62px);
            line-height: 1.15;
            letter-spacing: -2.5px;
            margin-bottom: 23px;
        }

        .hero h1 span {
            color: var(--primary);
        }

        .hero-description {
            font-size: 16px;
            line-height: 1.8;
            color: var(--text);
            max-width: 510px;
            margin-bottom: 30px;
        }

        .hero-buttons {
            display: flex;
            align-items: center;
            gap: 15px;
            flex-wrap: wrap;
        }

        .hero-buttons .btn {
            padding: 15px 23px;
        }

        .hero-note {
            margin-top: 24px;
            color: #667085;
            font-size: 12px;
        }


        /* HERO MAP VISUAL */

        .hero-visual {
            position: relative;
            min-height: 430px;
            display: flex;
            align-items: center;
            justify-content: center;
        }

        .map-card {
            width: 100%;
            max-width: 480px;
            height: 390px;
            background: #EDEBFA;
            border-radius: 25px;
            position: relative;
            overflow: hidden;
            box-shadow: 0 25px 60px rgba(45,35,90,0.12);
        }

        .map-grid {
            position: absolute;
            inset: 0;
            opacity: 0.6;
            background-image:
                linear-gradient(45deg, transparent 48%, #D5D0E9 49%, #D5D0E9 51%, transparent 52%),
                linear-gradient(-45deg, transparent 48%, #D5D0E9 49%, #D5D0E9 51%, transparent 52%);
            background-size: 75px 75px;
        }

        .map-road {
            position: absolute;
            background: white;
            border-radius: 20px;
            transform: rotate(-30deg);
        }

        .road-one {
            width: 650px;
            height: 18px;
            top: 145px;
            left: -90px;
        }

        .road-two {
            width: 550px;
            height: 14px;
            top: 270px;
            left: -50px;
            transform: rotate(28deg);
        }

        .road-three {
            width: 15px;
            height: 500px;
            left: 220px;
            top: -50px;
            transform: rotate(20deg);
        }

        .map-pin {
            position: absolute;
            top: 45%;
            left: 48%;
            transform: translate(-50%, -50%);
            width: 65px;
            height: 65px;
            background: var(--primary);
            border: 8px solid rgba(105,65,198,0.18);
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
            font-size: 25px;
            box-shadow: 0 0 0 10px rgba(105,65,198,0.08);
            z-index: 2;
        }

        .location-card {
            position: absolute;
            top: 22px;
            left: 20px;
            background: white;
            padding: 12px 16px;
            border-radius: 12px;
            display: flex;
            align-items: center;
            gap: 10px;
            box-shadow: 0 5px 20px rgba(0,0,0,0.07);
            font-size: 12px;
            font-weight: 700;
            z-index: 3;
        }

        .location-card span {
            color: var(--green);
            font-size: 17px;
        }

        .alert-card {
            position: absolute;
            right: 18px;
            bottom: 25px;
            background: white;
            border-radius: 13px;
            padding: 16px;
            width: 205px;
            box-shadow: 0 10px 30px rgba(0,0,0,0.09);
            z-index: 3;
        }

        .alert-card small {
            color: var(--text);
            font-size: 10px;
        }

        .alert-card h4 {
            margin-top: 5px;
            font-size: 14px;
        }

        .alert-status {
            display: inline-block;
            margin-top: 10px;
            padding: 5px 9px;
            background: #ECFDF3;
            color: var(--green);
            border-radius: 20px;
            font-size: 10px;
            font-weight: 700;
        }


        /* QUICK ACTIONS */

        .quick-actions {
            padding: 65px 0;
            background: white;
        }

        .section-heading {
            text-align: center;
            margin-bottom: 40px;
        }

        .section-heading small {
            color: var(--primary);
            font-weight: 800;
            font-size: 12px;
            text-transform: uppercase;
            letter-spacing: 1.5px;
        }

        .section-heading h2 {
            font-family: 'Plus Jakarta Sans', sans-serif;
            font-size: 32px;
            margin: 12px 0;
            letter-spacing: -1px;
        }

        .section-heading p {
            color: var(--text);
            font-size: 14px;
        }

        .action-grid {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 22px;
        }

        .action-card {
            border: 1px solid var(--border);
            border-radius: 17px;
            padding: 28px;
            transition: 0.3s;
            background: white;
        }

        .action-card:hover {
            transform: translateY(-7px);
            box-shadow: 0 15px 35px rgba(0,0,0,0.07);
            border-color: #D6C7FA;
        }

        .action-icon {
            width: 52px;
            height: 52px;
            border-radius: 14px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 24px;
            margin-bottom: 20px;
        }

        .purple-icon {
            background: #F3F0FF;
        }

        .red-icon {
            background: #FEF2F2;
        }

        .blue-icon {
            background: #EFF6FF;
        }

        .action-card h3 {
            font-size: 18px;
            margin-bottom: 10px;
        }

        .action-card p {
            font-size: 13px;
            line-height: 1.7;
            color: var(--text);
            margin-bottom: 20px;
        }

        .action-link {
            font-size: 13px;
            font-weight: 800;
            color: var(--primary);
        }


        /* ABOUT SECTION */

        .about {
            padding: 90px 0;
            background: var(--light);
        }

        .about-content {
            display: grid;
            grid-template-columns: 1fr 1fr;
            align-items: center;
            gap: 65px;
        }

        .about-visual {
            min-height: 350px;
            background: linear-gradient(135deg, #6941C6, #2563EB);
            border-radius: 24px;
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
            text-align: center;
            padding: 40px;
            position: relative;
            overflow: hidden;
        }

        .about-visual-content {
            position: relative;
            z-index: 2;
        }

        .about-visual-icon {
            font-size: 75px;
            margin-bottom: 20px;
        }

        .about-visual h3 {
            font-family: 'Plus Jakarta Sans', sans-serif;
            font-size: 25px;
            margin-bottom: 12px;
        }

        .about-visual p {
            font-size: 13px;
            line-height: 1.8;
            opacity: 0.9;
        }

        .about-text small {
            color: var(--primary);
            font-size: 12px;
            font-weight: 800;
            letter-spacing: 1px;
        }

        .about-text h2 {
            font-family: 'Plus Jakarta Sans', sans-serif;
            font-size: 35px;
            line-height: 1.3;
            margin: 17px 0;
            letter-spacing: -1px;
        }

        .about-text p {
            color: var(--text);
            font-size: 14px;
            line-height: 1.9;
            margin-bottom: 20px;
        }

        .about-points {
            list-style: none;
        }

        .about-points li {
            margin: 14px 0;
            font-size: 14px;
            font-weight: 600;
        }

        .about-points li span {
            color: var(--green);
            margin-right: 10px;
        }


        /* HOW IT WORKS */

        .how-it-works {
            padding: 90px 0;
        }

        .steps-grid {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 30px;
        }

        .step-card {
            text-align: center;
            padding: 30px 20px;
        }

        .step-number {
            width: 55px;
            height: 55px;
            border-radius: 50%;
            background: var(--lavender);
            color: var(--primary);
            display: flex;
            align-items: center;
            justify-content: center;
            margin: 0 auto 20px;
            font-weight: 800;
            font-size: 20px;
        }

        .step-card h3 {
            font-size: 17px;
            margin-bottom: 12px;
        }

        .step-card p {
            color: var(--text);
            font-size: 13px;
            line-height: 1.8;
        }


        /* EMERGENCY SERVICES */

        .emergency {
            padding: 85px 0;
            background: #F8F9FC;
        }

        .emergency-grid {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 22px;
        }

        .emergency-card {
            padding: 27px;
            background: white;
            border-radius: 16px;
            border: 1px solid var(--border);
            transition: 0.3s;
        }

        .emergency-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 12px 30px rgba(0,0,0,0.06);
        }

        .emergency-card h3 {
            margin: 15px 0 9px;
            font-size: 18px;
        }

        .emergency-card p {
            color: var(--text);
            font-size: 13px;
            line-height: 1.7;
        }

        .emergency-card a {
            display: inline-block;
            margin-top: 17px;
            color: var(--primary);
            font-size: 13px;
            font-weight: 800;
        }


        /* CTA SECTION */

        .cta {
            padding: 75px 0;
            background: linear-gradient(120deg, #6941C6, #2563EB);
            text-align: center;
            color: white;
        }

        .cta h2 {
            font-family: 'Plus Jakarta Sans', sans-serif;
            font-size: 34px;
            margin-bottom: 15px;
        }

        .cta p {
            font-size: 14px;
            opacity: 0.9;
            margin-bottom: 25px;
        }

        .cta .btn {
            background: white;
            color: var(--primary);
        }

        .cta .btn:hover {
            transform: translateY(-3px);
        }


        /* FOOTER */

        footer {
            padding: 60px 0 25px;
            background: var(--dark);
            color: white;
        }

        .footer-grid {
            display: grid;
            grid-template-columns: 1.5fr 1fr 1fr 1fr;
            gap: 40px;
            margin-bottom: 45px;
        }

        .footer-brand p {
            font-size: 13px;
            color: #98A2B3;
            line-height: 1.8;
            margin-top: 17px;
            max-width: 280px;
        }

        .footer-column h4 {
            font-size: 14px;
            margin-bottom: 20px;
        }

        .footer-column a {
            display: block;
            font-size: 12px;
            color: #98A2B3;
            margin: 13px 0;
            transition: 0.3s;
        }

        .footer-column a:hover {
            color: white;
        }

        .footer-bottom {
            padding-top: 25px;
            border-top: 1px solid #344054;
            display: flex;
            justify-content: space-between;
            flex-wrap: wrap;
            gap: 15px;
            color: #98A2B3;
            font-size: 11px;
        }


        /* SOS MODAL */

        .modal-overlay {
            display: none;
            position: fixed;
            inset: 0;
            background: rgba(16,24,40,0.75);
            z-index: 2000;
            align-items: center;
            justify-content: center;
            padding: 20px;
        }

        .modal-overlay.active {
            display: flex;
        }

        .sos-modal {
            width: 100%;
            max-width: 430px;
            padding: 35px;
            border-radius: 20px;
            background: white;
            text-align: center;
            animation: modalOpen 0.3s ease;
        }

        @keyframes modalOpen {
            from {
                opacity: 0;
                transform: translateY(20px);
            }

            to {
                opacity: 1;
                transform: translateY(0);
            }
        }

        .sos-modal-icon {
            font-size: 42px;
            color: var(--red);
            margin-bottom: 15px;
        }

        .sos-modal h2 {
            margin-bottom: 15px;
        }

        .sos-modal p {
            color: var(--text);
            font-size: 14px;
            line-height: 1.7;
            margin-bottom: 25px;
        }

        .sos-modal .btn {
            width: 100%;
            margin-bottom: 10px;
        }

        .close-modal {
            background: #F2F4F7;
            color: var(--dark);
        }


        /* ANIMATIONS */

        .reveal {
            opacity: 0;
            transform: translateY(25px);
            transition: all 0.7s ease;
        }

        .reveal.visible {
            opacity: 1;
            transform: translateY(0);
        }


        /* RESPONSIVE DESIGN */

        @media(max-width: 900px) {

            .nav-links {
                gap: 17px;
            }

            .hero-content {
                grid-template-columns: 1fr;
                text-align: center;
            }

            .hero-description {
                margin-left: auto;
                margin-right: auto;
            }

            .hero-buttons {
                justify-content: center;
            }

            .hero-visual {
                margin-top: 20px;
            }

            .about-content {
                grid-template-columns: 1fr;
            }

            .footer-grid {
                grid-template-columns: repeat(2, 1fr);
            }
        }


        @media(max-width: 700px) {

            .navbar {
                height: 72px;
            }

            .menu-toggle {
                display: block;
            }

            .nav-links {
                position: absolute;
                top: 72px;
                left: 0;
                width: 100%;
                background: white;
                flex-direction: column;
                align-items: flex-start;
                padding: 25px 5%;
                gap: 23px;
                display: none;
                border-bottom: 1px solid var(--border);
            }

            .nav-links.active {
                display: flex;
            }

            .nav-buttons {
                display: none;
            }

            .hero {
                padding: 65px 0;
            }

            .hero h1 {
                font-size: 40px;
            }

            .action-grid,
            .emergency-grid,
            .steps-grid {
                grid-template-columns: 1fr;
            }

            .section-heading h2 {
                font-size: 27px;
            }

            .about-text h2 {
                font-size: 29px;
            }

            .cta h2 {
                font-size: 27px;
            }

            .map-card {
                height: 320px;
            }

            .footer-grid {
                grid-template-columns: 1fr 1fr;
                gap: 30px;
            }

            .footer-bottom {
                flex-direction: column;
                text-align: center;
            }
        }


        @media(max-width: 420px) {

            .logo-text {
                font-size: 18px;
            }

            .hero h1 {
                font-size: 34px;
            }

            .hero-buttons {
                flex-direction: column;
            }

            .hero-buttons .btn {
                width: 100%;
            }

            .footer-grid {
                grid-template-columns: 1fr;
            }

            .sos-modal {
                padding: 25px;
            }

        }

    </style>

</head>


<body>


    <!-- ================= NAVIGATION ================= -->

    <header class="navbar">
        <div class="container nav-content">

            <a href="index.php" class="logo" aria-label="CrimeWatch home">
                <div class="logo-icon">C</div>
                <div class="logo-text">Crime<span>Watch</span></div>
            </a>

            <ul class="nav-links" id="navLinks">
                <li><a href="index.php">Home</a></li>
                <li><a href="about.html">About</a></li>
                <li><a href="how-it-works.html">How It Works</a></li>
                <li><a href="emergency-services.html">Emergency Services</a></li>
                <li><a href="contact.html">Contact</a></li>

                <?php if ($isLoggedIn): ?>
                    <li>
                        <a href="<?= htmlspecialchars($profileUrl, ENT_QUOTES, 'UTF-8'); ?>"
                           class="profile-icon-link"
                           title="Open your account"
                           aria-label="Open your account">
                            <i class="fa-solid fa-user" aria-hidden="true"></i>
                        </a>
                    </li>
                <?php else: ?>
                    <li><a href="login.php">Login</a></li>
                    <li><a href="register.php">Register</a></li>
                <?php endif; ?>
            </ul>

            <div class="nav-buttons">
                <?php if ($isLoggedIn && $userRole === 'citizen'): ?>
                    <a href="report-crime.php" class="btn btn-primary">
                        <i class="fa-solid fa-file-circle-plus" aria-hidden="true"></i>
                        Report Crime
                    </a>
                <?php elseif (!$isLoggedIn): ?>
                    <a href="report-crime.php" class="btn btn-primary">
                        <i class="fa-solid fa-file-circle-plus" aria-hidden="true"></i>
                        Report Crime
                    </a>
                <?php elseif ($userRole === 'admin'): ?>
                    <a href="admin-dashboard.php" class="btn btn-primary">Administration Portal</a>
                <?php endif; ?>
            </div>

            <button class="menu-toggle" id="menuToggle" aria-label="Open navigation menu" aria-expanded="false">
                <i class="fa-solid fa-bars" aria-hidden="true"></i>
            </button>

        </div>
    </header>


    <!-- ================= HERO SECTION ================= -->

    <section class="hero">

        <div class="container hero-content">

            <div class="hero-text reveal">

                <div class="hero-label">
                    <span></span>
                    SAFETY STARTS WITH YOU
                </div>

                <h1>
                    Your Safety.<br>
                    Your Voice.<br>
                    <span>Your Community.</span>
                </h1>

                <p class="hero-description">
                    A safer community begins with taking action.
                    CrimeWatch makes it easier for citizens to report
                    crime, access emergency assistance and contribute
                    towards safer communities.
                </p>

                <div class="hero-buttons">

                    <a href="report-crime.php" class="btn btn-primary">
                        Report a Crime →
                    </a>

                    <button class="btn btn-outline" id="sosButton">
                        <i class="fa-solid fa-circle-exclamation" style="color:#DC2626;" aria-hidden="true"></i>
                        Emergency SOS
                    </button>

                </div>

                <p class="hero-note">
                    Your voice matters. Your information can make a difference.
                </p>

            </div>


            <!-- MAP VISUAL -->

            <div class="hero-visual reveal">

                <div class="map-card">

                    <div class="map-grid"></div>

                    <div class="map-road road-one"></div>

                    <div class="map-road road-two"></div>

                    <div class="map-road road-three"></div>

                    <div class="location-card">
                        <span><i class="fa-solid fa-circle-check" aria-hidden="true"></i></span>
                        Location services illustration
                    </div>

                    <div class="map-pin">
                        <i class="fa-solid fa-location-dot" aria-hidden="true"></i>
                    </div>

                    <div class="alert-card">
                        <small>CRIMEWATCH</small>
                        <h4>Community Safety</h4>
                        <span class="alert-status">
                            Stay Informed
                        </span>
                    </div>

                </div>

            </div>

        </div>

    </section>


    <!-- ================= QUICK ACTIONS ================= -->

    <section class="quick-actions">

        <div class="container">

            <div class="section-heading reveal">
                <small>QUICK ACCESS</small>
                <h2>How can we help you?</h2>
                <p>
                    Access important safety services whenever you need them.
                </p>
            </div>

            <div class="action-grid">

                <div class="action-card reveal">

                    <div class="action-icon purple-icon">
                        <i class="fa-solid fa-file-pen" aria-hidden="true"></i>
                    </div>

                    <h3>Report a Crime</h3>

                    <p>
                        Report criminal activities quickly and securely.
                        Choose to remain anonymous or provide your details.
                    </p>

                    <a href="report-crime.php" class="action-link">
                        Submit a Report →
                    </a>

                </div>


                <div class="action-card reveal">

                    <div class="action-icon red-icon">
                        <i class="fa-solid fa-triangle-exclamation" aria-hidden="true"></i>
                    </div>

                    <h3>Emergency Assistance</h3>

                    <p>
                        Access emergency assistance when you or someone
                        nearby is facing immediate danger.
                    </p>

                    <a href="emergency-services.html" class="action-link">
                        Get Assistance →
                    </a>

                </div>


                <div class="action-card reveal">

                    <div class="action-icon blue-icon">
                        <i class="fa-solid fa-location-dot" aria-hidden="true"></i>
                    </div>

                    <h3>Track a Report</h3>

                    <p>
                        Check the progress of a previously submitted
                        report using your unique reference number.
                    </p>

                    <a href="profile.php" class="action-link">
                        Track Report →
                    </a>

                </div>

            </div>

        </div>

    </section>


    <!-- ================= ABOUT SECTION ================= -->

    <section class="about">

        <div class="container about-content">

            <div class="about-visual reveal">

                <div class="about-visual-content">

                    <div class="about-visual-icon">
                        <i class="fa-solid fa-shield-halved" aria-hidden="true"></i>
                    </div>

                    <h3>Building Safer Communities</h3>

                    <p>
                        Connecting citizens with accessible
                        reporting and emergency assistance.
                    </p>

                </div>

            </div>


            <div class="about-text reveal">

                <small>ABOUT CRIMEWATCH</small>

                <h2>
                    Making community safety more accessible.
                </h2>

                <p>
                    CrimeWatch is designed to bridge the gap between
                    citizens and emergency response services.

                    Through a simple digital platform, individuals can
                    report incidents, share relevant information and
                    access emergency assistance without necessarily
                    having to visit a police station.
                </p>

                <ul class="about-points">

                    <li>
                        <span>✓</span>
                        Anonymous and identified reporting.
                    </li>

                    <li>
                        <span>✓</span>
                        Location-enabled incident reporting.
                    </li>

                    <li>
                        <span>✓</span>
                        Accessible emergency service information.
                    </li>

                    <li>
                        <span>✓</span>
                        Report tracking and status updates.
                    </li>

                </ul>

                <br>

                <a href="about.html" class="btn btn-primary">
                    Discover CrimeWatch →
                </a>

            </div>

        </div>

    </section>


    <!-- ================= HOW IT WORKS ================= -->

    <section class="how-it-works">

        <div class="container">

            <div class="section-heading reveal">

                <small>SIMPLE PROCESS</small>

                <h2>How CrimeWatch Works</h2>

                <p>
                    Reporting an incident should not be complicated.
                </p>

            </div>


            <div class="steps-grid">

                <div class="step-card reveal">

                    <div class="step-number">01</div>

                    <h3>Report an Incident</h3>

                    <p>
                        Submit details about an incident.
                        You can choose anonymous or identified reporting.
                    </p>

                </div>


                <div class="step-card reveal">

                    <div class="step-number">02</div>

                    <h3>Share Your Location</h3>

                    <p>
                        Provide the incident location manually
                        or use GPS to identify the location.
                    </p>

                </div>


                <div class="step-card reveal">

                    <div class="step-number">03</div>

                    <h3>Track Your Report</h3>

                    <p>
                        Receive a reference number and check
                        available updates on your submission.
                    </p>

                </div>

            </div>

        </div>

    </section>


    <!-- ================= EMERGENCY SERVICES ================= -->

    <section class="emergency">

        <div class="container">

            <div class="section-heading reveal">

                <small>EMERGENCY SUPPORT</small>

                <h2>Help When It Matters Most</h2>

                <p>
                    Find the appropriate emergency service when assistance is needed.
                </p>

            </div>


            <div class="emergency-grid">

                <div class="emergency-card reveal">

                    <div class="action-icon red-icon">
                        <i class="fa-solid fa-car" aria-hidden="true"></i>
                    </div>

                    <h3>Police Assistance</h3>

                    <p>
                        Access police assistance when reporting
                        criminal activities or security emergencies.
                    </p>

                    <a href="emergency-services.html">
                        Learn More →
                    </a>

                </div>


                <div class="emergency-card reveal">

                    <div class="action-icon blue-icon">
                        <i class="fa-solid fa-truck-medical" aria-hidden="true"></i>
                    </div>

                    <h3>Medical Emergency</h3>

                    <p>
                        Find ambulance services and emergency
                        medical assistance information.
                    </p>

                    <a href="emergency-services.html">
                        Learn More →
                    </a>

                </div>


                <div class="emergency-card reveal">

                    <div class="action-icon purple-icon">
                        <i class="fa-solid fa-fire-extinguisher" aria-hidden="true"></i>
                    </div>

                    <h3>Fire & Rescue</h3>

                    <p>
                        Access fire brigade and rescue service
                        information during fire-related emergencies.
                    </p>

                    <a href="emergency-services.html">
                        Learn More →
                    </a>

                </div>

            </div>

        </div>

    </section>


    <!-- ================= CALL TO ACTION ================= -->

    <section class="cta">

        <div class="container reveal">

            <h2>
                A Safer Community Starts With You.
            </h2>

            <p>
                Be part of a community where reporting matters
                and safety comes first.
            </p>

            <a href="report-crime.php" class="btn">
                Report an Incident →
            </a>

        </div>

    </section>


    <!-- ================= FOOTER ================= -->

    <footer>

        <div class="container">

            <div class="footer-grid">

                <div class="footer-brand">

                    <div class="logo">

                        <div class="logo-icon">C</div>

                        <div class="logo-text">
                            Crime<span style="color:#A78BFA;">Watch</span>
                        </div>

                    </div>

                    <p>
                        Connecting citizens with accessible
                        crime reporting and emergency assistance
                        for safer communities.
                    </p>

                </div>


                <div class="footer-column">

                    <h4>Platform</h4>

                    <a href="index.php">Home</a>

                    <a href="about.html">About Us</a>

                    <a href="how-it-works.html">How It Works</a>

                    <a href="contact.html">Contact</a>

                </div>


                <div class="footer-column">

                    <h4>Services</h4>

                    <a href="report-crime.php">Report Crime</a>

                    <a href="emergency-services.html">Emergency Services</a>

                    <a href="profile.php">Track Report</a>

                </div>


                <div class="footer-column">

                    <h4>Account</h4>

                    <?php if ($isLoggedIn): ?>
                        <a href="<?= htmlspecialchars($profileUrl, ENT_QUOTES, 'UTF-8'); ?>">My Account</a>
                    <?php else: ?>
                        <a href="login.php">Login</a>
                        <a href="register.php">Create Account</a>
                    <?php endif; ?>

                </div>

            </div>


            <div class="footer-bottom">

                <p>
                    © 2026 CrimeWatch. All Rights Reserved.
                </p>

                <p>
                    Designed for safer communities.
                </p>

            </div>

        </div>

    </footer>


    <!-- ================= SOS MODAL ================= -->

    <div class="modal-overlay" id="sosModal">

        <div class="sos-modal">

            <div class="sos-modal-icon" aria-hidden="true">
                <i class="fa-solid fa-triangle-exclamation"></i>
            </div>

            <h2>Emergency Assistance</h2>

            <p>
                If you are in immediate danger, contact the appropriate
                emergency service directly. CrimeWatch's emergency
                dispatch integration is not yet active.
            </p>

            <a href="emergency-services.html" class="btn btn-primary">
                View Emergency Services
            </a>

            <button class="btn close-modal" id="closeModal">
                Close
            </button>

        </div>

    </div>


    <!-- ================= JAVASCRIPT SECTION ================= -->

    <script>

        // MOBILE NAVIGATION

        const menuToggle = document.getElementById("menuToggle");

        const navLinks = document.getElementById("navLinks");


        if (menuToggle && navLinks) {

            menuToggle.addEventListener("click", function () {

                navLinks.classList.toggle("active");

                const isOpen = navLinks.classList.contains("active");

                menuToggle.setAttribute("aria-expanded", isOpen);

                menuToggle.innerHTML = isOpen
                    ? '<i class="fa-solid fa-xmark" aria-hidden="true"></i>'
                    : '<i class="fa-solid fa-bars" aria-hidden="true"></i>';

            });


            // CLOSE MOBILE MENU WHEN LINK IS CLICKED

            document.querySelectorAll(".nav-links a").forEach(link => {

                link.addEventListener("click", function () {

                    navLinks.classList.remove("active");

                    menuToggle.innerHTML = '<i class="fa-solid fa-bars" aria-hidden="true"></i>';

                    menuToggle.setAttribute("aria-expanded", "false");

                });

            });

        }


        // SOS MODAL

        const sosButton = document.getElementById("sosButton");

        const sosModal = document.getElementById("sosModal");

        const closeModal = document.getElementById("closeModal");


        if (sosButton && sosModal) {

            sosButton.addEventListener("click", function () {
                sosModal.classList.add("active");
            });

        }


        if (closeModal && sosModal) {

            closeModal.addEventListener("click", function () {
                sosModal.classList.remove("active");
            });

        }


        if (sosModal) {

            sosModal.addEventListener("click", function (event) {

                if (event.target === sosModal) {
                    sosModal.classList.remove("active");
                }

            });

        }


        // SCROLL REVEAL ANIMATIONS

        const revealElements = document.querySelectorAll(".reveal");


        const observer = new IntersectionObserver((entries) => {

            entries.forEach(entry => {

                if (entry.isIntersecting) {

                    entry.target.classList.add("visible");

                    observer.unobserve(entry.target);

                }

            });

        }, {

            threshold: 0.12

        });


        revealElements.forEach(element => {
            observer.observe(element);
        });


        // CLOSE MODAL USING ESCAPE KEY

        document.addEventListener("keydown", function (event) {

            if (event.key === "Escape" && sosModal) {
                sosModal.classList.remove("active");
            }

        });

    </script>

</body>

</html>
