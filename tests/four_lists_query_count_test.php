<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for how many queries four printed panel lists cost: Courses, All
 * Shipping Methods, Supplier feeds and All Verified Shipping Addresses read
 * what their rows need once a table, so 40 rows ask as many queries as one.
 * Each screen's own file runs in a PHP process of its own on a fake database
 * that counts what it is asked, and prints what the rows say.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// Opens one screen with $count rows (and as many states): the queries it
// asked and the HTML of its rows. Null when PHP cannot be started again.
function four_lists_query_count_test_run($screen, $count)
{
	if (!function_exists('exec') || !defined('PHP_BINARY') || (PHP_BINARY === '')) {
		return null;
	}

	$dir = sys_get_temp_dir() . '/pgfourlists' . getmypid() . '_' . mt_rand();

	if (!@mkdir($dir)) {
		return null;
	}

	// The screen includes init.php by its bare name, which is looked for in
	// the working directory first.
	$init = <<<'PHP'
<?php
define('PG_FUNCTIONS_DIR', $argv[1]);
define('OUTPUT_PATH', '/');
define('PATH', '/');
define('OUTPUT_SOFTWARE_DIRECTORY', 'pinegrap');
define('SOFTWARE_DIRECTORY', 'pinegrap');
define('BASE_CURRENCY_SYMBOL', '$');
foreach (array('USPS_USER_ID', 'UPS', 'FEDEX') as $name) { define($name, ''); }
define('DATE_FORMAT', 'day_month');
define('TIME_FORMAT', 'twenty_four_hours');
function pg_format_money($amount, $symbol = '') { return (string) $amount; }
function pg_shop_currency_code() { return 'USD'; }
function pg_money_box($minor, $code) { return (string) $minor; }
function pg_carrier_api_ready($carrier) { return false; }
$GLOBALS['asked'] = array();
$GLOBALS['count'] = (int) $argv[2];
$_SESSION = array();

class liveform {
	public function __construct($name) {}
	public function __call($name, $arguments) { return ''; }
}

function lang($text) {
	if (!is_array($text)) { return $text; }
	foreach (array_values((array) ($text['vars'] ?? array())) as $i => $value) { $text['string'] = str_replace('{var:' . ($i + 1) . '}', (string) $value, $text['string']); }
	return $text['string'] ?? '';
}
function h($text) { return htmlspecialchars((string) $text, ENT_QUOTES); }
function e($text) { return addslashes((string) $text); }
function escape($text) { return addslashes((string) $text); }
function pg_row_own_name($name, $id) { return (string) $name; }
function pg_format_number($number, $decimals = 0) { return (string) $number; }
function get_relative_time($options) { return 'at ' . $options['timestamp']; }
function pg_schema_has($table, $column = null) { return true; }
function validate_user() { return array('id' => 1, 'role' => 0, 'manage_ecommerce' => true); }
function validate_area_access($user, $area) {}
function validate_ecommerce_access($user) {}
function output_error($text) { echo 'error: ' . $text; exit; }
function output_footer() { return ''; }
function pg_js_bundle_tags($file) { return ''; }
function get_token_field() { return ''; }
function pg_config_text($name) { return '1'; }
function pg_designer_not_binned_sql($column) { return ''; }
function pg_recycle_bin_folder_ids() { return array(); }
// A site with no drafts folder asks for it each time.
function pg_page_draft_folder_id($create = false) { $GLOBALS['asked'][] = 'draft folder'; return 0; }
function pg_page_is_draft($folder_id) { return pg_page_draft_folder_id() === $folder_id; }
function pg_folder_binned($folder_id) { return false; }
function get_access_control_type($folder_id) { return 'private'; }

// The ids a query asks for: an IN list, one id, or every row of the list.
function fake_ids($sql, $column)
{
	if (preg_match('/\b' . $column . "\s*(?:=\s*|IN\s*\()((?:'?[0-9]+'?[,\s]*)+)/", $sql, $match)) {
		return array_map('intval', explode(',', str_replace(array("'", ' '), '', $match[1])));
	}

	return range(1, $GLOBALS['count']);
}
function fake_rows($sql)
{
	$rows = array();
	$all = range(1, $GLOBALS['count']);

	// Courses: course n sits in folder n with two lessons, pages 100n+1 and
	// 100n+2; the second page has left the folder.
	if (strpos($sql, 'FROM course_lesson') !== false) {
		foreach (fake_ids($sql, 'course_id') as $n) {
			foreach (array(1, 2) as $i) { $rows[] = array('id' => 100 * $n + $i, 'course_id' => $n, 'page_id' => 100 * $n + $i, 'sort_order' => $i, 'open_days' => 0, 'quiz_page_id' => 0, 'quiz_pass_score' => 0); }
		}
	} elseif (strpos($sql, 'FROM course_progress') !== false) {
		// Member 7 has begun every course, member 8 every even one.
		foreach (fake_ids($sql, 'course_id') as $n) {
			if (strpos($sql, 'completions') !== false) { $rows[] = array('course_id' => $n, 'learners' => 1, 'completions' => $n); continue; }
			foreach (($n % 2) ? array(7) : array(7, 8) as $user) { $rows[] = (strpos($sql, 'CONCAT') !== false) ? array($n . ':' . $user) : array('user_id' => $user); }
		}
	} elseif (strpos($sql, 'FROM aclfolder') !== false) {
		// Members 7 and 9 were given every folder.
		foreach (fake_ids($sql, 'aclfolder_folder') as $n) {
			foreach (array(7, 9) as $user) { $rows[] = (strpos($sql, 'CONCAT') !== false) ? array($n . ':' . $user) : array('aclfolder_user' => $user); }
		}
	} elseif (strpos($sql, 'FROM course') !== false) {
		foreach ($all as $n) { $rows[] = array('id' => $n, 'name' => 'Course ' . $n, 'folder_id' => $n, 'classroom_page_id' => 100 * $n + 1, 'in_order' => 0, 'certificate' => 0, 'updated_at' => 0, 'folder_name' => 'Folder ' . $n); }
	} elseif (strpos($sql, 'FROM folder') !== false) {
		foreach (fake_ids($sql, 'folder_id') as $n) { $rows[] = (strpos($sql, 'COUNT(*)') !== false) ? array(1) : ((strpos($sql, 'SELECT folder_archived') !== false) ? array(0) : array('folder_id' => $n, 'folder_parent' => 0, 'folder_archived' => 0)); }
	} elseif (strpos($sql, 'FROM page') !== false) {
		foreach (fake_ids($sql, 'page_id') as $id) { $rows[] = array('page_id' => $id, 'page_folder' => ($id % 100 === 2) ? 9999 : intdiv($id, 100), 'page_name' => 'page-' . $id, 'page_title' => 'Lesson ' . $id); }
	// Method n ships to zone n, but for every third.
	} elseif (strpos($sql, 'FROM shipping_methods_zones_xref') !== false) {
		foreach (fake_ids($sql, 'shipping_method_id') as $n) { if ($n % 3) { $rows[] = array('shipping_method_id' => $n, 'id' => $n, 'name' => 'Zone ' . $n); } }
	} elseif (strpos($sql, 'DISTINCT service') !== false) {
		$rows = array();
	} elseif (strpos($sql, 'FROM shipping_methods') !== false) {
		foreach ($all as $n) { $rows[] = array('id' => $n, 'name' => 'Method ' . $n, 'description' => '', 'timestamp' => 0, 'user_id' => 1, 'status' => 'enabled'); }
	// Feed n was last pulled at 1000 + n; every third never was.
	} elseif (strpos($sql, 'FROM supplier_feed_runs') !== false) {
		foreach (fake_ids($sql, 'feed_id') as $n) { if ($n % 3) { $rows[] = array('feed_id' => $n, 'status' => 1, 'started_at' => 1000 + $n, 'ended_at' => 1000 + $n, 'detail' => ''); } }
	} elseif (strpos($sql, 'FROM supplier_feeds') !== false) {
		foreach ($all as $n) { $rows[] = array('id' => $n, 'name' => 'Feed ' . $n, 'host' => 'example.com', 'format' => 'xml', 'interval_hours' => 1, 'mapping' => '', 'rules' => '', 'state' => '', 'status' => 1, 'pause_reason' => '', 'matched' => 0, 'last_run_at' => 0, 'next_run_at' => 0); }
	// State n has n addresses, but for every third, which has none.
	} elseif (strpos($sql, 'FROM verified_shipping_addresses') !== false && strpos($sql, 'COUNT(*)') !== false) {
		if (strpos($sql, 'state_id') === false) { return array(array($GLOBALS['count'])); }
		foreach (fake_ids($sql, 'state_id') as $n) { if ($n % 3) { $rows[] = (strpos($sql, 'GROUP BY') !== false) ? array('state_id' => $n, 'addresses' => $n) : array($n); } }
	} elseif (strpos($sql, 'FROM verified_shipping_addresses') !== false) {
		foreach ($all as $n) { $rows[] = array('id' => $n, 'company' => 'Company ' . $n, 'address_1' => '', 'address_2' => '', 'city' => '', 'state_id' => $n, 'zip_code' => ''); }
	} elseif ((strpos($sql, 'FROM states') !== false) && (strpos($sql, 'COUNT(*)') === false)) {
		foreach ($all as $n) { $rows[] = array('id' => $n, 'name' => 'State ' . $n, 'country_name' => 'United States', 'country_code' => 'US'); }
	}

	return $rows;
}
function db_items($sql, $key = '') { $GLOBALS['asked'][] = preg_replace('/\s+/', ' ', $sql); return fake_rows($sql); }
function db_item($sql) { $rows = db_items($sql); return $rows ? $rows[0] : null; }
function db_values($sql) { return array_map('current', db_items($sql)); }
function db_value($sql) { $row = db_item($sql); return $row ? current($row) : ''; }

error_reporting(E_ALL & ~E_WARNING & ~E_NOTICE & ~E_DEPRECATED);
ini_set('display_errors', '0');

foreach (array('list_paging', 'geo', 'courses') as $module) {
	require_once PG_FUNCTIONS_DIR . '/includes/fn/' . $module . '.php';
}

// These files but for the functions above: neither the database
// layer nor the panel's frame is what is counted.
function pg_page_shell($options) { return ''; }

foreach (array('core', 'output', 'shipping_methods') as $module) {
	eval('?>' . preg_replace_callback('/^function ([a-z0-9_]+)\(/mi', function ($match) {
		return function_exists($match[1]) ? 'function unused_' . $match[1] . '(' : $match[0];
	}, str_replace('__DIR__', "PG_FUNCTIONS_DIR . '/includes/fn'", file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/' . $module . '.php'))));
}

ob_start();
register_shutdown_function(function () {
	$html = ob_get_clean();
	$error = error_get_last();
	echo json_encode(array('asked' => $GLOBALS['asked'], 'html' => $html, 'fatal' => ($error && ($error['type'] & (E_ERROR | E_COMPILE_ERROR))) ? $error['message'] : ''), defined('JSON_INVALID_UTF8_SUBSTITUTE') ? JSON_INVALID_UTF8_SUBSTITUTE : 0); // phpcs:ignore PHPCompatibility.Constants.NewConstants.json_invalid_utf8_substituteFound -- guarded by defined(); PHP 7.1 lacks it
});
PHP;

	file_put_contents($dir . '/init.php', $init);
	file_put_contents($dir . '/liveform.class.php', "<?php\n");
	file_put_contents($dir . '/run.php', '<?php chdir(__DIR__); require $argv[1] . \'/\' . $argv[3];');
	$output = array();
	exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($dir . '/run.php') . ' ' . escapeshellarg(PG_FUNCTIONS_DIR) . ' ' . (int) $count . ' ' . escapeshellarg($screen) . ' 2>&1', $output);

	foreach (array('init.php', 'liveform.class.php', 'run.php') as $file) {
		@unlink($dir . '/' . $file);
	}

	@rmdir($dir);
	$result = json_decode(implode("\n", $output), true);
	pg_assert_true(is_array($result), $screen . ' runs: ' . substr(implode("\n", $output), 0, 600));

	if (!is_array($result)) {
		return null;
	}

	pg_assert_same('', $result['fatal'], $screen . ' ends without a fatal error');

	return $result;
}

// Opens a screen with 1 and with 40 rows and compares the queries; answers
// the HTML of the 40.
function four_lists_query_count_test_compare($screen, $row)
{
	$one = four_lists_query_count_test_run($screen, 1);
	$many = four_lists_query_count_test_run($screen, 40);

	if (($one === null) || ($many === null)) {
		return null;
	}

	pg_assert_contains($row . ' 1<', $one['html'], $screen . ' draws its one row');
	pg_assert_contains($row . ' 40<', $many['html'], $screen . ' draws its last row');
	pg_assert_same(count($one['asked']), count($many['asked']), $screen . ': 40 rows ask as many queries as one');

	return $many['html'];
}

function test_four_lists_query_count_courses()
{
	$html = four_lists_query_count_test_compare('view_courses.php', 'Course');

	if ($html === null) {
		return;
	}

	pg_assert_contains('The lesson "Lesson 4002" left the course\'s folder: it is not closed.', html_entity_decode($html, ENT_QUOTES), 'a problem names its page');
	pg_assert_contains('id=39&amp;view=learners">2<', $html, 'members 7 and 9: one who began and was given the folder counts once');
	pg_assert_contains('id=40&amp;view=learners">3<', $html, 'and member 8, whose access has ended');
}

function test_four_lists_query_count_shipping_methods()
{
	$html = four_lists_query_count_test_compare('view_shipping_methods.php', 'Method');

	if ($html === null) {
		return;
	}

	pg_assert_contains('Zone 40', $html, 'a method names its zone');
	pg_assert_same(13, substr_count($html, '>No zone<'), 'every third method has none');
}

function test_four_lists_query_count_supplier_feeds()
{
	$html = four_lists_query_count_test_compare('view_supplier_feeds.php', 'Feed');

	if ($html === null) {
		return;
	}

	pg_assert_contains('at 1040', $html, 'a feed shows its last run');
	pg_assert_false(strpos($html, 'at 1039') !== false, 'one never pulled shows none');
}

function test_four_lists_query_count_verified_addresses()
{
	$html = four_lists_query_count_test_compare('view_verified_shipping_addresses.php', 'Company');

	if ($html === null) {
		return;
	}

	pg_assert_contains('State 40 (40)', $html, 'a state shows its count');
	pg_assert_contains('State 39 (0)', $html, 'one without an address shows 0');
}
