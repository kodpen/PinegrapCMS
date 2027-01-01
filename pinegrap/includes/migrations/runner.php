<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

// The upgrade runner.
//
// install/index.php used to hold the version list, every upgrade function and the loop
// that ran them, in one 370 KB file. Three things went wrong with that on real sites, all
// of them seen on the same day:
//
//  - the version was written to config.version only after the step had been reported to
//    the browser, so a refresh in the wrong second left the schema changed and the number
//    unchanged;
//  - most steps were plain "ALTER TABLE ... ADD", so running them a second time died on
//    "Duplicate column" and db() answered every failure with exit();
//  - nothing stopped two requests from running the same steps at once.
//
// Together those turned one interrupted upgrade into a site that could never be upgraded
// again. This file replaces the loop. The version list lives in versions.php, every version
// that touches the database has a file of its own next to it (2026.2.5.php holds
// upgrade_to_2026_2_5()), the LiveSite-era steps live in legacy.php, and the loop below
// takes a lock, writes the version the moment a step returns, turns query failures into
// exceptions it can report, and treats "already there" as a note rather than a crash.
//
// It lives under includes/ rather than install/ because the install directory is sometimes
// removed from a server after installation; the schema history has to survive that.
//
// Loaded by install/index.php after functions.php. Every function here starts with
// install_ so the names cannot collide with the software's own.
if (!defined('INSTALL_OR_UPDATE')) {
	exit;
}

if (!defined('PG_FUNCTIONS_DIR')) {
	define('PG_FUNCTIONS_DIR', dirname(dirname(__DIR__)));
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/ini_set.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/install_language.php');

// ─── Disabled functions ──────────────────────────────────────────────────────
//
// Shared hosts strip functions from PHP with disable_functions, and the list is
// the host's, not ours: disk_free_space, ini_get_all, set_time_limit,
// ignore_user_abort, getmypid and even error_log turn up on it. Since PHP 8 a
// disabled function is an undefined function - function_exists() says false and
// a call throws an Error that @ does not silence. A site's first upgrade died on
// exactly that (disk_free_space in the pre-flight card), so nothing in this file
// calls one of those without asking first. Everything they would have given is
// optional: the answer without them is "unknown", never "stop".

function install_log($message) {

	if (function_exists('error_log')) {

		error_log('[pinegrap upgrade] ' . $message);

	}

}

// ─── Exceptions ──────────────────────────────────────────────────────────────

// Anything that stops a version from being applied.
class InstallUpgradeException extends Exception {
}

// A query that failed and could not be waved through as "already applied".
class InstallQueryException extends InstallUpgradeException {

	public $statement = '';

	public $errno = 0;

}

// Another upgrade holds the lock.
class InstallLockedException extends InstallUpgradeException {
}

// The version is not finished and continues in a new request. The steps of a version
// run in one request; a step that works through many tables, each taking a while (the
// engine conversions of 2026.4.8), stops when the time it was given is used up so the
// request does not run into the web server's limit, and the same version is run again
// from the top - every step is safe to repeat, and the work already done is skipped.
// $wait is how many seconds to let pass before that, when the step is waiting for
// something outside it (an ALTER another connection is still running).
class InstallPauseException extends InstallUpgradeException {

	public $wait = 0;

}

// ─── State ───────────────────────────────────────────────────────────────────

// Everything the runner knows while a run is going. 'active' is what db() looks at: while
// it is true a failed query is handed to install_query_failed() instead of output_error().
$install_runner = array(
	'active' => false,
	'version' => '',
	'notes' => array(),
	'told' => array(),
	'executed' => 0,
	'skipped' => 0,
	'lock_name' => '',
	'lock_handle' => null,
	'lock_file' => '',
	'guard' => false,
	'started' => 0,
	'pass_started' => 0,
	'pass_executed' => 0,
	'passes' => 0,
	'undone' => array(),
	'undone_version' => '',
);

// ─── Version list and migration files ────────────────────────────────────────

// The directory this file is in; every migration file is next to it.
function install_migrations_path() {

	return dirname(__FILE__);

}

// The version history, in the shape install/index.php has always used:
// array(array('number' => '2017.2'), array('number' => '2017.2.1'), ...)
function install_get_versions() {

	static $versions = null;

	if ($versions !== null) {

		return $versions;

	}

	$numbers = include install_migrations_path() . '/versions.php';

	$versions = array();

	foreach ((array) $numbers as $number) {

		$versions[] = array('number' => (string) $number);

	}

	return $versions;

}

// The key of a version number in the list, or false when it is not part of this package.
function install_version_key($number, $versions) {

	foreach ($versions as $key => $version) {

		if ($version['number'] == $number) {

			return $key;

		}

	}

	return false;

}

// The name of the function that applies a version.
function install_upgrade_function($number) {

	return 'upgrade_to_' . str_replace('.', '_', $number);

}

// The file that holds a version's step, or '' when the version has none (a code-only
// release, or a legacy version whose function lives in legacy.php).
function install_migration_file($number) {

	if (preg_match('/^\d{4}(\.\d+)*$/', $number) != 1) {

		return '';

	}

	$path = install_migrations_path() . '/' . $number . '.php';

	if (!is_file($path)) {

		return '';

	}

	return $path;

}

// Whether the step of a version is not on the server although the version has one, as an upload
// that stopped or skipped a file leaves it. A version without a file is a code-only release
// otherwise, so only the versions install_heavy_tables() names, or $stepped, are known to have one.
function install_step_missing($number, $stepped = array()) {

	if ((!isset(install_heavy_tables()[$number]) && !in_array($number, $stepped, true)) || (install_migration_file($number) !== '')) {

		return false;

	}

	install_include_legacy();

	return !function_exists(install_upgrade_function($number));

}

// What the operator does about a version's file that is missing or cut.
function install_step_file_text($number) {

	return lang(array(
		'string' => 'The file {var:1} did not reach the server whole. Upload it again from the software package into the same folder on the server, then start again.',
		'vars' => array('includes/migrations/' . $number . '.php')
	));

}

// Loads the file of a version. A syntax error in the file is a ParseError in PHP 7+, which
// is caught here and reported with the file and line, so a broken migration stops its own
// version and nothing else.
function install_load_migration($number) {

	$path = install_migration_file($number);

	if ($path == '') {

		return false;

	}

	try {

		include_once $path;

	} catch (Throwable $e) {

		throw new InstallUpgradeException(
			(($e instanceof ParseError) ? install_step_file_text($number) . ' ' : '')
				. basename($path) . ' ' . lang(array('string' => 'line {var:1}', 'vars' => $e->getLine())) . ': ' . $e->getMessage());

	}

	return true;

}

// The LiveSite-era functions, loaded once per run.
function install_include_legacy() {

	include_once install_migrations_path() . '/legacy.php';

}

// The ENGINE constant that the legacy steps put into their CREATE TABLE statements. Engine
// support arrived in MySQL 4.1; nobody runs anything older, but the constant is kept so
// the old statements keep working unchanged.
function install_define_engine() {

	if (defined('ENGINE')) {

		return;

	}

	$mysql_version = (string) db_value("SELECT VERSION()");

	$parts = explode('.', $mysql_version);

	$major = (int) $parts[0];

	$minor = isset($parts[1]) ? (int) $parts[1] : 0;

	if ((($major == 4) && ($minor >= 1)) || ($major >= 5)) {

		define('ENGINE', ' ENGINE=MyISAM');

	} else {

		define('ENGINE', '');

	}

}

// ─── Database server ─────────────────────────────────────────────────────────

// Why the server cannot hold the schema, or '' when it can (see pg_db_server_supported():
// MySQL 5.7 and MariaDB 10.2 are the oldest). Asked by the installation form, its connection
// test and before the first version of an upgrade, so an older server is turned away before
// a table is touched instead of stopping halfway with error 1071. $version_string is what the
// server reports; without it the connection of db() is asked.
function install_server_problem($version_string = null) {

	if (!function_exists('pg_db_server_version')) {

		return '';

	}

	if ($version_string === null) {

		if ((!class_exists('db')) || empty(db::$con)) {

			return '';

		}

		$version_string = (string) @mysqli_get_server_info(db::$con);

	}

	$server = pg_db_server_version($version_string);

	if (pg_db_server_supported($server)) {

		return '';

	}

	return lang(array(
		'string' => 'The database server is {var:1}. Pinegrap needs MySQL 5.7 or later, or MariaDB 10.2 or later: on an older server the upgrade stops with error 1071, Specified key was too long. Ask the host for a newer database server, then start again.',
		'vars' => $server['label']
	));

}

// ─── Notes ───────────────────────────────────────────────────────────────────

// A line about what a step did or did not do, kept per version. All of them stand under
// the message when the version stops: "config.waf_enabled already exists" is what tells an
// operator that the run they are looking at is a second run. $kind says whom it speaks to:
//   tell  a person: what is new or different. Folded under the result of an update that
//         went well (includes/install/told.php).
//   do    the operator, who has something to do, check or enter, or something was not
//         done: shown open under the result. Written through lang().
//   work  nobody after a run that went well: what was done to a table.
function install_note($text, $kind = 'tell') {

	global $install_runner;

	$version = ($install_runner['version'] != '') ? $install_runner['version'] : '-';

	if (!isset($install_runner['notes'][$version])) {

		$install_runner['notes'][$version] = array();

	}

	$install_runner['notes'][$version][] = $text;

	if ($kind !== 'work') {

		$install_runner['told'][$version][] = array((string) $text, ($kind === 'do') ? 'do' : 'tell');

	}

	install_progress_write();

}

function install_notes($version = '') {

	global $install_runner;

	if ($version == '') {

		return $install_runner['notes'];

	}

	return isset($install_runner['notes'][$version]) ? $install_runner['notes'][$version] : array();

}

// The notes of this request that speak to people: version => list of array(text, kind).
function install_told() {

	global $install_runner;

	return $install_runner['told'];

}

// ─── Schema probes ───────────────────────────────────────────────────────────
//
// Every probe asks by exact name. SHOW TABLES LIKE and SHOW COLUMNS LIKE are not used for
// that, because in a LIKE pattern the underscore is a wildcard: LIKE 'waf_log' would also
// match a table called wafXlog. WHERE Field = and information_schema compare the name.

function install_quote_name($name) {

	return '`' . str_replace('`', '``', $name) . '`';

}

function install_table_exists($table) {

	$count = db_value(
		"SELECT COUNT(*)
		FROM information_schema.TABLES
		WHERE
			(TABLE_SCHEMA = DATABASE())
			AND (TABLE_NAME = '" . e($table) . "')");

	return ((int) $count > 0);

}

function install_column_exists($table, $column) {

	if (!install_table_exists($table)) {

		return false;

	}

	$row = db_item("SHOW COLUMNS FROM " . install_quote_name($table) . " WHERE Field = '" . e($column) . "'");

	return (is_array($row) && (count($row) > 0));

}

// The definition of a column as SHOW COLUMNS reports it (Type, Null, Default...), or false.
function install_column_info($table, $column) {

	if (!install_table_exists($table)) {

		return false;

	}

	$row = db_item("SHOW COLUMNS FROM " . install_quote_name($table) . " WHERE Field = '" . e($column) . "'");

	return (is_array($row) && (count($row) > 0)) ? $row : false;

}

function install_index_exists($table, $index) {

	if (!install_table_exists($table)) {

		return false;

	}

	$row = db_item("SHOW INDEX FROM " . install_quote_name($table) . " WHERE Key_name = '" . e($index) . "'");

	return (is_array($row) && (count($row) > 0));

}

function install_table_engine($table) {

	$status = db_item("SHOW TABLE STATUS WHERE Name = '" . e($table) . "'");

	if (is_array($status) && isset($status['Engine'])) {

		return strtolower((string) $status['Engine']);

	}

	return '';

}

// ─── Schema steps ────────────────────────────────────────────────────────────
//
// Every step asks first and does the work only when it is not already done. Each returns
// true when it ran a statement and false when there was nothing to do, and leaves a note
// either way, so the screen can say "12 statements, 3 were already in place".

function install_ran($text) {

	global $install_runner;

	$install_runner['executed']++;

	install_note($text, 'work');

	return true;

}

function install_skipped($text) {

	global $install_runner;

	$install_runner['skipped']++;

	install_note($text, 'work');

	return false;

}

// Whether the site is past the versions that fill the visitor statistics. Then a rerun of
// the steps has to leave them alone: which page, product or article was viewed is kept
// nowhere else, and visits the retention job deleted cannot be counted again. The sign is a
// table 2026.4.1 brings, empty or not: an update cut before that version still gets its
// first rebuild.
function install_visitor_statistics_kept() {

	if (!install_table_exists('submitted_form_view_stats')) {

		return false;

	}

	$GLOBALS['install_runner']['skipped']++;

	install_note(lang('The visitor statistics are already in place, so they were left as they are.'));

	return true;

}

// ─── Steps that could not do their work ──────────────────────────────────────
//
// A step that lacks something it needs (a table, the site's key) does not fail its version:
// what is missing may only come once the version is in place. It is not "nothing to do"
// either. It calls install_undone() with its own name (__FUNCTION__) and what is missing;
// the result says so instead of calling the update complete, and the step is kept in the
// config_text row upgrade_undone until a run in which it no longer says it.

function install_undone($step, $text) {

	global $install_runner;

	$version = ($install_runner['undone_version'] != '') ? $install_runner['undone_version'] : $install_runner['version'];

	$install_runner['undone'][$step] = array('version' => (string) $version, 'text' => (string) $text);

	// The result names it among the steps left undone.
	install_note($text, 'work');

	return false;

}

// The steps kept from earlier runs: step => version and text. What is not of that shape is
// left out, as the names are called as functions.
function install_undone_kept() {

	$kept = array();

	foreach ((array) json_decode(install_place('upgrade_undone'), true) as $step => $entry) {

		if ((preg_match('/^upgrade_[0-9]+_[0-9a-z_]+$/', (string) $step) === 1) && is_array($entry) && isset($entry['version'], $entry['text']) && is_string($entry['version']) && is_string($entry['text'])) {

			$kept[$step] = array('version' => $entry['version'], 'text' => $entry['text']);

		}

	}

	return $kept;

}

// Runs the kept steps of the versions before $number, which their own version does not run
// again. A pass that paused among them runs them again from the first.
function install_undone_run($number) {

	global $install_runner;

	foreach (install_undone_kept() as $step => $entry) {

		if (version_compare($entry['version'], $number, '>=')) {

			continue;

		}

		install_load_migration($entry['version']);

		if (!function_exists($step)) {

			continue;

		}

		$install_runner['undone_version'] = $entry['version'];

		try {

			$step();

		} finally {

			$install_runner['undone_version'] = '';

		}

	}

}

// Writes down what $number left undone, before the version is written. A kept step of a
// later version waits for that version.
function install_undone_settle($number) {

	global $install_runner;

	$kept = install_undone_kept();

	$left = $install_runner['undone'];

	foreach ($kept as $step => $entry) {

		if (version_compare($entry['version'], $number, '>')) {

			$left[$step] = $entry;

		}

	}

	if (($left != $kept) && install_table_exists('config_text')) {

		install_place_keep('upgrade_undone', (count($left) > 0) ? json_encode($left) : '');

	}

}

// What the steps still to be done said is missing, for the result.
function install_undone_texts() {

	global $install_runner;

	$texts = array();

	foreach (array_merge($install_runner['undone'], install_undone_kept()) as $entry) {

		$texts[] = $entry['text'];

	}

	return array_values(array_unique($texts));

}

// What the request remembers of the schema (pg_schema_has()) and of the settings texts
// (pg_config_text()) no longer holds for a table a step changed: a step after it would take
// the table for missing.
function install_schema_changed($table) {

	if (function_exists('pg_schema_forget')) {

		pg_schema_forget($table);

	}

	if (($table === 'config_text') && function_exists('pg_config_texts_kept')) {

		$kept = &pg_config_texts_kept();

		$kept = array();

	}

}

// ALTER TABLE t ADD c <definition>. The definition may end in AFTER x / FIRST.
function install_add_column($table, $column, $definition) {

	if (install_column_exists($table, $column)) {

		return install_skipped(lang(array('string' => '{var:1} already exists', 'vars' => $table . '.' . $column)));

	}

	db("ALTER TABLE " . install_quote_name($table) . " ADD " . install_quote_name($column) . " " . $definition);

	install_schema_changed($table);

	return install_ran(lang(array('string' => '{var:1} added', 'vars' => $table . '.' . $column)));

}

// ALTER TABLE t ADD c1 d1, ADD c2 d2, ALGORITHM=INSTANT for the columns ($column =>
// $definition) the table does not have yet. INSTANT changes the table's definition and not
// its rows, so it takes a moment however large the table is: InnoDB on MySQL 8.0.12+ and
// MariaDB 10.3.2+, columns added last. Elsewhere (MyISAM, MySQL 5.7, MariaDB 10.2) the server
// refuses it rather than copy the table; then nothing has changed and the step decides
// whether a copy is affordable (install_add_column()). The wait for the table's metadata
// lock is bounded, so a long report on the table makes this return false instead of holding
// every visit up behind the waiting ALTER. True when the columns are there afterwards.
function install_add_columns_instant($table, $columns) {

	$missing = array();

	foreach ($columns as $column => $definition) {

		if (install_column_exists($table, $column)) {

			install_skipped(lang(array('string' => '{var:1} already exists', 'vars' => $table . '.' . $column)));

		} else {

			$missing[$column] = "ADD " . install_quote_name($column) . " " . $definition;

		}

	}

	if (count($missing) == 0) {

		return true;

	}

	if (!class_exists('db') || empty(db::$con)) {

		return false;

	}

	$previous_wait = 0;

	$previous = @mysqli_query(db::$con, "SELECT @@SESSION.lock_wait_timeout");

	if ($previous && ($row = mysqli_fetch_row($previous))) {

		$previous_wait = (int) $row[0];

	}

	@mysqli_query(db::$con, "SET SESSION lock_wait_timeout = 20");

	$done = @mysqli_query(db::$con, "ALTER TABLE " . install_quote_name($table) . " " . implode(', ', $missing) . ", ALGORITHM=INSTANT");

	$errno = $done ? 0 : (int) mysqli_errno(db::$con);

	$error = $done ? '' : (string) mysqli_error(db::$con);

	if ($previous_wait > 0) {

		@mysqli_query(db::$con, "SET SESSION lock_wait_timeout = " . $previous_wait);

	}

	if (!$done) {

		install_log($table . ': columns not added instantly, MySQL ' . $errno . ' ' . $error);

		return false;

	}

	install_schema_changed($table);

	foreach (array_keys($missing) as $column) {

		install_ran(lang(array('string' => '{var:1} added', 'vars' => $table . '.' . $column)));

	}

	return true;

}

// The same columns, instantly where the server can, otherwise all of them in one
// ALTER, so a large table is copied once and not once a column. The copy waits for
// the next pass when this one has used its time.
function install_add_columns($table, $columns) {

	if (install_add_columns_instant($table, $columns)) {

		return;

	}

	$missing = array();

	foreach ($columns as $column => $definition) {

		if (!install_column_exists($table, $column)) {

			$missing[$column] = "ADD " . install_quote_name($column) . " " . $definition;

		}

	}

	if (count($missing) == 0) {

		return;

	}

	if (install_pass_spent()) {

		install_pause(lang(array('string' => 'The column {var:1} follows in the next pass', 'vars' => $table . '.' . key($missing))));

	}

	db("ALTER TABLE " . install_quote_name($table) . " " . implode(', ', $missing));

	foreach (array_keys($missing) as $column) {

		install_ran(lang(array('string' => '{var:1} added', 'vars' => $table . '.' . $column)));

	}

}

// ALTER TABLE t ADD <definition>, where the definition names the index in full:
// "INDEX idx_type (type)", "UNIQUE KEY uniq_entry (a, b)", "FULLTEXT ft (body)".
function install_add_index($table, $index, $definition) {

	if (stripos($definition, $index) === false) {

		throw new InstallUpgradeException('install_add_index: the definition does not name the index ' . $index);

	}

	if (install_index_exists($table, $index)) {

		return install_skipped(lang(array('string' => 'index {var:1} already exists', 'vars' => $table . '.' . $index)));

	}

	db("ALTER TABLE " . install_quote_name($table) . " ADD " . $definition);

	return install_ran(lang(array('string' => 'index {var:1} added', 'vars' => $table . '.' . $index)));

}

// The full CREATE TABLE statement, run only when the table is missing. IF NOT EXISTS in the
// statement is fine but not needed.
function install_create_table($table, $statement) {

	if (install_table_exists($table)) {

		return install_skipped(lang(array('string' => 'table {var:1} already exists', 'vars' => $table)));

	}

	db($statement);

	install_schema_changed($table);

	return install_ran(lang(array('string' => 'table {var:1} created', 'vars' => $table)));

}

function install_drop_column($table, $column) {

	if (!install_column_exists($table, $column)) {

		return install_skipped(lang(array('string' => '{var:1} is already gone', 'vars' => $table . '.' . $column)));

	}

	db("ALTER TABLE " . install_quote_name($table) . " DROP " . install_quote_name($column));

	install_schema_changed($table);

	return install_ran(lang(array('string' => '{var:1} dropped', 'vars' => $table . '.' . $column)));

}

function install_drop_index($table, $index) {

	if (!install_index_exists($table, $index)) {

		return install_skipped(lang(array('string' => 'index {var:1} is already gone', 'vars' => $table . '.' . $index)));

	}

	db("ALTER TABLE " . install_quote_name($table) . " DROP INDEX " . install_quote_name($index));

	return install_ran(lang(array('string' => 'index {var:1} dropped', 'vars' => $table . '.' . $index)));

}

function install_drop_table($table) {

	if (!install_table_exists($table)) {

		return install_skipped(lang(array('string' => 'table {var:1} is already gone', 'vars' => $table)));

	}

	db("DROP TABLE " . install_quote_name($table));

	install_schema_changed($table);

	return install_ran(lang(array('string' => 'table {var:1} dropped', 'vars' => $table)));

}

// ALTER TABLE t MODIFY c <definition>. MODIFY is safe to repeat, so the only question is
// whether the column is there. Normally a missing column is an error, because a step that
// widens a column it expects to find has found a broken schema; a rename that already
// happened is the exception, and then $required is false.
function install_modify_column($table, $column, $definition, $required = true) {

	if (!install_column_exists($table, $column)) {

		if ($required) {

			throw new InstallUpgradeException(lang(array('string' => '{var:1} does not exist, so it cannot be changed', 'vars' => $table . '.' . $column)));

		}

		return install_skipped(lang(array('string' => '{var:1} does not exist, skipped', 'vars' => $table . '.' . $column)));

	}

	db("ALTER TABLE " . install_quote_name($table) . " MODIFY " . install_quote_name($column) . " " . $definition);

	install_schema_changed($table);

	return install_ran(lang(array('string' => '{var:1} changed', 'vars' => $table . '.' . $column)));

}

// ALTER TABLE t ALTER c DROP DEFAULT, only when the column has a default to drop. MySQL
// before 8.0.13 and MariaDB before 10.2 refuse the statement on a BLOB or TEXT column with
// error 1101 even though such a column can never have a default there, so the statement is
// only sent when information_schema reports one. A default of NULL on a nullable column is
// what the column does without a default, so it counts as none.
function install_drop_column_default($table, $column) {

	$row = db_item(
		"SELECT COLUMN_DEFAULT AS column_default, IS_NULLABLE AS is_nullable
		FROM information_schema.COLUMNS
		WHERE
			(TABLE_SCHEMA = DATABASE())
			AND (TABLE_NAME = '" . e($table) . "')
			AND (COLUMN_NAME = '" . e($column) . "')");

	if ((!is_array($row)) || (count($row) == 0)) {

		return install_skipped(lang(array('string' => '{var:1} does not exist, skipped', 'vars' => $table . '.' . $column)));

	}

	$default = $row['column_default'];

	if (($default === null) || ((strtoupper((string) $default) === 'NULL') && ($row['is_nullable'] == 'YES'))) {

		return install_skipped(lang(array('string' => '{var:1} has no default value', 'vars' => $table . '.' . $column)));

	}

	db("ALTER TABLE " . install_quote_name($table) . " ALTER " . install_quote_name($column) . " DROP DEFAULT");

	return install_ran(lang(array('string' => 'the default value of {var:1} was dropped', 'vars' => $table . '.' . $column)));

}

// ALTER TABLE t CHANGE old new <definition>. Done when the old name is there; when only
// the new name is there the rename already happened.
function install_rename_column($table, $old, $new, $definition) {

	if (!install_column_exists($table, $old)) {

		if (install_column_exists($table, $new)) {

			return install_skipped(lang(array('string' => '{var:1} was already renamed to {var:2}', 'vars' => array($table . '.' . $old, $new))));

		}

		throw new InstallUpgradeException(lang(array('string' => '{var:1} does not exist, so it cannot be changed', 'vars' => $table . '.' . $old)));

	}

	db("ALTER TABLE " . install_quote_name($table) . " CHANGE " . install_quote_name($old) . " " . install_quote_name($new) . " " . $definition);

	install_schema_changed($table);

	return install_ran(lang(array('string' => '{var:1} renamed to {var:2}', 'vars' => array($table . '.' . $old, $new))));

}

function install_rename_table($old, $new) {

	if (!install_table_exists($old)) {

		if (install_table_exists($new)) {

			return install_skipped(lang(array('string' => 'table {var:1} was already renamed to {var:2}', 'vars' => array($old, $new))));

		}

		throw new InstallUpgradeException(lang(array('string' => 'table {var:1} does not exist, so it cannot be renamed', 'vars' => $old)));

	}

	db("RENAME TABLE " . install_quote_name($old) . " TO " . install_quote_name($new));

	install_schema_changed($old);

	install_schema_changed($new);

	return install_ran(lang(array('string' => 'table {var:1} renamed to {var:2}', 'vars' => array($old, $new))));

}

// ALTER TABLE t ENGINE=x, only when the table is on another engine. The conversion cannot
// be resumed and is expensive to start over, so it is never repeated by accident.
function install_set_engine($table, $engine) {

	$current = install_table_engine($table);

	if ($current == '') {

		return install_skipped(lang(array('string' => 'table {var:1} does not exist, skipped', 'vars' => $table)));

	}

	if ($current == strtolower($engine)) {

		return install_skipped(lang(array('string' => 'table {var:1} is already {var:2}', 'vars' => array($table, $engine))));

	}

	db("ALTER TABLE " . install_quote_name($table) . " ENGINE=" . $engine);

	return install_ran(lang(array('string' => 'table {var:1} moved to {var:2}', 'vars' => array($table, $engine))));

}

// What the finished screen says about a table that stayed on MyISAM: openly a sentence of
// the kind 'do', or the table's name of the kind 'room' or 'refused'
// (includes/install/told.php joins the names of a kind into one line). A sentence of the
// kind 'tell' goes to the folded list.
function install_tell_left($text, $kind) {

	global $install_runner;

	$version = ($install_runner['version'] != '') ? $install_runner['version'] : '-';

	$install_runner['told'][$version][] = array((string) $text, $kind);

}

// ALTER TABLE t ENGINE=InnoDB through pg_innodb_convert_table() (includes/fn/innodb.php),
// which asks before it starts - the size limits in $options, an ALTER on the table still
// running from an earlier request, an earlier attempt that never finished - and answers
// every MySQL error as a result instead of an exception. The tables work on either engine,
// so a table that could not be moved is a note and never stops the version. Returns the
// result of the conversion, so the step can decide to pause on 'running' and 'busy'.
//
// A table whose move failed, or whose copy was cut (a server that stops on a full disk
// leaves that behind), is told openly: only the operator can move it afterwards. One left
// by design - over the size limits, too wide - is a line of the folded list with its reason.
function install_move_to_innodb($table, $options = array()) {

	global $install_runner;

	if (!function_exists('pg_innodb_convert_table')) {

		install_skipped(lang(array('string' => '{var:1} was left on MyISAM: {var:2}', 'vars' => array($table, 'includes/fn/innodb.php'))));

		return array('state' => 'unsupported', 'table' => $table, 'rows' => 0, 'bytes' => 0, 'seconds' => 0, 'errno' => 0, 'error' => '', 'running_seconds' => 0);

	}

	$result = pg_innodb_convert_table($table, $options);

	$text = pg_innodb_state_text($result);

	if ($result['state'] == 'converted') {

		install_ran($text);

	} elseif (($result['state'] == 'already') || ($result['state'] == 'missing')) {

		install_skipped($text);

	} else {

		install_skipped($text);

		if ($result['state'] == 'aborted') {

			install_tell_left($text, 'do');

		} elseif ($result['state'] == 'failed') {

			$no_room = in_array((int) $result['errno'], array(1021, 1114), true)
				|| (function_exists('pg_restore_disk_error') && pg_restore_disk_error($result['error']));

			install_tell_left($table, $no_room ? 'room' : 'refused');

		} elseif (($result['state'] != 'running') && ($result['state'] != 'busy')) {

			install_tell_left($text, 'tell');

		}

		install_log($install_runner['version'] . ' ' . $table . ' left on MyISAM (' . $result['state'] . ')'
			. (($result['errno'] > 0) ? ', MySQL ' . $result['errno'] . ' ' . $result['error'] : (($result['error'] != '') ? ', ' . $result['error'] : '')));

	}

	return $result;

}

// ─── Pausing a version ───────────────────────────────────────────────────────

// Seconds since the step function of the version began this pass.
function install_pass_seconds() {

	global $install_runner;

	if (empty($install_runner['pass_started'])) {

		return 0;

	}

	return microtime(true) - $install_runner['pass_started'];

}

// How long a pass may keep starting new work. IIS FastCGI ends a request after 90 s by
// default and most proxies in front of PHP after 60 s, whatever max_execution_time says.
// A single ALTER can still run past this - it cannot be cut in two - but once the budget
// is used up no new table is started in this request.
function install_pause_budget() {

	return 30;

}

// True once this pass has run a statement and used up its budget: a step about to start
// another ALTER that may copy a big table pauses (install_pause()) instead, so the copies
// of one version spread over several passes. Counted from the start of the pass, so the
// statements the earlier steps ran in it count too. A pass that has run nothing yet never
// answers true: the earlier steps count only work they did (install_ran()), which a later
// pass skips, so every pass gets at least one statement done and a version cannot pause
// for ever.
function install_pass_spent() {

	global $install_runner;

	return ((int) $install_runner['executed'] > (int) $install_runner['pass_executed'])
		&& (install_pass_seconds() >= install_pause_budget());

}

// True once a data walk that began at $since (install_pass_seconds() then) may end its
// pass: the budget is spent, and the walk had ten seconds of its own. Steps before it may
// have read past the budget already; without a share of its own the walk would then do one
// record a pass.
function install_slice_spent($since) {

	return (install_pass_seconds() >= install_pause_budget())
		&& ((install_pass_seconds() - $since) >= 10);

}

// Where a data step got to, in a config_text row: '' before it began. The place goes into
// a backup and comes back with it, so a restored database never skips a record, as a place
// in a file would. config_text is there from 11.0.48 on.
function install_place($name) {

	return install_table_exists('config_text') ? (string) db_value("SELECT value FROM config_text WHERE name = '" . e($name) . "'") : '';

}

// Keeps it, before the step pauses and when it is done. A write that fails stops the
// version (install_query_failed()): a step that pauses with no place kept never ends.
function install_place_keep($name, $value) {

	db("INSERT INTO config_text (name, value) VALUES ('" . e($name) . "', '" . e($value) . "') ON DUPLICATE KEY UPDATE value = VALUES(value)");

}

// Ends this pass of the version: the note says where it got to, and the loop runs the
// same version again, in a new request when the screen drives the upgrade one version at
// a time. Never returns.
function install_pause($note, $wait = 0) {

	install_note($note, 'work');

	$exception = new InstallPauseException($note);

	$exception->wait = (int) $wait;

	throw $exception;

}

// ─── The safety net under db() ───────────────────────────────────────────────
//
// functions.php calls this from db(), db_value(), db_values(), db_item() and db_items()
// when a query fails and the runner is active. It answers one question: can the failure be
// waved through as "already applied"? Only for schema statements, and only for the errors
// that mean the work was done before:
//
//   1050  table already exists          CREATE TABLE
//   1060  duplicate column name         ALTER ... ADD
//   1061  duplicate key name            ALTER ... ADD INDEX / KEY / UNIQUE
//   1091  can't DROP, does not exist    ALTER ... DROP COLUMN / INDEX
//   1146  table doesn't exist           DROP TABLE only
//
// Everything else - 1062 duplicate entry under a new UNIQUE key, 1054 unknown column, a
// syntax error, a lost connection - is a real failure and becomes an exception that the
// loop reports with the statement. Returns true to skip; never returns false while active.
function install_query_failed($query, $errno, $error) {

	global $install_runner;

	if (empty($install_runner['active'])) {

		return false;

	}

	$errno = (int) $errno;

	$head = preg_replace('/\s+/', ' ', trim(mb_substr($query, 0, 160)));

	$is_ddl = (preg_match('/^\s*(ALTER|CREATE|DROP)\b/i', $query) == 1);

	$is_drop_table = (preg_match('/^\s*DROP\s+TABLE\b/i', $query) == 1);

	$tolerated = array(1050, 1060, 1061, 1091);

	if ($is_ddl && (in_array($errno, $tolerated) || ($is_drop_table && ($errno == 1146)))) {

		$install_runner['skipped']++;

		install_note(lang(array('string' => 'already applied (MySQL {var:1}): {var:2}', 'vars' => array($errno, $head))), 'work');

		install_log($install_runner['version'] . ' skipped, MySQL ' . $errno . ' ' . $error . ' :: ' . $head);

		return true;

	}

	$exception = new InstallQueryException(lang(array('string' => 'MySQL error {var:1}: {var:2}', 'vars' => array($errno, $error))));

	$exception->statement = $head;

	$exception->errno = $errno;

	throw $exception;

}

// ─── Lock ────────────────────────────────────────────────────────────────────
//
// GET_LOCK is a session lock: it goes away with the connection, so a request that the web
// server killed cannot leave a stale lock behind. Where GET_LOCK is not available the
// fallback is flock() on a file under data/temp, which the operating system releases when
// the process ends.

function install_lock_marker_file() {

	return dirname(__FILE__) . '/../../data/temp/upgrade_running.json';

}

// The name of the upgrade lock. GET_LOCK names belong to the whole MySQL server, so the name
// carries the database and sites on one shared server do not wait for each other. A fresh
// installation has no config.php yet (DB_DATABASE is not defined there), so it asks the
// connection which database it is using; with the empty name it had before, every site being
// installed on the server at the same moment stopped with "Another upgrade is running".
function install_lock_name() {

	if (defined('DB_DATABASE')) {

		return 'pinegrap_upgrade_' . md5(DB_DATABASE . '@' . (defined('DB_HOST') ? DB_HOST : ''));

	}

	return 'pinegrap_upgrade_' . md5('install@' . db_value("SELECT DATABASE()"));

}

function install_acquire_lock() {

	global $install_runner;

	$name = '';

	// The runner is already active here, so a server without GET_LOCK answers with an
	// exception rather than a dead page, and the file lock takes over.
	$got = null;

	try {

		$name = install_lock_name();

		$got = db_value("SELECT GET_LOCK('" . $name . "', 0)");

	} catch (InstallQueryException $e) {

		$got = null;

	}

	if ($got === '1' || $got === 1) {

		$install_runner['lock_name'] = $name;

	} elseif ($got === '0' || $got === 0) {

		throw new InstallLockedException(install_lock_message());

	} else {

		// no GET_LOCK on this server, so fall back to a file lock
		$directory = dirname(install_lock_marker_file());

		if (!is_dir($directory)) {

			@mkdir($directory, 0755, true);

		}

		$file = $directory . '/upgrade.lock';

		$handle = @fopen($file, 'c');

		if (($handle === false) || (!flock($handle, LOCK_EX | LOCK_NB))) {

			if ($handle !== false) {

				fclose($handle);

			}

			throw new InstallLockedException(install_lock_message());

		}

		$install_runner['lock_handle'] = $handle;

		$install_runner['lock_file'] = $file;

	}

	$install_runner['started'] = time();

	@file_put_contents(install_lock_marker_file(), json_encode(array('started' => time(), 'pid' => (function_exists('getmypid') ? getmypid() : 0))), LOCK_EX);

}

function install_release_lock() {

	global $install_runner;

	if ($install_runner['lock_name'] != '') {

		$name = $install_runner['lock_name'];

		$install_runner['lock_name'] = '';

		try {

			db_value("SELECT RELEASE_LOCK('" . $name . "')");

		} catch (Throwable $e) {

			// the connection is gone, and with it the lock

		}

	}

	if ($install_runner['lock_handle']) {

		@flock($install_runner['lock_handle'], LOCK_UN);

		@fclose($install_runner['lock_handle']);

		$install_runner['lock_handle'] = null;

	}

	@unlink(install_lock_marker_file());

}

// Whether another connection holds the upgrade lock right now. Asked by the screen before
// it offers the start button, so an upgrade that a cron is running in the background is
// reported instead of being run into. The file lock cannot be asked without taking it, so
// on a server without GET_LOCK the marker file is the only hint.
function install_lock_is_held() {

	global $install_runner;

	$free = null;

	// outside a run a failed query is fatal, so the safety net is switched on for this one
	$was_active = !empty($install_runner['active']);

	$install_runner['active'] = true;

	try {

		$free = db_value("SELECT IS_FREE_LOCK('" . install_lock_name() . "')");

	} catch (Throwable $e) {

		$free = null;

	} finally {

		$install_runner['active'] = $was_active;

	}

	if (($free === '0') || ($free === 0)) {

		return true;

	}

	if (($free === '1') || ($free === 1)) {

		// the lock is free, so a marker that is still here was left by a killed process
		@unlink(install_lock_marker_file());

		return false;

	}

	// no GET_LOCK on this server: go by the marker, and do not trust it for longer than a day
	$marker = @json_decode((string) @file_get_contents(install_lock_marker_file()), true);

	if (is_array($marker) && !empty($marker['started']) && (((int) $marker['started'] + 86400) > time())) {

		return true;

	}

	return false;

}

// What to tell the person who ran into the lock. The marker says when the other run
// started; it can be stale when a process was killed, but then the lock itself is free and
// nobody reads this.
function install_lock_message() {

	$since = '';

	$marker = @json_decode((string) @file_get_contents(install_lock_marker_file()), true);

	if (is_array($marker) && !empty($marker['started'])) {

		$since = pg_install_short_time_text((int) $marker['started']);

	}

	if ($since != '') {

		return lang(array('string' => 'Another upgrade has been running since {var:1}. Wait for it to finish, then refresh this screen.', 'vars' => $since));

	}

	return lang('Another upgrade is running right now. Wait for it to finish, then refresh this screen.');

}

// ─── The last failed run ─────────────────────────────────────────────────────
//
// When a step fails, or the request dies under it, what happened is written to a small file
// next to the lock marker. The screen reads it the next time it is opened, so an
// administrator who comes back after a timeout sees where the last run stopped and why,
// and the button says "continue" rather than "start". The file goes away as soon as that
// version is applied.

function install_last_marker_file() {

	return dirname(__FILE__) . '/../../data/temp/upgrade_last.json';

}

function install_last_read() {

	$marker = @json_decode((string) @file_get_contents(install_last_marker_file()), true);

	if ((!is_array($marker)) || (empty($marker['version']))) {

		return null;

	}

	return array(
		'version' => (string) $marker['version'],
		'message' => isset($marker['message']) ? (string) $marker['message'] : '',
		'statement' => isset($marker['statement']) ? (string) $marker['statement'] : '',
		'time' => isset($marker['time']) ? (int) $marker['time'] : 0
	);

}

function install_last_write($version, $message, $statement = '') {

	$directory = dirname(install_last_marker_file());

	if (!is_dir($directory)) {

		@mkdir($directory, 0755, true);

	}

	@file_put_contents(install_last_marker_file(), json_encode(array(
		'version' => (string) $version,
		'message' => (string) $message,
		'statement' => (string) $statement,
		'time' => time()
	)), LOCK_EX);

}

function install_last_clear() {

	@unlink(install_last_marker_file());

}

// ─── Progress reporting ──────────────────────────────────────────────────────
//
// The install screen keeps a progress file that the browser polls; those functions live in
// install/index.php. The runner talks to them through these three hooks, and works without
// them (from the command line, or from a job) by writing to the error log instead.

function install_progress_write() {

	if (function_exists('write_install_progress_file')) {

		write_install_progress_file(false);

	}

}

function install_progress_running($number) {

	global $install_progress_running;

	$install_progress_running = $number;

	install_progress_write();

}

function install_progress_failed($number, $message, $statement = '') {

	global $install_progress_error, $install_progress_running;

	$install_progress_error = array('version' => $number, 'message' => $message, 'statement' => $statement);

	$install_progress_running = '';

	install_last_write($number, $message, $statement);

	install_log('failed at ' . $number . ': ' . $message . (($statement != '') ? ' :: ' . $statement : ''));

	if (function_exists('add_install_step')) {

		add_install_step(
			lang(array('string' => 'Version {var:1} failed', 'vars' => $number)),
			$message . (($statement != '') ? ' — ' . $statement : ''),
			'error');

	} else {

		install_progress_write();

	}

}

// A fatal error (memory, a timeout, a parse error outside the migration files) does not
// pass through the loop, so the shutdown function is what turns it into a reported failure
// instead of a screen that never moves again.
function install_register_shutdown_guard() {

	global $install_runner;

	if ($install_runner['guard']) {

		return;

	}

	$install_runner['guard'] = true;

	// Without it a fatal error is not reported as a failed step; the lock still
	// goes with the connection, and the next run picks up from the last version.
	if (function_exists('register_shutdown_function')) {

		register_shutdown_function('install_shutdown_guard');

	}

}

function install_shutdown_guard() {

	global $install_runner;

	if (empty($install_runner['active'])) {

		return;

	}

	$last = error_get_last();

	$message = lang('The upgrade stopped before it finished.');

	if (is_array($last) && in_array($last['type'], array(E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR, E_USER_ERROR, E_RECOVERABLE_ERROR))) {

		install_log('fatal error: ' . $last['message'] . ' (' . $last['file'] . ':' . $last['line'] . ')');

		$message = install_error_text($last['message']) . ' (' . basename($last['file']) . ':' . $last['line'] . ')';

	}

	$install_runner['active'] = false;

	install_progress_failed($install_runner['version'], $message);

	install_release_lock();

}

// ─── The loop ────────────────────────────────────────────────────────────────

function install_run_begin() {

	global $install_runner;

	$install_runner['active'] = true;

}

function install_run_end() {

	global $install_runner;

	$install_runner['active'] = false;

	$install_runner['version'] = '';

}

// A PHP message as the screen, data/temp/upgrade_last.json and the progress file show it:
// the first line only (a fatal error of an uncaught exception carries its stack trace), and
// the directory of the software and the one above it (the site) cut from every path, so
// /home/user/public_html/pinegrap/includes/fn/core.php reads includes/fn/core.php. The
// error log keeps the whole message.
function install_error_text($text) {

	$text = (string) $text;

	$cut = strpos($text, "\nStack trace:");

	if ($cut !== false) {

		$text = substr($text, 0, $cut);

	}

	$software = realpath(dirname(__FILE__) . '/../..');

	if ($software === false) {

		return trim($text);

	}

	// the software's directory before the site's, so its paths keep only what is inside it
	foreach (array($software, dirname($software)) as $root) {

		$root = rtrim(str_replace('\\', '/', $root), '/');

		if (strlen($root) < 2) {

			continue;

		}

		foreach (array($root, str_replace('/', '\\', $root)) as $spelling) {

			$text = str_replace(array($spelling . '/', $spelling . '\\'), '', $text);

		}

	}

	return trim($text);

}

// What a failed step is reported as: the message, and for a query failure the statement.
function install_describe_error($e) {

	$description = array('message' => install_error_text($e->getMessage()), 'statement' => '');

	if ($e instanceof InstallQueryException) {

		$description['statement'] = $e->statement;

		// The server names a table or a record file; what the operator has to do is make room.
		if (function_exists('pg_restore_disk_error') && pg_restore_disk_error($description['message'])) {

			$description['message'] = lang('The database server could not write: its disk, or the space your hosting gives the database, is most likely full. Nothing is lost. Make room, then start the upgrade again; it goes on from this version.') . ' ' . $description['message'];

		}

	} elseif (!($e instanceof InstallUpgradeException)) {

		// a PHP error inside a step: say where
		$description['message'] .= ' (' . basename($e->getFile()) . ':' . $e->getLine() . ')';

	}

	return $description;

}

// Whether a run given a deadline (microtime) has reached it; a deadline of 0 never is.
function install_run_deadline_passed($deadline, $now = null) {

	if ((float) $deadline <= 0) {

		return false;

	}

	return ((($now === null) ? microtime(true) : (float) $now) >= (float) $deadline);

}

// The key to start from once the lock is held: the version config.version holds when it
// is a later version of the list than $from_key, else $from_key. Only ever forward: a
// number the list does not hold, an earlier one (a database from before 5.5.0, whose
// steps do not write it) or a read that fails keep the key the caller worked out.
function install_locked_from_key($versions, $from_key) {

	try {

		$stored = db_value("SELECT version FROM config LIMIT 1");

	} catch (Throwable $e) {

		return $from_key;

	}

	if ((!is_string($stored)) || ($stored === '')) {

		return $from_key;

	}

	$key = install_version_key($stored, $versions);

	return (($key !== false) && ($key > $from_key)) ? $key : $from_key;

}

// Applies every version after $from_key, in order.
//
// $options:
//   'stream'  bool  report every applied version with add_install_step()
//   'one'     bool  apply only the next version and return (the screen drives the loop)
//   'deadline' float microtime after which no further version is started, and a version
//                    that pauses ends the run as with 'one' (the installation screen posts
//                    its form again and the run goes on from config.version); 0 for none
//
// Returns array(
//   'ok'        => bool      false when a version failed
//   'applied'   => array     the numbers that were written to config.version
//   'steps'     => array     one entry per applied version: number, touched (it had an
//                            upgrade function), detail, executed, skipped, seconds, notes
//   'failed'    => string    the version that failed, or ''
//   'error'     => string    what went wrong
//   'statement' => string    the statement that failed, when it was a query
//   'done'      => bool      the database is now at the last version of the package
//   'next'      => string    the next version to apply, when not done
//   'locked'    => bool      another run held the lock; nothing was done
//   'last'      => array     what the previous run left behind (see install_last_read()),
//                            when it stopped at the version this run started with
//   'paused'    => bool      'one' or a passed 'deadline': the version paused (InstallPauseException) and was
//                            not written; 'next' is the same version, to be run again
//   'wait'      => int       seconds to let pass before that request
//   'paused_note' => string  where the version got to
//   'undone'    => array     what the steps that could not do their work said is missing
//                            (install_undone())
// )
//
// Without 'one' a version that pauses is run again in the same request, after its wait,
// up to 720 times; the screen that drives the upgrade one version at a time sends a new
// request instead, so no single request has to carry the whole version.
//
// The version is written to config.version the moment a step returns and before anything
// is sent to the browser. Every step is expected to be safe to run twice, so after a
// failure the right thing to do is simply to run the upgrade again.
function install_run_upgrades($versions, $from_key, $options = array()) {

	global $install_runner;

	$stream = !empty($options['stream']);

	$one = !empty($options['one']);

	$deadline = isset($options['deadline']) ? (float) $options['deadline'] : 0.0;

	$result = array(
		'ok' => true,
		'applied' => array(),
		'steps' => array(),
		'failed' => '',
		'error' => '',
		'statement' => '',
		'done' => false,
		'next' => '',
		'locked' => false,
		'last' => null,
		'paused' => false,
		'wait' => 0,
		'paused_note' => '',
		'undone' => array(),
	);

	// what the previous run said before it stopped, if it stopped at the version that is next
	$last = install_last_read();

	if (($last !== null) && (isset($versions[$from_key + 1])) && ($last['version'] == $versions[$from_key + 1]['number'])) {

		$result['last'] = $last;

	}

	// A server the schema cannot be built on is turned away before the first version.
	$server_problem = isset($versions[$from_key + 1]) ? install_server_problem() : '';

	if ($server_problem != '') {

		$number = $versions[$from_key + 1]['number'];

		install_progress_failed($number, $server_problem);

		$result['ok'] = false;

		$result['failed'] = $number;

		$result['error'] = $server_problem;

		return $result;

	}

	// From here on a failed query is an exception, not a dead page.
	install_run_begin();

	try {

		install_acquire_lock();

	} catch (InstallLockedException $e) {

		install_run_end();

		$result['ok'] = false;

		$result['locked'] = true;

		$result['error'] = $e->getMessage();

		return $result;

	}

	// The caller read config.version before it had the lock; another request may have
	// applied versions since and let the lock go. The run starts from what is held now.
	$locked_key = install_locked_from_key($versions, $from_key);

	if ($locked_key != $from_key) {

		$from_key = $locked_key;

		$result['last'] = (($last !== null) && (isset($versions[$from_key + 1])) && ($last['version'] == $versions[$from_key + 1]['number'])) ? $last : null;

	}

	// A closed browser tab must not stop a step halfway through; the lock says so on screen.
	if (function_exists('ignore_user_abort')) {

		pg_ignore_user_abort(true);

	}

	if (function_exists('set_time_limit')) {

		pg_time_limit(0);

	}

	install_register_shutdown_guard();

	// The steps are written for a session without strict mode: the LiveSite-era ones give
	// TEXT columns a DEFAULT '' and DATE columns a zero date, which the default sql_mode of
	// MySQL 5.7 and later refuses (errors 1101 and 1067). Every caller sets this already;
	// the runner does not rely on it.
	if (class_exists('db') && (!empty(db::$con))) {

		@mysqli_query(db::$con, "SET SESSION sql_mode = 'NO_ENGINE_SUBSTITUTION'");

	}

	install_define_engine();

	install_include_legacy();

	$key_5_5_0 = install_version_key('5.5.0', $versions);

	$last_key = count($versions) - 1;

	$current_key = $from_key;

	try {

		foreach ($versions as $key => $version) {

			if ($key <= $from_key) {

				continue;

			}

			$number = $version['number'];

			$install_runner['version'] = $number;

			$install_runner['executed'] = 0;

			$install_runner['skipped'] = 0;

			$install_runner['passes'] = 0;

			install_progress_running($number);

			$started = microtime(true);

			$has_function = false;

			$pause = null;

			try {

				if (install_step_missing($number, isset($options['stepped']) ? $options['stepped'] : array())) {

					throw new InstallUpgradeException(install_step_file_text($number));

				}

				install_load_migration($number);

				$function = install_upgrade_function($number);

				$has_function = function_exists($function);

				if ($has_function || (count(install_undone_kept()) > 0)) {

					// A pass ends either with the step returning or with a pause. The
					// counters are not reset between passes, so the version's total
					// is what the screen reports.
					do {

						$paused = false;

						$install_runner['pass_started'] = microtime(true);

						$install_runner['pass_executed'] = $install_runner['executed'];

						$install_runner['undone'] = array();

						try {

							install_undone_run($number);

							if ($has_function) {

								$function();

							}

						} catch (InstallPauseException $e) {

							if (($one) || (install_run_deadline_passed($deadline))) {

								$pause = $e;

								break;

							}

							$install_runner['passes']++;

							// thrown from here it is a failure of the version, reported below
							if ($install_runner['passes'] > 720) {

								throw new InstallUpgradeException(lang(array('string' => 'the version paused too many times: {var:1}', 'vars' => array($e->getMessage()))));

							}

							if (($e->wait > 0) && function_exists('sleep')) {

								sleep(min((int) $e->wait, 10));

							}

							$paused = true;

						}

					} while ($paused);

				}

				// The version is written here, before any output, so a browser that goes
				// away while the step is reported cannot leave the schema ahead of the
				// number. Inside the try: a write that fails (the connection went away
				// under a long step) is this version's failure, reported like any other,
				// and the version runs again next time.
				if ($pause === null) {

					install_undone_settle($number);

					if ($key === $last_key) {

						install_refresh_statistics();

					}

				}

				if (($pause === null) && (($key_5_5_0 === false) || ($key >= $key_5_5_0))) {

					db("UPDATE config SET version = '" . e($number) . "'");

				}

			} catch (Throwable $e) {

				$description = install_describe_error($e);

				install_progress_failed($number, $description['message'], $description['statement']);

				$result['ok'] = false;

				$result['failed'] = $number;

				$result['error'] = $description['message'];

				$result['statement'] = $description['statement'];

				break;

			}

			// Paused: the version is not written, and the screen asks for it again.
			if ($pause !== null) {

				$result['paused'] = true;

				$result['next'] = $number;

				$result['wait'] = (int) $pause->wait;

				$result['paused_note'] = $pause->getMessage();

				// The version is moving again, so what an earlier run left at it is
				// no longer where it stands; a new failure writes its own.
				if (($last !== null) && ($last['version'] == $number)) {

					install_last_clear();

				}

				break;

			}

			$current_key = $key;

			$result['applied'][] = $number;

			// a failure the previous run left at this version is history now
			if (($last !== null) && ($last['version'] == $number)) {

				install_last_clear();

			}

			$detail = '';

			if ($has_function) {

				$detail = pg_install_schema_note($number);

				$counts = $install_runner['executed'] + $install_runner['skipped'];

				if ($counts > 0) {

					$detail .= ' · ' . lang(array('string' => '{var:1} statements', 'vars' => $counts));

					if ($install_runner['skipped'] > 0) {

						$detail .= ', ' . lang(array('string' => '{var:1} were already in place', 'vars' => $install_runner['skipped']));

					}

				}

			}

			$result['steps'][] = array(
				'number' => $number,
				'touched' => $has_function,
				'detail' => $detail,
				'executed' => $install_runner['executed'],
				'skipped' => $install_runner['skipped'],
				'seconds' => round(microtime(true) - $started, 1),
				'notes' => install_notes($number)
			);

			if ($has_function && $stream && function_exists('add_install_step')) {

				add_install_step(lang(array('string' => 'Version {var:1}', 'vars' => $number)), $detail);

			}

			if ($one) {

				break;

			}

			// Out of time: the version just written stands, and the next request starts
			// from it.
			if (($key < $last_key) && (install_run_deadline_passed($deadline))) {

				break;

			}

		}

	} finally {

		install_run_end();

		install_release_lock();

	}

	install_progress_running('');

	$result['undone'] = $result['ok'] ? install_undone_texts() : array();

	// a paused run has already said which version is next: the one that paused
	if ($result['paused']) {

		$result['done'] = false;

	} elseif ($result['ok'] && ($current_key >= $last_key)) {

		$result['done'] = true;

		install_last_clear();

		// what pg_schema_has() remembered was about the schema before this run
		if (function_exists('pg_schema_cache_clear')) {

			pg_schema_cache_clear();

		}

		// Cloudflare keeps the old version's scripts and styles until it is purged,
		// when the site is connected and the switch of Cloudflare Tools is on. A
		// refusal is written to the Site Log and stops nothing.
		if (function_exists('pg_cloudflare_purge_with_pinegrap')) {

			$cloudflare_purge = pg_cloudflare_purge_with_pinegrap();

			if (is_array($cloudflare_purge) && !$cloudflare_purge['ok'] && function_exists('log_activity')) {

				log_activity(lang(array('string' => 'Cloudflare cache could not be cleared: {var:1}', 'vars' => array($cloudflare_purge['reason']))), 'SYSTEM');

			}

		}

		// Every site has its own key. Last of what runs with the old one: the values
		// sealed again here do not open in this request any more.
		if (function_exists('pg_encryption_key_first_update')) {

			// The version is in place: nothing here may turn the update into a failed one.
			try {

				$first_key = pg_encryption_key_first_update(install_pass_seconds() >= install_pause_budget());

			} catch (Throwable $e) {

				$first_key = 'failed';

				error_log('Pinegrap: the first encryption key: ' . $e->getMessage());

			}

			if ($first_key === 'written') {

				install_note(lang('The site was given its own encryption key.'));

			} elseif ($first_key !== 'has_key') {

				install_note(lang('The site has no encryption key yet. System Status says what to do.'), 'do');

				if (count($result['undone']) > 0) {

					$result['undone'][] = lang('The site has no encryption key yet. System Status says what to do.');

				}

			}

		}

		// the site no longer has to say that an update is waiting, and the next check
		// starts from a clean slate so the messages for the new version arrive
		db("UPDATE config SET software_update_available = '0'");

		db("UPDATE config SET last_software_update_check_timestamp = 0");

	} elseif (isset($versions[$current_key + 1])) {

		$result['next'] = $versions[$current_key + 1]['number'];

	}

	return $result;

}

// Reads the statistics of every InnoDB table anew, once the last version's steps are done.
// An ALTER that copies a table leaves it without any (MariaDB), and the server counts again only
// after a tenth of its rows changed: until then a query over such a table may read it whole
// although an index fits. ANALYZE reads a few pages of each index, whatever the table's size.
// Before the version is written, so a run cut here does it again; a refusal stops nothing.
function install_refresh_statistics() {

	try {

		$tables = (array) db_values("SELECT TABLE_NAME FROM information_schema.TABLES
			WHERE (TABLE_SCHEMA = DATABASE()) AND (TABLE_TYPE = 'BASE TABLE') AND (ENGINE = 'InnoDB')
			ORDER BY TABLE_NAME");

		foreach (array_chunk($tables, 50) as $chunk) {

			db_values("ANALYZE TABLE " . implode(', ', array_map('install_quote_name', $chunk)));

		}

	} catch (Throwable $e) {

		error_log('Pinegrap: the statistics of the tables: ' . $e->getMessage());

	}

}

// ─── Before the upgrade starts ───────────────────────────────────────────────
//
// The screen shows these checks above the start button. None of them stops the upgrade;
// they say what is likely to go wrong on this server before it does, which is when the
// administrator can still do something about it: take a backup, wait for the other run,
// ask the host for a privilege.

// The versions whose steps rewrite a table that grows with the traffic of the site. Adding
// a column or an index to a table with millions of rows, or moving it to another engine,
// is the one kind of step that can run longer than a web server allows a request to take.
function install_heavy_tables() {

	return array(
		'2026.1.2' => array('visitors'),
		'2026.2.5' => array('visitors'),
		'2026.3.4' => array('visitors'),
		'2026.3.6' => array('visitors'),
		'2026.3.8' => array('visitors'),
		// 2026.4.4 rewrites `user` eight times (a column, the engine conversion,
		// the password column, three more columns, a unique index and a whole
		// table UPDATE), `products` four times and `product_groups` three. None
		// of them grows with page views the way `visitors` does, but they grow
		// with the membership and the catalogue, and a shop with a large one
		// pays for every pass.
		//
		// `orders` joins them for the external API's incremental sync index on
		// order_date. It is the table that grows fastest on a working shop, and
		// adding an index to it is a full pass on every server that does not
		// support an in-place ALTER.
		// `page` and `style` carry the LONGTEXT page trees and generated HTML, so
		// a copy-rebuild ALTER on them is slow on a big site; `notifications` is
		// read whole by the notification_reads backfill.
		// `files` takes two columns and an index for the documents the ERP keeps
		// (4.65); it is a MyISAM table on older installations, rebuilt whole.
		'2026.4.4' => array('user', 'products', 'product_groups', 'orders', 'page', 'style', 'notifications', 'files'),
		// 2026.4.8 adds six columns and an index to `email_recipients` for the
		// campaign job's retries (8.30). It keeps one row per recipient of
		// every campaign ever sent, and on MyISAM each ALTER copies it whole.
		// It also moves the remaining MyISAM tables to InnoDB; a conversion
		// copies the table whole. These are the ones that grow with orders,
		// mail, form entries, the catalogue and the pages. A table over the
		// step's limit is not converted by the upgrade at all; it is left for
		// the Database Engine screen. perf_stats (up to PERF_MONITOR_MAX_ROWS
		// rows) and perf_log take the query count columns (8.15).
		'2026.4.8' => array('orders', 'order_items', 'log', 'email_recipients', 'contacts', 'form_data', 'comments', 'notifications', 'products', 'product_groups', 'search_items', 'page', 'style', 'perf_stats', 'perf_log'),
		// 2026.11.0 adds products.compare_at_price (11.0.2), style.style_meta_tags
		// and page.page_meta_tags (11.0.3), page.publish_at and page.unpublish_at
		// with an index each (11.0.17), the review columns of `comments` and the
		// rating of `products` (11.0.14), order_items.tax_rate (11.0.59), and
		// comments.parent_id with two indexes for replies (11.0.31). Where
		// the server cannot add a column in place, the catalogue, the comments,
		// the tables holding the page trees and the order lines are copied whole;
		// on a table still on MyISAM every added index copies it too.
		// contacts.iys_email_status (11.0.39) copies the contact list where
		// it cannot be added in place. ship_tos.district (11.0.134) copies the
		// recipients, one or more rows per order. contacts_contact_groups_xref
		// .source with its index (11.0.155) copies every group membership.
		// forms.order_id, paid_at and idx_order_id (11.0.158) copy the
		// submitted form records. orders.stock_location_id (11.0.162) and
		// orders.charged_currency and charged_rate (11.0.283) copy the
		// orders. shipping_tracking_numbers takes nine columns, a unique
		// key and two passes over its rows (11.0.20), one row per parcel;
		// user.user_disabled_at (11.0.160) copies the membership; the storage
		// columns of `files` (11.0.152) copy the file list, wherever the
		// server cannot add a column in place. order_items.stock_taken
		// (11.0.268) copies the order lines there too. The ERP ledgers
		// erp_account_transactions and erp_cash_transactions are copied for
		// the eight-decimal exchange rate (11.0.316) where the server cannot
		// change the column in place. perf_stats (up to PERF_MONITOR_MAX_ROWS
		// rows) is rebuilt once for its new primary key (11.0.341).
		// The wider address lines (11.0.346) copy orders, ship_tos, contacts
		// and address_book, one row per saved address, once each.
		// visitors.ip_match and its index (11.0.375), and
		// erp_stock_moves.stock_changed (11.0.376), one row per stock move,
		// copy their tables where the server cannot add them in place.
		// On a site installed or restored before the installer kept the
		// columns' own character sets, the tables of pg_exact_columns() are
		// copied once (11.0.392); those that grow with visits, searches,
		// orders and messages are listed. iyzipay_3ds_state, a row per
		// payment, is copied where its created_at takes NULL.
		// erp_invoice_items.unit_price_fine and on_behalf (11.0.397, 11.0.399)
		// and erp_expenses.on_behalf copy their tables there too, and so does
		// the new unique key of erp_settlements (11.0.395) and
		// order_item_components.unit_price (11.0.413), one row a part of a set.
		// The indexes of 11.0.416 are built over the page views per hour, the
		// campaign recipients and the Workspace messages; writes go on where
		// the server builds an index in place, else the table is copied.
		// comments.remote_actor and remote_id (11.0.420) copy the comments of
		// a site that ran an earlier shape of this version. The index of
		// 11.0.432 is built over the order lines.
		// form_data.part_product_id (11.0.434) copies every submitted form's
		// and order's answers, one row per field; order_item_components takes
		// product_title in the same step.
		// erp_stock_moves.kind (11.0.452) takes three more values at its end,
		// which a server that cannot do so in place copies the table for.
		// page_click_daily takes two columns and an index (11.0.458) on a
		// site that ran an earlier shape of this version.
		// The wider sums of an order and its tax number (11.0.460) copy orders
		// once more, and contacts, form_field_options and
		// verified_shipping_addresses with them.
		// The amounts of an order as bigint (11.0.461) copy orders,
		// order_items, ship_tos and visitors, and the smaller tables of an
		// order's payment, returns and commissions. target_options takes a
		// longer value in the same step.
		// erp_invoice_items.order_id and its key (11.0.465) copy the invoice
		// lines once more where the server cannot add a column in place.
		'2026.11.0' => array('products', 'page', 'style', 'comments', 'order_items', 'contacts', 'ship_tos', 'contacts_contact_groups_xref', 'forms', 'orders', 'shipping_tracking_numbers', 'user', 'files', 'erp_account_transactions', 'erp_cash_transactions', 'perf_stats', 'address_book', 'visitors', 'erp_stock_moves', 'seo_search_daily', 'page_click_daily', 'lead_browsers', 'erp_order_profit', 'ws_reactions', 'iyzipay_3ds_state', 'visitor_content_hourly', 'email_recipients', 'ws_messages', 'erp_invoice_items', 'erp_expenses', 'erp_settlements', 'order_item_components', 'form_data', 'form_field_options', 'verified_shipping_addresses', 'order_tax_parts', 'order_refunds', 'order_returns', 'applied_gift_cards', 'commissions', 'subscription_events', 'cart_recovery_touch', 'customer_rhythm', 'target_options'),
	);

}

// A database or disk size in the panel's decimal mark (2,5 GB in Turkish).
// pg_innodb_size_label() and pg_format_number() come from functions.php; the
// fallbacks keep the pre-flight card working where they are not loaded.
function install_size_label($bytes) {

	if (function_exists('pg_innodb_size_label')) {

		return pg_innodb_size_label($bytes);

	}

	$bytes = (float) $bytes;

	if ($bytes >= 1073741824) {

		return number_format($bytes / 1073741824, 1) . ' GB';

	}

	if ($bytes >= 1048576) {

		return number_format($bytes / 1048576, 0) . ' MB';

	}

	return number_format($bytes / 1024, 0) . ' KB';

}

// A row count written in full with the panel's thousands separator
// (1.500.000 in Turkish): an abbreviated 1.5M or 3,456 reads as a decimal there.
function install_count_label($count) {

	if (function_exists('pg_format_number')) {

		return pg_format_number($count, 0);

	}

	return number_format((float) $count, 0);

}

// Whether the user the site connects with may change the schema. SHOW GRANTS answers for
// the current user; ALL PRIVILEGES on everything or on this database is the usual case,
// on a name pattern (`shop\_%`) what phpMyAdmin gives (includes/fn/install_grants.php).
// Returns array('state' => ok|warning|unknown, 'missing' => array()).
//
// $database and $required are the ones of the upgrade when left out.
function install_check_grants($database = null, $required = null) {

	$rows = array();

	try {

		$rows = db_values("SHOW GRANTS");

	} catch (Throwable $e) {

		return array('state' => 'unknown', 'missing' => array());

	}

	if (!is_array($rows) || (count($rows) == 0)) {

		return array('state' => 'unknown', 'missing' => array());

	}

	// How the server compares the database name of a grant.
	$settings = array('lower_case_table_names' => '0', 'partial_revokes' => 'OFF');

	try {

		foreach (db_items("SHOW VARIABLES WHERE Variable_name IN ('lower_case_table_names', 'partial_revokes')") as $setting) {

			$settings[strtolower($setting['Variable_name'])] = (string) $setting['Value'];

		}

	} catch (Throwable $e) {

		// a server that does not tell is read as one with its defaults

	}

	require_once(PG_FUNCTIONS_DIR . '/includes/fn/install_grants.php');

	return pg_install_grants_state(
		$rows,
		($database !== null) ? $database : (defined('DB_DATABASE') ? DB_DATABASE : ''),
		($required !== null) ? $required : array('SELECT', 'INSERT', 'UPDATE', 'DELETE', 'CREATE', 'DROP', 'ALTER', 'INDEX'),
		((int) $settings['lower_case_table_names'] !== 0),
		(strtoupper($settings['partial_revokes']) === 'ON')
	);

}

// Size and row count of a table as information_schema estimates them; array() when the
// table is not there.
function install_table_size($table) {

	try {

		$row = db_item("SELECT TABLE_ROWS, DATA_LENGTH + INDEX_LENGTH AS bytes, ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = '" . e($table) . "'");

	} catch (Throwable $e) {

		return array();

	}

	if (!is_array($row) || (count($row) == 0)) {

		return array();

	}

	return array('rows' => (int) $row['TABLE_ROWS'], 'bytes' => (float) $row['bytes'], 'engine' => (string) $row['ENGINE']);

}

// How many times its size a table that the upgrade rewrites needs free. InnoDB: the new copy
// stands beside the old one and MariaDB sorts its indexes in temporary files as well; the two
// took 2.7 times the table at 500,000 orders. Any other engine: the table is moved to InnoDB
// on the way, where it is larger, and is rebuilt after that. Pure.
function install_free_space_factor($engine) {

	return (strcasecmp((string) $engine, 'InnoDB') == 0) ? 3 : 6;

}

// The free space the upgrade asks for: the largest need of the tables it rewrites. They are
// rewritten one after the other, so the needs do not add up. The files are not counted: they
// were replaced before this is read, so the free space is already without their room. $tables: install_table_size() of each; null when a size could not be
// read, and then no sum is known (null). Pure.
function install_free_space_needed($tables) {

	if ($tables === null) {

		return null;

	}

	$largest = 0;

	foreach ($tables as $table) {

		$largest = max($largest, install_free_space_factor($table['engine']) * (float) $table['bytes']);

	}

	return $largest;

}

// The sizes of the large tables the upgrade rewrites; null when one of them cannot be read.
// A table that is not there needs nothing.
function install_free_space_tables() {

	$tables = array();

	foreach (array('orders', 'order_items', 'contacts', 'visitors') as $table) {

		if (!install_table_exists($table)) {

			continue;

		}

		$size = install_table_size($table);

		// a damaged table is listed without an engine and a size
		if (empty($size['engine'])) {

			return null;

		}

		$tables[$table] = $size;

	}

	return $tables;

}

// The line of the checks that says so, never an error: the database may stand on another
// disk. $free is false where the server does not tell it.
function install_free_space_check($tables, $free) {

	$needed = install_free_space_needed($tables);

	$value = array();

	$detail = array();

	$state = 'ok';

	if ($needed === null) {

		$state = 'info';

		$detail[] = lang('The size of the tables could not be read. Have six times the size of the largest of these tables free: orders, order items, contacts, visits.');

	} else {

		$value[] = lang(array('string' => '{var:1} needed', 'vars' => install_size_label($needed)));

	}

	if ($free === false) {

		$state = 'info';

		$detail[] = lang('This server does not say how much space is free. Check it in your hosting panel before you start.');

	} else {

		$value[] = lang(array('string' => '{var:1} free', 'vars' => install_size_label($free)));

		if (($needed !== null) && ((float) $free < $needed)) {

			$state = 'warning';

			// both were seen on a large shop: with little room the server waits for more, with
			// somewhat more the upgrade ends and a table is left on MyISAM
			$detail[] = lang('The update makes new copies of large tables. When the disk is full it may stand still until there is room, or finish and leave a large table in the old MyISAM format; you move that table later from the Database Engine screen. Make room first.');

		}

	}

	$detail[] = lang('This is for a site and a database on the same disk.');

	return array(
		'label' => lang('Free space'),
		'value' => (count($value) > 0) ? implode(' · ', $value) : lang('could not be checked'),
		'state' => $state,
		'detail' => implode(' ', $detail)
	);

}

// Everything the screen shows before the start button, for an upgrade from $from_key.
//
// Returns array(
//   'checks'           => array of array('label', 'value', 'state' => ok|warning|error|info, 'detail')
//   'locked'           => bool    another run holds the lock right now
//   'last'             => array   what the previous run left behind at a pending version, or null
//   'backup_available' => bool    a database backup can be written from this screen
//   'database_bytes'   => float   the size of the database
//   'backup_bytes'     => float   the part of it a backup copies (pg_backup_database_size())
// )
function install_preflight($versions, $from_key) {

	global $install_runner;

	// outside a run a failed query is fatal; here every probe may fail quietly
	$was_active = !empty($install_runner['active']);

	$install_runner['active'] = true;

	try {

		$result = install_preflight_checks($versions, $from_key);

	} catch (Throwable $e) {

		// The card is advice, not a gate. Whatever stopped it - a function the
		// host removed, an information_schema the user may not read, a PHP error
		// in a probe - is reported as one line, and the upgrade is still offered.
		install_log('pre-flight could not run: ' . $e->getMessage() . ' (' . basename($e->getFile()) . ':' . $e->getLine() . ')');

		$result = array(
			'checks' => array(array(
				'label' => lang('Before you start'),
				'value' => lang('could not be checked'),
				'state' => 'info',
				'detail' => $e->getMessage()
			)),
			'locked' => false,
			'last' => null,
			'backup_available' => false,
			'database_bytes' => 0,
			'backup_bytes' => 0
		);

	} finally {

		$install_runner['active'] = $was_active;

	}

	return $result;

}

function install_preflight_checks($versions, $from_key) {

	$checks = array();

	$result = array('checks' => array(), 'locked' => false, 'last' => null, 'backup_available' => false, 'database_bytes' => 0, 'backup_bytes' => 0);

	// the pending versions, and the tables they rewrite
	$pending = array();

	$heavy = install_heavy_tables();

	$tables = array();

	foreach ($versions as $key => $version) {

		if ($key <= $from_key) {

			continue;

		}

		$pending[] = $version['number'];

		if (isset($heavy[$version['number']])) {

			foreach ($heavy[$version['number']] as $table) {

				if (!isset($tables[$table])) {

					$tables[$table] = array();

				}

				$tables[$table][] = $version['number'];

			}

		}

	}

	// MySQL
	$server = '';

	try {

		$server = (string) db_value("SELECT VERSION()");

	} catch (Throwable $e) {

		$server = '';

	}

	$server_problem = install_server_problem();

	$checks[] = array('label' => lang('MySQL'), 'value' => (($server != '') ? $server : '-'), 'state' => (($server_problem != '') ? 'error' : 'ok'), 'detail' => $server_problem);

	// privileges
	$grants = install_check_grants();

	if ($grants['state'] == 'ok') {

		$checks[] = array('label' => lang('Database privileges'), 'value' => lang('sufficient'), 'state' => 'ok', 'detail' => '');

	} elseif ($grants['state'] == 'warning') {

		$checks[] = array(
			'label' => lang('Database privileges'),
			'value' => lang('missing') . ': ' . implode(', ', $grants['missing']),
			'state' => 'warning',
			'detail' => lang('The database user does not seem to have every privilege the schema steps need. Ask the host to grant them, or the upgrade may stop at the first ALTER TABLE.')
		);

	} else {

		$checks[] = array('label' => lang('Database privileges'), 'value' => lang('could not be checked'), 'state' => 'info', 'detail' => '');

	}

	// Large tables. A version can name more than one (2026.4.4 rewrites `user`,
	// `products` and `product_groups`), so every table over the threshold is
	// reported rather than whichever happened to be last in the loop; when none
	// is over it, the biggest one is shown so the line still says something.
	$heavy_detail = '';

	$heavy_value = lang('none');

	$heavy_state = 'ok';

	$heavy_over = array();

	$heavy_reasons = array();

	$heavy_largest = '';

	$heavy_largest_bytes = -1;

	foreach ($tables as $table => $numbers) {

		$size = install_table_size($table);

		if (count($size) == 0) {

			continue;

		}

		$label = $table . ': ' . lang(array('string' => '{var:1} rows', 'vars' => install_count_label($size['rows']))) . ', ' . install_size_label($size['bytes']);

		if (($size['rows'] >= 250000) || ($size['bytes'] >= 268435456)) {

			$heavy_state = 'warning';

			$heavy_over[] = $label;

			$heavy_reasons[] = lang(array(
				'string' => '{var:1} is rewritten by version {var:2}.',
				'vars' => array($table, implode(', ', $numbers))
			));

		}

		if ($size['bytes'] > $heavy_largest_bytes) {

			$heavy_largest_bytes = $size['bytes'];

			$heavy_largest = $label;

		}

	}

	if (count($heavy_over) > 0) {

		$heavy_value = implode(' · ', $heavy_over);

		$heavy_detail = implode(' ', $heavy_reasons) . ' '
			. lang('On a table this size a single step can take minutes, and it is the one step a web server timeout can cut short. Every version runs in its own request, so if that happens the screen offers to continue from the same version.');

	} elseif ($heavy_largest != '') {

		$heavy_value = $heavy_largest;

	}

	if (in_array('2026.4.8', $pending)) {

		$heavy_detail = trim($heavy_detail . ' ' . lang('Tables over the size limit are not converted by the upgrade; they are listed afterwards and can be converted one by one from the Database Engine screen.'));

	}

	$checks[] = array('label' => lang('Large tables'), 'value' => $heavy_value, 'state' => $heavy_state, 'detail' => $heavy_detail);

	// server limits: the values in php.ini, not what this script raised them to
	$settings = function_exists('ini_get_all') ? @ini_get_all('core', true) : false;

	$time_limit = (is_array($settings) && isset($settings['max_execution_time']['global_value'])) ? (string) $settings['max_execution_time']['global_value'] : (string) ini_get('max_execution_time');

	$memory_limit = (is_array($settings) && isset($settings['memory_limit']['global_value'])) ? (string) $settings['memory_limit']['global_value'] : (string) ini_get('memory_limit');

	$checks[] = array(
		'label' => lang('Server limits'),
		'value' => 'max_execution_time ' . $time_limit . ' · memory_limit ' . $memory_limit,
		'state' => 'info',
		'detail' => lang('Each version runs in its own request, so a request limit of the web server (FastCGI, proxy) bounds one version rather than the whole upgrade.')
	);

	// another run
	$result['locked'] = install_lock_is_held();

	if ($result['locked']) {

		$checks[] = array('label' => lang('Another upgrade'), 'value' => lang('running'), 'state' => 'warning', 'detail' => install_lock_message());

	}

	// the last run
	$last = install_last_read();

	if ($last !== null) {

		$last_key = install_version_key($last['version'], $versions);

		if (($last_key === false) || ($last_key <= $from_key)) {

			// it stopped at a version that has been applied since
			install_last_clear();

		} else {

			$result['last'] = $last;

			$checks[] = array(
				'label' => lang('Last run'),
				'value' => lang(array('string' => 'stopped at {var:1}', 'vars' => $last['version'])) . (($last['time'] > 0) ? ' · ' . pg_install_short_time_text($last['time']) : ''),
				'state' => 'warning',
				'detail' => $last['message'] . (($last['statement'] != '') ? ' — ' . $last['statement'] : '')
			);

		}

	}

	// backup: the tables a backup dumps without their rows are not part of it
	$database_bytes = 0;

	$backup_bytes = 0;

	try {

		$database_size = pg_backup_database_size();

		$database_bytes = $database_size['database'];

		$backup_bytes = $database_size['backup'];

	} catch (Throwable $e) {

		$database_bytes = 0;

		$backup_bytes = 0;

	}

	$result['database_bytes'] = $database_bytes;

	$result['backup_bytes'] = $backup_bytes;

	$backups_path = dirname(__FILE__) . '/../../data/backups';

	// disk_free_space is on many hosts' disable_functions list; without it the
	// line simply does not say how much room there is.
	$free = false;

	if (function_exists('disk_free_space')) {

		$free = @disk_free_space(is_dir($backups_path) ? $backups_path : dirname($backups_path));

	}

	if (in_array('2026.11.0', $pending, true)) {

		$checks[] = install_free_space_check(install_free_space_tables(), $free);

	}

	$backup_value = install_size_label($backup_bytes);

	if ($free !== false) {

		$backup_value .= ' · ' . lang(array('string' => '{var:1} free', 'vars' => install_size_label($free)));

	}

	// says why the figure is below the database size other screens show, once
	// the left-out rows are worth mentioning
	$backup_note = '';

	if (($database_bytes - $backup_bytes) >= 1048576) {

		$backup_note = lang(array('string' => 'Without the rows of visit, view and request records, which backups leave out. The whole database is {var:1}.', 'vars' => install_size_label($database_bytes)));

	}

	if (!extension_loaded('pdo_mysql')) {

		$checks[] = array(
			'label' => lang('Database backup'),
			'value' => $backup_value,
			'state' => 'warning',
			'detail' => lang('The pdo_mysql extension is not loaded, so a backup cannot be written from this screen. Take one from the Backups area of the File Manager before you start.')
		);

	} elseif (($free !== false) && ($free < ($backup_bytes * 2))) {

		$result['backup_available'] = true;

		$checks[] = array(
			'label' => lang('Database backup'),
			'value' => $backup_value,
			'state' => 'warning',
			'detail' => trim(lang('There may not be enough free space for a copy of the database. Make room first, or take the backup somewhere else.') . ' ' . $backup_note)
		);

	} else {

		$result['backup_available'] = true;

		$checks[] = array('label' => lang('Database backup'), 'value' => $backup_value, 'state' => 'ok', 'detail' => $backup_note);

	}

	$result['checks'] = $checks;

	return $result;

}


// Writes a dump of the database into data/backups/pre_upgrade_<version>_<time>/sql.sql,
// the same file the Backups area writes, so the folder can be restored from the install
// screen like any other backup. Returns array('ok', 'folder', 'bytes', 'seconds', 'error').
function install_backup_database($database_version) {

	$result = array('ok' => false, 'folder' => '', 'bytes' => 0, 'seconds' => 0, 'error' => '');

	if (!extension_loaded('pdo_mysql')) {

		$result['error'] = lang('The pdo_mysql extension is not loaded, so a backup cannot be written from this screen. Take one from the Backups area of the File Manager before you start.');

		return $result;

	}

	$mysqldump = dirname(__FILE__) . '/../../mysqldump.php';

	if (!file_exists($mysqldump)) {

		$result['error'] = lang('mysqldump.php is missing from the software directory.');

		return $result;

	}

	include_once $mysqldump;

	$folder = 'pre_upgrade_' . preg_replace('/[^0-9A-Za-z.]+/', '_', (string) $database_version) . '_' . date('Ymd_His');

	$path = dirname(__FILE__) . '/../../data/backups/' . $folder;

	if ((!is_dir($path)) && (!@mkdir($path, 0755, true))) {

		require_once(PG_FUNCTIONS_DIR . '/includes/fn/backup_full_disk.php');

		pg_backup_full_disk_look(dirname($path));

		$full = pg_backup_full_disk_text(pg_backup_needed_bytes(null, false), lang('The backup was not made and nothing half-made was kept.'));

		$result['error'] = ($full !== '') ? $full : lang(array('string' => 'The folder {var:1} could not be created under data/backups.', 'vars' => $folder));

		return $result;

	}

	@file_put_contents($path . '/.htaccess', 'deny from all');

	$started = microtime(true);

	if (function_exists('set_time_limit')) {

		pg_time_limit(0);

	}

	try {

		// The dump the Backups area writes, visit and view rows left out.
		pg_backup_dump_database($path . '/sql.sql');

	} catch (\Throwable $e) {

		@unlink($path . '/sql.sql');

		@unlink($path . '/.htaccess');

		@rmdir($path);

		require_once(PG_FUNCTIONS_DIR . '/includes/fn/backup_full_disk.php');

		$full = pg_backup_full_disk_text(pg_backup_needed_bytes(null, false), lang('The backup was not made and nothing half-made was kept.'));

		$result['error'] = ($full !== '') ? $full : $e->getMessage();

		return $result;

	}

	$result['ok'] = true;

	$result['folder'] = $folder;

	$result['bytes'] = (float) @filesize($path . '/sql.sql');

	$result['seconds'] = round(microtime(true) - $started, 1);

	return $result;

}

// ─── Automated upgrade (cron) ────────────────────────────────────────────────

// Whether the secret in the request matches the one in data/config.php. The constant is
// opt-in: an installation that never defined it has no key path at all. A short constant
// counts as undefined, so a typo cannot open the door with a one-character key.
function install_secret_matches($secret) {

	if (!defined('AUTOMATED_UPGRADE_SECRET')) {

		return false;

	}

	$expected = (string) AUTOMATED_UPGRADE_SECRET;

	if (strlen($expected) < 16) {

		install_log('AUTOMATED_UPGRADE_SECRET is shorter than 16 characters and is ignored');

		return false;

	}

	$secret = (string) $secret;

	if ($secret == '') {

		return false;

	}

	return hash_equals($expected, $secret);

}
