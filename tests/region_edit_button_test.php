<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests who is given the edit button of a page type's region in edit mode
 * (pg_region_editable() in includes/fn/designer.php), and that
 * get_page_content.php asks it for the regions whose button opens a screen
 * with the same rule.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

final class PgRegionEditButton
{
	// view's page => its custom form's page and folder
	public static $forms = array();
	public static $folders = array();
	public static $sql = array();

	public static function item($sql)
	{
		self::$sql[] = $sql;
		preg_match("/view\.page_id = '(\d+)'/", $sql, $found);

		return self::$forms[(int) ($found[1] ?? 0)] ?? null;
	}

	public static function access($page_id, $folder_id)
	{
		return in_array($folder_id, self::$folders, true);
	}

	public static function ask()
	{
		static $made = false;

		if (!$made) {
			$made = true;
			$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/designer.php');

			if (!preg_match('/^function pg_region_editable\(.*?^\}/ms', $source, $found)) {
				return null;
			}

			eval(str_replace(
				array('function pg_region_editable(', 'db_item(', 'pg_page_edit_access('),
				array('function pg_test_region_editable(', 'PgRegionEditButton::item(', 'PgRegionEditButton::access('),
				$found[0]));
		}

		return function_exists('pg_test_region_editable') ? call_user_func_array('pg_test_region_editable', func_get_args()) : null;
	}
}

function test_region_edit_button_follows_the_regions_page()
{
	pg_assert_same(true, PgRegionEditButton::ask('edit', true), 'who may edit the page keeps the button');
	pg_assert_same(false, PgRegionEditButton::ask('edit', false), 'who may not gets none');
	pg_assert_same(false, PgRegionEditButton::ask('preview', true), 'none outside edit mode');
	pg_assert_same(array(), PgRegionEditButton::$sql, 'nothing is read for it');
}

function test_region_edit_button_of_a_view_follows_its_form_too()
{
	PgRegionEditButton::$forms = array(5 => array('id' => '9', 'folder_id' => '20'), 6 => array('id' => '8', 'folder_id' => '30'));
	PgRegionEditButton::$folders = array('20');

	foreach (array('form list view' => 'form_list_view_pages', 'form item view' => 'form_item_view_pages') as $type => $table) {
		PgRegionEditButton::$sql = array();
		pg_assert_same(true, PgRegionEditButton::ask('edit', true, $type, 5), $type . ': both pages may be edited');
		pg_assert_contains(' ' . $table . ' ', PgRegionEditButton::$sql[0], $type . ': its own table');
		pg_assert_same(false, PgRegionEditButton::ask('edit', true, $type, 6), $type . ': the form may not');
		pg_assert_same(false, PgRegionEditButton::ask('edit', false, $type, 5), $type . ': the view may not');
		pg_assert_same(false, PgRegionEditButton::ask('edit', true, $type, 7), $type . ': no row yet, no form to edit');
	}

	// A manager and above edits every folder, a missing one included.
	PgRegionEditButton::$folders = array('');
	pg_assert_same(true, PgRegionEditButton::ask('edit', true, 'form list view', 7), 'no row yet, a manager keeps the button');
}

function test_region_edit_button_is_asked_where_a_region_is_drawn()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/get_page_content.php');

	foreach (array('get_photo_gallery', 'get_custom_form_screen_content', 'get_form_list_view', 'get_form_item_view', 'get_shipping_address_and_arrival', 'get_billing_information') as $drawer) {
		$at = strpos($source, $drawer . '(array(');
		pg_assert_true($at !== false, $drawer . ': drawn');
		$before = substr($source, 0, (int) $at);
		pg_assert_contains('$editable = pg_region_editable($mode, $edit_access', substr($before, (int) strrpos($before, '$editable = ')), $drawer);
	}

	// Without a record the page around the view is still drawn in edit mode.
	pg_assert_contains("'edit_mode' => (\$mode == 'edit')", $source, 'the record view is told of edit mode');
	pg_assert_contains('if (!$edit_mode && !$submitted_form) {', (string) file_get_contents(PG_FUNCTIONS_DIR . '/get_form_item_view.php'), 'the missing record follows edit mode');
}
