<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the answers a subscription's next order carries, as the shop sees
 * them (includes/fn/subscription_answers.php): on the subscription's page, in
 * GET /subscriptions/{id}, and in what a correction on one of its orders says
 * when the next order does not take it over. The queries run over an SQLite
 * shop of their own, tests/helpers/subscription_answers_run.php.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

if (!defined('PG_API_PANEL')) {
	define('PG_API_PANEL', true);
}

if (is_file(PG_FUNCTIONS_DIR . '/includes/fn/subscription_answers.php')) {
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/subscription_answers.php');
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_line_answers.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/resources/customers.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/resources/orders.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/resources/subscriptions.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/resources/order_answers.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/schema.php');

function subscription_answers_test_run()
{
	static $got = null;

	if ($got === null) {
		$output = (string) shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/subscription_answers_run.php') . ' 2>&1');
		$got = json_decode($output, true);
		pg_assert_true(is_array($got), 'ran: ' . substr($output, 0, 600));
	}

	return $got;
}

// A number plate changed in My Account alone: the page shows the new one
// while the first order keeps the one it was sold with.
function test_subscription_answers_are_the_ones_the_next_order_carries()
{
	if (!in_array('sqlite', PDO::getAvailableDrivers(), true)) {
		return;
	}

	$got = subscription_answers_test_run();

	pg_assert_same(array('35 OLD 111', 'photo.jpg'), $got['rows'][1], 'no answers of its own: the first order\'s, with its file');
	pg_assert_same(array('35 NEW 777'), $got['rows'][2], 'its own');
	pg_assert_same(array(), $got['rows'][3], 'its own are none');
	pg_assert_same(array('35 OLD 111', 'photo.jpg'), $got['rows']['old'], 'before the upgrade');
	pg_assert_same('Number plate:', $got['label'], 'the question of an own answer');
}

// Which corrections the next order does not take over.
function test_subscription_answers_a_correction_the_next_order_leaves_out()
{
	if (!in_array('sqlite', PDO::getAvailableDrivers(), true)) {
		return;
	}

	$left = subscription_answers_test_run()['left'];

	pg_assert_same(0, $left['first line, no own answers'], 'the next order reads the corrected line');
	pg_assert_same(2, $left['first line, own answers']);
	pg_assert_same(1, $left['renewal, no own answers'], 'the first order\'s are taken again');
	pg_assert_same(2, $left['renewal, own answers']);
	pg_assert_same(0, $left['renewal, already so'], 'the subscription holds that answer already');
	pg_assert_same(0, $left['renewal, another question'], 'one the subscription does not ask');
	pg_assert_same(0, $left['cancelled'], 'no next order');
	pg_assert_same(0, $left['last payment taken'], 'no next order either');
	pg_assert_same(0, $left['another order'], 'an order of no subscription');
	pg_assert_same(0, $left['nothing changed']);
	pg_assert_same(0, $left['no table'], 'before the upgrade');
}

// subscriptions.order_item_id has no index, order_id has one.
function test_subscription_answers_ask_by_the_order_and_the_line()
{
	if (!in_array('sqlite', PDO::getAvailableDrivers(), true)) {
		return;
	}

	$asked = subscription_answers_test_run()['asked'];

	pg_assert_same(1, count($asked['first']), 'the renewals are not asked about a line with a subscription of its own');
	pg_assert_contains("(s.order_id = '102') AND (s.order_item_id = '202')", $asked['first'][0]);
	pg_assert_same(2, count($asked['renewal']));
	pg_assert_contains('(s.id IN (2))', $asked['renewal'][1], 'a renewal\'s subscription is named by its id');
}

function test_subscription_answers_differ_by_the_field_or_by_its_name()
{
	$now = array(
		array('field_id' => 5, 'name' => 'plate', 'data' => 'A', 'unit' => 1),
		array('field_id' => 6, 'name' => 'days', 'data' => 'Mon', 'unit' => 2),
		array('field_id' => 6, 'name' => 'days', 'data' => 'Tue', 'unit' => 2),
	);

	pg_assert_true(pg_subscription_answers_differ($now, 1, array(5 => 'plate'), array(5 => array('B'))));
	pg_assert_false(pg_subscription_answers_differ($now, 1, array(5 => 'plate'), array(5 => array('A'))));
	pg_assert_true(pg_subscription_answers_differ($now, 1, array(15 => 'Plate'), array(15 => array('B'))), 'the product before, asked the same');
	pg_assert_false(pg_subscription_answers_differ($now, 2, array(5 => 'plate'), array(5 => array('B'))), 'a piece the subscription has no more');
	pg_assert_false(pg_subscription_answers_differ($now, 2, array(6 => 'days'), array(6 => array('Tue', 'Mon'))), 'the same choices');
	pg_assert_true(pg_subscription_answers_differ($now, 2, array(6 => 'days'), array(6 => array('Tue'))));
	pg_assert_false(pg_subscription_answers_differ($now, 1, array(9 => ''), array(9 => array('B'))));
	pg_assert_true(pg_subscription_answers_differ(array(array('field_id' => 5, 'name' => 'plate', 'data' => 'A', 'unit' => 0)), 1, array(5 => 'plate'), array(5 => array(''))), 'emptied');
}

function test_subscription_answers_are_drawn_a_piece_at_a_time()
{
	$row = function ($unit, $data, array $more = array()) {
		return $more + array('order_item_id' => 9, 'part_product_id' => 0, 'part_code' => null, 'part_title' => '', 'quantity_number' => $unit, 'form_field_id' => 5,
			'name' => 'plate', 'label' => 'Number plate:', 'data' => $data, 'type' => 'standard', 'file_id' => 0, 'file_name' => null, 'file_given' => null);
	};

	$html = pg_subscription_answers_html(array($row(1, '35 <b>A</b>')));
	pg_assert_contains('Number plate: ', $html);
	pg_assert_contains('35 &lt;b&gt;A&lt;/b&gt;', $html, 'typed by the customer, never markup');
	pg_assert_false(strpos($html, '(1/1)') !== false, 'one piece needs no number');

	$html = pg_subscription_answers_html(array($row(1, 'A'), $row(2, 'B'), $row(2, 'C')));
	pg_assert_contains('(2 of 2)', str_replace('(2/2)', '(2 of 2)', $html));
	pg_assert_contains('B, C', $html, 'the choices of one question');

	pg_assert_contains('Mug', pg_subscription_answers_html(array($row(1, 'A', array('part_product_id' => 4, 'part_code' => 'MUG', 'part_title' => 'Mug')))), 'a product of the set');
	pg_assert_same('', pg_subscription_answers_html(array()));
}

function test_subscription_answers_the_saved_correction_says_so()
{
	$notice = pg_subscription_answers_left_text(7);

	pg_assert_same('This correction holds for this order alone: the next orders of subscription #7 keep the earlier answers. Change them on the subscription\'s page too.', $notice);
	pg_assert_same('', pg_subscription_answers_left_text(0));

	$html = pg_subscription_answers_left_html(7, true);
	pg_assert_contains('href="view_subscriptions.php?id=7"', $html);
	pg_assert_false(strpos(pg_subscription_answers_left_html(7, false), 'href') !== false, 'a screen that is closed is not led to');
	pg_assert_same('', pg_subscription_answers_left_html(0, true));

	$screen = pg_test_read_source(PG_FUNCTIONS_DIR . '/edit_order_answers.php');
	pg_assert_contains('pg_subscription_answers_left($order_id, $item_id, $piece, $saved[\'fields\'], $saved[\'changes\'])', $screen);
	pg_assert_contains('pg_subscription_answers_rows(', pg_test_read_source(PG_FUNCTIONS_DIR . '/view_subscriptions.php'));
}

// The answer of the correction, and the subscription read alone.
function test_subscription_answers_in_the_api()
{
	$answer = api_order_answers_present(1, 2, 1, 1, array(), '1001', 7);
	pg_assert_same(7, $answer['subscription_id']);
	pg_assert_contains('#7', $answer['subscription_notice']);

	$answer = api_order_answers_present(1, 2, 1, 1, array(), '1001');
	pg_assert_same(null, $answer['subscription_id']);
	pg_assert_same(null, $answer['subscription_notice']);
	pg_assert_same(array_keys($answer), array_keys(api_order_answers_schema()));

	$rows = array(array('order_item_id' => 9, 'part_product_id' => 0, 'part_code' => null, 'part_title' => '', 'quantity_number' => 1, 'form_field_id' => 5,
		'name' => 'plate', 'label' => 'Number plate:', 'data' => '35 NEW 777', 'type' => 'standard', 'file_id' => 0, 'file_name' => null, 'file_size' => null, 'file_type' => null));

	pg_assert_same(null, api_subscription_answers($rows, false), 'a key without orders:read reads no order data');
	pg_assert_same(array(), api_subscription_answers(array(), true));

	$answers = api_subscription_answers($rows, true);
	pg_assert_same(array('35 NEW 777'), array_column($answers, 'value'));
	pg_assert_same(array_keys(api_order_answer_schema()), array_keys($answers[0]));

	$routes = array_column(api_schema(), null, 'id');
	pg_assert_same('SubscriptionDetail', $routes['subscriptions.get']['returns']);
	pg_assert_same('Subscription', $routes['subscriptions.list']['returns']['list'], 'the list stays as it is');
	pg_assert_same(array_merge(array_keys(api_subscription_schema()), array('answers')), array_keys(api_subscription_detail_schema()));
}
