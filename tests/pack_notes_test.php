<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * What the buyer wrote for a parcel on the Pack screen: the shipping form's
 * answers of its recipient, a product form's answers in the pack line they
 * belong to, a file by its name as the packing slip prints it, and both kept
 * on the screen after the scan that closes the pack.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/pack.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/recipient_answers.php');

function pack_notes_test_row($item, $number, $data, $more = array())
{
	return $more + array('order_item_id' => $item, 'product_name' => 'MUG', 'quantity_number' => $number, 'form_field_id' => 9, 'data' => $data, 'name' => 'card', 'type' => 'standard', 'label' => 'Text on the card', 'file_name' => null);
}

function test_pack_notes_answers_whole_and_escaped()
{
	$html = pg_pack_answers_html(pg_recipient_answers_join(array(
		array('form_field_id' => 7, 'data' => "İyi ki doğdun Ayşe!\nÖptüm <b>Çağrı</b>", 'name' => 'note', 'type' => 'standard', 'label' => 'Gift <note>:'),
		array('form_field_id' => 8, 'data' => ' ', 'name' => 'bell', 'type' => 'standard', 'label' => 'Doorbell'),
	)));

	pg_assert_contains('Gift &lt;note&gt;', $html, 'the label is escaped');
	pg_assert_contains("İyi ki doğdun Ayşe!<br />\nÖptüm &lt;b&gt;Çağrı&lt;/b&gt;", $html, 'the note with its line end, escaped');
	pg_assert_false(strpos($html, 'Doorbell') !== false, 'an empty answer is left out');
	pg_assert_same('', pg_pack_answers_html(array()), 'nothing answered, nothing drawn');
}

function test_pack_notes_file_named_as_on_the_slip()
{
	$forms = pg_recipient_line_forms(array(pack_notes_test_row(1, 1, 'photo.jpg', array('file_name' => 'photo[1].jpg'))));
	$html = pg_pack_answers_html($forms[1]['forms'][1]);

	pg_assert_contains(pg_pfu_order_answer_html('photo[1].jpg', 'print'), $html, 'the file as the slip links it');
	pg_assert_contains('files.name', pg_test_pack_notes_source('includes/fn/product_form_uploads.php'));
	pg_assert_contains('pg_pfu_order_file_name_sql() . " AS file_name', pg_test_pack_notes_source('includes/fn/recipient_answers.php'), 'the reader brings the file name');
}

function pg_test_pack_notes_source($file)
{
	return (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file);
}

// Two order lines of one product are one pack line; a bundle's answers go to
// the first of its components.
function test_pack_notes_in_the_line_they_belong_to()
{
	$lines = pg_pack_lines_build(array(
		array('item_id' => 1, 'product_id' => 4, 'quantity' => 2),
		array('item_id' => 2, 'product_id' => 5, 'quantity' => 1),
		array('item_id' => 3, 'product_id' => 4, 'quantity' => 1),
		array('item_id' => 6, 'product_id' => 7, 'quantity' => 1),
		array('item_id' => 6, 'product_id' => 8, 'quantity' => 1),
	), null);

	pg_assert_same(array(array(1, 3), array(2), array(6), array(6)), array_column($lines, 'items'), 'the order lines behind each pack line');

	$forms = pg_pack_line_forms($lines, pg_recipient_line_forms(array(
		pack_notes_test_row(1, 2, 'Can'),
		pack_notes_test_row(3, 1, 'Ece'),
		pack_notes_test_row(6, 1, 'Ali'),
	)));

	pg_assert_same(array(0, 2), array_keys($forms), 'only lines with an answer, a bundle once');
	pg_assert_same(3, $forms[0]['count'], 'two pieces of one line and one of the other');
	pg_assert_same(array(2, 3), array_keys($forms[0]['forms']), 'the piece left empty keeps its number');
	pg_assert_same('Ece', $forms[0]['forms'][3][0]['data']);

	$html = pg_pack_line_notes_html($forms[0]);
	pg_assert_contains(lang(array('string' => '{var:1} of {var:2}', 'vars' => array(2, 3))), $html, 'which piece');
	pg_assert_false(strpos(pg_pack_line_notes_html($forms[2]), lang(array('string' => '{var:1} of {var:2}', 'vars' => array(1, 1)))) !== false, 'one answer needs no number');
}

function test_pack_notes_empty_answers_make_no_note()
{
	pg_assert_same(array(), pg_pack_line_forms(pg_pack_lines_build(array(array('item_id' => 1, 'product_id' => 4, 'quantity' => 1)), null), pg_recipient_line_forms(array(pack_notes_test_row(1, 1, '')))));
}

function test_pack_notes_screen_reads_this_recipient_only()
{
	$source = pg_test_pack_notes_source('pack.php');

	pg_assert_contains("pg_recipient_answers_rows(\$address['ship_to_id'])", $source);
	pg_assert_contains("pg_recipient_line_rows(\$address['ship_to_id'])", $source);
	pg_assert_false(strpos($source, 'form_data') !== false, 'no second reader');
}

// The scan that closes the pack empties the screen: the notes stay.
function test_pack_notes_stay_after_the_last_scan()
{
	$source = pg_test_pack_notes_source('assets/js/pack.js');
	$start = (int) strpos($source, 'function drawDone(');
	$draw = substr($source, $start, (int) strpos($source, "\n    }\n", $start) - $start);

	$kept = strpos($draw, "querySelectorAll('[data-pg-pack-note]')");
	$cleared = strpos($draw, "root.textContent = ''");

	pg_assert_true($kept !== false && $kept < $cleared, 'the notes are taken before the screen is emptied');
}
