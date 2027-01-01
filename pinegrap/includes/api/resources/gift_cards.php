<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

// Gift cards: a sixteen-digit code worth an amount, spent at checkout until
// its balance runs out or it expires.
//
// A card is issued on the gift cards screen or bought in an order (then it
// carries the order, who it is from and who it is for). Here a card is
// issued, its balance, expiry and notes are changed, and it is removed, as on
// that screen. The code is the money, so it travels only under its own scope.
// A card bound to a customer (store credit) tells only the last four digits.

if (!defined('PG_API_ENTRY') && !defined('PG_API_PANEL')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/base_move_past.php');
require_once(dirname(dirname(__FILE__)) . '/record_numbers.php');

function api_gift_card_date($value) {

	$value = (string)$value;

	return (($value === '') || (strpos($value, '0000-00-00') === 0)) ? null : substr($value, 0, 10);

}

// expired: past its expiry date, whatever is left on it; used: nothing left;
// otherwise active.
function api_gift_card_status($row, $today = null) {

	$today = ($today === null) ? date('Y-m-d') : $today;

	$expires = api_gift_card_date($row['expiration_date']);

	if (($expires !== null) && ($expires < $today)) {

		return 'expired';

	}

	return ((int)$row['balance'] > 0) ? 'active' : 'used';

}

function api_gift_card_present($row) {

	$code = (string)$row['code'];

	$bound = api_gift_card_is_store_credit($row);

	return array(
		'id'              => (int)$row['id'],
		'code'            => $bound ? pg_credit_audit_label($code) : $code,
		// The code as the screens and e-mails print it: 1234-5678-9012-3456.
		'code_display'    => $bound ? pg_gift_card_log_code($code) : output_gift_card_code($code),
		'amount'          => api_money($row['amount']),
		'balance'         => api_money($row['balance']),
		'status'          => api_gift_card_status($row),
		'expires_on'      => api_gift_card_date($row['expiration_date']),
		'notes'           => (string)$row['notes'],
		// Set when the card was bought in an order.
		'order_id'        => ((int)$row['order_id'] > 0) ? (int)$row['order_id'] : null,
		'order_number'    => api_record_number($row['order_number'] ?? '', 'orders:read'),
		'from_name'       => ((string)$row['from_name'] !== '') ? (string)$row['from_name'] : null,
		'recipient_email' => ((string)$row['recipient_email_address'] !== '') ? (string)$row['recipient_email_address'] : null,
		'message'         => ((string)$row['message'] !== '') ? (string)$row['message'] : null,
		'delivery_date'   => api_gift_card_date($row['delivery_date']),
		'created_at'      => api_time($row['created_timestamp']),
		'updated_at'      => api_time($row['last_modified_timestamp']),
		'updated_at_unix' => (int)$row['last_modified_timestamp']
	);

}

function api_gift_card_schema() {

	return array(
		'id'              => 'integer',
		'code'            => 'string',
		'code_display'    => 'string',
		'amount'          => 'integer',
		'balance'         => 'integer',
		'status'          => 'string',
		'expires_on'      => 'date?',
		'notes'           => 'string',
		'order_id'        => 'integer?',
		'order_number'    => 'string?',
		'from_name'       => 'string?',
		'recipient_email' => 'string?',
		'message'         => 'string?',
		'delivery_date'   => 'date?',
		'created_at'      => 'datetime?',
		'updated_at'      => 'datetime?',
		'updated_at_unix' => 'integer',
		// The single-card read adds where it was spent.
		'redemptions'     => 'GiftCardRedemption[]'
	);

}

// One spend of a card at checkout.
function api_gift_card_redemption_present($row) {

	return array(
		'order_id'    => (int)$row['order_id'],
		'order_number' => api_record_number($row['order_number'] ?? '', 'orders:read'),
		// What the card gave, in base like its balances (the order's own
		// amount is in its charged currency).
		'amount'      => api_money(pg_order_card_amount_in_base($row['amount'], $row)),
		'old_balance' => api_money(pg_base_move_past_card_base($row['old_balance'], $row['order_date'], pg_base_move_past())),
		'new_balance' => api_money(pg_base_move_past_card_base($row['new_balance'], $row['order_date'], pg_base_move_past())),
		'ordered_at'  => ((int)$row['order_date'] > 0) ? api_time($row['order_date']) : null
	);

}

function api_gift_card_redemption_schema() {

	return array(
		'order_id'    => 'integer',
		'order_number' => 'string?',
		'amount'      => 'integer',
		'old_balance' => 'integer',
		'new_balance' => 'integer',
		'ordered_at'  => 'datetime?'
	);

}

function api_gift_card_load_or_fail($id) {

	// Converted first while the shop moves to another base currency; the whole
	// table, as an update may write notes without the mark of a converted card.
	pg_base_move_settle('gift_cards', null, true);

	$row = api_row("SELECT * FROM gift_cards WHERE id = '" . (int)$id . "' LIMIT 1");

	if ($row === null) {

		api_fail_not_found(lang('Gift Card'));

	}

	return $row;

}

// Whether a gift_cards row is store credit: bound to a customer's account.
// A site before the store credit update has no user_id column.
function api_gift_card_is_store_credit(array $row) {

	return isset($row['user_id']) && (int)$row['user_id'] > 0;

}

function api_gift_card_answer($id, $status = 200) {

	$row = api_gift_card_load_or_fail($id);

	$out = api_gift_card_present(api_rows_numbered(array($row))[0]);

	$out['redemptions'] = array();

	foreach (api_rows("SELECT applied_gift_cards.order_id, applied_gift_cards.amount, applied_gift_cards.old_balance,
			applied_gift_cards.new_balance, orders.order_number, orders.order_date" . pg_order_card_rate_select_sql() . "
		FROM applied_gift_cards
		LEFT JOIN orders ON orders.id = applied_gift_cards.order_id
		WHERE applied_gift_cards.gift_card_id = '" . (int)$row['id'] . "'
		ORDER BY applied_gift_cards.id ASC") as $redemption) {

		$out['redemptions'][] = api_gift_card_redemption_present($redemption);

	}

	api_ok($out, $status);

}

// The cards whose code a search of $digits finds: any part of a gift card's
// code; of a store credit card's, which is answered as its last four digits,
// only those four or the whole code. Pure.
function api_gift_card_code_search_sql($digits, $credit_ready) {

	$part = "code LIKE '%" . escape(escape_like($digits)) . "%'";

	if (!$credit_ready) {

		return $part;

	}

	return "((user_id = 0 AND " . $part . ") OR (user_id > 0 AND (code = '" . escape($digits) . "' OR RIGHT(code, 4) = '" . escape($digits) . "')))";

}

// Newest first.
function api_gift_cards_list($params) {

	// Converted first while the shop moves to another base currency.
	pg_base_move_settle('gift_cards');

	$where = array();

	$today = date('Y-m-d');

	if (isset($params['status'])) {

		$expired = "(expiration_date <> '0000-00-00' AND expiration_date < '" . $today . "')";

		switch ($params['status']) {

			case 'expired':
				$where[] = $expired;
				break;

			case 'active':
				$where[] = "balance > 0 AND NOT " . $expired;
				break;

			case 'used':
				$where[] = "balance = 0 AND NOT " . $expired;
				break;

		}

	}

	if (isset($params['order_id'])) {

		$where[] = "order_id = '" . (int)$params['order_id'] . "'";

	}

	if (isset($params['q']) && $params['q'] !== '') {

		// A code is typed with or without its dashes.
		$digits = preg_replace('/[\s-]+/', '', $params['q']);

		$q = escape(escape_like($params['q']));

		$where[] = "(" . api_gift_card_code_search_sql($digits, pg_credit_ready()) . " OR notes LIKE '%" . $q . "%'
			OR from_name LIKE '%" . $q . "%' OR recipient_email_address LIKE '%" . $q . "%'" . pg_email_search_or_sql(array('recipient_email_address'), $params['q']) . ")";

	}

	if (isset($params['created_since'])) {

		$where[] = "created_timestamp >= '" . (int)$params['created_since'] . "'";

	}

	if (isset($params['cursor']) && $params['cursor'] !== '') {

		$cursor = api_cursor_decode($params['cursor']);

		if ($cursor === null) {

			api_fail(400, 'invalid_cursor', lang('The cursor is not readable. Start the listing again without one.'), 'cursor');

		}

		$where[] = "id < '" . (int)$cursor['i'] . "'";

	}

	$limit = (int)$params['limit'];

	$rows = api_rows("SELECT * FROM gift_cards"
		. (empty($where) ? '' : ' WHERE ' . implode(' AND ', $where)) . "
		ORDER BY id DESC
		LIMIT " . ($limit + 1));

	$next = null;

	if (count($rows) > $limit) {

		array_pop($rows);

		$last = end($rows);

		$next = api_cursor_encode((int)$last['id'], (int)$last['id']);

	}

	$out = array();

	foreach (api_rows_numbered($rows) as $row) {

		$out[] = api_gift_card_present($row);

	}

	api_ok_list($out, $limit, $next);

}

function api_gift_cards_get($params) {

	api_gift_card_answer($params['id']);

}

// A day the card stops working on, or '' for never.
function api_gift_card_expiry_in($params) {

	if (!isset($params['expires_on']) || ($params['expires_on'] === '')) {

		return '0000-00-00';

	}

	return date('Y-m-d', (int)$params['expires_on']);

}

function api_gift_cards_create($params) {

	$app = api_current_app();

	$amount = (int)$params['amount'];

	$expires = api_gift_card_expiry_in($params);

	$notes = isset($params['notes']) ? (string)$params['notes'] : '';

	api_dry_run_stop('created', 'gift_card', array('amount' => $amount, 'expires_on' => api_gift_card_date($expires)));

	$code = generate_gift_card_code();

	$owner_id = (int)$app['owner']['id'];

	api_exec("INSERT INTO gift_cards (code, amount, balance, notes, message, expiration_date,
			created_user_id, created_timestamp, last_modified_user_id, last_modified_timestamp)
		VALUES ('" . escape($code) . "', '" . $amount . "', '" . $amount . "', '" . escape($notes) . "', '',
			'" . escape($expires) . "', '" . $owner_id . "', UNIX_TIMESTAMP(), '" . $owner_id . "', UNIX_TIMESTAMP())");

	$id = api_insert_id();

	if ($id <= 0) {

		api_fail_server();

	}

	api_idempotency_written('api_gift_card_answer', array($id, 201));

	log_activity(lang(array(
		'string' => 'Gift card ({var:1}) was created through the API by the application {var:2} (key {var:3}).',
		'vars'   => array(pg_gift_card_log_code($code), $app['name'], $app['api_key'])
	)), $app['owner']['username']);

	api_gift_card_answer($id, 201);

}

// The UPDATE of a gift card's sent fields ($set: column => value). A balance
// is written only while the row still holds $balance_was, the balance the
// request read, so a spend that landed in between makes it change nothing.
// $credit_ready (pg_credit_ready()) lets a new expiration date move a store
// credit card's expires_at. Pure.
function api_gift_card_update_sql($id, array $set, $balance_was, $user_id, $credit_ready = false) {

	$columns = array();

	// A store credit card given a later expiration date ends then, not on its
	// old expires_at (pg_credit_extended_expires_at()).
	$expires_at = ($credit_ready && isset($set['expiration_date'])) ? rtrim(pg_credit_expires_at_sql($set['expiration_date']), ', ') : '';

	if ($expires_at !== '') {

		$columns[] = $expires_at;

	}

	foreach ($set as $column => $value) {

		$columns[] = $column . " = '" . escape($value) . "'";

	}

	return "UPDATE gift_cards SET " . implode(', ', $columns) . ",
			last_modified_user_id = '" . (int)$user_id . "', last_modified_timestamp = UNIX_TIMESTAMP()
		WHERE id = '" . (int)$id . "'"
		. (isset($set['balance']) ? " AND balance = '" . (int)$balance_was . "'" : '');

}

// The store credit audit fields before and after a gift card update, or null
// when nothing is recorded: an ordinary gift card, or a balance not sent or
// sent unchanged. Pure.
function api_gift_card_credit_audit(array $row, array $set) {

	if (!api_gift_card_is_store_credit($row) || !isset($set['balance'])
		|| ((int)$set['balance'] === (int)$row['balance'])) {

		return null;

	}

	$before = array(
		'user_id'    => (int)$row['user_id'],
		'kind'       => isset($row['kind']) ? (string)$row['kind'] : '',
		'amount'     => (int)$row['amount'],
		'balance'    => (int)$row['balance'],
		'reason'     => isset($row['reason']) ? (string)$row['reason'] : '',
		'issued_by'  => isset($row['issued_by']) ? (int)$row['issued_by'] : 0,
		'expires_at' => isset($row['expires_at']) ? (int)$row['expires_at'] : 0
	);

	$after = array('balance' => (int)$set['balance']) + $before;

	return array('before' => pg_credit_audit_fields($before), 'after' => pg_credit_audit_fields($after));

}

function api_gift_cards_update($params) {

	$app = api_current_app();

	$row = api_gift_card_load_or_fail($params['id']);

	$id = (int)$row['id'];

	$set = array();

	if (isset($params['balance'])) {

		$set['balance'] = (string)(int)$params['balance'];

	}

	if (array_key_exists('expires_on', $params)) {

		$set['expiration_date'] = api_gift_card_expiry_in($params);

	}

	if (isset($params['notes'])) {

		$set['notes'] = (string)$params['notes'];

	}

	if (empty($set)) {

		api_fail_validation(lang('No writable field was sent.'));

	}

	api_dry_run_stop('updated', 'gift_card', array('id' => $id, 'changes' => array_keys($set)));

	$affected = api_exec(api_gift_card_update_sql($id, $set, (int)$row['balance'], (int)$app['owner']['id'], pg_credit_ready()));

	// A changed balance is written only over the balance read above, as the
	// gift cards screen does: an order spending from the card meanwhile
	// (submit_order() takes the amount off) is not overwritten.
	if (($affected === 0) && isset($set['balance'])
		&& ((int)api_value("SELECT balance FROM gift_cards WHERE id = '" . $id . "'") !== (int)$set['balance'])) {

		api_fail(409, 'balance_changed', lang('The balance of this gift card changed meanwhile. Read the card again and send the balance anew.'));

	}

	// A changed balance of store credit reaches the audit trail, as on the
	// gift cards screen and every other change of a customer's credit.
	$audit = api_gift_card_credit_audit($row, $set);

	if ($audit !== null) {

		pg_audit('update', 'store_credit', $id, $audit['before'], $audit['after'], pg_credit_audit_label($row['code']));

	}

	log_activity(lang(array(
		'string' => 'Gift card ({var:1}) was changed through the API by the application {var:2} (key {var:3}).',
		'vars'   => array(pg_gift_card_log_code($row['code']), $app['name'], $app['api_key'])
	)), $app['owner']['username']);

	api_gift_card_answer($id);

}

// As on the gift cards screen. The orders it was spent in keep their record of
// the spend, code included.
function api_gift_cards_delete($params) {

	$app = api_current_app();

	$row = api_gift_card_load_or_fail($params['id']);

	$id = (int)$row['id'];

	// A store credit card is bound to a customer: deleting the row drops the
	// credit without an audit line and breaks its redemptions, the customer's
	// list and the audit link, so it is only voided, as on the gift card screen.
	if (api_gift_card_is_store_credit($row)) {

		api_fail(409, 'store_credit_not_deletable', lang('A store credit card is not deleted. Void it on the customer\'s screen or with POST /customers/{id}/credit/{card_id}/void.'));

	}

	api_dry_run_stop('deleted', 'gift_card', array('id' => $id, 'balance' => api_money($row['balance'])));

	// Its e-mail, if not sent yet, must not deliver a code that is gone.
	if (pg_schema_has('gift_cards', 'email_campaign_id')) {

		api_exec(pg_gift_card_campaign_cancel_sql($id));

	}

	api_exec("DELETE FROM gift_cards WHERE id = '" . $id . "'");

	log_activity(lang(array(
		'string' => 'Gift card ({var:1}) was deleted through the API by the application {var:2} (key {var:3}).',
		'vars'   => array(pg_gift_card_log_code($row['code']), $app['name'], $app['api_key'])
	)), $app['owner']['username']);

	api_ok(array('id' => $id, 'deleted' => true));

}
