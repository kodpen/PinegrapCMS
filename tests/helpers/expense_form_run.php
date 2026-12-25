<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Draws the real New Expense screen (add_erp_expense.php) with the ERP's own
 * files, the form class and the money functions, over a database that has no
 * expense yet, and prints its HTML. A function the screen calls that nobody
 * defines ends the run with PHP's own fatal error.
 *
 * Usage: php expense_form_run.php JPY [EUR]   the home currency, then the one
 *                                             foreign currency switched on
 *
 * Not a test file: tests/erp_expense_form_draw_test.php runs it as a process
 * of its own, because it stands in for init.php and the database.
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
ini_set('display_errors', '1');

define('PG_FUNCTIONS_DIR', dirname(dirname(__DIR__)) . '/pinegrap');
define('PG_ERP_ENTRY', true);
define('BASE_CURRENCY_CODE', (string) ($argv[1] ?? 'USD'));
define('ERP_ENABLED', true);
define('ERP_FX_ENABLED', isset($argv[2]));
define('ERP_FX_CURRENCIES', (string) ($argv[2] ?? ''));
define('USER_MANAGE_ERP_CASH', true);
define('OUTPUT_PATH', '/');
define('PATH', '/');
define('OUTPUT_SOFTWARE_DIRECTORY', 'pinegrap');
define('SOFTWARE_DIRECTORY', 'pinegrap');
define('DATE_FORMAT', 'day_month');

$_SESSION = array();
$_SERVER['REQUEST_METHOD'] = 'GET';

function lang($text = '') { return is_array($text) ? (string) $text['string'] : (string) $text; }
function h($text) { return htmlspecialchars((string) $text, ENT_QUOTES, 'UTF-8'); }
function e($value) { return addslashes((string) $value); }
function escape($value) { return addslashes((string) $value); }
function db_items($sql)
{
	return (strpos($sql, 'FROM currencies') !== false)
		? array(array('name' => 'Yen', 'code' => 'JPY'), array('name' => 'Lira', 'code' => 'TRY'), array('name' => 'Euro', 'code' => 'EUR'))
		: array();
}
function db_item($sql) { return null; }
function db_value($sql) { return ''; }
function db_values($sql) { return array(); }
function pg_config_text($name) { return ''; }
function pg_schema_has($table, $column = null) { return true; }
function waf_table_has_column($table, $column) { return true; }
function validate_user() { return array('id' => 1, 'role' => 0); }
function validate_erp_access($user, $area = '') { return true; }
function pg_request_single_values($names) { }
function pg_post_body_discarded() { return false; }
function prepare_form_data_for_output($value, $type = '', $escape = true) { return (string) $value; }
function get_token_field() { return ''; }
function pg_page_shell($properties = array()) { return ''; }
function output_footer() { return ''; }
function pg_fields_script(...$of) { return ''; }
function get_date_picker_format(...$of) { return ''; }
function pg_send_to_list_url(...$of) { return ''; }

// The screen's include('init.php') finds this empty one first; every other
// file is the product's own.
$stand_in = sys_get_temp_dir() . '/pg_expense_form_' . getmypid();
mkdir($stand_in);
file_put_contents($stand_in . '/init.php', "<?php\n");
register_shutdown_function(function () use ($stand_in) {
	@unlink($stand_in . '/init.php');
	@rmdir($stand_in);
});
set_include_path($stand_in . PATH_SEPARATOR . PG_FUNCTIONS_DIR);

// What the screen reads beside the ERP: numbers, currencies, form fields.
foreach (array('order_currency', 'ecommerce', 'save_bar') as $module) {
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/' . $module . '.php');
}

require(PG_FUNCTIONS_DIR . '/add_erp_expense.php');
