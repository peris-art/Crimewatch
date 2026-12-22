<?php
session_start();

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/notifications.php';

/*
|--------------------------------------------------------------------------
| AUTHENTICATION
|--------------------------------------------------------------------------
*/

if (
    !isset($_SESSION['user_id']) ||
    !isset($_SESSION['logged_in']) ||
    $_SESSION['logged_in'] !== true
) {
    header('Location: login.php');
    exit;
}

$userId = (int) $_SESSION['user_id'];

try {

    $userQuery = $pdo->prepare("
        SELECT user_id, full_name, email, phone, role, account_status
        FROM users
        WHERE user_id = ?
        LIMIT 1
    ");

    $userQuery->execute([$userId]);
    $currentUser = $userQuery->fetch();

    if (
        !$currentUser ||
        $currentUser['account_status'] !== 'active' ||
        $currentUser['role'] !== 'citizen'
    ) {
        session_destroy();
        header('Location: login.php');
        exit;
    }

} catch (PDOException $e) {

    error_log($e->getMessage());

    die('Unable to load your account. Please try again later.');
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


function generateCsrfToken()
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }

    return $_SESSION['csrf_token'];
}


function validDate($date)
{
    $parsed = DateTime::createFromFormat('Y-m-d', $date);

    return $parsed && $parsed->format('Y-m-d') === $date;
}


function statusLabel($status)
{
    $labels = [
        'submitted' => 'Submitted',
        'under_review' => 'Under Review',
        'assigned' => 'Assigned',
        'action_taken' => 'Action Taken',
        'resolved' => 'Resolved',
        'closed' => 'Closed',
        'rejected' => 'Rejected'
    ];

    return $labels[$status] ?? 'Unknown';
}


function statusClass($status)
{
    $classes = [
        'submitted' => 'status-submitted',
        'under_review' => 'status-review',
        'assigned' => 'status-assigned',
        'action_taken' => 'status-action',
        'resolved' => 'status-resolved',
        'closed' => 'status-closed',
        'rejected' => 'status-rejected'
    ];

    return $classes[$status] ?? 'status-submitted';
}


/*
|--------------------------------------------------------------------------
| PAGE VARIABLES
|--------------------------------------------------------------------------
*/

$csrfToken = generateCsrfToken();

$errors = [];
$successReference = '';

$trackingResult = null;
$trackingError = '';

$old = [
    'reportType' => 'anonymous',
    'category' => '',
    'incidentDate' => '',
    'incidentTime' => '',
    'urgency' => 'medium',
    'description' => '',
    'location' => '',
    'latitude' => '',
    'longitude' => '',
    'fullName' => '',
    'phone' => '',
    'email' => ''
];

$accuracyConsentChecked = false;
$privacyConsentChecked = false;


/*
|--------------------------------------------------------------------------
| EVIDENCE UPLOAD CONFIGURATION
|--------------------------------------------------------------------------
*/

$maximumEvidenceFiles = 5;
$maximumEvidenceSize = 5 * 1024 * 1024;

$allowedEvidenceMimeTypes = [
    'image/jpeg' => 'jpg',
    'image/png' => 'png',
    'image/webp' => 'webp',
    'application/pdf' => 'pdf'
];

$evidenceDirectory = __DIR__
    . DIRECTORY_SEPARATOR . 'uploads'
    . DIRECTORY_SEPARATOR . 'evidence';

$evidenceRelativeDirectory = 'uploads/evidence';


/*
|--------------------------------------------------------------------------
| FORM PROCESSING
|--------------------------------------------------------------------------
*/

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    if (
        !isset($_POST['csrf_token']) ||
        !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])
    ) {

        $errors[] = 'Your session has expired. Refresh the page and try again.';

    } else {

        $action = $_POST['action'] ?? '';

        /*
        |--------------------------------------------------------------------------
        | TRACK REPORT
        |--------------------------------------------------------------------------
        */

        if ($action === 'track') {

            $reference = strtoupper(
                trim($_POST['reference_number'] ?? '')
            );

            if (!preg_match('/^CW-\d{4}-\d{6}$/', $reference)) {

                $trackingError = 'Enter a valid CrimeWatch reference number.';

            } else {

                try {

                    $trackQuery = $pdo->prepare("
                        SELECT
                            reference_number,
                            category,
                            urgency,
                            location_text,
                            status,
                            created_at,
                            updated_at
                        FROM reports
                        WHERE reference_number = ?
                        AND reporter_user_id = ?
                        LIMIT 1
                    ");

                    $trackQuery->execute([
                        $reference,
                        $userId
                    ]);

                    $trackingResult = $trackQuery->fetch();

                    if (!$trackingResult) {

                        $trackingError = 'No report matching that reference was found in your account.';
                    }

                } catch (PDOException $e) {

                    error_log($e->getMessage());

                    $trackingError = 'Unable to retrieve the report at this time.';
                }
            }


        /*
        |--------------------------------------------------------------------------
        | SUBMIT REPORT
        |--------------------------------------------------------------------------
        */

        } elseif ($action === 'submit') {

            foreach ($old as $key => $value) {
                $old[$key] = trim($_POST[$key] ?? $value);
            }

            $accuracyConsentChecked = isset($_POST['accuracyConsent']);
            $privacyConsentChecked = isset($_POST['privacyConsent']);

            $reportType = $old['reportType'];
            $category = $old['category'];
            $incidentDate = $old['incidentDate'];
            $incidentTime = $old['incidentTime'];
            $urgency = $old['urgency'];
            $description = $old['description'];
            $location = $old['location'];
            $latitude = $old['latitude'];
            $longitude = $old['longitude'];


            /*
            |--------------------------------------------------------------------------
            | ALLOWED VALUES
            |--------------------------------------------------------------------------
            */

            $allowedTypes = [
                'anonymous',
                'identified'
            ];

            $allowedCategories = [
                'Theft',
                'Robbery',
                'Assault',
                'Burglary',
                'Fraud',
                'Domestic Violence',
                'Cybercrime',
                'Vandalism',
                'Drug-related Crime',
                'Sexual Harassment',
                'Other'
            ];

            $allowedUrgencies = [
                'low',
                'medium',
                'high',
                'critical'
            ];


            /*
            |--------------------------------------------------------------------------
            | VALIDATE REPORT INFORMATION
            |--------------------------------------------------------------------------
            */

            if (!in_array($reportType, $allowedTypes, true)) {

                $errors[] = 'Select a valid reporting method.';
            }

            if (!in_array($category, $allowedCategories, true)) {

                $errors[] = 'Select a valid incident category.';
            }

            if (!validDate($incidentDate)) {

                $errors[] = 'Enter a valid incident date.';

            } elseif ($incidentDate > date('Y-m-d')) {

                $errors[] = 'The incident date cannot be in the future.';
            }

            if (
                !preg_match(
                    '/^(?:[01]\d|2[0-3]):[0-5]\d$/',
                    $incidentTime
                )
            ) {

                $errors[] = 'Enter a valid incident time.';
            }

            if (!in_array($urgency, $allowedUrgencies, true)) {

                $errors[] = 'Select a valid urgency level.';
            }

            if (
                mb_strlen($description) < 20 ||
                mb_strlen($description) > 5000
            ) {

                $errors[] = 'Your description must contain between 20 and 5,000 characters.';
            }

            if (
                $location === '' ||
                mb_strlen($location) > 255
            ) {

                $errors[] = 'Enter an incident location of no more than 255 characters.';
            }


            /*
            |--------------------------------------------------------------------------
            | VALIDATE CONSENT
            |--------------------------------------------------------------------------
            */

            if (
                !isset($_POST['privacyConsent']) ||
                $_POST['privacyConsent'] !== '1'
            ) {

                $errors[] = 'You must accept the privacy consent before submitting.';
            }

            if (
                !isset($_POST['accuracyConsent']) ||
                $_POST['accuracyConsent'] !== '1'
            ) {

                $errors[] = 'Please confirm that the information provided is accurate.';
            }


            /*
            |--------------------------------------------------------------------------
            | OPTIONAL GPS VALIDATION
            |--------------------------------------------------------------------------
            */

            $latitudeValue = null;
            $longitudeValue = null;

            if ($latitude !== '' || $longitude !== '') {

                if (
                    !is_numeric($latitude) ||
                    !is_numeric($longitude) ||
                    (float) $latitude < -90 ||
                    (float) $latitude > 90 ||
                    (float) $longitude < -180 ||
                    (float) $longitude > 180
                ) {

                    $errors[] = 'The GPS coordinates are invalid.';

                } else {

                    $latitudeValue = (float) $latitude;
                    $longitudeValue = (float) $longitude;
                }
            }


            /*
            |--------------------------------------------------------------------------
            | IDENTIFIED REPORT DETAILS
            |--------------------------------------------------------------------------
            */

            $reporterName = null;
            $reporterEmail = null;
            $reporterPhone = null;

            if ($reportType === 'identified') {

                $reporterName = trim($_POST['fullName'] ?? '');
                $reporterEmail = strtolower(
                    trim($_POST['email'] ?? '')
                );

                $reporterPhone = trim($_POST['phone'] ?? '');

                if (
                    $reporterName === '' ||
                    mb_strlen($reporterName) > 150
                ) {

                    $errors[] = 'Enter your full name.';
                }

                if (
                    !filter_var(
                        $reporterEmail,
                        FILTER_VALIDATE_EMAIL
                    )
                ) {

                    $errors[] = 'Enter a valid email address.';
                }

                if (
                    !preg_match(
                        '/^\+?[0-9\s()-]{9,20}$/',
                        $reporterPhone
                    )
                ) {

                    $errors[] = 'Enter a valid phone number.';
                }
            }


            /*
            |--------------------------------------------------------------------------
            | VALIDATE EVIDENCE UPLOADS
            |--------------------------------------------------------------------------
            */

            $validatedEvidence = [];

            if (isset($_FILES['evidence'])) {

                $uploadedFiles = $_FILES['evidence'];

                if (
                    !isset(
                        $uploadedFiles['name'],
                        $uploadedFiles['tmp_name'],
                        $uploadedFiles['error'],
                        $uploadedFiles['size']
                    ) ||
                    !is_array($uploadedFiles['name']) ||
                    !is_array($uploadedFiles['tmp_name']) ||
                    !is_array($uploadedFiles['error']) ||
                    !is_array($uploadedFiles['size'])
                ) {

                    $errors[] = 'The evidence upload information is invalid.';

                } else {

                    $fileCount = count($uploadedFiles['name']);

                    $actualFileCount = 0;

                    foreach ($uploadedFiles['error'] as $fileError) {

                        if ($fileError !== UPLOAD_ERR_NO_FILE) {
                            $actualFileCount++;
                        }
                    }

                    if ($actualFileCount > $maximumEvidenceFiles) {

                        $errors[] = 'You can upload a maximum of 5 evidence files.';
                    }

                    if (
                        $actualFileCount > 0 &&
                        !class_exists('finfo')
                    ) {

                        $errors[] = 'The server cannot verify uploaded file types. Please contact the administrator.';
                    }

                    if (empty($errors) && $actualFileCount > 0) {

                        $fileInfo = new finfo(FILEINFO_MIME_TYPE);

                        for ($i = 0; $i < $fileCount; $i++) {

                            $fileError = $uploadedFiles['error'][$i];

                            if ($fileError === UPLOAD_ERR_NO_FILE) {
                                continue;
                            }

                            if ($fileError !== UPLOAD_ERR_OK) {

                                $uploadErrorMessages = [
                                    UPLOAD_ERR_INI_SIZE => 'A file exceeds the server upload size limit.',
                                    UPLOAD_ERR_FORM_SIZE => 'A file exceeds the allowed upload size.',
                                    UPLOAD_ERR_PARTIAL => 'A file was only partially uploaded.',
                                    UPLOAD_ERR_NO_TMP_DIR => 'The server temporary upload directory is missing.',
                                    UPLOAD_ERR_CANT_WRITE => 'The server could not save an uploaded file.',
                                    UPLOAD_ERR_EXTENSION => 'A server extension prevented the upload.'
                                ];

                                $errors[] = $uploadErrorMessages[$fileError]
                                    ?? 'An evidence file could not be uploaded.';

                                continue;
                            }

                            $temporaryPath = $uploadedFiles['tmp_name'][$i];

                            $originalName = basename(
                                str_replace(
                                    '\\',
                                    '/',
                                    $uploadedFiles['name'][$i]
                                )
                            );

                            $fileSize = (int) $uploadedFiles['size'][$i];

                            if (
                                $fileSize <= 0 ||
                                $fileSize > $maximumEvidenceSize
                            ) {

                                $errors[] = escape($originalName)
                                    . ' exceeds the 5 MB file size limit or is empty.';

                                continue;
                            }

                            if (
                                !is_uploaded_file($temporaryPath)
                            ) {

                                $errors[] = 'An uploaded evidence file could not be verified.';

                                continue;
                            }

                            $mimeType = $fileInfo->file($temporaryPath);

                            if (
                                !isset(
                                    $allowedEvidenceMimeTypes[$mimeType]
                                )
                            ) {

                                $errors[] = escape($originalName)
                                    . ' has an unsupported file format.';

                                continue;
                            }

                            $extension = $allowedEvidenceMimeTypes[$mimeType];

                            $originalName = preg_replace(
                                '/[\x00-\x1F\x7F]/',
                                '',
                                $originalName
                            );

                            $originalName = mb_substr(
                                $originalName,
                                0,
                                255
                            );

                            $validatedEvidence[] = [
                                'temporary_path' => $temporaryPath,
                                'original_filename' => $originalName,
                                'mime_type' => $mimeType,
                                'file_size' => $fileSize,
                                'extension' => $extension
                            ];
                        }
                    }
                }
            }


            /*
            |--------------------------------------------------------------------------
            | PREPARE EVIDENCE STORAGE DIRECTORY
            |--------------------------------------------------------------------------
            */

            if (empty($errors) && !empty($validatedEvidence)) {

                if (
                    !is_dir($evidenceDirectory) &&
                    !mkdir($evidenceDirectory, 0750, true)
                ) {

                    $errors[] = 'The evidence storage directory could not be created.';

                } else {

                    /*
                     * Prevent direct browser access to uploaded evidence.
                     * Future downloads will use a controlled PHP endpoint.
                     */

                    $htaccessPath = $evidenceDirectory
                        . DIRECTORY_SEPARATOR . '.htaccess';

                    if (!file_exists($htaccessPath)) {

                        $htaccessContent = "
Options -Indexes

<IfModule mod_authz_core.c>
    Require all denied
</IfModule>

<IfModule !mod_authz_core.c>
    Deny from all
</IfModule>
";

                        $written = file_put_contents(
                            $htaccessPath,
                            $htaccessContent,
                            LOCK_EX
                        );

                        if ($written === false) {

                            $errors[] = 'Evidence storage protection could not be configured. Please contact the administrator.';
                        }
                    }
                }
            }


            /*
            |--------------------------------------------------------------------------
            | SAVE REPORT AND EVIDENCE
            |--------------------------------------------------------------------------
            */

            if (empty($errors)) {

                $movedEvidenceFiles = [];

                try {

                    $pdo->beginTransaction();


                    /*
                    |--------------------------------------------------------------------------
                    | INSERT REPORT
                    |--------------------------------------------------------------------------
                    */

                    $insertQuery = $pdo->prepare("
                        INSERT INTO reports (
                            reporter_user_id,
                            report_type,
                            reporter_full_name,
                            reporter_email,
                            reporter_phone,
                            category,
                            incident_date,
                            incident_time,
                            urgency,
                            description,
                            location_text,
                            latitude,
                            longitude,
                            accuracy_consent,
                            privacy_consent,
                            status,
                            created_at,
                            updated_at
                        ) VALUES (
                            ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?,
                            'submitted', NOW(), NOW()
                        )
                    ");

                    /*
                     * The account ID is retained so the citizen can
                     * privately track the report.
                     *
                     * Anonymous contact details remain NULL.
                     */

                    $insertQuery->execute([
                        $userId,
                        $reportType,
                        $reporterName,
                        $reporterEmail,
                        $reporterPhone,
                        $category,
                        $incidentDate,
                        $incidentTime,
                        $urgency,
                        $description,
                        $location,
                        $latitudeValue,
                        $longitudeValue,
                        1,
                        1
                    ]);

                    $reportId = (int) $pdo->lastInsertId();


                    /*
                    |--------------------------------------------------------------------------
                    | GENERATE REPORT REFERENCE
                    |--------------------------------------------------------------------------
                    */

                    $reference = 'CW-' . date('Y') . '-'
                        . str_pad(
                            $reportId,
                            6,
                            '0',
                            STR_PAD_LEFT
                        );

                    $referenceQuery = $pdo->prepare("
                        UPDATE reports
                        SET reference_number = ?
                        WHERE report_id = ?
                    ");

                    $referenceQuery->execute([
                        $reference,
                        $reportId
                    ]);


                    /*
                    |--------------------------------------------------------------------------
                    | SAVE EVIDENCE FILES
                    |--------------------------------------------------------------------------
                    */

                    if (!empty($validatedEvidence)) {

                        $evidenceInsertQuery = $pdo->prepare("
                            INSERT INTO evidence (
                                report_id,
                                uploaded_by_user_id,
                                original_filename,
                                stored_filename,
                                storage_path,
                                mime_type,
                                file_size_bytes,
                                uploaded_at
                            ) VALUES (
                                ?, ?, ?, ?, ?, ?, ?, NOW()
                            )
                        ");

                        foreach ($validatedEvidence as $evidenceFile) {

                            /*
                             * Generate a unique filename.
                             * Never use the original filename as the
                             * physical storage filename.
                             */

                            $storedFilename = bin2hex(
                                random_bytes(24)
                            ) . '.' . $evidenceFile['extension'];

                            $destinationPath = $evidenceDirectory
                                . DIRECTORY_SEPARATOR
                                . $storedFilename;

                            $relativeStoragePath = $evidenceRelativeDirectory
                                . '/'
                                . $storedFilename;


                            /*
                             * Move the uploaded file into protected storage.
                             */

                            if (
                                !move_uploaded_file(
                                    $evidenceFile['temporary_path'],
                                    $destinationPath
                                )
                            ) {

                                throw new RuntimeException(
                                    'An evidence file could not be moved into storage.'
                                );
                            }

                            /*
                             * Keep track of moved files so they can
                             * be deleted if the database transaction fails.
                             */

                            $movedEvidenceFiles[] = $destinationPath;


                            /*
                             * Save evidence metadata.
                             */

                            $evidenceInsertQuery->execute([

                                $reportId,

                                $userId,

                                $evidenceFile['original_filename'],

                                $storedFilename,

                                $relativeStoragePath,

                                $evidenceFile['mime_type'],

                                $evidenceFile['file_size']

                            ]);
                        }
                    }


                    /*
                    |--------------------------------------------------------------------------
                    | COMMIT REPORT AND EVIDENCE
                    |--------------------------------------------------------------------------
                    */

                    $pdo->commit();


                    /*
                    |--------------------------------------------------------------------------
                    | CREATE ADMIN NOTIFICATIONS
                    |--------------------------------------------------------------------------
                    |
                    | The report and evidence have already been saved.
                    | Notification failure must not undo report submission.
                    |
                    */

                    try {

                        $notificationCount = notifyAdminsOfNewReport(
                            $pdo,
                            $reportId,
                            $reference
                        );

                        if ($notificationCount > 0) {

                            error_log(
                                'CrimeWatch: Created '
                                . $notificationCount
                                . ' administrator notification(s) for report '
                                . $reference
                            );

                        } else {

                            error_log(
                                'CrimeWatch: No administrator notifications created for report '
                                . $reference
                            );
                        }

                    } catch (Throwable $notificationError) {

                        error_log(
                            'CrimeWatch notification error for '
                            . $reference
                            . ': '
                            . $notificationError->getMessage()
                        );
                    }


                    /*
                    |--------------------------------------------------------------------------
                    | DISPLAY SUCCESS
                    |--------------------------------------------------------------------------
                    */

                    $successReference = $reference;

                    $_SESSION['csrf_token'] = bin2hex(
                        random_bytes(32)
                    );

                    $csrfToken = $_SESSION['csrf_token'];

                    foreach ($old as $key => $value) {
                        $old[$key] = '';
                    }

                    $old['reportType'] = 'anonymous';
                    $old['urgency'] = 'medium';

                    $accuracyConsentChecked = false;
                    $privacyConsentChecked = false;


                } catch (Throwable $e) {

                    /*
                     * Roll back the database transaction if possible.
                     */

                    if ($pdo->inTransaction()) {
                        $pdo->rollBack();
                    }


                    /*
                     * Delete any files already moved into storage.
                     */

                    foreach ($movedEvidenceFiles as $filePath) {

                        if (file_exists($filePath)) {
                            @unlink($filePath);
                        }
                    }

                    error_log(
                        'CrimeWatch report submission error: '
                        . $e->getMessage()
                    );

                    $errors[] = 'Your report could not be saved. Please try again later.';
                }
            }

        } else {

            $errors[] = 'Invalid form request.';
        }
    }
}
?>

<!DOCTYPE html>
<html lang="en">

<head>

<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>Report a Crime | CrimeWatch</title>

<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>

<link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&family=Plus+Jakarta+Sans:wght@500;600;700;800&display=swap" rel="stylesheet">

<style>

:root {
    --primary: #6941C6;
    --primary-dark: #5232A3;
    --secondary: #2563EB;
    --navy: #101828;
    --text: #475467;
    --muted: #667085;
    --light: #F8F9FC;
    --lavender: #F3F0FF;
    --white: #FFFFFF;
    --border: #EAECF0;
    --red: #DC2626;
    --green: #16A34A;
    --orange: #D97706;
    --shadow: 0 8px 30px rgba(16,24,40,0.06);
}

* {
    margin: 0;
    padding: 0;
    box-sizing: border-box;
}

body {
    font-family: 'DM Sans', sans-serif;
    background: var(--light);
    color: var(--navy);
    line-height: 1.6;
}

h1, h2, h3, h4 {
    font-family: 'Plus Jakarta Sans', sans-serif;
}

a {
    text-decoration: none;
    color: inherit;
}

/* HEADER */

.header {
    background: white;
    border-bottom: 1px solid var(--border);
    position: sticky;
    top: 0;
    z-index: 100;
}

.nav-container {
    max-width: 1250px;
    margin: auto;
    padding: 17px 25px;
    display: flex;
    align-items: center;
    justify-content: space-between;
}

.logo {
    font-size: 23px;
    font-weight: 800;
    color: var(--primary);
}

.logo span {
    color: var(--navy);
}

.nav-links {
    display: flex;
    gap: 27px;
    align-items: center;
}

.nav-links a {
    font-size: 14px;
    font-weight: 600;
    color: var(--text);
}

.nav-links a:hover,
.nav-links a.active {
    color: var(--primary);
}

.nav-button {
    background: var(--primary);
    color: white !important;
    padding: 10px 18px;
    border-radius: 8px;
}

.menu-toggle {
    display: none;
    border: none;
    background: none;
    font-size: 25px;
    cursor: pointer;
}

/* HERO */

.hero {
    background: linear-gradient(120deg, #5232A3, #6941C6, #2563EB);
    padding: 65px 20px;
    color: white;
    text-align: center;
}

.hero h1 {
    font-size: clamp(30px, 5vw, 43px);
    margin-bottom: 12px;
}

.hero p {
    max-width: 680px;
    margin: auto;
    font-size: 16px;
    color: #F3F0FF;
}

/* MAIN LAYOUT */

.container {
    max-width: 1150px;
    margin: 45px auto;
    padding: 0 22px;
}

.tabs {
    display: flex;
    gap: 10px;
    border-bottom: 1px solid var(--border);
    margin-bottom: 28px;
}

.tab-button {
    border: none;
    background: transparent;
    padding: 15px 22px;
    font-family: inherit;
    font-size: 15px;
    font-weight: 700;
    color: var(--muted);
    cursor: pointer;
    border-bottom: 3px solid transparent;
}

.tab-button.active {
    color: var(--primary);
    border-bottom-color: var(--primary);
}

.tab-content {
    display: none;
}

.tab-content.active {
    display: block;
}

.content-grid {
    display: grid;
    grid-template-columns: 1fr 310px;
    gap: 25px;
    align-items: start;
}

.card {
    background: white;
    border: 1px solid var(--border);
    border-radius: 14px;
    padding: 27px;
    margin-bottom: 22px;
    box-shadow: var(--shadow);
}

.card h2 {
    font-size: 19px;
    margin-bottom: 8px;
}

.card-description {
    color: var(--muted);
    font-size: 14px;
    margin-bottom: 23px;
}

/* FORM */

.form-group {
    margin-bottom: 20px;
}

.form-group label {
    display: block;
    font-size: 14px;
    font-weight: 700;
    margin-bottom: 8px;
}

.required {
    color: var(--red);
}

input,
select,
textarea {
    width: 100%;
    padding: 12px 14px;
    border: 1px solid #D0D5DD;
    border-radius: 8px;
    background: white;
    font-family: inherit;
    font-size: 14px;
    color: var(--navy);
    outline: none;
}

input:focus,
select:focus,
textarea:focus {
    border-color: var(--primary);
    box-shadow: 0 0 0 3px rgba(105,65,198,0.1);
}

textarea {
    resize: vertical;
    min-height: 135px;
}

.form-row {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 18px;
}

.radio-options {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 15px;
}

.radio-card {
    border: 1px solid var(--border);
    border-radius: 10px;
    padding: 17px;
    cursor: pointer;
}

.radio-card:has(input:checked) {
    border-color: var(--primary);
    background: var(--lavender);
}

.radio-card input {
    width: auto;
    margin-right: 7px;
}

.radio-card strong {
    display: block;
    margin-bottom: 5px;
}

.radio-card small {
    color: var(--muted);
}

.help-text {
    display: block;
    color: var(--muted);
    font-size: 12px;
    margin-top: 6px;
}

.checkbox-row {
    display: flex;
    gap: 10px;
    align-items: flex-start;
    margin: 15px 0;
    font-size: 13px;
    color: var(--text);
}

.checkbox-row input {
    width: auto;
    margin-top: 4px;
}

.primary-button {
    display: inline-block;
    width: 100%;
    padding: 15px;
    background: var(--primary);
    color: white;
    border: none;
    border-radius: 9px;
    font-size: 15px;
    font-weight: 700;
    cursor: pointer;
    font-family: inherit;
}

.primary-button:hover {
    background: var(--primary-dark);
}

.secondary-button {
    border: 1px solid var(--primary);
    color: var(--primary);
    background: white;
    padding: 11px 17px;
    border-radius: 8px;
    font-weight: 700;
    cursor: pointer;
    font-family: inherit;
}

.secondary-button:hover {
    background: var(--lavender);
}

/* EVIDENCE UPLOAD */

.evidence-upload {
    border: 1px dashed #B9A7E8;
    background: #FAF8FF;
    border-radius: 10px;
    padding: 20px;
}

.evidence-upload input[type="file"] {
    background: white;
    cursor: pointer;
}

.evidence-note {
    font-size: 13px;
    color: var(--text);
    margin-top: 12px;
    line-height: 1.7;
}

.evidence-preview {
    margin-top: 12px;
    font-size: 13px;
    color: var(--primary-dark);
    font-weight: 600;
}

/* SIDEBAR */

.sidebar-card {
    background: white;
    padding: 22px;
    border-radius: 13px;
    border: 1px solid var(--border);
    margin-bottom: 20px;
}

.sidebar-card h3 {
    font-size: 16px;
    margin-bottom: 12px;
}

.sidebar-card p {
    font-size: 13px;
    color: var(--muted);
    margin-bottom: 12px;
}

.safety-item {
    display: flex;
    gap: 10px;
    margin-bottom: 14px;
    font-size: 13px;
    color: var(--text);
}

.safety-icon {
    color: var(--primary);
    font-weight: 800;
}

/* ALERTS */

.alert {
    padding: 15px 18px;
    border-radius: 9px;
    margin-bottom: 22px;
    font-size: 14px;
}

.alert-error {
    background: #FEF2F2;
    border: 1px solid #FECACA;
    color: #991B1B;
}

.alert-success {
    background: #F0FDF4;
    border: 1px solid #BBF7D0;
    color: #166534;
}

.alert ul {
    margin-left: 20px;
}

.reference-box {
    background: var(--lavender);
    border: 1px dashed var(--primary);
    padding: 18px;
    border-radius: 10px;
    margin-top: 15px;
    text-align: center;
}

.reference-number {
    font-size: 23px;
    font-weight: 800;
    color: var(--primary);
    letter-spacing: 1px;
    margin-top: 5px;
}

/* TRACKING */

.track-card {
    max-width: 750px;
    margin: auto;
}

.track-result {
    margin-top: 25px;
    padding: 22px;
    border: 1px solid var(--border);
    border-radius: 12px;
}

.track-result h3 {
    margin-bottom: 15px;
}

.result-row {
    display: flex;
    justify-content: space-between;
    gap: 15px;
    padding: 11px 0;
    border-bottom: 1px solid var(--border);
    font-size: 14px;
}

.result-row:last-child {
    border-bottom: none;
}

.status-badge {
    display: inline-block;
    padding: 5px 11px;
    border-radius: 20px;
    font-size: 12px;
    font-weight: 700;
}

.status-submitted {
    background: #EFF6FF;
    color: #1D4ED8;
}

.status-review {
    background: #FFF7ED;
    color: #C2410C;
}

.status-assigned {
    background: #F3E8FF;
    color: #7E22CE;
}

.status-action {
    background: #E0F2FE;
    color: #0369A1;
}

.status-resolved {
    background: #DCFCE7;
    color: #166534;
}

.status-closed {
    background: #F2F4F7;
    color: #475467;
}

.status-rejected {
    background: #FEE2E2;
    color: #991B1B;
}

/* FOOTER */

.footer {
    background: #101828;
    color: white;
    padding: 35px 20px;
    text-align: center;
    margin-top: 70px;
}

.footer p {
    color: #D0D5DD;
    font-size: 13px;
    margin-top: 8px;
}

/* RESPONSIVE */

@media(max-width: 850px) {

    .content-grid {
        grid-template-columns: 1fr;
    }

    .nav-links {
        display: none;
        position: absolute;
        top: 65px;
        left: 0;
        right: 0;
        background: white;
        padding: 22px;
        flex-direction: column;
        border-bottom: 1px solid var(--border);
    }

    .nav-links.show {
        display: flex;
    }

    .menu-toggle {
        display: block;
    }
}

@media(max-width: 600px) {

    .form-row,
    .radio-options {
        grid-template-columns: 1fr;
    }

    .card {
        padding: 20px;
    }

    .hero {
        padding: 45px 18px;
    }

    .tabs {
        gap: 0;
    }

    .tab-button {
        padding: 13px 12px;
        font-size: 13px;
    }

    .result-row {
        flex-direction: column;
        gap: 5px;
    }
}

</style>

</head>

<body>


<!-- HEADER -->

<header class="header">

    <div class="nav-container">

        <a href="index.html" class="logo">
            Crime<span>Watch</span>
        </a>

        <button
            class="menu-toggle"
            id="menuToggle"
            aria-label="Toggle navigation"
        >
            &#9776;
        </button>

        <nav class="nav-links" id="navLinks">

            <a href="index.php">Home</a>
            <a href="about.html">About</a>
            <a href="how-it-works.html">How It Works</a>
            <a href="emergency-services.html">Emergency Services</a>
            <a href="contact.html">Contact</a>

            <a href="profile.php">My Profile</a>

            <a href="logout.php" class="nav-button">Logout</a>

        </nav>

    </div>

</header>


<!-- HERO -->

<section class="hero">

    <h1>Speak Up. Report Safely.</h1>

    <p>
        Help make your community safer by reporting incidents.
        Your information can help create awareness and support appropriate action.
    </p>

</section>


<!-- MAIN CONTENT -->

<main class="container">


    <!-- ERROR MESSAGES -->

    <?php if (!empty($errors)): ?>

        <div class="alert alert-error">

            <strong>Please correct the following:</strong>

            <ul>

                <?php foreach ($errors as $error): ?>

                    <li><?= escape($error) ?></li>

                <?php endforeach; ?>

            </ul>

        </div>

    <?php endif; ?>


    <!-- SUCCESS MESSAGE -->

    <?php if ($successReference): ?>

        <div class="alert alert-success">

            <h3>Report Successfully Submitted</h3>

            <p>
                CrimeWatch has received your report.
                Keep the reference number below to track it through your account.
            </p>

            <div class="reference-box">

                <p>Your CrimeWatch reference number</p>

                <div class="reference-number">
                    <?= escape($successReference) ?>
                </div>

            </div>

            <p style="margin-top:12px;font-size:13px;">

                This confirms receipt by CrimeWatch. It does not mean that
                a police or emergency authority has acknowledged or acted on the report.

            </p>

        </div>

    <?php endif; ?>


    <!-- TABS -->

    <div class="tabs">

        <button
            type="button"
            class="tab-button active"
            data-tab="submitTab"
        >
            Submit a Report
        </button>

        <button
            type="button"
            class="tab-button"
            data-tab="trackTab"
        >
            Track a Report
        </button>

    </div>


    <!-- SUBMIT TAB -->

    <section class="tab-content active" id="submitTab">

        <div class="content-grid">

            <div>

                <form
                    method="POST"
                    action="report-crime.php"
                    id="reportForm"
                    enctype="multipart/form-data"
                >

                    <input
                        type="hidden"
                        name="csrf_token"
                        value="<?= escape($csrfToken) ?>"
                    >

                    <input
                        type="hidden"
                        name="action"
                        value="submit"
                    >


                    <!-- REPORTING METHOD -->

                    <div class="card">

                        <h2>How Would You Like to Report?</h2>

                        <p class="card-description">

                            Choose whether to submit your report anonymously
                            or with your contact details.

                        </p>

                        <div class="radio-options">

                            <label class="radio-card">

                                <input
                                    type="radio"
                                    name="reportType"
                                    value="anonymous"
                                    <?= $old['reportType'] === 'anonymous' ? 'checked' : '' ?>
                                >

                                <strong>Anonymous Report</strong>

                                <small>
                                    Your contact details will not be included in the report.
                                </small>

                            </label>


                            <label class="radio-card">

                                <input
                                    type="radio"
                                    name="reportType"
                                    value="identified"
                                    <?= $old['reportType'] === 'identified' ? 'checked' : '' ?>
                                >

                                <strong>Identified Report</strong>

                                <small>
                                    Include your contact information.
                                </small>

                            </label>

                        </div>

                        <p class="help-text">

                            Anonymous reports remain associated with your account
                            for private tracking, but your contact details are
                            not included in the report.

                        </p>

                    </div>


                    <!-- INCIDENT DETAILS -->

                    <div class="card">

                        <h2>Incident Details</h2>

                        <p class="card-description">

                            Provide accurate information about the incident.

                        </p>


                        <div class="form-group">

                            <label>
                                Incident Category <span class="required">*</span>
                            </label>

                            <select name="category" required>

                                <option value="">
                                    Select incident category
                                </option>

                                <?php

                                $categories = [
                                    'Theft',
                                    'Robbery',
                                    'Assault',
                                    'Burglary',
                                    'Fraud',
                                    'Domestic Violence',
                                    'Cybercrime',
                                    'Vandalism',
                                    'Drug-related Crime',
                                    'Sexual Harassment',
                                    'Other'
                                ];

                                ?>

                                <?php foreach ($categories as $categoryOption): ?>

                                    <option
                                        value="<?= escape($categoryOption) ?>"
                                        <?= $old['category'] === $categoryOption ? 'selected' : '' ?>
                                    >

                                        <?= escape($categoryOption) ?>

                                    </option>

                                <?php endforeach; ?>

                            </select>

                        </div>


                        <div class="form-row">

                            <div class="form-group">

                                <label>
                                    Incident Date <span class="required">*</span>
                                </label>

                                <input
                                    type="date"
                                    name="incidentDate"
                                    max="<?= date('Y-m-d') ?>"
                                    value="<?= escape($old['incidentDate']) ?>"
                                    required
                                >

                            </div>


                            <div class="form-group">

                                <label>
                                    Approximate Time <span class="required">*</span>
                                </label>

                                <input
                                    type="time"
                                    name="incidentTime"
                                    value="<?= escape($old['incidentTime']) ?>"
                                    required
                                >

                            </div>

                        </div>


                        <div class="form-group">

                            <label>
                                Urgency Level <span class="required">*</span>
                            </label>

                            <select name="urgency" required>

                                <option
                                    value="low"
                                    <?= $old['urgency'] === 'low' ? 'selected' : '' ?>
                                >
                                    Low
                                </option>

                                <option
                                    value="medium"
                                    <?= $old['urgency'] === 'medium' ? 'selected' : '' ?>
                                >
                                    Medium
                                </option>

                                <option
                                    value="high"
                                    <?= $old['urgency'] === 'high' ? 'selected' : '' ?>
                                >
                                    High
                                </option>

                                <option
                                    value="critical"
                                    <?= $old['urgency'] === 'critical' ? 'selected' : '' ?>
                                >
                                    Critical
                                </option>

                            </select>

                        </div>


                        <div class="form-group">

                            <label>
                                Incident Description <span class="required">*</span>
                            </label>

                            <textarea
                                name="description"
                                minlength="20"
                                maxlength="5000"
                                placeholder="Describe what happened, including relevant details..."
                                required
                            ><?= escape($old['description']) ?></textarea>

                            <span class="help-text">

                                Provide as much relevant detail as possible.
                                Minimum 20 characters.

                            </span>

                        </div>

                    </div>


                    <!-- LOCATION -->

                    <div class="card">

                        <h2>Incident Location</h2>

                        <p class="card-description">

                            Tell us where the incident occurred.

                        </p>


                        <div class="form-group">

                            <label>
                                Location Description <span class="required">*</span>
                            </label>

                            <input
                                type="text"
                                name="location"
                                value="<?= escape($old['location']) ?>"
                                maxlength="255"
                                placeholder="Enter area, street, town or nearby landmark"
                                required
                            >

                        </div>


                        <div class="form-row">

                            <div class="form-group">

                                <label>Latitude (Optional)</label>

                                <input
                                    type="text"
                                    name="latitude"
                                    id="latitude"
                                    value="<?= escape($old['latitude']) ?>"
                                    placeholder="GPS latitude"
                                >

                            </div>


                            <div class="form-group">

                                <label>Longitude (Optional)</label>

                                <input
                                    type="text"
                                    name="longitude"
                                    id="longitude"
                                    value="<?= escape($old['longitude']) ?>"
                                    placeholder="GPS longitude"
                                >

                            </div>

                        </div>


                        <button
                            type="button"
                            class="secondary-button"
                            id="gpsButton"
                        >
                            Use My Current Location
                        </button>

                        <p class="help-text" id="gpsMessage">

                            GPS access is optional and requires your permission.

                        </p>

                    </div>


                    <!-- EVIDENCE -->

                    <div class="card">

                        <h2>Supporting Evidence</h2>

                        <p class="card-description">

                            You may attach photographs or PDF documents
                            that help explain or support your report.

                        </p>

                        <div class="evidence-upload">

                            <div class="form-group">

                                <label for="evidence">

                                    Upload Evidence (Optional)

                                </label>

                                <input
                                    type="file"
                                    name="evidence[]"
                                    id="evidence"
                                    accept=".jpg,.jpeg,.png,.webp,.pdf,image/jpeg,image/png,image/webp,application/pdf"
                                    multiple
                                >

                                <div class="evidence-note">

                                    <strong>Accepted formats:</strong>
                                    JPG, JPEG, PNG, WEBP and PDF.

                                    <br>

                                    <strong>Maximum files:</strong>
                                    5 files.

                                    <br>

                                    <strong>Maximum file size:</strong>
                                    5 MB per file.

                                </div>

                                <div
                                    class="evidence-preview"
                                    id="evidencePreview"
                                ></div>

                            </div>

                        </div>

                        <span class="help-text">

                            Evidence is optional. Do not put yourself in danger
                            to collect photographs or documents. Only upload
                            material relevant to the incident.

                        </span>

                    </div>


                    <!-- IDENTIFIED CONTACT DETAILS -->

                    <div
                        class="card"
                        id="contactDetails"
                        style="display:none;"
                    >

                        <h2>Your Contact Information</h2>

                        <p class="card-description">

                            Provide your details so that you can be contacted
                            about the report.

                        </p>


                        <div class="form-group">

                            <label>Full Name</label>

                            <input
                                type="text"
                                name="fullName"
                                maxlength="150"
                                value="<?= escape($old['fullName'] ?: $currentUser['full_name']) ?>"
                            >

                        </div>


                        <div class="form-row">

                            <div class="form-group">

                                <label>Email Address</label>

                                <input
                                    type="email"
                                    name="email"
                                    value="<?= escape($old['email'] ?: $currentUser['email']) ?>"
                                >

                            </div>


                            <div class="form-group">

                                <label>Phone Number</label>

                                <input
                                    type="tel"
                                    name="phone"
                                    value="<?= escape($old['phone'] ?: $currentUser['phone']) ?>"
                                >

                            </div>

                        </div>

                    </div>


                    <!-- CONSENT -->

                    <div class="card">

                        <h2>Consent and Confirmation</h2>


                        <label class="checkbox-row">

                            <input
                                type="checkbox"
                                name="accuracyConsent"
                                value="1"
                                <?= $accuracyConsentChecked ? 'checked' : '' ?>
                                required
                            >

                            <span>

                                I confirm that the information provided is accurate
                                to the best of my knowledge.

                            </span>

                        </label>


                        <label class="checkbox-row">

                            <input
                                type="checkbox"
                                name="privacyConsent"
                                value="1"
                                <?= $privacyConsentChecked ? 'checked' : '' ?>
                                required
                            >

                            <span>

                                I understand that CrimeWatch will process the
                                information provided to manage this report in
                                accordance with its privacy practices.

                            </span>

                        </label>


                        <button
                            type="submit"
                            class="primary-button"
                        >

                            Submit Crime Report

                        </button>

                    </div>

                </form>

            </div>


            <!-- SIDEBAR -->

            <aside>

                <div class="sidebar-card">

                    <h3>Important Information</h3>

                    <p>

                        Your report helps CrimeWatch record and organize
                        information about incidents in the community.

                    </p>

                    <div class="safety-item">

                        <span class="safety-icon">✓</span>

                        <span>
                            Provide truthful and accurate information.
                        </span>

                    </div>

                    <div class="safety-item">

                        <span class="safety-icon">✓</span>

                        <span>
                            Include a clear incident location.
                        </span>

                    </div>

                    <div class="safety-item">

                        <span class="safety-icon">✓</span>

                        <span>
                            Keep your report reference number.
                        </span>

                    </div>

                    <div class="safety-item">

                        <span class="safety-icon">✓</span>

                        <span>
                            Do not put yourself at risk to collect evidence.
                        </span>

                    </div>

                </div>


                <div class="sidebar-card">

                    <h3>Privacy Matters</h3>

                    <p>

                        Your information should only be provided when necessary.
                        Avoid including passwords, financial account credentials
                        or unrelated personal information.

                    </p>

                </div>


                <div class="sidebar-card">

                    <h3>Immediate Danger?</h3>

                    <p>

                        CrimeWatch is not an emergency dispatch service.
                        If someone is in immediate danger, contact the appropriate
                        emergency services directly.

                    </p>

                    <a
                        href="emergency-services.html"
                        class="secondary-button"
                    >
                        Emergency Information
                    </a>

                </div>

            </aside>

        </div>

    </section>


    <!-- TRACK TAB -->

    <section class="tab-content" id="trackTab">

        <div class="card track-card">

            <h2>Track Your Report</h2>

            <p class="card-description">

                Enter the reference number provided after submitting your report.

            </p>


            <?php if ($trackingError): ?>

                <div class="alert alert-error">

                    <?= escape($trackingError) ?>

                </div>

            <?php endif; ?>


            <form
                method="POST"
                action="report-crime.php"
            >

                <input
                    type="hidden"
                    name="csrf_token"
                    value="<?= escape($csrfToken) ?>"
                >

                <input
                    type="hidden"
                    name="action"
                    value="track"
                >


                <div class="form-group">

                    <label>Report Reference Number</label>

                    <input
                        type="text"
                        name="reference_number"
                        placeholder="Example: CW-2026-000001"
                        pattern="CW-[0-9]{4}-[0-9]{6}"
                        required
                    >

                </div>


                <button
                    type="submit"
                    class="primary-button"
                >

                    Track Report

                </button>

            </form>


            <?php if ($trackingResult): ?>

                <div class="track-result">

                    <h3>Report Information</h3>


                    <div class="result-row">

                        <strong>Reference Number</strong>

                        <span>
                            <?= escape($trackingResult['reference_number']) ?>
                        </span>

                    </div>


                    <div class="result-row">

                        <strong>Category</strong>

                        <span>
                            <?= escape($trackingResult['category']) ?>
                        </span>

                    </div>


                    <div class="result-row">

                        <strong>Urgency</strong>

                        <span>
                            <?= escape(ucfirst($trackingResult['urgency'])) ?>
                        </span>

                    </div>


                    <div class="result-row">

                        <strong>Location</strong>

                        <span>
                            <?= escape($trackingResult['location_text']) ?>
                        </span>

                    </div>


                    <div class="result-row">

                        <strong>Status</strong>

                        <span class="status-badge <?= escape(statusClass($trackingResult['status'])) ?>">

                            <?= escape(statusLabel($trackingResult['status'])) ?>

                        </span>

                    </div>


                    <div class="result-row">

                        <strong>Date Submitted</strong>

                        <span>
                            <?= escape($trackingResult['created_at']) ?>
                        </span>

                    </div>


                    <div class="result-row">

                        <strong>Last Updated</strong>

                        <span>
                            <?= escape($trackingResult['updated_at']) ?>
                        </span>

                    </div>


                    <p
                        class="help-text"
                        style="margin-top:15px;"
                    >

                        This status reflects the current record in CrimeWatch.
                        It does not independently confirm action by an external authority.

                    </p>

                </div>

            <?php endif; ?>

        </div>

    </section>

</main>


<!-- FOOTER -->

<footer class="footer">

    <h3>CrimeWatch</h3>

    <p>
        Building safer communities through responsible reporting.
    </p>

    <p>
        &copy; <?= date('Y') ?> CrimeWatch. All rights reserved.
    </p>

</footer>


<script>

/*
|--------------------------------------------------------------------------
| MOBILE NAVIGATION
|--------------------------------------------------------------------------
*/

const menuToggle = document.getElementById('menuToggle');
const navLinks = document.getElementById('navLinks');

menuToggle.addEventListener('click', function () {

    navLinks.classList.toggle('show');

});


/*
|--------------------------------------------------------------------------
| TAB SWITCHING
|--------------------------------------------------------------------------
*/

const tabButtons = document.querySelectorAll('.tab-button');
const tabContents = document.querySelectorAll('.tab-content');

function showTab(tabId) {

    tabButtons.forEach(button => {

        button.classList.toggle(
            'active',
            button.dataset.tab === tabId
        );

    });

    tabContents.forEach(content => {

        content.classList.toggle(
            'active',
            content.id === tabId
        );

    });

    history.replaceState(null, '', '#' + tabId);
}


tabButtons.forEach(button => {

    button.addEventListener('click', function () {

        showTab(this.dataset.tab);

    });

});


/*
|--------------------------------------------------------------------------
| RESTORE TRACKING TAB AFTER SUBMISSION
|--------------------------------------------------------------------------
*/

<?php if (
    $trackingResult ||
    $trackingError ||
    (
        $_SERVER['REQUEST_METHOD'] === 'POST' &&
        ($_POST['action'] ?? '') === 'track'
    )
): ?>

showTab('trackTab');

<?php endif; ?>


/*
|--------------------------------------------------------------------------
| ANONYMOUS / IDENTIFIED REPORTING
|--------------------------------------------------------------------------
*/

const reportTypeInputs = document.querySelectorAll(
    'input[name="reportType"]'
);

const contactDetails = document.getElementById('contactDetails');

const contactInputs = contactDetails.querySelectorAll('input');

function updateReportType() {

    const selected = document.querySelector(
        'input[name="reportType"]:checked'
    );

    const identified = selected && selected.value === 'identified';

    contactDetails.style.display = identified ? 'block' : 'none';

    contactInputs.forEach(input => {

        input.required = identified;

    });

}

reportTypeInputs.forEach(input => {

    input.addEventListener('change', updateReportType);

});

updateReportType();


/*
|--------------------------------------------------------------------------
| GPS LOCATION
|--------------------------------------------------------------------------
*/

const gpsButton = document.getElementById('gpsButton');

const gpsMessage = document.getElementById('gpsMessage');

gpsButton.addEventListener('click', function () {

    if (!navigator.geolocation) {

        gpsMessage.textContent =
            'Your browser does not support GPS location.';

        return;
    }

    gpsMessage.textContent =
        'Requesting location permission...';

    navigator.geolocation.getCurrentPosition(

        function (position) {

            document.getElementById('latitude').value =
                position.coords.latitude;

            document.getElementById('longitude').value =
                position.coords.longitude;

            gpsMessage.textContent =
                'Location captured successfully. You can remove the coordinates before submitting.';

        },

        function () {

            gpsMessage.textContent =
                'Location permission was not granted or location could not be retrieved.';

        },

        {
            enableHighAccuracy: true,
            timeout: 10000,
            maximumAge: 0
        }

    );

});


/*
|--------------------------------------------------------------------------
| EVIDENCE FILE SELECTION
|--------------------------------------------------------------------------
*/

const evidenceInput = document.getElementById('evidence');

const evidencePreview = document.getElementById('evidencePreview');

const maximumEvidenceFiles = 5;

const maximumEvidenceSize = 5 * 1024 * 1024;

evidenceInput.addEventListener('change', function () {

    evidencePreview.textContent = '';

    const files = Array.from(this.files);

    if (files.length > maximumEvidenceFiles) {

        evidencePreview.textContent =
            'You can select a maximum of 5 files.';

        this.value = '';

        return;
    }

    for (const file of files) {

        if (file.size > maximumEvidenceSize) {

            evidencePreview.textContent =
                file.name + ' exceeds the 5 MB file size limit.';

            this.value = '';

            return;
        }

    }

    if (files.length === 0) {
        return;
    }

    evidencePreview.textContent =
        files.length + ' evidence file(s) selected.';

});


/*
|--------------------------------------------------------------------------
| FORM SUBMISSION PROTECTION
|--------------------------------------------------------------------------
*/

const reportForm = document.getElementById('reportForm');

reportForm.addEventListener('submit', function () {

    const submitButton = reportForm.querySelector(
        'button[type="submit"]'
    );

    submitButton.disabled = true;

    submitButton.textContent = 'Submitting Report...';

});

</script>

</body>
</html>