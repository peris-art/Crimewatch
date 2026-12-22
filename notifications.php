<?php

/**
 * CrimeWatch Notification Functions
 *
 * Creates in-app notifications for administrators
 * when a new crime report is submitted.
 */

function notifyAdminsOfNewReport(
    PDO $pdo,
    int $reportId,
    string $referenceNumber
): int {

    try {

        // Find all active administrators.
        $adminQuery = "
            SELECT user_id
            FROM users
            WHERE role = 'admin'
            AND account_status = 'active'
        ";

        $adminStmt = $pdo->prepare($adminQuery);
        $adminStmt->execute();

        $admins = $adminStmt->fetchAll(PDO::FETCH_COLUMN);

        // Stop if there are no active administrators.
        if (empty($admins)) {
            error_log(
                "CrimeWatch: No active administrators found for report "
                . $referenceNumber
            );

            return 0;
        }

        // Notification information.
        $title = "New Crime Report Submitted";

        $message = "A new crime report has been submitted. "
                 . "Reference Number: "
                 . $referenceNumber
                 . ". Please log in to the administrator dashboard "
                 . "to review the report.";

        // Prepare notification insertion.
        $insertQuery = "
            INSERT INTO notifications (
                recipient_user_id,
                report_id,
                notification_type,
                title,
                message,
                is_read,
                delivery_status
            )
            VALUES (
                :recipient_user_id,
                :report_id,
                'in_app',
                :title,
                :message,
                0,
                'not_applicable'
            )
        ";

        $insertStmt = $pdo->prepare($insertQuery);

        $notificationCount = 0;

        // Create one notification for each administrator.
        foreach ($admins as $adminId) {

            $insertStmt->execute([
                ':recipient_user_id' => $adminId,
                ':report_id' => $reportId,
                ':title' => $title,
                ':message' => $message
            ]);

            $notificationCount++;
        }

        return $notificationCount;

    } catch (PDOException $e) {

        error_log(
            "CrimeWatch Notification Error: "
            . $e->getMessage()
        );

        return 0;
    }
}

?>