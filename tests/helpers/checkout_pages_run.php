<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Runs the pages of the checkout steps (includes/fn/checkout_next_page.php,
 * includes/fn/page_answer.php) and the start page of a new account
 * (includes/fn/panel_entry.php) over pages, folders and components held in
 * arrays, with the real folder access of includes/authentication.php. Prints
 * the outcomes as JSON after @@RESULT@@.
 *
 * Usage: php checkout_pages_run.php guest|chosen-guest|member|member-in|manager
 *
 * Not a test file: tests/checkout_step_pages_test.php runs it as a process of
 * its own, because it declares its own database helpers.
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
ini_set('display_errors', '1');

$who = (string) ($argv[1] ?? 'guest');

// Folder id => name, parent, access type, archived.
$run_folders = array(
	1 => array('public', 0, 'public', '0'),
	2 => array('registration', 1, 'registration', '0'),
	3 => array('private', 1, 'private', '0'),
	4 => array('membership', 1, 'membership', '0'),
	5 => array('guest', 1, 'guest', '0'),
	6 => array('archived', 1, 'public', '1'),
	7 => array('bin', 1, 'public', '0'),
);

// Page id => type, folder: a page of each type in each folder, its id the
// type's hundred and the folder's id.
$run_types = array(1 => 'shipping address and arrival', 2 => 'shipping method', 3 => 'billing information', 4 => 'order preview', 5 => 'express order', 6 => 'order form', 7 => 'standard');
$run_pages = array();

foreach ($run_types as $hundred => $type) {
	foreach (array_keys($run_folders) as $folder_id) {
		$run_pages[$hundred * 100 + $folder_id] = array($type, $folder_id);
	}
}

// Designed pages: 801 has the billing row its widget wrote, 802 carries the
// Shipping Method widget, 803 a component with that widget inside, 804 another.
foreach (array(801, 802, 803, 804) as $id) {
	$run_pages[$id] = array('standard', 1);
}

$run_rows = array('billing_information_pages' => array(301 => 403, 302 => 0, 801 => 401), 'shipping_method_pages' => array(201 => 303, 202 => 701));
$run_trees = array(802 => '{"children":[{"sharedId":50}]}', 803 => '{"children":[{"sharedId":51}]}', 804 => '{"children":[{"sharedId":52}]}');
$run_components = array(
	50 => array('{}', '{"regionType":"shipping_method","next_page_id":304}'),
	51 => array('{"children":[{"sharedId":52},{"sharedId":53}]}', ''),
	52 => array('{"children":[{"sharedId":51}]}', '{"regionType":"cart"}'),
	53 => array('{}', '{"regionType":"shipping_method","next_page_id":0}'),
);
// Component 52 leads back to 51, so page 804 reaches the widget as well; the
// loop ends. Page 701 is a plain page a step may have as its next page.

function escape($value) { return addslashes((string) $value); }
function e($value) { return addslashes((string) $value); }
function waf_config_row() { return array('recycle_folder_id' => '7'); }
function pg_multi_page_design_ready() { return true; }
function pg_page_tree_json($page_id) { return $GLOBALS['run_trees'][(int) $page_id] ?? ''; }
function pg_recycle_page_binned($page_id) { return ($GLOBALS['run_pages'][(int) $page_id][1] ?? 0) === 7; }
function pg_folder_hidden($id, $person = null) { return false; }
function pg_recycle_bin_folder_ids() { return array(7); }
function pg_designer_not_binned_sql_for($ids, $column) { return ''; }
function pg_page_off_site_folder_ids() { return array(7); }
function pg_payment_is_return_mode($mode) { return $mode === 'stripe_return'; }
function pg_page_view_access($page_id, $folder_id, $always = false) { return check_view_access($folder_id, $always); }
function pg_preview_as_page_view_access($page_id, $folder_id) { return check_view_access($folder_id); }
function _pg_sw_open_widget_page_name($kind, $style_id = 0) { return ''; }

function pg_sw_tree_shared_ids($json)
{
	return preg_match_all('/"sharedId":(\d+)/', $json, $match) ? array_map('intval', $match[1]) : array();
}

function db_items($sql)
{
	if (preg_match("/FROM aclfolder WHERE aclfolder_user = '(\d+)'/", $sql, $match)) {
		return (($GLOBALS['who'] === 'member-in') && ($match[1] === '7'))
			? array(array('aclfolder_folder' => '3', 'rights' => '1', 'expiration_date' => '0000-00-00')) : array();
	}

	$rows = array();

	if (preg_match('/FROM shared_components WHERE id IN \(([\d, ]+)\)/', $sql, $match)) {
		foreach (explode(',', $match[1]) as $id) {
			$row = $GLOBALS['run_components'][(int) $id];
			$rows[] = array('id' => (string) (int) $id, 'tree_json' => $row[0], 'system_region_config' => $row[1]);
		}

		return $rows;
	}

	if (preg_match("/FROM page WHERE page_type = '([^']*)'/", $sql, $match)) {
		foreach ($GLOBALS['run_pages'] as $id => $page) {
			if (($page[0] === $match[1]) && ($page[1] !== 7)) {
				$rows[] = array('page_id' => (string) $id, 'page_folder' => (string) $page[1]);
			}
		}

		return $rows;
	}

	foreach ($GLOBALS['run_folders'] as $id => $folder) {
		$rows[] = array('folder_id' => (string) $id, 'folder_parent' => (string) $folder[1], 'folder_access_control_type' => $folder[2]);
	}

	return $rows;
}

function db_item($sql)
{
	if (strpos($sql, 'FROM page') !== false) {
		preg_match("/page\.page_id = '(\d+)'/", $sql, $match);
		$id = (int) $match[1];
		$page = $GLOBALS['run_pages'][$id] ?? null;

		if (!$page) {
			return null;
		}

		$open = (strpos($sql, 'page_type') === false)
			|| (preg_match("/page_type = '([^']*)'/", $sql, $type) && ($type[1] === $page[0]))
			|| (preg_match('/SELECT 1 FROM (\w+)/', $sql, $table) && isset($GLOBALS['run_rows'][$table[1]][$id]));

		return $open ? array('page_id' => (string) $id, 'page_name' => 'p' . $id, 'page_folder' => (string) $page[1], 'folder_archived' => $GLOBALS['run_folders'][$page[1]][3]) : null;
	}

	if (preg_match("/FROM contacts WHERE id = '(\d+)'/", $sql, $match)) {
		$contacts = array(21 => array('M1', '0000-00-00'), 22 => array('M2', '2001-01-01'), 23 => array('', '0000-00-00'));

		return array('member_id' => $contacts[(int) $match[1]][0], 'expiration_date' => $contacts[(int) $match[1]][1]);
	}

	throw new Exception('Unexpected query: ' . $sql);
}

function db_value($sql)
{
	if (preg_match("/SELECT (page_id|page_style|page_folder|page_type) FROM page WHERE page_id = '(\d+)'/", $sql, $match)) {
		$page = $GLOBALS['run_pages'][(int) $match[2]] ?? null;
		$of = $page ? array('page_id' => $match[2], 'page_style' => '0', 'page_folder' => (string) $page[1], 'page_type' => $page[0]) : array();

		return $of[$match[1]] ?? null;
	}

	// A style's code: no page here has regions in it.
	if (strpos($sql, 'SELECT style.style_code') === 0) {
		return '';
	}

	if (preg_match("/SELECT next_page_id FROM (\w+) WHERE page_id = '(\d+)'/", $sql, $match)) {
		return $GLOBALS['run_rows'][$match[1]][(int) $match[2]] ?? null;
	}

	throw new Exception('Unexpected query: ' . $sql);
}

$signed_in = in_array($who, array('member', 'member-in', 'manager'), true);
define('USER_LOGGED_IN', $signed_in);
define('USER_ID', $signed_in ? 7 : 0);
define('USER_ROLE', ($who === 'manager') ? 2 : 3);
define('USER_MEMBER', $who === 'member-in');
$_SESSION = ($who === 'chosen-guest') ? array('software' => array('guest' => true)) : array();

define('PG_FUNCTIONS_DIR', dirname(dirname(__DIR__)) . '/pinegrap');
require_once(PG_FUNCTIONS_DIR . '/includes/authentication.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/page_answer.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/checkout_next_page.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_completion.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/membership.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/panel_entry.php');

$result = array();

// The folders whose page of the type the step answers for.
foreach (array_slice($run_types, 0, 6, true) as $hundred => $type) {
	$result['steps'][$type] = array();

	foreach ($run_folders as $folder_id => $folder) {
		if (pg_page_for_visitor((string) ($hundred * 100 + $folder_id), $type, true) !== null) {
			$result['steps'][$type][] = $folder[0];
		}
	}

	$result['other'][$type] = pg_page_for_visitor('701', $type, true);
	$result['gone'][$type] = array(pg_page_for_visitor('999', $type, true), pg_page_for_visitor('', $type, true), pg_page_for_visitor(array('101'), $type, true));
}

$result['designed'] = array(
	'billing' => pg_page_for_visitor('801', 'billing information', true)['page_id'] ?? null,
	'method' => pg_page_for_visitor('802', 'shipping method', true)['page_id'] ?? null,
	'method in a component' => pg_page_for_visitor('803', 'shipping method', true)['page_id'] ?? null,
	'components in a circle' => pg_page_for_visitor('804', 'shipping method', true)['page_id'] ?? null,
	'no such widget' => pg_page_for_visitor('801', 'shipping method', true)['page_id'] ?? null,
	'widget, not billing' => pg_page_for_visitor('802', 'billing information', true)['page_id'] ?? null,
);

// Step, its page, the posted next page => where it goes.
foreach (array(
	array('shipping_method', 201, '303'), array('shipping_method', 201, ''), array('shipping_method', 201, '301'), array('shipping_method', 201, '302'),
	array('shipping_method', 201, '304'), array('shipping_method', 201, '306'), array('shipping_method', 201, '307'), array('shipping_method', 201, '701'),
	array('shipping_method', 201, '501'), array('shipping_method', 201, '999'), array('shipping_method', 201, array('301')),
	array('shipping_method', 202, '701'), array('shipping_method', 202, '703'), array('shipping_method', 802, '304'), array('shipping_method', 802, '801'),
	array('shipping_method', 803, '303'), array('billing_information', 301, '403'), array('billing_information', 301, '404'),
	array('billing_information', 301, '401'), array('billing_information', 302, '403'), array('billing_information', 302, ''),
) as $case) {
	$result['next'][$case[0] . ' ' . $case[1] . ' ' . json_encode($case[2])] = pg_checkout_posted_next_page_id($case[0], $case[1], $case[2]);
}

// An order placed from a page, and the way back from a payment service.
$known = function ($get, $post, $returning) {
	$_GET = $get;
	$_POST = $post;

	return pg_checkout_step_page_known('express order', $returning);
};
$result['placed'] = array(
	'open' => $known(array(), array('page_id' => '501'), false),
	'kept' => $_SESSION['ecommerce']['placed_from_page_id'] ?? null,
	'closed' => $known(array(), array('page_id' => '503'), false),
	'kept after a refusal' => $_SESSION['ecommerce']['placed_from_page_id'] ?? null,
	'address alone' => $known(array('page_id' => '501'), array('page_id' => '503'), false),
);
$result['return'] = array(
	'the page it was placed from' => $known(array('page_id' => '501'), array(), true),
	'another open one' => $known(array('page_id' => '502'), array(), true),
	'a closed one' => $known(array('page_id' => '503'), array(), true),
	'a closed one, posted' => $known(array('page_id' => '501'), array('page_id' => '503'), true),
	'a closed one, letters after it' => $known(array('page_id' => '503x'), array(), true),
	'another type' => $known(array('page_id' => '701'), array(), true),
	'none' => $known(array(), array(), true),
);
$_SESSION['ecommerce']['placed_from_page_id'] = 503;
$result['return']['placed from, closed since'] = $known(array('page_id' => '503'), array(), true);

// The start page a link chose, for a sign-up without and with a contact.
foreach ($run_folders as $folder_id => $folder) {
	$_SESSION['software']['start_page_id'] = 700 + $folder_id;
	$result['start'][$folder[0]] = array(pg_sign_up_start_page_id(), pg_sign_up_start_page_id(21), pg_sign_up_start_page_id(22), pg_sign_up_start_page_id(23));
}

$_SESSION['software']['start_page_id'] = 999;
$result['start']['gone'] = array(pg_sign_up_start_page_id(21));
unset($_SESSION['software']['start_page_id']);
$result['start']['none'] = array(pg_sign_up_start_page_id(21));

echo '@@RESULT@@' . json_encode($result);
