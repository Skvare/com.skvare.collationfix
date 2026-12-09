<?php

use CRM_Collationfix_ExtensionUtil as E;

/**
 * Analysis page: one tab per table group (CiviCRM, CiviCRM logging, the
 * CMS), each with information about its database and its tables' collation
 * status, per-column diffs, generated ALTER statements and warnings. All
 * tabs are one form, so a table and its log table can be converted in the
 * same run.
 */
class CRM_Collationfix_Page_Analysis extends CRM_Core_Page {

  /**
   * Server variables about a single database, shown on each group's tab
   * from that database's own defaults instead.
   */
  const DATABASE_VARIABLES = ['character_set_database', 'collation_database'];

  public function run() {
    CRM_Utils_System::setTitle(E::ts('Collation Fix - utf8mb4 Conversion'));

    $analyzer = new CRM_Collationfix_Analyzer();
    $analysis = $analyzer->analyze();
    $sources = $analyzer->getSources();
    $uncovered = $analyzer->getUncoveredTables();
    $cmsMessages = $analyzer->getCmsMessages();

    $totalNeedsChange = 0;
    foreach ($sources as $name => &$source) {
      $source['tables'] = array_filter($analysis, function ($item) use ($name) {
        return $item['source'] === $name;
      });
      $source['stats'] = $analyzer->getSourceStats($name, $source['tables']);
      $source['defaults'] = $analyzer->getDatabaseDefaults($source['database']);
      $source['uncovered'] = array_filter($uncovered, function ($info) use ($name) {
        return ($info['source'] ?? '') === $name;
      });
      $source['unassigned'] = [];
      $source['errors'] = [];
      $source['warnings'] = [];
      $source['notices'] = [];
      // CMS tables belong to the CMS, so they are only converted when
      // selected on purpose.
      $source['checked'] = $name !== CRM_Collationfix_Analyzer::SOURCE_CMS;
      $totalNeedsChange += $source['stats']['needs_change'];
    }
    unset($source);

    $sources[CRM_Collationfix_Analyzer::SOURCE_LOGGING]['errors'] = $analyzer->getLoggingErrors();
    if (isset($sources[CRM_Collationfix_Analyzer::SOURCE_CMS])) {
      $sources[CRM_Collationfix_Analyzer::SOURCE_CMS]['errors'] = $analyzer->getCmsErrors();
      $sources[CRM_Collationfix_Analyzer::SOURCE_CMS]['warnings'] = $cmsMessages['warnings'];
      $sources[CRM_Collationfix_Analyzer::SOURCE_CMS]['notices'] = $cmsMessages['notices'];
    }
    // Tables in no group are listed on the tab of their database, CiviCRM's
    // first.
    foreach ($analyzer->getUnassignedTables() as $key => $info) {
      foreach ($sources as $name => $source) {
        if ($source['available'] && $source['database'] === $info['database']) {
          $sources[$name]['unassigned'][$key] = $info;
          break;
        }
      }
    }

    $active = CRM_Utils_Request::retrieveValue('source', 'String');
    if (!isset($sources[$active])) {
      $active = CRM_Collationfix_Analyzer::SOURCE_CIVICRM;
    }

    $this->assign('sources', $sources);
    $this->assign('activeSource', $active);
    $this->assign('cms', $analyzer->getCms());
    $this->assign('databaseName', $analyzer->getDatabaseName());
    $this->assign('serverVersion', $analyzer->getServerVersion());
    $this->assign('isMariaDb', $analyzer->isMariaDb());
    $this->assign('serverDetails', array_diff_key($analyzer->getServerDetails(), array_flip(self::DATABASE_VARIABLES)));
    $this->assign('loggingEnabled', $analyzer->isLoggingEnabled());
    $this->assign('targetCollation', $analyzer->getTargetCollation());
    $this->assign('settingsUrl', CRM_Utils_System::url('civicrm/admin/setting/collationfix', 'reset=1'));
    $this->assign('totalNeedsChange', $totalNeedsChange);
    $this->assign('convertUrl', CRM_Utils_System::url('civicrm/admin/collationfix/convert', 'reset=1'));
    // The analysis table posts directly to the Convert QuickForm page. A POST
    // request is always required to carry a valid qfKey (see
    // CRM_Core_Controller::key()), so generate one here for the form's
    // name/session rather than relying on an initial GET to mint it.
    $this->assign('convertQfKey', CRM_Core_Key::get('CRM_Collationfix_Form_Convert', TRUE));
    $this->assign('downloadUrl', CRM_Utils_System::url('civicrm/admin/collationfix/download', 'reset=1'));
    $this->assign('logUrl', CRM_Utils_System::url('civicrm/admin/collationfix/log', 'reset=1'));

    parent::run();
  }

}
