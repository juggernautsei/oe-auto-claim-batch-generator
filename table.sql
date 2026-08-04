# -- Add tables here that are needed by the module
#IfNotRow background_services name ClaimBatchAutoGenerator
INSERT INTO `background_services` (`name`, `title`, `active`, `running`, `next_run`, `execute_interval`, `function`, `require_once`, `sort_order`) VALUES ('claimsBatching', 'Auto Generate Claim Batches', '0', '0', current_timestamp(), '1440', 'doBatching', '/interface/modules/custom_modules/oe-auto-claim-batch-generator/public/initiateClaimBatch.php', '100');
#EndIf

#IfNotTable module_auto_claim_batch_selected_forms
CREATE TABLE `module_auto_claim_batch_selected_forms` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `form_id` varchar(255) NOT NULL,
  `form_name` varchar(255) NOT NULL,
  `date_added` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `form_id` (`form_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8;
#EndIf
