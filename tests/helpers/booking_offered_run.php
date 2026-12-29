<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Asks the booking widget's doors as one visitor over a stored site in SQLite,
 * in a process of its own, for tests/booking_offered_test.php. The folder it
 * is given holds the site and the kept reading, so two runs are two requests
 * of one site. The answer is one JSON object.
 *
 * booking_offered_run.php <folder> <visitor> [<how the page was reached>]
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (PHP_SAPI !== 'cli') {
	exit;
}

error_reporting(E_ALL);
require __DIR__ . '/sqlite.php';
set_error_handler(function ($level, $message, $file, $line) {
	if (!(error_reporting() & $level)) {
		return false;
	}

	throw new ErrorException($message, 0, $level, $file, $line);
});

$source = dirname(dirname(__DIR__)) . '/pinegrap';
$site = $argv[1];

// The doors load the rule from here; what it keeps is written here.
foreach (array('/includes/fn', '/data/cache') as $directory) {
	if (!is_dir($site . $directory)) {
		mkdir($site . $directory, 0775, true);
	}
}

define('PG_FUNCTIONS_DIR', $site);
define('VERSION', '1.0');
define('PG_PAGE_CACHE_LOCK_SECONDS', 30);

foreach (array('booking_offered', 'menu_use', 'region_right_status') as $name) {
	copy($source . '/includes/fn/' . $name . '.php', $site . '/includes/fn/' . $name . '.php');
}

// id, role, member
$visitors = array(
	'visitor' => null,
	'as guest' => null,
	'form sent' => null,
	'customer' => array(8, 3, false),
	'private' => array(7, 3, false),
	'member' => array(8, 3, true),
	'staff' => array(9, 2, false),
);
$who = $visitors[$argv[2]];
$_SESSION = array('software' => array());

if ($argv[2] === 'as guest') {
	$_SESSION['software']['guest'] = true;
} elseif ($argv[2] === 'form sent') {
	$_SESSION['software']['submitted_form_reference_codes'] = array('AB12');
}

define('USER_LOGGED_IN', $who !== null);

if ($who) {
	define('USER_ID', $who[0]);
	define('USER_ROLE', $who[1]);
	define('USER_MEMBER', $who[2]);
}

// The endpoint of a page in another language, and a page inside a frame of
// another site; a cached page brings no session, as each visitor here.
if (($argv[3] ?? '') === 'language') {
	$_GET['pg_lang'] = 'tr';
} elseif (($argv[3] ?? '') === 'frame') {
	$_SERVER['HTTP_REFERER'] = 'https://other.example/';
}

$pdo = pg_test_sqlite(array('LOCATE' => function ($needle, $text) {
	$at = strpos((string) $text, (string) $needle);

	return ($at === false) ? 0 : $at + 1;
}), $site . '/site.sqlite');
$asked = array();

function e($value) { return str_replace("'", "''", (string) $value); }
function escape($value) { return e($value); }
function escape_like($value) { return $value; }
function h($value) { return htmlspecialchars((string) $value, ENT_QUOTES); }
function lang($text) { return $text; }

// LIKE has no escape character in SQLite until one is named.
function db_items($sql)
{
	global $pdo, $asked;
	$asked[] = $sql;

	return $pdo->query(str_replace(array('\\_', 'BINARY '), array('_', ''), $sql))->fetchAll(PDO::FETCH_ASSOC);
}

function db_item($sql) { $rows = db_items($sql); return $rows ? $rows[0] : null; }
function db_values($sql) { return array_map('current', db_items($sql)); }
function db_value($sql) { $rows = db_values($sql); return $rows ? $rows[0] : null; }
function db($sql) { return db_value($sql); }
function pg_schema_has($table, $column = '') { return true; }
function pg_page_cache_generation() { return (int) db_value('SELECT page_cache_generation FROM config'); }
function pg_recycle_bin_folder_ids() { return array(90); }
function pg_recycle_bin_folder_id() { return 90; }
function pg_page_draft_ready() { return true; }
function pg_folder_hidden($id, $person = null) { return false; }
function pg_folder_rooms() { return array(); }
function pg_multi_page_design_ready() { return true; }
function pg_auto_dialog_audience_shows($audience, $has_cart) { return true; }

// The widget numbered n offers the service numbered n.
function pg_expand_nested_components($html)
{
	return preg_replace('/<!--pg-system-widget:(\d+)-->/', '<button data-pg-booking-service="$1">Pick</button>', $html);
}

// What the two doors ask before the rule; the first thing asked after it
// says that they let the visitor in.
function pg_booking_widget_data() { return array(array_map(function ($id) { return array('id' => $id); }, range(101, 121)), array(array('id' => 5))); }
function pg_booking_service_staff($service, $staff) { return $staff; }
function pg_booking_widget_details_clean($request) { return array('values' => array(), 'errors' => array()); }
function pg_booking_confirm_matches($slot, $request) { return true; }
function pg_booking_widget_policy() { throw new DomainException('let in'); }

/** The source of the named functions, as the file declares them. */
function booking_offered_run_source($file, array $names)
{
	$text = str_replace("\r\n", "\n", (string) file_get_contents($file));
	$code = '';

	foreach ($names as $name) {
		if (!preg_match('/^function ' . $name . '\(.*?^\}$/ms', $text, $match)) {
			throw new Exception($name . '() is not in ' . basename($file));
		}

		$code .= $match[0] . "\n";
	}

	return $code;
}

$fn = $source . '/includes/fn/';
require $source . '/includes/authentication.php';
eval(booking_offered_run_source($fn . 'page_cache.php', array('pg_page_cache_held_lock', 'pg_page_cache_lock', 'pg_page_cache_write', 'pg_page_cache_unlock')));
eval(booking_offered_run_source($fn . 'designer.php', array('pg_page_draft_folder_id', 'pg_page_is_draft', 'pg_page_view_checker', 'pg_page_drafts_unplaced', 'pg_page_publish_place', 'pg_page_top_folder_id', 'pg_binned_folder_was_public', 'pg_binned_folder_type', 'pg_page_draft_view_access', 'pg_page_draft_judged_folders', 'pg_page_draft_targets', 'pg_page_off_site_folder_ids')));
eval(booking_offered_run_source($fn . 'auto_dialogs.php', array('pg_auto_dialogs_for_page', 'pg_auto_dialog_components_found', 'pg_auto_dialog_content',
	'pg_auto_dialog_content_choices', 'pg_auto_dialogs_on_page', 'pg_auto_dialog_open_settings', 'pg_auto_dialog_open_choices')));
eval(booking_offered_run_source($fn . 'widgets_booking.php', array('pg_booking_not_offered', 'pg_booking_slots_request', 'pg_booking_confirm_request')));

$answer = array('hours' => array(), 'booking' => array(), 'refused' => array());

// 999 is no service at all.
foreach (array_merge(range(101, 121), array(999)) as $id) {
	foreach (array('month', 'day', 'hold') as $action) {
		try {
			$said = pg_booking_slots_request(array('action' => $action, 'service' => $id), 1000);
			$answer['refused'][json_encode($said)] = 1;
			$let_in = false;
		} catch (DomainException $door) {
			$let_in = true;
		}

		if ($let_in) {
			$answer['hours'][$id][] = $action;
		}
	}

	$_SESSION['software']['booking_hold'] = 1;
	$_SESSION['software']['booking_hold_slot'] = array($id, 5, 2000);

	try {
		$answer['refused'][json_encode(pg_booking_confirm_request(array(), 1000))] = 1;
	} catch (DomainException $door) {
		$answer['booking'][] = $id;
	}
}

$answer['pages_read'] = count(array_filter($asked, function ($sql) {
	return strpos($sql, 'page_tree_code') !== false;
}));

echo json_encode($answer);
