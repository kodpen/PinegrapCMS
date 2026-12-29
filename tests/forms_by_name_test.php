<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the forms held by their form name: the Form submissions card's
 * rows (includes/dashboard/v2/cards/forms.php) join the page forms of one
 * name into one bar with their total, most first, and a row's link opens
 * Submitted Forms on all its pages; the API's read of forms
 * (includes/api/resources/forms.php) groups the same pages by name.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/dashboard/v2/layout.php');
require_once(PG_FUNCTIONS_DIR . '/includes/dashboard/v2/run.php');
require_once(PG_FUNCTIONS_DIR . '/includes/dashboard/v2/cards/forms.php');
if (!defined('PG_API_PANEL')) {
	define('PG_API_PANEL', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/api/resources/forms.php');

// Two pages of one name are one row with their total, matched without case;
// a page without a form name stays a row of its own.
function test_forms_by_name_rows_join_one_name()
{
	$groups = array(
		array('page_id' => '31', 'submissions' => '4', 'content' => '0'),
		array('page_id' => '30', 'submissions' => '6', 'content' => '0'),
		array('page_id' => '32', 'submissions' => '8', 'content' => '0'),
		array('page_id' => '33', 'submissions' => '2', 'content' => '0'),
	);
	$names = array(
		30 => array('form_name' => 'Contact', 'page_name' => 'contact-us'),
		31 => array('form_name' => ' contact ', 'page_name' => 'about'),
		32 => array('form_name' => '', 'page_name' => 'quote-request'),
		33 => array('form_name' => 'Newsletter', 'page_name' => 'news'),
	);

	$rows = pg_dashboard_v2_forms_rows($groups, $names);

	pg_assert_same(3, count($rows), 'two pages of one name are one row');
	pg_assert_same('Contact', $rows[0]['name'], 'the name joins the pages');
	pg_assert_same(10, $rows[0]['submissions'], 'with their total');
	pg_assert_same(array(30, 31), $rows[0]['page_ids'], 'every page of the name');
	pg_assert_same(30, $rows[0]['page_id'], 'the first page');
	pg_assert_same('quote-request', $rows[1]['name'], 'a page without a form name on its own');
	pg_assert_same(array(32), $rows[1]['page_ids']);
	pg_assert_same('Newsletter', $rows[2]['name']);
}

// The order: by the joined total, most first, content forms after, ties by
// their first page; at most five rows.
function test_forms_by_name_rows_order()
{
	$groups = array(
		array('page_id' => '40', 'submissions' => '5', 'content' => '0'),
		array('page_id' => '41', 'submissions' => '7', 'content' => '0'),
		array('page_id' => '42', 'submissions' => '5', 'content' => '0'),
		array('page_id' => '43', 'submissions' => '50', 'content' => '1'),
		array('page_id' => '44', 'submissions' => '1', 'content' => '0'),
		array('page_id' => '45', 'submissions' => '1', 'content' => '0'),
		array('page_id' => '46', 'submissions' => '1', 'content' => '0'),
	);
	$names = array(
		40 => array('form_name' => 'Apply', 'page_name' => 'a'),
		42 => array('form_name' => 'Apply', 'page_name' => 'b'),
		43 => array('form_name' => 'Blog', 'page_name' => 'blog'),
		44 => array('form_name' => 'One', 'page_name' => 'c'),
		45 => array('form_name' => 'Two', 'page_name' => 'd'),
		46 => array('form_name' => 'Three', 'page_name' => 'e'),
	);

	$rows = pg_dashboard_v2_forms_rows($groups, $names);

	pg_assert_same(array('Apply', '41', 'One', 'Two', 'Three'), array_map(function ($row) {
		return ($row['name'] === 'Custom Form') ? (string) $row['page_id'] : $row['name'];
	}, $rows), 'the joined total outranks a single page, ties by first page, five rows, content left out past them');
	pg_assert_same(10, $rows[0]['submissions']);
}

// A row's link: one page is the chooser's form; a name on several pages is
// the advanced filters with those pages and every narrowing filter emptied.
function test_forms_by_name_row_link()
{
	pg_assert_same(array('custom_form' => '30'), pg_dashboard_v2_forms_row_query(array(30), array(7, 8)), 'one page');

	$query = pg_dashboard_v2_forms_row_query(array(31, 30), array(7, 9));

	pg_assert_same('true', $query['advanced_filters'], 'the advanced filters');
	pg_assert_same(array('31', '30'), $query['custom_forms'], 'every page of the name');
	pg_assert_same('', $query['status'], 'complete and incomplete');
	pg_assert_same('', $query['reference_code'], 'a box emptied');
	pg_assert_same('', $query['form_field_7'], 'a field filter emptied');
	pg_assert_same('', $query['form_field_9']);

	$url = pg_dashboard_v2_forms_url($query, mktime(0, 0, 0, 6, 1, 2026), mktime(23, 59, 59, 6, 7, 2026));

	pg_assert_contains('advanced_filters=true', $url, 'the defaults give way');
	pg_assert_contains('custom_forms%5B0%5D=31', $url, 'the pages in the link');
	pg_assert_contains('answered=&', $url, 'the other filters still cleared');
}

// The API groups the page forms of one name the same way.
function test_forms_by_name_api_groups()
{
	$groups = api_form_name_groups(array(
		array('page_id' => '12', 'form_name' => 'Contact', 'submission_count' => '3'),
		array('page_id' => '10', 'form_name' => 'CONTACT ', 'submission_count' => '4'),
		array('page_id' => '11', 'form_name' => '', 'submission_count' => '9'),
	));

	pg_assert_same(array('contact'), array_keys($groups), 'one name, a nameless page left out');
	pg_assert_same(array(10, 12), $groups['contact']['page_ids']);
	pg_assert_same(7, $groups['contact']['submission_count']);

	$schema = api_form_schema();
	pg_assert_same('integer[]', $schema['form_page_ids'], 'fields added');
	pg_assert_same('integer', $schema['submission_count'], 'none removed');

	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/api/resources/forms.php');
	pg_assert_contains('api_form_rows_with_names($rows, $owner)', $source, 'the list reads the names');
	pg_assert_contains('api_form_rows_with_names(array($row), $owner)', $source, 'and the single form');
	pg_assert_contains(': array((int)$row[\'page_id\'])', $source, 'a form alone is its own group');
}

// GET /forms lists every page that has fields; the row says whether POST
// /forms/{id}/submissions takes one there, by the condition that call asks.
function test_forms_by_name_says_which_takes_a_submission()
{
	pg_assert_same('boolean', api_form_schema()['takes_submissions'], 'declared');

	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/api/resources/forms.php');
	pg_assert_contains("'takes_submissions' => !empty(\$row['takes_submissions'])", $source, 'on every row');
	pg_assert_same(3, substr_count($source, 'api_form_rows_taking('), 'asked for the list and for one form');
	pg_assert_same(2, substr_count($source, "pg_form_page_sql('page')"), 'by the condition the create asks');
}

// The dashboard's row for a name on several pages turns the advanced filters
// on and names the boxes in the same link: those boxes are kept, even when the
// list's filters were off, or the list opened with every form ticked.
function test_forms_by_name_row_link_keeps_its_boxes()
{
	$state = array('advanced_filters' => false, 'custom_form' => '[All]', 'custom_forms' => array('30', '31'));

	$opened = pg_submitted_form_list_advanced_toggle($state, 'true', true);
	pg_assert_true($opened['advanced_filters'] === true, 'turned on');
	pg_assert_same(array('30', '31'), $opened['custom_forms'], 'the boxes the link named');

	$plain = pg_submitted_form_list_advanced_toggle($state, 'true');
	pg_assert_false(isset($plain['custom_forms']), 'the toggle alone still ticks the picked form again');

	$source = file_get_contents(PG_FUNCTIONS_DIR . '/view_submitted_forms.php');
	pg_assert_contains("isset(\$_REQUEST['custom_forms'])", $source, 'the screen says whether the request named boxes');
}

// The forms whose reply setting decides whether "Not answered" is offered:
// the page picked inside a form name on several pages, else the forms the
// list is narrowed to.
function test_forms_by_name_reply_forms_follow_the_page_pick()
{
	$state = array('advanced_filters' => false, 'custom_form' => '30,31,32', 'form_page' => '31');
	pg_assert_same(array('31'), pg_submitted_form_list_reply_forms($state), 'the picked page');

	$state['form_page'] = '';
	pg_assert_same(array('30', '31', '32'), pg_submitted_form_list_reply_forms($state), 'every page of the name');

	$state['form_page'] = '99';
	pg_assert_same(array('30', '31', '32'), pg_submitted_form_list_reply_forms($state), 'a page not of the name is no pick');

	pg_assert_same(null, pg_submitted_form_list_reply_forms(array('custom_form' => '[All]', 'form_page' => '31')), 'every form');

	$source = file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/submitted_form_list.php');
	pg_assert_same(2, substr_count($source, '$forms = pg_submitted_form_list_reply_forms($state);'), 'none_waits and content_only read it');
}
