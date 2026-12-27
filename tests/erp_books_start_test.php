<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the orders a shop that starts accounting later keeps out of the
 * invoice list (includes/erp/books_start.php): the day the books start, the
 * mark "Invoiced outside Pinegrap", and the places that ask.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/erp/order_bridge.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/order_flow.php');
require_once(PG_FUNCTIONS_DIR . '/includes/forms/invoice_order_form.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/accounting_settings_fold.php');

// Runs $work with the site in $zone and puts the zone back.
function erp_books_start_test_zone($zone, $work)
{
	$before = date_default_timezone_get();
	date_default_timezone_set($zone);

	try {
		return $work();
	} finally {
		date_default_timezone_set($before);
	}
}

function erp_books_start_test_order($overrides = array())
{
	return array_merge(array(
		'status' => 'complete', 'type' => 'online', 'paid_at' => '1790000000', 'erp_on_account' => '0', 'total' => '12000',
		'erp_invoice_id' => '0', 'erp_invoiced_outside' => '0', 'order_date' => '1790000000',
	), $overrides);
}

// The day begins at the site's own midnight: one moment is still the evening
// before in Los Angeles and already the day itself in Auckland.
function test_erp_books_start_is_judged_in_the_site_time_zone()
{
	foreach (array('Europe/Istanbul', 'America/Los_Angeles', 'Pacific/Auckland', 'UTC') as $zone) {
		erp_books_start_test_zone($zone, function () use ($zone) {
			$start = erp_books_start_time('2026-03-15');

			pg_assert_same('2026-03-15 00:00:00', date('Y-m-d H:i:s', $start), $zone);
			pg_assert_same('before_books', erp_order_kept_out(erp_books_start_test_order(array('order_date' => $start - 1)), $start), $zone . ': the last second of the day before');
			pg_assert_same('', erp_order_kept_out(erp_books_start_test_order(array('order_date' => $start)), $start), $zone . ': the first second of the day');
		});
	}

	$moment = gmmktime(20, 0, 0, 3, 14, 2026);
	$order = erp_books_start_test_order(array('order_date' => $moment));
	$los_angeles = erp_books_start_test_zone('America/Los_Angeles', function () { return erp_books_start_time('2026-03-15'); });
	$auckland = erp_books_start_test_zone('Pacific/Auckland', function () { return erp_books_start_time('2026-03-15'); });

	pg_assert_same('before_books', erp_order_kept_out($order, $los_angeles));
	pg_assert_same('', erp_order_kept_out($order, $auckland));
}

function test_erp_books_start_without_a_day_keeps_nothing_out()
{
	foreach (array('', '0000-00-00', null, 'soon') as $none) {
		pg_assert_same(0, erp_books_start_time($none));
	}

	pg_assert_same('', erp_order_kept_out(erp_books_start_test_order(array('order_date' => '1')), 0));
	pg_assert_same('', erp_order_kept_out(array(), 0), 'a row read before the upgrade');
}

function test_erp_books_start_typed_day()
{
	pg_assert_same(array('date' => '2026-04-06', 'error' => ''), erp_books_start_read(' 2026-04-06 '));
	pg_assert_same(array('date' => '', 'error' => ''), erp_books_start_read(''));
	pg_assert_same(array('date' => '', 'error' => ''), erp_books_start_read(array('2026-04-06')), 'not one value');

	foreach (array('2026-02-30', '06.04.2026', '0000-00-00', '9999-01-01', 'today') as $wrong) {
		pg_assert_true(erp_books_start_read($wrong)['error'] !== '', $wrong);
	}
}

// The one answer: a finished sale with no invoice that nothing keeps out.
function test_erp_books_start_order_to_invoice()
{
	$start = 1780000000;

	pg_assert_true(erp_order_to_invoice(erp_books_start_test_order(), $start));
	pg_assert_true(erp_order_to_invoice(erp_books_start_test_order(array('status' => 'exported')), $start));
	pg_assert_false(erp_order_to_invoice(erp_books_start_test_order(array('status' => 'cancelled')), $start));
	pg_assert_false(erp_order_to_invoice(erp_books_start_test_order(array('erp_invoice_id' => '4')), $start));
	pg_assert_false(erp_order_to_invoice(erp_books_start_test_order(array('erp_invoiced_outside' => '1')), $start));
	pg_assert_false(erp_order_to_invoice(erp_books_start_test_order(array('order_date' => '1779999999')), $start));
	pg_assert_same('invoiced_outside', erp_order_kept_out(erp_books_start_test_order(array('erp_invoiced_outside' => '1', 'order_date' => '5')), $start), 'the mark is said first');
}

// The conditions give the answer of the functions, and put every open order
// into exactly one of the three groups.
function test_erp_books_start_sql_agrees_with_the_function()
{
	if (!extension_loaded('pdo_sqlite')) {
		return;
	}

	$pdo = new PDO('sqlite::memory:');
	$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
	$pdo->exec('CREATE TABLE orders (id INTEGER, status TEXT, erp_invoice_id INTEGER, erp_invoiced_outside INTEGER, order_date INTEGER, follows_kind TEXT)');
	$start = 5000;
	$orders = array();

	foreach (array('complete', 'exported', 'cancelled', 'incomplete') as $status) {
		foreach (array(0, 9) as $invoice) {
			foreach (array(0, 1) as $outside) {
				foreach (array(4999, 5000) as $day) {
					foreach (array('', 'exchange', 'resend_lost') as $kind) {
						$orders[] = array('id' => count($orders) + 1, 'status' => $status, 'erp_invoice_id' => $invoice, 'erp_invoiced_outside' => $outside, 'order_date' => $day, 'follows_kind' => $kind);
					}
				}
			}
		}
	}

	foreach ($orders as $order) {
		$pdo->prepare('INSERT INTO orders VALUES (?, ?, ?, ?, ?, ?)')->execute(array_values($order));
	}

	$facts = array('start' => $start, 'outside' => true, 'resent' => true);
	$read = function ($group) use ($pdo, $facts) {
		return array_map('intval', $pdo->query('SELECT id FROM orders WHERE ' . erp_order_to_invoice_sql($group, 'orders', $facts) . ' ORDER BY id')->fetchAll(PDO::FETCH_COLUMN));
	};
	$expected = array('waiting' => array(), 'before' => array(), 'outside' => array());
	$sent_again = 0;

	foreach ($orders as $order) {
		if (erp_order_to_invoice($order, $start)) {
			$expected['waiting'][] = $order['id'];
		} elseif (in_array($order['status'], array('complete', 'exported'), true) && ($order['erp_invoice_id'] === 0)) {
			$why = erp_order_kept_out($order, $start);

			// Goods sent again are counted in no group.
			if ($why === 'sent_again') {
				$sent_again++;
			} else {
				$expected[($why === 'before_books') ? 'before' : 'outside'][] = $order['id'];
			}
		}
	}

	pg_assert_same(4, $sent_again);

	foreach ($expected as $group => $ids) {
		pg_assert_true(count($ids) > 0, $group);
		pg_assert_same($ids, $read($group), $group);
	}
}

// An order of goods sent again waits for no invoice; one given in exchange is
// a sale with a price of its own and does.
function test_erp_books_start_goods_sent_again_wait_for_no_invoice()
{
	foreach (array('resend_broken', 'resend_lost', 'resend_wrong', 'resend_other') as $kind) {
		$order = erp_books_start_test_order(array('total' => '0', 'follows_kind' => $kind));
		pg_assert_same('sent_again', erp_order_kept_out($order, 0), $kind);
		pg_assert_false(erp_order_to_invoice($order, 0), $kind);
		pg_assert_same('sent_again', erp_auto_invoice_decision('order_shipped', 'order_shipped', $order, ''), $kind);
	}

	$exchange = erp_books_start_test_order(array('follows_kind' => 'exchange'));
	pg_assert_same('', erp_order_kept_out($exchange, 0));
	pg_assert_same('', erp_auto_invoice_decision('order_shipped', 'order_shipped', $exchange, ''));
	pg_assert_same('invoiced_outside', erp_order_kept_out(erp_books_start_test_order(array('follows_kind' => 'resend_lost', 'erp_invoiced_outside' => '1')), 0));
}

// Before the upgrade there is no column to name and nothing is kept out.
function test_erp_books_start_sql_before_the_upgrade()
{
	$facts = array('start' => 0, 'outside' => false);

	foreach (array('waiting', 'before', 'outside') as $group) {
		pg_assert_false(strpos(erp_order_to_invoice_sql($group, 'orders', $facts), 'erp_invoiced_outside') !== false, $group);
		pg_assert_false(strpos(erp_order_to_invoice_sql($group, 'orders', $facts), 'follows_kind') !== false, $group);
	}

	pg_assert_contains('AND (1 = 0)', erp_order_to_invoice_sql('before', 'orders', $facts));
}

// The invoice an order gets on its own leaves both alone, each with a reason
// of its own; neither is a refusal the bell rings for.
function test_erp_books_start_automatic_invoice_leaves_them_alone()
{
	$filters = array('books_start' => 1780000000);

	pg_assert_same('', erp_auto_invoice_decision('order_paid', 'order_paid', erp_books_start_test_order(), '', $filters));
	pg_assert_same('before_books', erp_auto_invoice_decision('order_paid', 'order_paid', erp_books_start_test_order(array('order_date' => '1700000000')), '', $filters));
	pg_assert_same('invoiced_outside', erp_auto_invoice_decision('order_shipped', 'order_shipped', erp_books_start_test_order(array('erp_invoiced_outside' => '1')), '', $filters));
	pg_assert_same('before_books', erp_auto_invoice_decision('order_paid', 'order_paid',
		erp_books_start_test_order(array('type' => 'marketplace', 'order_date' => '1700000000')), '', $filters + array('marketplace' => true)), 'a marketplace order too');
	pg_assert_same('before_books', erp_auto_invoice_decision('order_paid', 'order_paid',
		erp_books_start_test_order(array('order_date' => '1700000000')), '', $filters, '', true), 'before the tax number, which rings the bell');
	pg_assert_same('invoiced', erp_auto_invoice_decision('order_paid', 'order_paid', erp_books_start_test_order(array('order_date' => '1700000000')), 'issued', $filters));
}

// The order's card: an unmarked order offers the mark beside its invoice; a
// marked one is out of the chain and issues only under an action of its own.
function test_erp_books_start_order_card_step()
{
	$step = array('label' => 'Invoice', 'state' => 'ready', 'title' => '', 'facts' => array(), 'action' => 'invoice', 'reason' => 'x', 'links' => array(), 'warn' => true);

	$open = erp_order_flow_outside_step($step, false);
	pg_assert_same('invoice', $open['action']);
	pg_assert_same('ready', $open['state']);
	pg_assert_same(array('invoice_outside'), array_column($open['choices'], 'action'));
	pg_assert_true($open['choices'][0]['confirm'] !== '');

	$marked = erp_order_flow_outside_step($step, true);
	pg_assert_same('invoice:outside', $marked['action'], 'a page drawn before the mark cannot issue it');
	pg_assert_true($marked['confirm'] !== '', 'asked first');
	pg_assert_same('unavailable', $marked['state'], 'not the next thing to do');
	pg_assert_same(array('invoice_outside_undo'), array_column($marked['choices'], 'action'));
	pg_assert_false(isset($marked['warn']));

	$blocked = erp_order_flow_outside_step(array('action' => '', 'state' => 'blocked') + $step, true);
	pg_assert_same('', $blocked['action'], 'what the provider refuses is not offered by the mark');
	pg_assert_false(isset($blocked['confirm']));
}

// The Summary of Invoice an Order says how many are kept out and why.
function test_erp_books_start_summary_names_what_is_kept_out()
{
	pg_assert_same('', pg_invoice_order_form_kept_out(array('orders' => 0)));

	$html = pg_invoice_order_form_kept_out(array('orders' => 3, 'can_mark' => true, 'before' => 300, 'outside' => 2, 'books_start' => '2026-03-15'));
	pg_assert_contains('300', $html);
	pg_assert_contains('erp_orders_to_invoice.php?show=before', $html);
	pg_assert_contains('erp_orders_to_invoice.php?show=outside', $html);
	pg_assert_contains('href="erp_orders_to_invoice.php"', $html);
	pg_assert_false(strpos(pg_invoice_order_form_kept_out(array('orders' => 3, 'can_mark' => true)), 'show=') !== false, 'nothing kept out, nothing said');
	pg_assert_same('', pg_invoice_order_form_kept_out(array('orders' => 3)), 'before the upgrade there is nothing to mark with');
}

function test_erp_books_start_settings_line_names_the_day()
{
	pg_assert_contains('15.03.2026', pg_accounting_fold_orders('off', false, '', array(), '15.03.2026')['line']);
	pg_assert_false(strpos(pg_accounting_fold_orders('off', false, '')['line'], 'books') !== false);
}

// Who asks: each place that counts or offers an order without an invoice
// goes through the one answer.
function test_erp_books_start_every_place_asks_the_one_answer()
{
	foreach (array(
		'add_erp_invoice.php' => 'erp_order_to_invoice_sql(',
		'includes/fn/erp_order_invoice_list.php' => 'erp_order_to_invoice_sql(',
		'includes/fn/erp_waybill_list.php' => 'erp_order_kept_out(',
		'includes/erp/profit.php' => 'erp_order_before_books_sql(',
		'includes/erp/vat_report.php' => 'erp_orders_kept_out_period(',
		'includes/erp/storefront.php' => 'erp_order_outside_sql(',
		'includes/erp/api_documents.php' => 'order_invoiced_outside',
	) as $file => $call) {
		pg_assert_contains($call, (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file), $file);
	}

	$bridge = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/erp/order_bridge.php');
	$writer = substr($bridge, strpos($bridge, 'function erp_invoice_from_order('), 2200);
	pg_assert_true(strpos($writer, 'erp_order_is_outside(') < strpos($writer, 'erp_invoice_from_order_locked('), 'the writer asks under the order\'s lock, before it writes');
}

function test_the_screens_read_the_kind_that_keeps_an_order_out()
{
	foreach (array('includes/erp/order_flow.php', 'includes/fn/erp_waybill_list.php') as $file) {
		$source = (string) file_get_contents(__DIR__ . '/../pinegrap/' . $file);
		pg_assert_true(preg_match("/(?:SELECT|'select' =>)[^;]*pg_schema_has\\('orders', 'follows_kind'\\)[^;]*AS follows_kind/", $source) === 1, $file . ' reads orders.follows_kind');
	}
}
