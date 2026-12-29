<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the office-use-only fields of a signed form
 * (includes/fn/signature.php): they are outside the signed document, and a
 * record hashed with them before still reads as unchanged while only they
 * changed.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// A form with a visible text box, an information text, an office-use status
// pick list with a default value, an office-use note filled with the folder
// name, and the signature.
function pg_test_signature_office_fields()
{
	return array(
		array('id' => 3, 'name' => 'name', 'label' => 'Name', 'type' => 'text box', 'required' => 1, 'information' => '',
			'office_use_only' => 0, 'default_value' => '', 'use_folder_name_for_default_value' => 0, 'wysiwyg' => 0),
		array('id' => 4, 'name' => 'terms', 'label' => '', 'type' => 'information', 'required' => 0, 'information' => '<p>The terms.</p>',
			'office_use_only' => 0, 'default_value' => '', 'use_folder_name_for_default_value' => 0, 'wysiwyg' => 0),
		array('id' => 5, 'name' => 'status', 'label' => 'Status', 'type' => 'pick list', 'required' => 0, 'information' => '',
			'office_use_only' => 1, 'default_value' => 'New', 'use_folder_name_for_default_value' => 0, 'wysiwyg' => 0),
		array('id' => 6, 'name' => 'branch', 'label' => 'Branch', 'type' => 'text box', 'required' => 0, 'information' => '',
			'office_use_only' => 1, 'default_value' => 'ignored', 'use_folder_name_for_default_value' => 1, 'wysiwyg' => 0),
		array('id' => 9, 'name' => 'sign', 'label' => 'Sign', 'type' => 'signature', 'required' => 1, 'information' => '',
			'office_use_only' => 0, 'default_value' => '', 'use_folder_name_for_default_value' => 0, 'wysiwyg' => 0),
	);
}

// The answers as the site form stored them: the office-use fields with what
// the field loop of custom_form.php writes for a field the visitor did not see.
function pg_test_signature_office_values()
{
	return array(3 => 'Ada', 4 => '', 5 => 'New', 6 => 'Ankara');
}

// The recipe until now: every field and every answer.
function pg_test_signature_office_old_hash($fields, $values)
{
	return pg_signature_document_hash(12, $fields, $values, 'Sign');
}

function test_signature_signed_fields_leave_office_use_out()
{
	$ids = array();

	foreach (pg_signature_signed_fields(pg_test_signature_office_fields()) as $field) {
		$ids[] = (int) $field['id'];
	}

	pg_assert_same(array(3, 4, 9), $ids);
}

// What the site form stores for an office-use field the visitor does not see.
function test_signature_office_site_value_is_the_default_or_the_folder_name()
{
	$fields = pg_test_signature_office_fields();

	pg_assert_same('New', pg_signature_office_site_value($fields[2], 'Ankara'), 'default value');
	pg_assert_same('Ankara', pg_signature_office_site_value($fields[3], 'Ankara'), 'folder name');
}

// Signed under the new recipe, staff fill the office-use fields: unchanged.
function test_signature_new_record_office_answer_changed_matches()
{
	$fields = pg_test_signature_office_fields();
	$values = pg_test_signature_office_values();

	$stored = pg_signature_signed_document_hash(12, $fields, $values, 'Sign');

	$values[5] = 'Approved';
	$values[6] = array('a', 'b');

	pg_assert_true(pg_signature_document_hash_matches($stored, 12, $fields, $values, 'Sign', 'Ankara'));
}

// Signed before, nobody touched it: unchanged.
function test_signature_old_record_untouched_matches()
{
	$fields = pg_test_signature_office_fields();
	$values = pg_test_signature_office_values();

	$stored = pg_test_signature_office_old_hash($fields, $values);

	pg_assert_true(pg_signature_document_hash_matches($stored, 12, $fields, $values, 'Sign', 'Ankara'));
}

// Signed before on the site, staff filled the office-use fields afterwards:
// put back to what the site form stored, it hashes to the stored hash.
function test_signature_old_record_office_answer_filled_matches()
{
	$fields = pg_test_signature_office_fields();
	$values = pg_test_signature_office_values();

	$stored = pg_test_signature_office_old_hash($fields, $values);

	$values[5] = 'Approved';
	$values[6] = 'Izmir';

	pg_assert_true(pg_signature_document_hash_matches($stored, 12, $fields, $values, 'Sign', 'Ankara'));
}

// A visible answer, a label or an information text changed fails every
// reading, for an old record and a new one.
function test_signature_visible_change_matches_no_reading()
{
	$fields = pg_test_signature_office_fields();
	$values = pg_test_signature_office_values();

	$stored_old = pg_test_signature_office_old_hash($fields, $values);
	$stored_new = pg_signature_signed_document_hash(12, $fields, $values, 'Sign');

	$answer = $values;
	$answer[3] = 'Grace';

	$label = $fields;
	$label[0]['label'] = 'Full name';

	$information = $fields;
	$information[1]['information'] = '<p>Other terms.</p>';

	$cases = array(
		'answer' => array($fields, $answer),
		'label' => array($label, $values),
		'information' => array($information, $values),
	);

	foreach ($cases as $name => $case) {
		pg_assert_false(pg_signature_document_hash_matches($stored_old, 12, $case[0], $case[1], 'Sign', 'Ankara'), 'old record, ' . $name);
		pg_assert_false(pg_signature_document_hash_matches($stored_new, 12, $case[0], $case[1], 'Sign', 'Ankara'), 'new record, ' . $name);

		// Together with an office-use answer filled.
		$case[1][5] = 'Approved';
		pg_assert_false(pg_signature_document_hash_matches($stored_old, 12, $case[0], $case[1], 'Sign', 'Ankara'), 'old record filled, ' . $name);
	}
}

// A field made office-use after signing changes the field set: the form that
// stands is not the one the signer saw.
function test_signature_field_made_office_use_matches_no_reading()
{
	$fields = pg_test_signature_office_fields();
	$values = pg_test_signature_office_values();

	$stored = pg_signature_signed_document_hash(12, $fields, $values, 'Sign');

	$fields[0]['office_use_only'] = 1;

	pg_assert_false(pg_signature_document_hash_matches($stored, 12, $fields, $values, 'Sign', 'Ankara'));
}

// A record hashed before never held the office-use flag, so the reading of
// that recipe cannot see a field switched to office-use with its answer kept:
// it reads as it did before. Once the answer is filled, it reads "changed".
function test_signature_old_record_field_made_office_use_reads_as_before()
{
	$fields = pg_test_signature_office_fields();
	$values = pg_test_signature_office_values();

	$stored = pg_test_signature_office_old_hash($fields, $values);

	$fields[0]['office_use_only'] = 1;

	pg_assert_true(pg_signature_document_hash_matches($stored, 12, $fields, $values, 'Sign', 'Ankara'), 'answer kept');

	$values[3] = 'Grace';

	pg_assert_false(pg_signature_document_hash_matches($stored, 12, $fields, $values, 'Sign', 'Ankara'), 'answer changed');
}

// The consent sentence is part of every reading.
function test_signature_consent_changed_matches_no_reading()
{
	$fields = pg_test_signature_office_fields();
	$values = pg_test_signature_office_values();

	$stored = pg_signature_signed_document_hash(12, $fields, $values, 'Sign');

	pg_assert_false(pg_signature_document_hash_matches($stored, 12, $fields, $values, 'I sign', 'Ankara'));
	pg_assert_false(pg_signature_document_hash_matches('', 12, $fields, $values, 'Sign', 'Ankara'), 'no stored hash');
}

// A second Signature field, which the form got after the first signature's
// draft: signing it in a later sitting stores its empty row, and no answer of
// the first signer changed.
function test_signature_signing_another_field_later_matches()
{
	$fields = pg_test_signature_office_fields();
	$fields[] = array('id' => 10, 'name' => 'consent', 'label' => 'Consent', 'type' => 'signature', 'required' => 1, 'information' => '',
		'office_use_only' => 0, 'default_value' => '', 'use_folder_name_for_default_value' => 0, 'wysiwyg' => 0);
	$values = pg_test_signature_office_values();

	$stored = pg_signature_signed_document_hash(12, $fields, $values, 'Sign');
	$later = $values + array(10 => '');

	pg_assert_true(pg_signature_document_hash_matches($stored, 12, $fields, $later, 'Sign', 'Ankara'), 'the other row came later');

	// Signed in one sitting until now: the other signature's row was hashed.
	$signed = pg_signature_document_hash(12, pg_signature_signed_fields($fields), array(3 => 'Ada', 4 => '', 10 => ''), 'Sign');

	pg_assert_true(pg_signature_document_hash_matches($signed, 12, $fields, $later, 'Sign', 'Ankara'), 'the other row was there');

	$later[3] = 'Eve';

	pg_assert_false(pg_signature_document_hash_matches($stored, 12, $fields, $later, 'Sign', 'Ankara'), 'a changed answer');
	pg_assert_false(pg_signature_document_hash_matches($signed, 12, $fields, $later, 'Sign', 'Ankara'), 'a changed answer, older record');
}
