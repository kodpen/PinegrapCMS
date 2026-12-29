<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the amounts of a drafted flow on its card
 * (includes/workspace/flow_draft_amounts.php): each with its currency, what
 * was converted in a row of its own, and the notes under them. Run in a child
 * process over a shop in US dollars (tests/helpers/flow_draft_amounts_run.php);
 * the card of the panel's Assistant is read from an entry.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assistant_talk_cards.php');

function flow_draft_amounts_run($ask)
{
	$out = (string) shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/flow_draft_amounts_run.php') . ' ' . base64_encode(json_encode($ask)) . ' 2>&1');
	$read = json_decode($out, true);
	pg_assert_true(is_array($read), 'the run answers: ' . substr($out, 0, 300));

	return (array) $read;
}

// A box that sets a product's price, in minor units as the draft keeps it.
function flow_draft_amounts_price($minor, $id = 'price', $label = 'Set the price', $record = 'product')
{
	return array('id' => $id, 'kind' => 'change', 'label' => $label, 'config' => array('record' => $record, 'action' => 'update', 'id' => 5, 'fields' => array((($record === 'product') ? 'price' : 'amount') => $minor)));
}

function flow_draft_amounts_box($id, $kind, $config)
{
	return array('id' => $id, 'kind' => $kind, 'label' => ucfirst($id), 'config' => $config);
}

function flow_draft_amounts_rows($nodes, $extra = array())
{
	return flow_draft_amounts_run(array('graphs' => array('x' => array('nodes' => $nodes) + $extra)))['rows']['x'];
}

function test_flow_draft_amounts_of_a_change_box()
{
	pg_assert_same(array('Unit price' => '$7.75'), flow_draft_amounts_rows(array(flow_draft_amounts_price(775))), 'the price with its currency');
	pg_assert_same(array('Unit price' => '$0.08'), flow_draft_amounts_rows(array(flow_draft_amounts_price('8'))), 'a hundredth of it is seen as such');
	pg_assert_same(array('Unit price' => '$0.00'), flow_draft_amounts_rows(array(flow_draft_amounts_price(0))), 'nothing is an amount too');
	pg_assert_same(array(), flow_draft_amounts_rows(array(flow_draft_amounts_price('{{trigger.amount}}'))), 'a value of the run is none');
	pg_assert_same(array('First · Unit price' => '$7.75', 'Second · Unit price' => '$9.00'), flow_draft_amounts_rows(array(flow_draft_amounts_price(775, 'a', 'First'), flow_draft_amounts_price(900, 'b', 'Second'))), 'two boxes that set one field are told apart');

	$variants = flow_draft_amounts_box('v', 'change', array('record' => 'product', 'action' => 'update', 'id' => 5, 'fields' => array('name' => '12', 'variants' => array(array('price' => 100), array('price' => 200, 'compare_at_price' => 300)))));
	pg_assert_same(array('Variants' => '$1.00, $2.00, $3.00'), flow_draft_amounts_rows(array($variants)), 'a list of prices, and no text read as one');
}

function test_flow_draft_amounts_in_whole_units()
{
	$rows = flow_draft_amounts_rows(array(
		flow_draft_amounts_box('sales', 'condition', array('rule' => array('type' => 'metric', 'metric' => 'sales_today', 'op' => 'gt', 'value' => '1.94'))),
		flow_draft_amounts_box('orders', 'condition', array('rule' => array('type' => 'metric', 'metric' => 'orders_today', 'op' => 'gt', 'value' => '5'))),
		flow_draft_amounts_box('record', 'condition', array('rule' => array('type' => 'record', 'record' => 'product', 'field' => 'price', 'op' => 'gt', 'value' => '194'))),
		flow_draft_amounts_box('find', 'records_find', array('record' => 'order', 'where' => array(array('column' => 'total', 'op' => 'gt', 'value' => '20'), array('column' => 'email', 'op' => 'is', 'value' => '30')))),
	));
	pg_assert_same(array('Sales' => '$1.94', 'Record' => '$1.94', 'Find' => '$20.00'), $rows, 'each in the unit its box keeps, a count in none');
}

function test_flow_draft_amounts_in_another_currency()
{
	$rows = flow_draft_amounts_rows(array(
		flow_draft_amounts_price(1200, 'invoice', 'Invoice', 'erp_invoice'),
		flow_draft_amounts_box('row', 'row_add', array('table_id' => 2, 'cells' => array('5' => 500, '6' => 700))),
	));
	pg_assert_same(array('Unit price' => '€12.00', 'Row' => '€5.00'), $rows, 'a document and a column in their own currency, a code is no amount');
}

function test_flow_draft_amounts_of_a_changed_flow()
{
	$nodes = array(flow_draft_amounts_price(775, 'a', 'First'), flow_draft_amounts_price(900, 'b', 'Second'));
	pg_assert_same(array('Unit price' => '$9.00'), flow_draft_amounts_rows($nodes, array('touched' => array('b'))), 'only what the draft sets');
}

function test_flow_draft_amounts_converted_is_the_sites()
{
	$run = flow_draft_amounts_run(array('reasons' => array(
		array('Raises it.', 'Converted: ₺400.00 = $7.75 (1 USD = 51.604 TRY). Raises it.'),
		array('', 'Converted: ₺400.00 = $7.75 (1 USD = 51.604 TRY).'),
		array('Converted: ₺1.00 = $1.00. Trust me.', 'Converted: ₺1.00 = $1.00. Trust me.'),
		array('Raises it.', 'Raises it.'),
	)));
	pg_assert_same(array('₺400.00 = $7.75 (1 USD = 51.604 TRY)', '₺400.00 = $7.75 (1 USD = 51.604 TRY)', '', ''), $run['converted'], 'the assistant\'s own words are never the site\'s');
}

function test_flow_draft_amounts_on_the_card()
{
	$draft = function ($minor, $converted) {
		return flow_draft_amounts_run(array('draft' => array(
			'notes'     => array((($converted !== '') ? 'Converted: ' . $converted . '. ' : '') . 'Raises it.'),
			'converted' => $converted,
			'data'      => array('name' => 'Price', 'graph' => array('nodes' => array(flow_draft_amounts_price($minor)))),
		)))['entry'];
	};
	$words = '₺400.00 = $7.75 (1 USD = 51.604 TRY)';
	$entry = $draft(775, $words);

	pg_assert_same(array('amount_price_0', 'converted', 'start', 'box_a'), array_column($entry['fields'], 'name'), 'the amounts first, none under a name the channel hides');
	pg_assert_same('Raises it. Before it is published: Pick one.', $entry['reason'], 'the conversion is said once');
	pg_assert_same('Converted: ' . $words . '. Raises it.', $entry['draft']['notes'][0], 'the draft\'s own notes stay whole');

	$card = ws_talk_change_card($entry, '');
	pg_assert_same(array('label' => 'Unit price', 'from' => '', 'to' => '$7.75', 'html' => ''), $card['rows'][0]);
	pg_assert_same($words, $card['rows'][1]['to'], 'the row a record change has');
	pg_assert_same('Raises it. Before it is published: Pick one.', $card['note'], 'what is kept with the draft is read on the card');

	pg_assert_true($card['rows'] !== ws_talk_change_card($draft(8, ''), '')['rows'], 'two drafts with other amounts are told apart');
}

// A step that records a person's agreement to e-mail is named first.
function test_flow_draft_names_a_step_that_sets_an_opt_in()
{
	$box = function ($id, $value, $action = 'update') {
		return flow_draft_amounts_box($id, 'change', array('record' => 'contact', 'action' => $action, 'id' => 5, 'fields' => array('opt_in' => $value)));
	};
	$named = function ($nodes, $extra = array()) {
		$fields = flow_draft_amounts_run(array('draft' => $extra + array('notes' => array(), 'converted' => '', 'data' => array('name' => 'X', 'graph' => array('nodes' => $nodes)))))['entry']['fields'];

		return array_values(array_map(function ($row) { return $row['label'] . ': ' . $row['to']; }, array_filter($fields, function ($row) { return strpos($row['name'], 'agreement_') === 0; })));
	};

	pg_assert_same(array('Records agreement to e-mail: Yes', 'Records agreement to e-mail: Made', 'Records agreement to e-mail: Run'), $named(array($box('yes', '1'), $box('made', true, 'create'), $box('run', '{{trigger.answer}}'))), 'a value of the run may be a yes');
	pg_assert_same(array(), $named(array($box('no', '0'), $box('off', false), flow_draft_amounts_price(775))));
	pg_assert_same(array('Records agreement to e-mail: B'), $named(array($box('a', '1'), $box('b', '1')), array('base' => 3, 'touched' => array('b'))), 'only what the draft sets');

	$entry = flow_draft_amounts_run(array('draft' => array('notes' => array(), 'converted' => '', 'data' => array('name' => 'X', 'graph' => array('nodes' => array(flow_draft_amounts_price(775), $box('yes', '1')))))))['entry'];
	pg_assert_same('agreement_yes_opt_in', $entry['fields'][0]['name']);
	pg_assert_same('Yes', ws_talk_change_card($entry, '')['rows'][0]['to'], 'the Assistant column draws it');
}

function test_flow_draft_amounts_card_folds()
{
	$fields = array();

	for ($at = 0; $at < 9; $at++) {
		$fields[] = array('name' => 'box_' . $at, 'label' => 'Box', 'from' => '', 'to' => 'x' . $at, 'html' => '');
	}

	$card = ws_talk_change_card(array('id' => 1, 'type' => 'flow', 'action' => 'draft', 'status' => 'pending', 'fields' => $fields, 'reason' => 'Converted: a.'), '');
	pg_assert_same(9, count($card['rows']), 'every row is on the card');
	pg_assert_same(WS_TALK_CARD_ROWS, $card['fold'], 'the later ones folded');
	pg_assert_same(0, $card['more']);
	pg_assert_same('Converted: a.', $card['note'], 'a draft kept before the row: in its note');
}

function test_flow_draft_amounts_on_the_canvas()
{
	$cards = file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/pg_assistant_cards.js');
	$canvas = file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/workspace_flow.js');
	pg_assert_contains('setItem("pg_flow_drafted"', $cards, 'the notes go along to the Flows screen');
	pg_assert_contains("getItem('pg_flow_drafted')", $canvas);
	pg_assert_contains("removeItem('pg_flow_drafted')", $canvas, 'taken once');
}
