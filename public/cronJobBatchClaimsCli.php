<?php

$ignoreAuth = true;
$sessionAllowWrite = true;

// Process command line arguments
$options = getopt("s:");
if (empty($options['s'])) {
    echo "Error: Site ID is required. Usage: php cronJobBatchClaimsCli.php -s <site_id>\n";
    exit(1);
}

// Set the site ID for OpenEMR
$site = $options['s'];
$_GET['site'] = $site;
$GLOBALS['site_id'] = $site;

// Now include OpenEMR globals
require_once dirname(__FILE__, 5) . '/globals.php';

// Set up service user for automation
$_SESSION['authUser'] = 'oe-system';
$_SESSION['authProvider'] = 0;
$_SESSION['authId'] = 4;

// Include the file that contains the doBatching function
require_once __DIR__ . '/initiateClaimBatch.php';

// Log execution start
error_log("Starting automatic claim batching for site: " . $site . " at " . date('Y-m-d H:i:s'));

try {
    // Execute the batching process
    doBatching();
    error_log("Claim batching completed successfully at " . date('Y-m-d H:i:s'));
    exit(0);
} catch (Exception $e) {
    error_log("Claim batching failed: " . $e->getMessage());
    exit(1);
}
