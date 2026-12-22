<?php

session_start();

require_once __DIR__ . '/db.php';

/*
|--------------------------------------------------------------------------
| ADMINISTRATOR ACCESS CONTROL
|--------------------------------------------------------------------------
*/

if (
    !isset($_SESSION['user_id']) ||
    !isset($_SESSION['user_role']) ||
    $_SESSION['user_role'] !== 'admin'
) {
    header('Location: login.php');
    exit;
}

$adminId = (int) $_SESSION['user_id'];

$adminStmt = $pdo->prepare("
    SELECT user_id, full_name, email
    FROM users
    WHERE user_id = ?
    AND role = 'admin'
    AND account_status = 'active'
    LIMIT 1
");

$adminStmt->execute([$adminId]);
$admin = $adminStmt->fetch();

if (!$admin) {
    $_SESSION = [];
    session_destroy();

    header('Location: login.php');
    exit;
}

/*
|--------------------------------------------------------------------------
| HELPER FUNCTIONS
|--------------------------------------------------------------------------
*/

function escape($value)
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

$allowedStatuses = [
    'submitted',
    'under_review',
    'assigned',
    'action_taken',
    'resolved',
    'closed',
    'rejected'
];

$allowedUrgencies = [
    'low',
    'medium',
    'high',
    'critical'
];

$allowedServices = [
    'police' => 'Police',
    'fire_brigade' => 'Fire Brigade',
    'ambulance' => 'Ambulance'
];

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$csrfToken = $_SESSION['csrf_token'];

$successMessage = '';
$errorMessage = '';

/*
|--------------------------------------------------------------------------
| ADMINISTRATIVE ACTIONS
|--------------------------------------------------------------------------
*/

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $submittedToken = $_POST['csrf_token'] ?? '';

    if (
        !is_string($submittedToken) ||
        !hash_equals($csrfToken, $submittedToken)
    ) {

        $errorMessage = 'Invalid request. Refresh the page and try again.';

    } else {

        $action = $_POST['action'] ?? '';

        /*
        |--------------------------------------------------------------------------
        | UPDATE REPORT STATUS
        |--------------------------------------------------------------------------
        */

        if ($action === 'update_status') {

            $reportId = filter_input(
                INPUT_POST,
                'report_id',
                FILTER_VALIDATE_INT
            );

            $newStatus = $_POST['status'] ?? '';

            if (
                !$reportId ||
                !in_array($newStatus, $allowedStatuses, true)
            ) {

                $errorMessage = 'Invalid report or status selected.';

            } else {

                $checkReport = $pdo->prepare("
                    SELECT report_id
                    FROM reports
                    WHERE report_id = ?
                    LIMIT 1
                ");

                $checkReport->execute([$reportId]);

                if (!$checkReport->fetch()) {

                    $errorMessage = 'The selected report could not be found.';

                } else {

                    $updateStatus = $pdo->prepare("
                        UPDATE reports
                        SET status = ?,
                            updated_at = CURRENT_TIMESTAMP
                        WHERE report_id = ?
                    ");

                    $updateStatus->execute([
                        $newStatus,
                        $reportId
                    ]);

                    $successMessage = 'Report status updated successfully.';
                }
            }
        }

        /*
        |--------------------------------------------------------------------------
        | ASSIGN EMERGENCY SERVICE
        |--------------------------------------------------------------------------
        */

        elseif ($action === 'assign_service') {

            $reportId = filter_input(
                INPUT_POST,
                'report_id',
                FILTER_VALIDATE_INT
            );

            $selectedService = $_POST['assigned_service'] ?? '';

            if (
                !$reportId ||
                !array_key_exists($selectedService, $allowedServices)
            ) {

                $errorMessage = 'Please select a valid emergency service.';

            } else {

                $reportCheck = $pdo->prepare("
                    SELECT report_id
                    FROM reports
                    WHERE report_id = ?
                    LIMIT 1
                ");

                $reportCheck->execute([$reportId]);

                if (!$reportCheck->fetch()) {

                    $errorMessage = 'The selected report could not be found.';

                } else {

                    $assignStmt = $pdo->prepare("
                        UPDATE reports
                        SET assigned_service = ?,
                            status = 'assigned',
                            updated_at = CURRENT_TIMESTAMP
                        WHERE report_id = ?
                    ");

                    $assignStmt->execute([
                        $selectedService,
                        $reportId
                    ]);

                    $successMessage =
                        $allowedServices[$selectedService] .
                        ' selected successfully for the report.';
                }
            }
        }

        /*
        |--------------------------------------------------------------------------
        | MARK NOTIFICATION AS READ
        |--------------------------------------------------------------------------
        */

        elseif ($action === 'mark_notification_read') {

            $notificationId = filter_input(
                INPUT_POST,
                'notification_id',
                FILTER_VALIDATE_INT
            );

            if (!$notificationId) {

                $errorMessage = 'Invalid notification selected.';

            } else {

                $notificationStmt = $pdo->prepare("
                    UPDATE notifications
                    SET is_read = 1,
                        read_at = CURRENT_TIMESTAMP
                    WHERE notification_id = ?
                    AND recipient_user_id = ?
                    AND notification_type = 'in_app'
                ");

                $notificationStmt->execute([
                    $notificationId,
                    $adminId
                ]);

                $successMessage = 'Notification marked as read.';
            }
        }

        else {

            $errorMessage = 'Unknown administrative action.';

        }
    }
}

/*
|--------------------------------------------------------------------------
| DASHBOARD STATISTICS
|--------------------------------------------------------------------------
*/

$totalReports = (int) $pdo->query("
    SELECT COUNT(*) FROM reports
")->fetchColumn();

$newReports = (int) $pdo->query("
    SELECT COUNT(*)
    FROM reports
    WHERE status = 'submitted'
")->fetchColumn();

$underReviewReports = (int) $pdo->query("
    SELECT COUNT(*)
    FROM reports
    WHERE status = 'under_review'
")->fetchColumn();

$assignedReports = (int) $pdo->query("
    SELECT COUNT(*)
    FROM reports
    WHERE status = 'assigned'
")->fetchColumn();

$resolvedReports = (int) $pdo->query("
    SELECT COUNT(*)
    FROM reports
    WHERE status IN ('resolved', 'closed')
")->fetchColumn();

$criticalReports = (int) $pdo->query("
    SELECT COUNT(*)
    FROM reports
    WHERE urgency = 'critical'
    AND status NOT IN ('resolved', 'closed', 'rejected')
")->fetchColumn();

$totalCitizens = (int) $pdo->query("
    SELECT COUNT(*)
    FROM users
    WHERE role = 'citizen'
")->fetchColumn();

$totalResponders = (int) $pdo->query("
    SELECT COUNT(*)
    FROM users
    WHERE role = 'responder'
")->fetchColumn();

$totalAdmins = (int) $pdo->query("
    SELECT COUNT(*)
    FROM users
    WHERE role = 'admin'
")->fetchColumn();

/*
|--------------------------------------------------------------------------
| RESPONDER ACCOUNT STATISTICS
|--------------------------------------------------------------------------
*/

$activeRespondersCount = (int) $pdo->query("
    SELECT COUNT(*)
    FROM users
    WHERE role = 'responder'
    AND account_status = 'active'
")->fetchColumn();

$suspendedRespondersCount = (int) $pdo->query("
    SELECT COUNT(*)
    FROM users
    WHERE role = 'responder'
    AND account_status = 'suspended'
")->fetchColumn();

$pendingRespondersCount = (int) $pdo->query("
    SELECT COUNT(*)
    FROM users
    WHERE role = 'responder'
    AND account_status = 'pending'
")->fetchColumn();

/*
|--------------------------------------------------------------------------
| UNREAD NOTIFICATIONS
|--------------------------------------------------------------------------
*/

$unreadStmt = $pdo->prepare("
    SELECT COUNT(*)
    FROM notifications
    WHERE recipient_user_id = ?
    AND notification_type = 'in_app'
    AND is_read = 0
");

$unreadStmt->execute([$adminId]);

$unreadNotifications = (int) $unreadStmt->fetchColumn();

/*
|--------------------------------------------------------------------------
| REPORT FILTERS
|--------------------------------------------------------------------------
*/

$filterStatus = $_GET['status'] ?? '';
$filterUrgency = $_GET['urgency'] ?? '';
$filterCategory = $_GET['category'] ?? '';

$where = [];
$params = [];

if (
    $filterStatus !== '' &&
    in_array($filterStatus, $allowedStatuses, true)
) {
    $where[] = 'r.status = ?';
    $params[] = $filterStatus;
}

if (
    $filterUrgency !== '' &&
    in_array($filterUrgency, $allowedUrgencies, true)
) {
    $where[] = 'r.urgency = ?';
    $params[] = $filterUrgency;
}

if ($filterCategory !== '') {
    $where[] = 'r.category = ?';
    $params[] = $filterCategory;
}

$reportSql = "
    SELECT
        r.report_id,
        r.reference_number,
        r.report_type,
        r.reporter_full_name,
        r.category,
        r.incident_date,
        r.urgency,
        r.status,
        r.location_text,
        r.created_at,
        r.assigned_service,
        u.full_name AS account_name,
        responder.full_name AS responder_name
    FROM reports r

    LEFT JOIN users u
        ON r.reporter_user_id = u.user_id

    LEFT JOIN users responder
        ON r.assigned_to_user_id = responder.user_id
";

if (!empty($where)) {
    $reportSql .= ' WHERE ' . implode(' AND ', $where);
}

$reportSql .= ' ORDER BY r.created_at DESC';

$reportsStmt = $pdo->prepare($reportSql);
$reportsStmt->execute($params);

$reports = $reportsStmt->fetchAll();

/*
|--------------------------------------------------------------------------
| ALL RESPONDER ACCOUNTS
|--------------------------------------------------------------------------
*/

$allRespondersStmt = $pdo->query("
    SELECT
        user_id,
        full_name,
        email,
        phone,
        account_status,
        created_at
    FROM users
    WHERE role = 'responder'
    ORDER BY full_name ASC
");

$allResponders = $allRespondersStmt->fetchAll();

/*
|--------------------------------------------------------------------------
| USER OVERVIEW
|--------------------------------------------------------------------------
*/

$usersStmt = $pdo->query("
    SELECT
        user_id,
        full_name,
        email,
        phone,
        role,
        account_status,
        created_at
    FROM users
    ORDER BY created_at DESC
    LIMIT 20
");

$users = $usersStmt->fetchAll();

/*
|--------------------------------------------------------------------------
| NOTIFICATIONS
|--------------------------------------------------------------------------
*/

$notificationsStmt = $pdo->prepare("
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

$notificationsStmt->execute([$adminId]);

$notifications = $notificationsStmt->fetchAll();

/*
|--------------------------------------------------------------------------
| REPORT CATEGORIES
|--------------------------------------------------------------------------
*/

$categoriesStmt = $pdo->query("
    SELECT DISTINCT category
    FROM reports
    ORDER BY category ASC
");

$categories = $categoriesStmt->fetchAll(PDO::FETCH_COLUMN);

?>

<!DOCTYPE html>
<html lang="en">

<head>

<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>CrimeWatch | Administration</title>

<style>

* {
    box-sizing: border-box;
    margin: 0;
    padding: 0;
    font-family: Arial, sans-serif;
}

body {
    background: #f4f5fa;
    color: #25253a;
}

header {
    background: #211b3a;
    color: white;
    padding: 20px 5%;
    display: flex;
    justify-content: space-between;
    align-items: center;
    flex-wrap: wrap;
    gap: 15px;
}

header h1 {
    font-size: 23px;
}

header p {
    color: #d5cbea;
    font-size: 13px;
    margin-top: 5px;
}

.admin-info {
    display: flex;
    align-items: center;
    gap: 18px;
}

.admin-info a {
    background: #6952a3;
    color: white;
    text-decoration: none;
    padding: 10px 15px;
    border-radius: 6px;
}

.layout {
    display: flex;
    min-height: calc(100vh - 75px);
}

.sidebar {
    width: 235px;
    background: #292341;
    padding: 25px 15px;
    flex-shrink: 0;
}

.sidebar h3 {
    color: #bdb2da;
    font-size: 12px;
    margin: 10px 12px 18px;
    text-transform: uppercase;
    letter-spacing: 1px;
}

.sidebar a {
    display: block;
    padding: 13px 12px;
    margin-bottom: 7px;
    border-radius: 6px;
    text-decoration: none;
    color: #e4def2;
    font-size: 14px;
}

.sidebar a:hover,
.sidebar a.active {
    background: #6952a3;
    color: white;
}

.main {
    flex: 1;
    min-width: 0;
    padding: 30px;
}

.welcome {
    margin-bottom: 25px;
}

.welcome h2 {
    margin-bottom: 8px;
}

.welcome p {
    color: #777;
    font-size: 14px;
}

.stats {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(170px, 1fr));
    gap: 17px;
    margin-bottom: 30px;
}

.stat-card {
    background: white;
    padding: 22px;
    border-radius: 9px;
    border-left: 4px solid #6952a3;
    box-shadow: 0 3px 12px rgba(0,0,0,.05);
}

.stat-card p {
    color: #777;
    font-size: 13px;
    margin-bottom: 12px;
}

.stat-card h3 {
    font-size: 27px;
    color: #49377d;
}

.stat-card.danger {
    border-left-color: #c0392b;
}

.stat-card.danger h3 {
    color: #b52c2c;
}

.section {
    background: white;
    padding: 24px;
    border-radius: 9px;
    margin-bottom: 25px;
    box-shadow: 0 3px 12px rgba(0,0,0,.05);
    scroll-margin-top: 20px;
}

.section h2 {
    font-size: 19px;
    margin-bottom: 10px;
}

.section-description {
    color: #777;
    font-size: 13px;
    margin-bottom: 20px;
}

.table-wrapper {
    overflow-x: auto;
}

table {
    width: 100%;
    border-collapse: collapse;
    min-width: 1000px;
}

th, td {
    text-align: left;
    padding: 13px;
    border-bottom: 1px solid #eee;
    font-size: 13px;
}

th {
    background: #f6f4fb;
    color: #49377d;
    white-space: nowrap;
}

tbody tr:hover {
    background: #faf9fd;
}

.badge {
    display: inline-block;
    padding: 6px 9px;
    border-radius: 20px;
    font-size: 11px;
    font-weight: bold;
    text-transform: capitalize;
    white-space: nowrap;
}

.critical {
    background: #ffe0e0;
    color: #a00000;
}

.high {
    background: #fff0dc;
    color: #a65b00;
}

.medium {
    background: #fff8d9;
    color: #806500;
}

.low {
    background: #e2f5e9;
    color: #176b37;
}

.status {
    background: #eee9fa;
    color: #49377d;
}

.anonymous {
    background: #f0edf8;
    color: #49377d;
}

.identified {
    background: #e2f5e9;
    color: #176b37;
}

.button {
    display: inline-block;
    border: none;
    background: #49377d;
    color: white;
    text-decoration: none;
    padding: 8px 11px;
    border-radius: 5px;
    font-size: 12px;
    cursor: pointer;
}

.button:hover {
    background: #35265f;
}

.button.secondary {
    background: #e9e5f2;
    color: #49377d;
}

.button.secondary:hover {
    background: #dcd4ec;
}

.inline-form {
    display: flex;
    flex-direction: column;
    gap: 6px;
    min-width: 145px;
}

select {
    padding: 8px;
    border: 1px solid #ddd;
    border-radius: 5px;
    background: white;
    font-size: 12px;
    max-width: 180px;
}

.filter-form {
    display: flex;
    flex-wrap: wrap;
    gap: 12px;
    margin-bottom: 20px;
    align-items: center;
}

.filter-form select {
    max-width: 220px;
    min-width: 145px;
}

.message {
    padding: 13px;
    border-radius: 6px;
    margin-bottom: 20px;
    font-size: 14px;
}

.success {
    background: #e2f5e9;
    color: #176b37;
}

.error {
    background: #ffe0e0;
    color: #a00000;
}

.notification {
    padding: 16px;
    border-bottom: 1px solid #eee;
}

.notification.unread {
    background: #f8f6ff;
    border-left: 3px solid #6952a3;
}

.notification h3 {
    font-size: 14px;
    margin-bottom: 7px;
}

.notification p {
    font-size: 13px;
    color: #666;
    margin-bottom: 8px;
}

.notification small {
    color: #888;
}

.notification form {
    margin-top: 10px;
}

.empty {
    text-align: center;
    padding: 25px;
    color: #888;
}

.user-role {
    background: #eee9fa;
    color: #49377d;
}

.account-active {
    background: #e2f5e9;
    color: #176b37;
}

.account-suspended {
    background: #ffe0e0;
    color: #a00000;
}

.account-pending {
    background: #fff0dc;
    color: #a65b00;
}

.responder-summary {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(150px, 1fr));
    gap: 15px;
    margin-bottom: 22px;
}

.responder-summary-card {
    background: #f8f6fc;
    padding: 17px;
    border-radius: 7px;
    border: 1px solid #eee9f5;
}

.responder-summary-card p {
    font-size: 12px;
    color: #777;
    margin-bottom: 8px;
}

.responder-summary-card h3 {
    color: #49377d;
    font-size: 24px;
}

.responder-summary-card.active-card {
    border-left: 4px solid #269653;
}

.responder-summary-card.pending-card {
    border-left: 4px solid #d58b28;
}

.responder-summary-card.suspended-card {
    border-left: 4px solid #c0392b;
}

.responder-email {
    color: #49377d;
    text-decoration: none;
}

.responder-email:hover {
    text-decoration: underline;
}

.service-assigned {
    background: #e2f5e9;
    color: #176b37;
}

.service-not-assigned {
    background: #f0edf8;
    color: #49377d;
}

footer {
    text-align: center;
    padding: 22px;
    color: #888;
    font-size: 12px;
}

@media(max-width: 850px) {

    .layout {
        flex-direction: column;
    }

    .sidebar {
        width: 100%;
        display: flex;
        overflow-x: auto;
        gap: 5px;
        padding: 12px;
    }

    .sidebar h3 {
        display: none;
    }

    .sidebar a {
        white-space: nowrap;
        margin: 0;
    }

    .main {
        padding: 20px;
    }

}

@media(max-width: 550px) {

    header {
        align-items: flex-start;
        flex-direction: column;
    }

    .admin-info {
        width: 100%;
        justify-content: space-between;
    }

    .main {
        padding: 13px;
    }

    .section {
        padding: 16px;
    }

}

</style>

</head>

<body>

<header>

    <div>
        <h1>CrimeWatch Administration</h1>
        <p>System Management and Report Monitoring</p>
    </div>

    <div class="admin-info">

        <span>
            <?= escape($admin['full_name']) ?> | Administrator
        </span>

        <a href="logout.php">Log Out</a>

    </div>

</header>

<div class="layout">

    <aside class="sidebar">

        <h3>Administration</h3>

        <a href="#overview" class="active">Overview</a>

        <a href="#reports">Report Management</a>

        <a href="#users">User Accounts</a>

        <a href="#responders">Responder Accounts</a>

        <a href="#notifications">
            Notifications (<?= $unreadNotifications ?>)
        </a>

    </aside>

    <main class="main">

        <section id="overview" class="welcome">

            <h2>Administrator Overview</h2>

            <p>
                Welcome, <?= escape($admin['full_name']) ?>.
                Manage incoming crime reports and monitor CrimeWatch activity.
            </p>

        </section>

        <?php if ($successMessage): ?>

            <div class="message success">
                <?= escape($successMessage) ?>
            </div>

        <?php endif; ?>

        <?php if ($errorMessage): ?>

            <div class="message error">
                <?= escape($errorMessage) ?>
            </div>

        <?php endif; ?>

        <!-- PLATFORM STATISTICS -->

        <section class="stats">

            <div class="stat-card">
                <p>Total Crime Reports</p>
                <h3><?= $totalReports ?></h3>
            </div>

            <div class="stat-card">
                <p>New Reports</p>
                <h3><?= $newReports ?></h3>
            </div>

            <div class="stat-card">
                <p>Under Review</p>
                <h3><?= $underReviewReports ?></h3>
            </div>

            <div class="stat-card">
                <p>Assigned Reports</p>
                <h3><?= $assignedReports ?></h3>
            </div>

            <div class="stat-card">
                <p>Resolved / Closed</p>
                <h3><?= $resolvedReports ?></h3>
            </div>

            <div class="stat-card danger">
                <p>Unresolved Critical Reports</p>
                <h3><?= $criticalReports ?></h3>
            </div>

            <div class="stat-card">
                <p>Registered Citizens</p>
                <h3><?= $totalCitizens ?></h3>
            </div>

            <div class="stat-card">
                <p>Registered Responders</p>
                <h3><?= $totalResponders ?></h3>
            </div>

            <div class="stat-card">
                <p>Administrator Accounts</p>
                <h3><?= $totalAdmins ?></h3>
            </div>

            <div class="stat-card">
                <p>Unread Notifications</p>
                <h3><?= $unreadNotifications ?></h3>
            </div>

        </section>

        <!-- REPORT MANAGEMENT -->

        <section class="section" id="reports">

            <h2>Report Management</h2>

            <p class="section-description">
                Review reports, monitor their urgency, update their status
                and select the emergency service required to attend to each report.
            </p>

            <form method="GET" action="admin-dashboard.php" class="filter-form">

                <select name="status">

                    <option value="">All Statuses</option>

                    <?php foreach ($allowedStatuses as $status): ?>

                        <option
                            value="<?= escape($status) ?>"
                            <?= $filterStatus === $status ? 'selected' : '' ?>
                        >
                            <?= escape(ucwords(str_replace('_', ' ', $status))) ?>
                        </option>

                    <?php endforeach; ?>

                </select>

                <select name="urgency">

                    <option value="">All Urgency Levels</option>

                    <?php foreach ($allowedUrgencies as $urgency): ?>

                        <option
                            value="<?= escape($urgency) ?>"
                            <?= $filterUrgency === $urgency ? 'selected' : '' ?>
                        >
                            <?= escape(ucfirst($urgency)) ?>
                        </option>

                    <?php endforeach; ?>

                </select>

                <select name="category">

                    <option value="">All Categories</option>

                    <?php foreach ($categories as $category): ?>

                        <option
                            value="<?= escape($category) ?>"
                            <?= $filterCategory === $category ? 'selected' : '' ?>
                        >
                            <?= escape($category) ?>
                        </option>

                    <?php endforeach; ?>

                </select>

                <button class="button" type="submit">
                    Apply Filters
                </button>

                <a href="admin-dashboard.php" class="button secondary">
                    Clear Filters
                </a>

            </form>

            <div class="table-wrapper">

                <table>

                    <thead>

                        <tr>

                            <th>Reference</th>
                            <th>Category</th>
                            <th>Reporter</th>
                            <th>Urgency</th>
                            <th>Location</th>
                            <th>Emergency Service</th>
                            <th>Status</th>
                            <th>Update Status</th>
                            <th>Assign Service</th>
                            <th>Details</th>

                        </tr>

                    </thead>

                    <tbody>

                    <?php if (!empty($reports)): ?>

                        <?php foreach ($reports as $report): ?>

                            <tr>

                                <td>
                                    <?= escape($report['reference_number']) ?>
                                </td>

                                <td>
                                    <?= escape($report['category']) ?>
                                </td>

                                <td>

                                    <?php if ($report['report_type'] === 'anonymous'): ?>

                                        <span class="badge anonymous">
                                            Anonymous
                                        </span>

                                    <?php else: ?>

                                        <span class="badge identified">
                                            Identified
                                        </span>

                                        <br><br>

                                        <?= escape(
                                            $report['reporter_full_name']
                                            ?: $report['account_name']
                                            ?: 'Not provided'
                                        ) ?>

                                    <?php endif; ?>

                                </td>

                                <td>

                                    <span class="badge <?= escape($report['urgency']) ?>">
                                        <?= escape($report['urgency']) ?>
                                    </span>

                                </td>

                                <td>
                                    <?= escape($report['location_text'] ?: 'Not provided') ?>
                                </td>

                                <td>

                                    <?php if (!empty($report['assigned_service'])): ?>

                                        <span class="badge service-assigned">

                                            <?= escape(
                                                $allowedServices[$report['assigned_service']]
                                                ?? $report['assigned_service']
                                            ) ?>

                                        </span>

                                    <?php else: ?>

                                        <span class="badge service-not-assigned">
                                            Not selected
                                        </span>

                                    <?php endif; ?>

                                </td>

                                <td>

                                    <span class="badge status">
                                        <?= escape(str_replace('_', ' ', $report['status'])) ?>
                                    </span>

                                </td>

                                <td>

                                    <form method="POST" class="inline-form">

                                        <input
                                            type="hidden"
                                            name="csrf_token"
                                            value="<?= escape($csrfToken) ?>"
                                        >

                                        <input
                                            type="hidden"
                                            name="action"
                                            value="update_status"
                                        >

                                        <input
                                            type="hidden"
                                            name="report_id"
                                            value="<?= (int) $report['report_id'] ?>"
                                        >

                                        <select name="status" required>

                                            <?php foreach ($allowedStatuses as $status): ?>

                                                <option
                                                    value="<?= escape($status) ?>"
                                                    <?= $report['status'] === $status ? 'selected' : '' ?>
                                                >
                                                    <?= escape(ucwords(str_replace('_', ' ', $status))) ?>
                                                </option>

                                            <?php endforeach; ?>

                                        </select>

                                        <button class="button" type="submit">
                                            Update
                                        </button>

                                    </form>

                                </td>

                                <td>

                                    <form method="POST" class="inline-form">

                                        <input
                                            type="hidden"
                                            name="csrf_token"
                                            value="<?= escape($csrfToken) ?>"
                                        >

                                        <input
                                            type="hidden"
                                            name="action"
                                            value="assign_service"
                                        >

                                        <input
                                            type="hidden"
                                            name="report_id"
                                            value="<?= (int) $report['report_id'] ?>"
                                        >

                                        <select
                                            name="assigned_service"
                                            required
                                        >

                                            <option value="">
                                                Select Service
                                            </option>

                                            <option
                                                value="police"
                                                <?= $report['assigned_service'] === 'police' ? 'selected' : '' ?>
                                            >
                                                Police
                                            </option>

                                            <option
                                                value="fire_brigade"
                                                <?= $report['assigned_service'] === 'fire_brigade' ? 'selected' : '' ?>
                                            >
                                                Fire Brigade
                                            </option>

                                            <option
                                                value="ambulance"
                                                <?= $report['assigned_service'] === 'ambulance' ? 'selected' : '' ?>
                                            >
                                                Ambulance
                                            </option>

                                        </select>

                                        <button class="button" type="submit">
                                            Assign
                                        </button>

                                    </form>

                                </td>

                                <td>

                                    <a
                                        class="button secondary"
                                        href="admin-report-details.php?id=<?= (int) $report['report_id'] ?>"
                                    >
                                        View
                                    </a>

                                </td>

                            </tr>

                        <?php endforeach; ?>

                    <?php else: ?>

                        <tr>

                            <td colspan="10" class="empty">
                                No reports match the selected filters.
                            </td>

                        </tr>

                    <?php endif; ?>

                    </tbody>

                </table>

            </div>

        </section>

        <!-- USER ACCOUNT OVERVIEW -->

        <section class="section" id="users">

            <h2>User Account Overview</h2>

            <p class="section-description">
                Monitor recently registered accounts and their assigned roles.
            </p>

            <div class="table-wrapper">

                <table>

                    <thead>

                        <tr>

                            <th>Name</th>
                            <th>Email</th>
                            <th>Phone</th>
                            <th>Account Role</th>
                            <th>Account Status</th>
                            <th>Registration Date</th>

                        </tr>

                    </thead>

                    <tbody>

                    <?php if (!empty($users)): ?>

                        <?php foreach ($users as $user): ?>

                            <tr>

                                <td>
                                    <?= escape($user['full_name']) ?>
                                </td>

                                <td>
                                    <?= escape($user['email']) ?>
                                </td>

                                <td>
                                    <?= escape($user['phone'] ?: 'Not provided') ?>
                                </td>

                                <td>

                                    <span class="badge user-role">
                                        <?= escape($user['role']) ?>
                                    </span>

                                </td>

                                <td>
                                    <?= escape($user['account_status']) ?>
                                </td>

                                <td>
                                    <?= escape(date('d M Y', strtotime($user['created_at']))) ?>
                                </td>

                            </tr>

                        <?php endforeach; ?>

                    <?php else: ?>

                        <tr>

                            <td colspan="6" class="empty">
                                No registered accounts found.
                            </td>

                        </tr>

                    <?php endif; ?>

                    </tbody>

                </table>

            </div>

        </section>

        <!-- RESPONDER ACCOUNT OVERVIEW -->

        <section class="section" id="responders">

            <h2>Responder Accounts</h2>

            <p class="section-description">
                View registered responder accounts and their current account information.
            </p>

            <div class="table-wrapper">

                <table>

                    <thead>

                        <tr>

                            <th>Responder ID</th>
                            <th>Full Name</th>
                            <th>Email Address</th>
                            <th>Phone Number</th>
                            <th>Account Status</th>
                            <th>Registration Date</th>

                        </tr>

                    </thead>

                    <tbody>

                    <?php if (!empty($allResponders)): ?>

                        <?php foreach ($allResponders as $responder): ?>

                            <tr>

                                <td>
                                    #<?= (int) $responder['user_id'] ?>
                                </td>

                                <td>
                                    <?= escape($responder['full_name']) ?>
                                </td>

                                <td>

                                    <a
                                        class="responder-email"
                                        href="mailto:<?= escape($responder['email']) ?>"
                                    >
                                        <?= escape($responder['email']) ?>
                                    </a>

                                </td>

                                <td>
                                    <?= escape($responder['phone'] ?: 'Not provided') ?>
                                </td>

                                <td>

                                    <?php

                                    $responderStatusClass = 'status';

                                    if ($responder['account_status'] === 'active') {
                                        $responderStatusClass = 'account-active';
                                    } elseif ($responder['account_status'] === 'suspended') {
                                        $responderStatusClass = 'account-suspended';
                                    } elseif ($responder['account_status'] === 'pending') {
                                        $responderStatusClass = 'account-pending';
                                    }

                                    ?>

                                    <span class="badge <?= escape($responderStatusClass) ?>">

                                        <?= escape($responder['account_status']) ?>

                                    </span>

                                </td>

                                <td>
                                    <?= escape(date('d M Y', strtotime($responder['created_at']))) ?>
                                </td>

                            </tr>

                        <?php endforeach; ?>

                    <?php else: ?>

                        <tr>

                            <td colspan="6" class="empty">
                                No responder accounts have been registered yet.
                            </td>

                        </tr>

                    <?php endif; ?>

                    </tbody>

                </table>

            </div>

        </section>

        <!-- ADMINISTRATOR NOTIFICATIONS -->

        <section class="section" id="notifications">

            <h2>Administrator Notifications</h2>

            <p class="section-description">
                Notifications generated by CrimeWatch for your administrator account.
            </p>

            <?php if (!empty($notifications)): ?>

                <?php foreach ($notifications as $notification): ?>

                    <div class="notification <?= !$notification['is_read'] ? 'unread' : '' ?>">

                        <h3>
                            <?= escape($notification['title']) ?>
                        </h3>

                        <p>
                            <?= escape($notification['message']) ?>
                        </p>

                        <small>
                            <?= escape(date('d M Y, H:i', strtotime($notification['created_at']))) ?>
                        </small>

                        <?php if (!$notification['is_read']): ?>

                            <form method="POST">

                                <input
                                    type="hidden"
                                    name="csrf_token"
                                    value="<?= escape($csrfToken) ?>"
                                >

                                <input
                                    type="hidden"
                                    name="action"
                                    value="mark_notification_read"
                                >

                                <input
                                    type="hidden"
                                    name="notification_id"
                                    value="<?= (int) $notification['notification_id'] ?>"
                                >

                                <button class="button" type="submit">
                                    Mark as Read
                                </button>

                            </form>

                        <?php else: ?>

                            <p>
                                <small>Already read</small>
                            </p>

                        <?php endif; ?>

                    </div>

                <?php endforeach; ?>

            <?php else: ?>

                <p class="empty">
                    No administrator notifications available.
                </p>

            <?php endif; ?>

        </section>

        <footer>
            CrimeWatch Administration Panel &copy; <?= date('Y') ?>
        </footer>

    </main>

</div>

</body>
</html>