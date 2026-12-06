<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The View Fields screen (view_fields.php): the fields of a page form are
 * read and changed in place for the page named in the address only, the
 * page whose folder access was checked.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function view_fields_screen_source()
{
	return (string) file_get_contents(PG_FUNCTIONS_DIR . '/view_fields.php');
}

// A quick edit posts to the screen's address. $_REQUEST let a posted page_id
// (or form_type) win over the address, so the field list and the change went
// to another page than the one whose folder access was checked.
function test_view_fields_reads_the_form_from_the_address_only()
{
	$source = view_fields_screen_source();

	pg_assert_false(strpos($source, '$_REQUEST') !== false, 'no value of the form is read from $_REQUEST');
	pg_assert_contains("\"form_fields.page_id = '\" . e(\$_GET['page_id']) . \"'\"", $source, 'the page form filter is built from the address');
	pg_assert_contains("pg_field_form_page_form_type(\$page_type, (isset(\$_GET['form_type'])", $source, 'the Express Order form type comes from the address');
}

// The form name lookup reuses $row, so the page row's page_style was gone by
// the time Edit Layout asked for its target: a page on a visual design always
// opened the legacy layout editor (and logged "Undefined array key").
function test_view_fields_edit_layout_keeps_the_page_style()
{
	$source = view_fields_screen_source();

	$kept = strpos($source, '$page_style = $row[\'page_style\'];');
	$form_name = strpos($source, 'SELECT form_name FROM');

	pg_assert_true(($kept !== false) && ($form_name !== false) && ($kept < $form_name), 'the page style is kept before the form name lookup reuses $row');
	pg_assert_same(1, substr_count($source, '$row[\'page_style\']'), 'only the page row is read for the page style');
	pg_assert_contains('pg_page_is_visual_design(array(\'page_style\' => $page_style))', $source, 'Edit Layout reads the kept page style');
}

// A product with no short description drew an empty heading in the toolbar
// and a title of " | Edit Product Form": the product name stands in.
function test_view_fields_product_heading_falls_back_to_the_name()
{
	$source = view_fields_screen_source();

	pg_assert_false(strpos($source, '$output_form_designer_subnav_heading = h($short_description);') !== false, 'the heading is not the short description alone');
	pg_assert_contains('$output_form_designer_subnav_heading = h(($short_description != \'\') ? $short_description : $product_name);', $source, 'the product name stands in for a missing short description');
}
