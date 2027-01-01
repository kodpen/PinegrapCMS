<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the automatic invoice of an order (ERP settings: Invoices for
 * orders, config.erp_auto_invoice_on): whether an order is invoiced on its
 * own at the moment that just happened (erp_auto_invoice_decision()), and how
 * a refusal reads on the panel bell.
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
require_once(PG_FUNCTIONS_DIR . '/includes/erp/order_bridge.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/edoc/registry.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/edoc/account_sync.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/order_flow.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/order_other_person.php');

// A paid web order as the database hands it back: every value a string.
function erp_auto_invoice_test_order($overrides = array())
{
	return array_merge(array(
		'status' => 'complete',
		'type' => 'online',
		'paid_at' => '1760000000',
		'erp_on_account' => '0',
		'total' => '12000',
		'erp_invoice_id' => '0',
	), $overrides);
}

// Off, empty or anything the column was never meant to hold invoices nothing.
function test_erp_auto_invoice_off()
{
	$order = erp_auto_invoice_test_order();

	pg_assert_same('off', erp_auto_invoice_decision('off', 'order_paid', $order, ''));
	pg_assert_same('off', erp_auto_invoice_decision('', 'order_paid', $order, ''));
	pg_assert_same('off', erp_auto_invoice_decision('order_created', 'order_created', $order, ''));
	pg_assert_same('off', erp_auto_invoice_decision(null, 'order_shipped', $order, ''));
}

// The store picked one moment; the other one passes the order by.
function test_erp_auto_invoice_waits_for_its_own_moment()
{
	$order = erp_auto_invoice_test_order();

	pg_assert_same('trigger', erp_auto_invoice_decision('order_paid', 'order_shipped', $order, ''));
	pg_assert_same('trigger', erp_auto_invoice_decision('order_shipped', 'order_paid', $order, ''));
	pg_assert_same('trigger', erp_auto_invoice_decision('order_paid', 'Order_Paid', $order, ''));
}

// A paid web order is invoiced when the store invoices on payment, and a
// shipped one when it invoices on shipment.
function test_erp_auto_invoice_invoices_at_the_chosen_moment()
{
	$order = erp_auto_invoice_test_order();

	pg_assert_same('', erp_auto_invoice_decision('order_paid', 'order_paid', $order, ''));
	pg_assert_same('', erp_auto_invoice_decision('order_shipped', 'order_shipped', $order, ''));
}

// Paid is a confirmed payment, a sale put on the customer's account or an
// order with nothing left to pay (a gift card or a discount covered it). A
// bank transfer still on its way is not.
function test_erp_auto_invoice_what_paid_means()
{
	pg_assert_same('', erp_auto_invoice_decision('order_paid', 'order_paid',
		erp_auto_invoice_test_order(array('paid_at' => '0', 'erp_on_account' => '1')), ''), 'on account');

	pg_assert_same('', erp_auto_invoice_decision('order_paid', 'order_paid',
		erp_auto_invoice_test_order(array('paid_at' => '0', 'total' => '0')), ''), 'nothing to pay');

	pg_assert_same('unpaid', erp_auto_invoice_decision('order_paid', 'order_paid',
		erp_auto_invoice_test_order(array('paid_at' => '0')), ''), 'transfer on its way');
}

// A row from before the on-account column reads as not on account.
function test_erp_auto_invoice_older_row()
{
	$order = erp_auto_invoice_test_order(array('paid_at' => '0'));
	unset($order['erp_on_account']);

	pg_assert_same('unpaid', erp_auto_invoice_decision('order_paid', 'order_paid', $order, ''));

	$order['paid_at'] = '1760000000';

	pg_assert_same('', erp_auto_invoice_decision('order_paid', 'order_paid', $order, ''));
}

// The invoice is due once the goods leave, paid or not.
function test_erp_auto_invoice_shipment_does_not_wait_for_the_money()
{
	pg_assert_same('', erp_auto_invoice_decision('order_shipped', 'order_shipped',
		erp_auto_invoice_test_order(array('paid_at' => '0')), ''));
}

// Only a finished sale: a checkout that never finished and a cancelled order
// are not invoiced; an exported order is the same sale as a complete one.
function test_erp_auto_invoice_only_finished_sales()
{
	pg_assert_same('status', erp_auto_invoice_decision('order_paid', 'order_paid',
		erp_auto_invoice_test_order(array('status' => 'incomplete')), ''));

	pg_assert_same('status', erp_auto_invoice_decision('order_shipped', 'order_shipped',
		erp_auto_invoice_test_order(array('status' => 'cancelled')), ''));

	pg_assert_same('', erp_auto_invoice_decision('order_paid', 'order_paid',
		erp_auto_invoice_test_order(array('status' => 'exported')), ''));
}

// A counter sale is invoiced at the till as it is made, and a marketplace
// order stays a click on its screen.
function test_erp_auto_invoice_web_orders_only()
{
	pg_assert_same('counter_sale', erp_auto_invoice_decision('order_paid', 'order_paid',
		erp_auto_invoice_test_order(array('type' => 'local')), ''));

	pg_assert_same('marketplace', erp_auto_invoice_decision('order_shipped', 'order_shipped',
		erp_auto_invoice_test_order(array('type' => 'marketplace')), ''));

	// The column's default, and a row older than it.
	pg_assert_same('', erp_auto_invoice_decision('order_paid', 'order_paid',
		erp_auto_invoice_test_order(array('type' => '')), ''));
}

// One invoice per order: a live invoice stops it whatever its state, and so
// does the order's own link to one. An invoice that was cancelled leaves the
// order to the operator rather than issuing a second one on its own.
function test_erp_auto_invoice_one_invoice_per_order()
{
	$order = erp_auto_invoice_test_order();

	foreach (array('issued', 'paid', 'partial', 'draft') as $status) {
		pg_assert_same('invoiced', erp_auto_invoice_decision('order_paid', 'order_paid', $order, $status), $status);
	}

	pg_assert_same('invoiced', erp_auto_invoice_decision('order_paid', 'order_paid',
		erp_auto_invoice_test_order(array('erp_invoice_id' => '42')), ''), 'linked');

	pg_assert_same('cancelled_before', erp_auto_invoice_decision('order_shipped', 'order_shipped', $order, 'cancelled'));
}

// The moment that was not chosen is said before anything is read about the
// order: a cancelled or invoiced order under the other trigger is "trigger".
function test_erp_auto_invoice_reasons_in_order()
{
	pg_assert_same('trigger', erp_auto_invoice_decision('order_paid', 'order_shipped',
		erp_auto_invoice_test_order(array('status' => 'cancelled')), 'issued'));

	pg_assert_same('status', erp_auto_invoice_decision('order_paid', 'order_paid',
		erp_auto_invoice_test_order(array('status' => 'cancelled', 'type' => 'local')), 'issued'));
}

// The bell row names the order and says why, escaped: the reason can quote
// an account's name. Nobody sees it while the ERP is off.
function test_erp_auto_invoice_notification()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/notifications.php');

	$row = array('action' => 'erp_auto_invoice', 'title' => 'Card <b>missing</b> a VKN', 'order_id' => '17', 'order_total' => '1172');
	$display = pg_notification_display($row);

	pg_assert_same('view_order.php?id=17#erp_order_documents', $display['url']);
	pg_assert_contains('1172', $display['description']);
	pg_assert_contains('&lt;b&gt;missing&lt;/b&gt;', $display['description']);
	pg_assert_same('erp_auto_invoice', $display['action']);

	$rights = array('id' => 5, 'role' => 0, 'manage_ecommerce' => true, 'manage_forms' => true, 'manage_erp' => true, 'manage_erp_cash' => true);

	pg_assert_same(defined('ERP_ENABLED') && ERP_ENABLED, pg_notification_visible($row, $rights));
}

// The smallest order the store invoices on its own: the amount is the whole
// sale the invoice states, a gift card included; the minimum itself is
// invoiced and 0 means no minimum.
function test_erp_auto_invoice_minimum_amount()
{
	$order = erp_auto_invoice_test_order(array('total' => '9999', 'gift_card_discount' => '0'));

	pg_assert_same('below_minimum', erp_auto_invoice_decision('order_paid', 'order_paid', $order, '', array('min_total' => 10000)));
	pg_assert_same('below_minimum', erp_auto_invoice_decision('order_shipped', 'order_shipped', $order, '', array('min_total' => '10000')), 'as stored');
	pg_assert_same('', erp_auto_invoice_decision('order_paid', 'order_paid', $order, '', array('min_total' => 9999)), 'the minimum itself');
	pg_assert_same('', erp_auto_invoice_decision('order_paid', 'order_paid', $order, '', array('min_total' => 0)), 'no minimum');
	pg_assert_same('', erp_auto_invoice_decision('order_paid', 'order_paid', $order, '', array()), 'no filters');

	// 40.00 paid, 80.00 by gift card: a sale of 120.00.
	$gift = erp_auto_invoice_test_order(array('total' => '4000', 'gift_card_discount' => '8000'));

	pg_assert_same('', erp_auto_invoice_decision('order_paid', 'order_paid', $gift, '', array('min_total' => 10000)), 'gift card counts');
	pg_assert_same('below_minimum', erp_auto_invoice_decision('order_paid', 'order_paid', $gift, '', array('min_total' => 12001)));
}

// The minimum is in the home currency: an order charged in another currency
// is weighed at the rate it was charged at, not as the same figure at home.
function test_erp_auto_invoice_minimum_in_the_home_currency()
{
	// 10.00 USD at 35: 350.00 at home, above a minimum of 100.00.
	$usd = erp_auto_invoice_test_order(array('total' => '1000', 'gift_card_discount' => '0',
		'charged_currency' => 'USD', 'charged_rate' => '35.00000000'));

	pg_assert_same('', erp_auto_invoice_decision('order_paid', 'order_paid', $usd, '', array('min_total' => 10000)));
	pg_assert_same('below_minimum', erp_auto_invoice_decision('order_paid', 'order_paid', $usd, '', array('min_total' => 35001)), 'just above it');

	// 1,000.00 JPY at 0.22: 220.00 at home, below a minimum of 500.00.
	$jpy = erp_auto_invoice_test_order(array('total' => '100000', 'charged_currency' => 'JPY', 'charged_rate' => '0.22'));

	pg_assert_same('below_minimum', erp_auto_invoice_decision('order_paid', 'order_paid', $jpy, '', array('min_total' => 50000)));
}

// Only buyers with a tax number: a VKN or a TCKN counts, spaces aside; no
// number, or the final consumer's 11111111111, does not.
function test_erp_auto_invoice_tax_number_only()
{
	$order = erp_auto_invoice_test_order();
	$only = array('tax_number_only' => true);

	pg_assert_same('', erp_auto_invoice_decision('order_paid', 'order_paid', $order, '', $only, '1234567890'), 'VKN');
	pg_assert_same('', erp_auto_invoice_decision('order_paid', 'order_paid', $order, '', $only, '10000000146'), 'TCKN');
	pg_assert_same('', erp_auto_invoice_decision('order_paid', 'order_paid', $order, '', $only, ' 123 456 7890 '), 'spaces');
	pg_assert_same('', erp_auto_invoice_decision('order_paid', 'order_paid', $order, '', array('tax_number_only' => '1'), 'DE123456789'), 'as stored, abroad');

	pg_assert_same('no_tax_number', erp_auto_invoice_decision('order_paid', 'order_paid', $order, '', $only, ''));
	pg_assert_same('no_tax_number', erp_auto_invoice_decision('order_shipped', 'order_shipped', $order, '', $only, '   '));
	pg_assert_same('no_tax_number', erp_auto_invoice_decision('order_paid', 'order_paid', $order, '', $only, '11111111111'), 'final consumer');
	pg_assert_same('no_tax_number', erp_auto_invoice_decision('order_paid', 'order_paid', $order, '', $only), 'not given');

	// Off, a buyer without a number is invoiced like any other.
	pg_assert_same('', erp_auto_invoice_decision('order_paid', 'order_paid', $order, '', array('tax_number_only' => false), ''));
	pg_assert_same('', erp_auto_invoice_decision('order_paid', 'order_paid', $order, '', array('tax_number_only' => '0'), ''));
}

// The filters come after what is known of the order's invoice and before the
// payment: an invoiced order is "invoiced" whatever its amount, and an order
// the store never invoices on its own says so before it says "unpaid".
function test_erp_auto_invoice_filter_reasons_in_order()
{
	$small = erp_auto_invoice_test_order(array('total' => '500', 'gift_card_discount' => '0', 'paid_at' => '0'));
	$both = array('tax_number_only' => true, 'min_total' => 1000);

	pg_assert_same('invoiced', erp_auto_invoice_decision('order_paid', 'order_paid', $small, 'issued', $both, ''));
	pg_assert_same('cancelled_before', erp_auto_invoice_decision('order_paid', 'order_paid', $small, 'cancelled', $both, ''));
	pg_assert_same('below_minimum', erp_auto_invoice_decision('order_paid', 'order_paid', $small, '', $both, ''));
	pg_assert_same('no_tax_number', erp_auto_invoice_decision('order_paid', 'order_paid', $small, '', array('tax_number_only' => true), ''));
	pg_assert_same('unpaid', erp_auto_invoice_decision('order_paid', 'order_paid', $small, '', array('tax_number_only' => true), '1234567890'));
	pg_assert_same('counter_sale', erp_auto_invoice_decision('order_paid', 'order_paid', array_merge($small, array('type' => 'local')), '', $both, ''));
}

// What the two settings read before the step that adds them has run: off.
function test_erp_auto_invoice_filters_before_the_step()
{
	if (defined('ERP_AUTO_INVOICE_TAX_NUMBER_ONLY') || defined('ERP_AUTO_INVOICE_MIN_TOTAL') || defined('ERP_AUTO_INVOICE_MARKETPLACE')) {
		return;
	}

	pg_assert_same(array('tax_number_only' => false, 'min_total' => 0, 'marketplace' => false, 'books_start' => 0), erp_auto_invoice_filters());
}

// The contact card's tax number against the account's, as tax numbers are
// matched: letters and digits only, upper case, the final consumer's number
// as none. Only a card that names a number can differ.
function test_erp_tax_numbers_differ()
{
	pg_assert_same(false, erp_tax_numbers_differ('3130557669', '3130557669'));
	pg_assert_same(false, erp_tax_numbers_differ('313 055 76-69', '3130557669'), 'separators');
	pg_assert_same(false, erp_tax_numbers_differ('de 123 456 789', 'DE123456789'), 'letter case');
	pg_assert_same(false, erp_tax_numbers_differ('', '3130557669'), 'an empty card');
	pg_assert_same(false, erp_tax_numbers_differ('  ', ''), 'a blank card');
	pg_assert_same(false, erp_tax_numbers_differ('11111111111', '3130557669'), 'the final consumer on the card');
	pg_assert_same(false, erp_tax_numbers_differ('', ''));

	pg_assert_same(true, erp_tax_numbers_differ('1234567808', '3130557669'), 'another number');
	pg_assert_same(true, erp_tax_numbers_differ('3130557669', ''), 'an account without one');
	pg_assert_same(true, erp_tax_numbers_differ('3130557669', '11111111111'), 'the final consumer on the account');
	pg_assert_same(true, erp_tax_numbers_differ('0313055766', '313055766'), 'a lost leading zero');
	pg_assert_same(true, erp_tax_numbers_differ('TR3130557669', '3130557669'), 'a prefix on one side');
}

// A card whose number differs from the account's holds the automatic
// invoice, whichever moment the store chose; without it the order goes.
function test_erp_auto_invoice_tax_number_differs_holds()
{
	$paid = erp_auto_invoice_test_order();
	$unpaid = erp_auto_invoice_test_order(array('paid_at' => '0'));

	pg_assert_same('tax_number_differs', erp_auto_invoice_decision('order_paid', 'order_paid', $paid, '', array(), '', true));
	pg_assert_same('tax_number_differs', erp_auto_invoice_decision('order_shipped', 'order_shipped', $unpaid, '', array(), '', true));
	pg_assert_same('', erp_auto_invoice_decision('order_paid', 'order_paid', $paid, '', array(), '', false));
	pg_assert_same('', erp_auto_invoice_decision('order_paid', 'order_paid', $paid, ''), 'not asked');
}

// With "only buyers with a tax number" on, an account without one under a
// card that names one is held, not filtered: the number is there, on the
// card. The payment still comes first.
function test_erp_auto_invoice_tax_number_differs_beats_the_filter()
{
	$only = array('tax_number_only' => true);

	pg_assert_same('tax_number_differs', erp_auto_invoice_decision('order_paid', 'order_paid', erp_auto_invoice_test_order(), '', $only, '', true));
	pg_assert_same('unpaid', erp_auto_invoice_decision('order_paid', 'order_paid', erp_auto_invoice_test_order(array('paid_at' => '0')), '', $only, '', true));
	pg_assert_same('no_tax_number', erp_auto_invoice_decision('order_paid', 'order_paid', erp_auto_invoice_test_order(), '', $only, '', false));
}

// Every other reason is said first: the hold is the last word before an
// invoice would be written.
function test_erp_auto_invoice_tax_number_differs_comes_last()
{
	$order = erp_auto_invoice_test_order();

	pg_assert_same('off', erp_auto_invoice_decision('off', 'order_paid', $order, '', array(), '', true));
	pg_assert_same('trigger', erp_auto_invoice_decision('order_paid', 'order_shipped', $order, '', array(), '', true));
	pg_assert_same('status', erp_auto_invoice_decision('order_paid', 'order_paid', erp_auto_invoice_test_order(array('status' => 'cancelled')), '', array(), '', true));
	pg_assert_same('counter_sale', erp_auto_invoice_decision('order_paid', 'order_paid', erp_auto_invoice_test_order(array('type' => 'local')), '', array(), '', true));
	pg_assert_same('marketplace', erp_auto_invoice_decision('order_paid', 'order_paid', erp_auto_invoice_test_order(array('type' => 'marketplace')), '', array(), '', true));
	pg_assert_same('invoiced', erp_auto_invoice_decision('order_paid', 'order_paid', $order, 'issued', array(), '', true));
	pg_assert_same('cancelled_before', erp_auto_invoice_decision('order_paid', 'order_paid', $order, 'cancelled', array(), '', true));
	pg_assert_same('below_minimum', erp_auto_invoice_decision('order_paid', 'order_paid', $order, '', array('min_total' => 99999), '', true));
	pg_assert_same('unpaid', erp_auto_invoice_decision('order_paid', 'order_paid', erp_auto_invoice_test_order(array('paid_at' => '0')), '', array(), '', true));
}

// The documents card names both numbers and the account; the log line and
// the bell, which are kept and pushed to phones, name neither.
function test_erp_auto_invoice_tax_number_difference_texts()
{
	$own = array('contact_tax_number' => '1234567808', 'account_tax_number' => '313 055 7669', 'account_title' => 'DSM Grup A.Ş.', 'own' => true);
	$other = erp_order_tax_number_difference_text($own);
	pg_assert_contains('1234567808', $other);
	pg_assert_contains('313 055 7669', $other, 'as stored');
	pg_assert_contains('DSM Grup A.Ş.', $other);

	$none = erp_order_tax_number_difference_text(array('contact_tax_number' => '1234567808', 'account_tax_number' => '', 'account_title' => 'Pg Testci', 'own' => true));
	$final = erp_order_tax_number_difference_text(array('contact_tax_number' => '1234567808', 'account_tax_number' => '11111111111', 'account_title' => 'Pg Testci', 'own' => true));
	pg_assert_same($none, $final, 'the final consumer is no number');
	pg_assert_true(strpos($none, '11111111111') === false);
	pg_assert_true($none !== $other);

	// An account the order is billed to may rightly hold another number; a
	// store that invoices on its own is told it holds the order while the
	// numbers differ; a later trigger runs the decision again, so the text
	// never says it is not tried again. Neither is said otherwise.
	$billed = erp_order_tax_number_difference_text(array_merge($own, array('own' => false)));
	pg_assert_true((strpos($billed, $other) === 0) && (strlen($billed) > strlen($other)), 'billed to another account');
	$automatic = erp_order_tax_number_difference_text($own, true);
	pg_assert_contains('while the two differ', $automatic);
	pg_assert_true(strpos($automatic, 'try again') === false, 'a later trigger can still issue it');
	pg_assert_true(strpos($other, 'on its own') === false, 'nothing about the automatic invoice when it is off');

	$bell = erp_auto_invoice_tax_number_reason();
	pg_assert_true(preg_match('/\d/', $bell) === 0, 'no number in the log or the bell');
	pg_assert_true(mb_strlen($bell) <= 250, 'within the bell title');
}

// The card warns on the invoice step and still offers it: issuing by hand
// stays the operator's call. The reason is escaped.
function test_erp_auto_invoice_card_warns_of_a_tax_number_difference()
{
	$step = array(
		'label' => 'Invoice', 'state' => 'ready', 'warn' => true, 'title' => '', 'facts' => array(), 'action' => 'invoice',
		'reason' => 'Card <b>1234567808</b>',
		'links' => array(array('label' => 'Edit the account', 'url' => 'edit_erp_account.php?id=9')),
	);
	$html = erp_order_flow_card(17, array('steps' => array('invoice' => $step), 'next' => 'invoice'));

	pg_assert_contains('&lt;b&gt;1234567808&lt;/b&gt;', $html);
	pg_assert_contains('fg-emphasis-warning', $html);
	pg_assert_contains('bi-exclamation-triangle-fill', $html);
	pg_assert_contains('value="invoice"', $html, 'still offered');
	pg_assert_contains('edit_erp_account.php?id=9', $html);
}

// An order that names another person than its customer's card. Letter case,
// spare spaces and a side that names nobody are no difference; a company on
// the order is who it is billed to.
function test_erp_order_names_other_person()
{
	$john = array('first_name' => 'John', 'last_name' => 'Smith');
	$order = function ($first, $last, $company = '') {
		return array('billing_first_name' => $first, 'billing_last_name' => $last, 'billing_company' => $company);
	};

	pg_assert_true(pg_order_tax_names_other($order('Jane', 'Doe'), $john));
	pg_assert_true(pg_order_tax_names_other($order('Jane', 'Doe', '  '), $john), 'a blank company is none');
	pg_assert_true(pg_order_tax_names_other($order('Jane', 'Smith'), $john), 'of one family');
	pg_assert_same(false, pg_order_tax_names_other($order('Jane', 'Doe', 'Doe Ltd'), $john), 'billed to a company');
	pg_assert_same(false, pg_order_tax_names_other($order('John', 'Smith'), $john));
	pg_assert_same(false, pg_order_tax_names_other($order(' JOHN ', "smith  "), $john), 'case and spaces');
	pg_assert_same(false, pg_order_tax_names_other($order('', ''), $john), 'an order that names nobody');
	pg_assert_same(false, pg_order_tax_names_other($order('Jane', 'Doe'), array('first_name' => ' ', 'last_name' => null)), 'a card that names nobody');
	pg_assert_same(false, pg_order_tax_names_other(array(), array()));
}

// Such an order waits, whichever moment the store chose, also where the
// store invoices only buyers with a tax number.
function test_erp_auto_invoice_other_person_holds()
{
	$paid = erp_auto_invoice_test_order();
	$unpaid = erp_auto_invoice_test_order(array('paid_at' => '0'));
	$only = array('tax_number_only' => true);

	pg_assert_same('other_person', erp_auto_invoice_decision('order_paid', 'order_paid', $paid, '', array(), '', false, true));
	pg_assert_same('other_person', erp_auto_invoice_decision('order_shipped', 'order_shipped', $unpaid, '', array(), '', false, true));
	pg_assert_same('other_person', erp_auto_invoice_decision('order_paid', 'order_paid', $paid, '', $only, '', false, true), 'held, not filtered');
	pg_assert_same('other_person', erp_auto_invoice_decision('order_paid', 'order_paid', $paid, '', $only, '1234567890', false, true));
	pg_assert_same('', erp_auto_invoice_decision('order_paid', 'order_paid', $paid, '', array(), '', false, false));
	pg_assert_same('tax_number_differs', erp_auto_invoice_decision('order_paid', 'order_paid', $paid, '', array(), '', true, true), 'the number first');
}

// Such an order goes by no tax number. Where only buyers with a number are
// invoiced it is still held and told, never left out without a word.
function test_erp_auto_invoice_other_person_without_a_number_is_told()
{
	if (!function_exists('PgAutoInvoiceOther\\erp_auto_invoice_for_order')) {
		$code = '';

		foreach (array('erp_auto_invoice_for_order', 'erp_auto_invoice_buyer_tax_number', 'erp_order_tax_number_difference', 'erp_order_other_person', 'erp_sale_tax_number',
			'pg_order_tax', 'pg_order_tax_own', 'pg_order_tax_row', 'pg_order_tax_card') as $function) {
			$code .= pg_test_function_source($function) . "\n";
		}

		eval('namespace PgAutoInvoiceOther;
			const ERP_AUTO_INVOICE_ON = "order_paid";
			function defined($name) { return true; }
			function pg_contact_since_of($table, $id, $contact_id) { return $contact_id; }
			function pg_contact_since_holds($contact_id, $at) { return true; }
			function pg_contact_account_of_order($order) { return array("id" => 0, "state" => "none"); }
			function erp_order_invoice_account_id($order) { return $GLOBALS["auto_invoice_other"]["account"]; }
			function erp_order_flow_invoice_row($order) { return null; }
			function erp_auto_invoice_filters() { return array("tax_number_only" => true); }
			function erp_order_flow_state($order_id) { return array("steps" => array()); }
			function erp_auto_invoice_refuse($answer, $order) { return array("told" => true) + $answer; }
			function db_item($sql) { preg_match("/FROM (\\w+)/", $sql, $at); return $GLOBALS["auto_invoice_other"][$at[1]]; }
			function db_value($sql) { return db_item($sql)["tax_number"]; }
			' . $code);
	}

	$order = erp_auto_invoice_test_order(array('id' => '5', 'contact_id' => '7', 'order_date' => '100', 'tax_number' => '', 'tax_office' => '', 'billing_first_name' => 'Jane',
		'billing_last_name' => 'Doe', 'billing_company' => '', 'billing_country' => 'DE'));
	$rows = array(
		'orders' => $order,
		'contacts' => array('first_name' => 'John', 'last_name' => 'Smith', 'business_country' => 'DE', 'tax_number' => '1234567890', 'tax_office' => ''),
		'erp_accounts' => array('id' => '9', 'title' => 'ACME', 'contact_id' => '7', 'tax_number' => '1234567890'),
	);

	try {
		foreach (array(0, 9) as $account) {
			$GLOBALS['auto_invoice_other'] = array('account' => $account) + $rows;
			pg_assert_same('', \PgAutoInvoiceOther\erp_sale_tax_number(7, $order), 'the order goes by none');
			$answer = \PgAutoInvoiceOther\erp_auto_invoice_for_order(5, 'order_paid');
			pg_assert_same(array('other_person', true), array($answer['skipped'], !empty($answer['told'])), 'account ' . $account);
		}

		// A buyer without a number in the customer's own name is filtered, as before.
		$GLOBALS['auto_invoice_other'] = array('account' => 0, 'orders' => array('billing_first_name' => 'John', 'billing_last_name' => 'Smith') + $order,
			'contacts' => array('tax_number' => '') + $rows['contacts']) + $rows;
		$answer = \PgAutoInvoiceOther\erp_auto_invoice_for_order(5, 'order_paid');
		pg_assert_same(array('no_tax_number', false), array($answer['skipped'], !empty($answer['told'])));
	} finally {
		unset($GLOBALS['auto_invoice_other']);
	}
}

// Every other reason is said first.
function test_erp_auto_invoice_other_person_comes_last()
{
	$order = erp_auto_invoice_test_order();
	$says = function ($order, $status = '', $filters = array(), $setting = 'order_paid') {
		return erp_auto_invoice_decision($setting, 'order_paid', $order, $status, $filters, '', false, true);
	};

	pg_assert_same('off', $says($order, '', array(), 'off'));
	pg_assert_same('trigger', $says($order, '', array(), 'order_shipped'));
	pg_assert_same('status', $says(erp_auto_invoice_test_order(array('status' => 'cancelled'))));
	pg_assert_same('counter_sale', $says(erp_auto_invoice_test_order(array('type' => 'local'))));
	pg_assert_same('marketplace', $says(erp_auto_invoice_test_order(array('type' => 'marketplace'))));
	pg_assert_same('invoiced', $says($order, 'issued'));
	pg_assert_same('cancelled_before', $says($order, 'cancelled'));
	pg_assert_same('below_minimum', $says($order, '', array('min_total' => 99999)));
	pg_assert_same('unpaid', $says(erp_auto_invoice_test_order(array('paid_at' => '0'))));
}

// The card names the person and the account; the bell and the log name
// nobody and carry no number, in either language.
function test_erp_auto_invoice_other_person_texts()
{
	$other = array('order_name' => 'Jane Doe', 'customer_name' => 'John Smith', 'account_id' => 9, 'account_title' => 'ACME');
	$there = erp_order_other_person_text($other);
	pg_assert_contains('Jane Doe', $there);
	pg_assert_contains('ACME', $there);
	pg_assert_true(strpos($there, 'on its own') === false, 'nothing about the automatic invoice when it is off');
	pg_assert_contains('on its own', erp_order_other_person_text($other, true));

	$opens = erp_order_other_person_text(array('account_id' => 0, 'account_title' => '') + $other);
	pg_assert_contains('Jane Doe', $opens);
	pg_assert_contains('John Smith', $opens, 'whose account the invoice would open');

	foreach (array('en', 'tr') as $language) {
		$bell = pg_tr_hold_language($language, function () {
			return erp_notice_text(erp_notice_key('other_person'));
		});
		pg_assert_true($bell !== '' && strpos($bell, 'other_person') === false, 'worded');
		pg_assert_true(preg_match('/\d/', $bell) === 0, 'no number');
		pg_assert_true(mb_strlen($bell) <= 250, 'within the bell title');
	}
}

// What a warned step tells an answer others may read: that there is a
// difference, never a value. Both warnings of the invoice step go this way.
function test_erp_auto_invoice_warning_told_without_values()
{
	$step = array('label' => 'Invoice', 'state' => 'ready', 'title' => '', 'facts' => array(), 'action' => 'invoice', 'reason' => 'As usual.', 'links' => array());
	$difference = array('contact_tax_number' => '1234567808', 'account_tax_number' => '3130557669', 'account_title' => 'DSM Grup', 'own' => true);
	$text = erp_order_tax_number_difference_text($difference);

	$warned = erp_order_step_warned($step, $text, 'tax_number_differs');
	pg_assert_same($text, $warned['reason'], 'the order screen shows the values');
	pg_assert_same(erp_auto_invoice_tax_number_reason(), $warned['told']);

	$blocked = erp_order_step_warned(array('action' => '') + $step, $text, 'tax_number_differs');
	pg_assert_true(!isset($blocked['told']) && !isset($blocked['warn']));
	pg_assert_same(array(array('text' => $text)), $blocked['facts']);

	$flow = erp_auto_invoice_test_source('includes/erp/order_flow.php');
	pg_assert_contains('erp_order_step_warned($step, $text, \'tax_number_differs\')', $flow);
}

// The step warns and is still offered; beside another warning, or where the
// step is blocked, the sentence is a line of its own. No link stands twice.
function test_erp_auto_invoice_card_warns_of_another_person()
{
	$other = array('contact_id' => 4, 'order_name' => 'Jane <b>Doe</b>', 'customer_name' => 'John Smith', 'account_id' => 9, 'account_title' => 'ACME');
	$step = array('label' => 'Invoice', 'state' => 'ready', 'title' => '', 'facts' => array(), 'action' => 'invoice', 'reason' => 'As usual.', 'links' => array());
	$text = erp_order_other_person_text($other, true);

	$warned = erp_order_other_person_step($step, $other, true, true);
	pg_assert_same(true, $warned['warn']);
	pg_assert_same($text, $warned['reason']);
	pg_assert_same('invoice', $warned['action'], 'still offered');
	pg_assert_same(erp_notice_text(erp_notice_key('other_person')), $warned['told'], 'the words without a name');
	pg_assert_same(array('edit_erp_account.php?id=9', 'edit_contact.php?id=4'), array_column($warned['links'], 'url'));
	pg_assert_same(array('edit_erp_account.php?id=9'), array_column(erp_order_other_person_step($step, $other, true, false)['links'], 'url'), 'a contact the viewer may not open');

	$outside = erp_order_flow_outside_step($warned, true);
	pg_assert_true(!isset($outside['warn']) && !isset($outside['told']), 'invoiced outside: no warning, no words of one');

	$second = erp_order_other_person_step(array('warn' => true, 'reason' => 'The numbers differ.', 'links' => $warned['links']) + $step, $other, true, true);
	pg_assert_same('The numbers differ.', $second['reason']);
	pg_assert_true(!isset($second['told']), 'the other reason keeps its words');
	pg_assert_same(array(array('text' => $text)), $second['facts']);
	pg_assert_same(2, count($second['links']));

	$blocked = erp_order_other_person_step(array('state' => 'blocked', 'action' => '', 'reason' => 'City is missing.') + $step, $other, true, true);
	pg_assert_same('City is missing.', $blocked['reason']);
	pg_assert_same(array(array('text' => $text)), $blocked['facts']);

	pg_assert_same($step, erp_order_other_person_step($step, array(), true, true), 'nobody else is named');

	$html = erp_order_flow_card(17, array('steps' => array('invoice' => $warned), 'next' => 'invoice'));
	pg_assert_contains('Jane &lt;b&gt;Doe&lt;/b&gt;', $html);
	pg_assert_contains('fg-emphasis-warning', $html);
	pg_assert_contains('value="invoice"', $html);
}

// With the marketplace switch off (the default) a marketplace order is left
// to its screen whatever the trigger and the filters say.
function test_erp_auto_invoice_marketplace_switch_off()
{
	$order = erp_auto_invoice_test_order(array('type' => 'marketplace'));

	foreach (array(array(), array('marketplace' => false), array('marketplace' => '0'), array('marketplace' => 0)) as $filters) {
		pg_assert_same('marketplace', erp_auto_invoice_decision('order_paid', 'order_paid', $order, '', $filters));
		pg_assert_same('marketplace', erp_auto_invoice_decision('order_shipped', 'order_shipped', $order, '', $filters));
	}

	pg_assert_same('off', erp_auto_invoice_decision('off', 'order_paid', $order, '', array('marketplace' => true)), 'the trigger comes first');
	pg_assert_same('trigger', erp_auto_invoice_decision('order_paid', 'order_shipped', $order, '', array('marketplace' => true)));
}

// With it on, a marketplace order is weighed like a web order: the trigger,
// the status, an invoice it has, both filters and the payment.
function test_erp_auto_invoice_marketplace_switch_on()
{
	$on = array('marketplace' => true);
	$order = erp_auto_invoice_test_order(array('type' => 'marketplace'));

	pg_assert_same('', erp_auto_invoice_decision('order_paid', 'order_paid', $order, '', $on), 'paid');
	pg_assert_same('', erp_auto_invoice_decision('order_shipped', 'order_shipped', $order, '', $on), 'shipped');
	pg_assert_same('', erp_auto_invoice_decision('order_paid', 'order_paid', $order, '', array('marketplace' => '1')), 'as stored');
	pg_assert_same('status', erp_auto_invoice_decision('order_paid', 'order_paid', array_merge($order, array('status' => 'cancelled')), '', $on));
	pg_assert_same('invoiced', erp_auto_invoice_decision('order_shipped', 'order_shipped', $order, 'issued', $on));
	pg_assert_same('cancelled_before', erp_auto_invoice_decision('order_shipped', 'order_shipped', $order, 'cancelled', $on));
	pg_assert_same('below_minimum', erp_auto_invoice_decision('order_paid', 'order_paid', $order, '', array_merge($on, array('min_total' => 12001))));
	pg_assert_same('', erp_auto_invoice_decision('order_paid', 'order_paid', $order, '', array_merge($on, array('min_total' => 12000))));
	pg_assert_same('no_tax_number', erp_auto_invoice_decision('order_shipped', 'order_shipped', $order, '', array_merge($on, array('tax_number_only' => true)), '11111111111'));
	pg_assert_same('', erp_auto_invoice_decision('order_shipped', 'order_shipped', $order, '', array_merge($on, array('tax_number_only' => true)), '1234567890'));
	pg_assert_same('unpaid', erp_auto_invoice_decision('order_paid', 'order_paid', array_merge($order, array('paid_at' => '0')), '', $on));
	pg_assert_same('tax_number_differs', erp_auto_invoice_decision('order_paid', 'order_paid', $order, '', $on, '', true));

	// The switch is about marketplace orders only.
	pg_assert_same('counter_sale', erp_auto_invoice_decision('order_paid', 'order_paid', erp_auto_invoice_test_order(array('type' => 'local')), '', $on));
}

function erp_auto_invoice_test_source($file)
{
	return (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $file);
}

// A marketplace tracking number that was just recorded is a shipment, as the
// order screen's is; a paid package written by the import is a payment, run
// after the response like the checkout's.
function test_erp_auto_invoice_marketplace_hooks()
{
	$orders = erp_auto_invoice_test_source('includes/api/outbound/orders.php');

	$start = strpos($orders, 'function mp_order_apply_tracking(');
	pg_assert_true($start !== false);
	$end = strpos($orders, "\nfunction ", $start + 10);
	$body = substr($orders, $start, $end - $start);

	$call = strpos($body, "pg_erp_auto_invoice((int)\$order_id, 'order_shipped', true);");
	pg_assert_true($call !== false, 'the tracking invoices a shipped order');
	pg_assert_true($call > strpos($body, 'pg_shipment_record('), 'after the tracking is written');
	$guard = strpos($body, "if (!mp_order_tracking_announced(\$stage, !empty(\$recorded['created']), \$ship_date)) {");
	pg_assert_true(($guard !== false) && ($call > $guard), 'once per number, once the package shipped');

	$start = strpos($orders, 'function mp_import_claimed(');
	$end = strpos($orders, "\nfunction ", $start + 10);
	$body = substr($orders, $start, $end - $start);

	$call = strpos($body, "pg_erp_auto_invoice(\$order_id, 'order_paid', true);");
	pg_assert_true($call !== false, 'the import invoices a paid order');
	pg_assert_true($call > strpos($body, 'mp_order_write('), 'after the order is written');
	pg_assert_true($call > strpos($body, "status = 'imported'"), 'after its map row says imported');
}

// The switch is written with the trigger's select, 0 or 1, and never when
// the card did not post the select.
function test_erp_auto_invoice_marketplace_setting_save()
{
	$save = erp_auto_invoice_test_source('includes/settings/accounting.save.php');

	$start = strpos($save, "is_string(post_value('erp_auto_invoice_on'))");
	pg_assert_true($start !== false);
	$line = strpos($save, "erp_auto_invoice_marketplace = '\" . ((post_value('erp_auto_invoice_marketplace') == 1) ? 1 : 0) . \"',");
	pg_assert_true($line !== false, 'written as 0 or 1');
	pg_assert_true($line > $start, 'only with the select');
	pg_assert_true($line < strpos($save, '// The walk-in sales account'), 'inside its block');
	pg_assert_true(strpos($save, "waf_table_has_column('config', 'erp_auto_invoice_marketplace')") !== false, 'not before the step has run');

	$card = erp_auto_invoice_test_source('includes/settings/accounting.php');
	pg_assert_contains("pg_accounting_settings_switch('erp_auto_invoice_marketplace'", $card);
}

// A marketplace order is paid to the marketplace, which settles with the store
// later: its e-Archive states a payment intermediary, as PayPal and the
// redirect services do. The import leaves orders.payment_method empty, which
// stated no method at all (Paraşüt then sent "Other", İşbaşı no type).
function test_erp_auto_invoice_marketplace_order_pays_through_an_intermediary()
{
	pg_assert_same('ODEMEARACISI', erp_order_payment_method_code(array('type' => 'marketplace', 'payment_method' => '')));
	pg_assert_same('ODEMEARACISI', erp_order_payment_method_code(array('type' => 'marketplace', 'payment_method' => 'Offline Payment')));
	pg_assert_same('DIGER', erp_order_payment_method_code(array('type' => 'online', 'payment_method' => 'Offline Payment', 'erp_on_account' => '1')));
	pg_assert_same('EFT/HAVALE', erp_order_payment_method_code(array('type' => 'online', 'payment_method' => 'Offline Payment')));
	pg_assert_same('', erp_order_payment_method_code(array('type' => 'online', 'payment_method' => '')));
}
