<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the reason a form picker with nothing to choose gives
 * (includes/fn/submitted_form_import.php), on Import Submitted Forms and in
 * the Add programme drawer.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/submitted_form_import.php');

function test_form_picker_empty_reason_by_role()
{
	$folder = lang('No form is in a folder you may edit. A manager gives you the folder on your user account.');

	pg_assert_same('', pg_form_picker_empty_reason(3, 2), 'a form to choose');
	pg_assert_same($folder, pg_form_picker_empty_reason('3', 0), 'a user without a form folder');
	pg_assert_same(lang('No form yet.'), pg_form_picker_empty_reason(2, 0), 'a manager on a site without forms');
}

function test_form_picker_empty_reason_is_drawn()
{
	foreach (array('import_submitted_forms.php', 'view_application_programs.php') as $screen) {
		pg_assert_true(strpos((string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $screen), 'pg_form_picker_empty_reason($user[\'role\']') !== false, $screen);
	}
}
