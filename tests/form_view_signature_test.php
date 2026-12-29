<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests what a form item view prints for a signature whose picture its reader
 * cannot load: an e-mail and a visitor the drawing is closed to read words.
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
require_once(PG_FUNCTIONS_DIR . '/includes/fn/form_view_signature.php');

function test_form_view_signature_words_stand_for_a_picture_that_cannot_load()
{
	$note = 'Not drawn: signed by typing the name Ada';

	pg_assert_same(null, pg_form_view_signature_words(false, false, ''), 'the picture');
	pg_assert_same(null, pg_form_view_signature_words(false, false, $note), 'the picture and its note');
	pg_assert_same('Signed', pg_form_view_signature_words(true, false, ''), 'an e-mail');
	pg_assert_same('Signed', pg_form_view_signature_words(false, true, ''), 'a visitor the file is closed to');
	pg_assert_same($note, pg_form_view_signature_words(true, false, $note), 'a typed name says so itself');
}

function test_form_view_signature_unsigned_field_prints_nothing_more()
{
	pg_assert_same(null, pg_form_view_signature_text('', 0));
}

// The view asks it with the drawing's own file before it prints the picture.
function test_form_view_signature_is_asked_by_the_item_view()
{
	$source = pg_test_read_source(PG_FUNCTIONS_DIR . '/get_form_item_view.php');

	pg_assert_contains('form_data.file_id,', $source);
	pg_assert_contains("pg_form_view_signature_text(\$data, \$signature_files[(int) \$field_id] ?? 0)", $source);
}
