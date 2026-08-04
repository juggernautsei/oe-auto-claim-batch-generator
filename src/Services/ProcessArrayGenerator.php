<?php

namespace Juggernaut\Module\ClaimBatcher\Services;

use OpenEMR\Common\Csrf\CsrfUtils;

/**
 * The purpose of this class is to generate the array that will be passed to the BillingProcessor
 * to generate a claim batch.
 */
class ProcessArrayGenerator
{

    /**
     * @return array
     */
    public function generateHeader(): array
    {
        return [
            'btn-continue' => 1,
            'bn_x12' => true,
            'left_margin' => 24,
            'top_margin' => 20,
            'csrf_token_form' => CsrfUtils::collectCsrfToken(),
            'mode' => 'bill',
            'authorized' => '',
            'unbilled' => 'on',
            'code_type' => '%',
            'to_date' => '',
            'from_date' => date('Y-m-d'),
        ];
    }
}
