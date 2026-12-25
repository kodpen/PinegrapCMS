<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a form of papers a client saves half way and finishes another
 * day: the Save for Later button beside empty required fields, the folder the
 * later files are filed in, what a finished draft tells, and what the
 * record page's own edit form says of a file the server did not take.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/submitted_form_writes.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/submitted_form_list_edit.php');

// Saving for later asks for no answer, so the browser must not ask either.
function test_client_documents_save_for_later_skips_the_browser_checks()
{
	pg_assert_same(
		'<button type="submit" name="save_button" class="btn" formnovalidate>Later</button>',
		pg_cf_save_button_unchecked('<button type="submit" name="save_button" class="btn">Later</button>'),
		'a stored layout\'s button');
	pg_assert_same(
		'<input name=\'save_button\' type="submit" value="a > b" formnovalidate />',
		pg_cf_save_button_unchecked('<input name=\'save_button\' type="submit" value="a > b" />'),
		'an input button that closes itself, with a > in its value');

	foreach (array(
		'<button type="submit" name="save_button" formnovalidate>Later</button>',
		'<button type="submit" name="submit_button">Send</button>',
		'<input type="text" name="note" value="save_button" required="true">',
	) as $html) {
		pg_assert_same($html, pg_cf_save_button_unchecked($html), 'left as it is: ' . $html);
	}

	$screen = file_get_contents(PG_FUNCTIONS_DIR . '/get_custom_form_screen_content.php');
	pg_assert_same(2, substr_count($screen, 'pg_cf_save_button_unchecked('), 'the system layout and a custom layout');
}

// A scan over post_max_size arrives with an empty body: the record page's
// edit form names the limit instead of a record that is not there.
function test_client_documents_record_page_names_the_request_limit()
{
	$page = file_get_contents(PG_FUNCTIONS_DIR . '/get_form_item_view.php');
	$save = file_get_contents(PG_FUNCTIONS_DIR . '/edit_submitted_form.php');

	pg_assert_true(strpos($page, "/edit_submitted_form.php?form_item_view_page_id=' . (int) \$page_id . '\" method=\"post\"") !== false, 'the page rides in the form\'s address, which an empty body does not lose');

	$refusal = strpos($save, 'pg_upload_refuse_discarded_body();');
	pg_assert_true(($refusal !== false) && ($refusal < strpos($save, "lang('Record not found.')")), 'the limit is said before the record is looked for');
	pg_assert_true(strpos($save, "if (!empty(\$_GET['form_item_view_page_id'])) {\n    pg_upload_refuse_discarded_body();") !== false, 'only for the record page: the panel\'s screen goes back to itself');
}

// One refused file sends the record page's edit form back with every file box
// empty: the files nobody complained about are named, as on the first send.
function test_client_documents_record_page_names_the_files_to_choose_again()
{
	$fields = array(
		array('id' => '1', 'type' => 'file upload', 'label' => 'Bank statement'),
		array('id' => '2', 'type' => 'file upload', 'label' => 'Scan'),
	);
	$files = array('1' => array('name' => 'statement.pdf'), '2' => array('name' => 'scan.pdf'));

	pg_assert_true(strpos(pg_cf_files_again_message($fields, $files, array('2' => 'too big')), 'Bank statement (statement.pdf)') !== false, 'the kept box is named');

	$save = file_get_contents(PG_FUNCTIONS_DIR . '/edit_submitted_form.php');
	$branch = substr($save, (int) strpos($save, "// The page's own edit form (form_item_view_page_id) shows the"));
	$branch = substr($branch, 0, (int) strpos($branch, '// else forward user to edit submitted form in backend'));
	$told = strpos($branch, 'pg_cf_files_again_message($fields, $_FILES, $liveform->field_error_texts())');

	pg_assert_true(($told !== false) && ($told < strpos($branch, "header('Location: '")), 'told before the visitor is sent back');
}

// A choice may name the folder of the form's uploads (one a client): the
// files that come after the first send are filed there too.
function test_client_documents_later_files_follow_the_chosen_folder()
{
	$files = array(
		array('id' => 10, 'folder' => 5, 'home' => 5),
		array('id' => 11, 'folder' => 7, 'home' => 5),
		array('id' => 12, 'folder' => 9, 'home' => 5),
	);

	pg_assert_same(array(10 => 7), pg_submitted_form_files_to_move($files, array(10), 7, 7), 'a file added the next day joins the first ones');
	pg_assert_same(array(10 => 8, 11 => 8), pg_submitted_form_files_to_move($files, array(10), 7, 8), 'a corrected choice takes its files along');
	pg_assert_same(array(11 => 5), pg_submitted_form_files_to_move($files, array(), 7, 0), 'a choice without a folder: back to the field\'s own');
	pg_assert_same(array(10 => 7), pg_submitted_form_files_to_move($files, array(), 0, 7), 'the first choice with a folder');
	pg_assert_same(array(), pg_submitted_form_files_to_move($files, array(), 7, 7), 'a file somebody moved stays where they put it');

	$save = file_get_contents(PG_FUNCTIONS_DIR . '/edit_submitted_form.php');
	$before = strpos($save, 'pg_submitted_form_option_folder(');
	$after = strpos($save, 'pg_submitted_form_files_follow_option(');
	pg_assert_true(($before !== false) && ($before < strpos($save, 'pg_submitted_form_save_value(')) && ($after > strpos($save, 'pg_submitted_form_save_value(')), 'read before the answers are written, followed after');
	pg_assert_contains('pg_submitted_form_files_follow_option(', file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/submitted_form_writes.php'), 'a submission typed in by staff');
}

// A draft finished later is a submitted form: whoever listens for one hears
// of it, and staff find it in the bell and among the unread ones.
function test_client_documents_finished_draft_is_told_as_a_sent_form()
{
	$list = file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/submitted_form_list_edit.php');
	$actions = substr($list, (int) strpos($list, 'function pg_submitted_form_completed_actions('));
	$actions = substr($actions, 0, (int) strpos($actions, "\n}\n"));

	pg_assert_true(preg_match('/\$sent = [^;]*pg_send_custom_form_notifications\([^;]*;\s*if \(\$sent\) \{\s*pg_announce\(\'form\.submitted\'/', $actions) === 1, 'announced where its e-mails are sent, and only there');

	foreach (array("'id'", "'form_id'", "'form_name'", "'reference_code'", "'contact_id'") as $key) {
		pg_assert_contains($key, $actions, 'the payload of a sent form');
	}

	$save = file_get_contents(PG_FUNCTIONS_DIR . '/edit_submitted_form.php');
	$done = substr($save, (int) strpos($save, 'if ($completed_now) {'), 1400);
	pg_assert_true(preg_match('/if \(!\$submitted_forms_manager\) \{\s*create_notification\(array\(\'action\' => \'form_submited\'/', $done) === 1, 'a bell row when the sender finishes it, none for staff');
}

// The record page's buttons say what a press does, not the status it leaves.
function test_client_documents_record_page_buttons_name_the_act()
{
	$page = file_get_contents(PG_FUNCTIONS_DIR . '/get_form_item_view.php');

	pg_assert_true(preg_match('/name="complete_button"[^>]*>\' \. lang\(\'Submit\'\)/', $page) === 1, 'sends the form');
	pg_assert_true(preg_match('/name="incomplete_button"[^>]*>\' \. lang\(\'Convert Incomplete\'\)/', $page) === 1, 'takes it back');
}

// The system layouts drew errors and notices alone, so a warning (the files
// to choose again, an upload the server could not keep) was never read.
function test_client_documents_system_layouts_draw_the_warnings()
{
	foreach (array('/get_custom_form_screen_content.php' => '$form', '/get_form_item_view.php' => '$liveform') as $file => $name) {
		$source = file_get_contents(PG_FUNCTIONS_DIR . $file);
		pg_assert_same(0, preg_match('/->output_errors\(\) \. \'\s*\' \. ' . preg_quote($name, '/') . '->output_notices\(\)/', $source), $file . ' prints every kind of message');
		pg_assert_contains("' . " . $name . "->get_messages() . '", $source, $file);
	}
}
