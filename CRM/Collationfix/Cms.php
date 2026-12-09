<?php

use CRM_Collationfix_ExtensionUtil as E;

/**
 * Finds the CMS's own tables: which CMS CiviCRM runs on, the database its
 * tables are in, their table prefix, and the character set and collation the
 * CMS connects with and creates tables with.
 *
 * CiviCRM core does not expose the CMS table prefix, so it is read from the
 * CMS's own configuration, which is only there once the CMS is loaded (a
 * browser request, or cv/drush/wp-cli with the CMS bootstrapped).
 */
class CRM_Collationfix_Cms {

  /**
   * CIVICRM_UF values of the CMSes that have tables of their own, and their
   * names. Standalone has none.
   */
  const FRAMEWORKS = [
    'WordPress' => 'WordPress',
    'Drupal' => 'Drupal',
    'Drupal8' => 'Drupal',
    'Backdrop' => 'Backdrop',
    'Joomla' => 'Joomla',
  ];

  /**
   * Read the CMS configuration.
   *
   * @return array
   *   - framework: the CIVICRM_UF value
   *   - label: the CMS's name, or '' when it has no tables of its own
   *   - version: the CMS version, or ''
   *   - database: database the CMS tables are in, or NULL when unknown
   *   - prefix: their table prefix, or NULL when it cannot be read
   *   - connection_charset: character set the CMS connects with, or NULL
   *     when unknown
   *   - connection_collation: collation configured for the CMS connection,
   *     or NULL
   *   - collations: utf8mb4 collations the CMS creates its tables with, most
   *     preferred first; the first one the server supports is used
   *   - charset_setting: how to make the CMS connect with utf8mb4, or ''
   */
  public static function detect() {
    $config = CRM_Core_Config::singleton();
    $framework = (string) ($config->userFramework ?? '');
    $info = [
      'framework' => $framework,
      'label' => self::FRAMEWORKS[$framework] ?? '',
      'version' => '',
      'database' => NULL,
      'prefix' => NULL,
      'connection_charset' => NULL,
      'connection_collation' => NULL,
      'collations' => [],
      'charset_setting' => '',
    ];
    if ($info['label'] === '') {
      return $info;
    }

    try {
      switch ($framework) {
        case 'WordPress':
          $info = array_merge($info, self::readWordPress());
          break;

        case 'Drupal8':
          $info = array_merge($info, self::readDrupal8());
          break;

        case 'Drupal':
        case 'Backdrop':
          $info = array_merge($info, self::readDrupal7($framework));
          break;

        case 'Joomla':
          $info = array_merge($info, self::readJoomla());
          break;
      }
    }
    catch (Throwable $e) {
      // An unreadable CMS configuration leaves the prefix unknown; the
      // analysis then explains why the CMS tables are not listed.
    }

    // The database CiviCRM itself uses for CMS queries, when the CMS's own
    // configuration did not name one.
    if ($info['database'] === NULL && !empty($config->userFrameworkDSN)) {
      $dsn = DB::parseDSN(CRM_Utils_SQL::autoSwitchDSN($config->userFrameworkDSN));
      if (!empty($dsn['database'])) {
        $info['database'] = (string) $dsn['database'];
      }
    }

    try {
      if (isset($config->userSystem) && is_object($config->userSystem)) {
        $info['version'] = (string) $config->userSystem->getVersion();
      }
    }
    catch (Throwable $e) {
      // Version is informational only.
    }

    // Collation the CMS connection is configured with comes first, when it
    // is a non-binary utf8mb4 collation.
    $configured = (string) $info['connection_collation'];
    if (strpos($configured, 'utf8mb4_') === 0 && substr($configured, -4) !== '_bin') {
      array_unshift($info['collations'], $configured);
    }
    $info['collations'] = array_values(array_unique($info['collations']));
    return $info;
  }

  /**
   * WordPress: $wpdb, or the constants and $table_prefix of wp-config.php.
   *
   * @return array
   */
  protected static function readWordPress() {
    $wpdb = $GLOBALS['wpdb'] ?? NULL;
    $wpdb = is_object($wpdb) ? $wpdb : NULL;
    $prefix = NULL;
    // The base prefix covers every site of a multisite network (wp_2_*).
    if ($wpdb && isset($wpdb->base_prefix)) {
      $prefix = (string) $wpdb->base_prefix;
    }
    elseif (isset($GLOBALS['table_prefix']) && is_string($GLOBALS['table_prefix'])) {
      $prefix = $GLOBALS['table_prefix'];
    }
    $database = defined('DB_NAME') ? (string) constant('DB_NAME') : NULL;
    if ($database === NULL && $wpdb && !empty($wpdb->dbname)) {
      $database = (string) $wpdb->dbname;
    }
    $charset = $wpdb && !empty($wpdb->charset) ? (string) $wpdb->charset
      : (defined('DB_CHARSET') ? (string) constant('DB_CHARSET') : NULL);
    $collation = $wpdb && !empty($wpdb->collate) ? (string) $wpdb->collate
      : (defined('DB_COLLATE') && constant('DB_COLLATE') !== '' ? (string) constant('DB_COLLATE') : NULL);
    return [
      'prefix' => $prefix,
      'database' => $database !== '' ? $database : NULL,
      'connection_charset' => $charset,
      'connection_collation' => $collation,
      // Without DB_COLLATE, WordPress creates utf8mb4 tables with
      // utf8mb4_unicode_520_ci where the server has it.
      'collations' => ['utf8mb4_unicode_520_ci', 'utf8mb4_unicode_ci'],
      'charset_setting' => E::ts("set DB_CHARSET to 'utf8mb4' in wp-config.php"),
    ];
  }

  /**
   * Drupal 7 and Backdrop: the $databases array of settings.php.
   *
   * @param string $framework
   *
   * @return array
   */
  protected static function readDrupal7($framework) {
    $connection = $GLOBALS['databases']['default']['default'] ?? NULL;
    $info = [
      'collations' => ['utf8mb4_general_ci'],
      'charset_setting' => E::ts("add 'charset' => 'utf8mb4' and 'collation' => 'utf8mb4_general_ci' to the database settings in settings.php"),
    ];
    if (!is_array($connection)) {
      // Backdrop's simplified settings.php format.
      if ($framework === 'Backdrop' && isset($GLOBALS['database_prefix']) && is_string($GLOBALS['database_prefix'])) {
        $info['prefix'] = $GLOBALS['database_prefix'];
      }
      return $info;
    }
    $info['prefix'] = self::defaultPrefix($connection['prefix'] ?? '');
    $info['database'] = !empty($connection['database']) ? (string) $connection['database'] : NULL;
    // Drupal 7 connects with utf8 unless settings.php names utf8mb4.
    // Backdrop's default depends on its version, so it is only reported when
    // configured.
    $info['connection_charset'] = !empty($connection['charset']) ? (string) $connection['charset']
      : ($framework === 'Drupal' ? 'utf8' : NULL);
    $info['connection_collation'] = !empty($connection['collation']) ? (string) $connection['collation'] : NULL;
    return $info;
  }

  /**
   * Drupal 8 and later: the default connection's information.
   *
   * @return array
   */
  protected static function readDrupal8() {
    $info = [
      'collations' => ['utf8mb4_general_ci'],
      'charset_setting' => E::ts("set 'charset' => 'utf8mb4' in the database settings in settings.php"),
    ];
    $class = '\Drupal\Core\Database\Database';
    if (!class_exists($class)) {
      return $info;
    }
    $connection = $class::getConnectionInfo('default')['default'] ?? NULL;
    if (!is_array($connection)) {
      return $info;
    }
    $info['prefix'] = self::defaultPrefix($connection['prefix'] ?? '');
    $info['database'] = !empty($connection['database']) ? (string) $connection['database'] : NULL;
    $info['connection_charset'] = !empty($connection['charset']) ? (string) $connection['charset'] : 'utf8mb4';
    $info['connection_collation'] = !empty($connection['collation']) ? (string) $connection['collation'] : NULL;
    return $info;
  }

  /**
   * Joomla: the application configuration (configuration.php).
   *
   * @return array
   */
  protected static function readJoomla() {
    $info = [
      'collations' => ['utf8mb4_unicode_ci'],
      'charset_setting' => '',
    ];
    $config = NULL;
    $factory = '\Joomla\CMS\Factory';
    if (class_exists($factory)) {
      $config = $factory::getApplication()->getConfig();
    }
    elseif (class_exists('JFactory')) {
      $config = JFactory::getConfig();
    }
    if (!is_object($config)) {
      return $info;
    }
    $info['prefix'] = (string) $config->get('dbprefix');
    $database = (string) $config->get('db');
    $info['database'] = $database !== '' ? $database : NULL;
    return $info;
  }

  /**
   * The default table prefix from a Drupal-style prefix setting, which may
   * be an array of per-table prefixes (the CiviCRM Views integration).
   *
   * @param string|array $prefix
   *
   * @return string
   */
  protected static function defaultPrefix($prefix) {
    if (is_array($prefix)) {
      $prefix = $prefix['default'] ?? '';
    }
    return (string) $prefix;
  }

}
