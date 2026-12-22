
<?php

session_start();

require_once __DIR__ . '/db.php';

// ==========================================
// AUTHENTICATION
// ==========================================

if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit;
}

$userId = (int) $_SESSION['user_id'];

// Verify citizen account directly from database.
$stmt = $pdo->prepare("
    SELECT
        user_id,
        full_name,
        email,
        phone,
        county,
        role,
        account_status,
        created_at
    FROM users
    WHERE user_id = ?
    LIMIT 1
");

$stmt->execute([$userId]);
$user = $stmt->fetch();

if (!$user || $user['role'] !== 'citizen' || $user['account_status'] !== 'active') {
    session_destroy();
    header("Location: login.php");
    exit;
}

// ==========================================
// HELPER FUNCTIONS
// ==========================================

function escape($value) {
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
}

function statusClass($status) {

    $classes = [
        'submitted'    => 'submitted',
        'under_review' => 'review',
        'assigned'     => 'assigned',
        'action_taken' => 'action',
        'resolved'     => 'resolved',
        'closed'       => 'closed',
        'rejected'     => 'rejected'
    ];

    return $classes[$status] ?? 'submitted';
}

function statusLabel($status) {

    $labels = [
        'submitted'    => 'Submitted',
        'under_review' => 'Under Review',
        'assigned'     => 'Assigned',
        'action_taken' => 'Action Taken',
        'resolved'     => 'Resolved',
        'closed'       => 'Closed',
        'rejected'     => 'Rejected'
    ];

    return $labels[$status] ?? ucfirst(str_replace('_', ' ', $status));
}

// ==========================================
// FETCH CITIZEN REPORTS
// ==========================================

$stmt = $pdo->prepare("
    SELECT
        report_id,
        reference_number,
        report_type,
        category,
        incident_date,
        incident_time,
        urgency,
        description,
        location_text,
        status,
        created_at,
        updated_at
    FROM reports
    WHERE reporter_user_id = ?
    ORDER BY created_at DESC
");

$stmt->execute([$userId]);
$reports = $stmt->fetchAll();

// ==========================================
// REPORT STATISTICS
// ==========================================

$totalReports = count($reports);

$submitted = 0;
$underReview = 0;
$assigned = 0;
$resolved = 0;

foreach ($reports as $report) {

    switch ($report['status']) {

        case 'submitted':
            $submitted++;
            break;

        case 'under_review':
            $underReview++;
            break;

        case 'assigned':
        case 'action_taken':
            $assigned++;
            break;

        case 'resolved':
        case 'closed':
            $resolved++;
            break;
    }
}

// ==========================================
// FETCH NOTIFICATIONS
// ==========================================

$stmt = $pdo->prepare("
    SELECT
        notification_id,
        report_id,
        title,
        message,
        is_read,
        created_at
    FROM notifications
    WHERE recipient_user_id = ?
      AND notification_type = 'in_app'
    ORDER BY created_at DESC
    LIMIT 10
");

$stmt->execute([$userId]);
$notifications = $stmt->fetchAll();

// ==========================================
// SELECTED REPORT DETAILS
// ==========================================

$selectedReport = null;
$statusHistory = [];

if (isset($_GET['report_id']) && ctype_digit($_GET['report_id'])) {

    $reportId = (int) $_GET['report_id'];

    $stmt = $pdo->prepare("
        SELECT *
        FROM reports
        WHERE report_id = ?
          AND reporter_user_id = ?
        LIMIT 1
    ");

    $stmt->execute([$reportId, $userId]);
    $selectedReport = $stmt->fetch();

    if ($selectedReport) {

        $stmt = $pdo->prepare("
            SELECT
                previous_status,
                new_status,
                status_note,
                changed_at
            FROM report_status_history
            WHERE report_id = ?
            ORDER BY changed_at ASC
        ");

        $stmt->execute([$reportId]);
        $statusHistory = $stmt->fetchAll();
    }
}

?>

<!DOCTYPE html>
<html lang="en">

<head>

<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>My Profile | CrimeWatch</title>

<style>

* {
    margin: 0;
    padding: 0;
    box-sizing: border-box;
}

body {
    font-family: Arial, sans-serif;
    background: #f4f3f8;
    color: #252238;
}

header {
    background: #24143f;
    color: white;
    padding: 18px 6%;
    display: flex;
    justify-content: space-between;
    align-items: center;
    flex-wrap: wrap;
    gap: 15px;
}

.logo {
    font-size: 23px;
    font-weight: bold;
}

.logo span {
    color: #b99aff;
}

nav {
    display: flex;
    gap: 22px;
    align-items: center;
    flex-wrap: wrap;
}

nav a {
    color: white;
    text-decoration: none;
    font-size: 14px;
}

nav a:hover {
    color: #c7adff;
}

.logout {
    background: #a33c54;
    padding: 9px 15px;
    border-radius: 6px;
}

.container {
    width: 90%;
    max-width: 1250px;
    margin: 35px auto;
}

.welcome {
    margin-bottom: 25px;
}

.welcome h1 {
    font-size: 28px;
    margin-bottom: 8px;
}

.welcome p {
    color: #777;
    line-height: 1.6;
}

.stats {
    display: grid;
    grid-template-columns: repeat(4, 1fr);
    gap: 18px;
    margin-bottom: 30px;
}

.stat-card {
    background: white;
    padding: 22px;
    border-radius: 10px;
    box-shadow: 0 3px 12px rgba(0,0,0,0.05);
    border-left: 4px solid #7950c7;
}

.stat-card h3 {
    color: #777;
    font-size: 13px;
    margin-bottom: 12px;
}

.stat-card strong {
    font-size: 27px;
}

.section {
    background: white;
    border-radius: 10px;
    padding: 25px;
    margin-bottom: 25px;
    box-shadow: 0 3px 12px rgba(0,0,0,0.04);
}

.section-heading {
    font-size: 19px;
    margin-bottom: 20px;
    color: #2b1b49;
}

.profile-grid {
    display: grid;
    grid-template-columns: repeat(2, 1fr);
    gap: 20px;
}

.info-item {
    border-bottom: 1px solid #eee;
    padding-bottom: 13px;
}

.info-item label {
    display: block;
    font-size: 12px;
    color: #888;
    margin-bottom: 7px;
}

.info-item p {
    font-size: 15px;
    font-weight: 600;
    overflow-wrap: anywhere;
}

.account-status {
    color: #16834b;
}

.table-wrapper {
    overflow-x: auto;
}

table {
    width: 100%;
    border-collapse: collapse;
    min-width: 750px;
}

th, td {
    text-align: left;
    padding: 15px 12px;
    border-bottom: 1px solid #eee;
    font-size: 13px;
}

th {
    background: #f7f5fb;
    color: #5b4a77;
}

.status {
    display: inline-block;
    padding: 6px 10px;
    border-radius: 20px;
    font-size: 11px;
    font-weight: bold;
}

.submitted {
    background: #e8e9ff;
    color: #5149a6;
}

.review {
    background: #fff0d5;
    color: #a66b00;
}

.assigned {
    background: #e1f0ff;
    color: #1769a6;
}

.action {
    background: #e5eaff;
    color: #4b57a8;
}

.resolved {
    background: #dcf5e8;
    color: #16834b;
}

.closed {
    background: #eeeeee;
    color: #555;
}

.rejected {
    background: #ffe5e5;
    color: #b52e2e;
}

.view-btn {
    display: inline-block;
    background: #56318e;
    color: white;
    padding: 8px 12px;
    text-decoration: none;
    border-radius: 5px;
    font-size: 12px;
}

.view-btn:hover {
    background: #3e216c;
}

.empty-state {
    text-align: center;
    padding: 35px 15px;
    color: #777;
}

.empty-state p {
    margin-bottom: 15px;
}

.primary-btn {
    display: inline-block;
    background: #56318e;
    color: white;
    text-decoration: none;
    padding: 11px 18px;
    border-radius: 6px;
}

.notification {
    padding: 15px;
    border-bottom: 1px solid #eee;
}

.notification:last-child {
    border-bottom: none;
}

.notification.unread {
    background: #f8f5ff;
}

.notification h4 {
    font-size: 14px;
    margin-bottom: 6px;
}

.notification p {
    color: #666;
    font-size: 13px;
    line-height: 1.5;
}

.notification small {
    display: block;
    color: #999;
    margin-top: 7px;
}

.details-box {
    background: #f8f6fc;
    padding: 20px;
    border-radius: 8px;
    margin-bottom: 20px;
}

.details-box p {
    margin-bottom: 12px;
    line-height: 1.6;
    font-size: 14px;
}

.history-item {
    border-left: 3px solid #7950c7;
    padding: 5px 0 15px 18px;
    margin-left: 8px;
}

.history-item h4 {
    font-size: 14px;
    margin-bottom: 5px;
}

.history-item p {
    font-size: 13px;
    color: #777;
    line-height: 1.5;
}

.back-link {
    display: inline-block;
    margin-bottom: 18px;
    color: #56318e;
    text-decoration: none;
    font-weight: bold;
}

footer {
    background: #24143f;
    color: #ddd;
    text-align: center;
    padding: 20px;
    margin-top: 40px;
    font-size: 13px;
}

@media(max-width: 850px) {

    .stats {
        grid-template-columns: repeat(2, 1fr);
    }

}

@media(max-width: 550px) {

    header {
        align-items: flex-start;
    }

    nav {
        gap: 13px;
    }

    .container {
        width: 94%;
    }

    .stats {
        grid-template-columns: 1fr 1fr;
        gap: 10px;
    }

    .stat-card {
        padding: 15px;
    }

    .profile-grid {
        grid-template-columns: 1fr;
    }

    .section {
        padding: 17px;
    }

}

</style>

</head>

<body>

<header>

    <div class="logo">
        Crime<span>Watch</span>
    </div>

    <nav aria-label="Main navigation">
        <a href="index.php">Home</a>
        <a href="about.html">About</a>
        <a href="how-it-works.html">How It Works</a>
        <a href="emergency-services.html">Emergency Services</a>
        <a href="contact.html">Contact</a>
        <a href="profile.php" aria-current="page">My Profile</a>
        <a href="report-crime.php">Report a Crime</a>
        <a href="logout.php" class="logout">Logout</a>
    </nav>

</header>


<main class="container">

    <div class="welcome">

        <h1>
            Welcome, <?= escape($user['full_name']); ?>
        </h1>

        <p>
            Manage your account information and monitor the progress
            of your crime reports from one place.
        </p>

    </div>


    <!-- REPORT STATISTICS -->

    <div class="stats">

        <div class="stat-card">
            <h3>Total Reports</h3>
            <strong><?= $totalReports; ?></strong>
        </div>

        <div class="stat-card">
            <h3>Submitted</h3>
            <strong><?= $submitted; ?></strong>
        </div>

        <div class="stat-card">
            <h3>Under Review</h3>
            <strong><?= $underReview; ?></strong>
        </div>

        <div class="stat-card">
            <h3>Resolved / Closed</h3>
            <strong><?= $resolved; ?></strong>
        </div>

    </div>


    <!-- PERSONAL INFORMATION -->

    <section class="section">

        <h2 class="section-heading">Personal Information</h2>

        <div class="profile-grid">

            <div class="info-item">
                <label>Full Name</label>
                <p><?= escape($user['full_name']); ?></p>
            </div>

            <div class="info-item">
                <label>Email Address</label>
                <p><?= escape($user['email']); ?></p>
            </div>

            <div class="info-item">
                <label>Phone Number</label>
                <p><?= escape($user['phone'] ?: 'Not provided'); ?></p>
            </div>

            <div class="info-item">
                <label>County</label>
                <p><?= escape($user['county'] ?: 'Not provided'); ?></p>
            </div>

            <div class="info-item">
                <label>Account Created</label>
                <p><?= escape(date('d M Y', strtotime($user['created_at']))); ?></p>
            </div>

            <div class="info-item">
                <label>Account Status</label>
                <p class="account-status">
                    <?= escape(ucfirst($user['account_status'])); ?>
                </p>
            </div>

        </div>

    </section>


    <!-- MY REPORTS -->

    <section class="section">

        <h2 class="section-heading">My Reports</h2>

        <?php if (empty($reports)): ?>

            <div class="empty-state">

                <p>You have not submitted any reports yet.</p>

                <a href="report-crime.php" class="primary-btn">
                    Submit Your First Report
                </a>

            </div>

        <?php else: ?>

            <div class="table-wrapper">

                <table>

                    <thead>

                        <tr>
                            <th>Reference Number</th>
                            <th>Category</th>
                            <th>Date Submitted</th>
                            <th>Urgency</th>
                            <th>Status</th>
                            <th>Action</th>
                        </tr>

                    </thead>

                    <tbody>

                        <?php foreach ($reports as $report): ?>

                            <tr>

                                <td>
                                    <?= escape($report['reference_number'] ?? 'Pending'); ?>
                                </td>

                                <td>
                                    <?= escape($report['category']); ?>
                                </td>

                                <td>
                                    <?= escape(date('d M Y', strtotime($report['created_at']))); ?>
                                </td>

                                <td>
                                    <?= escape(ucfirst($report['urgency'])); ?>
                                </td>

                                <td>

                                    <span class="status <?= escape(statusClass($report['status'])); ?>">

                                        <?= escape(statusLabel($report['status'])); ?>

                                    </span>

                                </td>

                                <td>

                                    <a
                                        href="profile.php?report_id=<?= (int)$report['report_id']; ?>"
                                        class="view-btn"
                                    >
                                        View Details
                                    </a>

                                </td>

                            </tr>

                        <?php endforeach; ?>

                    </tbody>

                </table>

            </div>

        <?php endif; ?>

    </section>


    <!-- SELECTED REPORT DETAILS -->

    <?php if ($selectedReport): ?>

        <section class="section">

            <a href="profile.php" class="back-link">
                &larr; Back to My Reports
            </a>

            <h2 class="section-heading">Report Details</h2>

            <div class="details-box">

                <p>
                    <strong>Reference Number:</strong>
                    <?= escape($selectedReport['reference_number']); ?>
                </p>

                <p>
                    <strong>Category:</strong>
                    <?= escape($selectedReport['category']); ?>
                </p>

                <p>
                    <strong>Report Type:</strong>
                    <?= escape(ucfirst($selectedReport['report_type'])); ?>
                </p>

                <p>
                    <strong>Incident Date:</strong>
                    <?= escape($selectedReport['incident_date']); ?>
                </p>

                <p>
                    <strong>Incident Time:</strong>
                    <?= escape($selectedReport['incident_time']); ?>
                </p>

                <p>
                    <strong>Urgency:</strong>
                    <?= escape(ucfirst($selectedReport['urgency'])); ?>
                </p>

                <p>
                    <strong>Location:</strong>
                    <?= escape($selectedReport['location_text']); ?>
                </p>

                <p>
                    <strong>Description:</strong>
                    <?= nl2br(escape($selectedReport['description'])); ?>
                </p>

                <p>
                    <strong>Current Status:</strong>

                    <span class="status <?= escape(statusClass($selectedReport['status'])); ?>">

                        <?= escape(statusLabel($selectedReport['status'])); ?>

                    </span>

                </p>

                <p>
                    <strong>Date Submitted:</strong>
                    <?= escape(date('d M Y, H:i', strtotime($selectedReport['created_at']))); ?>
                </p>

                <p>
                    <strong>Last Updated:</strong>
                    <?= escape(date('d M Y, H:i', strtotime($selectedReport['updated_at']))); ?>
                </p>

            </div>


            <h3 class="section-heading">Report Progress History</h3>

            <?php if (empty($statusHistory)): ?>

                <div class="empty-state">
                    <p>
                        No additional status updates have been recorded yet.
                    </p>
                </div>

            <?php else: ?>

                <?php foreach ($statusHistory as $history): ?>

                    <div class="history-item">

                        <h4>
                            <?= escape(statusLabel($history['new_status'])); ?>
                        </h4>

                        <p>
                            <?= escape(date('d M Y, H:i', strtotime($history['changed_at']))); ?>
                        </p>

                        <?php if (!empty($history['status_note'])): ?>

                            <p>
                                <?= nl2br(escape($history['status_note'])); ?>
                            </p>

                        <?php endif; ?>

                    </div>

                <?php endforeach; ?>

            <?php endif; ?>

        </section>

    <?php elseif (isset($_GET['report_id'])): ?>

        <section class="section">

            <p>
                The requested report could not be found or you do not have
                permission to view it.
            </p>

        </section>

    <?php endif; ?>


    <!-- NOTIFICATIONS -->

    <section class="section">

        <h2 class="section-heading">Notifications</h2>

        <?php if (empty($notifications)): ?>

            <div class="empty-state">
                <p>You currently have no notifications.</p>
            </div>

        <?php else: ?>

            <?php foreach ($notifications as $notification): ?>

                <div class="notification <?= !$notification['is_read'] ? 'unread' : ''; ?>">

                    <h4>
                        <?= escape($notification['title']); ?>
                    </h4>

                    <p>
                        <?= escape($notification['message']); ?>
                    </p>

                    <small>
                        <?= escape(date('d M Y, H:i', strtotime($notification['created_at']))); ?>
                    </small>

                </div>

            <?php endforeach; ?>

        <?php endif; ?>

    </section>

</main>


<footer>

    <p>
        &copy; <?= date('Y'); ?> CrimeWatch.
        All rights reserved.
    </p>

    <p style="margin-top:7px;">
        Submitting a report through CrimeWatch does not automatically
        mean that a law enforcement authority has acknowledged or acted
        upon the report.
    </p>

</footer>

</body>
</html>
