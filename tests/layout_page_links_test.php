<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the places around a page's custom layout: the Edit Layout and
 * Generate Layout links of the page and form screens and the field-change
 * warning ask which layout the page draws as the layout editor does
 * (pg_layout_drawn_pages()), and a duplicated page's layout file names the
 * copy's form fields (pg_layout_field_id_map(), pg_layout_remap_field_ids()).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/layouts.php');

// The original's field ids against the copy's, by name, case aside.
function test_layout_field_id_map()
{
	$old = array(
		array('id' => '11', 'name' => 'Email'),
		array('id' => '12', 'name' => 'Notes'),
		array('id' => '13', 'name' => 'Gone'),
	);
	$new = array(
		array('id' => '21', 'name' => 'email'),
		array('id' => '22', 'name' => 'Notes'),
		array('id' => '23', 'name' => 'NOTES'),
	);

	pg_assert_same(array(11 => 21, 12 => 22), pg_layout_field_id_map($old, $new), 'first copy of a name wins; a field the copy lacks is left out');
	pg_assert_same(array(), pg_layout_field_id_map(array(), $new));
	pg_assert_same(array(), pg_layout_field_id_map(array(array('id' => 5, 'name' => 'A')), array(array('id' => 5, 'name' => 'a'))), 'the same id is no move');

	// An express order page's shipping and billing forms may share a name.
	$old = array(
		array('id' => 31, 'name' => 'Notes', 'form_type' => 'shipping'),
		array('id' => 32, 'name' => 'Notes', 'form_type' => 'billing'),
	);
	$new = array(
		array('id' => 41, 'name' => 'Notes', 'form_type' => 'shipping'),
		array('id' => 42, 'name' => 'notes', 'form_type' => 'billing'),
	);
	pg_assert_same(array(31 => 41, 32 => 42), pg_layout_field_id_map($old, $new), 'paired within the same form');
}

// A custom form layout as the generator writes it: the label array, the
// control's name, id and label target.
function test_layout_remap_field_ids_custom_form()
{
	$code = "<label for=\"11\"><?=\$field['11']['label']?></label>\n"
		. "<input type=\"text\" name=\"11\" id=\"11\" class=\"form-control\">\n"
		. "<input type=\"checkbox\" name=\"12[]\" value=\"a\">\n"
		. "<?=\$field[\"12\"]['label']?> <?=\$field[12]['label']?>\n"
		. "<div id=\"110\" data-x=\"11\"><?=\$field['99']['label']?></div>";

	$want = "<label for=\"21\"><?=\$field['21']['label']?></label>\n"
		. "<input type=\"text\" name=\"21\" id=\"21\" class=\"form-control\">\n"
		. "<input type=\"checkbox\" name=\"22[]\" value=\"a\">\n"
		. "<?=\$field[\"22\"]['label']?> <?=\$field[22]['label']?>\n"
		. "<div id=\"110\" data-x=\"11\"><?=\$field['99']['label']?></div>";

	pg_assert_same($want, pg_layout_remap_field_ids($code, array(11 => 21, 12 => 22), 'custom form'));
}

// Ids are moved in one pass: a new id that is another field's old id is not
// moved again.
function test_layout_remap_field_ids_one_pass()
{
	$code = "<?=\$field['1']['label']?><?=\$field['2']['label']?> name=\"1\" name=\"2\" field_1 field_2";
	$want = "<?=\$field['2']['label']?><?=\$field['3']['label']?> name=\"2\" name=\"3\" field_2 field_3";

	pg_assert_same($want, pg_layout_remap_field_ids($code, array(1 => 2, 2 => 3), 'custom form'));
}

// The other form pages name a control field_<id>; an express order page's
// shipping form names it per recipient and reads $shipping_field. A bare
// number attribute is a custom form's only.
function test_layout_remap_field_ids_other_forms()
{
	$code = "<label for=\"field_11\"><?=\$field['11']['label']?></label><input name=\"field_11\" id=\"field_11\">\n"
		. "<input name=\"shipping_<?=\$recipient['id']?>_field_12\"><?=\$shipping_field['12']['label']?>\n"
		. "<input name=\"myfield_11\"> <input name=\"field_110\"> <div id=\"11\">";

	$want = "<label for=\"field_21\"><?=\$field['21']['label']?></label><input name=\"field_21\" id=\"field_21\">\n"
		. "<input name=\"shipping_<?=\$recipient['id']?>_field_22\"><?=\$shipping_field['22']['label']?>\n"
		. "<input name=\"myfield_11\"> <input name=\"field_110\"> <div id=\"11\">";

	pg_assert_same($want, pg_layout_remap_field_ids($code, array(11 => 21, 12 => 22), 'express order'));
	pg_assert_same('abc', pg_layout_remap_field_ids('abc', array(), 'custom form'), 'nothing to move');
}

// The links, the warning and the duplicate ask the same readers.
function test_layout_page_links_wiring()
{
	$page = file_get_contents(PG_FUNCTIONS_DIR . '/edit_page.php');
	pg_assert_true(strpos($page, 'pg_layout_drawn_pages(') !== false, 'Edit Page: the links follow the drawn layout');
	pg_assert_true(strpos($page, "&& (\$layout_type == 'custom')") === false, 'Edit Page: not the page\'s own layout type alone');

	$fields = file_get_contents(PG_FUNCTIONS_DIR . '/view_fields.php');
	pg_assert_true(strpos($fields, 'pg_layout_drawn_pages(') !== false, 'Fields: the links follow the drawn layout');
	pg_assert_true(strpos($fields, "if (\$layout_type == 'custom')") === false, 'Fields: not the page\'s own layout type alone');

	$form = file_get_contents(PG_FUNCTIONS_DIR . '/includes/forms/field_form.php');
	pg_assert_true(strpos($form, 'pg_layout_drawn_pages(') !== false, 'the warning asks whether the page draws its own file');

	$duplicate = file_get_contents(PG_FUNCTIONS_DIR . '/duplicate_page_f.php');
	pg_assert_true(strpos($duplicate, 'pg_layout_remap_field_ids(') !== false, 'a duplicated layout file names the copy\'s fields');
}
