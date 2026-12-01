<?php

declare(strict_types=1);

namespace Juggernaut\Module\ClaimBatcher\Services;

use OpenEMR\Common\Database\QueryUtils;

class FormsCollection
{
    /**
     * @return array<string, string>
     */
    public function getForms(): array
    {
        $forms = QueryUtils::fetchRecords(
            "SELECT directory, name FROM `registry`
                WHERE `directory` NOT IN ('newpatient', 'misc_billing_options', 'procedure_order', 'fee_sheet')"
        );
        $list = [];
        foreach ($forms as $form) {
            if (!empty($form['directory'])) {
                $list[(string) $form['directory']] = (string) $form['name'];
            }
        }
        return $list;
    }

    /**
     * @return array<string, string>
     */
    public function getLbfForms(): array
    {
        $forms = QueryUtils::fetchRecords(
            "SELECT grp_form_id, grp_title FROM `layout_group_properties`
                WHERE `grp_form_id` LIKE 'LBF%'"
        );
        $list = [];
        foreach ($forms as $form) {
            $list[(string) $form['grp_form_id']] = (string) $form['grp_title'];
        }
        return $list;
    }

    /**
     * @param list<string> $formIds
     */
    public function saveSelectedForms(array $formIds): bool
    {
        $this->clearSelectedForms();

        foreach ($formIds as $formId) {
            $formName = $this->getFormName((string) $formId);
            if ($formName !== null) {
                QueryUtils::sqlStatementThrowException(
                    'INSERT INTO `module_auto_claim_batch_selected_forms` (`form_id`, `form_name`) VALUES (?, ?)',
                    [(string) $formId, $formName]
                );
            }
        }
        return true;
    }

    public function clearSelectedForms(): void
    {
        QueryUtils::sqlStatementThrowException('DELETE FROM `module_auto_claim_batch_selected_forms`');
    }

    /**
     * @return list<string>
     */
    public function getSelectedForms(): array
    {
        $rows = QueryUtils::fetchRecords('SELECT `form_id` FROM `module_auto_claim_batch_selected_forms`');
        $selectedForms = [];
        foreach ($rows as $row) {
            $selectedForms[] = (string) $row['form_id'];
        }
        return $selectedForms;
    }

    private function getFormName(string $formId): ?string
    {
        $result = QueryUtils::querySingleRow('SELECT name FROM `registry` WHERE directory = ?', [$formId]);
        if (is_array($result) && !empty($result['name'])) {
            return (string) $result['name'];
        }

        $result = QueryUtils::querySingleRow(
            'SELECT grp_title FROM `layout_group_properties` WHERE grp_form_id = ?',
            [$formId]
        );
        if (is_array($result) && !empty($result['grp_title'])) {
            return (string) $result['grp_title'];
        }

        return null;
    }
}
