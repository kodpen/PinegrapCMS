<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the refusals met while clearing a site: emptying the Recycle Bin
 * of a page that holds submitted forms (named as the person knows it, with
 * the way to the Forms screen, whatever the page type), the answer when part
 * of a folder is refused, and Edit Page Style's Delete, which holds the
 * style by the same rule as its post and names what holds it.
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
require_once(PG_FUNCTIONS_DIR . '/view_folder_and_files_f.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/style_usage.php');

function deletion_refusals_test_body($file, $start, $end)
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $file);
	$from = strpos($source, $start);
	pg_assert_true($from !== false, $start . ' found');
	$to = ($end === '') ? false : strpos($source, $end, $from + strlen($start));

	return ($to === false) ? substr($source, $from) : substr($source, $from, $to - $from);
}

// The refusal names the page by its own name, not the bin's parked one.
function test_deletion_refusals_submissions_message()
{
	pg_assert_same(
		'Blog holds 8 submitted form(s) and cannot be deleted.',
		pg_recycle_submissions_refusal('pgbin_41_Blog', 41, 8),
		'parked name');
	pg_assert_same(
		'Contact holds 1 submitted form(s) and cannot be deleted.',
		pg_recycle_submissions_refusal('Contact', 9, 1),
		'live name');
}

// Any page whose submissions reference it is refused, a designed page with a
// Form widget (type standard) as much as a classic custom form: deleting it
// left its forms rows with no page.
function test_deletion_refusals_any_page_type_with_submissions()
{
	$record = deletion_refusals_test_body('includes/explorer/recycle_bin.php', 'function pg_delete_page_record(', 'function pg_delete_folder_recursive(');
	pg_assert_false(strpos($record, "\$page_type == 'custom form'") !== false, 'bin delete not limited to custom forms');
	pg_assert_contains('pg_recycle_submissions_refusal($page_name, $page_id, $submissions)', $record, 'bin refusal names the page');
	pg_assert_contains("'forms_page_id' => (int) \$page_id", $record, 'bin refusal carries the page for the Forms screen');

	$check = deletion_refusals_test_body('includes/explorer/handle_recycle.php', 'function pg_explorer_handle_delete_check(', 'function ');
	pg_assert_false(strpos($check, "\$page['page_type'] == 'custom form'") !== false, 'folder pre-flight not limited to custom forms');

	foreach (array('edit_page.php', 'edit_pages.php') as $screen) {
		$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $screen);
		pg_assert_false(strpos($source, "if (\$current_page_type == 'custom form') {\n            \$query = \"SELECT id FROM forms") !== false, $screen . ' delete not limited to custom forms');
		pg_assert_false(strpos($source, "if (\$page_type == 'custom form') {\n                        \$query = \"SELECT id FROM forms") !== false, $screen . ' bulk delete not limited to custom forms');
	}
}

// A folder partly refused reports what went: before, the answer read
// "deleted: 0" while fifteen of eighteen pages were gone.
function test_deletion_refusals_partial_folder_reports_what_went()
{
	pg_assert_same('3 item(s) were permanently deleted', pg_explorer_hard_delete_message(3, array()), 'all went');
	pg_assert_same('15 item(s) were permanently deleted. A refused.', pg_explorer_hard_delete_message(15, array('A refused.')), 'part refused');
	pg_assert_same('A refused. B refused.', pg_explorer_hard_delete_message(0, array('A refused.', 'B refused.', 'A refused.')), 'nothing went');
	pg_assert_same('2 item(s) were permanently deleted. A holds forms. B holds forms. Delete their submitted forms on the Forms screen first.',
		pg_explorer_hard_delete_message(2, array('A holds forms.', 'B holds forms.'), true), 'the Forms screen named once');

	$folder = deletion_refusals_test_body('includes/explorer/recycle_bin.php', "case 'folder':", "case 'product_group':");
	pg_assert_contains('($removed > 0) ? \'partial\' : \'error\'', $folder, 'a partly deleted folder is partial');
	pg_assert_contains("'removed' => \$removed", $folder, 'with what it removed');

	$handler = deletion_refusals_test_body('includes/explorer/handle_recycle.php', 'function pg_explorer_handle_hard_delete(', '');
	pg_assert_contains("\$result['status'] == 'partial'", $handler, 'handler counts a partial folder');
	pg_assert_contains('pg_explorer_hard_delete_message($deleted, $errors, count($forms_page_ids) > 0)', $handler, 'answer says what went');
	pg_assert_contains("'forms_page_ids' =>", $handler, 'answer carries the refused form pages');

	$screen = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/view_folders.php');
	pg_assert_contains('function binDeleteToast(response, fallback)', $screen, 'explorer toast reads the answer');
	pg_assert_contains("'open_forms' => lang('Open Forms')", $screen, 'Open Forms label');
}

// Edit Page Style names what holds a style, at most five, then how many more.
function test_deletion_refusals_style_holders_message()
{
	pg_assert_same(
		'You may not delete this page style because it is used by: Home, Blog.',
		pg_style_holders_message(array('Home', 'Blog'), 2),
		'two');
	pg_assert_same(
		'You may not delete this page style because it is used by: a, b, c, d, e and 3 more.',
		pg_style_holders_message(array('a', 'b', 'c', 'd', 'e', 'f'), 8),
		'more than five');
	pg_assert_same('', pg_style_holders_message(array(), 0), 'none');
}

// The screen draws its Delete by the rule the post deletes by: a page in the
// bin built on the style no longer holds it, on either side.
function test_deletion_refusals_style_screen_and_post_agree()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/edit_custom_style.php');

	pg_assert_false(strpos($source, "(page_style = ?)\n            OR (mobile_style_id = ?)") !== false, 'no plain page_style count');
	pg_assert_same(2, substr_count($source, 'pg_style_holders('), 'screen and post read the same holders');
	pg_assert_contains("pg_custom_style_form_edit_status_rows(\$style_holders['folders'], \$style_holders['pages'],", $source, 'Summary counts the same holders');
	pg_assert_false(strpos($source, '$folders_using_style') !== false, 'no count left from the old queries');

	$usage = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/style_usage.php');
	$holders = substr($usage, (int) strpos($usage, 'function pg_style_holders('));
	pg_assert_contains('pg_style_pages_holding_where($id)', $holders, 'pages by the holding rule');
}
