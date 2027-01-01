<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

// POST /orders: a local (counter) sale, the order add_order.php completes.
// The lines are checked the way the counter checks its cart, then written as
// an incomplete order and completed by pg_local_order_complete()
// (includes/fn/local_order.php), the screen's own completion: the claim, the
// number, the stock, order.created and, with the ERP on, the invoice and the
// money. The owner of the application is the operator: the ERP rights on
// their account decide whether the money is recorded, as at the till.

if (!defined('PG_API_ENTRY') && !defined('PG_API_PANEL')) {
	exit;
}

require_once(dirname(__FILE__) . '/orders.php');

// The ways of paying the route takes; the counter's local_sale_methods().
function api_local_sale_methods() {

	return array('cash', 'card', 'transfer', 'cheque', 'other', 'later', 'split');

}

// payment_parts as the counter's split payment reads them
// (local_sale_split_parts()): {method, till, amount}. bad is the number of
// the first item (from 1) that is not an object with a whole, non-negative
// number of minor units as its amount, 0 when none is: the counter skips a
// part without an amount as empty, so such a part sent here would vanish and
// the money it stood for would be recorded as owed. A form body sends the
// amount as digits, which are taken.
function api_local_sale_parts($raw) {

	$parts = array();

	foreach (array_values((array)$raw) as $index => $part) {

		$amount = (is_array($part) && isset($part['amount'])) ? $part['amount'] : null;

		if (!is_int($amount) && !(is_string($amount) && preg_match('/^\d{1,15}$/', trim($amount)))) {

			return array('parts' => array(), 'bad' => $index + 1);

		}

		if ((int)$amount < 0) {

			return array('parts' => array(), 'bad' => $index + 1);

		}

		// The till is an id: "3-cash" is no till 3.
		if (!api_list_items_are_whole(array('of' => 'integer'), array(isset($part['till_id']) ? $part['till_id'] : 0))) {

			return array('parts' => array(), 'bad' => $index + 1);

		}

		$parts[] = array(
			'method' => isset($part['method']) ? (string)$part['method'] : '',
			'till'   => isset($part['till_id']) ? (int)$part['till_id'] : 0,
			'amount' => (int)$amount
		);

	}

	return array('parts' => $parts, 'bad' => 0);

}

// Line id => product id of the lines a refusal speaks about: the handler's
// own rows before the write (ids 1..n), the order_items rows after it (the
// completion reads the written lines, whose ids are the rows').
function api_local_sale_line_products($lines) {

	$map = array();

	foreach ((array)$lines as $line) {

		$map[(int)$line['id']] = (int)$line['product_id'];

	}

	return $map;

}

// A refusal of pg_local_order_check() or pg_local_order_complete() as the
// error to answer (pure): a line's reason names its product, the cash
// shortfall points at received, a till in another currency at till_id, the
// split payment's checks at payment_parts. An order number the database would not hand out, another
// sale still being completed after ten seconds, or prices being carried over
// to another base currency, is no fault of the call: 503, to be tried again.
function api_local_sale_refusal($result, $line_products, $method) {

	// What stays owed would pass the account's credit limit, as a typed
	// invoice is refused (422 credit_limit).
	if (($result['code'] ?? '') === 'credit_limit') {

		return array('status' => 422, 'code' => 'credit_limit', 'field' => 'payment_method', 'message' => (string)$result['message']);

	}

	if (!empty($result['line_errors'])) {

		$line_id = (int)key($result['line_errors']);

		return array('status' => 422, 'code' => 'validation_failed', 'field' => 'items', 'message' => lang(array(
			'string' => 'Product {var:1}: {var:2}',
			'vars'   => array(isset($line_products[$line_id]) ? $line_products[$line_id] : $line_id, (string)current($result['line_errors']))
		)));

	}

	if (in_array($result['code'] ?? '', array('order_number', 'busy', 'prices_updating'), true)) {

		return array('status' => 503, 'code' => 'service_unavailable', 'field' => null, 'message' => (string)$result['message']);

	}

	$fields = array('received' => 'received', 'pay_till' => ($method === 'split') ? 'payment_parts' : 'till_id');

	return array(
		'status'  => 422,
		'code'    => 'validation_failed',
		'field'   => $fields[$result['field'] ?? ''] ?? (($method === 'split') ? 'payment_parts' : 'items'),
		'message' => (string)$result['message']
	);

}

function api_local_sale_refuse($result, $line_products, $method) {

	$error = api_local_sale_refusal($result, $line_products, $method);

	// The prices are converted within minutes (pg_base_move_sale_held()).
	if (($result['code'] ?? '') === 'prices_updating') {

		api_extra_headers('Retry-After', (string)PG_BASE_MOVE_SALE_RETRY);

	}

	api_fail($error['status'], $error['code'], $error['message'], $error['field']);

}

// The account whose agreed prices the lines take: the customer's own, when it
// is one that buys (local_sale_account_buys(), the counter's rule). 0 for a
// walk-in sale and with the ERP off. config.erp_storefront_account_prices is
// about the site's own prices and is not read here.
function api_local_sale_price_account($customer) {

	$account_id = is_array($customer) ? (int)$customer['account_id'] : 0;

	if (($account_id <= 0) || !local_sale_erp_on()) {

		return 0;

	}

	$account = db_item("SELECT id, kind, status FROM erp_accounts WHERE id = '" . $account_id . "' LIMIT 1");

	return local_sale_account_buys($account, defined('ERP_WALKIN_ACCOUNT_ID') ? (int)ERP_WALKIN_ACCOUNT_ID : 0) ? $account_id : 0;

}

// The rows about to be written, each at the price the counter would charge
// (local_sale_line_price()). price comes in as the product's list price;
// terms is product id => erp_account_price_terms(), empty without an account.
// exempt and include are the sale's: without tax, and prices that hold it.
function api_local_sale_priced_rows($rows, $terms, $exempt = false, $include = 0) {

	foreach ($rows as $index => $row) {

		$pick = local_sale_line_price(array_merge($row, array('list_price' => $row['price'])), $terms[$row['product_id']] ?? null,
			pg_local_order_untaxed_rate($row, $exempt, $include));

		$rows[$index]['price'] = $pick['price'];

	}

	return $rows;

}

// The account a sale is billed to as the answer names it: null for none, and
// for a key that may not read accounts, which learns only existing_account.
// The term is null for an account that is not open to the application's owner
// (pg_local_order_account_open()).
function api_local_sale_account($user, $account_id, $may_read) {

	if (!$may_read || ((int)$account_id <= 0) || !local_sale_erp_on()) {

		return null;

	}

	$account = db_item("SELECT id, title, payment_days FROM erp_accounts WHERE id = '" . (int)$account_id . "' LIMIT 1");

	return is_array($account) ? array('id' => (int)$account['id'], 'title' => (string)$account['title'], 'payment_days' => pg_local_order_account_open($user, (int)$account['id']) ? (int)$account['payment_days'] : null) : null;

}

// Refuses a sale past what the customer may still take of a product whose
// maximum counts the earlier orders (includes/fn/customer_quantity_limit.php).
// Two sales to one customer at the same moment: the second waits here for the
// first to end. A walk-in sale has no earlier orders.
function api_local_sale_customer_quantities($rows, $customer) {

	$lines = array();

	foreach ($rows as $row) {

		if (((int)($row['maximum_quantity_scope'] ?? 0) === 1) && ((int)$row['maximum_quantity'] > 0)) {

			$lines[] = array_merge($row, array('name' => ((string)$row['short_description'] !== '') ? $row['short_description'] : $row['name']));

		}

	}

	if (!$lines) {

		return;

	}

	require_once(PG_FUNCTIONS_DIR . '/includes/fn/customer_quantity_limit.php');

	$buyer = pg_customer_quantity_contact(($customer === null) ? 0 : (int)$customer['contact_id']);
	$check = pg_customer_quantity_check($lines, $buyer['sql'], $buyer['locks'], 0, true);

	if ($check['state'] === 'busy') {

		api_fail(503, 'service_unavailable', lang('Another order of the same customer is being completed right now. Please submit the order again in a moment.'));

	}

	if ($check['state'] === 'over') {

		api_fail(422, 'customer_quantity_limit', implode(' ', array_column($check['over'], 'sentence')), 'items');

	}

}

// The sale's lines with what their products give: folder access and its days,
// membership days.
function api_local_sale_access_lines($rows) {

	$gives = array();

	foreach (api_rows("SELECT id, grant_private_access, private_folder, private_days, membership_renewal
		FROM products
		WHERE id IN ('" . implode("', '", array_map('intval', array_column($rows, 'product_id'))) . "')") as $row) {

		$gives[(int)$row['id']] = array_diff_key($row, array('id' => 0));

	}

	return array_map(function($row) use ($gives) {

		return $row + (isset($gives[(int)$row['product_id']]) ? $gives[(int)$row['product_id']] : array());

	}, array_values($rows));

}

// The lines whose several pieces add their days up for the sale's customer, in
// the words of the till's cart line. Days that go to nobody are said by
// pg_local_order_rights_warnings(). Pure but for lang() and the site's number
// format.
function api_local_sale_adds_up($contact_id, $buyer_id, $lines) {

	require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_access_sale.php');

	$told = array();

	foreach (pg_order_access_quantity_rows($lines) as $row) {

		if ((($row['kind'] === 'membership') ? (int)$contact_id : (int)$buyer_id) > 0) {

			$told[] = pg_tr_data_text($row['name']) . ': ' . local_sale_adds_up_text($row);

		}

	}

	return $told;

}

function api_orders_create($params) {

	require_once(PG_FUNCTIONS_DIR . '/includes/fn/local_order.php');
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/customer_quantity_limit.php');

	$app = api_current_app();
	$user = $app['owner'];

	// 1. The lines.
	$read = pg_local_order_items_input(isset($params['items']) ? $params['items'] : null);

	if ($read['error'] === 'quantity') {

		api_fail_validation(lang('The quantity must be a whole number from 1 to 9999.'), 'items');

	}

	if ($read['error'] !== '') {

		api_fail_validation(lang('items must list objects of {product_id, quantity} with whole numbers.'), 'items');

	}

	$ids = array_keys($read['items']);
	$found = array();

	foreach (api_rows("SELECT id, name, short_description, price, selection_type, enabled,
			inventory, inventory_quantity, backorder, taxable, tax_rate, gift_card, maximum_quantity"
			. (pg_customer_quantity_ready() ? ', maximum_quantity_scope, maximum_quantity_days' : '')
			. pg_shop_tax_class_sql() . "
		FROM products
		WHERE id IN ('" . implode("', '", array_map('intval', $ids)) . "')") as $row) {

		$found[(int)$row['id']] = $row;

	}

	$rows = array();

	foreach ($read['items'] as $product_id => $quantity) {

		// The counter adds only a product that is switched on (add_order_item()).
		if (!isset($found[$product_id]) || ((int)$found[$product_id]['enabled'] !== 1)) {

			api_fail_validation(lang(array('string' => 'Product {var:1} was not found or is switched off.', 'vars' => array($product_id))), 'items');

		}

		$product = $found[$product_id];

		// A gift card needs the recipient form of the site's checkout, and a
		// donation without a price the amount box of the site.
		$refusal = local_sale_product_refusal($product);

		if ($refusal !== '') {

			api_fail_validation(lang(array('string' => 'Product {var:1}: {var:2}', 'vars' => array($product_id, $refusal))), 'items');

		}

		$line_id = count($rows) + 1;

		$rows[] = array_merge($product, array('id' => $line_id, 'product_id' => $product_id, 'quantity' => $quantity, 'price' => (int)$product['price']));

	}

	// 2. The customer: nobody (a walk-in sale), a contact, or an ERP account.
	$customer = null;
	$contact_id = isset($params['contact_id']) ? (int)$params['contact_id'] : 0;
	$account_id = isset($params['account_id']) ? (int)$params['account_id'] : 0;

	if (($contact_id > 0) && ($account_id > 0)) {

		api_fail_validation(lang('Send contact_id or account_id, not both.'), 'account_id');

	}

	// Not to the account that already holds the contact's tax number: the
	// till's "Open a separate account", for who may open accounts.
	$separate = !empty($params['separate_account']);

	if ($separate) {

		if ($contact_id <= 0) {

			api_fail_validation(lang('separate_account goes with contact_id, and only with it.'), 'separate_account');

		}

		api_require_scope('erp:write');

	}

	if (($contact_id > 0) || ($account_id > 0)) {

		$customer = pg_local_order_customer($user, $contact_id, $account_id, $separate);

		if ($customer === null) {

			api_fail_validation(lang('That customer could not be found.'), ($contact_id > 0) ? 'contact_id' : 'account_id');

		}

	}

	// Without tax, only where the shop offers it (the counter's switch).
	$tax_exempt = isset($params['tax_exempt']) ? (bool)$params['tax_exempt'] : null;

	if ($tax_exempt && !pg_tax_exempt_offered()) {

		api_fail_validation(lang('This shop does not sell without tax: Allow tax-exempt is off in Site Settings › Ecommerce › Store.'), 'tax_exempt');

	}

	$exempt = pg_local_order_tax_exempt(($customer === null) ? 0 : (int)$customer['contact_id'], $tax_exempt);

	// The shop may keep such sales to customers with a certificate.
	if ($tax_exempt && !$exempt) {

		api_fail_validation(pg_local_order_exempt_refusal(($customer === null) ? 0 : (int)$customer['contact_id']), 'tax_exempt');

	}

	$include = pg_prices_include_tax() ? 1 : 0;

	// 3. The price of each line, for that customer.
	$price_account_id = api_local_sale_price_account($customer);
	$terms = array();

	if ($price_account_id > 0) {

		foreach ($ids as $product_id) {

			$terms[$product_id] = erp_account_price_terms($price_account_id, $product_id);

		}

	}

	$rows = api_local_sale_priced_rows($rows, $terms, $exempt, $include);
	$items = array();

	foreach ($rows as $row) {

		$items[$row['product_id']] = array('quantity' => $row['quantity'], 'name' => (string)$row['name'], 'price' => $row['price'],
			'title' => isset($read['titles'][$row['product_id']]) ? $read['titles'][$row['product_id']] : '');

	}

	// 4. The payment and every check of the completion.
	$method = isset($params['payment_method']) ? $params['payment_method'] : 'later';

	if (($method === 'split') !== isset($params['payment_parts'])) {

		api_fail_validation(lang('payment_parts goes with payment_method split, and only with it.'), 'payment_parts');

	}

	$parts = api_local_sale_parts(isset($params['payment_parts']) ? $params['payment_parts'] : array());

	if ($parts['bad'] > 0) {

		api_fail_validation(lang(array(
			'string' => 'payment_parts item {var:1}: send an object of {method, till_id, amount}, the amount a whole number of minor units.',
			'vars'   => $parts['bad']
		)), 'payment_parts');

	}

	$reads_accounts = api_has_scope(api_current_scopes(), 'erp:read');

	// The completion prices the written lines again, for the same account.
	$input = array(
		'pay_method'       => $method,
		'pay_till'         => isset($params['till_id']) ? (int)$params['till_id'] : 0,
		'received'         => isset($params['received']) ? (int)$params['received'] : 0,
		'pay_parts'        => $parts['parts'],
		'price_account_id' => $price_account_id,
		'tax_exempt'       => $tax_exempt,
		// A warning is answered with the sale; the rehearsal says it first.
		'billing_account_id' => ($customer === null) ? 0 : (int)$customer['account_id'],
		'credit_seen'      => true,
		// The customer's maximum is refused below, before anything is written.
		'limit_seen'       => true,
		'credit_figures'   => $reads_accounts && pg_local_order_account_open($user, ($customer === null) ? 0 : (int)$customer['account_id'])
	);

	$lines = pg_local_order_lines($rows, $exempt, $include);
	$checked = pg_local_order_check($user, 0, $lines, $input);

	if (!$checked['ok']) {

		api_local_sale_refuse($checked, api_local_sale_line_products($rows), $method);

	}

	api_local_sale_customer_quantities($rows, $customer);

	$totals = local_sale_totals($lines);
	$existing = ($customer !== null) && ($customer['match_id'] > 0) && !$customer['separate'];

	// What the memberships and accesses sold give, and to whom.
	$given_contact = ($customer === null) ? 0 : (int)$customer['contact_id'];
	$given_user = pg_order_rights_user_id(array('id' => 0, 'type' => 'local', 'contact_id' => $given_contact));
	$access_lines = api_local_sale_access_lines($rows);
	$adds_up = api_local_sale_adds_up($given_contact, $given_user, $access_lines);

	api_dry_run_stop('created', 'order', array(
		'lines'    => count($lines),
		'units'    => (int)$totals['units'],
		'total'    => api_money($totals['gross']),
		'cash_to_take' => ($method === 'cash') ? api_money(pg_cash_rounding($totals['gross'])) : null,
		'customer' => ($customer === null) ? null : $customer['label'],
		'account'  => api_local_sale_account($user, ($customer === null) ? 0 : $customer['account_id'], $reads_accounts),
		'existing_account' => $existing,
		'invoice'  => local_sale_erp_on(),
		'warnings' => array_merge(pg_local_order_rights_warnings($given_contact, $given_user, $access_lines), $adds_up, ($checked['credit'] === '') ? array() : array($checked['credit']))
	));

	// 5. Written, then completed. A completion refused on the way (the stock
	// sold by a till meanwhile) leaves no basket behind.
	$order_id = pg_local_order_open((int)$user['id'], $items);

	if ($order_id <= 0) {

		api_fail_server();

	}

	$done = pg_local_order_complete($user, $order_id, $customer, $input);

	if (!$done['ok']) {

		// The written lines, read before they are discarded: their ids are
		// the ones the refusal's line_errors use.
		$written = api_rows("SELECT id, product_id FROM order_items WHERE order_id = '" . (int)$order_id . "'");

		pg_local_order_discard($order_id);

		api_local_sale_refuse($done, api_local_sale_line_products($written), $method);

	}

	$result = $done['result'];
	$result['warnings'] = array_merge($result['warnings'], $adds_up);

	if ($checked['credit'] !== '') {

		$result['warnings'][] = $checked['credit'];

	}

	$result['existing_account'] = $existing;
	unset($result['who']);

	api_idempotency_written('api_orders_create_answer', array($order_id, $result, $reads_accounts, 201));

	log_activity(lang(array(
		'string' => 'Order ({var:1}) was created through the API by the application {var:2} (key {var:3}).',
		'vars'   => array($result['order_number'], $app['name'], $app['api_key'])
	)), $user['username']);

	pg_audit_record('create', 'orders', $order_id);

	api_orders_create_answer($order_id, $result, $reads_accounts, 201);

}

// The answer of a completed sale: $result is what the completion did. A retry
// comes here without the handler, so the sale's functions are loaded here too.
function api_orders_create_answer($order_id, $result, $reads_accounts, $status) {

	require_once(PG_FUNCTIONS_DIR . '/includes/fn/local_order.php');

	$result['account'] = $reads_accounts && local_sale_erp_on()
		? api_local_sale_account(api_current_app()['owner'], (int)db_value("SELECT erp_account_id FROM orders WHERE id = '" . (int)$order_id . "' LIMIT 1"), true)
		: null;

	api_ok(api_local_sale_present($result, api_order_full((int)$order_id)), $status);

}

// What POST /orders answers: the order as GET /orders/{id} gives it and what
// the completion did beside it.
function api_local_sale_present($result, $order) {

	$receipts = array();

	if (!empty($result['receipt'])) {

		$receipts[] = array('id' => (int)$result['receipt']['id'], 'till' => (string)$result['receipt']['till'], 'method' => (string)$result['method'], 'amount' => api_money($result['cash'] ?? $result['total']),
			'cash_rounding' => api_money($result['total'] - ($result['cash'] ?? $result['total'])));

	}

	foreach ($result['receipts'] as $receipt) {

		$receipts[] = array('id' => (int)$receipt['id'], 'till' => (string)$receipt['till'], 'method' => (string)$receipt['method'], 'amount' => api_money($receipt['amount']),
			'cash_rounding' => api_money($receipt['cash_rounding'] ?? 0));

	}

	return array(
		'order'    => $order,
		'cash_to_take' => isset($result['cash']) ? api_money($result['cash']) : null,
		'invoice'  => empty($result['invoice']) ? null : array('id' => (int)$result['invoice']['id'], 'number' => (string)$result['invoice']['number']),
		'receipts' => $receipts,
		'account'  => $result['account'] ?? null,
		'existing_account' => !empty($result['existing_account']),
		'warnings' => array_values($result['warnings'])
	);

}

// What api_local_sale_present() returns.
function api_local_sale_schema() {

	return array(
		'order'    => 'Order',
		'cash_to_take' => 'integer?',
		'invoice'  => 'LocalSaleInvoice?',
		'receipts' => 'LocalSaleReceipt[]',
		'account'  => 'LocalSaleAccount?',
		'existing_account' => 'boolean',
		'warnings' => 'string[]'
	);

}

function api_local_sale_invoice_schema() {

	return array(
		'id'     => 'integer',
		'number' => 'string'
	);

}

function api_local_sale_account_schema() {

	return array(
		'id'     => 'integer',
		'title'  => 'string',
		'payment_days' => 'integer?'
	);

}

function api_local_sale_receipt_schema() {

	return array(
		'id'     => 'integer',
		'till'   => 'string',
		'method' => 'string',
		'amount' => 'integer',
		'cash_rounding' => 'integer'
	);

}
