<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the screens of an order's delivery notes
 * (includes/erp/waybill_addresses.php): which address still needs one, what
 * the documents card's two delivery steps say, and which address New
 * Delivery Note fills or asks for.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/erp/accounts.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/waybills.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/order_bridge.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/order_flow.php');

function _erp_waybill_addresses_recipients($count = 3)
{
	$recipients = array();

	foreach (array(array(11, 'Ayşe', 'İstanbul'), array(12, 'Mehmet', 'İzmir'), array(13, 'Can', 'Bursa'), array(14, 'Ece', 'Ankara')) as $row) {
		$recipients[] = array('id' => (string) $row[0], 'ship_to_name' => $row[1], 'first_name' => $row[1], 'last_name' => 'Ak', 'company' => '',
			'address_1' => 'Lale Sk 1', 'address_2' => '', 'district' => '', 'city' => $row[2], 'state' => '', 'zip_code' => '', 'country' => 'TR');
	}

	return array_slice($recipients, 0, $count);
}

function _erp_waybill_addresses_items(array $ship_to_ids)
{
	$items = array();

	foreach ($ship_to_ids as $i => $ship_to_id) {
		$items[] = array('product_id' => $i + 1, 'ship_to_id' => (string) $ship_to_id, 'product_name' => 'Mug ' . $i, 'short_description' => '', 'quantity' => 1);
	}

	return $items;
}

function _erp_waybill_addresses_note($id, $ship_to_id, $external_id = '')
{
	return array('id' => (string) $id, 'full_number' => 'PGFS' . $id, 'status' => 'issued', 'ship_to_id' => (string) $ship_to_id,
		'carrier_title' => '', 'edoc_external_id' => $external_id);
}

function _erp_waybill_addresses_three(array $waybills)
{
	return erp_waybill_addresses(_erp_waybill_addresses_items(array(11, 12, 12, 13)), _erp_waybill_addresses_recipients(), $waybills);
}

function _erp_waybill_addresses_ready_step()
{
	return array('label' => 'Delivery Note', 'state' => 'ready', 'title' => '', 'facts' => array(), 'action' => 'waybill', 'reason' => 'One note.',
		'links' => array(array('label' => 'Write it on the form', 'url' => 'add_erp_waybill.php?order_id=5')));
}

// Three addresses with none, one and all noted.
function test_erp_waybill_addresses_of_three()
{
	$read = _erp_waybill_addresses_three(array());
	pg_assert_same(true, $read['several']);
	pg_assert_same(array(11, 12, 13), array_column($read['rows'], 'ship_to_id'));
	pg_assert_same(array(1, 2, 1), array_column($read['rows'], 'lines'));
	pg_assert_same('Ayşe Ak', $read['rows'][0]['title']);
	pg_assert_same(array(11, 12, 13), $read['missing']);
	pg_assert_same(null, $read['waybill']);

	$read = _erp_waybill_addresses_three(array(_erp_waybill_addresses_note(1, 11)));
	pg_assert_same(array(12, 13), $read['missing']);
	pg_assert_same('PGFS1', $read['rows'][0]['waybill']['full_number']);
	pg_assert_same(null, $read['rows'][1]['waybill']);

	$read = _erp_waybill_addresses_three(array(_erp_waybill_addresses_note(1, 11), _erp_waybill_addresses_note(2, 13), _erp_waybill_addresses_note(3, 12)));
	pg_assert_same(array(), $read['missing']);
	pg_assert_same('PGFS3', $read['rows'][1]['waybill']['full_number']);
}

// An address whose goods are on pre-order and not out yet is not the one to
// write first, and its row says what it waits for. Its note can be written.
function test_erp_waybill_addresses_preorder_last()
{
	$waits = array(11 => '2027-03-20');
	$read = erp_waybill_addresses(_erp_waybill_addresses_items(array(11, 12, 13)), _erp_waybill_addresses_recipients(), array(), array(), $waits);
	pg_assert_same(array(12, 13, 11), $read['missing'], 'those that can go now first');
	pg_assert_same(array(11, 12, 13), array_column($read['rows'], 'ship_to_id'), 'the rows stay in order');

	$step = erp_waybill_addresses_step(_erp_waybill_addresses_ready_step(), $read, true);
	pg_assert_same('waybill:12', $step['action']);
	pg_assert_contains('Mehmet', $step['reason']);
	pg_assert_contains('Pre-order, ships from', $step['rows'][0]['missing']);
	pg_assert_same('No delivery note yet', $step['rows'][1]['missing']);
	pg_assert_contains('Pre-order, ships from', erp_waybill_address_choices($read, 'add_erp_waybill.php?order_id=5'));

	$read = erp_waybill_addresses(_erp_waybill_addresses_items(array(11, 12)), _erp_waybill_addresses_recipients(2), array(_erp_waybill_addresses_note(1, 12)), array(), $waits);
	$step = erp_waybill_addresses_step(_erp_waybill_addresses_ready_step(), $read, true);
	pg_assert_same('waybill:11', $step['action'], 'still offered when it is the only one left');
	pg_assert_contains('Pre-order, ships from', $step['reason'], 'and says what it waits for');
}

// The address is asked for from outside the lines: inside them order_items is
// the condition's own table, and every address would answer for the others.
function test_erp_waybill_addresses_preorder_query()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/erp/waybill_addresses.php');
	$reader = substr($source, (int) strpos($source, 'function erp_waybill_addresses_preorder('), 2000);
	pg_assert_contains('INNER JOIN order_items ON order_items.ship_to_id = ship_tos.id', $reader);
	pg_assert_contains('pg_preorder_address_waits_sql($today, $active) ', $reader);
}

// An address no goods go to is not one that waits for a note.
function test_erp_waybill_addresses_without_goods()
{
	$read = erp_waybill_addresses(_erp_waybill_addresses_items(array(11, 13, 0)), _erp_waybill_addresses_recipients(4), array());
	pg_assert_same(array(11, 13), array_column($read['rows'], 'ship_to_id'));

	$read = erp_waybill_addresses(_erp_waybill_addresses_items(array(12)), _erp_waybill_addresses_recipients(), array());
	pg_assert_same(false, $read['several'], 'goods to one of three');
	pg_assert_same(null, $read['waybill']);
}

// A donation is no goods: the address only it is bound to waits for no note,
// and the order's one other address takes the order's one note.
function test_erp_waybill_addresses_of_a_donation()
{
	$items = _erp_waybill_addresses_items(array(11, 12));
	$items[0]['product_selection_type'] = 'checkbox';
	$items[1]['product_selection_type'] = 'donation';

	$read = erp_waybill_addresses($items, _erp_waybill_addresses_recipients(2), array());
	pg_assert_same(false, $read['several']);
	pg_assert_same(array(), $read['missing']);

	$read = erp_waybill_addresses($items, _erp_waybill_addresses_recipients(2), array(_erp_waybill_addresses_note(1, 11)));
	pg_assert_same('PGFS1', $read['waybill']['full_number'], 'the goods are noted, nothing is left');

	// The third address has goods: two of three take a note.
	$items[] = array('product_id' => 9, 'ship_to_id' => '13', 'product_name' => 'Mug', 'short_description' => '', 'quantity' => 1, 'product_selection_type' => null);
	$read = erp_waybill_addresses($items, _erp_waybill_addresses_recipients(), array(_erp_waybill_addresses_note(1, 11)));
	pg_assert_same(array(11, 13), array_column($read['rows'], 'ship_to_id'));
	pg_assert_same(array(13), $read['missing'], 'a line without a product is goods');
}

// What the readers ask the database for: without the column a donation is
// goods to erp_waybill_goods().
function test_erp_waybill_addresses_queries_tell_a_donation()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/erp/waybill_addresses.php');
	$many = substr($source, (int) strpos($source, 'function erp_waybill_addresses_read_many('), 3000);
	pg_assert_contains('products.selection_type AS product_selection_type', substr($many, 0, (int) strpos($many, "\n}\n")));

	$open = substr($source, (int) strpos($source, 'function erp_waybill_open_orders('), 4000);
	pg_assert_same(2, substr_count(substr($open, 0, (int) strpos($open, "\n}\n")), 'erp_waybill_goods_line_sql()'), 'every order listed, and the addresses left of a partly noted one');
	pg_assert_contains("products.selection_type = 'donation'", erp_waybill_goods_line_sql());

	$invoice = (string) file_get_contents(PG_FUNCTIONS_DIR . '/edit_erp_invoice.php');
	pg_assert_contains('$waybill_read = ', $invoice);
	pg_assert_contains("(\$waybill_read['code'] ?? '') !== 'no_goods'", $invoice, 'the invoice offers no note either');
	pg_assert_contains("in_array(\$waybill_read['code'] ?? '', array('proof_waits', 'goods_wait'), true)", $invoice, 'nor for goods that wait: it says why');
}

// An advance order's units are known up to its pre-order day and after it,
// however long ago it was placed: the rough read must not drop it first.
function test_erp_waybill_part_noted_preorder_is_not_too_old()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/preorder.php');

	$sql = erp_waybill_units_part_sql(true);
	pg_assert_contains("order_items.preorder_date >= '" . date('Y-m-d', time() - 90 * 86400) . "'", $sql);
	pg_assert_same(1, preg_match('/orders\.order_date >= (\d+)\)\)/', $sql, $since));
	pg_assert_same(365, (int) round((time() - (int) $since[1]) / 86400));
	pg_assert_same(false, strpos(erp_waybill_units_part_sql(false), 'preorder_date'), 'before the upgrade that adds the day');
}

// One address, and a note written for the whole order before notes were per
// address: read as one note, as before.
function test_erp_waybill_addresses_one_note_for_all()
{
	$read = erp_waybill_addresses(_erp_waybill_addresses_items(array(11)), _erp_waybill_addresses_recipients(1), array(_erp_waybill_addresses_note(1, 11)));
	pg_assert_same(false, $read['several']);
	pg_assert_same('PGFS1', $read['waybill']['full_number']);

	$read = _erp_waybill_addresses_three(array(_erp_waybill_addresses_note(4, 0)));
	pg_assert_same(false, $read['several'], 'the whole order is on paper');
	pg_assert_same('PGFS4', $read['waybill']['full_number']);
	pg_assert_same(array(), $read['missing']);

	$old = _erp_waybill_addresses_note(4, 0);
	unset($old['ship_to_id']);
	pg_assert_same('PGFS4', _erp_waybill_addresses_three(array($old))['waybill']['full_number'], 'before the upgrade');

	$read = erp_waybill_addresses(_erp_waybill_addresses_items(array(0)), array(), array());
	pg_assert_same(false, $read['several'], 'an order without an address');
	pg_assert_same(null, $read['waybill']);

	$read = erp_waybill_addresses(array(), array(), array());
	pg_assert_same(false, $read['several'], 'an order without lines');
}

// The step counts the addresses and writes the first missing one. The action
// names it, so a page left open or a second click cannot write the next.
function test_erp_waybill_addresses_step()
{
	$step = erp_waybill_addresses_step(_erp_waybill_addresses_ready_step(), _erp_waybill_addresses_three(array(_erp_waybill_addresses_note(1, 11))), true);
	pg_assert_same('ready', $step['state']);
	pg_assert_same('1 / 3', $step['title']);
	pg_assert_same('waybill:12', $step['action']);
	pg_assert_same('add_erp_waybill.php?order_id=5&ship_to_id=12', $step['links'][0]['url']);
	pg_assert_same(3, count($step['rows']));
	pg_assert_same('PGFS1', $step['rows'][0]['links'][0]['label']);
	pg_assert_same('No delivery note yet', $step['rows'][1]['missing']);

	$step = erp_waybill_addresses_step(_erp_waybill_addresses_ready_step(), _erp_waybill_addresses_three(array(
		_erp_waybill_addresses_note(1, 11), _erp_waybill_addresses_note(2, 12), _erp_waybill_addresses_note(3, 13))), true);
	pg_assert_same('done', $step['state']);
	pg_assert_same('3 / 3', $step['title']);
	pg_assert_same('', $step['action']);
	pg_assert_same(array(), $step['links']);

	$one = _erp_waybill_addresses_ready_step();
	pg_assert_same($one, erp_waybill_addresses_step($one, erp_waybill_addresses(_erp_waybill_addresses_items(array(11)), _erp_waybill_addresses_recipients(1), array()), true), 'one address');
}

// Nothing more is written for an order that is no finished sale: what was
// written is listed, nothing is called missing.
function test_erp_waybill_addresses_step_of_a_cancelled_order()
{
	$later = array_merge(_erp_waybill_addresses_ready_step(), array('state' => 'later', 'action' => '', 'disabled_action' => 'waybill', 'links' => array()));

	$step = erp_waybill_addresses_step($later, _erp_waybill_addresses_three(array(_erp_waybill_addresses_note(1, 11))), false);
	pg_assert_same('done', $step['state']);
	pg_assert_same(1, count($step['rows']));
	pg_assert_same('', $step['disabled_action']);
	pg_assert_same($later, erp_waybill_addresses_step($later, _erp_waybill_addresses_three(array()), false), 'none written');
}

// Each note is sent by itself: the first unsent one is offered, by its id.
function test_erp_waybill_addresses_send_step()
{
	$later = array('label' => 'e-Delivery Note', 'state' => 'later', 'title' => '', 'facts' => array(), 'action' => '', 'reason' => 'Sent once the delivery note is written.', 'links' => array());

	$step = erp_waybill_addresses_send_step($later, _erp_waybill_addresses_three(array(
		_erp_waybill_addresses_note(1, 11, 'E-1'), _erp_waybill_addresses_note(2, 12))), true, 'Acme');
	pg_assert_same('ready', $step['state']);
	pg_assert_same('ewaybill:2', $step['action']);
	pg_assert_same('1 / 3', $step['title']);
	pg_assert_same(array('', 'Not sent', 'No delivery note yet'), array_column($step['rows'], 'missing'));

	$read = _erp_waybill_addresses_three(array(_erp_waybill_addresses_note(1, 11, 'E-1')));
	pg_assert_same(1, $read['sent']);
	$step = erp_waybill_addresses_send_step($later, $read, true, 'Acme');
	pg_assert_same('later', $step['state'], 'the sent one is not offered again');
	pg_assert_same('', $step['action']);

	$step = erp_waybill_addresses_send_step($later, $read, false, 'Acme');
	pg_assert_same('done', $step['state'], 'a cancelled order: every written note is sent');

	$step = erp_waybill_addresses_send_step($later, _erp_waybill_addresses_three(array(_erp_waybill_addresses_note(1, 11, 'E-1'),
		_erp_waybill_addresses_note(2, 12, 'E-2'), _erp_waybill_addresses_note(3, 13, 'E-3'))), true, 'Acme');
	pg_assert_same('done', $step['state']);
	pg_assert_same('3 / 3', $step['title']);

	$unavailable = array_merge($later, array('state' => 'unavailable', 'reason' => 'Not through its API.'));
	pg_assert_same($unavailable, erp_waybill_addresses_send_step($unavailable, _erp_waybill_addresses_three(array(_erp_waybill_addresses_note(1, 11))), true, 'Acme'));
}

// New Delivery Note: fill the address, ask for it, or open its note.
function test_erp_waybill_address_pick()
{
	$one_noted = _erp_waybill_addresses_three(array(_erp_waybill_addresses_note(1, 11)));

	pg_assert_same('choose', erp_waybill_address_pick($one_noted, 0)['do']);
	pg_assert_same('', erp_waybill_address_pick($one_noted, 0)['error']);
	pg_assert_same(array('fill', 13), array_values(array_slice(erp_waybill_address_pick($one_noted, 13), 0, 2)));
	pg_assert_same('PGFS1', erp_waybill_address_pick($one_noted, 11)['waybill']['full_number'], 'its own note');

	$unknown = erp_waybill_address_pick($one_noted, 99);
	pg_assert_same('choose', $unknown['do']);
	pg_assert_true($unknown['error'] !== '');

	$last = _erp_waybill_addresses_three(array(_erp_waybill_addresses_note(1, 11), _erp_waybill_addresses_note(2, 12)));
	pg_assert_same(array('fill', 13), array_values(array_slice(erp_waybill_address_pick($last, 0), 0, 2)), 'one left: not asked');

	$all = _erp_waybill_addresses_three(array(_erp_waybill_addresses_note(1, 11), _erp_waybill_addresses_note(2, 12), _erp_waybill_addresses_note(3, 13)));
	pg_assert_same('note', erp_waybill_address_pick($all, 0)['do']);

	$whole = _erp_waybill_addresses_three(array(_erp_waybill_addresses_note(4, 0)));
	pg_assert_same('PGFS4', erp_waybill_address_pick($whole, 12)['waybill']['full_number'], 'a note for the whole order');

	$single = erp_waybill_addresses(_erp_waybill_addresses_items(array(11)), _erp_waybill_addresses_recipients(1), array());
	pg_assert_same(array('fill', 0), array_values(array_slice(erp_waybill_address_pick($single, 0), 0, 2)));
}

// The card draws the rows with the button of the first missing address.
function test_erp_order_flow_card_draws_a_row_for_each_address()
{
	if (!function_exists('get_token_field')) {
		return;
	}

	$step = erp_waybill_addresses_step(_erp_waybill_addresses_ready_step(), _erp_waybill_addresses_three(array(_erp_waybill_addresses_note(1, 11))), true);
	$html = erp_order_flow_card(5, array('order' => array('id' => 5), 'steps' => array('waybill' => $step), 'next' => 'waybill'));

	pg_assert_true(strpos($html, 'value="waybill:12"') !== false, 'the button names the address');
	pg_assert_true(strpos($html, 'Issue the Delivery Note') !== false, 'with its words');
	pg_assert_true(strpos($html, 'Mehmet Ak') !== false);
	pg_assert_true(strpos($html, 'edit_erp_waybill.php?id=1') !== false);
}

// The endpoint returns to the card, so its answer is drawn there: at the top
// of the page a refusal was out of sight. Shown once, on its own order.
function test_erp_order_flow_card_draws_the_answer_of_a_step()
{
	if (!function_exists('get_token_field')) {
		return;
	}

	$state = array('order' => array('id' => 5), 'steps' => array('waybill' => _erp_waybill_addresses_ready_step()), 'next' => 'waybill');

	erp_order_flow_answer_keep(5, false, array('Refused <b>'));
	pg_assert_true(strpos(erp_order_flow_card(6, $state), 'Refused') === false, 'another order');

	$html = erp_order_flow_card(5, $state);
	pg_assert_true(strpos($html, 'role="alert"') !== false);
	pg_assert_true(strpos($html, 'Refused &lt;b&gt;') !== false);
	pg_assert_true(strpos($html, 'Refused') < strpos($html, 'list-group-item'), 'above the steps');
	pg_assert_true(strpos(erp_order_flow_card(5, $state), 'Refused') === false, 'once');

	erp_order_flow_answer_keep(5, true, array('One.', 'Two.'));
	$html = erp_order_flow_card(5, $state);
	pg_assert_true((strpos($html, 'role="status"') !== false) && (strpos($html, 'One.') !== false) && (strpos($html, 'Two.') !== false));
}

// Delivery Notes, "Delivery note for an order": an order leaves the list
// only when every address with goods has its open note.
function test_erp_waybill_open_orders_take()
{
	$orders = array();

	foreach (array(1, 2, 3, 4, 5) as $id) {
		$orders[] = array('id' => (string) $id, 'order_number' => (string) (1000 + $id), 'noted' => ($id === 1) ? '0' : '1');
	}

	$reads = array(
		2 => _erp_waybill_addresses_three(array(_erp_waybill_addresses_note(1, 11))),
		3 => _erp_waybill_addresses_three(array(_erp_waybill_addresses_note(1, 11), _erp_waybill_addresses_note(2, 12), _erp_waybill_addresses_note(3, 13))),
		4 => _erp_waybill_addresses_three(array(_erp_waybill_addresses_note(4, 0))),
		5 => erp_waybill_addresses(_erp_waybill_addresses_items(array(11)), _erp_waybill_addresses_recipients(1), array(_erp_waybill_addresses_note(1, 11))),
	);

	$taken = erp_waybill_open_orders_take($orders, $reads);

	pg_assert_same(array('1', '2'), array_column($taken, 'id'), 'none noted and one of three noted');
	pg_assert_same(array(0, 2), array_column($taken, 'addresses_left'));

	pg_assert_same('#1001', erp_waybill_open_order_label($taken[0]), 'the picker\'s own label');
	pg_assert_true(strpos(erp_waybill_open_order_label($taken[1]), '#1002') === 0);
	pg_assert_true(strpos(erp_waybill_open_order_label($taken[1]), '2', 5) !== false, 'how many are left');
}

// An issued invoice of an order of several addresses: the documents card's
// rows, and the way to the first missing one.
function test_erp_waybill_addresses_invoice_card()
{
	$one = _erp_waybill_addresses_three(array(_erp_waybill_addresses_note(1, 11)));
	$card = erp_waybill_addresses_invoice_card($one, 7, true, true);

	pg_assert_true(strpos($card, '1 / 3') !== false);
	pg_assert_true(strpos($card, 'edit_erp_waybill.php?id=1"') !== false, 'the note there is');
	pg_assert_true(strpos($card, 'Mehmet Ak') !== false, 'an address without one');
	pg_assert_true(strpos($card, 'add_erp_waybill.php?invoice_id=7&amp;ship_to_id=12"') !== false, 'the first missing one');

	$card = erp_waybill_addresses_invoice_card($one, 7, true, false);
	pg_assert_true(strpos($card, 'PGFS1') !== false, 'read only: the notes');
	pg_assert_true(strpos($card, 'add_erp_waybill.php') === false, 'read only: no button');

	$card = erp_waybill_addresses_invoice_card($one, 7, false, true);
	pg_assert_true(strpos($card, 'PGFS1') !== false, 'a cancelled order: what was written');
	pg_assert_true(strpos($card, 'Mehmet Ak') === false);
	pg_assert_true(strpos($card, 'add_erp_waybill.php') === false);

	$all = _erp_waybill_addresses_three(array(_erp_waybill_addresses_note(1, 11), _erp_waybill_addresses_note(2, 12), _erp_waybill_addresses_note(3, 13)));
	$card = erp_waybill_addresses_invoice_card($all, 7, true, true);
	pg_assert_true((strpos($card, '3 / 3') !== false) && (strpos($card, 'PGFS3') !== false));
	pg_assert_true(strpos($card, 'add_erp_waybill.php') === false, 'nothing left to write');

	pg_assert_same('', erp_waybill_addresses_invoice_card(_erp_waybill_addresses_three(array()), 7, false, true), 'a cancelled order without a note');
	pg_assert_same('', erp_waybill_addresses_invoice_card(erp_waybill_addresses(_erp_waybill_addresses_items(array(11)), _erp_waybill_addresses_recipients(1), array(_erp_waybill_addresses_note(1, 11))), 7, true, true), 'one address');
}
