<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * What the buyer wrote for a parcel on the Pack screen: the shipping form's
 * answers of its recipient, a product form's answers in the pack line they
 * belong to, a file by its name as the packing slip prints it, and both kept
 * on the screen after the scan that closes the pack; what of them a user
 * with the "Packing only" right alone reads.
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

// The note written with the order: whole for everybody who packs, but for
// one that is an e-mail address and nothing else.
function test_pack_notes_order_note()
{
	pg_assert_same("Ring twice\nThank you", pg_pack_order_note(" Ring twice\nThank you ", false));
	pg_assert_same('', pg_pack_order_note('me@example.com', false), 'the packing right alone reads no address');
	pg_assert_same('me@example.com', pg_pack_order_note('me@example.com', true));
	pg_assert_same('Write to me@example.com', pg_pack_order_note('Write to me@example.com', false), 'a sentence stays whole');
	pg_assert_same('', pg_pack_order_note(null, true));

	pg_assert_contains("pg_order_note_html(pg_pack_order_note(pg_order_note(\$address['order_id']), \$sees_orders))", pg_test_pack_notes_source('pack.php'));
}

function test_pack_notes_of_a_wave_stand_once_for_each_order()
{
	$row = function ($order, $number, $gone = 0) {
		return array('order_id' => $order, 'order_number' => $number, 'removed_at' => $gone);
	};
	$notes = array(1 => 'First', 3 => 'me@example.com', 4 => 'Sent already', 5 => 'No number');
	$rows = array($row(1, '1001'), $row(2, '1002'), $row(1, '1001'), $row(3, '1003'), $row(4, '1004', 9), $row(5, ''));

	pg_assert_same(array(1 => array('order_number' => '1001', 'note' => 'First')), pg_pack_wave_notes($rows, $notes, false));
	pg_assert_same(array(1, 3), array_keys(pg_pack_wave_notes($rows, $notes, true)), 'who sees orders reads the address');
	pg_assert_same(array(), pg_pack_wave_notes($rows, array(), true), 'no note, nothing drawn');

	foreach (array('pick_wave.php', 'print_pick_list.php') as $screen) {
		pg_assert_contains('pg_pack_wave_notes(', pg_test_pack_notes_source($screen));
	}

	pg_assert_false(strpos(pg_test_pack_notes_source('includes/api/resources/pick_waves.php'), 'note') !== false, 'the API carries none');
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

function pack_notes_test_kinds()
{
	return array(
		pack_notes_test_row(1, 1, 'Can', array('field_type' => 'text box')),
		pack_notes_test_row(1, 1, 'buyer@example.test', array('form_field_id' => 10, 'label' => 'Your e-mail', 'field_type' => 'email address')),
		pack_notes_test_row(1, 1, 'photo.jpg', array('form_field_id' => 11, 'label' => 'Photo', 'field_type' => 'file upload', 'file_name' => 'photo[1].jpg')),
	);
}

function pack_notes_test_drawn(array $rows, $sees_orders)
{
	$forms = pg_recipient_line_forms(pg_pack_rows_shown($rows, $sees_orders));

	return $forms ? pg_pack_answers_html($forms[1]['forms'][1]) : '';
}

function test_pack_notes_whole_with_the_orders_right()
{
	$rows = pack_notes_test_kinds();
	$html = pack_notes_test_drawn($rows, true);

	pg_assert_same($rows, pg_pack_rows_shown($rows, true), 'nothing is taken out');
	pg_assert_contains('Can', $html);
	pg_assert_contains('buyer@example.test', $html, 'the e-mail answer');
	pg_assert_contains(pg_pfu_order_answer_html('photo[1].jpg', 'print'), $html, 'the file as a link');
}

function test_pack_notes_with_the_packing_right_alone()
{
	$html = pack_notes_test_drawn(pack_notes_test_kinds(), false);

	pg_assert_contains('Can', $html, 'the text to print is what the packer works with');
	pg_assert_false(strpos($html, 'example.test') !== false, 'the e-mail answer is not drawn');
	pg_assert_false(strpos($html, 'Your e-mail') !== false, 'nor its label');
	pg_assert_contains('photo[1].jpg', $html, 'the file by its name');
	pg_assert_false(strpos($html, '<a ') !== false, 'without a link');
}

// A parcel whose only answer is an e-mail address has no card and no pill; a
// second piece answered with one alone still counts as a piece.
function test_pack_notes_packing_right_alone_only_an_email()
{
	$email = array('form_field_id' => 10, 'field_type' => 'email address');

	pg_assert_same('', pack_notes_test_drawn(array(pack_notes_test_row(1, 1, 'buyer@example.test', $email)), false));

	$forms = pg_recipient_line_forms(pg_pack_rows_shown(array(
		pack_notes_test_row(1, 1, 'Can'),
		pack_notes_test_row(1, 2, 'buyer@example.test', $email),
	), false));

	pg_assert_same(2, $forms[1]['count']);
	pg_assert_same(array(1), array_keys($forms[1]['forms']));
}

// The answer's stored type is "standard" for an e-mail field: the readers
// bring the field's own type, and the screen draws no row past the rule.
function test_pack_notes_screen_draws_through_the_rule()
{
	$source = pg_test_pack_notes_source('pack.php');

	pg_assert_contains("pg_pack_rows_shown(pg_recipient_answers_rows(\$address['ship_to_id']), \$sees_orders)", $source);
	pg_assert_contains("pg_pack_rows_shown(pg_recipient_line_rows(\$address['ship_to_id']), \$sees_orders)", $source);
	pg_assert_contains('$sees_orders = pg_pick_user_sees_orders($user)', $source);
	pg_assert_same(2, substr_count(pg_test_pack_notes_source('includes/fn/recipient_answers.php'), "COALESCE(form_fields.type, '') AS field_type"), 'both readers');
}

function pack_notes_test_packer_reads($data, $more = array())
{
	return pack_notes_test_drawn(array(pack_notes_test_row(1, 1, $data, $more)), false);
}

// An answer that is an address and nothing else is left out whatever its
// field's type is, a field deleted since (its type is not known) included.
function test_pack_notes_packing_right_alone_an_answer_that_is_an_address()
{
	pg_assert_same('', pack_notes_test_packer_reads('buyer@example.test', array('label' => '', 'field_type' => '')), 'a deleted field');
	pg_assert_same('', pack_notes_test_packer_reads('buyer@example.test', array('field_type' => 'text box')), 'a text field');
	pg_assert_same('', pack_notes_test_packer_reads(" \nBuyer.Name+gift@mail.example.test\xC2\xA0\r\n", array('field_type' => 'text area')), 'spaces around it');
	pg_assert_same('', pack_notes_test_packer_reads('<p>buyer&#64;example.test&nbsp;</p>', array('type' => 'html', 'field_type' => 'text area')), 'an answer stored as markup');
	pg_assert_same('', pack_notes_test_packer_reads('<buyer@example.test>', array('field_type' => 'text box')), 'in angle brackets');
	pg_assert_same('', pack_notes_test_packer_reads('çağrı@örnek.test', array('field_type' => 'text box')), 'letters beyond ASCII');
	pg_assert_contains('buyer@example.test', pack_notes_test_drawn(array(pack_notes_test_row(1, 1, 'buyer@example.test', array('field_type' => ''))), true), 'the orders right reads it');
}

// The note is what the packer acts on: it stays whole.
function test_pack_notes_packing_right_alone_a_note_that_names_an_address()
{
	$note = 'Write "Love, Can" on the card and send the photo to can@example.test please';

	pg_assert_contains('can@example.test please', pack_notes_test_packer_reads($note, array('field_type' => 'text area')));
	pg_assert_contains('can@example.test please', pack_notes_test_packer_reads('<p>' . $note . '</p>', array('type' => 'html', 'field_type' => 'text area')));
	pg_assert_contains('can@example.test', pack_notes_test_packer_reads("Can\ncan@example.test", array('field_type' => '')), 'a name on the line above it');

	foreach (array('Can', '@can', 'gift @ home', 'can@home', '0') as $text) {
		pg_assert_contains($text, pack_notes_test_packer_reads($text, array('field_type' => 'text box')), $text);
	}
}
