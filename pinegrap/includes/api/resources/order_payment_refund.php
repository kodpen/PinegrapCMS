<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

// What View Order records about an order's money: a payment that arrived
// (POST /orders/{id}/payment, the screen's Payment Received), that record
// taken back (POST /orders/{id}/payment/undo), the refund a cancelled order
// still owes (POST /orders/{id}/refund, "Mark refund as processed") and money
// of an order that stays, sent back through its payment service (the same
// route with method service, "Confirm Refund").
//
// Every write is the screen's own function, behind the screen's own gate:
// pg_order_record_payment(), pg_order_unmark_paid(),
// pg_order_refund_mark_processed(), pg_credit_refund_cancelled_order() and
// pg_order_refund_send().
// A repeat answers 200 with changed false: nothing is written, nobody is
// mailed. An amount the caller sends is only compared: another one than the
// order waits for is refused, so a part of it is never recorded as the whole.

if (!defined('PG_API_ENTRY') && !defined('PG_API_PANEL')) {
	exit;
}

require_once(dirname(dirname(__FILE__)) . '/record_numbers.php');

require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_refund_processed.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_refund.php');
require_once(dirname(__FILE__) . '/orders.php');

// The whole orders row, or 404: the gates read columns an older schema lacks,
// and what a missing one means is theirs to say.
function api_order_money_row($id) {

	$row = api_row("SELECT * FROM orders WHERE id = '" . (int)$id . "' LIMIT 1");

	if ($row === null) {

		api_fail_not_found(lang('Order'));

	}

	return $row;

}

// Answers 503 before the update that adds a column the route is about.
function api_order_money_ready_or_fail($column) {

	if (!pg_schema_has('orders', $column)) {

		api_fail(503, 'service_unavailable', lang('The database has not been upgraded yet. Run the software update first.'));

	}

}

// The currency every amount of an order is in.
function api_order_money_currency($row) {

	return pg_order_amount_currency($row, defined('BASE_CURRENCY_CODE') ? BASE_CURRENCY_CODE : '');

}

// The refusal of an amount or a currency that is not the one the order waits
// for, or null. $expected is in hundredths, as every amount of an order is,
// whatever decimals its currency has: 5000 yen is 500000. Pure.
function api_order_money_mismatch($params, $expected, $currency) {

	if (isset($params['currency']) && (trim((string)$params['currency']) !== '')
		&& (strtoupper(trim((string)$params['currency'])) !== strtoupper((string)$currency))) {

		return array('http' => 409, 'code' => 'currency_mismatch', 'field' => 'currency',
			'message' => lang(array('string' => 'The amounts of this order are in {var:1}. Nothing was recorded.', 'vars' => array((string)$currency))));

	}

	if (isset($params['amount']) && ((int)$params['amount'] !== (int)$expected)) {

		return array('http' => 409, 'code' => 'amount_mismatch', 'field' => 'amount',
			'message' => lang(array('string' => 'The amount sent is {var:1}, but this order waits for {var:2} ({var:3}, in hundredths). Nothing was recorded: a part is not recorded as the whole.',
				'vars' => array((string)(int)$params['amount'], (string)(int)$expected, (string)$currency))));

	}

	return null;

}

// The payment an order waits for now: part ('gift_card_short', what its gift
// cards left unpaid, or 'payment', its own payment) and amount, or null. The
// part is the one a press on the screen would record
// (pg_order_record_payment_plan()); what was received on the order's ERP
// invoice already is not waited for (pg_order_cod_remainder()). $row carries
// received and returned. Pure.
function api_order_payment_awaited($row) {

	if (!pg_order_awaiting_payment($row)) {

		return null;

	}

	$part = pg_order_record_payment_plan($row);

	require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_return_paid.php');

	return array(
		'part'   => $part,
		'amount' => ($part === 'gift_card_short')
			? pg_order_short_asked($row)
			: pg_order_cod_remainder(array('gift_card_short' => 0) + $row)
	);

}

// What POST /orders/{id}/payment does with an order as it stands: do is
// 'record', 'unchanged' (this payment is recorded already) or 'refuse', with
// http, code, field and message. Pure but for the settings its readers ask.
function api_order_payment_decide($row, $params, $currency) {

	$refuse = function ($http, $code, $message, $field = null) {

		return array('do' => 'refuse', 'http' => $http, 'code' => $code, 'field' => $field, 'message' => $message, 'awaited' => null);

	};

	if ((string)$row['status'] === 'cancelled') {

		return $refuse(409, 'order_cancelled', lang('This order was cancelled, so a payment cannot be recorded on it.'));

	}

	if ((string)$row['status'] === 'incomplete') {

		return $refuse(409, 'order_incomplete', lang('This order was never placed, so a payment cannot be recorded on it.'));

	}

	$awaited = api_order_payment_awaited($row);

	// A rest the order asks for no more was not paid (pg_order_short_asked()).
	if (((string)($params['part'] ?? '') === 'gift_card_short') && ((int)($row['gift_card_short'] ?? 0) > 0)
		&& (($awaited === null) || ($awaited['part'] !== 'gift_card_short'))) {

		return $refuse(409, 'not_awaiting_payment', lang('This order is not awaiting payment.'));

	}

	if ($awaited === null) {

		// Paid already, or nothing was to be paid. Anything else is an order
		// of which the store does not know whether it was paid.
		if (((int)$row['paid_at'] > 0) || ((int)round((float)$row['total']) <= 0)) {

			return array('do' => 'unchanged', 'awaited' => null);

		}

		return $refuse(409, 'not_awaiting_payment', lang('This order is not awaiting payment.'));

	}

	// Its money is recorded on the invoice it shares with other orders.
	if ((string)($row['shared_invoice'] ?? '') !== '') {

		return $refuse(409, 'shared_invoice', (string)$row['shared_invoice']);

	}

	$part = isset($params['part']) ? (string)$params['part'] : '';

	$both = ($awaited['part'] === 'gift_card_short') && pg_order_payment_not_arrived($row);

	// Two payments wait: without the part, a repeat of the call that recorded
	// the first would record the second, which nobody reported.
	if ($both && ($part === '')) {

		return $refuse(422, 'validation_failed', lang('This order waits for two payments: the part its gift cards did not cover, and its own payment. Send part to say which one arrived.'), 'part');

	}

	if (($part !== '') && ($part !== $awaited['part'])) {

		if ($both) {

			return $refuse(409, 'gift_card_part_first', lang('The part the gift cards did not cover is recorded first, then the payment.'), 'part');

		}

		return array('do' => 'unchanged', 'awaited' => $awaited);

	}

	$mismatch = api_order_money_mismatch($params, $awaited['amount'], $currency);

	if ($mismatch !== null) {

		return array('do' => 'refuse', 'awaited' => $awaited) + $mismatch;

	}

	return array('do' => 'record', 'awaited' => $awaited);

}

// The order with what its ERP invoice received and gave back, read once more
// each time: under the lock the answer may be another one.
function api_order_payment_read($id) {

	$row = api_order_money_row($id);

	$row['received'] = pg_order_erp_received((int)$id);

	$row['returned'] = pg_order_erp_returned((int)$id);

	// Without the invoice's number: the right to orders does not read invoices.
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_payment_received.php');

	$row['shared_invoice'] = pg_order_shared_invoice_refusal((int)$id, false);

	return $row;

}

function api_order_payment_refuse_if($decision) {

	if ($decision['do'] !== 'refuse') {

		return;

	}

	if ($decision['http'] === 422) {

		api_fail_validation($decision['message'], $decision['field']);

	}

	api_fail($decision['http'], $decision['code'], $decision['message'], $decision['field']);

}

// What the Site Log line that names the application says, beside the line the
// screen's own function writes: the order, the application and its key.
function api_order_money_log_vars($row, $app) {

	return array($row['order_number'], $app['name'], $app['api_key']);

}

// The order as GET /orders lists it, after a write.
function api_order_money_order($id) {

	return api_order_present(api_order_row_shipping(api_row(api_order_select() . " WHERE orders.id = '" . (int)$id . "' LIMIT 1")));

}

// The answer's own part: what was recorded, and what the order still waits
// for. $awaited is null or api_order_payment_awaited().
function api_order_payment_answer($changed, $recorded, $awaited, $notice, $currency) {

	$money = function ($payment) use ($currency) {

		return ($payment === null) ? null : array(
			'part'     => $payment['part'],
			'amount'   => api_money($payment['amount']),
			'currency' => $currency
		);

	};

	return array(
		'changed'         => $changed,
		'recorded'        => $money($recorded),
		'still_awaited'   => $money($awaited),
		'customer_notice' => $notice
	);

}

// Refuse a call that would have orders paid whose gift cards are not made yet
// with 403 moves_money_closed when the caller is an app connected by sign-in
// over MCP ('moves_money_path'): the payment makes cards that are money to
// spend. The one gate of every route that records a payment or closes an
// order's invoice, asked before api_dry_run_stop() so a dry run is refused
// too; $order_ids is one order or a list of the orders the call would pay.
// The REST API, an application key and a team devices session pass.
function api_orders_payment_cards_gate($order_ids, $field = 'id') {

	if (!pg_order_gift_cards_caller_closed()) {

		return;

	}

	foreach (array_unique(array_map('intval', (array)$order_ids)) as $id) {

		// On an order already paid no payment makes them, only a person.
		$waiting = ($id > 0) ? pg_order_gift_cards_waiting($id) : array();

		if (in_array(false, array_column($waiting, 'paid'), true)) {

			list($status, $code, $message) = pg_mcp_money_closed_refusal();

			api_fail($status, $code, $message, $field);

		}

	}

}

// POST /orders/{id}/payment
function api_orders_payment_record($params) {

	$id = (int)$params['id'];

	$row = api_order_payment_read($id);

	api_order_money_ready_or_fail('paid_at');

	$currency = api_order_money_currency($row);

	$sender = defined('EMAIL_ADDRESS') ? (string)EMAIL_ADDRESS : '';

	$decision = api_order_payment_decide($row, $params, $currency);

	api_order_payment_refuse_if($decision);

	if ($decision['do'] === 'record') {

		api_orders_payment_cards_gate($id);

	}

	if (api_dry_run_requested()) {

		$recording = ($decision['do'] === 'record');

		$after = $row;

		if ($recording && ($decision['awaited']['part'] === 'gift_card_short')) {

			$after['gift_card_short'] = 0;

		} elseif ($recording) {

			$after['paid_at'] = time();

		}

		api_dry_run_stop('updated', 'order_payment', array('order_id' => $id) + api_order_payment_answer(
			$recording,
			$recording ? $decision['awaited'] : null,
			api_order_payment_awaited($after),
			$recording ? pg_order_paid_mail_notice($row, $decision['awaited']['part'], $sender) : 'nothing_new',
			$currency));

	}

	// Under the lock a cancellation and a restore take, so that a payment is
	// never recorded on an order that is being cancelled. Read again under
	// it: another call may have recorded this payment meanwhile.
	if (!pg_order_cancel_lock($id)) {

		api_fail(409, 'order_busy', pg_order_cancel_busy_message());

	}

	$row = api_order_payment_read($id);

	$decision = api_order_payment_decide($row, $params, $currency);

	$changed = false;

	$notice = 'nothing_new';

	if ($decision['do'] === 'record') {

		$app = api_current_app();

		$audit_before = pg_audit_fetch('orders', $id);

		// The part is named: a press on the screen takes no lock, and one
		// that recorded the gift cards' part since the read above would leave
		// the order's own payment to be recorded here.
		$changed = pg_order_record_payment($id, (int)$app['owner']['id'], $decision['awaited']['part']);

		if ($changed) {

			$notice = pg_order_paid_mail_notice($row, $decision['awaited']['part'], $sender);

			log_activity(lang(array(
				'string' => 'The payment of order ({var:1}) was recorded through the API by the application {var:2} (key {var:3}).',
				'vars'   => api_order_money_log_vars($row, $app)
			)), $app['owner']['username']);

			pg_audit_record('update', 'orders', $id, $audit_before);

		}

	}

	pg_order_cancel_unlock($id);

	api_order_payment_refuse_if($decision);

	api_ok(api_order_money_order($id) + api_order_payment_answer(
		$changed,
		$changed ? $decision['awaited'] : null,
		api_order_payment_awaited(api_order_payment_read($id)),
		$notice,
		$currency));

}

// What the screen warns of before a payment is taken back: the number of the
// order's ERP invoice that still reads paid, and the days after which the
// store cancels an unpaid order when this one is older than that; null each
// when there is none.
function api_order_payment_undo_warnings($row) {

	$invoice = (defined('ERP_ENABLED') && ERP_ENABLED && ((int)($row['erp_invoice_id'] ?? 0) > 0))
		? (string)db_value("SELECT full_number FROM erp_invoices WHERE id = '" . (int)$row['erp_invoice_id'] . "' AND status = 'paid'")
		: '';

	$days = pg_order_payment_undo_cancel_days($row, defined('ECOMMERCE_OFFLINE_PAYMENT_CANCEL_DAYS') ? ECOMMERCE_OFFLINE_PAYMENT_CANCEL_DAYS : 0, time());

	return array(
		'paid_invoice'     => ($invoice !== '') ? $invoice : null,
		'auto_cancel_days' => ($days > 0) ? $days : null
	);

}

// What POST /orders/{id}/payment/undo does with an order as it stands: '' to
// take the payment back, 'unchanged' when the order waits for it already,
// else the screen's own refusal (pg_order_payment_undo_refusal()). Pure but
// for the settings its readers ask.
function api_order_payment_undo_decide($row, $returned) {

	$refusal = pg_order_payment_undo_refusal($row, $returned);

	if ($refusal === '') {

		return '';

	}

	$by_hand = ((string)$row['payment_method'] === 'Offline Payment') || pg_order_card_uncharged($row);

	return ($by_hand && pg_order_payment_not_arrived($row)) ? 'unchanged' : $refusal;

}

// POST /orders/{id}/payment/undo
function api_orders_payment_undo($params) {

	$id = (int)$params['id'];

	$row = api_order_money_row($id);

	api_order_money_ready_or_fail('paid_at');

	$warnings = api_order_payment_undo_warnings($row);

	$decision = api_order_payment_undo_decide($row, pg_order_has_return($id));

	if (($decision !== '') && ($decision !== 'unchanged')) {

		api_fail(409, 'payment_not_undoable', $decision);

	}

	api_dry_run_stop('updated', 'order_payment', array('order_id' => $id, 'changed' => ($decision === '')) + $warnings);

	$changed = false;

	if ($decision === '') {

		$app = api_current_app();

		$audit_before = pg_audit_fetch('orders', $id);

		$changed = pg_order_unmark_paid($id, (int)$app['owner']['id']);

		if ($changed) {

			log_activity(lang(array(
				'string' => 'The payment of order ({var:1}) was taken back through the API by the application {var:2} (key {var:3}).',
				'vars'   => api_order_money_log_vars($row, $app)
			)), $app['owner']['username']);

			pg_audit_record('update', 'orders', $id, $audit_before);

		} else {

			// Changed since the check: the order as it stands gives the reason.
			$decision = api_order_payment_undo_decide(api_order_money_row($id), pg_order_has_return($id));

			if (($decision !== '') && ($decision !== 'unchanged')) {

				api_fail(409, 'payment_not_undoable', $decision);

			}

		}

	}

	api_ok(api_order_money_order($id) + array('changed' => $changed) + $warnings);

}

// What a cancelled order still owes back: the payment money and the gift card
// part, nothing once its refund was made or recorded. Recording it leaves
// refunded_amount as it is, so the sum alone (pg_order_cancel_refund_owed())
// would still name it.
function api_order_refund_owed($row) {

	return pg_order_refund_waits($row['refund_status'])
		? pg_order_cancel_refund_owed($row)
		: array('payment' => 0, 'gift_card' => 0, 'total' => 0);

}

// What POST /orders/{id}/refund does with an order as it stands: do is
// 'record', 'unchanged' (its refund was made or recorded already) or
// 'refuse'. $credit_refusal is why store credit cannot be given, '' when it
// can or was not asked for. Pure.
function api_order_refund_decide($row, $params, $owed, $currency, $credit_refusal) {

	if ((string)$row['refund_status'] === 'refunded') {

		return array('do' => 'unchanged');

	}

	if (!pg_order_refund_waits($row['refund_status'])) {

		return array('do' => 'refuse', 'http' => 409, 'code' => 'no_refund_waiting', 'field' => null,
			'message' => lang('This order is not waiting for a refund.'));

	}

	if (((string)$params['method'] === 'store_credit') && isset($params['reference']) && (trim((string)$params['reference']) !== '')) {

		return array('do' => 'refuse', 'http' => 422, 'code' => 'validation_failed', 'field' => 'reference',
			'message' => lang('A reference belongs to a refund made another way. Store credit has its card as the reference.'));

	}

	if ($credit_refusal !== '') {

		return array('do' => 'refuse', 'http' => 409, 'code' => 'store_credit_unavailable', 'field' => 'method', 'message' => $credit_refusal);

	}

	$mismatch = api_order_money_mismatch($params, $owed['total'], $currency);

	return ($mismatch !== null) ? (array('do' => 'refuse') + $mismatch) : array('do' => 'record');

}

// Why what a cancelled order owes cannot be given as store credit, '' when it
// can: the conditions under which View Order offers it, in the words of
// pg_credit_refund_cancelled_order().
function api_order_refund_credit_refusal($row, $owed) {

	if ((string)$row['status'] !== 'cancelled') {

		return lang('This order is not waiting for a refund.');

	}

	if (!pg_credit_refund_possible(pg_order_rights_user_id($row))) {

		return lang('This order has no customer account to give store credit to.');

	}

	if ((int)$owed['total'] <= 0) {

		return lang('The refund amount must be greater than 0.');

	}

	if (pg_credit_refund_cancel_owed($row, $owed)['total'] <= 0) {

		return pg_credit_refund_sent_text();

	}

	return (pg_order_card_rate($row) === null) ? pg_credit_refund_rate_error() : '';

}

// Store credit is money to spend and a refund through the payment service
// sends money, so both are closed to an app connected by sign-in over MCP
// ('moves_money_path'), a dry run included. The REST API,
// an application key and a team devices session pass; includes/mcp/tools.php
// is loaded only over MCP.
function api_order_refund_money_gate() {

	if (!function_exists('pg_mcp_caller_money_closed') || !pg_mcp_caller_money_closed()) {

		return;

	}

	list($status, $code, $message) = pg_mcp_money_closed_refusal();

	api_fail($status, $code, $message, 'method');

}

// The amounts a cancelled order owes, as an answer carries them.
function api_order_refund_owed_present($owed) {

	return array(
		'payment'   => api_money($owed['payment']),
		'gift_card' => api_money($owed['gift_card']),
		'total'     => api_money($owed['total'])
	);

}

// POST /orders/{id}/refund
function api_orders_refund_record($params) {

	$id = (int)$params['id'];

	$credit = ((string)$params['method'] === 'store_credit');

	$service = ((string)$params['method'] === 'service');

	if ($credit || $service) {

		api_order_refund_money_gate();

	}

	if ($service) {

		api_orders_refund_service($params);

		return;

	}

	foreach (array('lines', 'refunded_was', 'notify', 'message', 'cancel_booking', 'put_stock_back') as $field) {

		if (isset($params[$field])) {

			api_fail_validation(lang(array('string' => '{var:1} belongs to method service only.', 'vars' => array($field))), $field);

		}

	}

	$row = api_order_money_row($id);

	api_order_money_ready_or_fail('refund_status');

	$currency = api_order_money_currency($row);

	$owed = api_order_refund_owed($row);

	$decision = api_order_refund_decide($row, $params, $owed, $currency,
		($credit && pg_order_refund_waits($row['refund_status'])) ? api_order_refund_credit_refusal($row, $owed) : '');

	api_order_payment_refuse_if($decision);

	$recording = ($decision['do'] === 'record');

	$none = array('payment' => 0, 'gift_card' => 0, 'total' => 0);

	$confirmed = !empty($params['confirm_money_elsewhere']);

	require_once(PG_FUNCTIONS_DIR . '/includes/fn/refund_money_elsewhere.php');

	if (api_dry_run_requested()) {

		$elsewhere = pg_refund_elsewhere($id, $recording ? (int)$owed['payment'] : 0);

		if (pg_refund_elsewhere_asks($elsewhere, $confirmed)) {

			api_fail(409, 'refund_money_elsewhere', pg_refund_elsewhere_text($elsewhere), 'confirm_money_elsewhere');

		}

		$detail = array(
			'order_id'    => $id,
			'changed'     => $recording,
			'method'      => $recording ? (string)$params['method'] : null,
			'currency'    => $currency,
			'owed_before' => api_order_refund_owed_present($owed),
			'owed_after'  => api_order_refund_owed_present($none)
		);

		// The card is in the store's base currency, with the site's bonus.
		if ($recording && $credit) {

			$credit_owed = pg_credit_refund_cancel_owed($row, $owed);

			$detail['store_credit_amount'] = api_money(pg_credit_refund_card_base((int)$credit_owed['total'], (int)$credit_owed['payment'], pg_credit_refund_bonus(), pg_order_card_rate($row), pg_order_money_step($id)));

		}

		api_dry_run_stop('updated', 'order_refund', $detail);

	}

	$changed = false;

	$card = null;

	$notice = 'nothing_new';

	if ($recording) {

		$app = api_current_app();

		$audit_before = pg_audit_fetch('orders', $id);

		if ($credit) {

			$done = pg_credit_refund_cancelled_order($id, (int)$app['owner']['id'], (int)$owed['total'], $confirmed);

			$changed = $done['ok'];

			if ($changed) {

				$card = array('id' => (int)$done['card_id'], 'amount' => api_money($done['credit']),
					'currency' => defined('BASE_CURRENCY_CODE') ? (string)BASE_CURRENCY_CODE : '');

				$notice = $done['mailed'] ? 'email' : 'none';

			}

		} else {

			$done = pg_order_refund_mark_processed($id, isset($params['reference']) ? $params['reference'] : '', (int)$owed['total'], $confirmed);

			$changed = $done['ok'];

			$notice = $changed ? 'none' : 'nothing_new';

		}

		// Part of the money pays another invoice, and nobody confirmed.
		if (($done['code'] ?? '') === 'money_elsewhere') {

			api_fail(409, 'refund_money_elsewhere', $done['error'], 'confirm_money_elsewhere');

		}

		// Another refund of the order waits for a clear answer.
		if (($done['code'] ?? '') === 'refund_unclear') {

			api_fail(409, 'refund_unclear', $done['error'], null, null, (int)$done['attempt']);

		}

		if ($changed) {

			log_activity(lang(array(
				'string' => 'The refund of order ({var:1}) was recorded through the API by the application {var:2} (key {var:3}).',
				'vars'   => api_order_money_log_vars($row, $app)
			)), $app['owner']['username']);

			pg_audit_record($credit ? 'refund' : 'update', 'orders', $id, $audit_before);

		} else {

			// Somebody recorded it since the read above: that is the state
			// asked for. Anything else is the function's own refusal.
			$now = api_order_money_row($id);

			if ((string)$now['refund_status'] !== 'refunded') {

				api_fail(409, 'refund_refused', $done['error']);

			}

		}

	}

	$after = api_order_money_row($id);

	api_ok(api_order_money_order($id) + array(
		'changed'          => $changed,
		'method'           => $changed ? (string)$params['method'] : null,
		'owed_before'      => api_order_refund_owed_present($changed ? $owed : api_order_refund_owed($after)),
		'owed_after'       => api_order_refund_owed_present(api_order_refund_owed($after)),
		'refund_reference' => (string)$after['refund_reference'],
		'store_credit'     => $card,
		'service_refund'   => null,
		'customer_notice'  => $notice
	));

}

// The quantities a caller chose, refund line id => quantity as text, or a
// refusal (field errors). $source is null where the refund is an amount;
// $needed false lets the lines out, which leaves the amount. Pure.
function api_order_refund_lines_read($raw, $source, $needed = true) {

	$open = array();

	foreach (is_array($source) ? $source['lines'] : array() as $line) {

		if ((float)$line['remaining_qty'] > 0.00001) {

			$open[(int)$line['id']] = $line;

		}

	}

	if (empty($open)) {

		return empty($raw)
			? array('quantities' => null, 'errors' => array())
			: array('quantities' => null, 'errors' => array(array('field' => 'lines', 'code' => 'lines_not_used', 'message' => lang('This order is refunded by amount. Send amount and leave lines out.'))));

	}

	if (empty($raw) && !$needed) {

		return array('quantities' => null, 'errors' => array());

	}

	pg_order_refund_lines_load();

	if (empty($raw)) {

		$errors = array(array('field' => 'lines', 'code' => 'lines_required',
			'message' => lang('This order is refunded by line, as its return invoice will be. Send lines: each line_id with the quantity to give back. What is left on each line is in errors.')));

		foreach ($open as $line_id => $line) {

			$errors[] = array('field' => 'lines', 'code' => 'line_open',
				'message' => 'line_id ' . $line_id . ', quantity ' . erp_quantity_out($line['remaining_qty']) . ': ' . trim((string)$line['description']));

		}

		return array('quantities' => null, 'errors' => $errors);

	}

	$quantities = array();

	$errors = array();

	foreach ($raw as $index => $line) {

		$line_id = (is_array($line) && isset($line['line_id']) && pg_is_whole_number($line['line_id'])) ? (int)$line['line_id'] : 0;

		$quantity = (is_array($line) && isset($line['quantity']) && (is_int($line['quantity']) || is_float($line['quantity']) || is_string($line['quantity'])) && is_numeric($line['quantity'])) ? (float)$line['quantity'] : 0.0;

		if (!isset($open[$line_id]) || isset($quantities[$line_id])) {

			$errors[] = array('field' => 'lines[' . $index . '].line_id', 'code' => 'line_unknown', 'message' => lang('This is not a line of the order with something left to refund, or it is sent twice.'));

		} elseif ($quantity <= 0) {

			$errors[] = array('field' => 'lines[' . $index . '].quantity', 'code' => 'quantity_invalid', 'message' => lang('The quantity must be a number greater than 0.'));

		} else {

			$quantities[$line_id] = erp_quantity_out($quantity);

		}

	}

	return array('quantities' => $quantities, 'errors' => $errors);

}

// What the buyer hears of a refund through the payment service: email (the
// refund's own), cancellation_email (the order was cancelled with it and that
// mail goes instead), marketplace, or none. $refusal is
// pg_order_refund_mail_refusal(), $cancel_status the cancellation's answer,
// null when nothing is cancelled. Pure.
function api_order_refund_service_notice($order, $asked, $refusal, $cancel_status, $cancel_mails) {

	if (!pg_order_cancellation_mails_customer($order)) {

		return 'marketplace';

	}

	if ($refusal !== '') {

		return 'none';

	}

	if (pg_order_refund_mail_due($asked, $cancel_status, $cancel_mails)) {

		return 'email';

	}

	return ($cancel_mails && ($cancel_status === 'success')) ? 'cancellation_email' : 'none';

}

// A plan that was refused, as the answer of the call.
function api_order_refund_service_refuse($plan, $currency) {

	if (in_array($plan['code'], array('lines_refused', 'amount_refused'), true)) {

		api_fail_validation($plan['error'], $plan['field']);

	}

	if ($plan['code'] === 'not_found') {

		api_fail_not_found(lang('Order'));

	}

	if ($plan['code'] === 'money_elsewhere') {

		api_fail(409, 'refund_money_elsewhere', $plan['error'], 'confirm_money_elsewhere');

	}

	if ($plan['code'] === 'refund_changed') {

		api_fail(409, 'refund_changed', lang(array(
			'string' => 'The refunded amount of this order is {var:1} now ({var:2}, in hundredths), not the refunded_was sent: a refund was made since, maybe by this same call. Nothing was refunded. Read the order again before asking for another.',
			'vars'   => array((string)(int)$plan['order']['refunded_amount'], $currency))), 'refunded_was');

	}

	if ($plan['code'] === 'refund_unclear') {

		api_fail(409, 'refund_unclear', $plan['error'], null, null, (int)$plan['attempt']['id']);

	}

	// The service said no: its own words.
	api_fail(409, ($plan['code'] === 'refused') ? 'refund_refused' : $plan['code'], $plan['error'], ($plan['field'] !== '') ? $plan['field'] : null);

}

// The part of the answer about the money sent. $held is what the order held
// before; $sent false when nothing went back or nobody knows. $stock the units
// put back into the stock.
function api_order_refund_service_present($plan, $currency, $held, $sent, $unclear, $message, $stock) {

	$lines = array();

	foreach (is_array($plan['by_lines']) ? $plan['source']['lines'] : array() as $line) {

		if (isset($plan['by_lines']['lines'][(int)$line['id']])) {

			$lines[] = array(
				'line_id'     => (int)$line['id'],
				'description' => (string)$line['description'],
				'quantity'    => (float)($plan['by_lines']['quantities'][(int)$line['id']] ?? 0),
				'amount'      => api_money($plan['by_lines']['lines'][(int)$line['id']])
			);

		}

	}

	return array(
		'amount'            => api_money($plan['cents']),
		'currency'          => $currency,
		'service'           => pg_payment_provider_label($plan['driver']),
		'held_before'       => api_money($held),
		'held_after'        => api_money($sent ? $held - $plan['cents'] : $held),
		'lines'             => $lines,
		'return_invoice_id' => (is_array($plan['by_lines']) && ($plan['source']['source'] === 'invoice')) ? (int)$plan['source']['invoice_id'] : null,
		'return_invoice_number' => (is_array($plan['by_lines']) && ($plan['source']['source'] === 'invoice')) ? api_record_number($plan['source']['invoice_number'] ?? '', 'erp:read') : null,
		'stock_put_back'    => (int)$stock,
		'unclear'           => (bool)$unclear,
		'attempt_id'        => ($unclear && isset($plan['attempt']['id'])) ? (int)$plan['attempt']['id'] : null,
		'message'           => ($message !== '') ? $message : null
	);

}

// POST /orders/{id}/refund with method service. The gate was asked already.
function api_orders_refund_service($params) {

	$id = (int)$params['id'];

	if (isset($params['reference']) && (trim((string)$params['reference']) !== '')) {

		api_fail_validation(lang('A reference belongs to a refund made another way. This one has the payment service\'s own.'), 'reference');

	}

	if (!isset($params['refunded_was'])) {

		api_fail_validation(lang('Send refunded_was: the refunded_amount of the order as you read it. It keeps a repeated call from refunding twice.'), 'refunded_was');

	}

	$mail = pg_order_refund_mail_asked((!isset($params['notify']) || $params['notify']) ? '1' : null, isset($params['message']) ? $params['message'] : '');

	if ($mail['error'] !== '') {

		api_fail_validation($mail['error'], 'message');

	}

	$row = api_order_money_row($id);

	api_order_money_ready_or_fail('refunded_amount');

	$closed = pg_order_refund_closed($row);

	if ($closed !== null) {

		api_fail(409, $closed['code'], $closed['error']);

	}

	$currency = api_order_money_currency($row);

	$mismatch = api_order_money_mismatch(array_diff_key($params, array('amount' => 0)), 0, $currency);

	if ($mismatch !== null) {

		api_fail($mismatch['http'], $mismatch['code'], $mismatch['message'], $mismatch['field']);

	}

	$app = api_current_app();

	// The gate a cancel of the order asks: the booking goes only with a refund
	// of all that is left, but who may not cancel it hears so in any case.
	$cancel_booking = isset($params['cancel_booking']) ? (bool)$params['cancel_booking'] : null;

	if ($cancel_booking) {

		api_orders_cancel_booking_gate($id);

	}

	$source = pg_order_refund_source($id, $app['owner']);

	$lines = api_order_refund_lines_read(isset($params['lines']) ? $params['lines'] : array(), $source, pg_order_refund_lines_needed($app['owner']));

	if (!empty($lines['errors'])) {

		api_fail(422, 'validation_failed', $lines['errors'][0]['message'], $lines['errors'][0]['field'], $lines['errors']);

	}

	$ask = array(
		'cents'           => isset($params['amount']) ? (int)$params['amount'] : null,
		'quantities'      => $lines['quantities'],
		'user'            => $app['owner'],
		'refunded_was'    => (int)$params['refunded_was'],
		'money_elsewhere' => !empty($params['confirm_money_elsewhere']),
		'source'          => 'api',
		'mail'            => $mail,
		'cancel_booking'  => $cancel_booking,
		'put_stock_back'  => isset($params['put_stock_back']) ? (bool)$params['put_stock_back'] : null
	);

	// An amount names no line, so it puts no unit back.
	if (($ask['put_stock_back'] !== null) && ($ask['quantities'] === null)) {

		api_fail_validation(lang('put_stock_back goes only with lines.'), 'put_stock_back');

	}

	$owed = api_order_refund_owed($row);

	$refusal = pg_order_refund_mail_refusal($row, pg_order_mail_address($id));

	if (api_dry_run_requested()) {

		$plan = pg_order_refund_plan($id, $ask);

		if (!$plan['ok']) {

			api_order_refund_service_refuse($plan, $currency);

		}

		// All that was left cancels the order; what its gift cards paid is
		// then still owed.
		$cancels = ($plan['cents'] >= $plan['remaining']);

		$gift_card = $cancels ? pg_order_gift_card_owed($id) : 0;

		api_dry_run_stop('updated', 'order_refund', array(
			'order_id'        => $id,
			'changed'         => true,
			'method'          => 'service',
			'cancels_order'   => $cancels,
			'owed_before'     => api_order_refund_owed_present($owed),
			'owed_after'      => api_order_refund_owed_present(array('payment' => 0, 'gift_card' => $gift_card, 'total' => $gift_card)),
			'service_refund'  => api_order_refund_service_present($plan, $currency, $plan['remaining'], true, false, '', ($plan['put_stock_back'] === false) ? 0 : pg_order_refund_stock_offer($plan)),
			'customer_notice' => api_order_refund_service_notice($row, $mail['send'], $refusal, $cancels ? 'success' : null, pg_order_refund_cancel_mails())
		));

	}

	$audit_before = pg_audit_fetch('orders', $id);

	$booking = null;

	$done = pg_order_refund_send($id, $ask, $app['owner']['username']);

	if (!$done['ok'] && !$done['unclear']) {

		api_order_refund_service_refuse($done, $currency);

	}

	$service = pg_payment_provider_label($done['driver']);

	$notice = 'nothing_new';

	$message = '';

	$stock_put_back = (int)$done['stock_put_back'];

	if ($done['unclear']) {

		// As on the screen nothing is booked before the attempt is settled,
		// for nobody knows. Answered 200,
		// so that an Idempotency-Key keeps this answer: an error would give
		// the key back, and the same call would send the money again.
		$message = trim($done['error'] . ' ' . lang(array(
			'string' => 'The money may have been sent all the same. Nothing was recorded on the order: refund attempt {var:2} through {var:1} has to be settled on the order\'s screen, and no other refund of the order is sent before.',
			'vars'   => array($service, (int)($done['attempt']['id'] ?? 0)))));

	} else {

		$followed = pg_order_refund_follow($done, $mail, (int)$app['owner']['id'], $audit_before, $app['owner']['username'], $cancel_booking);

		$booking = is_array($followed['cancelled']) && isset($followed['cancelled']['booking']) ? $followed['cancelled']['booking'] : null;

		$cancel_status = is_array($followed['cancelled']) ? $followed['cancelled']['status'] : null;

		// The cancel of a refund of all that was left put the stock back.
		$stock_put_back += is_array($followed['cancelled']) ? (int)($followed['cancelled']['stock_put_back'] ?? 0) : 0;

		$notice = api_order_refund_service_notice($row, $mail['send'], $refusal, $cancel_status, pg_order_refund_cancel_mails());

		$message = pg_order_refund_short_text($done);

		if ($cancel_status === 'busy') {

			$message = lang('The refund was made, but the order was not cancelled.') . ' ' . $followed['cancelled']['message'];

		}

		if (is_array($followed['told']) && !$followed['told']['mailed']) {

			$notice = 'failed';

			$message = trim($message . ' ' . pg_order_refund_told_failure($followed['told']));

		}

	}

	$log_vars = array_merge(api_order_money_log_vars($row, $app), array(pg_order_money($row, $done['cents']), $service));

	log_activity($done['unclear']
		? lang(array('string' => 'That refund of {var:4} of order ({var:1}) was asked for through the API by the application {var:2} (key {var:3}).', 'vars' => $log_vars))
		: lang(array('string' => '{var:4} of order ({var:1}) was sent back by {var:5}, asked for through the API by the application {var:2} (key {var:3}).', 'vars' => $log_vars)),
		$app['owner']['username']);

	$after = api_order_money_row($id);

	api_ok(api_order_money_order($id) + api_order_stock_put_back_notes($id) + api_orders_cancel_booking_answer($booking) + array(
		'changed'          => $done['ok'],
		'method'           => $done['ok'] ? 'service' : null,
		'owed_before'      => api_order_refund_owed_present($owed),
		'owed_after'       => api_order_refund_owed_present(api_order_refund_owed($after)),
		'refund_reference' => $done['reference'],
		'store_credit'     => null,
		'service_refund'   => api_order_refund_service_present($done, $currency, $done['remaining'], $done['ok'], $done['unclear'], $message, $stock_put_back),
		'customer_notice'  => $notice
	));

}

// One payment of an order: which part, how much, in which currency.
function api_order_payment_part_schema() {

	return array(
		'part'     => 'string',
		'amount'   => 'integer',
		'currency' => 'string'
	);

}

// The answer of POST /orders/{id}/payment.
function api_order_payment_schema() {

	return api_order_schema() + array(
		'changed'         => 'boolean',
		'recorded'        => 'OrderPaymentPart?',
		'still_awaited'   => 'OrderPaymentPart?',
		'customer_notice' => 'string'
	);

}

// The answer of POST /orders/{id}/payment/undo.
function api_order_payment_undo_schema() {

	return api_order_schema() + array(
		'changed'          => 'boolean',
		'paid_invoice'     => 'string?',
		'auto_cancel_days' => 'integer?'
	);

}

// What a cancelled order owes back.
function api_order_refund_owed_schema() {

	return array(
		'payment'   => 'integer',
		'gift_card' => 'integer',
		'total'     => 'integer'
	);

}

// The store credit card a refund was given as.
function api_order_refund_credit_schema() {

	return array(
		'id'       => 'integer',
		'amount'   => 'integer',
		'currency' => 'string'
	);

}

// Money sent back through the order's payment service.
function api_order_refund_service_schema() {

	return array(
		'amount'            => 'integer',
		'currency'          => 'string',
		'service'           => 'string',
		'held_before'       => 'integer',
		'held_after'        => 'integer',
		'lines'             => array(array('line_id' => 'integer', 'description' => 'string', 'quantity' => 'number', 'amount' => 'integer')),
		'return_invoice_id' => 'integer?',
		'return_invoice_number' => 'string?',
		'stock_put_back'    => 'integer',
		'unclear'           => 'boolean',
		'attempt_id'        => 'integer?',
		'message'           => 'string?'
	);

}

// The answer of POST /orders/{id}/refund.
function api_order_refund_schema() {

	return api_order_schema() + array(
		'changed'          => 'boolean',
		'method'           => 'string?',
		'owed_before'      => 'OrderRefundOwed',
		'owed_after'       => 'OrderRefundOwed',
		'refund_reference' => 'string',
		'store_credit'     => 'OrderRefundCredit?',
		'service_refund'   => 'OrderRefundService?',
		'customer_notice'  => 'string'
	);

}
