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
// taken back (POST /orders/{id}/payment/undo) and the refund a cancelled
// order still owes (POST /orders/{id}/refund, "Mark refund as processed").
//
// Every write is the screen's own function, behind the screen's own gate:
// pg_order_record_payment(), pg_order_unmark_paid(),
// pg_order_refund_mark_processed() and pg_credit_refund_cancelled_order().
// A repeat answers 200 with changed false: nothing is written, nobody is
// mailed. An amount the caller sends is only compared: another one than the
// order waits for is refused, so a part of it is never recorded as the whole.

if (!defined('PG_API_ENTRY') && !defined('PG_API_PANEL')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_refund_processed.php');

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

	return array(
		'part'   => $part,
		'amount' => ($part === 'gift_card_short')
			? (int)$row['gift_card_short']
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

	if ($awaited === null) {

		// Paid already, or nothing was to be paid. Anything else is an order
		// of which the store does not know whether it was paid.
		if (((int)$row['paid_at'] > 0) || ((int)round((float)$row['total']) <= 0)) {

			return array('do' => 'unchanged', 'awaited' => null);

		}

		return $refuse(409, 'not_awaiting_payment', lang('This order is not awaiting payment.'));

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

// What the customer hears of a payment just recorded: email (the payment
// mail), marketplace (its buyer is told by the marketplace), still_awaiting
// (the order waits for another payment, so no mail goes out yet) or none (no
// address to write to, or the site has no sender address). $row is the order
// before the record, $to where its mails go (pg_order_mail_address()). The rule
// is the mail's own (pg_order_paid_mail_amount()), asked about the order as the
// record leaves it. Pure.
function api_order_payment_notice($row, $part, $sender, $to) {

	if (!pg_order_cancellation_mails_customer($row)) {

		return 'marketplace';

	}

	$short = 0;

	if ($part === 'gift_card_short') {

		$short = (int)$row['gift_card_short'];

		$row['gift_card_short'] = 0;

	} else {

		$row['paid_at'] = time();

	}

	if (pg_order_paid_mail_amount($row, $short) <= 0) {

		return 'still_awaiting';

	}

	return (((string)$to !== '') && ((string)$sender !== '')) ? 'email' : 'none';

}

// The order with what its ERP invoice received and gave back, read once more
// each time: under the lock the answer may be another one.
function api_order_payment_read($id) {

	$row = api_order_money_row($id);

	$row['received'] = pg_order_erp_received((int)$id);

	$row['returned'] = pg_order_erp_returned((int)$id);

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

	return api_order_present(api_row(api_order_select() . " WHERE orders.id = '" . (int)$id . "' LIMIT 1"));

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

// POST /orders/{id}/payment
function api_orders_payment_record($params) {

	$id = (int)$params['id'];

	$row = api_order_payment_read($id);

	api_order_money_ready_or_fail('paid_at');

	$currency = api_order_money_currency($row);

	$sender = defined('EMAIL_ADDRESS') ? (string)EMAIL_ADDRESS : '';

	$decision = api_order_payment_decide($row, $params, $currency);

	api_order_payment_refuse_if($decision);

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
			$recording ? api_order_payment_notice($row, $decision['awaited']['part'], $sender, pg_order_mail_address($id)) : 'nothing_new',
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

			$notice = api_order_payment_notice($row, $decision['awaited']['part'], $sender, pg_order_mail_address($id));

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

	return (pg_order_card_rate($row) === null) ? pg_credit_refund_rate_error() : '';

}

// Store credit is money to spend, so giving it is closed to an app connected
// by sign-in over MCP ('moves_money_path'), a dry run included. The REST API,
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

	if ($credit) {

		api_order_refund_money_gate();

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

			$detail['store_credit_amount'] = api_money(pg_credit_refund_card_base((int)$owed['total'], (int)$owed['payment'], pg_credit_refund_bonus(), pg_order_card_rate($row), pg_order_money_step($id)));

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

// The answer of POST /orders/{id}/refund.
function api_order_refund_schema() {

	return api_order_schema() + array(
		'changed'          => 'boolean',
		'method'           => 'string?',
		'owed_before'      => 'OrderRefundOwed',
		'owed_after'       => 'OrderRefundOwed',
		'refund_reference' => 'string',
		'store_credit'     => 'OrderRefundCredit?',
		'customer_notice'  => 'string'
	);

}
