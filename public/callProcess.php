<?php

/**
 * Authenticated manual trigger for claim batching.
 *
 * Replaces the former debug stub (var_dump/die). Requires accounting report
 * ACL and a CSRF-protected POST to run doBatching().
 *
 * package   OpenEMR
 * link      http://www.open-emr.org
 * author    Sherwin Gaddis <sherwingaddis@gmail.com>
 * Copyright (c) 2023-2026.
 */

require_once dirname(__FILE__, 5) . '/globals.php';

use OpenEMR\Common\Acl\AclMain;
use OpenEMR\Common\Csrf\CsrfUtils;
use OpenEMR\Common\Twig\TwigContainer;
use OpenEMR\Core\Header;
use Juggernaut\Module\ClaimBatcher\Util\OeContext;

if (!AclMain::aclCheckCore('acct', 'rep_a')) {
    echo (new TwigContainer(null, OeContext::get('kernel')))->getTwig()->render(
        'core/unauthorized.html.twig',
        ['pageTitle' => xl('Auto Claim Batch')]
    );
    exit;
}

require_once __DIR__ . '/initiateClaimBatch.php';

$message = '';
$messageClass = 'info';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!CsrfUtils::verifyCsrfToken($_POST['csrf_token'] ?? '')) {
        $message = xl('Authentication Error');
        $messageClass = 'danger';
    } else {
        try {
            doBatching();
            $message = xl('Claim batch process completed. See site documents/temp/billingProcessorClaim.log for processor output.');
            $messageClass = 'success';
        } catch (Throwable $e) {
            error_log('Manual claim batch failed: ' . $e->getMessage());
            $message = xl('Claim batch process failed. Check system logs for details.');
            $messageClass = 'danger';
        }
    }
}

$csrf = CsrfUtils::collectCsrfToken();
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title><?php echo xlt('Auto Claim Batch'); ?></title>
    <?php Header::setupHeader(); ?>
</head>
<body>
<div class="container mt-4">
    <h1><?php echo xlt('Auto Claim Batch'); ?></h1>
    <p><?php echo xlt('Manually run the same batching process used by the background service. Requires accounting report access.'); ?></p>
    <?php if ($message !== '') { ?>
        <div class="alert alert-<?php echo attr($messageClass); ?>"><?php echo text($message); ?></div>
    <?php } ?>
    <form method="post" action="callProcess.php" onsubmit="return top.restoreSession()">
        <input type="hidden" name="csrf_token" value="<?php echo attr($csrf); ?>" />
        <button type="submit" class="btn btn-primary"><?php echo xlt('Run claim batch now'); ?></button>
    </form>
</div>
</body>
</html>
