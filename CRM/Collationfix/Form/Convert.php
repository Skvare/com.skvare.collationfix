<?php

use CRM_Collationfix_ExtensionUtil as E;

/**
 * Confirmation screen. Receives the selected tables from the analysis page,
 * requires the operator to type the name of every database the selection
 * alters, then runs the conversion queue via the web runner (one table per
 * task, with progress bar).
 */
class CRM_Collationfix_Form_Convert extends CRM_Core_Form {

  /**
   * @var array
   */
  protected $_tables = [];

  /**
   * Target collations pinned for this review, see
   * CRM_Collationfix_Analyzer::getTargetCollations().
   *
   * @var array
   */
  protected $_targetCollation;

  public function preProcess() {
    parent::preProcess();
    // Tables arrive via POST from the analysis page on first load; keep them
    // in the controller's qfKey-scoped state so simultaneous browser tabs
    // cannot replace each other's pending selections.
    if (!empty($_POST['tables']) && is_array($_POST['tables']) && empty($_POST['_qf_Convert_submit'])) {
      $tables = array_values(array_unique(array_map('strval', $_POST['tables'])));
      $this->set('tables', $tables);
      // A new selection is reviewed against the current settings.
      $this->set('targetCollation', NULL);
      $this->set('reviewedAnalysis', NULL);
    }
    $this->_tables = $this->get('tables') ?: [];

    // Pin the target collations shown on this screen, so the queued run uses
    // them even if the settings change before the form is submitted.
    $analyzer = new CRM_Collationfix_Analyzer($this->get('targetCollation'));
    $this->_targetCollation = $analyzer->getTargetCollations();
    $this->set('targetCollation', $this->_targetCollation);

    // Only allow tables that actually exist, as a safety measure against
    // tampered input.
    if (!empty($this->_tables)) {
      if (array_diff($this->_tables, array_keys($analyzer->getTables()))) {
        throw new CRM_Core_Exception(E::ts('A selected table is missing or unsupported. Return to the analysis page and review the selection again.'));
      }
      // List the tables in the order the queue converts them.
      $this->_tables = $analyzer->orderForConversion($this->_tables);
    }

    if (empty($this->_tables)) {
      CRM_Core_Session::setStatus(E::ts('No tables selected. Select tables from the analysis page first.'), E::ts('Collation Fix'), 'alert');
      CRM_Utils_System::redirect(CRM_Utils_System::url('civicrm/admin/collationfix', 'reset=1'));
    }
  }

  public function buildQuickForm() {
    CRM_Utils_System::setTitle(E::ts('Confirm Conversion'));

    $analyzer = new CRM_Collationfix_Analyzer($this->_targetCollation);
    $analysis = $this->get('reviewedAnalysis');
    if ($analysis === NULL) {
      if (!empty($_POST['_qf_Convert_submit'])) {
        throw new CRM_Core_Exception(E::ts('The saved review is missing. Return to the analysis page and review the selection again.'));
      }
      $analysis = $analyzer->analyze($this->_tables);
      $this->set('reviewedAnalysis', $analysis);
    }

    $totalBytes = 0;
    $hasLogTables = FALSE;
    $warningCount = 0;
    $indexLimitTables = [];
    // The selected tables of each group, in conversion order.
    $groups = [];
    $sources = $analyzer->getSources();
    foreach ($analysis as $table => $item) {
      if ($item['blocked']) {
        throw new CRM_Core_Exception(E::ts('Conversion of %1 is blocked: %2', [1 => $item['table'], 2 => implode(' ', $item['errors'])]));
      }
      $totalBytes += $item['size_bytes'];
      $hasLogTables = $hasLogTables || $item['is_log'];
      $warningCount += (int) !empty($item['warnings']);
      if ($item['exceeds_index_limit']) {
        $indexLimitTables[] = $table;
      }
      $source = $item['source'] ?? CRM_Collationfix_Analyzer::SOURCE_CIVICRM;
      if (!isset($groups[$source])) {
        $groups[$source] = ($sources[$source] ?? ['label' => $source, 'database' => $item['database']]) + ['tables' => [], 'size_bytes' => 0];
      }
      $groups[$source]['tables'][$table] = $item;
      $groups[$source]['size_bytes'] += $item['size_bytes'];
    }
    foreach ($groups as &$group) {
      $group['size_formatted'] = CRM_Collationfix_Analyzer::formatBytes($group['size_bytes']);
    }
    unset($group);
    $this->assign('warningCount', $warningCount);
    $this->assign('indexLimitTables', $indexLimitTables);

    $this->assign('tables', $analysis);
    $this->assign('groups', $groups);
    $this->assign('tableCount', count($this->_tables));
    $this->assign('totalSize', CRM_Collationfix_Analyzer::formatBytes($totalBytes));
    $this->assign('databaseName', $analyzer->getDatabaseName());
    $this->assign('loggingDatabaseName', $analyzer->getLoggingDatabaseName());
    $this->assign('targetCollation', $analyzer->getTargetCollation());
    $this->assign('hasLogTables', $hasLogTables);
    $this->assign('cms', isset($groups[CRM_Collationfix_Analyzer::SOURCE_CMS]) ? $analyzer->getCms() : NULL);
    $this->assign('cmsMessages', isset($groups[CRM_Collationfix_Analyzer::SOURCE_CMS]) ? $analyzer->getCmsMessages() : NULL);
    $this->assign('unselectedLogTables', $analyzer->findUnselectedLogTables($analysis));
    $confirmFields = $this->getConfirmFields();
    $this->assign('confirmFields', $confirmFields);
    $this->assign('confirmLoggingDatabase', isset($confirmFields['confirm_logging_database']));

    foreach ($confirmFields as $name => $field) {
      $this->add('text', $name, $field['label'], ['class' => 'huge'], TRUE);
    }

    $this->addButtons([
      [
        'type' => 'submit',
        'name' => E::ts('Convert %1 tables now', [1 => count($this->_tables)]),
        'isDefault' => FALSE,
      ],
      [
        'type' => 'cancel',
        'name' => E::ts('Cancel'),
      ],
    ]);
  }

  public function addRules() {
    $this->addFormRule(['CRM_Collationfix_Form_Convert', 'validateConfirmation'], $this);
  }

  /**
   * The databases whose names must be typed to confirm: always the CiviCRM
   * database, plus the separate logging and CMS databases the selection
   * alters.
   *
   * @return array
   *   Field name => ['database' => ..., 'label' => ..., 'description' => ...].
   */
  public function getConfirmFields() {
    $analyzer = new CRM_Collationfix_Analyzer($this->_targetCollation);
    $fields = [
      'confirm_database' => [
        'database' => $analyzer->getDatabaseName(),
        'label' => E::ts('Type the database name to confirm'),
        'description' => '',
      ],
    ];
    $sources = $analyzer->getSources();
    $selected = [];
    foreach ($this->_tables as $table) {
      $selected[$analyzer->getSourceOfKey($table)] = TRUE;
    }
    $candidates = [
      'confirm_logging_database' => [
        CRM_Collationfix_Analyzer::SOURCE_LOGGING,
        E::ts('Type the logging database name to confirm'),
        E::ts('The selection includes log tables in the separate logging database.'),
      ],
      'confirm_cms_database' => [
        CRM_Collationfix_Analyzer::SOURCE_CMS,
        E::ts('Type the %1 database name to confirm', [1 => $sources[CRM_Collationfix_Analyzer::SOURCE_CMS]['label'] ?? 'CMS']),
        E::ts('The selection includes %1 tables in their own database.', [1 => $sources[CRM_Collationfix_Analyzer::SOURCE_CMS]['label'] ?? 'CMS']),
      ],
    ];
    foreach ($candidates as $name => [$source, $label, $description]) {
      $database = $sources[$source]['database'] ?? NULL;
      if (empty($selected[$source]) || empty($sources[$source]['separate'])
        || in_array($database, array_column($fields, 'database'), TRUE)) {
        continue;
      }
      $fields[$name] = ['database' => $database, 'label' => $label, 'description' => $description];
    }
    return $fields;
  }

  /**
   * Whether the selection alters tables in a separate logging database,
   * whose name must then be confirmed too.
   *
   * @return bool
   */
  public function requiresLoggingConfirmation() {
    return isset($this->getConfirmFields()['confirm_logging_database']);
  }

  /**
   * @param array $values
   * @param array $files
   * @param CRM_Collationfix_Form_Convert|null $form
   * @return array|bool
   */
  public static function validateConfirmation($values, $files = [], $form = NULL) {
    $errors = [];
    if ($form) {
      $fields = $form->getConfirmFields();
    }
    else {
      $fields = ['confirm_database' => ['database' => (new CRM_Collationfix_Analyzer())->getDatabaseName()]];
    }
    foreach ($fields as $name => $field) {
      if (trim($values[$name] ?? '') !== $field['database']) {
        $errors[$name] = $name === 'confirm_database'
          ? E::ts('The database name does not match. Conversion not started.')
          : E::ts('The name of the %1 database does not match. Conversion not started.', [1 => $field['database']]);
      }
    }
    return empty($errors) ? TRUE : $errors;
  }

  public function postProcess() {
    $tables = $this->_tables;
    $reviewed = $this->get('reviewedAnalysis');
    if (!is_array($reviewed)) {
      throw new CRM_Core_Exception(E::ts('The saved review is missing. Review the selection again.'));
    }
    $queue = CRM_Collationfix_Converter::buildQueue($tables, $this->_targetCollation, $reviewed);
    $this->set('tables', NULL);
    $this->set('targetCollation', NULL);
    $this->set('reviewedAnalysis', NULL);

    $runner = new CRM_Queue_Runner([
      'title' => E::ts('Converting %1 tables to utf8mb4', [1 => count($tables)]),
      'queue' => $queue,
      'errorMode' => CRM_Queue_Runner::ERROR_CONTINUE,
      'onEndUrl' => CRM_Utils_System::url('civicrm/admin/collationfix/log', 'reset=1'),
    ]);
    $runner->runAllViaWeb();
  }

}
