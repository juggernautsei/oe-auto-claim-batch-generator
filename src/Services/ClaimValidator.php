<?php

declare(strict_types=1);

namespace Juggernaut\Module\ClaimBatcher\Services;

use OpenEMR\Common\Database\QueryUtils;
use OpenEMR\Common\Logging\SystemLogger;

class ClaimValidator
{
    /** @var list<array<string, mixed>> */
    private array $dailyClaims;

    private mixed $payerId = null;

    private mixed $partnerId = null;

    private SystemLogger $logger;

    /** @var list<string> */
    private array $selectedForms = [];

    private bool $hasSelectedForms = false;

    /**
     * @param list<array<string, mixed>> $dailyClaims
     */
    public function __construct(array $dailyClaims)
    {
        $this->dailyClaims = $dailyClaims;
        $this->logger = new SystemLogger();
        $this->loadSelectedForms();
    }

    private static function getPayerId(int|string $pid): ?int
    {
        $sql = 'SELECT ic.id FROM insurance_companies AS ic
                JOIN insurance_data AS isd ON isd.provider = ic.id
                WHERE isd.pid = ? AND isd.type = ? ORDER BY isd.date DESC LIMIT 1';
        $value = QueryUtils::querySingleRow($sql, [$pid, 'primary']);
        if (!is_array($value) || empty($value['id'])) {
            return null;
        }
        return (int) $value['id'];
    }

    /**
     * @return array<string, array{payer: string, partner: mixed, bill: int}>
     */
    public function validateClaims(): array
    {
        $validClaims = [];
        foreach ($this->dailyClaims as $claim) {
            $vC = $this->validateClaimData($claim);
            if (is_array($vC)) {
                $validClaims = array_merge($validClaims, $vC);
            }
        }
        return $validClaims;
    }

    /**
     * @param array<string, mixed> $claim
     * @return array<string, array{payer: string, partner: mixed, bill: int}>|false
     */
    private function validateClaimData(array $claim): array|false
    {
        if (
            empty($claim['code_type'])
            || $claim['code_type'] !== 'CPT4'
            || empty($claim['justify'])
            || !isset($claim['fee'])
            || $claim['fee'] === ''
        ) {
            return false;
        }

        if ($this->hasSelectedForms) {
            if (!$this->hasRequiredFormsCompleted($claim['enc_pid'], $claim['enc_encounter'])) {
                $this->logger->debug(
                    'Claim for encounter ' . $claim['enc_encounter'] . ' missing required forms'
                );
                return false;
            }
        }

        $this->payerId = self::getPayerId($claim['enc_pid']);
        if ($this->payerId === null) {
            $this->logger->error('No primary payer found for pid: ' . $claim['enc_pid']);
            return false;
        }

        $this->partnerId = $this->getX12PartnerId();
        if (!$this->partnerId) {
            $this->logger->error('No partner ID found for payer ID: ' . $this->payerId);
            return false;
        }

        $c = $claim['enc_pid'] . '-' . $claim['enc_encounter'];
        return [
            $c => [
                'payer' => 'p' . $this->payerId,
                'partner' => $this->partnerId,
                'bill' => 0,
            ],
        ];
    }

    private function getX12PartnerId(): mixed
    {
        $query = 'SELECT `x12_default_partner_id` FROM `insurance_companies` WHERE `id` = ?';
        $value = QueryUtils::querySingleRow($query, [$this->payerId]);
        if (!is_array($value) || empty($value['x12_default_partner_id'])) {
            return false;
        }
        return $value['x12_default_partner_id'];
    }

    private function loadSelectedForms(): void
    {
        $formsCollection = new FormsCollection();
        $this->selectedForms = $formsCollection->getSelectedForms();
        $this->hasSelectedForms = $this->selectedForms !== [];

        if ($this->hasSelectedForms) {
            $this->logger->debug('Found ' . count($this->selectedForms) . ' required forms for validation');
        } else {
            $this->logger->debug('No forms selected for validation - all claims will be processed');
        }
    }

    private function hasRequiredFormsCompleted(mixed $pid, mixed $encounter): bool
    {
        if (!$this->hasSelectedForms) {
            return true;
        }

        $sql = 'SELECT form_id, formdir FROM forms WHERE pid = ? AND encounter = ? AND deleted = 0';
        $rows = QueryUtils::fetchRecords($sql, [$pid, $encounter]);

        $completedKeys = [];
        foreach ($rows as $row) {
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

        return true;
    }
}
