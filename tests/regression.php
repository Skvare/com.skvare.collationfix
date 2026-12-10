<?php

/**
 * Standalone regression checks: php tests/regression.php
 * Database and CiviCRM boundaries are simulated; no database is accessed.
 */
error_reporting(E_ALL);
set_error_handler(function ($severity, $message, $file, $line) {
  throw new ErrorException($message, 0, $severity, $file, $line);
});

define('CIVICRM_LOGGING_DSN', 'mysql://user:pass@localhost/logging');

class CRM_Core_Exception extends Exception {}
class CRM_Collationfix_ExtensionUtil {
  public static function ts($text, $params = []) {
    foreach ($params as $key => $value) {
      $text = str_replace('%' . $key, $value, $text);
    }
    return $text;
  }
}
class Civi {
  public static $target = 'utf8mb4_unicode_ci';
  public static $cmsTarget = 'auto';
  public static $logging = FALSE;
  public static function settings() { return new self(); }
  public function get($key) {
    if ($key === 'logging') { return self::$logging; }
    return $key === 'collationfix_cms_target_collation' ? self::$cmsTarget : self::$target;
  }
}
/** CMS the site runs on; UnitTests has no CMS tables. */
class CRM_Core_Config {
  public static $framework = 'UnitTests';
  public static $ufDsn = NULL;
  public $userFramework;
  public $userFrameworkDSN;
  public $userSystem;
  public static function singleton() {
    $config = new self();
    $config->userFramework = self::$framework;
    $config->userFrameworkDSN = self::$ufDsn;
    return $config;
  }
}
class DB {
  public static $database = 'test_database';
  public static function parseDSN($dsn) {
    // The CMS DSN names its database; the logging DSN's is a fixture.
    if (preg_match('#^mysql://cms@[^/]*/([^?]+)#', $dsn, $m)) { return ['database' => $m[1]]; }
    return ['database' => self::$database];
  }
}
class CRM_Utils_SQL {
  public static function autoSwitchDSN($dsn) { return $dsn; }
}
class CRM_Logging_Schema {
  public static $names = [];
  public function getLogTableNames() { return self::$names; }
}
class TestRows extends stdClass {
  private $rows;
  public function __construct(array $rows) { $this->rows = $rows; }
  public function fetch() {
    $row = array_shift($this->rows);
    if ($row === NULL) { return FALSE; }
    foreach ($row as $key => $value) { $this->$key = $value; }
    return TRUE;
  }
}
class CRM_Core_DAO {
  public static $ddl;
  public static $columns;
  public static $meta;
  public static $indexes;
  public static $events;
  public static $onAlter;
  public static $onDDL;
  public static $ddlReads;
  public static $failColumns;
  public static $logTables;
  public static $logColumns;
  public static $legacy;
  public static $mainLegacyCount;
  public static $failLogStatus;
  public static $queries;
  public static $cmsTables;
  public static $cmsDatabase;
  public static $cmsColumns;
  public static $cmsReads;
  public static $failCmsStatus;
  public static $extraTables;
  public static $schemata;
  public static function getDatabaseName() { return 'test_database'; }
  /** information_schema.TABLES rows of a database. */
  public static function inventory($schema) {
    $rows = [];
    $add = function ($name, $engine, $collation, $bytes, $count, $type = 'BASE TABLE') use (&$rows) {
      $rows[] = ['name' => $name, 'type' => $type, 'engine' => $engine, 'collation' => $collation, 'total_bytes' => $bytes, 'row_count' => $count];
    };
    if ($schema === 'test_database') {
      $add('civicrm_probe', self::$meta['Engine'], self::$meta['Collation'], 100, 1);
    }
    if ($schema === DB::$database) {
      foreach (self::$logTables as $row) { $add($row['Name'], $row['Engine'], $row['Collation'], 200, 2); }
    }
    if ($schema === self::$cmsDatabase) {
      foreach (self::$cmsTables as $row) { $add($row['Name'], $row['Engine'], $row['Collation'], 300, 3); }
    }
    foreach (self::$extraTables[$schema] ?? [] as $row) { $rows[] = $row; }
    return $rows;
  }
  /** Rows whose $field matches a SQL LIKE pattern. */
  public static function like(array $rows, $field, $pattern) {
    $regex = '/^' . strtr(preg_quote($pattern, '/'), ['\\\\_' => '_', '%' => '.*', '_' => '.']) . '$/';
    return array_values(array_filter($rows, function ($row) use ($field, $regex) { return preg_match($regex, $row[$field]); }));
  }
  public static function escapeString($value) {
    return str_replace(["\\", "\0", "\n", "\r", "'", '"', "\x1a"], ["\\\\", '\\0', '\\n', '\\r', "\\'", '\\"', '\\Z'], $value);
  }
  public static function singleValueQuery($sql) {
    if ($sql === 'SELECT LAST_INSERT_ID()') { return 42; }
    if (strpos($sql, 'CHARACTER_SET_NAME IN') !== FALSE) { return self::$mainLegacyCount; }
    throw new Exception('Unexpected scalar query: ' . $sql);
  }
  /** Queries run with core's i18n rewrite on (the executeQuery default). */
  public static $i18nRewritten;
  public static function executeQuery($sql, $params = [], $abort = TRUE, $daoName = NULL, $freeDAO = FALSE, $i18nRewrite = TRUE) {
    $sql = trim($sql);
    self::$queries[] = $sql;
    if ($i18nRewrite) { self::$i18nRewritten[] = $sql; }
    $schema = $params[1][0] ?? NULL;
    if (strpos($sql, 'SHOW COLLATION') === 0) {
      return new TestRows([['Collation' => 'utf8mb4_unicode_ci'], ['Collation' => 'utf8mb4_general_ci'], ['Collation' => 'utf8mb4_unicode_520_ci'], ['Collation' => 'utf8mb4_bin']]);
    }
    if (strpos($sql, 'SHOW TABLE STATUS FROM') === 0 && strpos($sql, "LIKE 'log\\_%'") !== FALSE) {
      if (self::$failLogStatus) { throw new Exception('Access denied to logging database'); }
      return new TestRows(self::$logTables);
    }
    if (strpos($sql, 'SHOW TABLE STATUS FROM') === 0) {
      if (self::$failCmsStatus) { throw new Exception('Access denied to CMS database'); }
      self::$cmsReads[] = $sql;
      $rows = array_filter(self::$cmsTables, function ($row) { return $row['Engine'] === 'InnoDB'; });
      return new TestRows(self::like($rows, 'Name', $params[1][0]));
    }
    if (strpos($sql, 'SHOW TABLE STATUS') === 0) {
      return new TestRows([self::$meta + ['Name' => 'civicrm_probe']]);
    }
    if (strpos($sql, 'SHOW CREATE TABLE') === 0) {
      self::$ddlReads++;
      if (self::$onDDL) { call_user_func(self::$onDDL, self::$ddlReads); }
      return new TestRows(self::$ddl === NULL ? [] : [['Create_Table' => self::$ddl]]);
    }
    if (strpos($sql, 'SHOW FULL COLUMNS') === 0) {
      if (self::$failColumns) { throw new CRM_Core_Exception('Verification connection failed'); }
      if (strpos($sql, 'log_') !== FALSE && self::$logColumns !== NULL) { return new TestRows(self::$logColumns); }
      foreach (self::$cmsColumns as $table => $columns) {
        if (strpos($sql, '`' . $table . '`') !== FALSE) { return new TestRows($columns); }
      }
      return new TestRows(self::$columns);
    }
    if (strpos($sql, 'SHOW VARIABLES') === 0) {
      $variables = ['innodb_page_size' => 16384, 'innodb_large_prefix' => 'ON'];
      return new TestRows(isset($variables[$params[1][0]]) ? [['Value' => $variables[$params[1][0]]]] : []);
    }
    if (strpos($sql, 'FROM information_schema.STATISTICS') !== FALSE) {
      return new TestRows($schema === 'test_database' ? self::like(self::$indexes, 'table_name', $params[2][0]) : []);
    }
    if (strpos($sql, 'AS size_bytes') !== FALSE) {
      $rows = [];
      foreach (self::inventory($schema) as $row) { $rows[] = ['TABLE_NAME' => $row['name'], 'size_bytes' => $row['total_bytes'], 'TABLE_ROWS' => $row['row_count']]; }
      return new TestRows(self::like($rows, 'TABLE_NAME', $params[2][0]));
    }
    if (strpos($sql, 'AS total_bytes') !== FALSE) {
      return new TestRows(self::inventory($schema));
    }
    if (strpos($sql, 'information_schema.SCHEMATA') !== FALSE) {
      return new TestRows(isset(self::$schemata[$schema]) ? [self::$schemata[$schema]] : []);
    }
    if (strpos($sql, 'AS legacy_columns') !== FALSE) {
      return new TestRows(self::like(self::$legacy[$schema] ?? [], 'table_name', $params[2][0]));
    }
    if (strpos($sql, 'INSERT INTO civicrm_collationfix_log') === 0 || strpos($sql, 'UPDATE civicrm_collationfix_log') === 0) {
      self::$events[] = ['operation' => strtok($sql, ' '), 'status' => $params[6][0], 'table' => $params[1][0], 'message' => $params[7][0]];
      return new TestRows([]);
    }
    if (strpos($sql, 'ALTER TABLE') === 0) {
      self::$events[] = ['operation' => 'ALTER', 'sql' => $sql];
      if (self::$onAlter) { call_user_func(self::$onAlter, $sql); }
      return new TestRows([]);
    }
    throw new Exception('Unexpected query: ' . $sql);
  }
}
class CRM_Core_Session {
  public static function getLoggedInContactID() { return NULL; }
}
class CRM_Queue_TaskContext {}
class CRM_Queue_Task {
  public $arguments;
  public function __construct($callback, $arguments, $title) { $this->arguments = $arguments; }
}
class CRM_Queue_Service {
  public static $created = 0;
  public $items = [];
  public static function singleton() { return new self(); }
  public function create($params) { self::$created++; return $this; }
  public function createItem($task) { $this->items[] = $task; }
}
class CRM_Core_Form {
  public $state = [];
  public $assigned = [];
  public function preProcess() {}
  public function get($key) { return $this->state[$key] ?? NULL; }
  public function set($key, $value) { $this->state[$key] = $value; }
  public function assign($key, $value) { $this->assigned[$key] = $value; }
  public function add(...$args) {}
  public function addButtons($buttons) {}
}
class CRM_Utils_System {
  public static function setTitle($title) {}
}
function civicrm_api3_create_success($values, ...$args) { return ['is_error' => 0, 'values' => $values]; }
function civicrm_api3_create_error($message, $extra) { return ['is_error' => 1, 'error_message' => $message] + $extra; }

require __DIR__ . '/../CRM/Collationfix/Cms.php';
require __DIR__ . '/../CRM/Collationfix/Analyzer.php';
require __DIR__ . '/../CRM/Collationfix/Converter.php';
require __DIR__ . '/../CRM/Collationfix/Form/Convert.php';
require __DIR__ . '/../api/v3/Collationfix/Convert.php';

class TestAnalyzer extends CRM_Collationfix_Analyzer {
  public static function bytes($part) { return parent::indexPartBytes($part); }
}
function expect($condition, $message) {
  if (!$condition) { throw new Exception($message); }
}
function contains($needle, $text) {
  expect(strpos($text, $needle) !== FALSE, 'Missing ' . $needle . ' in ' . $text);
}
function refuses(callable $call) {
  try { $call(); }
  catch (CRM_Core_Exception $e) { return $e->getMessage(); }
  throw new Exception('Expected conversion to be refused');
}
function hasAlter() {
  return in_array('ALTER', array_column(CRM_Core_DAO::$events, 'operation'), TRUE);
}
/** SQL of every ALTER run so far. */
function alters() {
  return array_column(array_filter(CRM_Core_DAO::$events, function ($e) { return $e['operation'] === 'ALTER'; }), 'sql');
}
/** Log table conversion either fails or converts its own columns only. */
function logAlter($fail) {
  CRM_Core_DAO::$logColumns = CRM_Core_DAO::$columns;
  CRM_Core_DAO::$onAlter = function ($sql) use ($fail) {
    if (strpos($sql, 'log_civicrm_probe') === FALSE) {
      CRM_Core_DAO::$meta['Collation'] = CRM_Core_DAO::$columns[0]['Collation'] = Civi::$target;
      return;
    }
    if ($fail) { throw new Exception('Lock wait timeout exceeded'); }
    CRM_Core_DAO::$logTables[0]['Collation'] = CRM_Core_DAO::$logColumns[0]['Collation'] = Civi::$target;
  };
}
function schema($definition, $suffix = '') {
  return "CREATE TABLE `civicrm_probe` (\n  " . $definition . "\n) ENGINE=InnoDB DEFAULT CHARSET=utf8" . $suffix;
}
function resetFixture() {
  $_POST = [];
  Civi::$target = 'utf8mb4_unicode_ci';
  CRM_Queue_Service::$created = 0;
  CRM_Core_DAO::$ddl = schema("`v` varchar(100) DEFAULT 'CURRENT_TIMESTAMP'");
  CRM_Core_DAO::$columns = [['Field' => 'v', 'Type' => 'varchar(100)', 'Collation' => 'utf8_unicode_ci', 'Extra' => '', 'Null' => 'YES', 'Comment' => '', 'Default' => 'CURRENT_TIMESTAMP']];
  CRM_Core_DAO::$meta = ['Engine' => 'InnoDB', 'Collation' => 'utf8_unicode_ci', 'Row_format' => 'Dynamic'];
  CRM_Core_DAO::$events = CRM_Core_DAO::$indexes = [];
  CRM_Core_DAO::$ddlReads = 0;
  CRM_Core_DAO::$failColumns = FALSE;
  CRM_Core_DAO::$onDDL = NULL;
  CRM_Core_DAO::$onAlter = function () {
    CRM_Core_DAO::$meta['Collation'] = Civi::$target;
    CRM_Core_DAO::$columns[0]['Collation'] = Civi::$target;
    CRM_Core_DAO::$ddl = str_replace('DEFAULT CHARSET=utf8', 'DEFAULT CHARSET=utf8mb4', CRM_Core_DAO::$ddl);
    foreach (CRM_Core_DAO::$logTables as &$row) { $row['Collation'] = Civi::$target; }
  };
  Civi::$logging = FALSE;
  DB::$database = 'test_database';
  CRM_Logging_Schema::$names = [];
  CRM_Core_DAO::$logTables = CRM_Core_DAO::$legacy = CRM_Core_DAO::$queries = CRM_Core_DAO::$i18nRewritten = [];
  CRM_Core_DAO::$logColumns = NULL;
  CRM_Core_DAO::$mainLegacyCount = 0;
  CRM_Core_DAO::$failLogStatus = FALSE;
  Civi::$cmsTarget = 'auto';
  CRM_Core_Config::$framework = 'UnitTests';
  CRM_Core_Config::$ufDsn = NULL;
  CRM_Core_DAO::$cmsTables = CRM_Core_DAO::$cmsColumns = CRM_Core_DAO::$cmsReads = CRM_Core_DAO::$extraTables = CRM_Core_DAO::$schemata = [];
  CRM_Core_DAO::$cmsDatabase = NULL;
  CRM_Core_DAO::$failCmsStatus = FALSE;
  unset($GLOBALS['wpdb'], $GLOBALS['table_prefix'], $GLOBALS['databases']);
}
/** WordPress, with an InnoDB and a MyISAM table on utf8, in the given database. */
function enableWordPress($database = 'test_database', $prefix = 'wp_', array $wpdb = []) {
  CRM_Core_Config::$framework = 'WordPress';
  CRM_Core_Config::$ufDsn = 'mysql://cms@localhost/' . $database;
  $GLOBALS['wpdb'] = (object) ($wpdb + ['base_prefix' => $prefix, 'dbname' => $database, 'charset' => 'utf8mb4', 'collate' => 'utf8mb4_unicode_520_ci']);
  CRM_Core_DAO::$cmsDatabase = $database;
  CRM_Core_DAO::$cmsTables = [
    ['Name' => $prefix . 'posts', 'Engine' => 'InnoDB', 'Collation' => 'utf8_general_ci', 'Row_format' => 'Dynamic'],
    ['Name' => $prefix . 'options', 'Engine' => 'MyISAM', 'Collation' => 'utf8_general_ci', 'Row_format' => 'Dynamic'],
  ];
  CRM_Core_DAO::$cmsColumns[$prefix . 'posts'] = CRM_Core_DAO::$columns;
}
/** Detailed logging on, with log_civicrm_probe in the given logging database. */
function enableLogging($database = 'test_logs', $engine = 'InnoDB') {
  Civi::$logging = TRUE;
  DB::$database = $database;
  CRM_Logging_Schema::$names = ['log_civicrm_probe'];
  CRM_Core_DAO::$logTables = [
    ['Name' => 'log_civicrm_probe', 'Engine' => $engine, 'Collation' => 'utf8_unicode_ci', 'Row_format' => $engine === 'ARCHIVE' ? 'Compressed' : 'Dynamic'],
    // Not listed by CRM_Logging_Schema, so never in scope.
    ['Name' => 'log_unrelated', 'Engine' => 'InnoDB', 'Collation' => 'utf8_unicode_ci', 'Row_format' => 'Dynamic'],
  ];
}
function legacyRow($name, $engine = 'InnoDB') {
  return ['table_name' => $name, 'engine' => $engine, 'table_collation' => 'utf8_unicode_ci'];
}
function analyze() { return (new CRM_Collationfix_Analyzer())->analyzeTable('civicrm_probe'); }
function part($type, $extra = []) {
  return $extra + ['table_name' => 'civicrm_probe', 'index_name' => 'mixed_key', 'column_name' => 'v', 'data_type' => $type, 'column_type' => $type, 'sub_part' => NULL, 'charset' => NULL, 'char_length' => NULL, 'octet_length' => NULL, 'numeric_precision' => NULL, 'numeric_scale' => NULL, 'datetime_precision' => NULL];
}

$tests = [];
foreach (['`v`', '"v"', 'v'] as $identifier) {
  $tests['expression default with identifier ' . $identifier] = function () use ($identifier) {
    CRM_Core_DAO::$ddl = schema($identifier . ' varchar(100) DEFAULT (uuid())');
    CRM_Core_DAO::$columns[0]['Default'] = 'uuid()';
    $item = analyze();
    expect(!$item['blocked'], 'Valid expression was blocked');
    contains('DEFAULT (uuid())', $item['alter']);
  };
}
$tests['literal timestamp remains literal'] = function () {
  contains("DEFAULT 'CURRENT_TIMESTAMP'", analyze()['alter']);
};
$tests['quotes and backslashes survive defaults and comments'] = function () {
  CRM_Core_DAO::$columns[0]['Default'] = "C:\\new\\O'Reilly";
  CRM_Core_DAO::$columns[0]['Comment'] = "C:\\new\\O'Reilly";
  $sql = analyze()['alter'];
  contains("DEFAULT 'C:\\\\new\\\\O\\'Reilly'", $sql);
  contains("COMMENT 'C:\\\\new\\\\O\\'Reilly'", $sql);
};
$tests['nested expression ignores quoted parentheses and keywords'] = function () {
  CRM_Core_DAO::$ddl = schema("`v` varchar(100) DEFAULT (concat(') DEFAULT (',uuid()))");
  CRM_Core_DAO::$columns[0]['Default'] = "concat(') DEFAULT (',uuid())";
  contains("DEFAULT (concat(') DEFAULT (',uuid()))", analyze()['alter']);
};
$tests['missing column definition blocks rather than quoting expression'] = function () {
  CRM_Core_DAO::$ddl = schema('`other` varchar(100) DEFAULT (uuid())');
  CRM_Core_DAO::$columns[0]['Default'] = 'uuid()';
  $item = analyze();
  expect($item['blocked'] && $item['needs_change'] && $item['alter'] === '', 'Missing definition must block SQL');
};
$tests['malformed expression blocks'] = function () {
  CRM_Core_DAO::$ddl = schema('`v` varchar(100) DEFAULT (concat(uuid()');
  CRM_Core_DAO::$columns[0]['Default'] = 'concat(uuid()';
  expect(analyze()['blocked'], 'Malformed expression must block');
};
$tests['unreadable schema blocks even when table default is current'] = function () {
  CRM_Core_DAO::$ddl = NULL;
  CRM_Core_DAO::$meta['Collation'] = Civi::$target;
  expect(analyze()['blocked'], 'Missing DDL must block');
};
$tests['sole skipped generated column remains visible and errors on conversion'] = function () {
  CRM_Core_DAO::$meta['Collation'] = Civi::$target;
  CRM_Core_DAO::$ddl = schema('`v` varchar(100)');
  CRM_Core_DAO::$columns[0]['Extra'] = 'VIRTUAL GENERATED';
  CRM_Core_DAO::$columns[0]['Default'] = NULL;
  $item = analyze();
  expect($item['blocked'] && $item['needs_change'] && $item['alter'] === '', 'Skipped generated column was hidden');
  $result = CRM_Collationfix_Converter::convertTable('civicrm_probe');
  expect($result['status'] === 'error' && !hasAlter(), 'Blocked table was executed or skipped');
};
$tests['generated expressions with quoted punctuation are retained'] = function () {
  CRM_Core_DAO::$ddl = schema("v varchar(100) GENERATED ALWAYS AS (concat('x)', 'y')) VIRTUAL");
  CRM_Core_DAO::$columns[0]['Extra'] = 'VIRTUAL GENERATED';
  CRM_Core_DAO::$columns[0]['Default'] = NULL;
  contains("GENERATED ALWAYS AS (concat('x)', 'y')) VIRTUAL", analyze()['alter']);
};
$tests['fingerprints ignore sequence movement but retain schema comments'] = function () {
  $analyzer = new CRM_Collationfix_Analyzer();
  CRM_Core_DAO::$ddl = schema("`v` varchar(100) COMMENT 'AUTO_INCREMENT=1'", ' AUTO_INCREMENT=10');
  $before = $analyzer->getSchemaFingerprint('civicrm_probe');
  CRM_Core_DAO::$ddl = str_replace('AUTO_INCREMENT=10', 'AUTO_INCREMENT=20', CRM_Core_DAO::$ddl);
  expect($before === $analyzer->getSchemaFingerprint('civicrm_probe'), 'Data insert invalidated plan');
  CRM_Core_DAO::$ddl = str_replace("COMMENT 'AUTO_INCREMENT=1'", "COMMENT 'AUTO_INCREMENT=2'", CRM_Core_DAO::$ddl);
  expect($before !== $analyzer->getSchemaFingerprint('civicrm_probe'), 'Schema comment change was ignored');
};
$tests['schema changes before queue creation require new review'] = function () {
  $review = ['civicrm_probe' => analyze()];
  CRM_Core_DAO::$ddl = str_replace('varchar(100)', 'varchar(200)', CRM_Core_DAO::$ddl);
  refuses(function () use ($review) { CRM_Collationfix_Converter::buildQueue(['civicrm_probe'], Civi::$target, $review); });
  expect(CRM_Queue_Service::$created === 0 && !hasAlter(), 'Stale review created a queue');
};
$tests['queued tasks reject subsequent schema changes'] = function () {
  $queue = CRM_Collationfix_Converter::buildQueue(['civicrm_probe']);
  CRM_Core_DAO::$ddl .= ' COMMENT=\'changed\'';
  CRM_Collationfix_Converter::convertTableTask(new CRM_Queue_TaskContext(), ...$queue->items[0]->arguments);
  expect(!hasAlter(), 'Stale queued plan executed');
  expect(end(CRM_Core_DAO::$events)['status'] === 'error', 'Stale queued plan did not log error');
};
$tests['queue keeps target pinned when settings change'] = function () {
  $queue = CRM_Collationfix_Converter::buildQueue(['civicrm_probe']);
  Civi::$target = 'utf8mb4_general_ci';
  expect($queue->items[0]->arguments[1]['civicrm'] === 'utf8mb4_unicode_ci', 'Queue did not capture target');
  CRM_Core_DAO::$onAlter = function () {
    CRM_Core_DAO::$meta['Collation'] = CRM_Core_DAO::$columns[0]['Collation'] = 'utf8mb4_unicode_ci';
  };
  CRM_Collationfix_Converter::convertTableTask(new CRM_Queue_TaskContext(), ...$queue->items[0]->arguments);
  expect(hasAlter() && end(CRM_Core_DAO::$events)['status'] === 'success', 'Pinned queue did not finish');
};
$tests['old queued tasks without review fail safely'] = function () {
  CRM_Collationfix_Converter::convertTableTask(new CRM_Queue_TaskContext(), 'civicrm_probe');
  expect(!hasAlter() && end(CRM_Core_DAO::$events)['status'] === 'error', 'Unreviewed queued task executed');
};
$tests['schema changes immediately before ALTER are rejected'] = function () {
  CRM_Core_DAO::$onDDL = function ($count) {
    if ($count === 2) { CRM_Core_DAO::$ddl .= ' COMMENT=\'changed\''; }
  };
  $result = CRM_Collationfix_Converter::convertTable('civicrm_probe');
  expect($result['status'] === 'error' && !hasAlter(), 'Changed schema executed');
};
$tests['successful conversion records running before ALTER and updates same log'] = function () {
  $result = CRM_Collationfix_Converter::convertTable('civicrm_probe');
  expect($result['status'] === 'success', 'Successful conversion failed');
  expect(array_column(CRM_Core_DAO::$events, 'operation') === ['INSERT', 'ALTER', 'UPDATE'], 'Audit order incorrect');
  expect(CRM_Core_DAO::$events[0]['status'] === 'running', 'Missing running record');
};
$tests['verification exception cannot return success'] = function () {
  CRM_Core_DAO::$onAlter = function () { CRM_Core_DAO::$failColumns = TRUE; };
  $result = CRM_Collationfix_Converter::convertTable('civicrm_probe');
  expect($result['status'] === 'error', 'Unverified result reported success');
  contains('could not be verified', $result['error_message']);
};
$tests['form submission retains the reviewed snapshot'] = function () {
  $_POST = ['tables' => ['civicrm_probe']];
  $form = new CRM_Collationfix_Form_Convert();
  $form->preProcess();
  $form->buildQuickForm();
  $review = $form->get('reviewedAnalysis');
  CRM_Core_DAO::$ddl .= ' COMMENT=\'changed\'';
  $_POST = ['_qf_Convert_submit' => 1];
  $form->preProcess();
  $form->buildQuickForm();
  expect($form->get('reviewedAnalysis') === $review, 'Submission silently refreshed review');
  refuses(function () use ($form) { $form->postProcess(); });
  expect(CRM_Queue_Service::$created === 0, 'Stale form created queue');
};
$tests['dry-run API exposes blocked tables and no executable SQL'] = function () {
  CRM_Core_DAO::$ddl = schema('`other` varchar(100)');
  $result = civicrm_api3_collationfix_convert(['dry_run' => 1]);
  $item = $result['values']['civicrm_probe'];
  expect($item['blocked'] && $item['errors'] && $item['statement'] === '', 'API omitted blocked result');
};
$tests['conversion API returns error for blocked table'] = function () {
  CRM_Core_DAO::$ddl = schema('`other` varchar(100)');
  $result = civicrm_api3_collationfix_convert(['tables' => 'civicrm_probe']);
  expect($result['is_error'] === 1 && !hasAlter(), 'API did not reject blocked conversion');
};
$tests['composite index includes integer bytes at boundary'] = function () {
  CRM_Core_DAO::$indexes = [part('varchar', ['charset' => 'utf8', 'char_length' => 768, 'octet_length' => 2304]), part('int')];
  $item = (new CRM_Collationfix_Analyzer())->analyze()['civicrm_probe'];
  contains('3076 bytes', implode(' ', $item['warnings']));
};
$tests['prefix index uses prefix length and fits exactly'] = function () {
  CRM_Core_DAO::$indexes = [part('varchar', ['charset' => 'utf8', 'char_length' => 1000, 'octet_length' => 3000, 'sub_part' => 767]), part('int')];
  $item = (new CRM_Collationfix_Analyzer())->analyze()['civicrm_probe'];
  expect($item['warnings'] === [], 'Valid 3072-byte index warned');
};
$tests['binary and temporal parts contribute to index size'] = function () {
  CRM_Core_DAO::$indexes = [part('varchar', ['charset' => 'utf8', 'char_length' => 760, 'octet_length' => 2280]), part('varbinary', ['octet_length' => 32]), part('datetime', ['datetime_precision' => 6])];
  $item = (new CRM_Collationfix_Analyzer())->analyze()['civicrm_probe'];
  contains('3080 bytes', implode(' ', $item['warnings']));
};
$tests['decimal enum set and bit sizes are included'] = function () {
  expect(TestAnalyzer::bytes(part('decimal', ['numeric_precision' => 20, 'numeric_scale' => 6])) === 10, 'Decimal packing wrong');
  expect(TestAnalyzer::bytes(part('enum', ['column_type' => "enum('a,b','c')"])) === 1, 'Quoted comma counted as enum member');
  expect(TestAnalyzer::bytes(part('set', ['column_type' => "set('a','b','c','d','e','f','g','h','i')"])) === 2, 'Set size wrong');
  expect(TestAnalyzer::bytes(part('bit', ['numeric_precision' => 9])) === 2, 'Bit size wrong');
};
$tests['unknown or functional index parts warn rather than disappear'] = function () {
  CRM_Core_DAO::$indexes = [part(NULL)];
  $item = (new CRM_Collationfix_Analyzer())->analyze()['civicrm_probe'];
  contains('cannot be determined', implode(' ', $item['warnings']));
};

$tests['logging disabled leaves log tables out and never reads the logging database'] = function () {
  enableLogging();
  Civi::$logging = FALSE;
  $analysis = (new CRM_Collationfix_Analyzer())->analyze();
  expect(array_keys($analysis) === ['civicrm_probe'], 'Log table analyzed while logging is disabled');
  expect(!preg_grep('/test_logs/', CRM_Core_DAO::$queries), 'Logging database was queried while logging is disabled');
};
$tests['separate logging database tables are qualified in keys and SQL'] = function () {
  enableLogging();
  $analysis = (new CRM_Collationfix_Analyzer())->analyze();
  expect(array_keys($analysis) === ['civicrm_probe', 'test_logs.log_civicrm_probe'], 'Unexpected tables: ' . implode(', ', array_keys($analysis)));
  $log = $analysis['test_logs.log_civicrm_probe'];
  expect($log['is_log'] && $log['database'] === 'test_logs' && $log['base_table'] === 'civicrm_probe', 'Log table identity wrong');
  expect($log['size_bytes'] === 200, 'Log table size missing');
  contains("ALTER TABLE `test_logs`.`log_civicrm_probe`\n", $log['alter']);
  contains('ROW_FORMAT = Dynamic', $log['alter']);
  contains("ALTER TABLE `test_database`.`civicrm_probe`\n", $analysis['civicrm_probe']['alter']);
  expect(in_array('SHOW CREATE TABLE `test_logs`.`log_civicrm_probe`', CRM_Core_DAO::$queries, TRUE), 'Log schema read from the wrong database');
};
$tests['log tables in the CiviCRM database keep bare names'] = function () {
  enableLogging('test_database');
  $analysis = (new CRM_Collationfix_Analyzer())->analyze();
  expect(isset($analysis['log_civicrm_probe']) && $analysis['log_civicrm_probe']['is_log'], 'Same-database log table missing');
  contains("ALTER TABLE `test_database`.`log_civicrm_probe`\n", $analysis['log_civicrm_probe']['alter']);
};
$tests['tables not listed by the logging schema are ignored'] = function () {
  enableLogging();
  CRM_Logging_Schema::$names = [];
  expect(array_keys((new CRM_Collationfix_Analyzer())->getTables()) === ['civicrm_probe'], 'Unlisted log table included');
};
$tests['ARCHIVE log tables keep their engine and row format'] = function () {
  enableLogging('test_logs', 'ARCHIVE');
  $item = (new CRM_Collationfix_Analyzer())->analyzeTable('test_logs.log_civicrm_probe');
  expect(strpos($item['alter'], 'ROW_FORMAT') === FALSE, 'ARCHIVE table given a row format');
  contains('CHARACTER SET = utf8mb4 COLLATE = utf8mb4_unicode_ci;', $item['alter']);
  contains('ARCHIVE engine', implode(' ', $item['warnings']));
};
$tests['queue and API convert log tables first'] = function () {
  enableLogging();
  $queue = CRM_Collationfix_Converter::buildQueue(['civicrm_probe', 'test_logs.log_civicrm_probe']);
  expect($queue->items[0]->arguments[0] === 'test_logs.log_civicrm_probe', 'Queue did not start with the log table');
  CRM_Core_DAO::$events = [];
  civicrm_api3_collationfix_convert(['tables' => 'civicrm_probe,test_logs.log_civicrm_probe']);
  expect(CRM_Core_DAO::$events[0]['table'] === 'test_logs.log_civicrm_probe', 'API did not start with the log table');
};
$tests['converting a log table alters the logging database and logs its qualified name'] = function () {
  enableLogging();
  $result = CRM_Collationfix_Converter::convertTable('test_logs.log_civicrm_probe');
  expect($result['status'] === 'success', 'Log table conversion failed: ' . $result['error_message']);
  $alter = array_values(array_filter(CRM_Core_DAO::$events, function ($e) { return $e['operation'] === 'ALTER'; }))[0]['sql'];
  contains('ALTER TABLE `test_logs`.`log_civicrm_probe`', $alter);
  expect(CRM_Core_DAO::$events[0]['table'] === 'test_logs.log_civicrm_probe', 'Audit log has the wrong table name');
};
$tests['a table needing conversion warns about its log table'] = function () {
  enableLogging();
  $analysis = (new CRM_Collationfix_Analyzer())->analyze();
  contains('Convert its log table test_logs.log_civicrm_probe with it', implode(' ', $analysis['civicrm_probe']['warnings']));
};
$tests['a log table warns when its table is already converted'] = function () {
  enableLogging();
  CRM_Core_DAO::$logColumns = CRM_Core_DAO::$columns;
  CRM_Core_DAO::$meta['Collation'] = CRM_Core_DAO::$columns[0]['Collation'] = Civi::$target;
  $analysis = (new CRM_Collationfix_Analyzer())->analyze();
  expect(!$analysis['civicrm_probe']['needs_change'], 'Converted table still needs a change');
  contains('civicrm_probe is already on utf8mb4', implode(' ', $analysis['test_logs.log_civicrm_probe']['warnings']));
};
$tests['confirmation lists unselected log tables and confirms the logging database'] = function () {
  enableLogging();
  $_POST = ['tables' => ['civicrm_probe']];
  $form = new CRM_Collationfix_Form_Convert();
  $form->preProcess();
  $form->buildQuickForm();
  expect($form->assigned['unselectedLogTables'] === ['civicrm_probe' => 'test_logs.log_civicrm_probe'], 'Unselected log table not reported');
  expect(!$form->assigned['confirmLoggingDatabase'], 'Logging database confirmation required without log tables');

  $_POST = ['tables' => ['civicrm_probe', 'test_logs.log_civicrm_probe']];
  $form = new CRM_Collationfix_Form_Convert();
  $form->preProcess();
  $form->buildQuickForm();
  expect(array_keys($form->assigned['tables']) === ['test_logs.log_civicrm_probe', 'civicrm_probe'], 'Review not in conversion order');
  expect($form->assigned['unselectedLogTables'] === [] && $form->assigned['confirmLoggingDatabase'], 'Logging confirmation missing');
  $errors = CRM_Collationfix_Form_Convert::validateConfirmation(['confirm_database' => 'test_database'], [], $form);
  expect(isset($errors['confirm_logging_database']), 'Missing logging database name accepted');
  expect(CRM_Collationfix_Form_Convert::validateConfirmation(['confirm_database' => 'test_database', 'confirm_logging_database' => 'test_logs'], [], $form) === TRUE, 'Correct names rejected');
};
$tests['API dry run names log tables and rejects bare names from a separate database'] = function () {
  enableLogging();
  $result = civicrm_api3_collationfix_convert(['dry_run' => 1]);
  expect(!empty($result['values']['test_logs.log_civicrm_probe']['is_log']), 'Dry run omitted the log table');
  contains('log_civicrm_probe (did you mean test_logs.log_civicrm_probe?)', refuses(function () { civicrm_api3_collationfix_convert(['tables' => 'log_civicrm_probe']); }));
  $result = civicrm_api3_collationfix_convert(['dry_run' => 1, 'tables' => 'test_database.civicrm_probe,civicrm_probe,test_logs.log_civicrm_probe']);
  expect(array_keys($result['values']) === ['civicrm_probe', 'test_logs.log_civicrm_probe'], 'Qualified names not keyed as listed: ' . implode(', ', array_keys($result['values'])));
  $message = refuses(function () { civicrm_api3_collationfix_convert(['tables' => 'civicrm_missing']); });
  expect(strpos($message, 'did you mean') === FALSE, 'Suggestion for a table that does not exist');
};
$tests['API names CMS tables in a separate database with the database'] = function () {
  enableWordPress('test_cms');
  $result = civicrm_api3_collationfix_convert(['dry_run' => 1, 'source' => 'cms']);
  expect(array_keys($result['values']) === ['test_cms.wp_posts'], 'CMS keys wrong: ' . implode(', ', array_keys($result['values'])));
  expect(array_keys(civicrm_api3_collationfix_convert(['dry_run' => 1, 'tables' => 'test_cms.wp_posts'])['values']) === ['test_cms.wp_posts'], 'Qualified CMS name refused');
  contains('wp_posts (did you mean test_cms.wp_posts?)', refuses(function () { civicrm_api3_collationfix_convert(['tables' => 'wp_posts']); }));
  expect(!hasAlter(), 'Refused call altered a table');
};
$tests['scope report explains why log tables are not converted'] = function () {
  enableLogging();
  Civi::$logging = FALSE;
  CRM_Core_DAO::$legacy = [
    'test_logs' => [legacyRow('log_civicrm_probe'), legacyRow('log_unrelated')],
    'test_database' => [legacyRow('civicrm_probe'), legacyRow('civicrm_myisam', 'MyISAM'), legacyRow('log_civicrm_old')],
  ];
  $uncovered = (new CRM_Collationfix_Analyzer())->getUncoveredTables();
  expect(array_keys($uncovered) === ['civicrm_myisam', 'test_logs.log_civicrm_probe', 'log_civicrm_old'], 'Unexpected scope report: ' . implode(', ', array_keys($uncovered)));
  contains('logging is disabled', $uncovered['test_logs.log_civicrm_probe']['reason']);
  contains('Not in the logging database (test_logs)', $uncovered['log_civicrm_old']['reason']);

  Civi::$logging = TRUE;
  CRM_Logging_Schema::$names[] = 'log_civicrm_myisam';
  CRM_Core_DAO::$legacy['test_logs'] = [legacyRow('log_civicrm_probe'), legacyRow('log_civicrm_myisam', 'MyISAM')];
  $uncovered = (new CRM_Collationfix_Analyzer())->getUncoveredTables();
  expect(!isset($uncovered['test_logs.log_civicrm_probe']), 'Converted log table listed as out of scope');
  contains('MyISAM engine', $uncovered['test_logs.log_civicrm_myisam']['reason']);
};
$tests['status check counts log tables only while logging is enabled'] = function () {
  enableLogging();
  CRM_Logging_Schema::$names[] = 'log_civicrm_myisam';
  CRM_Core_DAO::$mainLegacyCount = 2;
  CRM_Core_DAO::$legacy = ['test_logs' => [legacyRow('log_civicrm_probe'), legacyRow('log_civicrm_myisam', 'MyISAM'), legacyRow('log_unrelated')]];
  expect(CRM_Collationfix_Analyzer::countNonUtf8mb4Tables() === 3, 'Log table not counted');
  Civi::$logging = FALSE;
  expect(CRM_Collationfix_Analyzer::countNonUtf8mb4Tables() === 2, 'Log table counted while logging is disabled');
};
$tests['unreadable logging database is reported rather than fatal'] = function () {
  enableLogging();
  CRM_Core_DAO::$failLogStatus = TRUE;
  $analyzer = new CRM_Collationfix_Analyzer();
  expect(array_keys($analyzer->analyze()) === ['civicrm_probe'], 'Analysis failed with an unreadable logging database');
  contains('Access denied to logging database', implode(' ', $analyzer->getLoggingErrors()));
};

$tests['a table is left unchanged when its log table fails in the same queue'] = function () {
  enableLogging();
  logAlter(TRUE);
  $queue = CRM_Collationfix_Converter::buildQueue(['civicrm_probe', 'test_logs.log_civicrm_probe']);
  expect(($queue->items[1]->arguments[2]['log_table'] ?? NULL) === 'test_logs.log_civicrm_probe', 'Plan does not name the log table');
  foreach ($queue->items as $task) {
    CRM_Collationfix_Converter::convertTableTask(new CRM_Queue_TaskContext(), ...$task->arguments);
  }
  $alters = alters();
  expect(count($alters) === 1 && strpos($alters[0], 'log_civicrm_probe') !== FALSE, 'Table converted although its log table failed');
  $last = end(CRM_Core_DAO::$events);
  expect($last['table'] === 'civicrm_probe' && $last['status'] === 'error', 'Unconverted table not recorded as an error');
  contains('test_logs.log_civicrm_probe did not convert in this run', $last['message']);
};
$tests['a table converts after its log table succeeds in the same queue'] = function () {
  enableLogging();
  logAlter(FALSE);
  $queue = CRM_Collationfix_Converter::buildQueue(['civicrm_probe', 'test_logs.log_civicrm_probe']);
  foreach ($queue->items as $task) {
    CRM_Collationfix_Converter::convertTableTask(new CRM_Queue_TaskContext(), ...$task->arguments);
  }
  expect(count(alters()) === 2, 'Both tables were not converted');
  expect(array_column(CRM_Core_DAO::$events, 'status', 'table') === ['test_logs.log_civicrm_probe' => 'success', 'civicrm_probe' => 'success'], 'Pair did not convert cleanly');
};
$tests['API leaves a table unchanged when its log table fails in the same call'] = function () {
  enableLogging();
  logAlter(TRUE);
  $result = civicrm_api3_collationfix_convert(['tables' => 'civicrm_probe,test_logs.log_civicrm_probe']);
  expect($result['is_error'] === 1 && count(alters()) === 1, 'API converted a table whose log table failed');
  contains('did not convert in this run', $result['values']['civicrm_probe']['error_message']);
};
$tests['a table alone is not held back by an unselected log table'] = function () {
  enableLogging();
  logAlter(TRUE);
  $queue = CRM_Collationfix_Converter::buildQueue(['civicrm_probe']);
  expect(!isset($queue->items[0]->arguments[2]['log_table']), 'Unselected log table became a dependency');
};
$tests['statuses tell legacy utf8, other collations, matches and other charsets apart'] = function () {
  expect(analyze()['status'] === 'legacy', 'utf8 table not legacy');
  CRM_Core_DAO::$meta['Collation'] = CRM_Core_DAO::$columns[0]['Collation'] = 'utf8mb4_general_ci';
  $item = analyze();
  expect($item['needs_change'] && $item['status'] === 'collation', 'Other utf8mb4 collation not reported as such');
  CRM_Core_DAO::$meta['Collation'] = CRM_Core_DAO::$columns[0]['Collation'] = 'utf8mb4_unicode_ci';
  expect(analyze()['status'] === 'ok', 'Matching table not OK');
  CRM_Core_DAO::$meta['Collation'] = CRM_Core_DAO::$columns[0]['Collation'] = 'latin1_swedish_ci';
  $item = analyze();
  expect(!$item['needs_change'] && $item['status'] === 'out_of_scope', 'latin1 table reported as OK');
  expect($item['other_charsets'] === ['table default (latin1_swedish_ci)', 'v (latin1_swedish_ci)'], 'latin1 parts not listed');
};
$tests['a utf8 table with a latin1 column converts the rest and warns'] = function () {
  CRM_Core_DAO::$columns[] = ['Field' => 'old', 'Type' => 'varchar(10)', 'Collation' => 'latin1_swedish_ci', 'Extra' => '', 'Null' => 'YES', 'Comment' => '', 'Default' => NULL];
  $item = analyze();
  expect($item['status'] === 'legacy' && strpos($item['alter'], '`old`') === FALSE, 'latin1 column was converted');
  contains('old (latin1_swedish_ci)', implode(' ', $item['warnings']));
};
$tests['every statement names its database'] = function () {
  contains("ALTER TABLE `test_database`.`civicrm_probe`\n", analyze()['alter']);
  expect(in_array('SHOW CREATE TABLE `test_database`.`civicrm_probe`', CRM_Core_DAO::$queries, TRUE), 'Schema read without its database');
};
$tests['multilingual: schema reads and ALTER bypass the i18n view rewrite'] = function () {
  // Core rewrites `civicrm_option_value` to its locale view on multilingual
  // sites; every statement naming a table must opt out of that.
  enableLogging();
  CRM_Core_DAO::$logColumns = CRM_Core_DAO::$columns;
  (new CRM_Collationfix_Analyzer())->analyze();
  CRM_Collationfix_Converter::convertTable('civicrm_probe');
  expect(hasAlter(), 'Conversion did not run');
  foreach (CRM_Core_DAO::$i18nRewritten as $sql) {
    expect(strpos($sql, '`') === FALSE, 'Table identifier sent through i18n rewrite: ' . $sql);
  }
};
$tests['confirmation shows warnings and index-limit failures'] = function () {
  CRM_Core_DAO::$indexes = [part('varchar', ['charset' => 'utf8', 'char_length' => 768, 'octet_length' => 2304]), part('int')];
  $_POST = ['tables' => ['civicrm_probe']];
  $form = new CRM_Collationfix_Form_Convert();
  $form->preProcess();
  $form->buildQuickForm();
  expect($form->assigned['indexLimitTables'] === ['civicrm_probe'], 'Index-limit failure not reported');
  expect($form->assigned['warningCount'] === 1, 'Warning count wrong');
  contains('3076 bytes', implode(' ', $form->assigned['tables']['civicrm_probe']['warnings']));
};

$tests['tasks queued by version 1.0 with a single target still convert'] = function () {
  $queue = CRM_Collationfix_Converter::buildQueue(['civicrm_probe']);
  $arguments = $queue->items[0]->arguments;
  $arguments[1] = 'utf8mb4_unicode_ci';
  CRM_Collationfix_Converter::convertTableTask(new CRM_Queue_TaskContext(), ...$arguments);
  expect(hasAlter() && end(CRM_Core_DAO::$events)['status'] === 'success', 'Legacy task did not convert');
};

$tests['without a CMS there is no CMS group and no CMS database is read'] = function () {
  $analyzer = new CRM_Collationfix_Analyzer();
  expect(array_keys($analyzer->getSources()) === ['civicrm', 'logging'], 'CMS group without a CMS');
  expect(array_keys($analyzer->analyze()) === ['civicrm_probe'], 'Unexpected tables');
  expect(!CRM_Core_DAO::$cmsReads, 'CMS tables read without a CMS');
};
$tests['WordPress tables in the CiviCRM database convert to the WordPress collation'] = function () {
  enableWordPress();
  $analysis = (new CRM_Collationfix_Analyzer())->analyze();
  expect(array_keys($analysis) === ['civicrm_probe', 'wp_posts'], 'Unexpected tables: ' . implode(', ', array_keys($analysis)));
  $item = $analysis['wp_posts'];
  expect($item['source'] === 'cms' && !$item['is_log'] && $item['database'] === 'test_database', 'CMS table identity wrong');
  expect($item['target_collation'] === 'utf8mb4_unicode_520_ci' && $item['size_bytes'] === 300, 'CMS target or size wrong');
  contains("ALTER TABLE `test_database`.`wp_posts`\n", $item['alter']);
  contains('COLLATE = utf8mb4_unicode_520_ci', $item['alter']);
  expect($analysis['civicrm_probe']['source'] === 'civicrm' && $analysis['civicrm_probe']['target_collation'] === 'utf8mb4_unicode_ci', 'CiviCRM target followed the CMS');
};
$tests['the CMS target collation setting overrides the detected collation'] = function () {
  enableWordPress();
  $sources = (new CRM_Collationfix_Analyzer())->getSources();
  expect($sources['cms']['target_origin'] === 'cms' && $sources['civicrm']['target_origin'] === 'setting', 'Target origins wrong');
  Civi::$cmsTarget = 'utf8mb4_general_ci';
  expect((new CRM_Collationfix_Analyzer())->getTargetCollation('cms') === 'utf8mb4_general_ci', 'Setting ignored');
  expect((new CRM_Collationfix_Analyzer())->getTargetCollationOrigin('cms') === 'setting', 'Explicit setting not reported');
  Civi::$cmsTarget = 'civicrm';
  Civi::$target = 'utf8mb4_general_ci';
  $analyzer = new CRM_Collationfix_Analyzer();
  expect($analyzer->getTargetCollation('cms') === 'utf8mb4_general_ci' && $analyzer->getTargetCollationOrigin('cms') === 'same', 'CMS does not follow CiviCRM');
  expect(!preg_grep('/Illegal mix/', $analyzer->getCmsMessages()['notices']), 'Same collations reported as different');
  $value = 'civicrm';
  expect(CRM_Collationfix_Analyzer::validateCmsTargetCollation($value), 'civicrm rejected');
  Civi::$target = 'utf8mb4_unicode_ci';
  Civi::$cmsTarget = 'auto';
  contains('WordPress tables convert to utf8mb4_unicode_520_ci, CiviCRM tables to utf8mb4_unicode_ci', implode(' ', (new CRM_Collationfix_Analyzer())->getCmsMessages()['notices']));
  Civi::$cmsTarget = 'utf8mb4_bogus_ci';
  expect((new CRM_Collationfix_Analyzer())->getTargetCollation('cms') === 'utf8mb4_unicode_520_ci', 'Unsupported setting used');
  expect((new CRM_Collationfix_Analyzer())->getTargetCollation('logging') === 'utf8mb4_unicode_ci', 'Log tables do not follow CiviCRM');
  $value = 'auto';
  expect(CRM_Collationfix_Analyzer::validateCmsTargetCollation($value), 'auto rejected');
  $options = CRM_Collationfix_Analyzer::getCmsTargetCollationOptions();
  contains('WordPress', $options['auto']);
  contains('utf8mb4_unicode_520_ci', $options['auto']);
  contains('Same as the CiviCRM target collation (utf8mb4_unicode_ci)', $options['civicrm']);
  expect(array_slice(array_keys($options), 0, 2) === ['auto', 'civicrm'], 'Follow options not first');
};
$tests['CMS tables in their own database are qualified, and a CMS without a prefix leaves out the other groups'] = function () {
  enableWordPress('test_cms');
  $analysis = (new CRM_Collationfix_Analyzer())->analyze();
  expect(array_keys($analysis) === ['civicrm_probe', 'test_cms.wp_posts'], 'Unexpected tables: ' . implode(', ', array_keys($analysis)));
  contains("ALTER TABLE `test_cms`.`wp_posts`\n", $analysis['test_cms.wp_posts']['alter']);

  resetFixture();
  enableLogging('test_database');
  enableWordPress('test_database', '');
  CRM_Core_DAO::$cmsTables[] = ['Name' => 'civicrm_probe', 'Engine' => 'InnoDB', 'Collation' => 'utf8_unicode_ci', 'Row_format' => 'Dynamic'];
  CRM_Core_DAO::$cmsTables[] = ['Name' => 'log_civicrm_probe', 'Engine' => 'InnoDB', 'Collation' => 'utf8_unicode_ci', 'Row_format' => 'Dynamic'];
  $analyzer = new CRM_Collationfix_Analyzer();
  $sources = array_column($analyzer->analyze(), 'source', 'table');
  expect($sources === ['civicrm_probe' => 'civicrm', 'log_civicrm_probe' => 'logging', 'posts' => 'cms'], 'Groups mixed up: ' . json_encode($sources));
  contains('uses no table prefix', implode(' ', $analyzer->getCmsMessages()['notices']));
};
$tests['an unknown CMS prefix hides CMS tables in a shared database only'] = function () {
  CRM_Core_Config::$framework = 'WordPress';
  CRM_Core_Config::$ufDsn = 'mysql://cms@localhost/test_database';
  $analyzer = new CRM_Collationfix_Analyzer();
  $cms = $analyzer->getSources()['cms'];
  expect(!$cms['available'] && $cms['database'] === 'test_database', 'Unknown prefix treated as available');
  contains('Cannot read the WordPress table prefix', $cms['notice']);
  expect(array_keys($analyzer->getTables()) === ['civicrm_probe'], 'CMS tables listed without a prefix');

  CRM_Core_Config::$ufDsn = 'mysql://cms@localhost/test_cms';
  $cms = (new CRM_Collationfix_Analyzer())->getSources()['cms'];
  expect($cms['available'] && $cms['separate'], 'A separate CMS database was not listed whole');
};
$tests['an unreadable CMS database is reported rather than fatal'] = function () {
  enableWordPress('test_cms');
  CRM_Core_DAO::$failCmsStatus = TRUE;
  $analyzer = new CRM_Collationfix_Analyzer();
  expect(array_keys($analyzer->analyze()) === ['civicrm_probe'], 'Analysis failed with an unreadable CMS database');
  contains('Access denied to CMS database', implode(' ', $analyzer->getCmsErrors()));
};
$tests['queues pin each group\'s target and convert CMS tables to theirs'] = function () {
  enableWordPress();
  CRM_Core_DAO::$onAlter = function ($sql) {
    if (strpos($sql, 'wp_posts') !== FALSE) {
      CRM_Core_DAO::$cmsTables[0]['Collation'] = CRM_Core_DAO::$cmsColumns['wp_posts'][0]['Collation'] = 'utf8mb4_unicode_520_ci';
    }
  };
  $queue = CRM_Collationfix_Converter::buildQueue(['wp_posts']);
  Civi::$cmsTarget = 'utf8mb4_general_ci';
  expect($queue->items[0]->arguments[1] === ['civicrm' => 'utf8mb4_unicode_ci', 'cms' => 'utf8mb4_unicode_520_ci'], 'Targets not pinned: ' . json_encode($queue->items[0]->arguments[1]));
  CRM_Collationfix_Converter::convertTableTask(new CRM_Queue_TaskContext(), ...$queue->items[0]->arguments);
  contains('COLLATE utf8mb4_unicode_520_ci', alters()[0]);
  expect(end(CRM_Core_DAO::$events)['status'] === 'success', 'CMS conversion failed: ' . end(CRM_Core_DAO::$events)['message']);
};
$tests['confirmation groups tables and asks for a separate CMS database name'] = function () {
  enableWordPress('test_cms');
  $_POST = ['tables' => ['test_cms.wp_posts', 'civicrm_probe']];
  $form = new CRM_Collationfix_Form_Convert();
  $form->preProcess();
  $form->buildQuickForm();
  expect(array_keys($form->assigned['groups']) === ['civicrm', 'cms'], 'Groups missing');
  expect(array_keys($form->assigned['groups']['cms']['tables']) === ['test_cms.wp_posts'], 'CMS group wrong');
  expect($form->assigned['confirmFields']['confirm_cms_database']['database'] === 'test_cms', 'CMS database confirmation missing');
  $errors = CRM_Collationfix_Form_Convert::validateConfirmation(['confirm_database' => 'test_database'], [], $form);
  expect(isset($errors['confirm_cms_database']), 'Missing CMS database name accepted');
  expect(CRM_Collationfix_Form_Convert::validateConfirmation(['confirm_database' => 'test_database', 'confirm_cms_database' => 'test_cms'], [], $form) === TRUE, 'Correct names rejected');

  resetFixture();
  enableWordPress();
  $_POST = ['tables' => ['wp_posts']];
  $form = new CRM_Collationfix_Form_Convert();
  $form->preProcess();
  $form->buildQuickForm();
  expect(array_keys($form->assigned['confirmFields']) === ['confirm_database'], 'Shared CMS database confirmed twice');
};
$tests['a CMS connecting with utf8 is warned about'] = function () {
  enableWordPress('test_database', 'wp_', ['charset' => 'utf8']);
  contains("Once its tables are converted, set DB_CHARSET to 'utf8mb4' in wp-config.php.", implode(' ', (new CRM_Collationfix_Analyzer())->getCmsMessages()['warnings']));
  resetFixture();
  enableWordPress();
  expect((new CRM_Collationfix_Analyzer())->getCmsMessages()['warnings'] === [], 'utf8mb4 connection warned about');
};
$tests['Drupal 7 settings give the prefix, collation and utf8 connection'] = function () {
  CRM_Core_Config::$framework = 'Drupal';
  $GLOBALS['databases'] = ['default' => ['default' => ['database' => 'test_drupal', 'prefix' => ['default' => 'd7_', 'civicrm_contact' => '`test_database`.']]]];
  $cms = CRM_Collationfix_Cms::detect();
  expect($cms['label'] === 'Drupal' && $cms['database'] === 'test_drupal' && $cms['prefix'] === 'd7_', 'Drupal 7 settings misread');
  expect($cms['connection_charset'] === 'utf8' && $cms['collations'] === ['utf8mb4_general_ci'], 'Drupal 7 defaults wrong');
  $GLOBALS['databases']['default']['default'] += ['charset' => 'utf8mb4', 'collation' => 'utf8mb4_unicode_ci'];
  expect(CRM_Collationfix_Cms::detect()['collations'] === ['utf8mb4_unicode_ci', 'utf8mb4_general_ci'], 'Configured collation not preferred');
};
$tests['scope report and status check cover CMS tables'] = function () {
  enableWordPress();
  CRM_Core_DAO::$legacy = ['test_database' => [legacyRow('civicrm_probe'), legacyRow('wp_options', 'MyISAM'), legacyRow('wp_posts')]];
  $uncovered = (new CRM_Collationfix_Analyzer())->getUncoveredTables();
  expect(array_keys($uncovered) === ['wp_options'] && $uncovered['wp_options']['source'] === 'cms', 'Unexpected scope report: ' . implode(', ', array_keys($uncovered)));
  contains('MyISAM engine', $uncovered['wp_options']['reason']);
  expect(CRM_Collationfix_Analyzer::countCmsLegacyTables() === 1, 'CMS legacy count wrong');
};
$tests['group figures, database defaults and tables in no group'] = function () {
  enableWordPress();
  CRM_Core_DAO::$extraTables['test_database'] = [
    ['name' => 'civirule_rule', 'type' => 'BASE TABLE', 'engine' => 'InnoDB', 'collation' => 'utf8_general_ci', 'total_bytes' => 50, 'row_count' => 5],
    ['name' => 'civicrm_probe_fr_FR', 'type' => 'VIEW', 'engine' => NULL, 'collation' => NULL, 'total_bytes' => NULL, 'row_count' => NULL],
  ];
  CRM_Core_DAO::$schemata['test_database'] = ['charset' => 'utf8', 'collation' => 'utf8_general_ci'];
  $analyzer = new CRM_Collationfix_Analyzer();
  $analysis = $analyzer->analyze();
  $civicrm = $analyzer->getSourceStats('civicrm', $analysis);
  expect($civicrm['tables'] === 1 && $civicrm['views'] === 1 && $civicrm['needs_change'] === 1 && $civicrm['statuses']['legacy'] === 1, 'CiviCRM figures wrong: ' . json_encode($civicrm));
  $cms = $analyzer->getSourceStats('cms', $analysis);
  expect($cms['tables'] === 2 && $cms['engines'] === ['InnoDB' => 1, 'MyISAM' => 1] && $cms['analyzed'] === 1 && $cms['size_bytes'] === 600, 'CMS figures wrong: ' . json_encode($cms));
  $unassigned = $analyzer->getUnassignedTables();
  expect(array_keys($unassigned) === ['civirule_rule'] && $unassigned['civirule_rule']['is_legacy'], 'Tables in no group wrong');
  $defaults = $analyzer->getDatabaseDefaults('test_database');
  expect($defaults['collation'] === 'utf8_general_ci' && $defaults['is_legacy'], 'Database defaults wrong');
  expect($analyzer->getDatabaseDefaults('missing') === NULL, 'Unreadable database has defaults');
  expect($analyzer->getSourceOfKey('wp_posts') === 'cms' && $analyzer->getSourceOfKey('civirule_rule') === NULL, 'Key groups wrong');
};
$tests['API dry run filters by group and names each table\'s group'] = function () {
  enableWordPress();
  $result = civicrm_api3_collationfix_convert(['dry_run' => 1, 'source' => 'cms']);
  expect(array_keys($result['values']) === ['wp_posts'] && $result['values']['wp_posts']['source'] === 'cms', 'Group filter wrong');
  refuses(function () { civicrm_api3_collationfix_convert(['tables' => 'wp_posts', 'source' => 'cms']); });
  refuses(function () { civicrm_api3_collationfix_convert(['dry_run' => 1, 'source' => 'other']); });
};

$failed = 0;
foreach ($tests as $name => $test) {
  resetFixture();
  try {
    $test();
    echo "PASS: $name\n";
  }
  catch (Throwable $e) {
    $failed++;
    fwrite(STDERR, "FAIL: $name: {$e->getMessage()} ({$e->getFile()}:{$e->getLine()})\n");
  }
}
echo count($tests) . " tests, $failed failures\n";
exit($failed ? 1 : 0);
