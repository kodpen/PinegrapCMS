<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the filters a list screen was drawn with
 * (includes/fn/list_tab.php): one browser with the same list open in two
 * tabs keeps one session, so each tab names its own filters by a key.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/list_tab.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/commission_list.php');

function test_list_tab_each_tab_finds_its_own_filters()
{
	unset($_SESSION['software']['list_tabs']);

	$first = pg_list_tab_keep('some_list', array('custom_form' => '7'));
	$second = pg_list_tab_keep('some_list', array('custom_form' => '9'));

	pg_assert_true($first !== $second, 'other filters, another key');
	pg_assert_same(array('custom_form' => '7'), pg_list_tab_state('some_list', $first));
	pg_assert_same(array('custom_form' => '9'), pg_list_tab_state('some_list', $second));
	pg_assert_same($first, pg_list_tab_keep('some_list', array('custom_form' => '7')), 'the same filters keep their key');
	pg_assert_same(null, pg_list_tab_state('other_list', $first), 'a key belongs to its list');
	pg_assert_same(null, pg_list_tab_state('some_list', 'nothing'));
	pg_assert_same(null, pg_list_tab_state('some_list', array($first)), 'a key sent as an array');
}

function test_list_tab_keeps_the_latest_and_no_request_leftovers()
{
	unset($_SESSION['software']['list_tabs']);

	$first = pg_list_tab_keep('some_list', array('n' => 0, 'token' => 'secret', 'submit_data' => 'Delete Forms', 'list_tab' => 'x'));
	pg_assert_same(array('n' => 0), pg_list_tab_state('some_list', $first), 'only the filters');

	for ($i = 1; $i < 20; $i++) {
		pg_list_tab_keep('some_list', array('n' => $i));
	}

	pg_assert_same($first, pg_list_tab_keep('some_list', array('n' => 0)), 'used again: the newest');
	pg_list_tab_keep('some_list', array('n' => 20));
	pg_assert_same(array('n' => 0), pg_list_tab_state('some_list', $first));
	pg_assert_same(20, count($_SESSION['software']['list_tabs']['some_list']));
}

function test_list_tab_posted_reads_the_selection_then_the_list()
{
	pg_assert_same('abc', pg_list_tab_posted('{"condition":{"search":"","params":{"list_tab":"abc"}},"except":[],"as_of":5}', ''));
	pg_assert_same('def', pg_list_tab_posted('{"ids":[1,2]}', '{"list_tab":"def"}'));
	pg_assert_same('', pg_list_tab_posted('{"ids":[1,2]}', null));
	pg_assert_same('', pg_list_tab_posted('x', '{"list_tab":["def"]}'));
}

function list_tab_test_range($month)
{
	return array(
		'range_picked' => true,
		'start_month' => $month, 'start_day' => '1', 'start_year' => '2026',
		'stop_month' => $month, 'stop_day' => '20', 'stop_year' => '2026');
}

// The next rows and the Excel file of the first tab come from the range that
// tab shows, and the range the second tab picked last stays the kept one.
function test_list_tab_commissions_of_the_first_tab_keep_their_range()
{
	unset($_SESSION['software']['list_tabs']);
	$user = array('id' => 1, 'role' => 0);

	$_SESSION['software']['ecommerce']['view_commissions'] = list_tab_test_range('3');
	$first = pg_commission_list_source($user, array());

	$_SESSION['software']['ecommerce']['view_commissions'] = list_tab_test_range('6');
	$second = pg_commission_list_source($user, array());
	pg_assert_true($first['params'] !== $second['params']);

	$rows = pg_commission_list_source($user, $first['params_out']);
	pg_assert_same($first['params'], $rows['params'], 'the first tab\'s range');
	pg_assert_same('6', $_SESSION['software']['ecommerce']['view_commissions']['start_month'], 'the kept range is not touched');

	unset($_SESSION['software']['ecommerce']['view_commissions']);
}

// Every action of the Forms list names the filters of the page it is on.
function test_list_tab_forms_list_sends_its_key()
{
	$screen = file_get_contents(PG_FUNCTIONS_DIR . '/view_submitted_forms.php');
	$delete = file_get_contents(PG_FUNCTIONS_DIR . '/delete_submitted_forms.php');

	pg_assert_same(3, substr_count($screen, 'pg_list_tab_field($list_tab)'), 'Export and Delete All, the chooser, the advanced filters');
	pg_assert_contains("pg_list_tab_state('view_submitted_forms', \$_REQUEST['list_tab'] ?? '')", $screen);
	pg_assert_contains('name="list_params"', $screen);
	pg_assert_contains('pg_list_tab_posted(', $delete);
	pg_assert_true(strpos($delete, 'pg_list_tab_posted(') < strpos($delete, 'pg_submitted_form_list_selected_ids($user'), 'before the selection is read');
}

// The Contacts list deletes, merges, exports and selects by its page's filters.
function test_list_tab_contacts_list_sends_its_key()
{
	$screen = file_get_contents(PG_FUNCTIONS_DIR . '/view_contacts.php');
	$edit = file_get_contents(PG_FUNCTIONS_DIR . '/edit_contacts.php');

	pg_assert_same(3, substr_count($screen, 'pg_list_tab_field($list_tab)'), 'Export with Delete All and Merge, the chooser, the advanced filters');
	pg_assert_contains("pg_list_tab_state('view_contacts', \$_REQUEST['list_tab'] ?? '')", $screen);
	pg_assert_same(2, substr_count($screen, 'if ($list_tab_state === null) {'), 'Delete All and Merge refuse unknown filters');
	pg_assert_contains("array('filter' => $" . "filter, 'list_tab' => $" . "list_tab))) . '\" />", $screen, 'the selection names them');
	pg_assert_true(strpos($edit, 'pg_list_tab_posted(') < strpos($edit, 'pg_contact_list_selected_ids($user'), 'before the selection is read');
}

// Export takes the view its page shows, not the one opened last.
function test_list_tab_products_export_names_its_view()
{
	$screen = file_get_contents(PG_FUNCTIONS_DIR . '/view_products.php');
	$form = substr($screen, strpos($screen, '<form id="export_form"'), 260);

	pg_assert_contains('name="filter" value="\' . h($filter) . \'"', $form);
}
