<?php

use CRM_Collationfix_ExtensionUtil as E;

return [
  'collationfix_target_collation' => [
    'name' => 'collationfix_target_collation',
    'type' => 'String',
    'html_type' => 'select',
    'html_attributes' => ['class' => 'crm-select2'],
    'default' => 'utf8mb4_unicode_ci',
    'is_domain' => 1,
    'is_contact' => 0,
    'title' => E::ts('Target collation: CiviCRM and logging tables'),
    'description' => E::ts('utf8mb4 collation that legacy utf8/utf8mb3 CiviCRM tables and columns are converted to. Log tables always use the same one, because CiviCRM creates each log table as a copy of the table it logs. Columns on a binary (_bin) collation always become utf8mb4_bin. Tables already on a different utf8mb4 collation are also flagged for conversion to this one.'),
    'pseudoconstant' => ['callback' => 'CRM_Collationfix_Analyzer::getTargetCollationOptions'],
    'validate_callback' => 'CRM_Collationfix_Analyzer::validateTargetCollation',
    'settings_pages' => ['collationfix' => ['weight' => 10]],
  ],
  'collationfix_cms_target_collation' => [
    'name' => 'collationfix_cms_target_collation',
    'type' => 'String',
    'html_type' => 'select',
    'html_attributes' => ['class' => 'crm-select2'],
    'default' => 'auto',
    'is_domain' => 1,
    'is_contact' => 0,
    'title' => E::ts('Target collation: CMS tables'),
    'description' => E::ts("utf8mb4 collation that the CMS's own tables (WordPress, Drupal, Backdrop or Joomla) are converted to. By default, the collation the CMS creates its tables with, so tables it and its plugins or modules create later match the converted ones. Choose \"Same as the CiviCRM target collation\" for one collation everywhere, so SQL can compare text columns of CMS and CiviCRM tables; then also configure the CMS to create its tables with it (for WordPress, DB_COLLATE in wp-config.php). Columns on a binary (_bin) collation always become utf8mb4_bin."),
    'pseudoconstant' => ['callback' => 'CRM_Collationfix_Analyzer::getCmsTargetCollationOptions'],
    'validate_callback' => 'CRM_Collationfix_Analyzer::validateCmsTargetCollation',
    'settings_pages' => ['collationfix' => ['weight' => 20]],
  ],
];
