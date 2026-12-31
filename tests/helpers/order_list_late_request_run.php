<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Asks the real Orders screen (view_orders.php) for the late counts of its
 * quick filters, or the late figures of its list, as one signed-in user, through the real validate_user() and
 * validate_ecommerce_access(), and prints JSON: what came back and how many
 * times the orders were counted. The user row is what the database holds at that request.
 *
 * Usage: php order_list_late_request_run.php <role> <yes|no> <1|0> <counts|figures>
 *        the role, the Commerce right, whether the session keeps a list the
 *        user drew before, and what is asked for
 *
 * Not a test file: tests/order_list_late_counts_test.php runs it as a process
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
define('ERP_ENABLED', false);
define('PG_TEST_RUNNER', true);
define('BASE_CURRENCY_CODE', 'USD');
define('BASE_CURRENCY_SYMBOL', '$');

require __DIR__ . '/source_reader.php';
require_once __DIR__ . '/contact_since_none.php';

$late_queries = 0;
$late_row = array('user_id' => 5, 'user_username' => 'shop', 'user_role' => (int) $argv[1], 'user_manage_ecommerce' => (string) $argv[2]);
$_SESSION = array('sessionuserid' => 5, 'sessionusername' => 'shop', 'software' => array());

if ($argv[3] === '1') {
	$_SESSION['software']['list_tabs']['view_orders']['kdrawn'] = array(
		'status' => 'any', 'type' => 'any', 'quick' => ($argv[4] === 'figures') ? 'to_ship' : '',
		'start_month' => 1, 'start_day' => 1, 'start_year' => 2020,
		'stop_month' => 12, 'stop_day' => 31, 'stop_year' => 2025,
	);
}

$_GET = array($argv[4] => '1', 'list_tab' => 'drawn');
$_SERVER['REQUEST_METHOD'] = 'GET';
$_SERVER['SCRIPT_NAME'] = '/pinegrap/view_orders.php';

// The one read of the orders answers 7143 orders to ship; every other table
// is empty.
function db_items($sql)
{
	if (strpos($sql, 'quick.bucket') === false) {
		return array();
	}

	$GLOBALS['late_queries']++;

	return array(array('bucket' => '2025-03', 'in_status' => 1, 'in_type' => 1, 'awaiting' => 0, 'proof' => 0, 'stage' => 4, 'n' => 7143, 'total' => 0, 'refunded' => 0, 'other_currency' => 0));
}
function db_item($sql) { return array(); }
function db_value($sql) { return ''; }

// The user row, read from the database at every request.
function db_q($sql, $params = array()) { return $GLOBALS['late_row']; }
function late_user_row($result) { return array_merge($result, array_fill_keys($GLOBALS['late_columns'], '')); }
function late_user_rows($result) { return 1; }

function lang($text = '') { return is_array($text) ? (string) $text['string'] : (string) $text; }
function h($text) { return htmlspecialchars((string) $text, ENT_QUOTES, 'UTF-8'); }
function e($value) { return addslashes((string) $value); }
function escape($value) { return addslashes((string) $value); }
function encode_json($value) { return json_encode($value); }
function pg_schema_has($table, $column = null) { return true; }
function waf_table_has_column($table, $column) { return true; }
function pg_require_current_schema() { }
function pg_require_owed_install_run($row) { }
function pg_user_is_disabled($row) { return false; }
function pg_site_toolbar_state_ends($script, $dest) { return false; }
function pg_list_edit_requested() { return false; }
function log_activity($text, $user = '') { }
function output_error($message, $code = 0) { echo 'REFUSED ' . strip_tags((string) $message); exit; }

class liveform
{
	public function __construct($name) { }
}

foreach (array('cash_on_delivery', 'customer_values', 'ecommerce', 'list_tab', 'order_currency', 'order_list', 'preorder', 'returns', 'shipping', 'site_time_sql', 'stock_locations', 'stock_web', 'transfer_payment_known') as $late_module) {
	require PG_FUNCTIONS_DIR . '/includes/fn/' . $late_module . '.php';
}

// The two gates as they stand in includes/fn/auth.php; the row comes from
// above instead of a mysqli result.
$late_auth = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/auth.php');
$late_gates = '';

foreach (array('validate_user', 'validate_ecommerce_access') as $late_gate) {
	if (!preg_match('/^function ' . $late_gate . '\(.*?^\}/ms', $late_auth, $late_found)) {
		exit('no ' . $late_gate . '()');
	}

	$late_gates .= $late_found[0] . "\n";
}

preg_match_all('/\$row\[\'(\w+)\'\]/', $late_gates, $late_found);
$late_columns = array_values(array_diff(array_unique($late_found[1]), array_keys($late_row)));
eval(str_replace(array('mysqli_fetch_array(', 'mysqli_num_rows('), array('late_user_row(', 'late_user_rows('), $late_gates));

// An empty init.php stands in for the site's own.
$late_dir = sys_get_temp_dir() . '/pg_late_counts_' . getmypid();
mkdir($late_dir);
file_put_contents($late_dir . '/init.php', "<?php\n");
set_include_path($late_dir);

ob_start();
register_shutdown_function(function () use ($late_dir) {
	$answer = ob_get_clean();
	unlink($late_dir . '/init.php');
	rmdir($late_dir);
	echo json_encode(array('answer' => $answer, 'queries' => $GLOBALS['late_queries']));
});

require PG_FUNCTIONS_DIR . '/view_orders.php';
