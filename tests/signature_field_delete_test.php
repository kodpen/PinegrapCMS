<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A Signature field, and an Information field of the signed document, is not
 * deleted from a classic custom form while signed submissions exist
 * (pg_signature_field_delete_lock() in includes/fn/signature.php; Delete
 * Selected in delete_fields.php and Edit Field's Delete in edit_field.php).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// Deleting a Signature field took its drawings and form_data rows while its
// form_signatures records stayed, pointing at nothing.
function test_signature_field_delete_lock_counts_the_field_signatures()
{
	$field = array('type' => 'signature', 'office_use_only' => 0);

	pg_assert_same(3, pg_signature_field_delete_lock($field, 3, 5), 'a signature field is held by its own signed submissions');
	pg_assert_same(0, pg_signature_field_delete_lock($field, 0, 5), 'a signature field nobody signed is deleted, whatever the page holds');
}

// An Information field's text is hashed into every signature of the page.
function test_signature_field_delete_lock_holds_information_of_the_signed_document()
{
	$information = array('type' => 'information', 'office_use_only' => 0);
	$office = array('type' => 'information', 'office_use_only' => 1);

	pg_assert_same(5, pg_signature_field_delete_lock($information, 0, 5), 'an information field is held by the signed submissions of its page');
	pg_assert_same(0, pg_signature_field_delete_lock($information, 0, 0), 'an information field of an unsigned form is deleted');
	pg_assert_same(0, pg_signature_field_delete_lock($office, 0, 5), 'an office-use information field is outside the signed document');
}

// Every other field type is deleted as before.
function test_signature_field_delete_lock_leaves_other_fields_alone()
{
	pg_assert_same(0, pg_signature_field_delete_lock(array('type' => 'text box', 'office_use_only' => 0), 4, 4), 'a text box');
	pg_assert_same(0, pg_signature_field_delete_lock(array('type' => 'file upload'), 4, 4), 'a file upload');
	pg_assert_same(0, pg_signature_field_delete_lock(null, 4, 4), 'no field');
}

// Both delete paths ask before any row is deleted, and say why.
function test_signature_field_delete_lock_is_checked_by_both_delete_paths()
{
	foreach (array('delete_fields.php', 'edit_field.php') as $file) {
		$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file);

		$check = strpos($source, 'pg_signature_field_signed_count(');
		$delete = strpos($source, 'DELETE FROM form_fields WHERE id = ?');

		pg_assert_true(($check !== false) && ($delete !== false) && ($check < $delete), $file . ' checks the signed submissions before deleting');
		pg_assert_contains('pg_signature_field_delete_refusal(', $source, $file . ' names the field and the count');
	}
}

// The message is HTML for a liveform error: the field name is escaped and may
// break anywhere, being one word of up to 100 characters.
function test_signature_field_delete_refusal_escapes_the_field_name()
{
	$message = pg_signature_field_delete_refusal('signature', 'a<b>', 2);

	pg_assert_contains('<span class="text-break">a&lt;b&gt;</span>', $message, 'the name is escaped and breakable');
	pg_assert_false(strpos($message, '<b>') !== false, 'no raw markup from the name');
	pg_assert_contains('<span class="text-break">terms</span>', pg_signature_field_delete_refusal('information', 'terms', 5), 'an information field too');
}
