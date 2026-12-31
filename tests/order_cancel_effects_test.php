<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for what the order screen's cancel box says a cancel does
 * (pg_order_cancel_effects()) and what a counter sale's Payment card says
 * (pg_order_view_counter_payment()), both in includes/fn/order_view.php.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function _order_cancel_effects_keys(array $effects)
{
	return array_map(function ($effect) {
		return $effect['key'];
	}, $effects);
}

function _order_cancel_effects_text(array $effects, $key)
{
	foreach ($effects as $effect) {
		if ($effect['key'] === $key) {
			return is_array($effect['text']) ? $effect['text']['string'] : $effect['text'];
		}
	}

	return null;
}

function test_order_cancel_effects_bare_order_names_only_the_mail()
{
	$effects = pg_order_cancel_effects(array());
	pg_assert_same(array('mail'), _order_cancel_effects_keys($effects), 'an order with nothing to undo: only the mail line');
	pg_assert_same('No e-mail is sent.', _order_cancel_effects_text($effects, 'mail'), 'no mail by default');

	$effects = pg_order_cancel_effects(array('mails' => true, 'payment' => array('action' => 'none', 'remaining' => 0, 'refunded' => 0)));
	pg_assert_same(array('mail'), _order_cancel_effects_keys($effects), 'a payment with nothing to do gives no line');
	pg_assert_same('The customer gets an e-mail.', _order_cancel_effects_text($effects, 'mail'), 'the customer is mailed');
}

function test_order_cancel_effects_card_part_after_the_payment()
{
	$effects = pg_order_cancel_effects(array(
		'payment' => array('action' => 'manual', 'remaining' => 4000, 'refunded' => 0),
		'card_lines' => array(array('string' => 'gift'), array('string' => 'credit')),
		'credit_offer' => 'EUR 89.50',
		'gift_cards' => 1,
	));
	pg_assert_same(array('payment', 'card_part', 'card_part', 'credit_offer', 'mail', 'gift_cards'), _order_cancel_effects_keys($effects), 'what cards paid, then the offer');
	pg_assert_same(array('EUR 89.50'), $effects[3]['text']['vars'], 'the offer names all that is owed');
}

function test_order_cancel_effects_every_line_in_the_cancel_order()
{
	$effects = pg_order_cancel_effects(array(
		'payment' => array('action' => 'void', 'remaining' => 5000, 'refunded' => 0),
		'driver_label' => 'iyzico',
		'mails' => true,
		'gift_cards' => 2,
		'commissions' => 1,
		'event_places' => 3,
		'stock_lines' => 4,
		'invoice' => 'SAT2026000012',
	));

	pg_assert_same(array('payment', 'mail', 'gift_cards', 'commissions', 'event_places', 'invoice'), _order_cancel_effects_keys($effects), 'each effect once, in the steps\' order; the stock is the box\'s switch');
	pg_assert_same('This will void the payment via {var:1}.', _order_cancel_effects_text($effects, 'payment'), 'a void names the service');
	pg_assert_same(array('iyzico'), $effects[0]['text']['vars'], 'the service is the var');
	pg_assert_same(array(2), $effects[2]['text']['vars'], 'the gift cards are counted');
	pg_assert_same(array('s'), $effects[2]['text']['suffix'], 'two cards: plural');
	pg_assert_same(null, _order_cancel_effects_text($effects, 'stock'), 'no stock line: the switch says it');
	pg_assert_same(array('SAT2026000012'), $effects[5]['text']['vars'], 'the invoice is named');

	foreach ($effects as $effect) {
		pg_assert_true(in_array($effect['tone'], array('secondary', 'warning', 'info'), true), $effect['key'] . ': a known tone');
		pg_assert_true(strpos($effect['icon'], 'bi-') === 0, $effect['key'] . ': a Bootstrap icon');
	}
}

// The document card never offers to cancel an invoice of several orders, so
// the window does not promise it.
function test_order_cancel_effects_an_invoice_of_several_orders()
{
	$own = 'This order has invoice {var:1}. Cancelling the order does not change it: afterwards the order\'s document card offers to cancel the invoice (if it has not been made official) or to issue a return invoice, and then to record the money going back.';
	$alone = pg_order_cancel_effects(array('invoice' => 'SAT2026000012'));
	pg_assert_same($own, _order_cancel_effects_text($alone, 'invoice'), 'the order\'s own invoice');
	pg_assert_same($alone, pg_order_cancel_effects(array('invoice' => 'SAT2026000012', 'invoice_shared' => false)), 'told that it is not shared: the same');

	$shared = pg_order_cancel_effects(array('invoice' => 'SAT2026000012', 'invoice_shared' => true));
	pg_assert_same(_order_cancel_effects_keys($alone), _order_cancel_effects_keys($shared), 'still one line');
	pg_assert_same('This order has invoice {var:1}, which also stands for other orders. Cancelling the order does not change it: afterwards the order\'s document card offers to issue a return invoice, which takes this order\'s lines back, and then to record the money going back.', _order_cancel_effects_text($shared, 'invoice'), 'a shared invoice is only returned');
	pg_assert_same(array('SAT2026000012'), $shared[1]['text']['vars'], 'it is named');

	pg_assert_same(array('mail'), _order_cancel_effects_keys(pg_order_cancel_effects(array('invoice' => '', 'invoice_shared' => true))), 'no number, no line');
}

function test_order_cancel_effects_one_gift_card_is_singular()
{
	$effects = pg_order_cancel_effects(array('gift_cards' => 1));
	pg_assert_same(array(''), $effects[1]['text']['suffix'], 'one card: no plural');
}

function test_order_cancel_effects_payment_lines()
{
	$manual = pg_order_cancel_effects(array('payment' => array('action' => 'manual', 'remaining' => 5000, 'refunded' => 0), 'transfer' => true));
	pg_assert_same('The payment will NOT be refunded automatically. Send the amount back to the customer by bank transfer.', _order_cancel_effects_text($manual, 'payment'), 'a received transfer goes back by transfer');

	// Money taken at the counter: a booking's deposit paid on arrival, a counter sale.
	foreach (array(true, false) as $transfer) {
		$manual = pg_order_cancel_effects(array('payment' => array('action' => 'manual', 'remaining' => 5000, 'refunded' => 0), 'transfer' => $transfer, 'counter' => true));
		pg_assert_same('The payment will NOT be refunded automatically. Give the amount back to the customer.', _order_cancel_effects_text($manual, 'payment'), 'given back at the counter');
		$manual = pg_order_cancel_effects(array('payment' => array('action' => 'manual', 'remaining' => 3000, 'refunded' => 2000), 'transfer' => $transfer, 'counter' => true));
		pg_assert_same('{var:1} of the payment was refunded already. The remaining {var:2} will NOT be refunded automatically. Give it back to the customer.', _order_cancel_effects_text($manual, 'payment'), 'the rest of it');
	}

	$manual = pg_order_cancel_effects(array('payment' => array('action' => 'manual', 'remaining' => 5000, 'refunded' => 0)));
	pg_assert_same('The payment will NOT be refunded automatically. Process the refund in your payment provider dashboard.', _order_cancel_effects_text($manual, 'payment'), 'a card payment in the provider\'s panel');

	$partial = pg_order_cancel_effects(array('payment' => array('action' => 'manual', 'remaining' => 3000, 'refunded' => 2000), 'refunded_text' => '20', 'remaining_text' => '30'));
	pg_assert_same(array('20', '30'), $partial[0]['text']['vars'], 'a partly refunded payment names both amounts');

	$done = pg_order_cancel_effects(array('payment' => array('action' => 'none', 'remaining' => 0, 'refunded' => 5000)));
	pg_assert_same('The payment was already refunded in full. Cancelling the order does not touch it.', _order_cancel_effects_text($done, 'payment'), 'refunded in full');
}

// A bought label whose parcel is still here is named with a way to it: the
// cancel leaves it.
function test_order_cancel_effects_name_the_bought_labels()
{
	$one = array(array('text' => '1Z999', 'href' => '#shipment-labels-7'));
	$effect = function ($labels) {
		foreach (pg_order_cancel_effects(array('labels' => $labels)) as $effect) {
			if ($effect['key'] === 'label') {
				return $effect;
			}
		}
		return null;
	};

	pg_assert_same(null, $effect(array()), 'no label, no line');
	pg_assert_same('A shipping label was bought for this order. Cancel it with the carrier.', $effect($one)['text']['string']);
	pg_assert_same($one, $effect($one)['links']);
	pg_assert_same('Shipping labels were bought for this order. Cancel them with the carrier.', $effect(array_merge($one, $one))['text']['string']);

	$source = file_get_contents(dirname(__DIR__) . '/pinegrap/view_order.php');
	pg_assert_contains("pg_order_parcels_left(\$cancel_order_id)['label']", $source, 'the box asks the one rule');
	pg_assert_contains("id=\"shipment-labels-' . (int) \$ship_to_id", $source, 'the link has its target');
}

// The cancel box's stock switches: the units that have not left, on, and the
// sent ones, off; one with no units is not drawn.
function test_order_cancel_stock_switches()
{
	pg_assert_same(array(), pg_order_cancel_stock_switches(array('here' => 0, 'sent' => 0), false), 'nothing to put back: no switch');
	pg_assert_same(array(), pg_order_cancel_stock_switches(array('here' => -2, 'sent' => 0), false), 'never a negative count');

	$switches = pg_order_cancel_stock_switches(array('here' => 3, 'sent' => 0), false);
	pg_assert_same(array('put_stock_back'), array_column($switches, 'name'), 'nothing sent: one switch');
	pg_assert_same(true, $switches[0]['on'], 'on');
	pg_assert_same(array(array('string' => '{var:1} units go back to the stock.', 'vars' => array(3))), $switches[0]['lines'], 'the count line alone');

	$switches = pg_order_cancel_stock_switches(array('here' => 1, 'sent' => 0), false);
	pg_assert_same('1 unit goes back to the stock.', $switches[0]['lines'][0]['string'], 'one unit');

	$switches = pg_order_cancel_stock_switches(array('here' => 3, 'sent' => 1), false);
	pg_assert_same(array('put_stock_back' => true, 'put_sent_stock_back' => false), array_column($switches, 'on', 'name'), 'part sent: the second is off');
	pg_assert_same(array(3, 1), array_column($switches, 'units'), 'each its own number');
	pg_assert_same(array('string' => '{var:1} units have not left and go back to the stock.', 'vars' => array(3)), $switches[0]['lines'][0]);
	pg_assert_same('1 unit was sent. Turn this on only when the goods came back.', $switches[1]['lines'][0]['string']);

	$switches = pg_order_cancel_stock_switches(array('here' => 0, 'sent' => 4), false);
	pg_assert_same(array('put_sent_stock_back'), array_column($switches, 'name'), 'all sent: the second alone');
	pg_assert_same(false, $switches[0]['on'], 'off');
	pg_assert_same(array(4), $switches[0]['lines'][0]['vars']);
}

function test_order_cancel_stock_switches_counter_sale()
{
	$switches = pg_order_cancel_stock_switches(array('here' => 2, 'sent' => 0), true);
	pg_assert_same(true, $switches[0]['on'], 'a counter sale has no parcel: on');
	pg_assert_same('The goods are expected back at the counter.', $switches[0]['lines'][1]['string'], 'the counter line');
}

// What the posted box hands process_order_cancellation(): the default when
// the box drew no switch, else the switch.
function test_order_cancel_stock_asked()
{
	pg_assert_same(null, pg_order_cancel_stock_asked('', ''), 'no switch drawn: the default');
	pg_assert_same(null, pg_order_cancel_stock_asked(null, '1'), 'no marker: the default');
	pg_assert_same(true, pg_order_cancel_stock_asked('1', '1'), 'switch on');
	pg_assert_same(false, pg_order_cancel_stock_asked('1', ''), 'switch off: an unchecked box posts nothing');
	pg_assert_same(false, pg_order_cancel_stock_asked('1', null), 'switch off');
}

function test_order_view_stock_put_back_row_text()
{
	pg_assert_same(null, pg_order_view_stock_put_back_text(0), 'nothing put back: no row');
	pg_assert_same(array('string' => '{var:1} units', 'vars' => array(4)), pg_order_view_stock_put_back_text(4), 'units');
	pg_assert_same(array('string' => '1 unit'), pg_order_view_stock_put_back_text(1), 'one unit');
}

function test_order_view_counter_payment_without_erp()
{
	$sale = pg_order_view_counter_payment(array('erp' => false, 'total' => 12000));
	pg_assert_same('Paid at the counter', $sale['title']['string'], 'no ERP: paid at the counter');
	pg_assert_same(null, $sale['paid'], 'nothing records the amount');
	pg_assert_same(null, $sale['pill'], 'the head keeps its pill');
	pg_assert_same(null, $sale['note'], 'no note while the sale stands');

	$sale = pg_order_view_counter_payment(array('erp' => false, 'total' => 12000, 'cancelled' => true));
	pg_assert_same('Paid at the counter: give the money back by hand.', $sale['note']['string'], 'cancelled: the money goes back by hand');

	$sale = pg_order_view_counter_payment(array('erp' => false, 'total' => 0, 'cancelled' => true));
	pg_assert_same(null, $sale['note'], 'a sale of nothing gives nothing back');
}

function test_order_view_counter_payment_with_erp()
{
	$receipts = array(
		array('id' => 41, 'method' => 'cash', 'till' => 'Till 1', 'amount' => 7000),
		array('id' => 42, 'method' => 'card', 'till' => 'Bank', 'amount' => 5000),
	);

	$sale = pg_order_view_counter_payment(array('erp' => true, 'receipts' => $receipts, 'total' => 12000));
	pg_assert_same('Paid at the counter', $sale['title']['string'], 'receipts: paid at the counter');
	pg_assert_same(12000, $sale['paid'], 'the receipts add up');
	pg_assert_same(null, $sale['pill'], 'paid in full keeps the pill');

	$sale = pg_order_view_counter_payment(array('erp' => true, 'receipts' => array($receipts[0]), 'total' => 12000));
	pg_assert_same(array(array('string' => 'Partially paid'), 'amber'), $sale['pill'], 'a split with an open rest is partly paid');

	$sale = pg_order_view_counter_payment(array('erp' => true, 'receipts' => array(), 'total' => 12000));
	pg_assert_same('No payment recorded', $sale['title']['string'], 'Collect later: nothing recorded');
	pg_assert_same(array(array('string' => 'Unpaid'), 'amber'), $sale['pill'], 'and not called paid');

	$sale = pg_order_view_counter_payment(array('erp' => true, 'receipts' => array(), 'total' => 12000, 'cancelled' => true));
	pg_assert_same(null, $sale['note'], 'cancelled with nothing taken: nothing to give back');
	pg_assert_same(null, $sale['pill'], 'a cancelled sale gets no unpaid pill');

	$sale = pg_order_view_counter_payment(array('erp' => true, 'receipts' => array($receipts[0]), 'total' => 7000, 'cancelled' => true));
	pg_assert_same('Paid at the counter: give the money back by hand. Receipt {var:1} stays in the ERP.', $sale['note']['string'], 'one receipt is named');
	pg_assert_same(array('#41'), $sale['note']['vars'], 'by its number');

	$sale = pg_order_view_counter_payment(array('erp' => true, 'receipts' => $receipts, 'total' => 12000, 'cancelled' => true));
	pg_assert_same('Paid at the counter: give the money back by hand. Receipts {var:1} stay in the ERP.', $sale['note']['string'], 'two receipts');
	pg_assert_same(array('#41, #42'), $sale['note']['vars'], 'both named');
}

// A colleague who opens the order later must not give the money back again.
function test_order_view_counter_payment_note_follows_the_refund()
{
	$one = array(array('id' => 41, 'method' => 'cash', 'amount' => 7000));
	$two = array_merge($one, array(array('id' => 42, 'method' => 'card', 'amount' => 5000)));
	$cases = array(
		'with a receipt' => array('erp' => true, 'receipts' => $one, 'total' => 7000),
		'with two receipts' => array('erp' => true, 'receipts' => $two, 'total' => 12000),
		'paid with no receipt written' => array('erp' => true, 'receipts' => array(), 'total' => 7000, 'paid_now' => true),
		'without the ERP' => array('erp' => false, 'total' => 7000),
	);

	foreach ($cases as $label => $sale) {
		$sale['cancelled'] = true;
		$asked = pg_order_view_counter_payment($sale)['note'];

		pg_assert_same(null, pg_order_view_counter_payment($sale + array('back' => 0))['note'], $label . ': refunded, nothing is asked');
		pg_assert_same($asked, pg_order_view_counter_payment($sale + array('back' => 7000))['note'], $label . ': nothing went back yet');
		pg_assert_same($asked, pg_order_view_counter_payment($sale + array('back' => null))['note'], $label . ': not known');

		$part = pg_order_view_counter_payment($sale + array('back' => 2000, 'back_text' => '$20.00'))['note'];
		pg_assert_true(strpos($part['string'], 'Paid at the counter: {var:1} is still to be given back by hand.') === 0, $label . ': a part went back');
		pg_assert_same('$20.00', $part['vars'][0], $label . ': what is left is named');
	}

	$part = pg_order_view_counter_payment($cases['with two receipts'] + array('cancelled' => true, 'back' => 2000, 'back_text' => '$20.00'))['note'];
	pg_assert_same(array('$20.00', '#41, #42'), $part['vars'], 'the receipts are still named');
	pg_assert_same(null, pg_order_view_counter_payment($cases['with a receipt'] + array('back' => 2000, 'back_text' => '$20.00'))['note'], 'no note while the sale stands');
}

// What the Payment card is told of the money still to go back.
function test_order_view_counter_back()
{
	$money = function ($cents) { return '$' . number_format($cents / 100, 2); };

	pg_assert_same(array('back' => 0, 'back_text' => ''), pg_order_view_counter_back('refunded', 0, array('payment' => 7000, 'sent' => 0), $money), 'marked as processed: no amount is written');
	pg_assert_same(array('back' => 7000, 'back_text' => ''), pg_order_view_counter_back('manual_required', 0, array('payment' => 7000, 'sent' => 0), $money), 'nothing went back');
	pg_assert_same(array('back' => 5000, 'back_text' => '$50.00'), pg_order_view_counter_back('', 2000, array('payment' => 5000, 'sent' => 0), $money), 'a part refunded before the cancel');
	pg_assert_same(array('back' => 4000, 'back_text' => '$40.00'), pg_order_view_counter_back('manual_required', 0, array('payment' => 4000, 'sent' => 3000), $money), 'a part paid out of a till');
	pg_assert_same(array('back' => 0, 'back_text' => ''), pg_order_view_counter_back('', 0, array('payment' => 0, 'sent' => 7000), $money), 'all of it paid out of a till');
}

// The buyer paid at the till and the store has yet to record it: never called
// unpaid, on the screen or on the paper the buyer takes home.
function test_order_view_counter_payment_to_record()
{
	$receipts = array(array('id' => 41, 'method' => 'cash', 'till' => 'Till 1', 'amount' => 7000));
	$money = function ($cents) { return (string) $cents; };

	$sale = pg_order_view_counter_payment(array('erp' => true, 'receipts' => array(), 'total' => 12000, 'paid_now' => true));
	pg_assert_same('Paid at the counter', $sale['title']['string']);
	pg_assert_same(array(array('string' => 'Payment to record'), 'amber'), $sale['pill']);
	pg_assert_same('<div><strong>Paid at the counter</strong></div>', pg_order_print_counter_payment($sale, array(), 12000, $money), 'the paper asks for nothing');

	$part = pg_order_view_counter_payment(array('erp' => true, 'receipts' => $receipts, 'total' => 12000, 'paid_now' => true));
	pg_assert_same('Payment to record', $part['pill'][0]['string'], 'recorded in part');
	pg_assert_false(strpos(pg_order_print_counter_payment($part, $receipts, 5000, $money), 'Still to be paid') !== false);

	pg_assert_same(null, pg_order_view_counter_payment(array('erp' => true, 'receipts' => $receipts, 'total' => 7000, 'paid_now' => true))['pill'], 'recorded in full');

	$sale = pg_order_view_counter_payment(array('erp' => true, 'receipts' => array(), 'total' => 12000, 'paid_now' => true, 'cancelled' => true));
	pg_assert_same('Paid at the counter: give the money back by hand.', $sale['note']['string'], 'cancelled');
	pg_assert_same(null, $sale['pill']);

	$later = pg_order_view_counter_payment(array('erp' => true, 'receipts' => array(), 'total' => 12000, 'paid_now' => false));
	pg_assert_contains('Still to be paid', pg_order_print_counter_payment($later, array(), 12000, $money), 'collected later as before');
}

function test_order_view_counter_method_words()
{
	pg_assert_same(array('string' => 'Cash'), pg_order_view_counter_method('cash'), 'cash');
	pg_assert_same(array('string' => 'Bank transfer'), pg_order_view_counter_method('transfer'), 'transfer');
	pg_assert_same(array('string' => 'Other'), pg_order_view_counter_method(''), 'an empty or unknown method is Other');
}

function test_order_cancel_effects_view_order_wires_them()
{
	$source = file_get_contents(dirname(__DIR__) . '/pinegrap/view_order.php');
	pg_assert_contains('pg_order_cancel_effects(array(', $source, 'the cancel box reads the effects');
	pg_assert_contains('\'invoice_shared\' => is_array($erp_refund_invoice) && (erp_order_shared_invoice($id) !== null)', $source, 'the box is told of an invoice of several orders');
	pg_assert_contains('pg_order_view_counter_payment(array(', $source, 'a counter sale\'s Payment card reads its receipts');
	pg_assert_contains("lang('Sold by')", $source, 'the operator is named as the seller');
}
