<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Runs every place that prints a tag or writes a statistic of the site, with
 * the product's own functions read from its files, in one kind of session
 * and prints as JSON what each did. A process of its own, because the test
 * runner has the real db_*() and the constants are the session's.
 *
 * Usage:  php staff_session_tags_run.php visitor|member|staff|ghost|panel [0 for the notice off]
 *
 * Not a test file.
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
set_error_handler(function ($severity, $message, $file, $line) {
	if (!($severity & error_reporting())) {
		return false;
	}

	throw new ErrorException($message, 0, $severity, $file, $line);
});

$who = isset($argv[1]) ? (string) $argv[1] : 'visitor';
$notice = !isset($argv[2]) || ($argv[2] !== '0');

define('PG_FUNCTIONS_DIR', dirname(dirname(__DIR__)) . '/pinegrap');
define('ENCRYPTION_KEY', 'a key of the tests');
define('PATH', '/');
define('OUTPUT_PATH', '/');
define('SOFTWARE_DIRECTORY', 'pinegrap');
define('OUTPUT_SOFTWARE_DIRECTORY', 'pinegrap');
define('COOKIE_CONSENT', $notice);
define('GOOGLE_ANALYTICS', true);
define('GOOGLE_ANALYTICS_WEB_PROPERTY_ID', 'G-ABC1234');
define('ECOMMERCE_CREDIT_DEBIT_CARD', false);
define('ECOMMERCE_PAYMENT_GATEWAY', '');
define('BASE_CURRENCY_CODE', 'USD');
define('ORGANIZATION_NAME', 'The shop');
define('PG_EXPERIMENT_COOKIE', 'pg_exp');
define('USER_LOGGED_IN', in_array($who, array('member', 'staff', 'panel'), true));
define('USER_ROLE', ($who === 'panel') ? 1 : 3);

$_SERVER['REQUEST_METHOD'] = 'GET';
$_SERVER['HTTP_HOST'] = 'example.com';
$_SERVER['HTTP_USER_AGENT'] = 'Mozilla/5.0';
$_SERVER['REMOTE_ADDR'] = '192.0.2.1';
$_COOKIE = array('pg_consent' => '1.a1.m1');
$_GET = array();
$_SESSION = array('software' => array(), 'ecommerce' => array('completed_order_id' => 7));

if ($who === 'staff') {
	$_SESSION['software']['logged_in_as_different_user'] = true;
} elseif ($who === 'ghost') {
	$_SESSION['software']['ghost'] = true;
}

class db { public static $con = true; }

$ran = array();

// The statements of one place, by the table each writes.
function tags_written($place)
{
	global $ran;

	$ran = array();
	$place();
	$tables = array();

	foreach ($ran as $sql) {
		if (preg_match('/^\s*(?:INSERT INTO|UPDATE)\s+(\w+)/', $sql, $found)) {
			$tables[$found[1]] = true;
		}
	}

	return array_keys($tables);
}

function db_q($sql, $params = array()) { $GLOBALS['ran'][] = $sql; return true; }
function db($sql) { $GLOBALS['ran'][] = $sql; return ''; }
function db_value($sql) { return ''; }
function db_item($sql) { return array('order_number' => '1001', 'order_date' => 0, 'total' => 1500, 'tax' => 0, 'shipping' => 0); }
function db_items($sql) { return array(array('product_name' => 'A1', 'short_description' => 'Mug', 'price' => 1500, 'quantity' => 1)); }
function tags_rows($result) { return 0; }
function tags_assoc($result) { return array('landing_page_name' => ''); }
function tags_id() { return 5; }
function e($value) { return addslashes((string) $value); }
function escape($value) { return e($value); }
function h($value) { return htmlspecialchars((string) $value, ENT_QUOTES); }
function lang($text) { return is_array($text) ? $text['string'] : $text; }
function output_error($message) { throw new RuntimeException($message); }
function escape_javascript($text) { return addslashes((string) $text); }
function pg_regex_replacement($text) { return addcslashes($text, '\\$'); }
function pg_schema_has($table, $column = '') { return ($table === 'orders') ? false : true; }
function pg_seo_rendering() { return false; }
function pg_request_is_automated() { return false; }
function pg_request_is_head($server) { return false; }
function pg_request_is_panel_preview($get, $signed_in) { return false; }
function pg_sign_in_cookie_name() { return 'pg_sign_in'; }
function pg_config_text($name) { return ''; }
function pg_product_store_name($text, $name) { return $text; }
function pg_js_bundle_urls($path) { return array('/pinegrap/' . $path); }
function pg_experiment_running_for_goals($ids, $kind) { return array(array('id' => 3)); }
function pg_experiment_bucket_read() { return array(3 => 'b'); }
function pg_experiment_goal_seen_read() { return array(); }
function pg_experiment_goal_lines() { return array('lines' => array(array(3, 9)), 'seen' => array()); }
function pg_experiment_goal_rate_exceeded() { return false; }
function pg_experiment_bucket_write() { }
function pg_experiment_day_number($day) { return 1; }
function pg_experiment_count_goal($id, $variant) { $GLOBALS['ran'][] = 'INSERT INTO experiment_hourly'; }
function pg_site_search_language() { return 'en'; }
function pg_site_search_term($term) { return $term; }
function pg_site_search_key($day, $term) { return $term; }
function pg_site_search_seen($key) { return false; }
function pg_site_search_stats_ready() { return true; }
function pg_visitor_visit_returned($set = null) { return false; }
function get_tracking_code() { return ''; }
function get_affiliate_code() { return ''; }
function pg_visitor_code_tags() { return null; }
function pg_visitor_ip_match_ready() { return false; }
function pg_visitor_same_visit_query() { return array('SELECT id FROM visitors', array()); }
function pg_visitor_rollup_ready() { return true; }
function pg_visitor_view_awaits_backfill() { return false; }
function pg_track_content() { return array('type' => '', 'id' => 0); }
function pg_lead_request_browser() { }
function pg_lead_page_view($id, $name) { }

require_once(PG_FUNCTIONS_DIR . '/includes/fn/lead_journey.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/consent.php');

function tags_source($file)
{
	return str_replace("\r\n", "\n", (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file));
}

// The functions $names of a file, from its own text.
function tags_load($file, array $names)
{
	$source = tags_source($file);

	foreach ($names as $name) {
		if (!preg_match('/^function &?' . $name . '\(.*?^\}/ms', $source, $found)) {
			throw new RuntimeException($name . '() is not in ' . $file);
		}

		eval(str_replace(array('mysqli_num_rows(', 'mysqli_fetch_assoc(', 'mysqli_insert_id('), array('tags_rows(', 'tags_assoc(', 'tags_id('), $found[0]));
	}
}

// The text of a file from one mark up to another.
function tags_part($file, $from, $to)
{
	$source = tags_source($file);
	$start = strpos($source, $from);
	$end = ($start === false) ? false : strpos($source, $to, $start);

	if ($end === false) {
		throw new RuntimeException($from . ' is not in ' . $file);
	}

	return substr($source, $start, $end - $start);
}

tags_load('includes/fn/seo.php', array('init_tracking', 'update_visitor_page_data', 'pg_record_visitor_page_view', 'pg_record_visitor_session'));
tags_load('includes/fn/site_search_stats.php', array('pg_site_search_user_countable', 'pg_site_search_countable', 'pg_site_search_upsert_sql', 'pg_site_search_count', 'pg_site_search_click'));
tags_load('includes/fn/auto_dialog_counts.php', array('pg_auto_dialog_count_allowed'));
tags_load('includes/fn/page_vitals.php', array('pg_vitals_beacon_wanted', 'pg_vitals_beacon_tag', 'pg_vitals_beacon_inject', 'pg_vitals_ready'));
tags_load('includes/fn/experiments.php', array('pg_experiment_request_context', 'pg_experiment_request_excluded', 'pg_experiment_goal'));
tags_load('includes/fn/widgets.php', array('pg_sw_should_count_record_view'));

function pg_vitals_sign($page_id, $key, $day) { return 'signed'; }

$whole = '<html><head></head><body><p>Text</p></body></html>';
$out = array();

// The Google tag of a drawn page, and the purchase on the order receipt.
$tag = function ($page_type) use ($whole) {
	$content = $whole;
	$mode = 'preview';

	eval(tags_part('get_page_content.php', '$google_analytics_tag_id = strtoupper(', '// if the mode is edit, then output the edit region'));

	return $content;
};
$out['google_tag'] = strpos($tag('standard'), 'googletagmanager.com') !== false;
$out['google_purchase'] = strpos($tag('order receipt'), "'purchase'") !== false;

// A page with a held pixel, one marked but written to run, a script nobody
// marked and a marked player, finished as get_page_content() finishes it.
$pasted = str_replace('<p>Text</p>', '<p>Text</p>'
	. '<script type="text/plain" data-pg-consent="marketing" data-pg-consent-name="Held Pixel">held_pixel();</script>'
	. '<script data-pg-consent="analytics" data-pg-consent-name="Live Counter" src="https://counter.example/live.js"></script>'
	. '<script>chat_box();</script>'
	. '<iframe data-pg-consent="marketing" data-pg-consent-name="Player" src="https://player.example/1"></iframe>', $whole);
$finished = pg_consent_finish(pg_consent_inject($pasted));
$out['marked_scripts'] = array(
	'held'    => preg_match('/<script[^>]*data-pg-consent="marketing"[^>]*>held_pixel/', $finished) === 1,
	'to_run'  => strpos($finished, 'counter.example') !== false,
	'denied'  => (strpos($finished, '"analytics_storage":"denied"') !== false) && (strpos($finished, '"granted"') === false),
	'mark'    => strpos($finished, '<!--pg-consent-') !== false,
	'listed'  => (strpos($finished, 'Held Pixel</') !== false) && (strpos($finished, 'Live Counter</') !== false),
	'notice'  => strpos($finished, 'id="pg-cc"') !== false,
	'unmarked' => strpos($finished, '<script>chat_box();</script>') !== false,
	'player'  => strpos($finished, 'player.example/1') !== false,
	'text'    => strpos($finished, '<p>Text</p>') !== false,
);

$out['visitor_row'] = tags_written(function () { init_tracking(); });
$out['page_view'] = tags_written(function () { update_visitor_page_data('about', 4); });
$out['site_search'] = tags_written(function () { pg_site_search_count('mug', 2); });
$out['site_search_click'] = tags_written(function () { pg_site_search_click('mug', '/mug'); });
$out['popup'] = pg_auto_dialog_count_allowed();
$out['article_view'] = pg_sw_should_count_record_view(array('form_id' => 5, 'page_id' => 7), 'GET', false);
$out['experiment_served'] = pg_experiment_request_excluded(pg_experiment_request_context('preview')) === '';
$out['experiment_goal'] = tags_written(function () { pg_experiment_goal('order'); });

// The page speed beacon as get_page.php asks for it.
$beacon = function () use ($whole) {
	$content = $whole;
	$page_id = 4;
	$rendered_html_page = true;
	$toolbar = $pg_panel_preview = false;
	$user = USER_LOGGED_IN ? array('role' => USER_ROLE) : null;

	eval(tags_part('get_page.php', "if (function_exists('pg_vitals_beacon_inject'))", '// The clicks and scroll depth script'));

	return $content;
};
$out['page_speed'] = strpos($beacon(), 'pg_vitals') !== false;

echo json_encode($out);
