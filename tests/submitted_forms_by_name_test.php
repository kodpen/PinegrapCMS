<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for Submitted Forms by form name (includes/fn/submitted_form_list.php):
 * the chooser's entries, a link naming one page, the list's conditions for a
 * name and its Page filter, the field filters matched by name across pages,
 * the export's columns and the Page column.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/submitted_form_list.php');

function submitted_forms_by_name_test_forms()
{
	return array(
		array('id' => '31', 'name' => 'Contact — about', 'binned' => false, 'form_name' => 'Contact', 'page_name' => 'about'),
		array('id' => '30', 'name' => 'Contact — home', 'binned' => false, 'form_name' => 'contact ', 'page_name' => 'home'),
		array('id' => '40', 'name' => 'Quote', 'binned' => false, 'form_name' => 'Quote', 'page_name' => 'quote'),
		array('id' => '12', 'name' => 'Contact — old [' . lang('IN RECYCLE BIN') . ']', 'binned' => true, 'form_name' => 'Contact', 'page_name' => 'old'),
		array('id' => '50', 'name' => 'catering', 'binned' => false, 'form_name' => '', 'page_name' => 'catering'),
		array('id' => '51', 'name' => 'catering (#51)', 'binned' => false, 'form_name' => '', 'page_name' => 'catering'),
		array('id' => '9', 'name' => 'Contact [PAGE DELETED]', 'binned' => false, 'gone' => true),
	);
}

function test_submitted_forms_by_name_page_ids()
{
	pg_assert_same(array('30', '31'), pg_submitted_form_list_page_ids('30, 31,30'), 'a name\'s pick, each page once');
	pg_assert_same(array('7', '30', '31'), pg_submitted_form_list_page_ids(array('7', '30,31')), 'a list of picks');
	pg_assert_same(array(), pg_submitted_form_list_page_ids('[All]'), 'every form names no page');
	pg_assert_same(array('5'), pg_submitted_form_list_page_ids(array('07', "5' OR '1", '5', array('6'))), 'whole numbers only');
}

function test_submitted_forms_by_name_one_entry_per_name()
{
	$groups = pg_submitted_form_list_groups(submitted_forms_by_name_test_forms());

	pg_assert_same(array('30,31', '40', '12', '50', '51', '9'), array_column($groups, 'id'), 'the pages of one name are one entry, in the order of the first');
	pg_assert_same('contact · ' . lang(array('string' => '{var:1} pages', 'vars' => 2)), $groups[0]['name'], 'named once, as its first page writes it (the dashboard\'s bar too), with its number of pages');
	pg_assert_same(array('30', '31'), $groups[0]['page_ids'], 'its pages in ascending order');
	pg_assert_same('Quote', $groups[1]['name'], 'a form on one page keeps its label');
	pg_assert_same(true, $groups[2]['binned'], 'a binned form is not joined to the live ones');
	pg_assert_same(array('50'), $groups[3]['page_ids'], 'forms without a name stay apart');
	pg_assert_same(true, $groups[5]['gone'], 'a gone page stays an entry of its own');
	pg_assert_same(5, pg_submitted_form_list_group_total($groups[0], array('30' => 2, '31' => 3, '40' => 8)), 'an entry counts its pages');
}

function test_submitted_forms_by_name_chooser_keeps_a_page_link()
{
	$forms = submitted_forms_by_name_test_forms();
	$groups = pg_submitted_form_list_groups($forms);

	$chooser = pg_submitted_form_list_chooser($groups, $forms, '31,30');
	pg_assert_same(true, $chooser[0]['selected'], 'the name is picked');
	pg_assert_same(count($groups), count($chooser), 'no entry added');

	$chooser = pg_submitted_form_list_chooser($groups, $forms, '31');
	pg_assert_same(array('30,31', '31', '40'), array_slice(array_column($chooser, 'id'), 0, 3), 'a link naming one page gets its own entry after its name');
	pg_assert_same('Contact — about', $chooser[1]['name'], 'named with its page');
	pg_assert_same(array(false, true), array(!empty($chooser[0]['selected']), $chooser[1]['selected']), 'the page is picked, not the name');

	pg_assert_same(0, count(array_filter(array_column(pg_submitted_form_list_chooser($groups, $forms, '[All]'), 'selected'))), '[All] picks no entry');
}

function test_submitted_forms_by_name_defaults_keep_a_name()
{
	$forms = submitted_forms_by_name_test_forms();

	$_SESSION['software']['forms']['view_submitted_forms'] = array('custom_form' => '31,30');
	pg_submitted_form_list_defaults($forms);
	pg_assert_same('30,31', $_SESSION['software']['forms']['view_submitted_forms']['custom_form'], 'a name\'s pages are kept in ascending order');

	$_SESSION['software']['forms']['view_submitted_forms'] = array('custom_form' => '31,77');
	pg_submitted_form_list_defaults($forms);
	pg_assert_same('[All]', $_SESSION['software']['forms']['view_submitted_forms']['custom_form'], 'a pick with a gone page goes back to [All]');

	$_SESSION['software']['forms']['view_submitted_forms'] = array('custom_form' => '30,31', 'advanced_filters' => true);
	pg_submitted_form_list_defaults($forms);
	pg_assert_same(array('30', '31'), $_SESSION['software']['forms']['view_submitted_forms']['custom_forms'], 'the advanced filters start with the name\'s pages');

	$_SESSION['software']['forms']['view_submitted_forms'] = array('advanced_filters' => true, 'custom_forms' => array('30,31', '40', '77'));
	pg_submitted_form_list_defaults($forms);
	pg_assert_same(array('30', '31', '40'), $_SESSION['software']['forms']['view_submitted_forms']['custom_forms'], 'a checked name becomes its pages');
}

function test_submitted_forms_by_name_conditions_for_a_name()
{
	$_SESSION['software']['forms']['view_submitted_forms'] = array();
	unset($_SESSION['software']['list_state']['view_submitted_forms']);
	pg_submitted_form_list_defaults(submitted_forms_by_name_test_forms());
	$_SESSION['software']['forms']['view_submitted_forms']['custom_form'] = '30,31';

	$filter = pg_submitted_form_list_filter(array('role' => 0, 'id' => 1));
	pg_assert_contains('(forms.page_id IN (?, ?))', $filter['where'], 'the name narrows to all its pages');
	pg_assert_same(array('30', '31'), array_slice($filter['params'], 2), 'its pages are bound');
	pg_assert_same(array('30', '31'), pg_submitted_form_list_narrowed_forms($_SESSION['software']['forms']['view_submitted_forms']), 'the list is narrowed to them');

	$_SESSION['software']['forms']['view_submitted_forms']['form_page'] = '31';
	$filter = pg_submitted_form_list_filter(array('role' => 0, 'id' => 1));
	pg_assert_contains('(forms.page_id IN (?, ?)) AND (forms.page_id = ?)', $filter['where'], 'the Page filter narrows to one page');
	pg_assert_same(array('30', '31', '31'), array_slice($filter['params'], 2), 'the page is bound');
	pg_assert_same(substr_count($filter['where'], '?'), count($filter['params']), 'one value per placeholder');

	$_SESSION['software']['forms']['view_submitted_forms']['form_page'] = '40';
	pg_assert_same('', pg_submitted_form_list_page_pick($_SESSION['software']['forms']['view_submitted_forms']), 'a page outside the name is not applied');

	$_SESSION['software']['forms']['view_submitted_forms']['custom_form'] = '31';
	$_SESSION['software']['forms']['view_submitted_forms']['form_page'] = '31';
	pg_assert_same('', pg_submitted_form_list_page_pick($_SESSION['software']['forms']['view_submitted_forms']), 'no Page filter on one page');
	$filter = pg_submitted_form_list_filter(array('role' => 0, 'id' => 1));
	pg_assert_contains('(forms.page_id = ?)', $filter['where'], 'a link naming one page opens that page');
	pg_assert_same(array('31'), array_slice($filter['params'], 2), 'only that page');
}

function test_submitted_forms_by_name_field_filter_across_two_pages()
{
	$fields = array(
		array('id' => '101', 'page_id' => '30', 'name' => 'email', 'label' => 'E-mail', 'form_name' => 'Contact'),
		array('id' => '102', 'page_id' => '30', 'name' => 'message', 'label' => 'Message', 'form_name' => 'Contact'),
		array('id' => '201', 'page_id' => '31', 'name' => 'email', 'label' => 'Your e-mail', 'form_name' => 'contact'),
		array('id' => '203', 'page_id' => '31', 'name' => 'phone', 'label' => 'Phone', 'form_name' => 'contact'),
		array('id' => '401', 'page_id' => '40', 'name' => 'email', 'label' => 'E-mail', 'form_name' => 'Quote'),
	);

	$boxes = pg_submitted_form_list_field_boxes(array('30', '31', '40'), $fields);

	pg_assert_same(array('101', '102', '203', '401'), array_column($boxes, 'id'), 'one box per field name of a form name, named after the first page\'s field');
	pg_assert_same(array('30' => '101', '31' => '201'), $boxes[0]['fields'], 'the e-mail box holds the field of both pages');
	pg_assert_same(array('40' => '401'), $boxes[3]['fields'], 'another form\'s field of that name has its own box');

	$filters = pg_submitted_form_list_field_filters($boxes, array('form_field_101' => 'a@b', 'form_field_201' => 'stale', 'form_field_203' => '555'));

	pg_assert_same(array('30', '31'), array_map('strval', array_keys($filters)), 'the filtered pages');
	pg_assert_same(array('101', pg_list_like_pattern('a@b')), $filters['30']['params'], 'the first page filters its own field');
	pg_assert_same(array('201', pg_list_like_pattern('a@b'), '203', pg_list_like_pattern('555')), $filters['31']['params'], 'the second page filters its field of the same name with the box\'s value, a value under its own id is not read');
	pg_assert_same(2, count($filters['31']['sql']), 'one condition per field');
}

function test_submitted_forms_by_name_export_matches_fields_by_name()
{
	$columns = pg_submitted_form_export_merge(array('30', '31'), array(
		array('id' => '102', 'page_id' => '30', 'name' => 'message'),
		array('id' => '201', 'page_id' => '31', 'name' => 'email'),
		array('id' => '101', 'page_id' => '30', 'name' => 'email'),
		array('id' => '203', 'page_id' => '31', 'name' => 'phone'),
	));

	pg_assert_same(array('message', 'email', 'phone'), array_column($columns, 'name'), 'the first page\'s fields, then the other page\'s new ones');
	pg_assert_same(array('101', '201'), $columns[1]['ids'], 'a column holds each page\'s field');
	pg_assert_same(array('', 'b@c', '555'), pg_submitted_form_export_row($columns, array('201' => array('b@c'), '203' => array('555'))), 'a record of the second page fills the shared column');
}

function test_submitted_forms_by_name_page_column()
{
	$columns = pg_submitted_form_list_columns(false, false, true);
	pg_assert_same(array('custom_form', 'page', 'reference_code'), array_slice(array_keys($columns), 0, 3), 'Page follows the form\'s name');
	pg_assert_false(array_key_exists('page', pg_submitted_form_list_columns()), 'no Page column on one form');

	$row = pg_submitted_form_list_row(array(
		'id' => 1, 'complete' => 1, 'form_name' => 'Contact', 'page_name' => 'about <home>', 'reference_code' => 'R', 'contact_id' => null, 'contact_name' => '',
		'submitted_username' => '', 'form_editor_username' => '', 'submitted_timestamp' => time(), 'last_modified_username' => '', 'last_modified_timestamp' => time(),
	), false);
	pg_assert_same(array_keys($columns), array_keys($row['cells']), 'a cell for every column');
	pg_assert_same('about &lt;home&gt;', $row['cells']['page']['html'], 'the page name, escaped');
}
