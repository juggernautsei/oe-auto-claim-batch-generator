<?php

namespace Juggernaut\Module\ClaimBatcher\Services;

class FormsCollection
{
    public function __construct()
    {
    }

    public function getForms(): array
    {
        // Key by directory so ClaimValidator can match forms.formdir.
        $forms = sqlStatement(
            "SELECT directory, name FROM `registry`
                WHERE `directory` NOT IN ('newpatient', 'misc_billing_options', 'procedure_order', 'fee_sheet')"
        );
        $list = [];
        while ($form = sqlFetchArray($forms)) {
            if (!empty($form['directory'])) {
                $list[$form['directory']] = $form['name'];
            }
        }
        return $list;
    }

    public function getLbfForms(): array
    {
        $forms = sqlStatement(
            "SELECT grp_form_id, grp_title FROM `layout_group_properties`
                WHERE `grp_form_id` LIKE 'LBF%'"
        );
        $list = [];
        while ($form = sqlFetchArray($forms)) {
            $list[$form['grp_form_id']] = $form['grp_title'];
        }
        return $list;
    }

    public function saveSelectedForms(array $formIds): bool
    {
        // Clear existing selections first
        $this->clearSelectedForms();
        
        // Insert new selections
        foreach ($formIds as $formId) {
            // Get form name
            $formName = $this->getFormName($formId);
            if ($formName) {
                $sql = "INSERT INTO `module_auto_claim_batch_selected_forms` (`form_id`, `form_name`) VALUES (?, ?)";
                sqlStatement($sql, [$formId, $formName]);
            }
        }
        return true;
    }
    
    public function clearSelectedForms(): void
    {
        $sql = "DELETE FROM `module_auto_claim_batch_selected_forms`";
        sqlStatement($sql);
    }
    
    public function getSelectedForms(): array
    {
        $sql = "SELECT `form_id` FROM `module_auto_claim_batch_selected_forms`";
        $result = sqlStatement($sql);
        $selectedForms = [];
        while ($row = sqlFetchArray($result)) {
            $selectedForms[] = $row['form_id'];
        }
        return $selectedForms;
    }
    
    private function getFormName($formId): ?string
    {
        // Standard forms are stored by registry directory (matches forms.formdir).
        $sql = "SELECT name FROM `registry` WHERE directory = ?";
        $result = sqlQuery($sql, [$formId]);
        if (!empty($result['name'])) {
            return $result['name'];
        }

        // LBF forms are stored by grp_form_id (e.g. LBFxxx).
        $sql = "SELECT grp_title FROM `layout_group_properties` WHERE grp_form_id = ?";
        $result = sqlQuery($sql, [$formId]);
        if (!empty($result['grp_title'])) {
            return $result['grp_title'];
        }

        return null;
    }
}
