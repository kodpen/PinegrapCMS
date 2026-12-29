<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * POST /orders/{id}/answers and what GET /orders/{id} gives for it
 * (includes/api/resources/order_answers.php): which piece may be corrected,
 * how a value is sent, two callers at once, a call sent twice, all or
 * nothing. The handler runs over the shop of
 * tests/helpers/api_order_answers_shop.php.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

use PgApiOrderAnswersTest\State;
use function PgApiOrderAnswersTest\api_order_answers_base;
use function PgApiOrderAnswersTest\api_order_answers_correctable;
use function PgApiOrderAnswersTest\api_order_answers_correctable_unit;
use function PgApiOrderAnswersTest\api_order_answers_present;
use function PgApiOrderAnswersTest\api_order_item_answers;
use function PgApiOrderAnswersTest\call;
use function PgApiOrderAnswersTest\code;
use function PgApiOrderAnswersTest\db_q;
use function PgApiOrderAnswersTest\db_value;
use function PgApiOrderAnswersTest\shop;
use function PgApiOrderAnswersTest\stored;

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/api_order_answers_shop.php');

function test_api_order_answers_a_correction_is_written_and_told()
{
	shop();
	list($status, $body) = call(array(array(1, 'Ayşe 🎂')), array(array(1, 'Ayse')));

	pg_assert_same(200, $status);
	pg_assert_same(array(1, 10, 2, 1), array($body['order_id'], $body['order_item_id'], $body['unit'], $body['changed']));
	pg_assert_same('Ayşe 🎂', $body['answers'][0]['value']);
	pg_assert_same(7, count($body['answers']), 'the answers of this piece alone');
	pg_assert_same(array('Ayşe 🎂'), stored(1));
	pg_assert_same(array('Ayse'), stored(1, 1), 'the other pieces stay');
	pg_assert_same(array('Front'), stored(2), 'a field that was not sent stays');
	pg_assert_same(900, intval(db_value('SELECT last_modified_timestamp FROM orders WHERE id = 1')));
	pg_assert_same(array(array('update', 'order', 1, array('line_answers' => array('CUP (2/3): Text' => 'Ayse')), array('line_answers' => array('CUP (2/3): Text' => 'Ayşe 🎂')), '1001')), State::$audit);
	pg_assert_same('clerk', State::$log[0][1]);
	pg_assert_same(1, count(State::$log), 'one line, the API\'s');
	pg_assert_same(null, $body['subscription_id'], 'an order of no subscription');

	State::$subscription = 7;
	$body = call(array(array(1, 'Ayşe')))[1];
	pg_assert_same(7, $body['subscription_id'], 'its next orders keep the earlier answer');
	pg_assert_contains('#7', $body['subscription_notice']);
	pg_assert_same(null, call(array(array(1, 'Ayşe')))[1]['subscription_id'], 'the same call again corrects nothing');
}

function test_api_order_answers_the_same_call_twice_changes_nothing()
{
	shop();
	$rich = '<p>Hi <script>alert(1)</script><a href="' . api_order_answers_base() . 'us" onclick="x()">us</a></p>';
	$answers = array(array(1, 'Ayşe'), array(2, 'Back'), array(2, 'Front'), array(3, '2026-06-05'), array(5, $rich));
	$was = array(array(1, 'Ayse'), array(2, 'Front'), array(3, '2026-12-31'));

	pg_assert_same(4, call($answers, $was)[1]['changed']);
	pg_assert_same(0, call($answers, $was)[1]['changed']);
	pg_assert_same(1, count(State::$audit));
	pg_assert_same(array('2026-06-05'), stored(3));
	pg_assert_false(strpos(stored(5)[0], 'script'), 'filtered as a visitor\'s');
	pg_assert_contains('href="{path}us"', stored(5)[0]);
}

function test_api_order_answers_what_was_read_is_sent_back_as_no_change()
{
	shop();
	$now = array();

	foreach (api_order_item_answers(1)[10] as $answer) {
		if (($answer['unit'] === 2) && ($answer['file'] === null) && ($answer['field_id'] !== 6)) {
			$now[] = array($answer['field_id'], $answer['value']);
		}
	}

	pg_assert_same(6, count($now));
	pg_assert_same(0, call($now, $now)[1]['changed'], 'a stored choice no longer in the list too');
}

function test_api_order_answers_a_change_in_between_is_refused_with_the_present_text()
{
	shop();
	db_q("UPDATE form_data SET data = 'Ayla' WHERE form_field_id = 1 AND quantity_number = 2");
	$answer = call(array(array(1, 'Ayşe'), array(2, 'Back')), array(array(1, 'Ayse'), array(2, 'Front')));

	pg_assert_same('409 answer_changed answers_was', code($answer));
	pg_assert_contains('Ayla', $answer[1]['message']);
	pg_assert_same(array('Ayla'), stored(1));
	pg_assert_same(array('Front'), stored(2), 'all or none');
	pg_assert_same('409 answer_changed answers_was', code(call(array(array(1, 'Ayse')), array(array(1, 'Ayse')))), 'the text it read, put back over the other one');

	pg_assert_same(1, call(array(array(1, 'Ayşe')))[1]['changed'], 'nothing read, nothing compared');
}

function test_api_order_answers_one_wrong_answer_writes_none()
{
	shop();
	$answer = call(array(array(2, 'Back'), array(1, ''), array(4, 'Green')));

	pg_assert_same('422 validation_failed answers', code($answer));
	pg_assert_same(array('answers[1]', 'answers[2]'), array_column($answer[1]['errors'], 'field'));
	pg_assert_same(array('Front'), stored(2));
	pg_assert_same(array(), State::$audit);

	// The second row of the group cannot be written: the first goes back too.
	State::$refuse_insert = true;
	pg_assert_same('500 server_error ', code(call(array(array(1, 'Ayşe'), array(2, 'Front'), array(2, 'Back')))));
	pg_assert_same(array('Ayse'), stored(1));
	pg_assert_same(array(), State::$audit);
}

function test_api_order_answers_values_that_are_refused()
{
	shop();
	$refused = '422 validation_failed answers';

	foreach (array(array(1, 'ŞŞŞŞŞŞŞŞŞŞŞ'), array(3, '2026-02-30'), array(3, '05/06/2026'), array(3, '05.06.2026'), array(2, 'Top'), array(99, 'x'), array('1x', 'x'), array(1, array('x')), array(1, true)) as $pair) {
		pg_assert_same($refused, code(call(array($pair))), json_encode($pair));
	}

	pg_assert_same($refused, code(call(array(array(1, 'a'), array(1, 'b')))), 'one answer sent twice');
	pg_assert_same($refused, code(call(array())));
	pg_assert_same($refused, code(call(array(), array(), array('answers' => array(array('field_id' => 7))))), 'no value is not an empty one');
	pg_assert_same('422 validation_failed answers_was', code(call(array(array(1, 'a')), array(array(99, 'x')))));
	pg_assert_same('409 answer_is_file answers', code(call(array(array(1, 'Ayşe'), array(6, 'x.jpg')))));
	pg_assert_same(array('Ayse'), stored(1));
	pg_assert_same(1, call(array(array(1, 'ŞŞŞŞŞŞŞŞŞŞ')))[1]['changed'], 'ten letters, twenty bytes');
}

function test_api_order_answers_values_that_are_taken()
{
	shop();
	pg_assert_same(3, call(array(array(2, 'Back, Front'), array(3, ''), array(7, null)))[1]['changed']);
	pg_assert_same(2, count(stored(2)), 'choices joined as they are read');
	pg_assert_same(array(''), stored(3));
	pg_assert_same(array(''), stored(7), 'a field deleted since');
	call(array(array(2, '')));
	pg_assert_same(array(''), stored(2), 'the question stays on the order');
}

function test_api_order_answers_which_line_and_piece()
{
	shop();
	$name = array(array(1, 'Ayşe'));

	pg_assert_same('404 not_found ', code(call($name, array(), array('id' => 8))));
	pg_assert_same('422 validation_failed order_item_id', code(call($name, array(), array('order_item_id' => 20))), 'a line of another order');
	pg_assert_same('422 validation_failed unit', code(call($name, array(), array('unit' => 4))));
	pg_assert_same('422 validation_failed unit', code(call($name, array(), array('unit' => null))), 'three forms, none named');
	pg_assert_same(1, call($name, array(), array('id' => 2, 'order_item_id' => 20, 'unit' => null))[1]['changed'], 'one form needs no unit');
}

function test_api_order_answers_the_states_that_close_it()
{
	$name = array(array(1, 'Ayşe'));

	foreach (array(array('incomplete', 0, 3, '409 order_incomplete '), array('cancelled', 0, 3, '409 order_cancelled '), array('complete', 2, 1, '409 piece_not_waiting '), array('complete', 3, 0, '409 piece_not_waiting ')) as $case) {
		shop($case[0], $case[1], $case[2]);
		$unit = api_order_answers_correctable_unit(2);
		pg_assert_same($case[3], code(call($name)));
		pg_assert_same(array(false, trim(substr($case[3], 4))), array($unit['changeable'], $unit['reason']), 'the read says the same');
		pg_assert_true($unit['reason_text'] !== '');
	}

	shop('exported', 1, 2);
	pg_assert_same(array(array(1, false), array(2, true), array(3, true)), array_map(function ($unit) {
		return array($unit['unit'], $unit['changeable']);
	}, api_order_answers_correctable(1, array(10))[10]['units']));
	pg_assert_same(1, call($name)[1]['changed']);

	shop();
	State::$busy = true;
	pg_assert_same('409 order_busy ', code(call($name)));
	pg_assert_same(array('Ayse'), stored(1));
}

function test_api_order_answers_a_dry_run_checks_and_writes_nothing()
{
	shop();
	State::$dry = true;
	list($status, $body) = call(array(array(1, 'Ayşe'), array(2, 'Front')), array(array(1, 'Ayse')));

	pg_assert_same(array(200, 1, array(1)), array($status, $body['detail']['changed'], $body['detail']['field_ids']));
	State::$subscription = 7;
	pg_assert_same(7, call(array(array(1, 'Ayşe')))[1]['detail']['subscription_id']);
	pg_assert_same('409 answer_changed answers_was', code(call(array(array(1, 'Ayşe')), array(array(1, 'Other')))));
	pg_assert_same('422 validation_failed answers', code(call(array(array(1, '')))));
	pg_assert_same(array('Ayse'), stored(1));
	pg_assert_same(array(array(), array()), array(State::$audit, State::$log));
}

function test_api_order_answers_the_read_says_what_each_field_takes()
{
	shop();
	$fields = array_column(api_order_answers_correctable(1, array(10))[10]['fields'], null, 'field_id');

	pg_assert_same(array(1, 2, 3, 4, 5, 6, 7), array_keys($fields), 'each once, in the form\'s order');
	pg_assert_same(array('field_id' => 1, 'label' => 'Text', 'type' => 'text box', 'required' => true, 'multiple' => false, 'rich_text' => false, 'format' => null, 'max_length' => 10, 'options' => array(), 'changeable' => true), $fields[1]);
	pg_assert_same(array('Front', 'Back'), array_column($fields[2]['options'], 'value'));
	pg_assert_true($fields[2]['multiple']);
	pg_assert_same('YYYY-MM-DD', $fields[3]['format']);
	pg_assert_true($fields[5]['rich_text']);
	pg_assert_false($fields[6]['changeable']);
	pg_assert_true($fields[7]['changeable']);
	pg_assert_same(array(), api_order_answers_correctable(1, array()));

	db_q("DELETE FROM form_data WHERE form_field_id <> 6");
	pg_assert_same('answer_is_file', api_order_answers_correctable_unit(1)['reason'], 'nothing but a file');
}

function test_api_order_answers_the_route_asks_what_the_other_order_writes_ask()
{
	$routes = array_column(api_schema(), null, 'id');
	$route = $routes['orders.answers.update'];

	foreach (array('scope', 'method', 'dry_run') as $key) {
		pg_assert_same($routes['orders.ship'][$key], $route[$key]);
	}

	pg_assert_true(is_callable($route['handler']));
	pg_assert_same(array_keys(api_order_answers_present(1, 2, 3, 0, array())), array_keys(api_order_answers_schema()));

	$line = api_order_schema()['items'][0];
	pg_assert_same(array_keys($line['answer_units'][0]), array_keys(api_order_answer_unit_schema()));
	pg_assert_true(isset($line['answer_fields'][0]['options']));

	foreach (array('order_incomplete', 'order_cancelled', 'piece_not_waiting', 'answer_is_file', 'answer_changed', 'order_busy') as $code) {
		pg_assert_contains($code, $route['description']);
		pg_assert_contains('409 ' . $code, $route['details']);
	}
}
