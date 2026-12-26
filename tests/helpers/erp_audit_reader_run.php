<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Opens the ERP audit trail's own screen (erp_audit.php) as one user, over an
 * SQLite trail, and prints what the screen, the CSV or the Excel file gives.
 *
 * Usage: php erp_audit_reader_run.php USER 'QUERY STRING'
 *        USER is a JSON object of the user's columns (role, manage_erp, …)
 *
 * Not a test file: tests/erp_audit_reader_test.php runs it as a process of
 * its own, because it stands in for the database and the signed-in user.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (PHP_SAPI !== 'cli') {
	exit;
}

error_reporting(E_ALL & ~E_DEPRECATED);
ini_set('display_errors', 'stderr');
date_default_timezone_set('UTC');

define('PG_TEST_RUNNER', true);
define('PG_FUNCTIONS_DIR', dirname(dirname(__DIR__)) . '/pinegrap');
define('PG_ERP_ENTRY', true);
define('ERP_ENABLED', true);
define('BASE_CURRENCY_CODE', 'TRY');
define('BASE_CURRENCY_SYMBOL', '');
define('DATE_FORMAT', 'day_month');
define('OUTPUT_PATH', '/');
define('OUTPUT_SOFTWARE_DIRECTORY', 'pinegrap');

require_once(__DIR__ . '/sqlite.php');
require_once(__DIR__ . '/source_reader.php');

$GLOBALS['reader'] = json_decode((string) ($argv[1] ?? '{}'), true) + array('role' => 3);
parse_str((string) ($argv[2] ?? ''), $_GET);
$_SERVER['REQUEST_METHOD'] = 'GET';
$_SESSION = array('sessionusername' => 'reader');

// The rights as includes/fn/auth.php defines them at the sign-in.
$staff = ((int) $GLOBALS['reader']['role'] < 3);
define('USER_MANAGE_ERP', $staff || !empty($GLOBALS['reader']['manage_erp']));
define('USER_MANAGE_ERP_CASH', USER_MANAGE_ERP && ($staff || !empty($GLOBALS['reader']['manage_erp_cash'])));
define('USER_ERP_READONLY', USER_MANAGE_ERP && !$staff && !empty($GLOBALS['reader']['manage_erp_readonly']));

$GLOBALS['pdo'] = pg_test_sqlite();
$GLOBALS['pdo']->exec("CREATE TABLE countries (id INTEGER, code TEXT, default_selected INTEGER); INSERT INTO countries VALUES (1, 'US', 1)");
$GLOBALS['pdo']->exec('CREATE TABLE erp_audit_log (id INTEGER PRIMARY KEY, created_at INTEGER, request_id TEXT, source TEXT, user_id INTEGER, username TEXT, ip TEXT, event TEXT, object_type TEXT, object_id INTEGER, label TEXT, amount INTEGER, currency TEXT, description TEXT, detail TEXT)');

foreach (require(__DIR__ . '/erp_audit_reader_trail.php') as $index => $row) {
	$row += array('source' => 'panel', 'user_id' => 1, 'username' => 'clerk', 'ip' => '10.0.0.1', 'event' => 'log', 'object_type' => '', 'object_id' => 0, 'label' => '', 'amount' => 0, 'currency' => '', 'description' => null, 'detail' => null);
	$row += array('id' => $index + 1, 'created_at' => 1760000000 + $index);
	$GLOBALS['pdo']->prepare('INSERT INTO erp_audit_log (' . implode(', ', array_keys($row)) . ') VALUES (' . implode(', ', array_fill(0, count($row), '?')) . ')')->execute(array_values($row));
}

class db { public static $con = null; }
class liveform
{
	public function __construct($name) { }
	public function __call($name, $arguments) { return ''; }
}

function db_items($query, $key_column = '') { return $GLOBALS['pdo']->query($query)->fetchAll(PDO::FETCH_ASSOC); }
function db_value($query) { return (string) $GLOBALS['pdo']->query($query)->fetchColumn(); }
function escape($value) { return str_replace("'", "''", (string) $value); }
function h($text) { return htmlspecialchars((string) $text, ENT_QUOTES, 'UTF-8'); }
function log_activity($text, $user = '') { }
function output_error($text, $code = 200) { echo 'REFUSED'; exit; }
function waf_table_has_column($table, $column) { return true; }
function validate_user() { return $GLOBALS['reader']; }
function prepare_form_data_for_output($value, $type = '', $escape = true) { return (string) $value; }
function pg_page_shell($properties = array()) { return ''; }
function pg_pill($text, $theme = 'secondary') { return '[' . $text . ']'; }
function pg_table_empty_row($columns, $html) { return 'EMPTY'; }
function output_footer() { return ''; }
function pg_fields_script() { return ''; }
function get_date_picker_format() { return ''; }
function pg_error_throws($set = null) { return false; }
function pg_error_record_throwable($error) { fwrite(STDERR, $error->getMessage() . ' ' . $error->getFile() . ':' . $error->getLine()); }
function pg_ini_bytes($value) { return 1 << 30; }
function pg_csv_formula_guard($value) { return (string) $value; }
function pg_csv_escape_char() { return (PHP_VERSION_ID >= 70400) ? '' : '\\'; }

foreach (array('lang_files', 'lang', 'ini_set', 'list_excel', 'xlsx_write') as $module) {
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/' . $module . '.php');
}

// The module's own gate, without the rest of its file.
$gate = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/auth.php');
$gate = substr($gate, (int) strpos($gate, 'function validate_erp_access('));
eval(substr($gate, 0, strpos($gate, "\n}\n") + 3));

// The screen's include('init.php') and liveform.class.php find these first.
$stand_in = sys_get_temp_dir() . '/pg_erp_audit_' . getmypid();
mkdir($stand_in);
file_put_contents($stand_in . '/init.php', "<?php\n");
file_put_contents($stand_in . '/liveform.class.php', "<?php\n");
register_shutdown_function(function () use ($stand_in) {
	@unlink($stand_in . '/init.php');
	@unlink($stand_in . '/liveform.class.php');
	@rmdir($stand_in);
});
set_include_path($stand_in . PATH_SEPARATOR . PG_FUNCTIONS_DIR);

require(PG_FUNCTIONS_DIR . '/erp_audit.php');
