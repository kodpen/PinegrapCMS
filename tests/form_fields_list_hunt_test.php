<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The Fields screen of a form (view_fields.php, delete_fields.php,
 * includes/fn/field_list.php): the ids Delete Selected takes, a deleted
 * page, and what a value changed in place on the list does after its save.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/source_reader.php');
require_once PG_FUNCTIONS_DIR . '/includes/fn/list_table.php';
require_once PG_FUNCTIONS_DIR . '/includes/fn/field_list.php';

function form_fields_list_hunt_source($file)
{
	return (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $file);
}

// A field ticked twice in a crafted post was deleted once and then reported
// as "not a field of this form"; an entry sent as an array (fields[0][]=1)
// reached the query as the text "Array" with a PHP warning.
function test_form_fields_list_selected_ids_are_unique_whole_numbers()
{
	pg_assert_same(array('5', '7'), pg_field_list_selected_ids(array('5', '7', '5', ' 7 ')));
	pg_assert_same(array('3'), pg_field_list_selected_ids(array(array('1'), '3', '', '0', '-2', 'x', '1.5', null)));
	pg_assert_same(array(), pg_field_list_selected_ids('5'), 'a single value is no list');
	pg_assert_same(array(), pg_field_list_selected_ids(null));
	pg_assert_same(array('12'), pg_field_list_selected_ids(array(12)));
}

function test_form_fields_list_delete_takes_the_cleaned_ids()
{
	$source = form_fields_list_hunt_source('delete_fields.php');

	pg_assert_contains("require_once(PG_FUNCTIONS_DIR . '/includes/fn/field_list.php');", $source);
	pg_assert_contains("\$selected_fields = pg_field_list_selected_ids(\$_POST['fields'] ?? null);", $source);
}

// A page deleted while the list was open read the false row's page type,
// folder and name: three PHP warnings before "This page has no form".
function test_form_fields_list_delete_stops_on_a_missing_page()
{
	$source = form_fields_list_hunt_source('delete_fields.php');

	$stop = strpos($source, "if (!\$row) {\n        output_error(lang('Sorry, the page could not be found.'), 404);");
	$read = strpos($source, "\$page_type = \$row['page_type'];");

	pg_assert_true(($stop !== false) && ($read !== false) && ($stop < $read), 'a missing page stops before its row is read');
}

// A name, label or required changed on the list skipped two things Edit
// Field's Save does: the warning that a custom layout may need editing (the
// layout names the fields) and the translate-on-save job of the page's form.
function test_form_fields_list_quick_edit_does_what_a_save_does()
{
	$source = form_fields_list_hunt_source('includes/fn/field_list.php');

	pg_assert_contains("pg_field_form_layout_warning(\$warnings, (string) (\$context['page_type'] ?? ''), \$context['page_id']);", $source, 'the custom layout warning is asked');
	pg_assert_contains("pg_tr_owner_auto_saved('form', (int) \$context['page_id'], (int) \$context['user_id']);", $source, 'the page form is translated on save');
	pg_assert_contains("\$answer['notice'] = implode(' ', \$warnings->texts);", $source, 'the warning goes back as the list\'s notice');

	pg_assert_contains("'page_type' => \$page_type,", form_fields_list_hunt_source('view_fields.php'), 'the screen passes the page type');
}

function test_form_fields_list_layout_warning_collector()
{
	$warnings = pg_field_list_warnings();
	$warnings->add_warning('One');
	$warnings->add_warning('Two');

	pg_assert_same(array('One', 'Two'), $warnings->texts);
}
