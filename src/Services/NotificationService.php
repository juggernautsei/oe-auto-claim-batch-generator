<?php

/**
 * Notifications for the claim batcher process.
 *
 * @package   OpenEMR
 * @author    Sherwin Gaddis <sherwingaddis@gmail.com>
 * @license   https://www.gnu.org/licenses/gpl-3.0.html GNU General Public License 3
 */

namespace Juggernaut\Module\ClaimBatcher\Services;

use OpenEMR\Common\Database\QueryUtils;
use OpenEMR\Common\Logging\SystemLogger;
use Juggernaut\Module\ClaimBatcher\Util\OeContext;

/**
 * Class NotificationService
 *
 * Handles notifications for the claim batching process.
 * This class is responsible for sending emails and other notifications
 * about claim batching results, keeping this logic separate from the
 * core batching functionality.
 *
 * @package Juggernaut\Module\ClaimBatcher\Services
 */
class NotificationService
{
    /** @var SystemLogger $logger Logger instance */
    private $logger;

    /** @var array $recipients Email recipients */
    private $recipients = [];

    /** @var string $siteId Current site ID */
    private $siteId;

    /** @var array $stats Batch processing statistics */
    private $stats = [
        'total_claims_found' => 0,
        'total_claims_processed' => 0,
        'total_claims_failed' => 0,
        'processing_time' => 0,
        'batch_date' => '',
        'log_file' => ''
    ];

    /**
     * Constructor
     */
    public function __construct()
    {
        $this->logger = new SystemLogger();
        $this->siteId = OeContext::siteId();
        $this->stats['batch_date'] = date('Y-m-d H:i:s');
        $this->initializeRecipients();
    }

    /**
     * Initialize email recipients list
     *
     * Looks for valid billing recipients in the system
     */
    private function initializeRecipients()
    {
        // Try to get billing admin users from database
        $sql = "SELECT email FROM users WHERE abook_type='bill' AND email != ''";
        $rows = QueryUtils::fetchRecords($sql);
        foreach ($rows as $row) {
            if (!empty($row['email'])) {
                $this->recipients[] = $row['email'];
            }
        }

        // Remove duplicates
        $this->recipients = array_unique($this->recipients);

        if (empty($this->recipients)) {
            $this->logger->debug("NotificationService: No valid recipient email addresses found. Notifications will be logged but not sent.");
        }
    }

    /**
     * Set statistics for the batch processing
     *
     * @param array $stats Batch processing statistics
     */
    public function setStats(array $stats)
    {
        $this->stats = array_merge($this->stats, $stats);
        return $this;
    }

    /**
     * Set log file path
     *
     * @param string $logFile Path to the log file
     */
    public function setLogFile(string $logFile)
    {
        $this->stats['log_file'] = $logFile;
        return $this;
    }

    /**
     * Send notification for no claims found
     */
    public function sendNoClaimsNotification()
    {
        $subject = "Claims Batch Processing - No Claims Found - {$this->siteId}";

        $body = "<html><body>";
        $body .= "<h2>Claims Batch Processing Report</h2>";
        $body .= "<p>No claims were found to process in today's batch run.</p>";
        $body .= "<p><strong>Date:</strong> {$this->stats['batch_date']}</p>";
        $body .= "<p><strong>Site ID:</strong> {$this->siteId}</p>";
        $body .= "<p>This is an automated message from the OpenEMR Auto Claim Batch Generator.</p>";
        $body .= "</body></html>";

        return $this->sendEmail($subject, $body);
    }

    /**
     * Send notification for completed batch processing
     *
     * @param array $processorInfo Array of processing info lines
     */
    public function sendBatchCompleteNotification(array $processorInfo)
    {
        $subject = "Claims Batch Processing Report - {$this->siteId}";

        $body = "<html><body>";
        $body .= "<h2>Claims Batch Processing Report</h2>";
        $body .= "<p><strong>Date:</strong> {$this->stats['batch_date']}</p>";
        $body .= "<p><strong>Site ID:</strong> {$this->siteId}</p>";
        $body .= "<p><strong>Processing Time:</strong> {$this->stats['processing_time']} seconds</p>";
        $body .= "<hr>";
        $body .= "<h3>Summary</h3>";
        $body .= "<ul>";
        $body .= "<li><strong>Total Claims Found:</strong> {$this->stats['total_claims_found']}</li>";
        $body .= "<li><strong>Successfully Processed:</strong> {$this->stats['total_claims_processed']}</li>";
        $body .= "<li><strong>Failed:</strong> {$this->stats['total_claims_failed']}</li>";
        $body .= "</ul>";
        $body .= "<hr>";
        $body .= "<h3>Processing Details</h3>";
        $body .= "<pre style='background-color: #f5f5f5; padding: 10px; border-radius: 5px;'>";

        foreach ($processorInfo as $line) {
            $body .= $line . "<br>";
        }

        $body .= "</pre>";
        $body .= "<p>This is an automated message from the OpenEMR Auto Claim Batch Generator.</p>";
        $body .= "</body></html>";

        $attachments = [];
        if (!empty($this->stats['log_file']) && file_exists($this->stats['log_file'])) {
            $attachments[] = $this->stats['log_file'];
        }

        return $this->sendEmail($subject, $body, true, $attachments);
    }

    /**
     * Send email
     *
     * @param string $subject Email subject
     * @param string $body Email body
     * @param bool $isHTML Whether the email body is HTML
     * @param array $attachments Optional file attachments
     * @return bool True if email was sent successfully to at least one recipient
     */
    private function sendEmail($subject, $body, $isHTML = true, $attachments = [])
    {
        // If no recipients are found, just log the notification but don't fail
        if (empty($this->recipients)) {
            // Log the notification content to the system log
            $this->logger->debug("NotificationService: Email notification content (no recipients):");
            $this->logger->debug("NotificationService: Subject: " . $subject);
            $this->logger->debug("NotificationService: Would have sent notification if recipients were configured");
            
            // Also write to a specific notification log file for future reference
            $siteDir = OeContext::siteDir();
            if ($siteDir !== '') {
                $tmpDir = $siteDir . '/documents/temp';
                if (!is_dir($tmpDir)) {
                    @mkdir($tmpDir, 0755, true);
                }
                $notificationLog = $tmpDir . '/claim_notifications.log';
            } else {
                $notificationLog = sys_get_temp_dir() . '/claim_notifications.log';
            }
            file_put_contents($notificationLog, "\n--- " . date('Y-m-d H:i:s') . " ---\n", FILE_APPEND);
            file_put_contents($notificationLog, "Subject: " . $subject . "\n", FILE_APPEND);
            file_put_contents($notificationLog, "Body: " . strip_tags($body) . "\n", FILE_APPEND);
            
            // Return true so the batching process continues
            return true;
        }

        // Configure email parameters
        $from = (string) OeContext::get('practice_return_email_path', 'noreply@openemr.org');
        $headers = "From: " . $from . "\r\n";
        if ($isHTML) {
            $headers .= "MIME-Version: 1.0\r\n";
            $headers .= "Content-type: text/html; charset=utf-8\r\n";
        }

        // Prepare attachment boundary if needed
        if (!empty($attachments)) {
            $semi_rand = md5(time());
            $mime_boundary = "==Multipart_Boundary_x{$semi_rand}x";
            $headers .= "\nMIME-Version: 1.0\n" .
                        "Content-Type: multipart/mixed;\n" .
                        " boundary=\"{$mime_boundary}\"";

            // Prepare the email body with attachments
            $emailBody = "--{$mime_boundary}\n" .
                        "Content-Type: text/" . ($isHTML ? "html" : "plain") . "; charset=\"utf-8\"\n" .
                        "Content-Transfer-Encoding: 7bit\n\n" .
                        $body . "\n\n";

            // Add each attachment
            foreach ($attachments as $attachment) {
                if (file_exists($attachment)) {
                    $fileContents = file_get_contents($attachment);
                    $fileName = basename($attachment);
                    $emailBody .= "--{$mime_boundary}\n" .
                                "Content-Type: application/octet-stream;\n" .
                                " name=\"{$fileName}\"\n" .
                                "Content-Disposition: attachment;\n" .
                                " filename=\"{$fileName}\"\n" .
                                "Content-Transfer-Encoding: base64\n\n" .
                                chunk_split(base64_encode($fileContents)) . "\n\n";
                }
            }

            $emailBody .= "--{$mime_boundary}--";
            $body = $emailBody;
        }

        $success = false;

        // Send email to all recipients
        foreach ($this->recipients as $recipient) {
            $result = mail($recipient, $subject, $body, $headers);
            if ($result) {
                $this->logger->debug("NotificationService: Email sent to $recipient");
                $success = true;
            } else {
                $this->logger->error("NotificationService: Failed to send email to $recipient");
            }
        }

        return $success;
    }
}
