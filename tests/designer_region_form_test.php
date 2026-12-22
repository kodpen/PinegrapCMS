<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the designer region form shared by the create and the edit
 * screens (includes/forms/designer_region_form.php): the values a save
 * writes, the labels of the card, and that both screens use the shared
 * form.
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
require_once(PG_FUNCTIONS_DIR . '/includes/forms/designer_region_form.php');

function test_designer_region_form_values_trim_the_name_only()
{
	pg_assert_same(
		array('header', "  <p>Hi</p>\n"),
		pg_designer_region_form_values(array('name' => "  header \n", 'content' => "  <p>Hi</p>\n")),
		'name trimmed, content kept as posted');
	pg_assert_same(array('', ''), pg_designer_region_form_values(array()), 'missing fields save empty');
	pg_assert_same(array('', ''), pg_designer_region_form_values(array('name' => array('x'), 'content' => array('y'))), 'arrays save empty');
}

function test_designer_region_form_labels_point_at_their_fields()
{
	$form = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/forms/designer_region_form.php');
	$edit = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/edit_designer_region.php');

	pg_assert_same(1, substr_count($form, 'for="name"'), 'only the name label points at the name');
	pg_assert_contains('<label for="code"', $form, 'the code snippet label points at the textarea');
	pg_assert_contains('<label for="type"', $form, 'the region type label points at the select');
	pg_assert_false(strpos($edit, 'for="name"') !== false, 'the edit screen keeps no label of its own on the name');
}

function test_designer_region_form_screens_use_shared_form()
{
	$screens = array(
		'add_designer_region.php' => 'pg_designer_region_form_cards($name, $content, array(\'name_error\' => $name_error))',
		'edit_designer_region.php' => 'pg_designer_region_form_cards($form_name, $form_content, array(',
	);

	foreach ($screens as $file => $card) {
		$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $file);

		pg_assert_contains('includes/forms/designer_region_form.php', $source, $file . ' loads the form');
		pg_assert_contains($card, $source, $file . ' draws the shared card');
		pg_assert_contains('list($name, $content) = pg_designer_region_form_values($_POST);', $source, $file . ' saves the shared values');
		pg_assert_contains("validate_area_access(\$user, 'designer')", $source, $file . ' is for designers');
		pg_assert_contains('validate_token_field()', $source, $file . ' checks the token');
		pg_assert_false(strpos($source, 'HTML Code Snippet') !== false, $file . ' keeps no copy of the card');
	}

	pg_assert_contains('INSERT INTO cregion', (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/add_designer_region.php'), 'create keeps its INSERT');
	pg_assert_contains('UPDATE cregion', (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/edit_designer_region.php'), 'edit keeps its UPDATE');
}

function test_designer_region_form_wide_layout()
{
	$create = pg_designer_region_form_cards('header', '<p>Hi</p>');
	$edit = pg_designer_region_form_cards('footer', '', array('type' => 'common', 'name_error' => 'Taken', 'status' => '<div id="extra"></div>'));

	pg_assert_contains('col-12 lg:col-8 2xl:col-9 order-1', $create, 'form column');
	pg_assert_contains('col-12 lg:col-4 2xl:col-3 order-2', $create, 'status column');
	pg_assert_contains('class="position-sticky" style="top:3.3rem;"', $create, 'the status box sticks below the top bar');
	pg_assert_true(strpos($create, 'order-1') < strpos($create, 'order-2'), 'the status column follows the form in source order');
	pg_assert_contains('&lt;cregion&gt;header&lt;/cregion&gt;', $create, 'the Summary shows the body tag');
	pg_assert_contains('>Designer Region</dd>', $create, 'a new region is a designer region');
	pg_assert_false(strpos($create, 'id="type"') !== false, 'create offers no type');
	pg_assert_contains('selected="selected">Common Region</option>', $edit, 'edit keeps the posted type');
	pg_assert_contains('>Common Region</dd>', $edit, 'the Summary names the posted type');
	pg_assert_contains('<div id="extra"></div>', $edit, 'the screen adds its rows');
	pg_assert_contains('id="name_error"', $edit, 'a refused name is marked');

	$bar = pg_common_region_form_layout($create, '<button></button>');
	pg_assert_contains('col-12 order-3 position-sticky', $bar, 'sticky save bar');

	foreach (array('add_designer_region.php', 'edit_designer_region.php') as $file) {
		pg_assert_contains('pg_common_region_form_layout(', (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $file), $file . ' draws the columns and the save bar');
	}

	pg_assert_contains("pg_common_region_form_status_row(lang('Last Modified')", (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/edit_designer_region.php'), 'edit shows the last change');
}

function test_designer_region_edit_screens_keep_the_stored_type()
{
	$designer = str_replace("\r\n", "\n", (string) file_get_contents(PG_FUNCTIONS_DIR . '/edit_designer_region.php'));
	$common = str_replace("\r\n", "\n", (string) file_get_contents(PG_FUNCTIONS_DIR . '/edit_common_region.php'));

	pg_assert_contains("!== 'yes')) {\n    header('Location: ' . URL_SCHEME . HOSTNAME . PATH . SOFTWARE_DIRECTORY . '/edit_common_region.php?id=' . \$id);", $designer, 'a common region opened on the designer screen goes to its own screen');
	pg_assert_contains("=== 'yes')) {", $common, 'a designer region opened on the common screen goes to its own screen');
	pg_assert_contains('pg_common_region_components(array($id))', $designer, 'the designer screen knows the shared component');
	pg_assert_contains('DELETE FROM users_common_regions_xref WHERE common_region_id = ?', $designer, 'a delete takes the grants with it');

	$delete = substr($designer, (int) strpos($designer, "== 'Delete'"));
	pg_assert_true(strpos($delete, 'if ($component_id)') < strpos($delete, 'DELETE FROM cregion'), 'a shared component region is not deleted');

	foreach (array('edit_common_region.php', 'edit_designer_region.php', 'edit_dynamic_region.php', 'edit_login_region.php') as $file) {
		pg_assert_contains('name="submit_delete" value="Delete" formnovalidate', (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $file), $file . ': Delete works with a blank name');
	}
}

// A save posted from a form opened while the region was a designer region,
// after it became a common region (its type changed on the list or on its
// own screen), is not written: the form posts the type it was opened with,
// so the region went back to a designer region and the content its granted
// content editors wrote meanwhile was overwritten. Nothing is written; the
// common region screen opens with a message.
function test_designer_region_save_refused_for_a_common_region()
{
	$source = str_replace("\r\n", "\n", (string) file_get_contents(PG_FUNCTIONS_DIR . '/edit_designer_region.php'));
	$save = strpos($source, 'list($name, $content) = pg_designer_region_form_values($_POST);');
	$guard = strpos($source, "if (db_value(\"SELECT cregion_designer_type FROM cregion WHERE cregion_id = '\" . \$id . \"'\") !== 'yes') {", (int) $save);

	pg_assert_true($save !== false, 'save branch');
	pg_assert_true($guard !== false, 'the stored type is read on save');
	pg_assert_true($guard < strpos($source, 'UPDATE cregion'), 'before the UPDATE');
	pg_assert_contains("\$liveform_common = new liveform('edit_common_region');", substr($source, (int) $guard, 800), 'the message waits on the common region screen');
	pg_assert_contains("lang('This region was made a common region after the screen was opened, so your changes were not saved. It is edited here.')", $source, 'the message');
	pg_assert_contains("/edit_common_region.php?id=' . \$id);", substr($source, (int) $guard, 800), 'which is opened');
}

// Duplicate Designer Region opened for a common region (a stale link, a type
// changed meanwhile, a hand-typed id) made a designer region copy of it; of
// a common region made a shared component, a copy of the content kept from
// before the conversion. It hands the region to Duplicate Common Region,
// which keeps the type and copies the component, before anything is written.
function test_designer_region_duplicate_hands_a_common_region_on()
{
	$source = str_replace("\r\n", "\n", (string) file_get_contents(PG_FUNCTIONS_DIR . '/duplicate_designer_region.php'));
	$guard = strpos($source, "if (db_value(\"SELECT cregion_designer_type FROM cregion WHERE cregion_id = '\" . \$id . \"'\") !== 'yes') {");

	pg_assert_true($guard !== false, 'the stored type is read');
	pg_assert_true($guard > strpos($source, 'validate_token_field();'), 'after the token check');
	pg_assert_true($guard < strpos($source, 'INSERT INTO cregion'), 'before the INSERT');
	pg_assert_contains("/duplicate_common_region.php?id=' . \$id . '&token=' . urlencode((string) (\$_SESSION['software']['token'] ?? '')));", substr($source, (int) $guard, 600), 'Duplicate Common Region makes the copy');
}

// A save or delete posted without its type or send_to field (a hand-made
// request, a form cut short), or with either sent as an array, warned
// "Undefined array key" or "Array to string conversion" and went back to
// view_regions.php?filter=all__regions or all_Array_regions. The posted type
// is common or designer, anything else designer.
function test_designer_region_posted_type_is_common_or_designer()
{
	pg_assert_same('common', pg_designer_region_posted_type(array('type' => 'common')), 'common');
	pg_assert_same('designer', pg_designer_region_posted_type(array('type' => 'designer')), 'designer');
	pg_assert_same('designer', pg_designer_region_posted_type(array()), 'missing');
	pg_assert_same('designer', pg_designer_region_posted_type(array('type' => array('common'))), 'array');
	pg_assert_same('designer', pg_designer_region_posted_type(array('type' => 'dynamic')), 'unknown');
}

// ?send_to[]=x on Edit Designer Region ended in a TypeError from h() on the
// hidden field; a posted array warned on save. An array or a missing value
// is no send_to.
function test_designer_region_send_to_is_text()
{
	pg_assert_same('/view_pages.php', pg_designer_region_send_to(' /view_pages.php '), 'trimmed text');
	pg_assert_same('', pg_designer_region_send_to(null), 'missing');
	pg_assert_same('', pg_designer_region_send_to(array('/x')), 'array');
}

function test_designer_region_screens_read_request_values_safely()
{
	$edit = str_replace("\r\n", "\n", (string) file_get_contents(PG_FUNCTIONS_DIR . '/edit_designer_region.php'));
	$add = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/add_designer_region.php');

	pg_assert_false(strpos($edit, "\$_POST['send_to'] ==") !== false || strpos($edit, "\$_POST['send_to'] !=") !== false, 'send_to is read through the helper');
	pg_assert_false(strpos($edit, "\$_POST['type']") !== false, 'the type is read through the helper');
	pg_assert_contains("h(pg_designer_region_send_to(\$_GET['send_to'] ?? null))", $edit, 'the hidden send_to is text');
	pg_assert_contains("view_regions.php?filter=all_' . (\$deleted ? 'designer' : \$type) . '_regions'", $edit, 'a delete goes back to the designer regions');
	pg_assert_false(strpos($add, "\$_SERVER['HTTP_HOST']") !== false, 'create redirects to the configured host');
}
