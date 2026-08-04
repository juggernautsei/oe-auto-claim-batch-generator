<?php

namespace Juggernaut\Module\ClaimBatcher\Services;

use OpenEMR\Common\Logging\SystemLogger;

class ClaimValidator
{
    private $dailyClaims;
    private $payerId;
    private $partnerId;
    private $logger;
    private array $claim;
    private $selectedForms = [];
    private $hasSelectedForms = false;

    /**
     * @param $dailyClaims
     * We are passing in the entire array of claims for the previous day
     */
    public function __construct($dailyClaims)
    {
        $this->dailyClaims = $dailyClaims;
        $this->logger = new SystemLogger();
        // Load selected forms for validation
        $this->loadSelectedForms();
    }

    private static function getPayerId($payer_id)
    {
        $sql = "SELECT ic.id FROM insurance_companies AS ic JOIN insurance_data AS isd ON isd.provider = ic.id WHERE isd.pid = ?";
        $value = sqlQuery($sql, [$payer_id]);
        return $value['id'];
    }

    /**
     * @return array
     * This method will validate the claims and return an array of claims that are valid
     * Loop over the claims and validate each one
     */
    public function validateClaims(): array
    {
        $validClaims = [];
        foreach ($this->dailyClaims as $claim) {
               $vC = $this->validateClaimData($claim);
               if ($vC) {
                   $validClaims = array_merge($validClaims, $vC);
               }
        }
        return $validClaims;
    }

    private function validateClaimData($claim)
    {
        // This is where we would validate the very basics of the claim
        // TODO: Add more validation logic to correct claims before patching like adding modifiers
        //We need to determine if the array is a CPT or ICD code
        //If this is a CPT code we need to check if the claim has a justification
        if (
            !empty($claim['code_type']) &&
            $claim['code_type'] === 'CPT4' &&
            !empty($claim['justify']) &&
            !empty($claim['fee'])
        ) {
            // If forms are selected, require those forms on the encounter before batching.
            if ($this->hasSelectedForms) {
                if (!$this->hasRequiredFormsCompleted($claim['enc_pid'], $claim['enc_encounter'])) {
                    $this->logger->debug(
                        'Claim for encounter ' . $claim['enc_encounter'] . ' missing required forms'
                    );
                    return false;
                }
            }

            $this->payerId = self::getPayerId($claim['enc_pid']);
            $this->partnerId = $this->getX12PartnerId();
            if (!$this->partnerId) {
                $this->logger->error("No partner ID found for payer ID: " . $this->payerId);
                return false;
            }
            $c = $claim['enc_pid'] . '-' . $claim['enc_encounter'];
            return [ $c => [
                    'payer' => 'p' . $this->payerId,
                    'partner' => $this->partnerId,
                    'bill' => 0
                    ]
                ];

        }
        return false;
    }

    /**
     * We need to get the payer ID for the claim
     *
     *
     */
    private function getX12PartnerId()
    {
        //This is where we would get the partner ID for the claim
        $query = "SELECT `x12_default_partner_id` FROM `insurance_companies` WHERE `id` = ?";
        $value = sqlQuery($query, [$this->payerId]);
        if (empty($value['x12_default_partner_id'])) {
            return false;
        }
        return $value['x12_default_partner_id'];
    }

    /**
     * Load the selected forms from the database
     */
    private function loadSelectedForms(): void
    {
        $formsCollection = new FormsCollection();
        $this->selectedForms = $formsCollection->getSelectedForms();
        $this->hasSelectedForms = !empty($this->selectedForms);

        if ($this->hasSelectedForms) {
            $this->logger->debug("Found " . count($this->selectedForms) . " required forms for validation");
        } else {
            $this->logger->debug("No forms selected for validation - all claims will be processed");
        }
    }

    /**
     * Check if the required forms are completed for this encounter
     *
     * @param int $pid Patient ID
     * @param int $encounter Encounter ID
     * @return bool True if all required forms are completed or no forms are selected
     */
    private function hasRequiredFormsCompleted($pid, $encounter): bool
    {
        // If no forms are selected, return true (no requirements)
        if (!$this->hasSelectedForms) {
            return true;
        }

        // Completed encounter forms: match registry id, formdir, or LBF formdir prefix.
        $sql = "SELECT form_id, formdir FROM forms WHERE pid = ? AND encounter = ? AND deleted = 0";
        $result = sqlStatement($sql, [$pid, $encounter]);

        $completedKeys = [];
        while ($row = sqlFetchArray($result)) {
            if (isset($row['form_id']) && $row['form_id'] !== '' && $row['form_id'] !== null) {
                $completedKeys[] = (string) $row['form_id'];
            }
            if (!empty($row['formdir'])) {
                $completedKeys[] = (string) $row['formdir'];
            }
        }
        $completedKeys = array_unique($completedKeys);

        foreach ($this->selectedForms as $requiredForm) {
            $requiredForm = (string) $requiredForm;
            $found = false;
            foreach ($completedKeys as $completedForm) {
                if (
                    $completedForm === $requiredForm
                    || (
                        str_starts_with($requiredForm, 'LBF')
                        && str_starts_with($completedForm, $requiredForm)
                    )
                ) {
                    $found = true;
                    break;
                }
            }

            if (!$found) {
                return false;
            }
        }

        // All required forms are completed
        return true;
    }

    /**
     * Validate form data
     *
     * @param array $formData Form data to be validated
     * @return bool True if form data is valid, false otherwise
     */
    private function validateFormData(array $formData): bool
    {
        // TO DO: Implement form data validation logic here
        // For now, just return true
        return true;
    }

    /**
     * Validate form fields
     *
     * @param array $formFields Form fields to be validated
     * @return bool True if form fields are valid, false otherwise
     */
    private function validateFormFields(array $formFields): bool
    {
        // TO DO: Implement form field validation logic here
        // For now, just return true
        return true;
    }
}
