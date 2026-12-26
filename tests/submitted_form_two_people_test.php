<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Two people on one submitted form: Save and Save for Later keep the stored
 * status, and a record that is completed sends its e-mails once.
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

function test_submitted_form_two_people_save_keeps_the_stored_status()
{
	pg_assert_same(0, pg_submitted_form_edit_status('save_button', '0'), 'taken back meanwhile: Save does not complete it again');
	pg_assert_same(1, pg_submitted_form_edit_status('save_for_later_button', '1'), 'completed meanwhile: Save for Later does not take it back');
	pg_assert_same(1, pg_submitted_form_edit_status('save_button', '1'), 'Save of a complete record');
	pg_assert_same(0, pg_submitted_form_edit_status('save_for_later_button', '0'), 'Save for Later of an incomplete one');
	pg_assert_same(1, pg_submitted_form_edit_status('complete_button', '0'), 'Complete');
	pg_assert_same(0, pg_submitted_form_edit_status('incomplete_button', '1'), 'Incomplete');
	pg_assert_same(1, pg_submitted_form_edit_status('', '0'), 'no button named: complete, as before');
}

function test_submitted_form_two_people_sends_its_e_mails_once()
{
	$screen = file_get_contents(PG_FUNCTIONS_DIR . '/edit_submitted_form.php');
	$take = strpos($screen, '$completed_now = $new_complete && pg_submitted_form_take_complete($id);');
	$sent = strpos($screen, 'if ($completed_now) {');

	pg_assert_true(($take !== false) && ($take < $sent), 'the screen sends only when its own write completed the record');
	pg_assert_true($take < strpos($screen, "complete = '\$new_complete'"), 'taken before the status is written');

	$write = file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/submitted_form_writes.php');
	pg_assert_contains("AND complete = '0'", $write, 'only an incomplete record is taken');

	$list = file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/submitted_form_list_edit.php');
	$take = strpos($list, '$taken = pg_submitted_form_take_complete($id);');
	pg_assert_true(($take !== false) && ($take < strpos($list, "pg_submitted_form_completed_actions((int) \$form['page_id']")), 'the list and the designer ask the same');
	pg_assert_contains("if (\$taken) {\n        pg_form_status_keep(", str_replace("\r\n", "\n", $list), 'and send only what they took');
}
