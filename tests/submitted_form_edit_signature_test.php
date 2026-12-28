<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests that saving an existing submitted form leaves its signature fields
 * alone: the signature's form_data row points at the drawn file and is
 * written only when the form is created (includes/forms/submitted_form_form.php).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/forms/submitted_form_form.php');

function test_submitted_form_edit_skips_signature_fields()
{
	pg_assert_same(false, pg_submitted_form_edit_writes_field(array('type' => 'signature')), 'a signature is never rewritten by an edit');
	pg_assert_same(false, pg_submitted_form_edit_writes_field(array('type' => 'information')), 'an information field holds no answer');
	pg_assert_same(true, pg_submitted_form_edit_writes_field(array('type' => 'text box')), 'a text box is saved');
	pg_assert_same(true, pg_submitted_form_edit_writes_field(array('type' => 'file upload')), 'a file upload is saved');
	pg_assert_same(true, pg_submitted_form_edit_writes_field(array('type' => 'check box')), 'a check box is saved');
}

function test_submitted_form_edit_screen_uses_the_signature_guard()
{
	$source = file_get_contents(PG_FUNCTIONS_DIR . '/edit_submitted_form.php');
	pg_assert_contains('pg_submitted_form_edit_writes_field($field)', $source, 'the save loop asks which fields an edit writes');
}

/**
 * A form saved for later without its signature: its sender signs it on the
 * record page, nobody else does, and a signature given is not drawn again.
 */
function test_the_sender_of_a_draft_may_still_sign_it()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/form_finish.php');

	$fields = array(
		array('id' => '11', 'type' => 'text box', 'office_use_only' => '0'),
		array('id' => '12', 'type' => 'signature', 'office_use_only' => '0'),
		array('id' => '13', 'type' => 'signature', 'office_use_only' => '1'),
		array('id' => '14', 'type' => 'signature', 'office_use_only' => '0'),
	);

	pg_assert_same(array(12, 14), pg_form_finish_unsigned($fields, '0', '80', '80', array()), 'the visitor\'s own signatures');
	pg_assert_same(array(14), pg_form_finish_unsigned($fields, '0', '80', '80', array('12')), 'one given stays as it was given');
	pg_assert_same(array(), pg_form_finish_unsigned($fields, '1', '80', '80', array()), 'a complete record is never signed afterwards');
	pg_assert_same(array(), pg_form_finish_unsigned($fields, '0', '75', '80', array()), 'nobody signs for the sender');
	pg_assert_same(array(), pg_form_finish_unsigned($fields, '0', '0', '0', array()), 'nor a guest a draft without a sender');
}

function test_the_record_page_draws_and_the_save_asks_checks_and_stores_the_signature()
{
	$page = file_get_contents(PG_FUNCTIONS_DIR . '/get_form_item_view.php');
	pg_assert_contains('$to_sign = pg_form_finish_to_sign(', $page, 'the page asks which signatures are still open');
	pg_assert_contains("pg_signature_field(\$field, \$submitted_form['id'])", $page, 'and draws their pad, which posts the value the required check reads');
	pg_assert_contains('pg_signature_includes()', $page, 'with its script');

	$save = file_get_contents(PG_FUNCTIONS_DIR . '/edit_submitted_form.php');
	pg_assert_contains('$to_sign = pg_form_finish_to_sign(', $save, 'the save asks the same');
	pg_assert_contains('pg_signature_refusal_message(', $save, 'a value that is no drawing is refused');

	$answers = strpos($save, '// Loop through all fields in order to save data for each one.');
	$signed = strpos($save, 'pg_form_finish_sign($liveform, $id, $page_id, $fields, $to_sign)');
	$sent = strpos($save, 'pg_submitted_form_completed_actions(');
	pg_assert_true(($answers !== false) && ($signed > $answers) && ($sent > $signed), 'the signature is stored after the answers it covers and before the e-mails that show it');
}
