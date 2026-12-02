<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the Forms screen's Create (includes/fn/submitted_form_list.php):
 * the menu's rows by right, the forms a submission may be added to, the
 * refusal of a form in the Recycle Bin, the list's empty place, and the
 * designer's start value that places a Custom Form block
 * (pg_designer_start_place(), includes/designer_screen.php).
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
require_once(PG_FUNCTIONS_DIR . '/includes/designer_screen.php');

function test_submitted_form_create_menu_for_a_designer()
{
	$html = pg_submitted_form_create_button(true, 'add_submitted_form.php?page_id=7');

	pg_assert_true(strpos($html, 'data-bs-toggle="menu"') !== false, 'a menu');
	pg_assert_same(2, substr_count($html, 'class="menu-item'), 'two rows');
	pg_assert_true(strpos($html, 'data-pg-design-target="add" data-place="form"') !== false, 'New form opens the design chooser with a form placed');
	pg_assert_true(strpos($html, 'href="add_submitted_form.php?page_id=7"') !== false, 'Add a submission keeps the picked form');
	pg_assert_true(strpos($html, lang('New form')) !== false);
	pg_assert_true(strpos($html, lang('Add a submission')) !== false);
}

function test_submitted_form_create_single_button_for_who_may_not_design()
{
	$html = pg_submitted_form_create_button(false, 'add_submitted_form.php?page_id=7&x=1');

	pg_assert_false(strpos($html, 'data-bs-toggle="menu"') !== false, 'no menu');
	pg_assert_false(strpos($html, 'data-pg-design-target') !== false, 'no New form');
	pg_assert_true(strpos($html, 'href="add_submitted_form.php?page_id=7&amp;x=1"') !== false, 'the address escaped');
	pg_assert_true(strpos($html, lang('Add a submission')) !== false, 'renamed');
}

function test_submitted_form_live_forms_leave_binned_and_gone_out()
{
	$forms = array(
		array('id' => '1', 'name' => 'Contact', 'binned' => false),
		array('id' => '2', 'name' => 'Old [IN RECYCLE BIN]', 'binned' => true),
		array('id' => '3', 'name' => 'Gone', 'binned' => false, 'gone' => true),
		array('id' => '4', 'name' => 'Quote', 'binned' => false),
	);

	pg_assert_same(array('1', '4'), array_column(pg_submitted_form_live_forms($forms), 'id'));
	pg_assert_same(array(), pg_submitted_form_live_forms(array($forms[1])), 'only binned forms: none');
	pg_assert_same(array(), pg_submitted_form_live_forms(array()));
}

function test_submitted_form_add_refusal_for_a_binned_form()
{
	pg_assert_same(lang('This form is in the Recycle Bin. Restore its page first.'), pg_submitted_form_add_refusal('12', array(9, 12)));
	pg_assert_same('', pg_submitted_form_add_refusal(5, array(9, 12)), 'a live folder');
	pg_assert_same('', pg_submitted_form_add_refusal(5, array()), 'no Recycle Bin');
}

function test_submitted_form_list_no_form_empty_by_right()
{
	$designer = pg_submitted_form_list_no_form_empty(true);
	$other = pg_submitted_form_list_no_form_empty(false);

	pg_assert_true(strpos($designer, h(lang('No form yet.'))) !== false);
	pg_assert_true(strpos($designer, 'data-pg-design-target="add" data-place="form"') !== false, 'New form for a designer');
	pg_assert_same(h(lang('No form yet.')), $other, 'only the text for anybody else');
}

function test_designer_start_place_reads_only_form()
{
	pg_assert_same('form', pg_designer_start_place(array('place' => 'form')));
	pg_assert_same('', pg_designer_start_place(array('place' => 'gallery')));
	pg_assert_same('', pg_designer_start_place(array('place' => array('form'))), 'an array is not a value');
	pg_assert_same('', pg_designer_start_place(array()));
	pg_assert_same('', pg_designer_start_place(null));
}

// "Add a submission" with no form a submission may go to says so (and offers
// "New form" by right) instead of an empty pick list and a Continue that does
// nothing.
function test_submitted_form_add_picker_with_no_form()
{
	$field = '<select name="page_id"></select>';
	$one = array('-Select-' => '', 'Contact' => '7');
	$none = array('-Select-' => '');

	pg_assert_same($field, pg_submitted_form_add_picker($one, $field, true), 'a form: the pick list');

	$designer = pg_submitted_form_add_picker($none, $field, true);
	pg_assert_false(strpos($designer, '<select') !== false, 'no empty pick list');
	pg_assert_true(strpos($designer, h(lang('No form yet.'))) !== false);
	pg_assert_true(strpos($designer, 'data-pg-design-target="add" data-place="form"') !== false, 'New form for a designer');

	$other = pg_submitted_form_add_picker($none, $field, false);
	pg_assert_true(strpos($other, h(lang('No form yet.'))) !== false);
	pg_assert_false(strpos($other, 'data-pg-design-target') !== false, 'no New form without the right');
}
