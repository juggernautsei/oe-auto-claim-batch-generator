<?php

/**
 * Background-service entry: build and submit an X12 claim batch.
 *
 * package   OpenEMR
 * link      http://www.open-emr.org
 * author    Sherwin Gaddis <sherwingaddis@gmail.com>
 * Copyright (c) 2023-2026.
 */

require_once dirname(__FILE__, 5) . '/globals.php';

use Juggernaut\Module\ClaimBatcher\Services\ClaimsBatchQuery;
use Juggernaut\Module\ClaimBatcher\Services\ClaimValidator;
use Juggernaut\Module\ClaimBatcher\Services\NotificationService;
use Juggernaut\Module\ClaimBatcher\Services\ProcessArrayGenerator;
use OpenEMR\Billing\BillingProcessor\BillingProcessor;
use OpenEMR\Common\Logging\SystemLogger;

/**
 * Resolve a writable site temp path for batch processor logs.
 */
function claim_batch_log_file(): string
{
    $logDir = rtrim((string) ($GLOBALS['OE_SITE_DIR'] ?? ''), DIRECTORY_SEPARATOR)
        . DIRECTORY_SEPARATOR . 'documents'
        . DIRECTORY_SEPARATOR . 'temp';

    if ($logDir === DIRECTORY_SEPARATOR . 'documents' . DIRECTORY_SEPARATOR . 'temp') {
        // OE_SITE_DIR missing; fall back to system temp (should not happen in normal OE runs).
        $logDir = sys_get_temp_dir();
    } elseif (!is_dir($logDir)) {
        if (!@mkdir($logDir, 0755, true) && !is_dir($logDir)) {
            $logDir = sys_get_temp_dir();
        }
    }

    return $logDir . DIRECTORY_SEPARATOR . 'billingProcessorClaim.log';
}

function doBatching(): void
{
    $systemLogger = new SystemLogger();
    $startedAt = microtime(true);
    $notifier = new NotificationService();
    $logFile = claim_batch_log_file();
    $notifier->setLogFile($logFile);

    $gatherClaims = new ClaimsBatchQuery();
    $preFetch = $gatherClaims->executeClaimsQuery();
    $totalFound = count($preFetch);

    if ($totalFound === 0) {
        error_log('No claims to batch ' . date('Y-m-d H:i:s'));
        $notifier->setStats([
            'total_claims_found' => 0,
            'total_claims_processed' => 0,
            'total_claims_failed' => 0,
            'processing_time' => round(microtime(true) - $startedAt, 2),
        ])->sendNoClaimsNotification();
        return;
    }

    $validatedClaims = new ClaimValidator($preFetch);
    $readyToBatch = $validatedClaims->validateClaims();
    $totalReady = count($readyToBatch);

    if ($totalReady === 0) {
        error_log('No validated claims to batch ' . date('Y-m-d H:i:s'));
        $notifier->setStats([
            'total_claims_found' => $totalFound,
            'total_claims_processed' => 0,
            'total_claims_failed' => $totalFound,
            'processing_time' => round(microtime(true) - $startedAt, 2),
        ])->sendBatchCompleteNotification([
            'No claims passed validation (CPT4 + justify + fee + X12 partner + required forms if configured).',
        ]);
        return;
    }

    $callProcess = new ProcessArrayGenerator();
    $billingData = $callProcess->generateHeader();
    $billingData['claims'] = $readyToBatch;

    $billingProcessor = new BillingProcessor($billingData);
    $logger = $billingProcessor->execute();

    $processorInfo = [];
    foreach ($logger->bill_info() as $infoLine) {
        $claim = text($infoLine);
        $processorInfo[] = $claim;
        file_put_contents(
            $logFile,
            $claim . ' ' . date('Y-m-d H:i:s') . PHP_EOL,
            FILE_APPEND | LOCK_EX
        );
    }
    $logger->onLogComplete();

    $processingTime = round(microtime(true) - $startedAt, 2);
    $notifier->setStats([
        'total_claims_found' => $totalFound,
        'total_claims_processed' => $totalReady,
        'total_claims_failed' => max(0, $totalFound - $totalReady),
        'processing_time' => $processingTime,
    ])->sendBatchCompleteNotification($processorInfo);

    $systemLogger->debug('Claim batch written to ' . $logFile);
}
