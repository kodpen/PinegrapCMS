<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the old address of a record that moved to another page
 * (includes/fn/record_moved_address.php, #19424): which page it leads to and
 * for whom, that a page a visitor may not open is named only while a public
 * list links the record there, that two pages never send a visitor back and
 * forth, the address under a language, the headers, and where get_page.php
 * and the router ask.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/record_moved_address.php');

// What the stand-ins answer from.
class PgTestMoved
{
	public static $views = array();   // page id => array of view settings
	public static $live = array();    // page id => folder access
	public static $section = '';      // the record's section
	public static $record = array();
	public static $listed = array();  // detail pages a public list links the record to
	public static $member = false;    // the visitor may open closed folders
	public static $staff = false;
	public static $form_on = true;
	public static $dated = false;     // the page left holds a date to today
	public static $on_time = true;
	public static $asked = 0;         // other pages asked for the record
	public static $run = 0;
}

// The product's functions over stand-ins for the database: a record view
// shows a record while the record's section is the view's own.
function record_moved_test_target($page_id)
{
	if (!function_exists('PgTestMovedRun\pg_record_moved_target')) {
		eval('namespace PgTestMovedRun; use \PgTestMoved as S;'
			. 'const LANGUAGE_PATH = "/en/";'
			. 'function defined($name) { return true; }'
			. 'function pg_sw_form_widget_form_page_id($cfg) { return $cfg["form"]; }'
			. 'function pg_sw_page_widgets($id) { $out = array(); foreach (S::$views[$id] ?? array() as $cfg) $out[] = array("id" => $id, "cfg" => $cfg + array("regionType" => "form_item_view", "form" => 7)); return $out; }'
			. 'function pg_sw_page_widget($id, $type) { $all = pg_sw_page_widgets($id); return $all ? $all[0] : null; }'
			. 'function pg_sw_record_view_filters($cfg) { return array($cfg["section"]); }'
			. 'function pg_sw_record_view_complete_only($cfg) { return true; }'
			. 'function pg_sw_record_filter_state($form, $filters, $id, $page, $complete = false) { if ($page !== 5) S::$asked++; if ($filters[0] === "date") return S::$on_time ? "pass" : "rows"; return $filters[0] === "closed" ? "closed" : ($filters[0] === S::$section ? "pass" : "rows"); }'
			. 'function pg_record_moved_date_filters($filters) { return empty(S::$dated) ? array() : array("date"); }'
			. 'function pg_record_moved_view_counts($cfg) { return empty($cfg["own"]); }'
			. 'function pg_ap_record_view_ids($form) { return array(1); }'
			. 'function pg_record_moved_live_pages($ids) { $out = array(); foreach (S::$live as $id => $access) $out[] = array("page_id" => (string) $id, "page_name" => "page-" . $id, "page_folder" => (string) $id); return $out; }'
			. 'function get_access_control_type($folder) { return S::$live[$folder]; }'
			. 'function check_view_access($folder) { return S::$live[$folder] === "public" || S::$member; }'
			. 'function pg_record_moved_listed($form, $id, $views) { return array_intersect_key(array_fill_keys(S::$listed, true), $views); }'
			. 'function pg_sw_can_edit_submitted_forms($form) { return S::$staff; }'
			. 'function db_item($sql) { return S::$form_on ? S::$record : null; }'
			. 'function pg_sw_record_named_on_page($page, $form) { return true; }'
			. 'function pg_sw_record_by_address($form, $name) { return $name === "twin" ? array("id" => 1) : array("id" => S::$record["id"]); }'
			. str_replace('static $cache = array();', '$cache = array();', pg_test_function_source('pg_record_moved_pages'))
			. pg_test_function_source('pg_record_moved_target'));
	}

	// The answer is kept per record and request: another record a case.
	$id = ++PgTestMoved::$run + 1000;
	PgTestMoved::$record = array('id' => (string) $id, 'reference_code' => 'CODE', 'address_name' => PgTestMoved::$record['address_name'] ?? 'story');

	return \PgTestMovedRun\pg_record_moved_target($page_id, 7, $id);
}

// Page 5 shows the free articles in a public folder, page 9 the ones for
// subscribers in a private one, both listed for everyone.
function record_moved_test_magazine($section)
{
	PgTestMoved::$views = array(5 => array(array('section' => 'free')), 9 => array(array('section' => 'paid')));
	PgTestMoved::$live = array(5 => 'public', 9 => 'private');
	PgTestMoved::$section = $section;
	PgTestMoved::$record = array('address_name' => 'story');
	PgTestMoved::$listed = array(5, 9);
	PgTestMoved::$member = false;
	PgTestMoved::$staff = false;
	PgTestMoved::$form_on = true;
	PgTestMoved::$dated = false;
	PgTestMoved::$on_time = true;
	PgTestMoved::$asked = 0;
}

function record_moved_test_page($id, $access, $listed = false, $opens = false, $filtered = true)
{
	return array('page_id' => $id, 'access' => $access, 'filtered' => $filtered, 'listed' => $listed, 'opens' => $opens);
}

function record_moved_test_pick($pages, $staff = false)
{
	$page = pg_record_moved_pick($pages, $staff);

	return $page ? $page['page_id'] : null;
}

// -- which page ---------------------------------------------------------------------

function test_record_moved_a_closed_page_counts_only_while_a_public_list_leads_there()
{
	foreach (array('private', 'membership') as $access) {
		pg_assert_same(9, record_moved_test_pick(array(record_moved_test_page(9, $access, true))), $access . ': listed for everyone');
		pg_assert_same(null, record_moved_test_pick(array(record_moved_test_page(9, $access))), $access . ': a desk tells nothing');
		pg_assert_same(9, record_moved_test_pick(array(record_moved_test_page(9, $access, false, true))), $access . ': a reader who may open it');
	}
	// An access type nobody knows is closed.
	pg_assert_same(null, record_moved_test_pick(array(record_moved_test_page(9, ''))));
}

function test_record_moved_staff_are_not_sent_to_the_desk()
{
	pg_assert_same(null, record_moved_test_pick(array(record_moved_test_page(9, 'private', false, true)), true), 'a draft stays on its page, marked not live');
	pg_assert_same(9, record_moved_test_pick(array(record_moved_test_page(9, 'private', true, true)), true), 'a listed page is live');
	pg_assert_same(5, record_moved_test_pick(array(record_moved_test_page(5, 'public')), true), 'and so is an open one');
}

// An e-mail's page shows every record of its form, the hidden ones too.
function test_record_moved_a_page_without_filters_needs_a_public_list()
{
	foreach (array('public', 'registration', 'private') as $access) {
		pg_assert_same(null, record_moved_test_pick(array(record_moved_test_page(9, $access, false, true, false))), $access . ': a hidden record is not led there');
		pg_assert_same(9, record_moved_test_pick(array(record_moved_test_page(9, $access, true, true, false))), $access . ': listed for everyone');
	}
}

function test_record_moved_one_stable_choice()
{
	$pages = array(
		record_moved_test_page(3, 'private', true, true),
		record_moved_test_page(4, 'registration', true),
		record_moved_test_page(6, 'public'),
		record_moved_test_page(8, 'public', true),
		record_moved_test_page(11, 'public', true),
	);

	foreach (array($pages, array_reverse($pages)) as $order) {
		pg_assert_same(8, record_moved_test_pick($order), 'open, then listed, then the lowest id');
	}

	pg_assert_same(4, record_moved_test_pick(array($pages[0], $pages[1])), 'sign-up before a closed folder');
	pg_assert_same(null, record_moved_test_pick(array()));
}

function test_record_moved_only_a_view_the_same_for_everyone_counts()
{
	pg_assert_true(pg_record_moved_view_counts(array('regionType' => 'form_item_view')));
	pg_assert_false(pg_record_moved_view_counts(array('regionType' => 'form_item_view', 'access_control' => 'submitter_only')));
	pg_assert_false(pg_record_moved_view_counts(array('regionType' => 'form_item_view', 'access_control' => 'logged_in')));
	pg_assert_false(pg_record_moved_view_counts(null));
}

// -- the whole way ------------------------------------------------------------------

function test_record_moved_there_and_back()
{
	record_moved_test_magazine('paid');
	pg_assert_same(array('address' => '/en/page-9/story', 'opens' => false), record_moved_test_target(5), 'a guest is led to the subscribers\' page, under the language');
	pg_assert_same(null, record_moved_test_target(9), 'which shows it: no way back');

	record_moved_test_magazine('free');
	pg_assert_same(array('address' => '/en/page-5/story', 'opens' => true), record_moved_test_target(9), 'moved back');
	pg_assert_same(null, record_moved_test_target(5), 'and no loop');
}

function test_record_moved_answers_as_before_when_no_page_shows_it()
{
	record_moved_test_magazine('draft');
	pg_assert_same(null, record_moved_test_target(5), 'neither page');

	record_moved_test_magazine('paid');
	PgTestMoved::$listed = array(5);
	pg_assert_same(null, record_moved_test_target(5), 'only on a closed page without a public list');
	PgTestMoved::$member = true;
	pg_assert_same('/en/page-9/story', record_moved_test_target(5)['address'], 'who may open it is sent there');

	record_moved_test_magazine('paid');
	unset(PgTestMoved::$live[9]);
	pg_assert_same(null, record_moved_test_target(5), 'its page is no longer live');

	record_moved_test_magazine('paid');
	PgTestMoved::$form_on = false;
	pg_assert_same(null, record_moved_test_target(5), 'a form switched off, or a record that is not complete');
}

// A story planned for later, or one whose day is over, has not moved: it is
// refused before any other page is asked for it, whatever that page shows.
function test_record_moved_a_planned_or_passed_date_is_refused_before_any_search()
{
	record_moved_test_magazine('paid');
	PgTestMoved::$dated = true;
	PgTestMoved::$on_time = false;
	pg_assert_same(null, record_moved_test_target(5));
	pg_assert_same(0, PgTestMoved::$asked, 'no other page was asked for it');

	PgTestMoved::$on_time = true;
	pg_assert_same('/en/page-9/story', record_moved_test_target(5)['address'], 'on its day it is found');

	$dates = array();
	foreach (array('current date', 'current date and time', 'days ago') as $dynamic) {
		$dates[] = array('field' => 'date', 'operator' => 'is less than', 'value' => '', 'dynamic_value' => $dynamic);
	}
	$others = array(array('field' => 'section', 'operator' => 'is equal to', 'value' => 'Free', 'dynamic_value' => ''),
		array('field' => 'date', 'operator' => 'is less than', 'value' => '2026-01-01', 'dynamic_value' => 'current date'));
	pg_assert_same($dates, pg_record_moved_date_filters(array_merge($others, $dates)), 'the filters that read the clock');
}

// An address that names no record looks the form's pages up as well, so its
// 404 takes as long as that of a record kept out.
function test_record_moved_an_unknown_record_takes_as_long()
{
	foreach (array('pg_record_moved_by_name', 'pg_record_moved_redirect', 'pg_record_moved_target') as $function) {
		pg_assert_contains('pg_record_moved_pages($form_page_id);', pg_test_function_source($function), $function);
	}

	$by_name = pg_test_function_source('pg_record_moved_by_name');
	pg_assert_true(strpos($by_name, 'pg_record_moved_pages(') < strpos($by_name, 'pg_sw_record_by_address('), 'before the name is known');
	$target = pg_test_function_source('pg_record_moved_target');
	pg_assert_true(strpos($target, "!== 'rows'") < strpos($target, 'pg_record_moved_pages('), 'never for a record the page shows');
}

// The redirect says what the list's own link says, and no more.
function test_record_moved_redirect_carries_only_the_address()
{
	record_moved_test_magazine('paid');
	$target = record_moved_test_target(5);
	pg_assert_same(array('address', 'opens'), array_keys($target), 'nothing else of the record leaves');
	pg_assert_same(pg_sw_record_url('page-9', 'CODE', 'story', true, '/en/'), $target['address'], 'the address a list links');
	pg_assert_same(2, count(pg_record_moved_headers('https://example.test/a')), 'no other header');
	pg_assert_contains('exit();', pg_test_function_source('pg_record_moved_redirect'), 'and no page is drawn');
}

function test_record_moved_a_page_closed_for_another_reason_sends_nobody()
{
	record_moved_test_magazine('paid');
	PgTestMoved::$views[5] = array(array('section' => 'closed'));
	pg_assert_same(null, record_moved_test_target(5), 'a filter that cannot be read');

	record_moved_test_magazine('paid');
	PgTestMoved::$views[5] = array(array('section' => 'free', 'own' => true));
	pg_assert_same(null, record_moved_test_target(5), 'a page of the visitor\'s own records');

	record_moved_test_magazine('paid');
	PgTestMoved::$views[5] = array(array('section' => 'free'), array('section' => 'paid'));
	pg_assert_same(null, record_moved_test_target(5), 'a second view of the page shows it');

	record_moved_test_magazine('paid');
	PgTestMoved::$views[9] = array(array('section' => 'paid', 'own' => true));
	pg_assert_same(null, record_moved_test_target(5), 'nobody is sent to a page of own records');
}

function test_record_moved_a_name_two_records_hold_is_not_used()
{
	record_moved_test_magazine('paid');
	PgTestMoved::$record = array('address_name' => 'twin');
	pg_assert_same('/en/page-9?r=CODE', record_moved_test_target(5)['address']);
}

// -- the answer ---------------------------------------------------------------------

function test_record_moved_redirect_is_kept_by_nobody()
{
	pg_assert_same(array('Cache-Control: private, no-store', 'Location: https://example.test/a'), pg_record_moved_headers('https://example.test/a'));

	$source = pg_test_function_source('pg_record_moved_redirect');
	pg_assert_contains('header($line, true, 302);', $source, 'the record may move back');
	pg_assert_contains("array('GET', 'HEAD')", $source, 'HEAD answers the same');
	pg_assert_same('/en/page-9/story?utm_source=mail', pg_record_address_redirect_location('/en/page-9/story', array('page' => 'page-5/story', 'utm_source' => 'mail')), 'a campaign\'s parameters stay');
}

function test_record_moved_is_asked_before_the_folder_of_the_page_left()
{
	$page = pg_test_read_source(PG_FUNCTIONS_DIR . '/get_page.php');
	$asked = strpos($page, 'pg_record_moved_redirect($page_id);');

	pg_assert_true($asked !== false, 'get_page.php asks');
	pg_assert_true($asked > strpos($page, "lang('The page that you requested is no longer available because it has been archived.')"), 'an archived page answers first');
	pg_assert_true($asked > strpos($page, 'pg_lang_redirect_page($page_id'), 'the visitor\'s language is known');
	pg_assert_true($asked < strpos($page, '$access_control_type = get_access_control_type($folder_id);'), 'before the folder');
}

// A name the filters keep out keeps its code only for a record that moved;
// the names of others answer as unknown ones.
function test_record_moved_the_router_keeps_the_code_of_a_moved_record()
{
	$source = pg_test_function_source('pg_sw_route_record_address');
	$old = strpos($source, 'pg_sw_route_old_record_address($page_id');
	$moved = strpos($source, '$record = pg_record_moved_by_name($page_id, $form_page_id, $segment);');

	pg_assert_true($old !== false && $moved !== false && $old < $moved, 'after the names of today and before');
	pg_assert_true($moved < strpos($source, "\$_GET['r'] = \$record ?"), 'before the code is given on');
}
