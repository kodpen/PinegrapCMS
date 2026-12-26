<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The product form answers and files a Reorder brings along
 * (includes/fn/order_reorder_forms.php): what is copied against the form as
 * it is now, what stays behind, what the shopper is told, and a run of the
 * copy over a database in memory with files on the disk.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once PG_FUNCTIONS_DIR . '/includes/fn/order_reorder_forms.php';

function _reorder_answer($field_id, $data, array $more = array())
{
	return $more + array('quantity_number' => 1, 'form_field_id' => $field_id, 'name' => 'f' . $field_id, 'data' => $data, 'type' => 'standard', 'file_id' => 0, 'file_name' => null);
}

function _reorder_field($id, $type, array $more = array())
{
	return $more + array('id' => $id, 'name' => 'f' . $id, 'label' => 'Field ' . $id . ':', 'type' => $type, 'multiple' => 0, 'wysiwyg' => 0, 'maxlength' => 0, 'options' => array());
}

function _reorder_field_data(array $field, array $rows)
{
	return array_column(pg_order_reorder_field_answer($field, $rows, $field['options'])['rows'], 'data');
}

function test_order_reorder_forms_text_and_moments()
{
	pg_assert_same(array('For Ada'), _reorder_field_data(_reorder_field(1, 'text box'), array(_reorder_answer(1, 'For Ada'))), 'a text');
	pg_assert_same(array('2026-05-01'), _reorder_field_data(_reorder_field(1, 'date'), array(_reorder_answer(1, '2026-05-01', array('type' => 'date')))), 'a date');

	$changed = array(
		'a text where a date is asked' => array(_reorder_field(1, 'date'), _reorder_answer(1, 'soon')),
		'a date where a text is asked' => array(_reorder_field(1, 'text box'), _reorder_answer(1, '2026-05-01', array('type' => 'date'))),
		'no e-mail address' => array(_reorder_field(1, 'email address'), _reorder_answer(1, 'Ada')),
		'longer than the field takes now' => array(_reorder_field(1, 'text box', array('maxlength' => 5)), _reorder_answer(1, 'For Ada')),
		'a file where a text is asked' => array(_reorder_field(1, 'text box'), _reorder_answer(1, 'a.pdf', array('file_id' => 4, 'file_name' => 'a.pdf'))),
		'a text where a file is asked' => array(_reorder_field(1, 'file upload'), _reorder_answer(1, 'For Ada')),
	);

	foreach ($changed as $case => $given) {
		$answer = pg_order_reorder_field_answer($given[0], array($given[1]));
		pg_assert_same(array(array(), null, null, true), array($answer['rows'], $answer['file'], $answer['lost'], $answer['left']), $case);
	}
}

// Without its row the cart would offer the default value the buyer emptied.
function test_order_reorder_forms_an_empty_answer_stays_empty()
{
	$answer = pg_order_reorder_field_answer(_reorder_field(1, 'text box'), array(_reorder_answer(1, '')));

	pg_assert_same(array(array('data' => '', 'type' => 'standard')), $answer['rows']);
	pg_assert_same(false, $answer['left'], 'nothing was left out');
}

function test_order_reorder_forms_choices()
{
	$list = _reorder_field(1, 'pick list', array('options' => array('Matt', 'Gloss')));
	$boxes = _reorder_field(1, 'check box', array('options' => array('Gold, 24 carat', 'Embossed')));

	pg_assert_same(array('Matt'), _reorder_field_data($list, array(_reorder_answer(1, 'Matt'))), 'still offered');
	pg_assert_same(array(), _reorder_field_data($list, array(_reorder_answer(1, 'Linen'))), 'no longer offered');
	pg_assert_same(true, pg_order_reorder_field_answer($list, array(_reorder_answer(1, 'Linen')), $list['options'])['left'], 'and said');

	$rows = array(_reorder_answer(1, 'Gold, 24 carat'), _reorder_answer(1, 'Foil'));
	pg_assert_same(array('Gold, 24 carat'), _reorder_field_data($boxes, $rows), 'the choices still offered stay');
	pg_assert_same(true, pg_order_reorder_field_answer($boxes, $rows, $boxes['options'])['left'], 'the one that is gone is said');

	$joined = array(_reorder_answer(1, 'Embossed, Gold, 24 carat'));
	pg_assert_same(array('Gold, 24 carat', 'Embossed'), _reorder_field_data($boxes, $joined), 'choices kept in one row');
	pg_assert_same(false, pg_order_reorder_field_answer($boxes, $joined, $boxes['options'])['left'], 'a comma of an option is no other choice');
}

function test_order_reorder_forms_file_states()
{
	$field = _reorder_field(1, 'file upload');
	$held = pg_order_reorder_field_answer($field, array(_reorder_answer(1, 'a.pdf', array('file_id' => 4, 'file_name' => 'a.pdf'))));
	$erased = pg_order_reorder_field_answer($field, array(_reorder_answer(1, 'a.pdf', array('file_id' => 4))));
	$swept = pg_order_reorder_field_answer($field, array(_reorder_answer(1, '')));

	pg_assert_same(array(4, null), array((int) $held['file']['file_id'], $held['lost']), 'stored');
	pg_assert_same(array(null, 'a.pdf'), array($erased['file'], $erased['lost']['data']), 'erased from Files');
	pg_assert_true($swept['lost'] !== null, 'swept');
}

// A variant set writes its form anew, a field can be deleted, and the form
// can be asked once a product instead of once a piece.
function test_order_reorder_forms_piece_by_piece()
{
	$fields = array(_reorder_field(1, 'text box', array('name' => 'text')), _reorder_field(2, 'pick list', array('options' => array('Red'))));
	$answers = array(
		_reorder_answer(91, 'One', array('name' => 'Text')),
		_reorder_answer(2, 'Red'),
		_reorder_answer(91, 'Two', array('name' => 'Text', 'quantity_number' => 2)),
		_reorder_answer(2, 'Blue', array('quantity_number' => 2)),
		_reorder_answer(1, 'Of no piece', array('quantity_number' => 3)),
	);
	$short = function ($plan) {
		return array_map(function ($row) { return $row['quantity_number'] . ':' . $row['form_field_id'] . '=' . $row['data']; }, $plan['rows']);
	};

	$plan = pg_order_reorder_form_plan($fields, $answers, 2, 0, 2);
	pg_assert_same(array('1:1=One', '1:2=Red', '2:1=Two'), $short($plan), 'by name, each piece on its own');
	pg_assert_same(true, $plan['left'], 'the choice of the second piece');

	$plan = pg_order_reorder_form_plan($fields, $answers, 2, 3, 2);
	pg_assert_same(array('4:1=One', '4:2=Red', '5:1=Two'), $short($plan), 'after the pieces the line held');

	$plan = pg_order_reorder_form_plan($fields, array_slice($answers, 0, 3), 1, 0, 2);
	pg_assert_same(array('1:1=One', '1:2=Red'), $short($plan), 'one form for the line now');
	pg_assert_same(true, $plan['left'], 'the second piece is said');

	$plan = pg_order_reorder_form_plan($fields, $answers, 2, 99, 2);
	pg_assert_same(array('100:1=One', '100:2=Red'), $short($plan), 'no piece above the 100 a line is asked for');
	pg_assert_same(true, $plan['left'], 'and that is said');

	$plan = pg_order_reorder_form_plan(array($fields[1]), array($answers[0]), 1, 0, 1);
	pg_assert_same(array(array(), true), array($plan['rows'], $plan['left']), 'the field is gone');
}

function test_order_reorder_forms_notices()
{
	$none = array('answers' => 0, 'files' => 0, 'lost' => array(), 'failed' => array(), 'left' => false);

	pg_assert_same(array(), pg_order_reorder_forms_notices($none, '1042'), 'a product without a form says nothing');

	$notices = pg_order_reorder_forms_notices(array('answers' => 2, 'files' => 1, 'left' => true, 'lost' => array('a.pdf', 'a.pdf')) + $none, '1042');
	pg_assert_same(2, count($notices), 'one notice and one line for the files');
	pg_assert_contains('1042', $notices[0], 'names the order');
	pg_assert_contains('Please check them', $notices[0]);
	pg_assert_contains('left out', $notices[0]);
	pg_assert_contains(': a.pdf.', $notices[1], 'each file once');

	$many = pg_order_reorder_names(array_map(function ($n) { return 'f' . $n; }, range(1, 12)));
	pg_assert_contains('f10, …', $many, 'a long list is cut');
	pg_assert_same('Artwork', pg_order_reorder_file_label(array('field' => array('label' => 'Artwork:'), 'answer' => array('data' => '', 'file_name' => null))), 'a swept file is named by its field');
}

function _reorder_forms_run()
{
	static $result = null;

	if ($result === null) {
		$output = (string) shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/order_reorder_forms_run.php') . ' 2>&1');
		$parts = explode('@@RESULT@@', $output);
		$result = (count($parts) === 2) ? json_decode($parts[1], true) : null;

		if (!is_array($result) || (trim($parts[0]) !== '')) {
			throw new Exception('The helper failed: ' . $output);
		}
	}

	return $result;
}

function test_order_reorder_forms_copy_run()
{
	$run = _reorder_forms_run();

	pg_assert_same(array('For Ada'), $run['plain']['data'], 'the answer is on the new line, a prefilled value gives way');
	pg_assert_same(array('art[1].pdf'), $run['plain']['files'], 'the file is a copy under a name of its own');
	pg_assert_same(array('見本.pdf'), $run['plain']['given'], 'the name the customer\'s file had goes along');
	pg_assert_same(array('art.pdf'), $run['unnamed']['given'], 'a stored name that said it is kept beside art[1].pdf');
	pg_assert_same(array('PDF', 'PDF'), $run['plain']['bytes'], 'the old file stays beside it');
	pg_assert_same(array(1, 1, false), array($run['plain']['answers'], $run['plain']['copied'], $run['plain']['left']));

	pg_assert_same(array('art.pdf'), $run['erased']['lost'], 'bytes that are gone');
	pg_assert_same(array('art.pdf'), $run['binned']['lost'], 'a file in the Recycle Bin');
	pg_assert_same(array(array('art.pdf'), 1), array($run['other_file']['lost'], $run['other_file']['on_disk']), 'the id of a deleted file given to another one');
	pg_assert_same(array('art.pdf'), $run['refused_type']['failed'], 'a type the field takes no more');
	pg_assert_same(array('art.pdf'), $run['no_room']['failed'], 'no room on the disk');
	pg_assert_same(array('art.pdf'), $run['write_failed']['failed'], 'an answer that could not be written');

	foreach (array('erased', 'binned', 'other_file', 'refused_type', 'no_room', 'write_failed') as $story) {
		pg_assert_same(array(), $run[$story]['files'], $story . ': no answer names a file');
		pg_assert_same(array('For Ada'), $run[$story]['data'], $story . ': the text came along');
	}

	pg_assert_same(1, $run['write_failed']['on_disk'], 'the copy no answer holds is taken back');
	pg_assert_same(array(array(), array()), array($run['other_order']['data'], $run['other_order']['files']), 'a line of another order gives nothing');
	pg_assert_same(array(array(), true), array($run['form_off']['data'], $run['form_off']['left']), 'a form switched off');
	pg_assert_same(array('0:Set text', '5:For Ada'), $run['set']['parts'], 'a part\'s answer stays with its part');
	pg_assert_same(true, $run['set_part_gone']['left'], 'a part the set lost');
	pg_assert_same(array('0:Set text'), $run['set_part_gone']['parts']);
}

// Copying can fail or be cut off; the lines are in the cart by then.
function test_order_reorder_forms_follow_the_lines()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/order_history_reorder.php');
	$owner = strpos($source, 'pg_order_view_owner_matches(');
	$add = strpos($source, 'add_order_item(');
	$copy = strpos($source, 'pg_order_reorder_forms_copy(');

	pg_assert_true(($owner !== false) && ($owner < $add), 'the owner is checked before anything');
	pg_assert_true(($add < $copy) && ($copy < strpos($source, 'pg_order_reorder_check()')), 'every line first, the answers next, the cart rules last');
	pg_assert_contains('h($forms_notice)', $source, 'a file name is escaped');
	pg_assert_contains('order_items.id AS order_item_id', (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/order_reorder.php'), 'the old line is known');
}
