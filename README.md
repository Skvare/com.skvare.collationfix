# Collation Fix — utf8mb4 Conversion Toolkit (com.skvare.collationfix)

Audits every `civicrm_*` InnoDB table in the CiviCRM database (and, while
detailed logging is enabled, its log tables, and the tables of the CMS it
runs on: WordPress, Drupal, Backdrop or Joomla) for legacy `utf8` /
`utf8mb3` collations, shows exactly what would change (per column), and
converts selected tables to `utf8mb4` through a queue with progress tracking
and a permanent audit log.

Tables still on 3-byte utf8 cannot store emoji or other 4-byte characters —
inserts fail with `Incorrect string value` errors. CiviCRM core ships a blunt
`System.utf8conversion` API; this extension is the careful, auditable
alternative:

* **Per-column fidelity** — preserves `_bin` collations (hash columns stay
  `utf8mb4_bin`), NULL/NOT NULL, defaults, `auto_increment`, and comments.
  Literal and expression defaults are told apart by how `SHOW CREATE TABLE`
  writes them, and literals and comments are escaped by the database
  connection, so quotes and backslashes survive unchanged.
  Backtick-quoted, ANSI-quoted and unquoted column names in `SHOW CREATE
  TABLE` are supported. If a required definition cannot be read or parsed,
  the table is marked **Blocked** and no ALTER is generated or executed.
* **Generated columns handled correctly** — redefined with their generation
  expression so they convert along with their base columns. (Skipping them
  leaves the table unable to accept 4-byte input.) The expression is read
  from `SHOW CREATE TABLE`, because MySQL 8's `information_schema` returns it
  with its quotes escaped a second time.
* **Dry run by default** — the analysis page never touches the database.
  Review the exact ALTER statement for every table before anything runs.
  Every statement names its database (`` `db`.`table` ``), so a downloaded
  file alters only those tables, whichever database the client has selected.
* **Clear statuses** — each table is marked *Legacy utf8* (still 3-byte),
  *Other collation* (utf8mb4 on another collation), *OK* (matches the
  target), *Out of scope* (uses another character set, such as latin1, which
  is not converted) or *Blocked*, with a separate *Warning* badge when there
  is something to read first. A legend on the analysis page explains them.
* **Pre-flight warnings** — large tables (lock duration), and indexes whose
  key would exceed the InnoDB limit once their columns take 4 bytes per
  character (the ALTER would fail). The limit accounts for row format,
  `innodb_large_prefix` and `innodb_page_size`.
  Composite keys include numeric, date, binary, ENUM and SET components;
  unknown or functional key parts produce a manual-verification warning.
* **Row format** — converted InnoDB tables move to `ROW_FORMAT=Dynamic`,
  except `Compressed` tables, which keep their compression.
* **One tab per table group** — *CiviCRM*, *CiviCRM logging* and the CMS
  (for example *WordPress*), each badged with the number of tables that
  need conversion. Each tab describes its database: name, whether it is
  the CiviCRM database or a separate one, default character set and
  collation, which tables are in the group, target collation, number of
  tables and views, size and rows, engines, table collations, a status
  breakdown, and tables in that database that belong to no group. All tabs
  are one form, so a table and its log table still convert in one run.
  `?source=cms` (or `logging`) opens a tab directly.
* **CMS tables** — see [CMS tables](#cms-tables).
* **Server context at a glance** — MySQL/MariaDB flavor and version, and
  the server and connection variables that matter for a safe conversion
  (`character_set_server`, `collation_server`, `character_set_connection`,
  `collation_connection`, `innodb_file_per_table`, `innodb_large_prefix`,
  `innodb_default_row_format`, `innodb_page_size`, `max_allowed_packet`)
  are shown on the analysis page, each with a help icon explaining what it
  means for the conversion. Database defaults are shown on each tab.
* **Detailed-logging tables** — while CiviCRM's detailed logging is enabled,
  the log tables are analyzed and converted too, in the same database or in
  the separate one named by `CIVICRM_LOGGING_DSN`. See
  [Detailed logging](#detailed-logging).
* **Scope report** — each tab lists the group's tables this tool doesn't
  convert that still use 3-byte utf8: non-InnoDB `civicrm_*` and CMS
  tables, log tables while logging is disabled or on an engine other than
  InnoDB or ARCHIVE, and `log_civicrm_*` tables left in the CiviCRM database
  when logging uses a separate one. Tables in no group (such as extension
  tables with another prefix) are listed too, but never converted.
* **Queue-based execution** — one table per task via `CRM_Queue` with a
  progress bar. A single large ALTER can still exceed a web request timeout;
  use the CLI for large tables and inspect any interrupted audit records.
  The target collation shown on the confirmation screen is pinned for the
  whole run, even if the setting changes while it is in progress.
  The confirmation screen saves the reviewed SQL and a schema fingerprint.
  Changes are checked before queue creation and again by each task; changed
  tables require a fresh review. Ordinary AUTO_INCREMENT counter movement
  does not invalidate the review. Existing queued tasks without a saved plan
  are refused and must be reviewed again.
* **Audit log** — every statement, its duration, before/after collation,
  outcome, and the operator are recorded in `civicrm_collationfix_log`.
  A `running` record is written before each ALTER and updated afterwards, so
  an interrupted request still leaves a trace. After each ALTER the table is
  re-analyzed; any column (or table default) still off the target collation,
  or a re-analysis that fails, marks the run as an error.
* **Command-line API** — `Collationfix.convert` converts one or more tables
  from `cv`, `drush` or `wp-cli`, so large tables are never cut off by a web
  request timeout. Same verification and audit log as the UI.
* **System status check** — warns on the CiviCRM status page while any
  table default or column remains on 3-byte utf8, counting log tables while
  detailed logging is enabled. CMS tables get a separate, lower-level
  notice, because they belong to the CMS.

Works with MySQL 5.7 / 8.x (`utf8_*` and `utf8mb3_*` collation names) and
MariaDB.

This is an [extension for CiviCRM](https://docs.civicrm.org/sysadmin/en/latest/customize/extensions/), licensed under [AGPL-3.0](LICENSE.txt).

## Requirements

* CiviCRM 5.75 or later.
* MySQL 5.7 / 8.x or MariaDB, with InnoDB tables.
* The CiviCRM database user needs the `ALTER` privilege on the CiviCRM
  database, and on the logging database if `CIVICRM_LOGGING_DSN` names a
  separate one. To convert CMS tables in their own database, it needs
  `ALTER` there too.
* Single-language and multilingual sites are both supported.

## Installation

Download the latest release from the
[releases page](https://github.com/Skvare/com.skvare.collationfix/releases)
(or `git clone` this repository) into your CiviCRM extensions directory,
then enable **Collation Fix - utf8mb4 Conversion Toolkit** at
**Administer → System Settings → Extensions**, or from the command line:

```sh
cv ext:enable com.skvare.collationfix
```

Enabling it creates one table, `civicrm_collationfix_log` (the audit log),
and does not change any other table. Uninstalling drops that table.

## Getting Started

After installing or updating the extension, clear CiviCRM's caches
(**Administer → System Settings → Cleanup Caches**, or `cv flush`), so new
settings such as the *CMS target collation* appear on the settings page.

1. Install and enable the extension (see [Installation](#installation)).
2. Go to **Administer → System Settings → Collation Fix (utf8mb4)** or visit
   `civicrm/admin/collationfix`.
3. Optionally pick the **target collation for CiviCRM and logging tables**
   (default `utf8mb4_unicode_ci`), and the **target collation for CMS
   tables** (default: the collation the CMS creates its tables with; or the
   same as CiviCRM's), at
   **Administer → System Settings → Collation Fix Settings**
   (`civicrm/admin/setting/collationfix`) or via the *change* link on each
   tab. The lists show the non-binary `utf8mb4` collations your server
   supports; `_bin` columns always become `utf8mb4_bin`.
4. Review each tab: its database details first, then expand any table to
   see the per-column diff and the exact ALTER statement. Warnings are
   shown for large tables and risky indexes, and again on the confirmation
   screen, which also lists tables whose ALTER will fail on the index key
   limit.
5. Select tables on any tab (CiviCRM and log tables start selected, CMS
   tables do not), then either click **Download selected as .sql** to run
   the statements manually, or **Review and convert selected tables**.
6. On the confirmation screen, which groups the tables by tab, type the
   database name, and the name of every separate logging or CMS database
   the selection alters, to enable execution. The conversion runs as a
   queue with a progress bar (log tables first, then CiviCRM, then CMS
   tables) and lands on the conversion log when done.

## Detailed logging

When detailed logging is enabled (**Administer → System Settings → Misc →
Logging**), triggers copy every change to a CiviCRM table into its log table,
`log_civicrm_*`. A table converted to utf8mb4 then passes 4-byte characters to
its trigger, and a log table still on utf8 rejects them: the whole save fails
with `Incorrect string value` (or, without strict SQL mode, the log stores
`?`). So a table is only fully converted once its log table is too.

* **Only while logging is enabled.** Log tables are listed and converted only
  while the `logging` setting is on. With logging off nothing writes to them;
  any still on utf8 are shown in the scope report instead, because they are
  reused if logging is turned on again.
* **Which tables.** The log tables CiviCRM itself knows about
  (`CRM_Logging_Schema`): `log_civicrm_*` plus those of tables added through
  `hook_civicrm_alterLogTables`. InnoDB and ARCHIVE log tables are converted;
  ARCHIVE tables keep their engine, and get a warning because their ALTER
  rewrites the whole table. To move them to InnoDB first, run
  `cv api System.updatelogtables forceEngineMigration=1`.
* **Separate logging database.** When `CIVICRM_LOGGING_DSN` names another
  database, its log tables are shown and passed as `database.table` (for
  example `civicrm_logs.log_civicrm_contact`) on the analysis page, in the
  downloaded SQL, in the API and in the audit log. Like CiviCRM core, the
  tool reaches that database through the CiviCRM connection, so the CiviCRM
  database user needs `ALTER` on it; without it the ALTER fails, changes
  nothing and is recorded as an error. The confirmation screen then also asks
  for the logging database name.
* **Convert both together.** Every table that needs conversion warns when
  its log table needs it too, and the confirmation screen lists selected
  tables whose log table is not selected. Log tables are always converted
  first, which is safe: a log table on utf8mb4 accepts everything a utf8
  table sends it. When a table and its log table are in the same run (UI
  queue or API call) and the log table fails, the table is left unchanged
  and recorded as an error; unrelated tables carry on.
* **Locking.** While a log table's ALTER runs, saves to the table it logs
  wait for it, because the trigger writes to the log table. Log tables are
  often the largest tables in the database; convert them from the command
  line, in a quiet period.

## CMS tables

CiviCRM shares its server, and often its database, with the CMS, whose own
tables (posts, users, options, plugin and module tables) need utf8mb4 just as
much. They are on the CMS tab, named after the CMS.

* **Where they are.** The CMS database and table prefix are read from the
  CMS's own configuration: `$wpdb` / `wp-config.php` for WordPress (the
  multisite base prefix, so `wp_2_*` tables are included), the `$databases`
  settings for Drupal 7 and Backdrop, the default connection for Drupal 8 and
  later, and the application configuration for Joomla. A Drupal prefix array
  (as used for the CiviCRM Views integration) uses its `default` entry.
  Without the CMS's configuration, the database from `CIVICRM_UF_DSN` is
  used.
* **Which tables.** InnoDB tables starting with the prefix. In the CiviCRM
  database the `civicrm_*` and log tables are always left to their own
  groups, even when the CMS has no prefix (its tab then says so, because
  extension tables with another prefix land on it too). A CMS in its own
  database with no prefix contributes every table there. Non-InnoDB CMS
  tables (often MyISAM on old WordPress sites) are listed in the tab's scope
  report but not converted.
* **Prefix unknown.** When the CMS is not loaded (for example `cv` without
  bootstrapping the CMS) and its tables share the CiviCRM database, the
  prefix cannot be read, so the tab explains that and lists no tables. Open
  the page in the browser, or run the API through `wp-cli` / `drush`.
* **Own target collation.** CMS tables convert to the *Target collation:
  CMS tables* setting. By default that is the collation the CMS creates its
  tables with, so tables it and its plugins or modules create later match:
  `utf8mb4_unicode_520_ci` for WordPress where the server has it (or
  `DB_COLLATE`), `utf8mb4_general_ci` for Drupal and Backdrop (or the
  configured `collation`), `utf8mb4_unicode_ci` for Joomla. The tab says
  where its target comes from, and notes when it differs from CiviCRM's.
* **One collation everywhere.** SQL that compares text columns of CMS and
  CiviCRM tables (a join, `WHERE`, `IN` or `UNION` on text) fails with
  *Illegal mix of collations* when their collations differ; joins on IDs
  are not affected, and a `COLLATE` clause on one side fixes a query. For
  one collation everywhere, choose *Same as the CiviCRM target collation*,
  convert the CMS tables (those already on another utf8mb4 collation show
  as *Other collation*), and configure the CMS to create tables with it
  (for WordPress, `DB_COLLATE` in `wp-config.php`), or tables its plugins
  create later will differ again.
* **Log tables** always use the CiviCRM target collation: CiviCRM creates
  each log table as a copy of the table it logs, so a separate setting would
  drift as soon as it creates one.
* **CMS connection.** The tab shows the character set the CMS connects
  with, and warns when it is not utf8mb4 (for example `DB_CHARSET` in
  `wp-config.php`, or Drupal 7 without `'charset' => 'utf8mb4'`): such a CMS
  still cannot save 4-byte characters after its tables are converted.
* **Opt-in.** CMS tables start unselected, the confirmation screen calls
  them out, and a CMS database of its own must be confirmed by name. Back up
  the CMS tables too. Like CiviCRM core's Views integration, the CMS
  database is reached through the CiviCRM connection, so it must be on the
  same server; a database the CiviCRM user cannot read is reported on the
  tab rather than failing the page.
* **Standalone** CiviCRM has no CMS tables and no CMS tab.

## Command Line

For large tables, convert from the command line instead of the browser. The
`Collationfix.convert` API (APIv3) runs the tables one after another in the
same process, with the same analysis, post-conversion verification and audit
log as the UI queue.

```sh
# Preview the ALTER statements without running them.
cv api Collationfix.convert tables=civicrm_contact,civicrm_activity dry_run=1

# Analyze every table (read-only), e.g. for monitoring.
cv api Collationfix.convert dry_run=1

# Convert. Pass --user so the audit log records who ran it.
cv --user=admin api Collationfix.convert tables=civicrm_contact,civicrm_activity

# Same API from drush (Drupal) or wp-cli (WordPress).
drush civicrm-api Collationfix.convert tables=civicrm_contact
wp civicrm api Collationfix.convert tables=civicrm_contact

# Analyze one group: civicrm, logging or cms. Use wp-cli or drush for CMS
# tables, so the CMS is loaded and its tables are found.
wp civicrm api Collationfix.convert dry_run=1 source=cms

# Name tables as the dry run lists them: bare in the CiviCRM database,
# "database.table" in a separate logging or CMS database.
wp civicrm api Collationfix.convert tables=wp_posts,wp_postmeta
wp civicrm api Collationfix.convert tables=wordpress.wp_posts,wordpress.wp_postmeta
cv api Collationfix.convert tables=civicrm_logs.log_civicrm_contact,civicrm_contact
```

* `tables` — one or more `civicrm_*` InnoDB tables, log tables while
  detailed logging is enabled, or InnoDB CMS tables, as a comma-separated
  string or an array. Tables in a separate logging or CMS database must be
  named `database.table` (for example `civicrm_logs.log_civicrm_contact`),
  just as the conversion form asks for that database's name: a bare name
  never selects a table there, and the error suggests the full name. Any
  table may be named `database.table`, so a script can qualify every name;
  results are keyed by the names a dry run lists. Required unless `dry_run`
  is set. Every name is checked before anything runs; an unknown name stops
  the whole call. Log tables are converted first, CMS tables last.
* `source` — with `dry_run`, analyze only one group: `civicrm`, `logging`
  or `cms`. Results name each table's group in `source`.
* `dry_run` — return each table's generated statement, columns and warnings
  without executing anything. Without `tables`, every table is analyzed.
  Results also include `blocked`, `errors`, and `schema_fingerprint`.
  Blocked tables have an empty statement and remain marked as needing work.
* All tables in one call convert to the target collation of their group,
  read at its start.
* If any table fails, the call returns an error (non-zero exit from `cv`)
  that still includes every table's result. The other tables are still
  converted, as in the UI queue.

**Take a database backup before converting.** Each ALTER rebuilds and locks
its table; large tables can take several minutes and will cause replication
lag on replicated setups.

## Interrupted browser conversions

If the queue request returns an empty, truncated or non-JSON response, the
runner pauses with the HTTP status, elapsed time and links to the audit log
and analysis. This avoids the core runner's secondary `Unexpected end of
JSON input` error. It does not remove web-server or proxy timeouts.

The ALTER may still be running, or may have completed after the browser lost
its response. Check the conversion log and database activity before starting
another run. A `running` audit record alone cannot tell you whether the query
is still active. Once no conversion is running, re-analyze and review the
remaining tables; use the command-line API above for long conversions.

To diagnose the original failure, inspect the browser Network entry for
`queue/ajax/runNext` (HTTP status, duration and response), and the PHP and
web-server logs at the same time. A timeout, a terminated PHP worker or a
lost connection can all prevent a usable response. The JavaScript error
alone does not identify which occurred. Raising PHP's execution limit alone
does not change PHP-FPM, web-server or proxy request limits.

## Scope / Known Issues

* Operates on tables whose names start with `civicrm_` in the database
  `CIVICRM_DSN` connects to, the detailed-logging tables while logging is
  enabled (see [Detailed logging](#detailed-logging)), and the CMS tables
  (see [CMS tables](#cms-tables)). Tables in no group, such as extension
  tables that use another prefix (e.g. CiviRules' `civirule_*`) beside a
  CMS with a prefix, are listed on their database's tab but not converted.
  Convert those separately if needed.
* Views are never listed or altered, including the `civicrm_<table>_<locale>`
  views (e.g. `civicrm_option_value_fr_FR`) that multilingual CiviCRM
  creates. A view's columns take their character set from its base table, so
  converting `civicrm_option_value` converts what its locale views return;
  they need no rebuild.
* Only analyzes `civicrm_*` tables using the `InnoDB` engine, and log tables
  using `InnoDB` or `ARCHIVE`; tables on other engines (e.g. `MyISAM`/`Aria`)
  are not converted, even if they are still on a legacy utf8 collation. They
  are listed in the analysis page's scope report.
* Assumes the default SQL mode handling of backslashes. Like CiviCRM core,
  its `LIKE 'civicrm\_%'` table filters find nothing under
  `NO_BACKSLASH_ESCAPES`.
* Converts the utf8 family only (`utf8`, `utf8mb3`, and normalizes other
  `utf8mb4_*` variants to the configured target collation); latin1 and
  other charsets are left untouched. Tables using them are marked *Out of
  scope* rather than *OK*, and such columns in a table that is converted
  are listed in its warnings.
* Schema conversion only — it does not repair mojibake or double-encoded
  data.
* Schema checks detect changes since review; they do not lock the schema
  between the final check and ALTER. Avoid concurrent schema migrations.
* Index-size checks are preflight warnings, not full DDL validation. Foreign
  key compatibility and unique-value collisions still need separate review.
* `NOT NULL` is not re-emitted on generated columns (MariaDB rejects the
  clause on generated columns); such columns are rare in CiviCRM schemas.

## Regression checks

Run `php tests/regression.php` from the extension directory. These standalone
tests simulate CiviCRM and database responses and never connect to a database.
They cover SQL parsing, blocked tables, schema drift, queue/form review state,
audit ordering, verification failures, API results, composite index sizes,
detailed-logging tables (logging on/off, separate logging database,
ARCHIVE log tables, conversion order, the scope report, and leaving a table
unchanged when its log table fails), CMS tables (WordPress in the CiviCRM
database and in its own, no prefix, unknown prefix, unreadable database, own
target collation pinned in the queue, connection warnings, Drupal 7
settings, database confirmation), tab figures, table statuses,
database-qualified statements, multilingual query rewriting and the
confirmation screen's warnings.
They complement, rather than replace, conversion tests on disposable MySQL
and MariaDB databases.

Run `php tests/queue-runner.php` and `node tests/queue-runner.js` for the
runner hook and response-handling checks. These do not connect to a database
or execute conversions.

## Support

Report bugs and request features in the
[issue queue](https://github.com/Skvare/com.skvare.collationfix/issues).
For paid support or help with a conversion, contact
[Skvare](https://skvare.com).

## Changelog

### Unreleased

* CMS tables: the tables of WordPress, Drupal, Backdrop or Joomla are
  analyzed and can be converted, in the CiviCRM database or their own, with
  their own target collation (by default the one the CMS creates tables
  with). They start unselected, and a CMS database of its own must be
  confirmed by name. See [CMS tables](#cms-tables).
* The analysis page has one tab per table group (CiviCRM, CiviCRM logging,
  the CMS), each describing its database: default character set and
  collation, tables and views, size, engines, collations, statuses, the
  group's out-of-scope tables and tables in no group.
* The confirmation screen groups the selected tables by tab. Runs convert
  log tables first, then CiviCRM tables, then CMS tables.
* `Collationfix.convert` accepts `database.table` for tables of the CiviCRM
  database too, and suggests the full name when a bare name is a table in a
  separate logging or CMS database.
* `Collationfix.convert` takes `source` to dry-run one group, and reports
  each table's group.
* The conversion log shows each table's group.
* New setting: *Target collation: CMS tables*, which can follow the CMS,
  follow the CiviCRM target collation, or name a collation. Each tab says
  where its target comes from, and the CMS tab notes when it differs from
  CiviCRM's. New status check notice for CMS tables still on utf8.

### 1.0.1 (2026-12-02)

* Multilingual sites: localized tables (for example `civicrm_option_value`,
  `civicrm_event`, `civicrm_custom_field`) and their log tables are now
  analyzed and converted. Previously CiviCRM's multilingual query rewriting
  pointed the schema reads at the locale views, so these tables were shown as
  *Blocked* ("Cannot read the schema").
* First public release: stable status, support link, license holder.

### 1.0.0 (2026-10-19)

* Initial release.
