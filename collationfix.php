<?php

require_once 'collationfix.civix.php';

use CRM_Collationfix_ExtensionUtil as E;

/**
 * Implements hook_civicrm_config().
 *
 * @link https://docs.civicrm.org/dev/en/latest/hooks/hook_civicrm_config/
 */
function collationfix_civicrm_config(&$config): void {
  _collationfix_civix_civicrm_config($config);
}

/**
 * Implements hook_civicrm_install().
 *
 * @link https://docs.civicrm.org/dev/en/latest/hooks/hook_civicrm_install
 */
function collationfix_civicrm_install(): void {
  _collationfix_civix_civicrm_install();
  $sqlFile = E::path('sql/install.sql');
  if (file_exists($sqlFile)) {
    CRM_Utils_File::sourceSQLFile(CIVICRM_DSN, $sqlFile);
  }
}

/**
 * Implements hook_civicrm_uninstall().
 *
 * @link https://docs.civicrm.org/dev/en/latest/hooks/hook_civicrm_uninstall
 */
function collationfix_civicrm_uninstall(): void {
  $sqlFile = E::path('sql/uninstall.sql');
  if (file_exists($sqlFile)) {
    CRM_Utils_File::sourceSQLFile(CIVICRM_DSN, $sqlFile);
  }
}

/**
 * Implements hook_civicrm_enable().
 *
 * @link https://docs.civicrm.org/dev/en/latest/hooks/hook_civicrm_enable
 */
function collationfix_civicrm_enable(): void {
  _collationfix_civix_civicrm_enable();
}

/**
 * Implements hook_civicrm_pageRun().
 *
 * Older core queue runners parse error responses as JSON unconditionally.
 * Limit our transport-error handling to this extension's configured runner.
 */
function collationfix_civicrm_pageRun(&$page): void {
  if (!$page instanceof CRM_Queue_Page_Runner) {
    return;
  }
  $data = $page->getTemplateVars('queueRunnerData');
  $prefix = CRM_Collationfix_Converter::QUEUE_NAME_PREFIX . '_';
  if (!is_array($data) || strpos((string) ($data['qrid'] ?? ''), $prefix) !== 0) {
    return;
  }
  CRM_Core_Resources::singleton()
    ->addVars('collationfixRunner', [
      'qrid' => $data['qrid'],
      'urls' => [$data['runNextAjax'], $data['skipNextAjax'], $data['onEndAjax']],
      'logUrl' => CRM_Utils_System::url('civicrm/admin/collationfix/log', 'reset=1'),
      'analysisUrl' => CRM_Utils_System::url('civicrm/admin/collationfix', 'reset=1'),
    ])
    ->addScriptFile(E::LONG_NAME, 'js/queue-runner.js');
}

/**
 * Implements hook_civicrm_navigationMenu().
 *
 * Adds "Collation Fix" and its settings page under Administer > System Settings.
 *
 * @link https://docs.civicrm.org/dev/en/latest/hooks/hook_civicrm_navigationMenu
 */
function collationfix_civicrm_navigationMenu(&$menu): void {
  _collationfix_civix_insert_navigation_menu($menu, 'Administer/System Settings', [
    'label' => E::ts('Collation Fix (utf8mb4)'),
    'name' => 'collationfix',
    'url' => 'civicrm/admin/collationfix?reset=1',
    'permission' => 'administer CiviCRM',
    'operator' => 'OR',
    'separator' => 0,
  ]);
  _collationfix_civix_insert_navigation_menu($menu, 'Administer/System Settings', [
    'label' => E::ts('Collation Fix Settings'),
    'name' => 'collationfix_settings',
    'url' => 'civicrm/admin/setting/collationfix?reset=1',
    'permission' => 'administer CiviCRM',
    'operator' => 'OR',
    'separator' => 0,
  ]);
  _collationfix_civix_navigationMenu($menu);
}

/**
 * Implements hook_civicrm_check().
 *
 * Adds a system status warning when CiviCRM tables, or any of their columns,
 * are not yet on utf8mb4, and a notice for CMS tables.
 *
 * @link https://docs.civicrm.org/dev/en/latest/hooks/hook_civicrm_check
 */
function collationfix_civicrm_check(&$messages, $statusNames, $includeDisabled): void {
  if (!$statusNames || in_array('collationfixNonUtf8mb4', $statusNames)) {
    _collationfix_check_civicrm($messages);
  }
  if (!$statusNames || in_array('collationfixCmsNonUtf8mb4', $statusNames)) {
    _collationfix_check_cms($messages);
  }
}

/**
 * Status warning for CiviCRM and log tables still on 3-byte utf8.
 *
 * @param array $messages
 */
function _collationfix_check_civicrm(&$messages): void {
  try {
    $count = CRM_Collationfix_Analyzer::countNonUtf8mb4Tables();
  }
  catch (Exception $e) {
    return;
  }
  if ($count > 0) {
    $url = CRM_Utils_System::url('civicrm/admin/collationfix', 'reset=1');
    $messages[] = new CRM_Utils_Check_Message(
      'collationfixNonUtf8mb4',
      E::ts('%1 database tables still use the 3-byte utf8 character set, as their default or in some of their columns. Emoji and other 4-byte characters cannot be stored in these tables. <a href="%2">Review and convert them with Collation Fix</a>.', [
        1 => $count,
        2 => $url,
      ]),
      E::ts('Tables not on utf8mb4'),
      \Psr\Log\LogLevel::WARNING,
      'fa-database'
    );
  }
}

/**
 * Status notice for CMS tables still on 3-byte utf8. Only a notice, because
 * they belong to the CMS rather than CiviCRM.
 *
 * @param array $messages
 */
function _collationfix_check_cms(&$messages): void {
  try {
    $count = CRM_Collationfix_Analyzer::countCmsLegacyTables();
    $label = (new CRM_Collationfix_Analyzer())->getCms()['label'];
  }
  catch (Exception $e) {
    return;
  }
  if ($count > 0) {
    $messages[] = new CRM_Utils_Check_Message(
      'collationfixCmsNonUtf8mb4',
      E::ts('%1 %2 tables still use the 3-byte utf8 character set, as their default or in some of their columns, so they cannot store emoji and other 4-byte characters. <a href="%3">Review them with Collation Fix</a>.', [
        1 => $count,
        2 => $label,
        3 => CRM_Utils_System::url('civicrm/admin/collationfix', 'reset=1&source=cms'),
      ]),
      E::ts('%1 tables not on utf8mb4', [1 => $label]),
      \Psr\Log\LogLevel::NOTICE,
      'fa-database'
    );
  }
}
