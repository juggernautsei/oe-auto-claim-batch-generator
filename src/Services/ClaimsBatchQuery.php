<?php

declare(strict_types=1);

namespace Juggernaut\Module\ClaimBatcher\Services;

use OpenEMR\Common\Database\QueryUtils;

class ClaimsBatchQuery
{
    private string $fromDate;
    private string $toDate;

    public function __construct()
    {
        $lookback = date('Y-m-d', strtotime('-5 day'));
        $this->fromDate = $lookback . ' 00:00:00';
        $this->toDate = date('Y-m-d') . ' 23:59:59';
    }

    private function getClaimsBatchQuery(): string
    {
        return "SELECT distinct form_encounter.date AS enc_date, form_encounter.pid AS enc_pid,
                form_encounter.encounter AS enc_encounter, form_encounter.provider_id AS enc_provider_id,
                billing.* FROM form_encounter
                    LEFT OUTER JOIN billing ON billing.encounter = form_encounter.encounter
                                                   AND billing.pid = form_encounter.pid
                                                   AND billing.code_type LIKE ? AND billing.activity = 1
                    LEFT OUTER JOIN patient_data on patient_data.pid = form_encounter.pid
                    LEFT OUTER JOIN claims on claims.patient_id = form_encounter.pid
                                                  AND claims.encounter_id = form_encounter.encounter
                    LEFT OUTER JOIN insurance_data on insurance_data.pid = form_encounter.pid
                                                          AND insurance_data.type = 'primary'
                          WHERE 1=1
                            AND (form_encounter.date between ? AND ?)
                            AND (billing.billed = '0' or (billing.billed = '1' and billing.bill_process = '3'))
                          ORDER BY form_encounter.provider_id, form_encounter.encounter, form_encounter.pid, billing.code_type, billing.code ASC";
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function executeClaimsQuery(): array
    {
        $params = ['%', $this->fromDate, $this->toDate];
        $records = QueryUtils::fetchRecords($this->getClaimsBatchQuery(), $params);
        return is_array($records) ? $records : [];
    }
}
