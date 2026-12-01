<?php

/**
 * Module configuration: required encounter forms for auto claim batching.
 *
 * package   OpenEMR
 * link      http://www.open-emr.org
 *
 * @author  Sherwin Gaddis <sherwingaddis@gmail.com>
 * @license https://www.gnu.org/licenses/gpl-3.0.html GNU General Public License 3
 */

require_once dirname(__FILE__, 4) . '/globals.php';

use Juggernaut\Module\ClaimBatcher\Services\FormsCollection;
use OpenEMR\Common\Acl\AclMain;
use OpenEMR\Common\Csrf\CsrfUtils;
use OpenEMR\Common\Twig\TwigContainer;
use OpenEMR\Core\Header;
use Juggernaut\Module\ClaimBatcher\Util\OeContext;

if (!AclMain::aclCheckCore('acct', 'rep_a') && !AclMain::aclCheckCore('admin', 'super')) {
    echo (new TwigContainer(null, OeContext::get('kernel')))->getTwig()->render(
        'core/unauthorized.html.twig',
        ['pageTitle' => xl('Auto Claim Batching')]
    );
    exit;
}

$formsList = new FormsCollection();
$hardCoded = $formsList->getForms();
$lbfForms = $formsList->getLbfForms();

// Process form submission
$message = '';
if (!empty($_POST['form']) && is_array($_POST['form'])) {
    if (!CsrfUtils::verifyCsrfToken($_POST["csrf_token"])) {
        $message = '<div class="alert alert-danger">' . xlt('Authentication Error') . '</div>';
    } else {
        $selectedForms = $_POST['form'];
        if ($formsList->saveSelectedForms($selectedForms)) {
            $message = '<div class="alert alert-success">' . xlt('Forms saved successfully') . '</div>';
        } else {
            $message = '<div class="alert alert-danger">' . xlt('Error saving forms') . '</div>';
        }
    }
}

// Get currently selected forms
$selectedForms = $formsList->getSelectedForms();

?>
<!doctype html>
<html>
<head>
    <meta charset="UTF-8">
    <meta name="viewport"
          content="width=device-width, user-scalable=no, initial-scale=1.0, maximum-scale=1.0, minimum-scale=1.0">
    <meta http-equiv="X-UA-Compatible" content="ie=edge">
    <title><?php echo xlt('Auto Claim Batching'); ?></title>
    <?php Header::setupHeader(); ?>
</head>
<body>
<div class="container mx-auto justify-center">
    <!-- Page Heading -->
    <div class="row  mt-5">
        <div class="col-md-12">
            <h1 class="text-center"><?php echo xlt('Auto Claim Batching'); ?></h1>
        </div>
    </div>
    <!-- Page Content -->
    <div class="row mt-5">
        <div class="col-md-12">
            <div class="card">
                <div class="card-header">
                    <?php echo xlt('Auto Claim Batching'); ?>
                </div>
                <div class="card-body">
                    <?php echo $message; ?>
                    <div class="row">
                        <div class="col-md-12">
                            <p><?php echo xlt('This module will generate a batch of claims for all patients that have a claim that is ready to be batched.'); ?></p>
                            <p><?php echo xlt('Below, check which documents must be completed for claims to be batched'); ?></p>
                            <p><?php echo xlt('If no forms are selected, all claims will be processed'); ?></p>
                        </div>
                    </div>
                    <div class="row">
                        <div class="col-md-12">
                            <!-- create a form with checkboxes for the forms to be selected from the list-->
                            <form action="setup.php" method="post">
                                <div class="form-group row">
                                    <input type="hidden" name="csrf_token" value="<?php echo attr(CsrfUtils::collectCsrfToken()); ?>">

                                    <?php foreach ($hardCoded as $key => $value): ?>
                                        <div class="form-check col-md-6">
                                            <input class="form-check-input" type="checkbox" name="form[]" value="<?php echo attr($key); ?>" id="form_<?php echo attr($key); ?>"
                                                <?php echo in_array($key, $selectedForms, true) ? 'checked' : ''; ?>>
                                            <label class="form-check-label" for="form_<?php echo attr($key); ?>">
                                                <?php echo text($value); ?>
                                            </label>
                                        </div>
                                    <?php endforeach; ?>

                                    <?php foreach ($lbfForms as $key => $value): ?>
                                        <div class="form-check col-md-6">
                                            <input class="form-check-input" type="checkbox" name="form[]" value="<?php echo attr($key); ?>" id="form_<?php echo attr($key); ?>"
                                                <?php echo in_array($key, $selectedForms, true) ? 'checked' : ''; ?>>
                                            <label class="form-check-label" for="form_<?php echo attr($key); ?>">
                                                <?php echo text($value); ?>
                                            </label>
                                        </div>
                                    <?php endforeach; ?>

                                </div>
                                <button type="submit" class="btn btn-primary"><?php echo xlt('Save Marked Forms'); ?></button>
                            </form>

                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
</body>
</html>
