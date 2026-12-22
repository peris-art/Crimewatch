<?php

session_start();

require_once __DIR__ . '/db.php';

/*
|--------------------------------------------------------------------------
| ADMINISTRATOR AUTHENTICATION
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

function redirectToReport($id)
{
    header('Location: admin-report-details.php?id=' . (int) $id);
    exit;
}

function statusLabel($status)
{
    return ucwords(str_replace('_', ' ', (string) $status));
}

function formatFileSize($bytes)
{
    $bytes = (float) $bytes;

    if ($bytes >= 1048576) {
        return number_format($bytes / 1048576, 2) . ' MB';
    }

    if ($bytes >= 1024) {
        return number_format($bytes / 1024, 2) . ' KB';
    }

    return number_format($bytes) . ' bytes';
}

function evidenceFileType($mimeType)
{
    $types = [
        'image/jpeg' => 'JPEG Image',
        'image/png' => 'PNG Image',
        'image/webp' => 'WEBP Image',
        'application/pdf' => 'PDF Document'
    ];

    return $types[$mimeType] ?? 'Unknown File Type';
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

/*
|--------------------------------------------------------------------------
| VALIDATE REPORT IDENTIFIER
|--------------------------------------------------------------------------
*/

$reportId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

if (!$reportId || $reportId < 1) {
    http_response_code(400);
    exit('Invalid report identifier.');
}

/*
|--------------------------------------------------------------------------
| CSRF PROTECTION
|--------------------------------------------------------------------------
*/

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$csrfToken = $_SESSION['csrf_token'];

$successMessage = '';
$errorMessage = '';

/*
|--------------------------------------------------------------------------
| ADMINISTRATIVE OPERATIONS
|--------------------------------------------------------------------------
*/

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $submittedToken = $_POST['csrf_token'] ?? '';

    if (
        !is_string($submittedToken) ||
        !hash_equals($csrfToken, $submittedToken)
    ) {

        $errorMessage = 'Invalid request. Please refresh the page.';

    } else {

        $action = $_POST['action'] ?? '';

        /*
        |--------------------------------------------------------------------------
        | CHANGE REPORT STATUS
        |--------------------------------------------------------------------------
        */

        if ($action === 'update_status') {

            $newStatus = $_POST['status'] ?? '';
            $note = trim($_POST['status_note'] ?? '');

            if (
                !is_string($newStatus) ||
                !in_array($newStatus, $allowedStatuses, true)
            ) {

                $errorMessage = 'Invalid report status selected.';

            } elseif (!is_string($note) || strlen($note) > 5000) {

                $errorMessage = 'Administrative note is too long.';

            } else {

                try {

                    $pdo->beginTransaction();

                    $stmt = $pdo->prepare("
                        SELECT report_id, status
                        FROM reports
                        WHERE report_id = ?
                        FOR UPDATE
                    ");

                    $stmt->execute([$reportId]);

                    $currentReport = $stmt->fetch();

                    if (!$currentReport) {
                        throw new Exception('Report not found.');
                    }

                    $previousStatus = $currentReport['status'];

                    if ($previousStatus !== $newStatus) {

                        $update = $pdo->prepare("
                            UPDATE reports
                            SET status = ?,
                                updated_at = CURRENT_TIMESTAMP
                            WHERE report_id = ?
                        ");

                        $update->execute([
                            $newStatus,
                            $reportId
                        ]);

                        $historyNote = $note !== ''
                            ? $note
                            : 'Report status updated by administrator.';

                        $history = $pdo->prepare("
                            INSERT INTO report_status_history (
                                report_id,
                                previous_status,
                                new_status,
                                status_note,
                                changed_by_user_id
                            )
                            VALUES (?, ?, ?, ?, ?)
                        ");

                        $history->execute([
                            $reportId,
                            $previousStatus,
                            $newStatus,
                            $historyNote,
                            $adminId
                        ]);

                    } elseif ($note !== '') {

                        $history = $pdo->prepare("
                            INSERT INTO report_status_history (
                                report_id,
                                previous_status,
                                new_status,
                                status_note,
                                changed_by_user_id
                            )
                            VALUES (?, ?, ?, ?, ?)
                        ");

                        $history->execute([
                            $reportId,
                            $previousStatus,
                            $newStatus,
                            $note,
                            $adminId
                        ]);

                    } else {

                        throw new Exception(
                            'The selected status is already active. Provide a note or select a different status.'
                        );

                    }

                    $pdo->commit();

                    $_SESSION['admin_flash_success'] =
                        'Report status updated successfully.';

                    redirectToReport($reportId);

                } catch (Throwable $e) {

                    if ($pdo->inTransaction()) {
                        $pdo->rollBack();
                    }

                    error_log('Report status update: ' . $e->getMessage());

                    $errorMessage = $e->getMessage() ===
                        'The selected status is already active. Provide a note or select a different status.'
                        ? $e->getMessage()
                        : 'Unable to update the report status. Please try again.';

                }
            }
        }

        /*
        |--------------------------------------------------------------------------
        | ASSIGN OR REASSIGN RESPONDER
        |--------------------------------------------------------------------------
        */

        elseif ($action === 'assign_report') {

            $responderId = filter_input(
                INPUT_POST,
                'responder_id',
                FILTER_VALIDATE_INT
            );

            $assignmentNote = trim($_POST['assignment_note'] ?? '');

            if (!$responderId || $responderId < 1) {

                $errorMessage = 'Please select a valid responder.';

            } elseif (!is_string($assignmentNote) || strlen($assignmentNote) > 5000) {

                $errorMessage = 'Assignment instructions are too long.';

            } else {

                try {

                    $pdo->beginTransaction();

                    $reportStmt = $pdo->prepare("
                        SELECT report_id, status, assigned_to_user_id,
                               reference_number
                        FROM reports
                        WHERE report_id = ?
                        FOR UPDATE
                    ");

                    $reportStmt->execute([$reportId]);

                    $currentReport = $reportStmt->fetch();

                    if (!$currentReport) {
                        throw new Exception('Report not found.');
                    }

                    if (in_array(
                        $currentReport['status'],
                        ['closed', 'rejected'],
                        true
                    )) {
                        throw new Exception(
                            'Closed or rejected reports cannot be assigned.'
                        );
                    }

                    $responderStmt = $pdo->prepare("
                        SELECT user_id, full_name
                        FROM users
                        WHERE user_id = ?
                        AND role = 'responder'
                        AND account_status = 'active'
                        LIMIT 1
                    ");

                    $responderStmt->execute([$responderId]);

                    $responder = $responderStmt->fetch();

                    if (!$responder) {
                        throw new Exception(
                            'The selected responder is not active or does not exist.'
                        );
                    }

                    if (
                        (int) $currentReport['assigned_to_user_id'] ===
                        (int) $responderId
                    ) {
                        throw new Exception(
                            'This responder is already assigned to the report.'
                        );
                    }

                    $previousStatus = $currentReport['status'];

                    $previousResponderId =
                        $currentReport['assigned_to_user_id'];

                    $update = $pdo->prepare("
                        UPDATE reports
                        SET assigned_to_user_id = ?,
                            status = 'assigned',
                            updated_at = CURRENT_TIMESTAMP
                        WHERE report_id = ?
                    ");

                    $update->execute([
                        $responderId,
                        $reportId
                    ]);

                    $assignmentDescription =
                        $previousResponderId
                        ? 'Report reassigned to '
                        : 'Report assigned to ';

                    $historyNote = $assignmentDescription .
                        $responder['full_name'] . '.';

                    if ($assignmentNote !== '') {
                        $historyNote .= ' Instructions: ' . $assignmentNote;
                    }

                    $history = $pdo->prepare("
                        INSERT INTO report_status_history (
                            report_id,
                            previous_status,
                            new_status,
                            status_note,
                            changed_by_user_id
                        )
                        VALUES (?, ?, 'assigned', ?, ?)
                    ");

                    $history->execute([
                        $reportId,
                        $previousStatus,
                        $historyNote,
                        $adminId
                    ]);

                    /*
                    |--------------------------------------------------------------------------
                    | RESPONDER IN-APP NOTIFICATION
                    |--------------------------------------------------------------------------
                    */

                    $reference = $currentReport['reference_number']
                        ?: ('REPORT-' . $reportId);

                    $notification = $pdo->prepare("
                        INSERT INTO notifications (
                            recipient_user_id,
                            report_id,
                            notification_type,
                            title,
                            message,
                            is_read,
                            delivery_status,
                            created_at
                        )
                        VALUES (
                            ?, ?, 'in_app', ?, ?, 0,
                            'not_applicable',
                            CURRENT_TIMESTAMP
                        )
                    ");

                    $notification->execute([
                        $responderId,
                        $reportId,
                        'Report Assignment',
                        'You have been assigned report ' . $reference .
                        '. Please review the report in your responder account.'
                    ]);

                    $pdo->commit();

                    $_SESSION['admin_flash_success'] =
                        'Report successfully assigned to ' .
                        $responder['full_name'] . '.';

                    redirectToReport($reportId);

                } catch (Throwable $e) {

                    if ($pdo->inTransaction()) {
                        $pdo->rollBack();
                    }

                    error_log('Report assignment: ' . $e->getMessage());

                    $errorMessage = in_array(
                        $e->getMessage(),
                        [
                            'Report not found.',
                            'Closed or rejected reports cannot be assigned.',
                            'The selected responder is not active or does not exist.',
                            'This responder is already assigned to the report.'
                        ],
                        true
                    )
                        ? $e->getMessage()
                        : 'Unable to complete the assignment. Please try again.';

                }
            }
        }

        else {

            $errorMessage = 'Invalid administrative operation.';

        }
    }
}

/*
|--------------------------------------------------------------------------
| SUCCESS MESSAGE AFTER REDIRECT
|--------------------------------------------------------------------------
*/

if (isset($_SESSION['admin_flash_success'])) {

    $successMessage = $_SESSION['admin_flash_success'];

    unset($_SESSION['admin_flash_success']);
}

/*
|--------------------------------------------------------------------------
| FETCH REPORT INFORMATION
|--------------------------------------------------------------------------
*/

$reportStmt = $pdo->prepare("
    SELECT
        r.*,
        responder.full_name AS responder_name,
        responder.email AS responder_email

    FROM reports r

    LEFT JOIN users responder
        ON r.assigned_to_user_id = responder.user_id

    WHERE r.report_id = ?

    LIMIT 1
");

$reportStmt->execute([$reportId]);

$report = $reportStmt->fetch();

if (!$report) {
    http_response_code(404);
    exit('The requested report does not exist.');
}

/*
|--------------------------------------------------------------------------
| FETCH EVIDENCE ATTACHMENTS
|--------------------------------------------------------------------------
*/

$evidenceStmt = $pdo->prepare("
    SELECT
        evidence_id,
        original_filename,
        mime_type,
        file_size_bytes,
        uploaded_at

    FROM evidence

    WHERE report_id = ?

    ORDER BY uploaded_at DESC, evidence_id DESC
");

$evidenceStmt->execute([$reportId]);

$evidenceRecords = $evidenceStmt->fetchAll();

/*
|--------------------------------------------------------------------------
| FETCH STATUS AND ADMINISTRATIVE HISTORY
|--------------------------------------------------------------------------
*/

$historyStmt = $pdo->prepare("
    SELECT
        h.history_id,
        h.previous_status,
        h.new_status,
        h.status_note,
        h.changed_at,
        u.full_name AS administrator_name

    FROM report_status_history h

    LEFT JOIN users u
        ON h.changed_by_user_id = u.user_id

    WHERE h.report_id = ?

    ORDER BY h.changed_at DESC, h.history_id DESC
");

$historyStmt->execute([$reportId]);

$historyRecords = $historyStmt->fetchAll();

/*
|--------------------------------------------------------------------------
| FETCH ACTIVE RESPONDERS
|--------------------------------------------------------------------------
*/

$respondersStmt = $pdo->query("
    SELECT user_id, full_name, email

    FROM users

    WHERE role = 'responder'
    AND account_status = 'active'

    ORDER BY full_name ASC
");

$responders = $respondersStmt->fetchAll();

/*
|--------------------------------------------------------------------------
| CALCULATE REPORT AGE
|--------------------------------------------------------------------------
*/

$submittedTimestamp = strtotime($report['created_at']);

$reportAge = $submittedTimestamp !== false
    ? floor((time() - $submittedTimestamp) / 86400)
    : 0;

$reportAge = max(0, $reportAge);

?>

<!DOCTYPE html>
<html lang="en">

<head>

<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>Case Management | CrimeWatch Administration</title>

<style>

* {
    box-sizing: border-box;
    margin: 0;
    padding: 0;
    font-family: Arial, sans-serif;
}

body {
    background: #f3f4f8;
    color: #25243a;
}

/* HEADER */

.topbar {
    background: #211b3a;
    color: white;
    padding: 17px 4%;
    display: flex;
    justify-content: space-between;
    align-items: center;
    flex-wrap: wrap;
    gap: 15px;
}

.brand h1 {
    font-size: 21px;
    letter-spacing: .3px;
}

.brand p {
    color: #c8c0dc;
    font-size: 12px;
    margin-top: 5px;
}

.top-actions {
    display: flex;
    align-items: center;
    gap: 15px;
    font-size: 13px;
}

.top-actions a {
    text-decoration: none;
    color: white;
    padding: 9px 13px;
    background: #59458c;
    border-radius: 5px;
}

/* LAYOUT */

.layout {
    display: flex;
    min-height: calc(100vh - 70px);
}

.sidebar {
    width: 240px;
    flex-shrink: 0;
    background: #292341;
    padding: 28px 16px;
}

.sidebar-heading {
    color: #aaa0c5;
    font-size: 11px;
    letter-spacing: 1px;
    text-transform: uppercase;
    margin: 8px 12px 18px;
}

.sidebar a {
    display: block;
    color: #ddd7eb;
    text-decoration: none;
    padding: 13px 12px;
    margin-bottom: 6px;
    font-size: 13px;
    border-radius: 5px;
}

.sidebar a:hover,
.sidebar a.active {
    background: #59458c;
    color: white;
}

.sidebar-divider {
    border: none;
    border-top: 1px solid #48405f;
    margin: 20px 5px;
}

.main {
    flex: 1;
    min-width: 0;
    padding: 28px;
}

/* PAGE HEADING */

.page-heading {
    display: flex;
    justify-content: space-between;
    align-items: center;
    flex-wrap: wrap;
    gap: 15px;
    margin-bottom: 23px;
}

.page-heading h2 {
    font-size: 24px;
    margin-bottom: 6px;
}

.page-heading p {
    color: #858393;
    font-size: 13px;
}

.back-button {
    background: white;
    color: #49377d;
    border: 1px solid #ded9eb;
    text-decoration: none;
    padding: 10px 14px;
    border-radius: 5px;
    font-size: 12px;
}

/* ALERTS */

.alert {
    padding: 14px 17px;
    border-radius: 6px;
    margin-bottom: 20px;
    font-size: 13px;
}

.alert.success {
    background: #e1f5e8;
    color: #176b37;
}

.alert.error {
    background: #ffe5e5;
    color: #a00000;
}

/* CASE BANNER */

.case-banner {
    background: #30264f;
    color: white;
    padding: 25px;
    border-radius: 9px;
    margin-bottom: 23px;
}

.case-banner-top {
    display: flex;
    justify-content: space-between;
    align-items: flex-start;
    gap: 15px;
    flex-wrap: wrap;
}

.case-label {
    color: #c9c0e1;
    font-size: 11px;
    text-transform: uppercase;
    letter-spacing: 1px;
    margin-bottom: 8px;
}

.case-banner h2 {
    font-size: 25px;
    margin-bottom: 9px;
}

.case-banner p {
    color: #d4cde4;
    font-size: 13px;
}

.case-flags {
    display: flex;
    gap: 9px;
    flex-wrap: wrap;
}

.badge {
    display: inline-block;
    padding: 7px 11px;
    border-radius: 20px;
    font-size: 11px;
    font-weight: bold;
    text-transform: uppercase;
}

.badge.critical {
    background: #ffdddd;
    color: #a00000;
}

.badge.high {
    background: #ffedd8;
    color: #995200;
}

.badge.medium {
    background: #fff5d4;
    color: #806000;
}

.badge.low {
    background: #dff4e5;
    color: #176b37;
}

.badge.status {
    background: #eae5f5;
    color: #49377d;
}

.case-metrics {
    display: grid;
    grid-template-columns: repeat(4, 1fr);
    gap: 15px;
    margin-top: 24px;
    padding-top: 20px;
    border-top: 1px solid #594d76;
}

.metric p {
    color: #c8c0dc;
    font-size: 11px;
    margin-bottom: 7px;
}

.metric strong {
    font-size: 14px;
}

/* CARDS */

.content-grid {
    display: grid;
    grid-template-columns: minmax(0, 1.5fr) minmax(270px, .85fr);
    gap: 22px;
    align-items: start;
}

.card {
    background: white;
    border-radius: 8px;
    padding: 23px;
    margin-bottom: 22px;
    box-shadow: 0 3px 12px rgba(0,0,0,.04);
}

.card-heading {
    border-bottom: 1px solid #eee;
    padding-bottom: 14px;
    margin-bottom: 20px;
}

.card-heading h3 {
    font-size: 16px;
    margin-bottom: 5px;
}

.card-heading p {
    color: #888;
    font-size: 12px;
}

/* INFORMATION */

.info-grid {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 22px;
}

.info-item label {
    display: block;
    color: #92909e;
    font-size: 10px;
    text-transform: uppercase;
    letter-spacing: .6px;
    margin-bottom: 8px;
}

.info-item p {
    font-size: 13px;
    line-height: 1.7;
    overflow-wrap: anywhere;
}

.info-item.full {
    grid-column: 1 / -1;
}

.description {
    background: #f8f7fb;
    padding: 16px;
    border-radius: 6px;
    white-space: pre-wrap;
    line-height: 1.8 !important;
}

/* EVIDENCE ATTACHMENTS */

.evidence-list {
    display: flex;
    flex-direction: column;
    gap: 13px;
}

.evidence-item {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 15px;
    padding: 15px;
    border: 1px solid #eeeaf5;
    border-radius: 7px;
    background: #fcfbfe;
}

.evidence-details {
    min-width: 0;
    flex: 1;
}

.evidence-details strong {
    display: block;
    color: #30264f;
    font-size: 13px;
    margin-bottom: 7px;
    overflow-wrap: anywhere;
}

.evidence-details p {
    color: #888;
    font-size: 11px;
    line-height: 1.7;
}

.evidence-actions {
    display: flex;
    gap: 8px;
    flex-wrap: wrap;
    flex-shrink: 0;
}

.evidence-actions a {
    display: inline-block;
    text-decoration: none;
    padding: 9px 11px;
    border-radius: 5px;
    font-size: 11px;
    font-weight: bold;
}

.evidence-view {
    background: #eae6f3;
    color: #49377d;
}

.evidence-download {
    background: #49377d;
    color: white;
}

.evidence-view:hover {
    background: #ddd6ec;
}

.evidence-download:hover {
    background: #35265f;
}

.evidence-empty {
    background: #f8f7fb;
    padding: 20px;
    border-radius: 6px;
    color: #888;
    font-size: 12px;
    line-height: 1.7;
}

/* ADMIN CONTROLS */

.control-section {
    margin-bottom: 25px;
}

.control-section h4 {
    font-size: 14px;
    margin-bottom: 7px;
}

.control-section > p {
    color: #888;
    font-size: 12px;
    margin-bottom: 15px;
}

.form-group {
    margin-bottom: 15px;
}

.form-group label {
    display: block;
    font-size: 12px;
    font-weight: bold;
    margin-bottom: 8px;
}

.form-group select,
.form-group textarea {
    width: 100%;
    border: 1px solid #ddd;
    padding: 11px;
    border-radius: 5px;
    font-size: 12px;
    background: white;
}

.form-group textarea {
    min-height: 85px;
    resize: vertical;
}

.button {
    display: inline-block;
    background: #49377d;
    border: none;
    color: white;
    text-decoration: none;
    padding: 11px 15px;
    border-radius: 5px;
    font-size: 12px;
    cursor: pointer;
}

.button:hover {
    background: #35265f;
}

.button.secondary {
    background: #eae6f3;
    color: #49377d;
}

.button.secondary:hover {
    background: #ddd6ec;
}

.divider {
    border: none;
    border-top: 1px solid #eee;
    margin: 24px 0;
}

/* ASSIGNMENT */

.assignment-box {
    background: #f8f7fb;
    padding: 15px;
    border-radius: 6px;
    margin-bottom: 18px;
}

.assignment-box p {
    color: #888;
    font-size: 11px;
    margin-bottom: 6px;
}

.assignment-box strong {
    font-size: 13px;
}

/* TIMELINE */

.timeline-item {
    position: relative;
    border-left: 2px solid #ded6ee;
    padding: 0 0 23px 20px;
    margin-left: 6px;
}

.timeline-item:last-child {
    border-left-color: transparent;
    padding-bottom: 0;
}

.timeline-item::before {
    content: "";
    position: absolute;
    width: 10px;
    height: 10px;
    left: -6px;
    top: 2px;
    border-radius: 50%;
    background: #6952a3;
}

.timeline-item h4 {
    font-size: 13px;
    margin-bottom: 7px;
}

.timeline-item p {
    color: #666;
    font-size: 12px;
    line-height: 1.7;
    margin-bottom: 5px;
}

.timeline-item small {
    color: #999;
    font-size: 10px;
}

.empty {
    color: #999;
    font-size: 12px;
    padding: 15px 0;
}

/* FOOTER */

footer {
    text-align: center;
    color: #999;
    font-size: 11px;
    padding: 25px;
}

/* RESPONSIVE */

@media(max-width: 1050px) {

    .content-grid {
        grid-template-columns: 1fr;
    }

}

@media(max-width: 750px) {

    .layout {
        flex-direction: column;
    }

    .sidebar {
        width: 100%;
        display: flex;
        overflow-x: auto;
        padding: 10px;
        gap: 5px;
    }

    .sidebar-heading,
    .sidebar-divider {
        display: none;
    }

    .sidebar a {
        white-space: nowrap;
        margin: 0;
    }

    .main {
        padding: 18px;
    }

    .case-metrics {
        grid-template-columns: repeat(2, 1fr);
    }

}

@media(max-width: 500px) {

    .topbar {
        align-items: flex-start;
        flex-direction: column;
    }

    .info-grid {
        grid-template-columns: 1fr;
    }

    .info-item.full {
        grid-column: auto;
    }

    .case-banner {
        padding: 18px;
    }

    .card {
        padding: 17px;
    }

    .evidence-item {
        align-items: flex-start;
        flex-direction: column;
    }

}

</style>

</head>

<body>

<!-- ADMINISTRATIVE HEADER -->

<header class="topbar">

    <div class="brand">

        <h1>CrimeWatch | Administration</h1>

        <p>Case Management and Operational Oversight</p>

    </div>

    <div class="top-actions">

        <span>
            <?= escape($admin['full_name']) ?>
            &nbsp;|&nbsp; Administrator
        </span>

        <a href="admin-dashboard.php">
            Dashboard
        </a>

        <a href="logout.php">
            Log Out
        </a>

    </div>

</header>

<div class="layout">

    <!-- ADMINISTRATIVE NAVIGATION -->

    <aside class="sidebar">

        <div class="sidebar-heading">
            Administration
        </div>

        <a href="admin-dashboard.php">
            Dashboard Overview
        </a>

        <a href="admin-dashboard.php#reports" class="active">
            Report Management
        </a>

        <a href="admin-dashboard.php#users">
            User Accounts
        </a>

        <a href="admin-dashboard.php#notifications">
            Notifications
        </a>

        <hr class="sidebar-divider">

        <div class="sidebar-heading">
            Current Workspace
        </div>

        <a href="#case-overview">
            Case Overview
        </a>

        <a href="#incident-information">
            Incident Information
        </a>

        <a href="#evidence-attachments">
            Evidence Attachments
        </a>

        <a href="#reporter-information">
            Reporter Information
        </a>

        <a href="#administrative-controls">
            Administrative Controls
        </a>

        <a href="#activity-history">
            Activity History
        </a>

    </aside>

    <!-- MAIN ADMINISTRATIVE WORKSPACE -->

    <main class="main">

        <section class="page-heading">

            <div>

                <h2>Case Management Console</h2>

                <p>
                    Review, supervise and coordinate the handling of reported incidents.
                </p>

            </div>

            <a href="admin-dashboard.php#reports" class="back-button">
                &larr; All Reports
            </a>

        </section>

        <?php if ($successMessage): ?>

            <div class="alert success">
                <?= escape($successMessage) ?>
            </div>

        <?php endif; ?>

        <?php if ($errorMessage): ?>

            <div class="alert error">
                <?= escape($errorMessage) ?>
            </div>

        <?php endif; ?>

        <!-- CASE OVERVIEW -->

        <section class="case-banner" id="case-overview">

            <div class="case-banner-top">

                <div>

                    <div class="case-label">
                        CrimeWatch Case Reference
                    </div>

                    <h2>
                        <?= escape($report['reference_number'] ?: 'Not Available') ?>
                    </h2>

                    <p>
                        <?= escape($report['category']) ?>
                        &nbsp;|&nbsp;
                        Report ID: <?= (int) $report['report_id'] ?>
                    </p>

                </div>

                <div class="case-flags">

                    <span class="badge <?= escape($report['urgency']) ?>">

                        <?= escape(strtoupper($report['urgency'])) ?>
                        PRIORITY

                    </span>

                    <span class="badge status">

                        <?= escape(statusLabel($report['status'])) ?>

                    </span>

                </div>

            </div>

            <div class="case-metrics">

                <div class="metric">

                    <p>Incident Date</p>

                    <strong>
                        <?= escape($report['incident_date']) ?>
                    </strong>

                </div>

                <div class="metric">

                    <p>Submission Date</p>

                    <strong>
                        <?= escape(date('d M Y', strtotime($report['created_at']))) ?>
                    </strong>

                </div>

                <div class="metric">

                    <p>Report Age</p>

                    <strong>
                        <?= (int) $reportAge ?> day(s)
                    </strong>

                </div>

                <div class="metric">

                    <p>Assigned Responder</p>

                    <strong>
                        <?= escape($report['responder_name'] ?: 'Unassigned') ?>
                    </strong>

                </div>

            </div>

        </section>

        <div class="content-grid">

            <!-- LEFT COLUMN -->

            <div>

                <!-- INCIDENT INFORMATION -->

                <section class="card" id="incident-information">

                    <div class="card-heading">

                        <h3>Incident Intelligence</h3>

                        <p>
                            Information submitted through the citizen reporting platform.
                        </p>

                    </div>

                    <div class="info-grid">

                        <div class="info-item">

                            <label>Incident Category</label>

                            <p><?= escape($report['category']) ?></p>

                        </div>

                        <div class="info-item">

                            <label>Urgency Classification</label>

                            <p>
                                <span class="badge <?= escape($report['urgency']) ?>">
                                    <?= escape(ucfirst($report['urgency'])) ?>
                                </span>
                            </p>

                        </div>

                        <div class="info-item">

                            <label>Incident Date</label>

                            <p><?= escape($report['incident_date']) ?></p>

                        </div>

                        <div class="info-item">

                            <label>Incident Time</label>

                            <p><?= escape($report['incident_time'] ?: 'Not provided') ?></p>

                        </div>

                        <div class="info-item full">

                            <label>Incident Description</label>

                            <p class="description">
                                <?= escape($report['description']) ?>
                            </p>

                        </div>

                    </div>

                </section>

                <!-- EVIDENCE ATTACHMENTS -->

                <section class="card" id="evidence-attachments">

                    <div class="card-heading">

                        <h3>Evidence Attachments</h3>

                        <p>
                            Files submitted by the reporter as supporting evidence for this incident.
                        </p>

                    </div>

                    <?php if (!empty($evidenceRecords)): ?>

                        <div class="evidence-list">

                            <?php foreach ($evidenceRecords as $evidence): ?>

                                <div class="evidence-item">

                                    <div class="evidence-details">

                                        <strong>
                                            <?= escape($evidence['original_filename']) ?>
                                        </strong>

                                        <p>
                                            File type:
                                            <?= escape(evidenceFileType($evidence['mime_type'])) ?>
                                        </p>

                                        <p>
                                            File size:
                                            <?= escape(formatFileSize($evidence['file_size_bytes'])) ?>
                                        </p>

                                        <p>
                                            Uploaded:
                                            <?= escape(
                                                date(
                                                    'd M Y, H:i',
                                                    strtotime($evidence['uploaded_at'])
                                                )
                                            ) ?>
                                        </p>

                                    </div>

                                    <div class="evidence-actions">

                                        <a
                                            href="admin-evidence.php?id=<?= (int) $evidence['evidence_id'] ?>&action=view"
                                            class="evidence-view"
                                            target="_blank"
                                            rel="noopener noreferrer"
                                        >
                                            View
                                        </a>

                                        <a
                                            href="admin-evidence.php?id=<?= (int) $evidence['evidence_id'] ?>&action=download"
                                            class="evidence-download"
                                        >
                                            Download
                                        </a>

                                    </div>

                                </div>

                            <?php endforeach; ?>

                        </div>

                    <?php else: ?>

                        <div class="evidence-empty">

                            No evidence attachments have been submitted with this report.

                        </div>

                    <?php endif; ?>

                </section>

                <!-- LOCATION INFORMATION -->

                <section class="card">

                    <div class="card-heading">

                        <h3>Incident Location</h3>

                        <p>
                            Reported geographical information.
                        </p>

                    </div>

                    <div class="info-grid">

                        <div class="info-item full">

                            <label>Reported Location</label>

                            <p>
                                <?= escape($report['location_text'] ?: 'Not provided') ?>
                            </p>

                        </div>

                        <div class="info-item">

                            <label>Latitude</label>

                            <p>
                                <?= escape($report['latitude'] ?? 'Not provided') ?>
                            </p>

                        </div>

                        <div class="info-item">

                            <label>Longitude</label>

                            <p>
                                <?= escape($report['longitude'] ?? 'Not provided') ?>
                            </p>

                        </div>

                    </div>

                    <?php if (
                        $report['latitude'] !== null &&
                        $report['longitude'] !== null
                    ): ?>

                        <p style="margin-top:18px;">

                            <a
                                class="button secondary"
                                target="_blank"
                                rel="noopener noreferrer"
                                href="https://www.google.com/maps?q=<?= rawurlencode($report['latitude'] . ',' . $report['longitude']) ?>"
                            >
                                View Coordinates on Map
                            </a>

                        </p>

                    <?php endif; ?>

                </section>

                <!-- REPORTER INFORMATION -->

                <section class="card" id="reporter-information">

                    <div class="card-heading">

                        <h3>Reporter Information</h3>

                        <p>
                            Submission classification and available contact information.
                        </p>

                    </div>

                    <div class="info-grid">

                        <div class="info-item">

                            <label>Submission Classification</label>

                            <p>

                                <?php if ($report['report_type'] === 'anonymous'): ?>

                                    <span class="badge status">
                                        Anonymous Submission
                                    </span>

                                <?php else: ?>

                                    <span class="badge low">
                                        Identified Submission
                                    </span>

                                <?php endif; ?>

                            </p>

                        </div>

                        <?php if ($report['report_type'] === 'identified'): ?>

                            <div class="info-item">

                                <label>Reporter Name</label>

                                <p>
                                    <?= escape($report['reporter_full_name'] ?: 'Not provided') ?>
                                </p>

                            </div>

                            <div class="info-item">

                                <label>Reporter Email</label>

                                <p>
                                    <?= escape($report['reporter_email'] ?: 'Not provided') ?>
                                </p>

                            </div>

                            <div class="info-item">

                                <label>Reporter Phone</label>

                                <p>
                                    <?= escape($report['reporter_phone'] ?: 'Not provided') ?>
                                </p>

                            </div>

                        <?php else: ?>

                            <div class="info-item full">

                                <label>Identity Protection</label>

                                <p>
                                    This report was submitted anonymously.
                                    No reporter contact details were supplied with the report.
                                </p>

                            </div>

                        <?php endif; ?>

                    </div>

                </section>

                <!-- ADMINISTRATIVE HISTORY -->

                <section class="card" id="activity-history">

                    <div class="card-heading">

                        <h3>Administrative Activity History</h3>

                        <p>
                            Recorded report-status changes and administrative instructions.
                        </p>

                    </div>

                    <?php if (!empty($historyRecords)): ?>

                        <?php foreach ($historyRecords as $history): ?>

                            <div class="timeline-item">

                                <h4>

                                    <?php if ($history['previous_status']): ?>

                                        <?= escape(statusLabel($history['previous_status'])) ?>

                                        &rarr;

                                    <?php endif; ?>

                                    <?= escape(statusLabel($history['new_status'])) ?>

                                </h4>

                                <?php if ($history['status_note']): ?>

                                    <p>
                                        <?= escape($history['status_note']) ?>
                                    </p>

                                <?php endif; ?>

                                <p>

                                    Responsible administrator:

                                    <?= escape(
                                        $history['administrator_name']
                                        ?: 'System / Unavailable'
                                    ) ?>

                                </p>

                                <small>

                                    <?= escape(
                                        date(
                                            'd M Y, H:i:s',
                                            strtotime($history['changed_at'])
                                        )
                                    ) ?>

                                </small>

                            </div>

                        <?php endforeach; ?>

                    <?php else: ?>

                        <p class="empty">
                            No administrative status history has been recorded.
                        </p>

                    <?php endif; ?>

                </section>

            </div>

            <!-- RIGHT COLUMN -->

            <div>

                <!-- CURRENT ASSIGNMENT -->

                <section class="card">

                    <div class="card-heading">

                        <h3>Operational Assignment</h3>

                        <p>
                            Current responsibility for this report.
                        </p>

                    </div>

                    <div class="assignment-box">

                        <p>Assigned Responder</p>

                        <strong>
                            <?= escape($report['responder_name'] ?: 'No responder assigned') ?>
                        </strong>

                    </div>

                    <div class="assignment-box">

                        <p>Responder Email</p>

                        <strong>
                            <?= escape($report['responder_email'] ?: 'Not available') ?>
                        </strong>

                    </div>

                    <div class="assignment-box">

                        <p>Current Status</p>

                        <strong>
                            <?= escape(statusLabel($report['status'])) ?>
                        </strong>

                    </div>

                </section>

                <!-- ADMINISTRATIVE CONTROLS -->

                <section class="card" id="administrative-controls">

                    <div class="card-heading">

                        <h3>Administrative Controls</h3>

                        <p>
                            Authorised case-management operations.
                        </p>

                    </div>

                    <!-- STATUS CONTROL -->

                    <div class="control-section">

                        <h4>Manage Report Status</h4>

                        <p>
                            Update the current processing stage of this report.
                        </p>

                        <form method="POST">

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

                            <div class="form-group">

                                <label for="status">
                                    Select New Status
                                </label>

                                <select name="status" id="status" required>

                                    <?php foreach ($allowedStatuses as $status): ?>

                                        <option
                                            value="<?= escape($status) ?>"
                                            <?= $report['status'] === $status ? 'selected' : '' ?>
                                        >

                                            <?= escape(statusLabel($status)) ?>

                                        </option>

                                    <?php endforeach; ?>

                                </select>

                            </div>

                            <div class="form-group">

                                <label for="status_note">
                                    Administrative Explanation
                                </label>

                                <textarea
                                    name="status_note"
                                    id="status_note"
                                    maxlength="5000"
                                    placeholder="Document the reason for this status update..."
                                ></textarea>

                            </div>

                            <button type="submit" class="button">
                                Apply Status Update
                            </button>

                        </form>

                    </div>

                    <hr class="divider">

                    <!-- RESPONDER ASSIGNMENT -->

                    <div class="control-section">

                        <h4>Responder Assignment</h4>

                        <p>
                            Assign or transfer operational responsibility to an active responder.
                        </p>

                        <?php if (
                            in_array(
                                $report['status'],
                                ['closed', 'rejected'],
                                true
                            )
                        ): ?>

                            <div class="alert error">
                                This report is closed or rejected. Reopen it through an authorised status update before assigning a responder.
                            </div>

                        <?php elseif (empty($responders)): ?>

                            <div class="alert error">
                                No active responder accounts are currently available.
                            </div>

                        <?php else: ?>

                            <form method="POST">

                                <input
                                    type="hidden"
                                    name="csrf_token"
                                    value="<?= escape($csrfToken) ?>"
                                >

                                <input
                                    type="hidden"
                                    name="action"
                                    value="assign_report"
                                >

                                <div class="form-group">

                                    <label for="responder_id">
                                        Select Responder
                                    </label>

                                    <select
                                        name="responder_id"
                                        id="responder_id"
                                        required
                                    >

                                        <option value="">
                                            Choose an active responder
                                        </option>

                                        <?php foreach ($responders as $responder): ?>

                                            <option
                                                value="<?= (int) $responder['user_id'] ?>"
                                                <?= (int) $report['assigned_to_user_id'] === (int) $responder['user_id'] ? 'selected' : '' ?>
                                            >

                                                <?= escape($responder['full_name']) ?>

                                            </option>

                                        <?php endforeach; ?>

                                    </select>

                                </div>

                                <div class="form-group">

                                    <label for="assignment_note">
                                        Assignment Instructions
                                    </label>

                                    <textarea
                                        name="assignment_note"
                                        id="assignment_note"
                                        maxlength="5000"
                                        placeholder="Enter relevant instructions for the responder..."
                                    ></textarea>

                                </div>

                                <button type="submit" class="button">
                                    Assign / Reassign Responder
                                </button>

                            </form>

                        <?php endif; ?>

                    </div>

                </section>

                <!-- ADMINISTRATIVE NOTICE -->

                <section class="card">

                    <div class="card-heading">

                        <h3>Administrative Notice</h3>

                    </div>

                    <p style="font-size:12px; color:#777; line-height:1.8;">

                        CrimeWatch records and manages submitted reports.
                        Administrative status updates and responder assignments
                        represent internal platform actions.

                        They do not independently establish that an external
                        law-enforcement agency has acknowledged, investigated
                        or resolved an incident.

                    </p>

                </section>

            </div>

        </div>

        <footer>

            CrimeWatch Administrative Case Management System
            &copy; <?= date('Y') ?>

        </footer>

    </main>

</div>

</body>

</html>