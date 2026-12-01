<?php

/**
 * CLI entry for auto claim batching (OpenEMR 8.x session-safe).
 *
 * Usage: php cronJobBatchClaimsCli.php -s <site_id>
 */

declare(strict_types=1);

$ignoreAuth = true;
$sessionAllowWrite = true;

$options = getopt('s:');
if (empty($options['s'])) {
    echo "Error: Site ID is required. Usage: php cronJobBatchClaimsCli.php -s <site_id>\n";
    exit(1);
}

$site = (string) $options['s'];
// Never use a fallback for site_id — multi-site requires explicit site.
$_GET['site'] = $site;

require_once dirname(__FILE__, 5) . '/globals.php';

use Juggernaut\Module\ClaimBatcher\Util\OeContext;

// Service user for automation via session wrapper (OE 8.x)
OeContext::sessionSet([
    'site_id' => $site,
    'authUser' => 'oe-system',
    'authProvider' => 'Default',
    'authUserID' => 1,
]);

require_once __DIR__ . '/initiateClaimBatch.php';

error_log('Starting automatic claim batching for site: ' . $site . ' at ' . date('Y-m-d H:i:s'));

try {
    doBatching();
    error_log('Claim batching completed successfully at ' . date('Y-m-d H:i:s'));
    exit(0);
} catch (Throwable $e) {
    error_log('Claim batching failed: ' . $e->getMessage());
    exit(1);
}
