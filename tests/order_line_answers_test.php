<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * "Edit the answers" of View Order (includes/fn/order_line_answers.php):
 * until when a piece's answers may be corrected, what a save changes, what
 * it refuses, two people at once, and the audit line an erasure empties.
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
require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_line_answers.php');

function order_line_answers_test_row($id, $field, $data, array $more = array())
{
	return $more + array(
		'id' => $id, 'order_id' => 7, 'data' => $data, 'data_type' => 'standard', 'file_id' => 0, 'form_field_id' => $field,
		'field_id' => $field, 'name' => 'field_' . $field, 'label' => 'Question ' . $field . ':', 'type' => 'text box',
		'multiple' => 0, 'required' => 0, 'maxlength' => 0, 'size' => 0, 'rows' => 0, 'cols' => 0,
	);
}

function order_line_answers_test_fields()
{
	return pg_order_line_answers_from_rows(array(
		order_line_answers_test_row(1, 11, 'Ayse', array('required' => 1, 'maxlength' => 10)),
		order_line_answers_test_row(2, 12, 'Front', array('type' => 'check box')),
		order_line_answers_test_row(3, 12, 'Back', array('type' => 'check box')),
		order_line_answers_test_row(4, 13, 'cup.jpg', array('type' => 'file upload', 'file_id' => 5)),
		order_line_answers_test_row(5, 14, 'Purple', array('type' => 'pick list')),
		order_line_answers_test_row(6, 15, 'an old question', array('field_id' => null, 'label' => null, 'type' => null)),
	), array(
		12 => array(array('id' => 1, 'label' => 'Front', 'value' => 'Front'), array('id' => 2, 'label' => 'Back', 'value' => 'Back')),
		14 => array(array('id' => 3, 'label' => 'Red', 'value' => 'Red')),
	));
}

function test_order_line_answers_close_when_the_piece_has_left()
{
	$units = function ($sent, $to_send) {
		return array('ordered' => 3, 'refunded' => 0, 'sent' => $sent, 'to_send' => $to_send, 'known' => true);
	};

	pg_assert_same('', pg_order_line_answers_refusal('complete', 1, 3, $units(0, 3)));
	pg_assert_same('', pg_order_line_answers_refusal('exported', 3, 3, $units(0, 3)));
	pg_assert_same('sent', pg_order_line_answers_refusal('complete', 1, 3, $units(1, 2)), 'the first piece went first');
	pg_assert_same('', pg_order_line_answers_refusal('complete', 2, 3, $units(1, 2)));
	pg_assert_same('', pg_order_line_answers_refusal('complete', 1, 1, $units(2, 1)), 'one form speaks for the line until its last unit');
	pg_assert_same('sent', pg_order_line_answers_refusal('complete', 1, 1, $units(3, 0)));
	pg_assert_same('sent', pg_order_line_answers_refusal('complete', 3, 3, $units(0, 0)), 'given back, or not known');
	pg_assert_same('status', pg_order_line_answers_refusal('cancelled', 1, 3, $units(0, 3)));
	pg_assert_same('status', pg_order_line_answers_refusal('incomplete', 1, 3, $units(0, 3)));
	pg_assert_same('missing', pg_order_line_answers_refusal('complete', 4, 3, $units(0, 3)));
	pg_assert_same('missing', pg_order_line_answers_refusal('complete', 1, 3, null));
}

function test_order_line_answers_of_a_line_with_no_address_stay_open()
{
	// A ticket bought four months before the day.
	$old = pg_units_to_send(array('type' => '', 'order_date' => 0), array(array('id' => 5, 'quantity' => 2, 'shipped_quantity' => 0, 'show_shipped_quantity' => 0)), 200 * 86400, 90)[5];

	pg_assert_same('', pg_order_line_answers_refusal('complete', 1, 2, pg_order_line_answers_units($old, false)));
	pg_assert_same('sent', pg_order_line_answers_refusal('complete', 1, 2, pg_order_line_answers_units($old, true)));
	pg_assert_same(null, pg_order_line_answers_units(null, false));

	// A counter sale was handed over.
	$local = pg_units_to_send(array('type' => 'local', 'order_date' => 0), array(array('id' => 5, 'quantity' => 1)), 86400, 90)[5];
	pg_assert_same('sent', pg_order_line_answers_refusal('complete', 1, 1, pg_order_line_answers_units($local, false)));
}

function test_order_line_answers_fields_from_rows()
{
	$fields = order_line_answers_test_fields();

	pg_assert_same('Ayse', $fields[11]['shown']);
	pg_assert_same('Question 11', $fields[11]['label']);
	pg_assert_same(array('Front', 'Back'), $fields[12]['shown']);
	pg_assert_same(array(2, 3), $fields[12]['ids']);
	pg_assert_false($fields[13]['editable'], 'a file is not changed');
	pg_assert_same('text area', $fields[15]['type'], 'a deleted field is typed');
	pg_assert_true($fields[15]['editable']);
}

function test_order_line_answers_choices_stored_joined()
{
	$options = array('Front', 'Back', 'Gold, 24 carat');

	pg_assert_same(array('Gold, 24 carat', 'Front'), pg_order_line_answers_choices(array('Front, Gold, 24 carat'), $options));
	pg_assert_same(array('Front', 'Back'), pg_order_line_answers_choices(array('Front', 'Back', ''), $options));
	pg_assert_same(array('Front, Lid'), pg_order_line_answers_choices(array('Front, Lid'), $options), 'nothing the options do not know is lost');
}

function test_order_line_answers_plan_changes_what_was_changed()
{
	$fields = order_line_answers_test_fields();
	$plan = pg_order_line_answers_plan($fields, array(11 => ' Ayşe ', 12 => array('Back', 'Front'), 13 => 'x.jpg', 14 => 'Purple', 99 => 'x'));

	pg_assert_same(array(11 => array('Ayşe')), $plan['changes']);
	pg_assert_same(array(), $plan['errors']);

	pg_assert_same(array(12 => array('')), pg_order_line_answers_plan($fields, array(12 => ''))['changes'], 'every tick taken off keeps the question');
}

function test_order_line_answers_plan_refuses()
{
	$fields = order_line_answers_test_fields();

	foreach (array(11 => '', 14 => 'Green') as $id => $value) {
		$plan = pg_order_line_answers_plan($fields, array($id => $value));
		pg_assert_same(array($id), array_keys($plan['errors']));
		pg_assert_same(array(), $plan['changes']);
	}

	pg_assert_same(array(11), array_keys(pg_order_line_answers_plan($fields, array(11 => 'ŞŞŞŞŞŞŞŞŞŞŞ'))['errors']), 'eleven letters');
	pg_assert_same(array(), pg_order_line_answers_plan($fields, array(11 => 'ŞŞŞŞŞŞŞŞŞŞ'))['errors'], 'ten letters, twenty bytes');
}

function test_order_line_answers_two_people_at_once()
{
	$fields = order_line_answers_test_fields();
	$was = array(11 => pg_submitted_form_was_value('Aise'));
	$opened = array(11 => pg_submitted_form_opened_mark('Aise'));

	$plan = pg_order_line_answers_plan($fields, array(11 => 'Ayşe'), $was, $opened);
	pg_assert_same(array(11), $plan['conflicts']);
	pg_assert_same(array(), $plan['changes']);

	$same = array('changes' => array(), 'errors' => array(), 'conflicts' => array());
	pg_assert_same($same, pg_order_line_answers_plan($fields, array(11 => 'Ayse'), $was, $opened), 'the same correction by both');
	pg_assert_same($same, pg_order_line_answers_plan($fields, array(11 => 'Aise'), $was, $opened), 'nobody touched it here: the stored text stays');
	pg_assert_same(array(11 => array('Ayşe')), pg_order_line_answers_plan($fields, array(11 => 'Ayşe'))['changes'], 'no mark, nothing compared');
}

function test_order_line_answers_audit_line_is_emptied_by_an_erasure()
{
	$fields = order_line_answers_test_fields();
	$audit = pg_order_line_answers_audit(array('code' => 'CUP', 'pieces' => 3), 2, $fields, array(11 => array('Ayşe'), 12 => array('Front')), array(11 => array('Ayse'), 12 => array('Front', 'Back')));

	pg_assert_same(array('line_answers' => array('CUP (2/3): Question 11' => 'Ayse', 'CUP (2/3): Question 12' => 'Front, Back')), $audit['before']);
	pg_assert_same('Ayşe', $audit['after']['line_answers']['CUP (2/3): Question 11']);

	$row = pg_audit_row('update', 'order', 7, $audit['before'], $audit['after'], '1007');
	$erased = pg_privacy_erase_audit_row($row, 'Deleted customer');

	pg_assert_same('{"line_answers":""}', $erased['before_json']);
	pg_assert_same('{"line_answers":""}', $erased['after_json']);
}

// A proof closed with its booking, or with a line given back, takes no new version.
function test_order_line_answers_saved_says_nothing_of_a_closed_proof()
{
	foreach (array('sent', 'approved') as $state) {
		$line = array('state' => $state, 'given_back' => false, 'booking_over' => false);

		pg_assert_same($state, pg_order_line_answers_proof_open_state($line));
		pg_assert_same('', pg_order_line_answers_proof_open_state(array('booking_over' => true) + $line), $state . ', the booking is over');
		pg_assert_same('', pg_order_line_answers_proof_open_state(array('given_back' => true) + $line), $state . ', given back');
	}

	pg_assert_same('', pg_order_line_answers_proof_open_state(array()), 'a line that asks for no proof');

	pg_assert_contains('return pg_order_line_answers_proof_open_state(', pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/order_line_answers.php'));
}

// A name put right after the proof was made: the proof still shows the old one.
function test_order_line_answers_saved_names_the_proof_that_shows_the_old_ones()
{
	$saved = 'The answers have been saved.';

	pg_assert_same('Nothing was changed.', pg_order_line_answers_notice(0, 'approved'));
	pg_assert_same($saved, pg_order_line_answers_notice(1, ''), 'no proof');
	pg_assert_same($saved, pg_order_line_answers_notice(1, 'to_send'), 'the first proof is made with the new ones');
	pg_assert_same($saved, pg_order_line_answers_notice(1, 'changes'), 'a new version is due anyway');
	pg_assert_same($saved . ' The proof the customer has was made with the earlier answers: send a new version.', pg_order_line_answers_notice(2, 'sent'));
	pg_assert_same($saved . ' The proof the customer approved was made with the earlier answers: send a new version.', pg_order_line_answers_notice(1, 'approved'));

	$screen = pg_test_read_source(PG_FUNCTIONS_DIR . '/edit_order_answers.php');
	pg_assert_contains('$leave(\'\', pg_order_line_answers_notice($saved[\'changed\'], pg_order_line_answers_proof_state($order_id, $item_id), pg_order_made_forms_count($item_id)), ($kept === \'\') ? \'\' : \' \' . $kept);', $screen);
	pg_assert_contains("/includes/fn/order_made_forms.php'", $screen);
}

// The name of a person who comes in place of another: the form record the
// order made for the place goes on showing the first one.
function test_order_line_answers_saved_names_the_records_that_keep_the_old_ones()
{
	$saved = 'The answers have been saved.';
	$records = 'The submitted forms this product made keep the earlier answers: correct them there too.';

	pg_assert_same('Nothing was changed.', pg_order_line_answers_notice(0, '', 12));
	pg_assert_same($saved, pg_order_line_answers_notice(1, '', 0), 'the line made no record');
	pg_assert_same($saved . ' ' . $records, pg_order_line_answers_notice(1, '', 12));
	pg_assert_same($saved . ' The proof the customer has was made with the earlier answers: send a new version. ' . $records, pg_order_line_answers_notice(1, 'sent', 1));
}

function test_order_line_answers_link_stands_under_both_forms_of_view_order()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/view_order.php');

	pg_assert_same(2, substr_count($source, 'pg_order_line_answers_button($id, $order_item_id, $quantity_number)'));
	// And under both, the forms of a bundle's parts, which are not corrected there.
	pg_assert_same(4, substr_count($source, 'get_submitted_product_form_content_without_form_fields('));
}
