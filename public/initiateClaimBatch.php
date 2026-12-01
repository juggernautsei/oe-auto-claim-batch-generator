<?php

/**
 * Background-service entry: build and submit an X12 claim batch.
 *
 * OpenEMR 8.x compatible (QueryUtils + OEGlobalsBag via OeContext).
 * Entry points still bootstrap via globals.php (required for background services).
 *
 * @package   OpenEMR
 * @author    Sherwin Gaddis <sherwingaddis@gmail.com>
 * @copyright 2023-2026
 */

// Background service bootstrap — $ignoreAuth may already be set by the runner.
if (!defined('OPENEMR_BASE_OPENEMR')) {
    // no-op marker for static analysis
}

require_once dirname(__FILE__, 5) . '/globals.php';

use Juggernaut\Module\ClaimBatcher\Services\ClaimsBatchQuery;
use Juggernaut\Module\ClaimBatcher\Services\ClaimValidator;
use Juggernaut\Module\ClaimBatcher\Services\NotificationService;
use Juggernaut\Module\ClaimBatcher\Services\ProcessArrayGenerator;
use Juggernaut\Module\ClaimBatcher\Util\OeContext;
use OpenEMR\Billing\BillingProcessor\BillingProcessor;
use OpenEMR\Common\Logging\SystemLogger;

/**
 * Resolve a writable site temp path for batch processor logs.
 */
function claim_batch_log_file(): string
{
    $siteDir = OeContext::siteDir();
    if ($siteDir === '') {
        return sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'billingProcessorClaim.log';
    }

    $logDir = $siteDir . DIRECTORY_SEPARATOR . 'documents' . DIRECTORY_SEPARATOR . 'temp';
    if (!is_dir($logDir) && !@mkdir($logDir, 0755, true) && !is_dir($logDir)) {
        return sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'billingProcessorClaim.log';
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
