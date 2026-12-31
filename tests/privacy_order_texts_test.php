<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for what an erasure does with an order's cancellation reason, the
 * number of its EU VAT id with that number's copies, and the watchers named
 * on order lines (includes/fn/privacy_order_texts.php, privacy_vat_ids.php),
 * and for the readers of a number that was erased.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_order_texts.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_vat_ids.php');

function privacy_order_texts_test_run(array $rows)
{
	$in = tempnam(sys_get_temp_dir(), 'pg_order_');
	file_put_contents($in, json_encode($rows, JSON_UNESCAPED_UNICODE));
	exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/privacy_order_texts_run.php') . ' < ' . escapeshellarg($in) . ' 2>&1', $lines);
	unlink($in);
	$out = json_decode(implode("\n", $lines), true);
	pg_assert_true(is_array($out), 'the run answers: ' . substr(implode("\n", $lines), 0, 800));

	return $out;
}

// Any reason goes but the sentence the software writes itself, which the
// sweep finds its orders by. A kept one is no work left for a retention rule.
function test_privacy_order_cancellation_reason()
{
	$order = function ($id, $reason, $po = '') {
		return array('id' => $id, 'status' => 'cancelled', 'order_date' => 1000, 'cancellation_reason' => $reason, 'po_number' => $po, 'user_id' => 0, 'contact_id' => 0, 'ip_address' => 0);
	};
	$own = array('Cancelled automatically: bank transfer not received within 7 days.', 'Otomatik iptal: havale 10 gün içinde alınmadı.');

	foreach (array('an erasure' => false, 'a retention run' => true) as $what => $retention) {
		$out = privacy_order_texts_test_run(array('retention' => $retention, 'scope' => array('order_ids' => array(1, 2, 3, 4)), 'tables' => array('orders' => array(
			$order(1, 'Ayşe taşındı, 0532 123 45 67'), $order(2, $own[0]), $order(3, $own[1], 'PO Ayşe'), $order(4, ''), $order(5, 'Bob changed his mind', 'PO 5')))));
		$now = array_column($out['now']['orders'], null, 'id');

		pg_assert_same(array('', $own[0], $own[1], ''), array($now[1]['cancellation_reason'], $now[2]['cancellation_reason'], $now[3]['cancellation_reason'], $now[4]['cancellation_reason']), $what . ': the typed one goes, the software\'s own stays');
		pg_assert_same(array('', 'Bob changed his mind', 'PO 5'), array($now[3]['po_number'], $now[5]['cancellation_reason'], $now[5]['po_number']), $what . ': the PO number goes, another order is as it was');
		pg_assert_same(array(2, 2), array(intval($out['swept0']), intval($out['swept'])), $what . ': the sweep finds as many orders');
		pg_assert_same(array(array(1, 3, 5), array(5), array(5)), array($out['pending0'], $out['pending1'], $out['pending2']), $what . ': nothing of them is left to do');
	}
}

// The number and the check's reference go; the reverse charge, the day of
// the check and the figures stay, and so do other people's.
function test_privacy_order_vat_id()
{
	$order = function ($id, $vat, $exempt = 1) {
		return array('id' => $id, 'order_number' => 'N' . $id, 'status' => 'complete', 'order_date' => 1000, 'tax_exempt' => $exempt, 'vat_id' => $vat, 'vat_checked_at' => 1762200000, 'vat_request_id' => ($vat === '') ? '' : 'WAPI1', 'tax' => 0, 'total' => 11900);
	};
	$note = 'Reverse charge: VAT id DE123456789 confirmed by VIES on 2025-11-03 20:00.';
	$turkish = 'Tersine vergilendirme (reverse charge): KDV numarası DE123456789, VIES tarafından doğrulandı.';
	$rows = array(
		'scope'  => array('order_ids' => array(1, 2, 3, 4), 'user_ids' => array(9), 'account_ids' => array(7)),
		'tables' => array(
			'orders' => array($order(1, 'DE123456789'), $order(2, 'FR12345678901'), $order(3, '', 1), $order(4, 'DE123456789', 0), $order(5, 'DE999999999')),
			'subscriptions' => array(array('id' => 1, 'user_id' => 9, 'order_id' => 0), array('id' => 2, 'user_id' => 0, 'order_id' => 1), array('id' => 3, 'user_id' => 8, 'order_id' => 5)),
			'subscription_events' => array(
				array('id' => 1, 'subscription_id' => 1, 'kind' => 'vat_check', 'detail' => 'valid DE111111111 1762200000 1762200000 WAPI7'),
				array('id' => 2, 'subscription_id' => 2, 'kind' => 'vat_check', 'detail' => 'ended DE123456789 1762300000 1762200000'),
				array('id' => 3, 'subscription_id' => 3, 'kind' => 'vat_check', 'detail' => 'valid DE999999999 1762200000 1762200000 WAPI9'),
				array('id' => 4, 'subscription_id' => 1, 'kind' => 'status_active', 'detail' => 'DE111111111'),
			),
			'erp_invoices' => array(
				array('id' => 1, 'account_id' => 7, 'order_id' => 1, 'notes' => $note . ' Teşekkürler'),
				array('id' => 2, 'account_id' => 7, 'order_id' => 0, 'notes' => 'DE 123 456 789; 123456789, DE1234567890, 0123456789'),
				array('id' => 3, 'account_id' => 8, 'order_id' => 5, 'notes' => $note),
				array('id' => 4, 'account_id' => 7, 'order_id' => 0, 'notes' => $turkish),
			),
			'files' => array(array('id' => 1, 'erp_doc_type' => 'invoice', 'erp_doc_id' => 1), array('id' => 2, 'erp_doc_type' => 'waybill', 'erp_doc_id' => 2)),
		),
	);
	$out = privacy_order_texts_test_run($rows);
	$now = array_column($out['now']['orders'], null, 'id');

	pg_assert_same(array('*erased*', '*erased*', '', '*erased*', 'DE999999999'), array_column($out['now']['orders'], 'vat_id'), 'in every case, and nobody else\'s');
	pg_assert_same(array('', '', '', '', 'WAPI1'), array_column($out['now']['orders'], 'vat_request_id'), 'the reference goes too');

	foreach ($rows['tables']['orders'] as $before) {
		$after = $now[$before['id']];
		pg_assert_same(pg_vat_order_tax_mode($before['tax_exempt'], $before['vat_id']), pg_vat_order_tax_mode($after['tax_exempt'], $after['vat_id']), $before['id'] . ': taxed the same way');
		pg_assert_same(array(1762200000, 0, 11900), array(intval($after['vat_checked_at']), intval($after['tax']), intval($after['total'])), $before['id'] . ': the day and the figures stay');
	}

	pg_assert_same(array('valid *erased* 1762200000 1762200000', 'ended *erased* 1762300000 1762200000', 'valid DE999999999 1762200000 1762200000 WAPI9', 'DE111111111'), array_values($out['now']['checks']), 'a subscription\'s checks');
	pg_assert_same('*erased*', pg_subscription_vat_parts($out['now']['checks'][1])['id'], 'and they are still read');
	pg_assert_same(array(str_replace('DE123456789', '(erased)', $note) . ' Teşekkürler', '(erased); (erased), DE1234567890, 0123456789', $note, str_replace('DE123456789', '(silindi)', $turkish)), array_values($out['now']['notes']), 'the exact number alone leaves the notes of their invoices, a word in the note\'s language stands there');

	pg_assert_same(array(2 => 'N2'), $out['found1']['unshown'], 'named before: reverse charge and no kept invoice');
	pg_assert_contains('view_order.php?id=2', $out['html1'], 'with a link');
	pg_assert_same(array(array('orders' => array(), 'checks' => array(), 'notes' => array(), 'watchers' => array(), 'unshown' => array()), ''), array($out['found2'], $out['html2']), 'a second run finds nothing');
}

// An invoice several orders share keeps the number of each of them.
function test_privacy_order_vat_id_shared_invoice()
{
	$order = function ($id) {
		return array('id' => $id, 'order_number' => 'N' . $id, 'status' => 'complete', 'order_date' => 1000, 'tax_exempt' => 1, 'vat_id' => 'DE123456789', 'vat_checked_at' => 1762200000, 'vat_request_id' => '', 'tax' => 0, 'total' => 11900);
	};
	$out = privacy_order_texts_test_run(array(
		'scope'  => array('order_ids' => array(1, 2, 3), 'user_ids' => array(), 'account_ids' => array(7)),
		'tables' => array(
			'orders' => array($order(1), $order(2), $order(3), $order(4)),
			'erp_invoices' => array(array('id' => 1, 'account_id' => 7, 'order_id' => 0, 'notes' => ''), array('id' => 2, 'account_id' => 7, 'order_id' => 0, 'notes' => '')),
			'erp_invoice_items' => array(
				array('invoice_id' => 1, 'line_no' => 1, 'order_id' => 1), array('invoice_id' => 1, 'line_no' => 2, 'order_id' => 2), array('invoice_id' => 1, 'line_no' => 3, 'order_id' => 4),
				array('invoice_id' => 2, 'line_no' => 1, 'order_id' => 3), array('invoice_id' => 2, 'line_no' => 2, 'order_id' => 4),
			),
			'files' => array(array('id' => 1, 'erp_doc_type' => 'invoice', 'erp_doc_id' => 1)),
		),
	));

	pg_assert_same(array(3 => 'N3'), $out['found1']['unshown'], 'the invoice with a file stands for orders 1 and 2; the one without for 3');
}

// The checks an earlier run found are read again though their subscription names nobody.
function test_privacy_vat_checks_kept_for_a_later_run()
{
	$out = privacy_order_texts_test_run(array(
		'scope'  => array('order_ids' => array(), 'user_ids' => array(9), 'account_ids' => array(7), 'vat_check_ids' => array(1)),
		'tables' => array(
			'subscriptions' => array(array('id' => 1, 'user_id' => 0, 'order_id' => 0)),
			'subscription_events' => array(
				array('id' => 1, 'subscription_id' => 1, 'kind' => 'vat_check', 'detail' => 'valid DE111111111 1762200000 1762200000 WAPI7'),
				array('id' => 2, 'subscription_id' => 1, 'kind' => 'vat_check', 'detail' => 'valid DE222222222 1762200000 1762200000 WAPI8'),
			),
			'erp_invoices' => array(array('id' => 1, 'account_id' => 7, 'order_id' => 0, 'notes' => 'DE111111111, DE222222222')),
		),
	));

	pg_assert_same(array('valid *erased* 1762200000 1762200000', 'valid DE222222222 1762200000 1762200000 WAPI8'), array_values($out['now']['checks']), 'the kept check alone');
	pg_assert_same(array('(erased), DE222222222'), array_values($out['now']['notes']), 'and its number leaves the notes');
}

// A shop's retention setting takes no tax number: no rule runs the entries.
function test_privacy_order_vat_id_and_retention()
{
	foreach (array_keys(pg_privacy_rules_catalogue()) as $rule) {
		pg_assert_same(array(), array_intersect(array('order_vat_ids', 'subscription_vat_checks', 'invoice_vat_notes', 'order_line_watchers'), pg_privacy_rule_entries($rule)), $rule);
	}

	pg_assert_false(isset(pg_privacy_rule_cart_fields()['vat_id']), 'nor does the field set of the orders');
}

// One function says the number was erased, and every reader asks it.
function test_privacy_order_vat_id_readers()
{
	$order = array('tax_exempt' => '1', 'vat_id' => PG_VAT_ID_ERASED, 'vat_checked_at' => 1762200000, 'vat_request_id' => '');

	pg_assert_true(pg_vat_id_erased(PG_VAT_ID_ERASED) && !pg_vat_id_erased('') && !pg_vat_id_erased('DE123456789'), 'the mark alone');
	pg_assert_same(array('Erased', 'DE123456789', ''), array_map('pg_vat_id_shown', array(PG_VAT_ID_ERASED, 'DE123456789', '')), 'what a person reads');
	pg_assert_contains('Reverse charge: the VAT id (erased) was confirmed by VIES on ', pg_vat_order_note($order), 'the note keeps the reason and the day');
	pg_assert_false(strpos(pg_vat_order_note($order), PG_VAT_ID_ERASED) !== false, 'the mark is not printed');

	$lines = array(array('rate' => 19, 'country' => 'FR', 'ship_to_id' => 1), array('rate' => 19, 'country' => 'DE', 'ship_to_id' => 2));
	pg_assert_same(pg_vat_reverse_charge_lines($lines, pg_vat_order_tax_mode(1, 'FR12345678901'), 'DE'), pg_vat_reverse_charge_lines($lines, pg_vat_order_tax_mode(1, PG_VAT_ID_ERASED), 'DE'), 'the lines are taxed as before');

	foreach (array('', 'DE', 'FR', 'IE', 'ES', 'GR') as $country) {
		$check = pg_vat_check(PG_VAT_ID_ERASED, array('country' => $country, 'fresh' => true, 'http' => function () { throw new Exception('asked'); }));
		pg_assert_same('malformed', $check['status'], 'VIES is not asked, ' . $country);
	}

	pg_assert_contains("(o.vat_id NOT IN ('', '" . PG_VAT_ID_ERASED . "'))", pg_subscription_vat_rows_sql(), 'nor for a renewal');
	pg_assert_same(array('tax_exempt' => 1), pg_subscription_renewal_tax_columns($order), 'nor is it copied to another order');
}

// No index serves the watcher: the lines come in batches, whatever the size.
function test_privacy_order_line_watchers()
{
	$lines = array(array('id' => 1, 'add_watcher' => 'Ayse@Example.com'), array('id' => 2, 'add_watcher' => 'ayse'), array('id' => 3, 'add_watcher' => 'ayse2'), array('id' => 4, 'add_watcher' => ''), array('id' => 5, 'add_watcher' => 'bob'));

	for ($id = 100; $id < 1600; $id++) {
		$lines[] = array('id' => $id, 'add_watcher' => ($id % 2) ? 'ayse' : 'bob');
	}

	$out = privacy_order_texts_test_run(array('scope' => array('watchers' => array('ayse@example.com', 'ayse')), 'tables' => array('order_items' => $lines)));

	pg_assert_same(752, count($out['found1']['watchers']), 'every line that names them');
	pg_assert_same(array('', '', 'ayse2', '', 'bob'), array_values($out['now']['lines']), 'and no other');
	pg_assert_same(array(), $out['found2']['watchers'], 'a second run finds none');
	pg_assert_same(array(), privacy_order_texts_test_run(array('scope' => array('watchers' => array('', ' ')), 'tables' => array('order_items' => array_slice($lines, 0, 5))))['found1']['watchers'], 'an empty name finds nothing');
}
