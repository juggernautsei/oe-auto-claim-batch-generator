<?php

namespace Juggernaut\Module\ClaimBatcher\Services;

class ClaimsBatchQuery
{
    private string $fromDate;
    private string $toDate;

    //set the from and to date
    public function __construct()
    {
        $yesterday = date('Y-m-d', strtotime('-5 day'));
        $this->fromDate = $yesterday . ' 00:00:00';
        $this->toDate = date('Y-m-d') .' 23:59:59';
    }

    //return the claims batch query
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

    //return the claims to be batched
    public function executeClaimsQuery(): array
    {
        $query = $this->getClaimsBatchQuery();
        $params = ['%', $this->fromDate, $this->toDate];
        $claimsToBeBatched = [];
        $results = sqlStatement($query, $params);
        while ($row = sqlFetchArray($results)) {
            $claimsToBeBatched[] = $row;
        }
        return $claimsToBeBatched;
    }
}
