<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

// Orders, out and back.
//
// The listing exists to be polled: an integration asks for everything since the
// last order it saw and walks forward with a cursor, so it never re-reads the
// whole order history and never skips an order that arrived while it was
// reading. The previous endpoint could only take a limit, capped at five
// hundred, with no way to continue - a shop past that many orders simply could
// not be exported.
//
// The status vocabulary is the store's own, all four of it. The endpoint this
// replaces knew three and had no way to see a cancelled order at all.

if (!defined('PG_API_ENTRY') && !defined('PG_API_PANEL')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_line_title.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_tax_number.php');

require_once(dirname(dirname(__FILE__)) . '/outbound/webhooks.php');
require_once(dirname(dirname(__FILE__)) . '/record_numbers.php');
require_once(dirname(__FILE__) . '/order_answers.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/tax_exemption_order.php');

// The store's own vocabulary, spelled the way the column spells it.
//
// It is 'cancelled' with two Ls. That is not a detail: an earlier release had
// one L, a later one redefined the column with two and dropped the first, and
// the rows written in between were coerced to an empty string - a repair
// migration (2026.2.3) had to work out from cancelled_at which orders had
// really been cancelled. Writing the wrong spelling here would start that
// again, quietly, through the API.
function api_order_statuses() {

	return array('incomplete', 'complete', 'exported', 'cancelled');

}

// The money columns, listed once. Every one of them is stored in minor units and
// leaves in minor units - the surface this replaces divided by a hundred here
// and multiplied by a hundred there, so no client could hold one rule.
// gift_card_discount lowers the total and installment_charges raises it
// (a payment service adds the bank's instalment difference to the total),
// neither with a line of its own, so a client needs both to explain a total.
function api_order_money_fields() {

	return array('subtotal', 'discount', 'tax', 'shipping', 'surcharge', 'gift_card_discount', 'installment_charges', 'total');

}

// The words of the panel's Shipping pill as the API writes them. null: no pill
// is drawn, for an order with nothing for an address (a counter sale, a
// download) and a cancelled one of which nothing left.
function api_order_shipping_state($word) {

	$states = array('none' => 'not_shipped', 'partial' => 'partially_shipped', 'shipped' => 'shipped', 'delivered' => 'delivered', 'returned' => 'returned');

	return $states[(string)$word] ?? null;

}

// pg_orders_shipping_states() of order rows (id, status), read together.
function api_orders_shipping_states($rows) {

	require_once(PG_FUNCTIONS_DIR . '/includes/fn/units_to_send.php');

	return pg_orders_shipping_states(array_column($rows, 'status', 'id'));

}

// One order's row with its shipping_word, as api_order_present() reads it.
function api_order_row_shipping($row) {

	return $row + array('shipping_word' => api_orders_shipping_states(array($row))[(int)$row['id']]['shipping'] ?? null);

}

// The orders these follow and are followed by (pg_orders_follow_chain()), for a
// caller that may read orders; nothing is read, or told, for another one: a key
// that only changes orders, a customer signed in to the storefront.
function api_orders_follow_chain($rows) {

	if (!api_has_scope(api_current_scopes(), 'orders:read')) {

		return array();

	}

	require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_follow_fields.php');

	return pg_orders_follow_chain($rows);

}

// One order's place in its chain, from its item of api_orders_follow_chain().
function api_order_follow_present($row, $chain) {

	$followed_by = array();

	foreach ($chain['followed_by'] ?? array() as $follower) {

		$followed_by[] = array(
			'order_id'     => (int)$follower['id'],
			'order_number' => $follower['order_number'],
			'follows_kind' => (string)$follower['follows_kind'],
			'status'       => (string)$follower['status']
		);

	}

	return array(
		'order_id'     => (($chain !== null) && ((int)($row['follows_order_id'] ?? 0) > 0)) ? (int)$row['follows_order_id'] : null,
		'order_number' => $chain['number'] ?? null,
		'followed_by'  => $followed_by
	);

}

function api_order_present($row, $items = null, $shipments = null) {

	// follow_chain: this order's item of a page's own read, null for none.
	$follow = api_order_follow_present($row, array_key_exists('follow_chain', $row) ? $row['follow_chain'] : (api_orders_follow_chain(array($row))[(int)$row['id']] ?? null));

	$order = array(
		'id'           => (int)$row['id'],
		'order_number' => $row['order_number'],
		'status'       => $row['status'],
		// shipping_word: api_order_row_shipping(), or a page's own read.
		'shipping_state' => api_order_shipping_state($row['shipping_word'] ?? null),
		'placed_at'      => api_time($row['order_date']),
		'placed_at_unix' => (int)$row['order_date'],
		// The order's last change (orders.last_modified_timestamp), which
		// GET /orders?modified_since= walks.
		'modified_at'      => api_time(isset($row['last_modified_timestamp']) ? $row['last_modified_timestamp'] : 0),
		'modified_at_unix' => isset($row['last_modified_timestamp']) ? (int)$row['last_modified_timestamp'] : 0,
		'customer' => array(
			'contact_id' => ($row['contact_id'] > 0) ? (int)$row['contact_id'] : null,
			// The contact's own, not of one who got the number after the order.
			'member_id'  => (isset($row['member_id']) && ((int)pg_contact_since_rows('orders', array($row))[0]['contact_id'] === (int)$row['contact_id'])) ? $row['member_id'] : null,
			'first_name' => $row['billing_first_name'],
			'last_name'  => $row['billing_last_name'],
			'email'      => pg_privacy_shown_address($row['billing_email_address'], 'api'),
			'company'    => $row['billing_company'],
			'phone'      => $row['billing_phone_number']
		),
		'billing_address' => array(
			'line_1'  => $row['billing_address_1'],
			'line_2'  => $row['billing_address_2'],
			'city'    => $row['billing_city'],
			'state'   => $row['billing_state'],
			'zip'     => $row['billing_zip_code'],
			'country' => $row['billing_country']
		),
		// The currency every amount of the order is in: the one it is kept
		// and charged in, the base currency for an order without one.
		'currency' => pg_order_amount_currency($row, defined('BASE_CURRENCY_CODE') ? BASE_CURRENCY_CODE : ''),
		// Whether the lines' prices hold their tax, as the order was placed:
		// totals.tax is then a part of totals.total and not added to it. Null
		// on a site without the column (2026.11.0).
		'prices_include_tax' => array_key_exists('prices_include_tax', $row) ? ((int)$row['prices_include_tax'] === 1) : null,
		'totals' => array(),
		// totals.tax by the names of the buyer's zone, as the order was sold.
		'tax_lines' => api_order_tax_lines_present(isset($row['tax_lines']) ? $row['tax_lines']
			: (api_orders_tax_lines(array($row['id']))[(int)$row['id']]['order'] ?? array())),
		// paid_with: a card order's card brand, or the method that paid it
		// (iDEAL, Klarna, BLIK, ...) as orders.card_type keeps it; '' for
		// another method or when the service named none. transaction_id stays
		// null for an order that never had one, a counter sale.
		'payment' => array(
			'method'         => $row['payment_method'],
			'transaction_id' => ($row['transaction_id'] === null) ? null : pg_payment_unanswered_shown($row['transaction_id']),
			'paid_with'      => (isset($row['card_type']) && ($row['payment_method'] === 'Credit/Debit Card')) ? (string)$row['card_type'] : '',
			// The driver that took the payment (stripe, iyzico, ...); '' for a
			// gateway that is none and for an older order that does not say.
			'provider'       => pg_payment_provider_known($row),
			// When the payment was recorded (null while it waits, and on an
			// order paid before orders.paid_at was kept), and whether the
			// order still waits for it: a bank transfer, a card nobody has
			// charged, a pending payment service or a part the gift cards left
			// unpaid, as View Order's payment pill tells it.
			// Both null on a site without the column (2026.4.4).
			'paid_at'          => array_key_exists('paid_at', $row) ? api_time($row['paid_at']) : null,
			'awaiting_payment' => array_key_exists('paid_at', $row) ? pg_order_awaiting_payment($row) : null,
			// A counter sale the buyer paid at the till whose money the store
			// has yet to record on its ERP invoice ("Payment to record" on
			// View Order); null on a site without the columns.
			'to_record'        => isset($row['payment_to_record']) ? ((int)$row['payment_to_record'] === 1) : null
		),
		'offer_code' => $row['special_offer_code'],
		// The key code the order was placed with, also when offer_code holds
		// the offer's own code ('' for none; 2026.11.0).
		'key_code'   => array_key_exists('key_code', $row) ? (string)$row['key_code'] : null,
		// The number of instalments the card was charged in: 1 (or 0 on an
		// order saved before a payment was taken) for a single payment.
		'payment_installment' => isset($row['payment_installment']) ? (int)$row['payment_installment'] : 0,
		// Null on a site that lacks the column (api_order_state_columns()).
		'type'                => array_key_exists('type', $row) ? (string)$row['type'] : null,
		'cancelled_at'        => array_key_exists('cancelled_at', $row) ? api_time($row['cancelled_at']) : null,
		'cancellation_reason' => array_key_exists('cancellation_reason', $row) ? (string)$row['cancellation_reason'] : null,
		'refund_status'       => array_key_exists('refund_status', $row) ? (string)$row['refund_status'] : null,
		// The payment money given back so far, in minor units. What gift cards
		// or store credit paid is not part of it, as it is not of totals.total.
		'refunded_amount'     => array_key_exists('refunded_amount', $row) ? api_money(round((float)$row['refunded_amount'])) : null,
		// What a return paid of an exchange order, in minor units: a part of
		// totals.total, which stays what the order costs.
		'return_paid'          => array_key_exists('return_paid', $row) ? api_money(max(0, (int)$row['return_paid'])) : null,
		// '' for a sale of its own, exchange, or why goods were sent again.
		'follows_kind'         => array_key_exists('follows_kind', $row) ? (string)$row['follows_kind'] : null,
		'follows_order_id'     => $follow['order_id'],
		'follows_order_number' => $follow['order_number'],
		'followed_by'          => $follow['followed_by'],
		// Sold without tax: the checkout's tax-exempt box, or with vat_id set
		// the reverse charge, which is decided line by line.
		'tax_exempt'     => array_key_exists('tax_exempt', $row) ? !empty($row['tax_exempt']) : null,
		// Whether the contact has a certificate for that sale; null for an
		// order not sold exempt by the box.
		'certificate_on_file' => pg_order_certificate_on_file($row),
		// Without tax by the reverse charge of a VAT id, also once an erasure
		// took its number.
		'reverse_charge' => (array_key_exists('tax_exempt', $row) && array_key_exists('vat_id', $row)) ? (pg_vat_order_tax_mode($row['tax_exempt'], $row['vat_id']) === 'reverse_charge') : null,
		// An EU VAT id VIES confirmed at checkout ('' for none, null once an
		// erasure took the number), the time of
		// the check and the VIES consultation number (2026.11.0).
		'vat_id'         => array_key_exists('vat_id', $row) && !pg_vat_id_erased($row['vat_id']) ? (string)$row['vat_id'] : null,
		'vat_checked_at' => array_key_exists('vat_checked_at', $row) ? api_time($row['vat_checked_at']) : null,
		'vat_request_id' => array_key_exists('vat_request_id', $row) ? (string)$row['vat_request_id'] : null,
		// The tax number and tax office the order goes by (pg_order_tax()):
		// its own, else its contact's; '' for none.
		'tax_number'     => pg_order_tax_joined($row)['tax_number'],
		'tax_office'     => pg_order_tax_joined($row)['tax_office'],
		// What the buyer wrote with the order, plain text with its line
		// breaks; '' for none.
		'notes'          => array_key_exists('notes', $row) ? (string)$row['notes'] : null,
		// What the staff keep on the order for each other; no answer to a
		// buyer carries it (storefront_account.php names its keys).
		'staff_note'     => array_key_exists('staff_note', $row) ? (string)$row['staff_note'] : null
	);

	foreach (api_order_money_fields() as $field) {

		// A column the row lacks counts as nothing, never a notice.
		$order['totals'][$field] = api_money(isset($row[$field]) ? round((float)$row[$field]) : 0);

	}

	if ($items !== null) {

		$order['items'] = $items;

	}

	if ($shipments !== null) {

		$order['shipments'] = $shipments;

	}

	return $order;

}

// The named taxes of these orders and of their lines (pg_orders_tax_lines()):
// one query while none of them has any.
function api_orders_tax_lines($order_ids) {

	require_once(PG_FUNCTIONS_DIR . '/includes/fn/tax_parts_lines.php');

	return pg_orders_tax_lines($order_ids);

}

// pg_tax_lines_sum() as the API writes it. name is null for the tax of goods
// whose zone has no names, rate null where the line did not keep it. Pure.
function api_order_tax_lines_present($lines) {

	$out = array();

	foreach ($lines as $line) {

		$out[] = array(
			'name'   => ($line['name'] !== '') ? $line['name'] : null,
			'rate'   => ($line['rate'] !== '') ? (float)$line['rate'] : null,
			'amount' => api_money($line['amount'])
		);

	}

	return $out;

}

// What api_order_tax_lines_present() returns, a line of it.
function api_order_tax_line_schema() {

	return array('name' => 'string?', 'rate' => 'number?', 'amount' => 'integer');

}

// A date column, as a date or as nothing.
//
// The shipping columns are DATE and empty is the zero date rather than NULL, so
// a caller handed "0000-00-00" would have to know that story to read a response.
function api_order_date($value) {

	$value = trim((string)$value);

	return (($value === '') || ($value === '0000-00-00')) ? null : $value;

}

// The columns api_order_shipments() reads.
//
// ship_tos.district and ship_tos.delivered_told_at arrive with a migration
// step, and the files land before
// the upgrade runs: naming a missing column fails the whole query, and
// api_rows() would then answer with no shipments at all. $district_ready
// stands in for the schema probe in tests.
function api_order_shipment_columns($district_ready = null) {

	require_once(PG_FUNCTIONS_DIR . '/includes/fn/delivery_told.php');

	if ($district_ready === null) {

		$district_ready = pg_ship_to_district_ready();

	}

	return "ship_tos.id, ship_tos.ship_to_name, ship_tos.salutation,
			ship_tos.first_name, ship_tos.last_name, ship_tos.company,
			ship_tos.address_1, ship_tos.address_2, " . ($district_ready ? "ship_tos.district, " : "") . "ship_tos.city, ship_tos.state,
			ship_tos.zip_code, ship_tos.country, ship_tos.phone_number,
			ship_tos.shipping_cost, ship_tos.shipping_method_id, ship_tos.shipping_method_code,
			ship_tos.arrival_date, ship_tos.ship_date, ship_tos.delivery_date, ship_tos.complete, " . pg_delivery_told_column() . ",
			shipping_methods.name AS method_name";

}

// A recipient's address as the API shows it.
//
// The district sits before the city, as the order screen prints it. It is ''
// when none was given and while the column is missing, never null.
function api_order_shipment_address($row) {

	return array(
		'line_1'   => $row['address_1'],
		'line_2'   => $row['address_2'],
		'district' => isset($row['district']) ? (string)$row['district'] : '',
		'city'     => $row['city'],
		'state'    => $row['state'],
		'zip'      => $row['zip_code'],
		'country'  => $row['country']
	);

}

// Whether GET /orders was asked for the delivery addresses: they are named in
// ?fields=, as no listing carries them unasked. The input is that of the call
// itself, of an entry of POST /batch or of an assistant's read. Pure.
function api_orders_list_names_addresses($input) {

	$fields = isset($input['fields']) && is_string($input['fields']) ? $input['fields'] : '';

	return in_array('delivery_addresses', array_map('trim', explode(',', $fields)), true);

}

// The query of the addresses the given orders are sent to: one for the whole
// page. $district_ready stands in for the schema probe in tests.
function api_orders_addresses_sql($order_ids, $district_ready = null) {

	if ($district_ready === null) {

		$district_ready = pg_ship_to_district_ready();

	}

	return "SELECT id, order_id, address_1, address_2, " . ($district_ready ? "district, " : "") . "city, state, zip_code, country
		FROM ship_tos
		WHERE order_id IN (" . implode(',', array_map('intval', $order_ids)) . ")
		ORDER BY id ASC";

}

// Where each of the given orders is sent: order id => its addresses, each with
// the id of its shipment (shipments[].id of GET /orders/{id}). An order that
// is sent nowhere, a counter sale or a download, has none.
function api_orders_addresses($order_ids) {

	$out = array_fill_keys(array_map('intval', $order_ids), array());

	foreach ($out ? api_rows(api_orders_addresses_sql(array_keys($out))) : array() as $row) {

		$out[(int)$row['order_id']][] = array('id' => (int)$row['id']) + api_order_shipment_address($row);

	}

	return $out;

}

// The shipping half of an order.
//
// The store keeps one ship_tos row per address an order goes to - most orders
// have one, a gift order can have several - and the tracking numbers hang off
// that row rather than off the order. So this is a block of its own instead of
// a few more fields beside the billing address, and it is read for one order at
// a time: a listing that carried it would need two more queries per row for
// something the listing does not show. The addresses alone come with a listing
// that names them (api_orders_addresses()).
//
// ship_date is presented for what it is. It is a PLANNED dispatch date on many
// configurations, filled in when the order is placed, which is why the store
// itself does not read it to decide whether an order has gone out
// (pg_order_parcels_left() reads the tracking numbers). A client that treats a date
// here as proof of dispatch would be wrong in the same way.
function api_order_shipments($order_id, $states = null) {

	$order_id = (int)$order_id;

	$rows = api_rows("SELECT " . api_order_shipment_columns() . "
		FROM ship_tos
		LEFT JOIN shipping_methods ON shipping_methods.id = ship_tos.shipping_method_id
		WHERE ship_tos.order_id = '" . $order_id . "'
		ORDER BY ship_tos.id ASC");

	if (empty($rows)) {

		return array();

	}

	// One query for the whole order rather than one per recipient: an order with
	// four addresses is not a reason for four round trips.
	$numbers = array();

	foreach (api_rows("SELECT ship_to_id, number FROM shipping_tracking_numbers
			WHERE order_id = '" . $order_id . "' AND TRIM(number) != ''
			ORDER BY id ASC") as $tracking) {

		$key = (int)$tracking['ship_to_id'];

		if (!isset($numbers[$key])) { $numbers[$key] = array(); }

		$numbers[$key][] = $tracking['number'];

	}

	$labels = api_order_labels($order_id);

	if ($states === null) {

		$states = api_orders_shipping_states(array(array('id' => $order_id, 'status' => '')))[$order_id]['addresses'] ?? array();

	}

	$methods = pg_shipment_methods(array_column($rows, 'id'));

	$shipments = array();

	foreach ($rows as $row) {

		$key = (int)$row['id'];
		$state = api_order_shipping_state($states[$key] ?? null);
		$dates = api_order_shipment_dates($row, $state);

		$shipments[] = array(
			'id'   => $key,
			'name' => $row['ship_to_name'],
			'recipient' => array(
				'salutation' => $row['salutation'],
				'first_name' => $row['first_name'],
				'last_name'  => $row['last_name'],
				'company'    => $row['company'],
				'phone'      => $row['phone_number']
			),
			'address' => api_order_shipment_address($row),
			'method' => array(
				'id'   => ((int)$row['shipping_method_id'] > 0) ? (int)$row['shipping_method_id'] : null,
				'name' => ($row['method_name'] === null) ? null : $row['method_name'],
				'code' => $row['shipping_method_code']
			),
			'shipping'         => api_money($row['shipping_cost']),
			'requested_arrival' => api_order_date($row['arrival_date']),
			'ship_date'        => api_order_date($dates['ship_date']),
			'delivery_date'    => api_order_date($dates['delivery_date'])
		) + ($dates['estimated'] ? array('dates_estimated' => true) : array()) + array(
			// The time the address's last goods arrived and order.delivered
			// was announced; null while a part is still to come.
			'delivered_at'     => (pg_delivery_told($row) > 0) ? api_time(pg_delivery_told($row)) : null,
			'complete'         => ((int)$row['complete'] === 1),
			'shipping_state'   => $state,
			'tracking_numbers' => isset($numbers[$key]) ? $numbers[$key] : array(),
			// Each number with the carrier, link, status and dates the order
			// screen shows for it; tracking_numbers stays for older clients.
			'parcels'          => pg_shipment_api_parcels($key, $methods[$key]),
			// The carrier labels made for the address, newest first.
			'labels'           => isset($labels[$key]) ? $labels[$key] : array(),
			'answers'          => api_order_shipment_answers($key)
		);

	}

	return $shipments;

}

// The ship and delivery date of an address. While something of it waits for a
// pre-order they are estimates by the day the product has now
// (pg_preorder_address_dates()); the stored ones stay as they are. An address
// that was sent, a parcel standing for all of it, waits for nothing.
function api_order_shipment_dates($row, $state) {

	require_once(PG_FUNCTIONS_DIR . '/includes/fn/preorder_address_day.php');

	if (!in_array($state, array('not_shipped', 'partially_shipped'), true)) {

		return array('ship_date' => $row['ship_date'], 'delivery_date' => $row['delivery_date'], 'estimated' => false);

	}

	return pg_preorder_address_dates($row['ship_date'], $row['delivery_date'], pg_preorder_address_wait($row['id'], pg_preorder_today()));

}

// What the buyer wrote on the shipping form for one address, a gift note
// among it (api_order_shipment_answers_present()).
function api_order_shipment_answers($ship_to_id) {

	require_once(PG_FUNCTIONS_DIR . '/includes/fn/recipient_answers.php');

	return api_order_shipment_answers_present(pg_recipient_answers_rows($ship_to_id), api_order_answers_base());

}

// Shipping form answer rows (pg_recipient_answers_rows()) in the shape of a
// line's answers (api_order_item_answers_present()): one per field, a check
// box group's values joined by commas. The form is filled in once per address
// and takes no file, so unit is 1 and file null. It stores a row for a field
// left empty too; that is no answer. Pure.
function api_order_shipment_answers_present($rows, $base_url = '/') {

	$answers = array();

	foreach ((array)$rows as $row) {

		$value = api_order_answer_out($row['data'], $base_url);

		if (trim($value) === '') { continue; }

		// The name tells apart rows that hold no field id.
		$key = (int)$row['form_field_id'] . ':' . (string)$row['name'];

		if (isset($answers[$key])) {

			$answers[$key]['value'] .= ', ' . $value;

			continue;

		}

		$answers[$key] = array(
			'unit'     => 1,
			'field_id' => ((int)$row['form_field_id'] > 0) ? (int)$row['form_field_id'] : null,
			'name'     => (string)$row['name'],
			'label'    => ((string)$row['label'] !== '') ? (string)$row['label'] : null,
			'value'    => $value,
			'file'     => null,
			'part'     => null
		);

	}

	return array_values($answers);

}

// The order's kind, cancellation state, EU VAT id, payment time, the part
// its gift cards left unpaid, the driver that took its payment, the buyer's
// note and the staff's, the order it follows and what a return paid of it, each added by a later migration (type 2026.1.4, refunded_amount
// 2026.1.14, the cancellation 2026.1.26, refund_status 2026.1.27, paid_at
// 2026.4.4, the VAT id, gift_card_short, payment_driver, notes and
// the last three 2026.11.0):
// the API also answers while an update has yet to run them, so a site without one
// still answers, with that field null (gift_card_short only feeds
// awaiting_payment, payment_driver payment.provider).
function api_order_state_columns() {

	return array('type', 'prices_include_tax', 'cancelled_at', 'cancellation_reason', 'refund_status', 'refunded_amount', 'vat_id', 'vat_checked_at', 'vat_request_id', 'paid_at', 'gift_card_short', 'payment_driver', 'notes', 'key_code', 'staff_note', 'follows_order_id', 'follows_kind', 'return_paid');

}

// $present lists the state columns the site has; null asks the schema.
// $more is a further column of the caller's own.
function api_order_select($present = null, $more = '') {

	$state = '';

	foreach (api_order_state_columns() as $column) {

		$has = ($present === null)
			? pg_schema_has('orders', $column)
			: in_array($column, $present, true);

		if ($has) {

			$state .= 'orders.' . $column . ', ';

		}

	}

	$state .= pg_order_tax_columns_sql(($present === null) ? null : in_array('tax_number', $present, true)) . ', ';

	// The charged currency arrives with 2026.11.0; without it every order
	// is in the base currency.
	$charged = ($present === null) ? pg_order_charged_ready() : in_array('charged_currency', $present, true);

	require_once(PG_FUNCTIONS_DIR . '/includes/fn/counter_sale.php');

	$to_record = ($present === null) ? pg_counter_sale_to_record_sql() : '';

	if ($to_record !== '') {

		$state .= $to_record . ' AS payment_to_record, ';

	}

	return "SELECT orders.id, orders.order_number, orders.order_date, orders.last_modified_timestamp, orders.status,
			" . $state . ($charged ? 'orders.charged_currency, ' : '') . "orders.contact_id,
			orders.billing_first_name, orders.billing_last_name,
			orders.billing_email_address, orders.billing_company,
			orders.billing_address_1, orders.billing_address_2,
			orders.billing_city, orders.billing_state, orders.billing_zip_code,
			orders.billing_country, orders.billing_phone_number,
			orders.subtotal, orders.discount, orders.tax, orders.tax_exempt, orders.shipping,
			orders.surcharge, orders.gift_card_discount, orders.installment_charges, orders.total,
			orders.payment_method, orders.card_type, orders.payment_installment, orders.transaction_id, orders.special_offer_code,
			contacts.member_id" . (($present === null) ? pg_order_no_certificate_column() : '') . (($more !== '') ? ', ' . $more : '') . "
		FROM orders
		LEFT JOIN contacts ON orders.contact_id = contacts.id" . pg_contact_since_sql('orders', null);

}

// The statuses a status filter names ("complete,exported"), each once, or
// null when one of them is not a status: an unknown value is refused, not
// dropped, so a typo never widens the listing to every status.
function api_orders_status_filter($raw) {

	$statuses = array();

	foreach (explode(',', (string)$raw) as $value) {

		$value = trim($value);

		if (!in_array($value, api_order_statuses(), true)) {

			return null;

		}

		if (!in_array($value, $statuses, true)) {

			$statuses[] = $value;

		}

	}

	return $statuses;

}

// Which listing a call asks for: 'placed' (oldest placed first, the
// default), 'placed_desc' (newest placed first) or 'modified' (oldest change
// first, under modified_since).
function api_orders_list_order($params) {

	if (isset($params['modified_since'])) {

		return 'modified';

	}

	return (isset($params['sort']) && $params['sort'] === 'placed_desc') ? 'placed_desc' : 'placed';

}

// The column a listing pages on, beside the id.
function api_orders_cursor_column($order) {

	return ($order === 'modified') ? 'last_modified_timestamp' : 'order_date';

}

// The mark a cursor starts with, so one made for another listing is refused
// instead of read as a value of this one (api_seo_not_found_cursor_mark()).
function api_orders_cursor_mark($order) {

	$marks = array('placed' => 'p.', 'placed_desc' => 'd.', 'modified' => 'm.');

	return isset($marks[$order]) ? $marks[$order] : 'p.';

}

// The cursor without its mark, or null when it was made for another listing.
// A cursor without any mark was handed out before marks existed, when the
// list ran oldest placed first only, so it is read under that listing. '.' is
// not in the cursor's alphabet, so a marked cursor is never taken for one.
function api_orders_cursor_parts($cursor, $order) {

	$cursor = (string)$cursor;

	if (strpos($cursor, '.') === false) {

		return ($order === 'placed') ? $cursor : null;

	}

	$mark = api_orders_cursor_mark($order);

	return (strpos($cursor, $mark) === 0) ? (string)substr($cursor, strlen($mark)) : null;

}

// The filters of a call, without the cursor: include_count counts the same.
function api_orders_list_where($params, $statuses) {

	$where = array();

	if (isset($params['updated_since'])) {

		$where[] = "orders.order_date >= '" . (int)$params['updated_since'] . "'";

	}

	if (isset($params['date_to'])) {

		$where[] = "orders.order_date <= '" . (int)$params['date_to'] . "'";

	}

	if (isset($params['modified_since'])) {

		$where[] = "orders.last_modified_timestamp >= '" . (int)$params['modified_since'] . "'";

	}

	if (!empty($statuses)) {

		$in = array();

		// Only the store's own words reach the SQL, written as they are.
		foreach (array_intersect($statuses, api_order_statuses()) as $status) {

			$in[] = "'" . $status . "'";

		}

		$where[] = "orders.status IN (" . implode(', ', $in) . ")";

	}

	if (isset($params['order_number']) && $params['order_number'] !== '') {

		$where[] = "orders.order_number = '" . escape($params['order_number']) . "'";

	}

	if (isset($params['email']) && $params['email'] !== '') {

		$where[] = pg_email_address_sql('orders.billing_email_address', pg_email_address_from_query($params['email']));

	}

	// Listed unless the call leaves them out: a client that keeps the orders
	// it reads has to see the ones it knows, also once their last line is gone.
	if (isset($params['empty_carts']) && ($params['empty_carts'] === 'exclude')) {

		require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_cart.php');

		$where[] = pg_order_cart_lines_sql();

	}

	return $where;

}

// One page of a listing, keyset paged on its column then the id: forward for
// 'placed' and 'modified', backward for 'placed_desc'. A newest-first walk
// resumes too: a new order takes the current time and lands before the first
// page, never inside a later one. $cursor is array('v' => int, 'i' => int)
// or null; $present goes to api_order_select().
function api_orders_list_sql($where, $order, $cursor, $limit, $present = null) {

	$column = 'orders.' . api_orders_cursor_column($order);

	$descending = ($order === 'placed_desc');

	if ($cursor !== null) {

		$after = $descending ? '<' : '>';

		$value = "'" . (int)$cursor['v'] . "'";

		$where[] = "(" . $column . " " . $after . " " . $value
			. " OR (" . $column . " = " . $value . " AND orders.id " . $after . " '" . (int)$cursor['i'] . "'))";

	}

	$direction = $descending ? 'DESC' : 'ASC';

	return api_order_select($present)
		. (empty($where) ? '' : ' WHERE ' . implode(' AND ', $where)) . "
		ORDER BY " . $column . " " . $direction . ", orders.id " . $direction . "
		LIMIT " . ((int)$limit + 1);

}

function api_orders_list($params) {

	$statuses = null;

	if (isset($params['status']) && $params['status'] !== '') {

		$statuses = api_orders_status_filter($params['status']);

		if ($statuses === null) {

			api_fail_validation(lang(array(
				'string' => '{var:1} must be one of: {var:2}',
				'vars'   => array('status', implode(', ', api_order_statuses()))
			)), 'status');

		}

	}

	// modified_since has its own order, the last change oldest first: a
	// client walks forward from its last read.
	if (isset($params['modified_since']) && isset($params['sort'])) {

		api_fail_validation(lang('sort cannot be used with modified_since, which lists the oldest change first.'), 'sort');

	}

	$order = api_orders_list_order($params);

	$where = api_orders_list_where($params, $statuses);

	$cursor = null;

	if (isset($params['cursor']) && $params['cursor'] !== '') {

		$parts = api_orders_cursor_parts($params['cursor'], $order);

		$cursor = ($parts === null) ? null : api_cursor_decode($parts);

		if ($cursor === null) {

			api_fail(400, 'invalid_cursor', lang('The cursor is not readable. Start the listing again without one.'), 'cursor');

		}

	}

	$limit = isset($params['limit']) ? (int)$params['limit'] : 50;

	$rows = api_rows(api_orders_list_sql($where, $order, $cursor, $limit));

	$has_more = (count($rows) > $limit);

	if ($has_more) {

		array_pop($rows);

	}

	$next_cursor = null;

	if ($has_more && !empty($rows)) {

		$last = $rows[count($rows) - 1];

		$next_cursor = api_orders_cursor_mark($order) . api_cursor_encode($last[api_orders_cursor_column($order)], $last['id']);

	}

	$total = null;

	if (!empty($params['include_count'])) {

		$total = (int)api_value("SELECT COUNT(*) FROM orders" . (empty($where) ? '' : ' WHERE ' . implode(' AND ', $where)));

	}

	$out = array();

	$taxes = api_orders_tax_lines(array_column($rows, 'id'));

	$states = api_orders_shipping_states($rows);

	$chain = api_orders_follow_chain($rows);

	// Read for the page, so api_order_present() asks nothing for each order.
	pg_contact_since_list(array_column($rows, 'contact_id'));

	$addresses = api_orders_list_names_addresses(api_request_input()) ? api_orders_addresses(array_column($rows, 'id')) : null;

	foreach ($rows as $row) {

		$out[] = api_order_present($row + array('tax_lines' => $taxes[(int)$row['id']]['order'] ?? array(), 'shipping_word' => $states[(int)$row['id']]['shipping'] ?? null, 'follow_chain' => $chain[(int)$row['id']] ?? null))
			+ (($addresses === null) ? array() : array('delivery_addresses' => $addresses[(int)$row['id']]));

	}

	api_ok_list($out, $limit, $next_cursor, $total);

}

function api_orders_get($params) {

	api_orders_get_for(api_current_app()['owner'], $params);

}

// The order for $owner; the assistant passes the person who asked.
function api_orders_get_for($owner, $params) {

	$order = api_order_full((int)$params['id'], $owner);

	if ($order === null) {

		api_fail_not_found(lang('Order'));

	}

	// Only an order whose prices hold their tax is ever lower there.
	api_ok($order + array('parasut_invoice_total' => empty($order['prices_include_tax']) ? null : api_order_parasut_invoice_total((int)$params['id'])));

}

// What the order's sales invoice at Paraşüt comes to where that is lower than
// what was paid (parasut_order_document_lower()); null while none is there, and
// for one that comes to the order's total.
function api_order_parasut_invoice_total($id) {

	$id = (int)$id;

	$order = api_row("SELECT * FROM orders WHERE id = '" . $id . "' LIMIT 1");

	if ($order === null) {

		return null;

	}

	$own = trim((string)(isset($order['parasut_invoice_id']) ? $order['parasut_invoice_id'] : ''));

	require_once(PG_FUNCTIONS_DIR . '/includes/fn/parasut.php');

	if ((($own === '') || parasut_order_invoice_unsure($own)) && (parasut_order_erp_invoice($id)['state'] !== 'parasut')) {

		return null;

	}

	$lower = parasut_order_document_lower($order);

	return ($lower === null) ? null : api_money($lower['total'] - $lower['left']);

}

// One order as GET /orders/{id} answers it: the order with its lines and its
// shipments; null when there is no such order. $owner is whose rights it is
// read with, the calling application's owner when left out (api_reads_for()).
function api_order_full($id, $owner = null) {

	require_once(dirname(__FILE__) . '/order_proofs.php');

	$id = (int)$id;

	$row = api_row(api_order_select(null, pg_booking_deposit_order_column()) . " WHERE orders.id = '" . $id . "' LIMIT 1");

	if ($row === null) {

		return null;

	}

	// The lines, with the product id carried through: a marketplace matching an
	// order back to its own catalogue needs the identifier, not only the name
	// the product happened to have when the order was placed.
	//
	// Two names, because they answer different questions. order_items.name is
	// the line's own copy, written when the order was placed and never touched
	// again - it is what the customer bought and what belongs on an invoice.
	// products.name is the catalogue today, which may have been renamed since,
	// and is null when the product has been deleted altogether.
	//
	// ship_to_id says which delivery (shipments[].id) the line went in: a
	// return names lines of one delivery (POST /orders/{id}/returns). null
	// for a line sent to no address, which cannot be returned.
	//
	// A basket's line saved for later counts in no total and View Order does
	// not list it, so neither does the answer.
	$item_rows = api_rows("SELECT order_items.id, order_items.product_id, order_items.quantity,
			order_items.price, order_items.tax_total, order_items.shipping,
			order_items.product_name, order_items.ship_to_id,
			" . pg_order_line_name_sql() . " AS line_name, products.name AS catalogue_name" . pg_preorder_access_select_sql() . "
		FROM order_items
		LEFT JOIN products ON order_items.product_id = products.id
		WHERE order_items.order_id = '" . $id . "'" . pg_order_item_active_sql('order_items') . "
		ORDER BY order_items.id ASC");

	$items = array();

	require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_made_forms.php');

	$made = pg_order_made_forms_api($id, api_reads_for($owner), api_current_scopes());

	$answers = api_order_item_answers($id);

	$correctable = api_order_answers_correctable($id, array_keys($answers));

	require_once(PG_FUNCTIONS_DIR . '/includes/fn/pick_waves.php');

	$components = pg_pick_pack_bundle_components(array_column($item_rows, 'id'));

	require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_proofs.php');

	$proofs = pg_order_proofs_of_orders($id)[$id]['lines'] ?? array();
	$taxes = api_orders_tax_lines(array($id))[$id] ?? array('order' => array(), 'sold' => array());

	foreach ($item_rows as $item) {

		$items[] = array(
			'id'             => (int)$item['id'],
			'product_id'     => ($item['product_id'] > 0) ? (int)$item['product_id'] : null,
			'name'           => $item['product_name'],
			// What the order's screens and papers call the line.
			'product_title'  => pg_product_title_text($item['line_name']),
			'catalogue_name' => ($item['catalogue_name'] === null) ? null : $item['catalogue_name'],
			'ship_to_id'     => ((int)$item['ship_to_id'] > 0) ? (int)$item['ship_to_id'] : null,
			// The form records the line made when the order completed
			// (GET /forms/{form_id}/submissions/{id}).
			'made_submissions' => isset($made[(int)$item['id']]) ? $made[(int)$item['id']] : array(),
			'quantity'       => (int)$item['quantity'],
			'price'          => api_money($item['price']),
			// The tax on the whole line, not on one unit. price stays per unit,
			// which is what a caller needs to show a line; multiplying this by
			// the quantity would count it again.
			'tax'            => api_money($item['tax_total']),
			'tax_lines'      => api_order_tax_lines_present($taxes['sold'][(int)$item['id']] ?? array()),
			'shipping'       => api_money($item['shipping']),
			// The first day of the access the line gives to a private folder:
			// null for a line that gives none, and for one sold on pre-order
			// until its product is out.
			'access_from'    => pg_preorder_access_from($item, $row),
			'answers'        => isset($answers[(int)$item['id']]) ? $answers[(int)$item['id']] : array(),
			// What POST /orders/{id}/answers takes for them, and of which piece.
			'answer_fields'  => isset($correctable[(int)$item['id']]) ? $correctable[(int)$item['id']]['fields'] : array(),
			'answer_units'   => isset($correctable[(int)$item['id']]) ? $correctable[(int)$item['id']]['units'] : array(),
			'components'     => api_order_item_components_present(
				isset($components[(int)$item['id']]) ? $components[(int)$item['id']] : array(), $item['quantity']),
			// Where the line's proof stands (GET /orders/{id}/proofs).
			'proof'          => api_order_proof_state_present($proofs[(int)$item['id']] ?? null)
		);

	}

	$states = api_orders_shipping_states(array($row))[$id] ?? array('shipping' => null, 'addresses' => array());

	$order = api_order_present($row + array('tax_lines' => $taxes['order'], 'shipping_word' => $states['shipping']), $items, api_order_shipments($id, $states['addresses'])) + api_order_stock_put_back_notes($id);

	$order['booking'] = api_order_booking_present(pg_booking_deposit_of_order($id, null, (int)$row['deposit_booking_id']));

	// A marketplace order carries its packages' notes, as View Order shows
	// them; an empty list when none has one. The key is absent on every
	// other order, so a client tells a site that answers it by the key.
	if (array_key_exists('type', $row) && ((string)$row['type'] === 'marketplace')) {

		$order['marketplace_notes'] = api_order_marketplace_notes(mp_line_cancel_order_notes($id));

	}

	return $order;

}

// The booking whose deposit the order charges, as View Order names it, from
// pg_booking_deposit_of_order(); null for an order that is none's. Pure.
function api_order_booking_present($facts) {

	if (!is_array($facts)) {

		return null;

	}

	return array(
		'id'            => (int)$facts['id'],
		'order_item_id' => (int)$facts['order_item_id'],
		'service_name'  => ($facts['service'] !== '') ? $facts['service'] : null,
		'staff_name'    => ($facts['staff'] !== '') ? $facts['staff'] : null,
		'start_at'      => api_time($facts['start_at']),
		'end_at'        => api_time($facts['end_at']),
		'state'         => $facts['state'],
		'deposit_state' => pg_booking_deposit_state_name($facts['deposit'])
	);

}

// What api_order_booking_present() returns.
function api_order_booking_schema() {

	return array(
		'id'            => 'integer',
		'order_item_id' => 'integer',
		'service_name'  => 'string?',
		'staff_name'    => 'string?',
		'start_at'      => 'datetime?',
		'end_at'        => 'datetime?',
		'state'         => 'string',
		'deposit_state' => 'string?'
	);

}

// The units of the order that went back to a stock location where nobody can
// buy them, as View Order says it; an empty list when there are none.
function api_order_stock_put_back_notes($id) {

	require_once(PG_FUNCTIONS_DIR . '/includes/fn/stock_put_back_note.php');

	return array('stock_put_back_notes' => pg_stock_put_back_notes_present(pg_stock_put_back_notes((int)$id)));

}

// The notes of an order's marketplace packages, from
// mp_line_cancel_order_notes(), as GET /orders/{id} answers them: the map
// row's note (last_error), the lines cancelled on the marketplace after the
// order shipped or was invoiced (warned: still on the order, settled on the
// marketplace) and the lines that left the order after the import
// (dropped). Amounts in minor units, worked out as the panel's notes work
// them out. Pure.
function api_order_marketplace_notes($notes) {

	$out = array();

	foreach ((array)$notes as $note) {

		$warned = array();

		foreach ((array)(isset($note['warned']) ? $note['warned'] : array()) as $line) {

			$units = (int)(isset($line['warned']) ? $line['warned'] : 0);

			$warned[] = array(
				'name'     => (string)(isset($line['name']) ? $line['name'] : ''),
				'quantity' => $units,
				'amount'   => api_money(mp_line_cancel_amount($line, $units)),
				'as'       => ((string)(isset($line['warned_as']) ? $line['warned_as'] : '') === 'invoiced') ? 'invoiced' : 'shipped'
			);

		}

		$dropped = array();

		foreach ((array)(isset($note['dropped']) ? $note['dropped'] : array()) as $line) {

			$dropped[] = array(
				'name'     => (string)(isset($line['name']) ? $line['name'] : ''),
				'quantity' => (int)(isset($line['dropped']) ? $line['dropped'] : 0),
				'amount'   => api_money(mp_line_cancel_dropped_amount($line))
			);

		}

		$out[] = array(
			'note'    => (string)(isset($note['note']) ? $note['note'] : ''),
			'warned'  => $warned,
			'dropped' => $dropped
		);

	}

	return $out;

}

// What is inside a bundle's line, from pg_pick_pack_bundle_components(): the
// bundle has no shelf, so whoever packs from this answer needs its products.
// quantity counts the whole line, as the pick list does: three in each of two
// sold bundles is 6. name is the product's name today, as a line's
// catalogue_name, null once the product is deleted, and so is description;
// product_title is what the order's screens and papers call it, the name it was
// sold under. Empty for a line that is not a bundle and for one sold before its
// contents were kept. Pure.
function api_order_item_components_present($rows, $units) {

	$out = array();

	foreach ((array)$rows as $row) {

		$out[] = array(
			'product_id'  => (int)$row['product_id'],
			'name'        => ($row['code'] === null) ? null : (string)$row['code'],
			'description' => ($row['catalog_title'] === null) ? null : pg_product_title_text($row['catalog_title']),
			'product_title' => pg_order_part_name($row['short_description'], $row['code']),
			'quantity'    => max(0, (int)$row['quantity']) * max(0, (int)$units)
		);

	}

	return $out;

}

// The product form answers of an order's lines, by line id
// (api_order_item_answers_present()), in one query: the line's own first, then
// those about the products inside a bundle, in the bundle's order. A file's row is joined
// for its name, size and type; a file deleted from Files since leaves the
// answer's text and no file. Empty on a site whose files table lacks a column
// the query names, as api_rows() answers a failed query with no rows.
function api_order_item_answers($order_id) {

	require_once(PG_FUNCTIONS_DIR . '/includes/fn/bundle_part_forms.php');

	$rows = api_rows("SELECT form_data.order_item_id, form_data.quantity_number,
			" . pg_form_data_part_column_sql() . ", part.name AS part_code,
			" . pg_order_part_answer_title_sql('part', pg_form_data_part_ready() && pg_order_part_title_ready()) . " AS part_title,
			form_data.form_field_id, form_data.data, form_data.file_id,
			IF(form_data.name = '', COALESCE(form_fields.name, ''), form_data.name) AS name,
			form_fields.label,
			files.name AS file_name, files.size AS file_size, files.type AS file_type
		FROM form_data
		LEFT JOIN form_fields ON form_fields.id = form_data.form_field_id
		LEFT JOIN files ON (files.id = form_data.file_id) AND (form_data.file_id > 0)
		LEFT JOIN products AS part ON part.id = " . (pg_form_data_part_ready() ? 'form_data.part_product_id' : '0') . "
		WHERE (form_data.order_id = '" . (int)$order_id . "')
			AND (form_data.order_item_id > 0)
			AND (form_data.form_id = '0')
		ORDER BY " . pg_form_data_part_order_sql() . "form_data.id ASC");

	return api_order_item_answers_present($rows, api_order_answers_base());

}

// The site's address, with its path and the slash at the end, that an
// answer's links and files are given under.
function api_order_answers_base() {

	return (defined('URL_SCHEME') ? URL_SCHEME : 'https://')
		. (defined('HOSTNAME_SETTING') ? HOSTNAME_SETTING : '')
		. (defined('PATH') ? PATH : '/');

}

// An answer as something outside the site can use: a rich text answer keeps
// its links and pictures with the site's {path} token, which the order screen
// fills when it is drawn. Here it becomes the site's address, the markup
// stays. $base_url ends with a slash. Pure.
function api_order_answer_out($data, $base_url) {

	return str_replace('{path}', (string)$base_url, (string)$data);

}

// Product form answer rows (form_data with its field's name and label and its
// file's name, size and type) as each line's answers: one per unit and field
// in the order they were stored, a check box group's values joined by commas
// as the order screen and the CSV show them. A file is its id, name, size,
// type and its address on the site, the one get_file.php serves; that address
// opens for order staff and the buyer, not for the API key, which reads the
// file's bytes nowhere else. part names the product inside a bundle the answer
// is about, null for the line's own form. Pure.
function api_order_item_answers_present($rows, $base_url) {

	$lines = array();

	foreach ((array)$rows as $row) {

		$line_id = (int)$row['order_item_id'];
		$part_id = (int)($row['part_product_id'] ?? 0);
		$key = $part_id . ':' . (int)$row['quantity_number'] . ':' . (int)$row['form_field_id'];

		if (isset($lines[$line_id][$key])) {

			$lines[$line_id][$key]['value'] .= ', ' . api_order_answer_out($row['data'], $base_url);

			continue;

		}

		$file = null;

		if (((int)$row['file_id'] > 0) && isset($row['file_name']) && ((string)$row['file_name'] !== '')) {

			$file = array(
				'id'   => (int)$row['file_id'],
				'name' => (string)$row['file_name'],
				'size' => (int)$row['file_size'],
				'type' => (string)$row['file_type'],
				'url'  => $base_url . encode_url_path((string)$row['file_name'])
			);

		}

		$lines[$line_id][$key] = array(
			'unit'     => (int)$row['quantity_number'],
			'field_id' => ((int)$row['form_field_id'] > 0) ? (int)$row['form_field_id'] : null,
			'name'     => (string)$row['name'],
			'label'    => (isset($row['label']) && ($row['label'] !== null)) ? (string)$row['label'] : null,
			'value'    => ($file !== null) ? $file['name'] : api_order_answer_out($row['data'], $base_url),
			'file'     => $file,
			'part'     => ($part_id > 0) ? array(
				'product_id' => $part_id,
				'name'       => isset($row['part_code']) ? (string)$row['part_code'] : null,
				'product_title' => pg_order_part_name($row['part_title'] ?? '', $row['part_code'] ?? '')
			) : null
		);

	}

	foreach ($lines as $line_id => $answers) {

		$lines[$line_id] = array_values($answers);

	}

	return $lines;

}

// One answer of a line's product form or of a shipment's shipping form,
// declared for the OpenAPI document.
function api_order_answer_schema() {

	return array(
		'unit'     => 'integer',
		'field_id' => 'integer?',
		'name'     => 'string',
		'label'    => 'string?',
		'value'    => 'string',
		'file'     => 'OrderItemFile?',
		'part'     => 'OrderAnswerPart?'
	);

}

// The product inside a bundle an answer is about: name as in the line's
// components, null once the product is deleted, product_title the name it was
// sold under.
function api_order_answer_part_schema() {

	return array(
		'product_id' => 'integer',
		'name'       => 'string?',
		'product_title' => 'string'
	);

}

function api_order_item_file_schema() {

	return array(
		'id'   => 'integer',
		'name' => 'string',
		'size' => 'integer',
		'type' => 'string',
		'url'  => 'string'
	);

}

// What a status change asks of an order, from the status it has ($from) to the
// one sent ($to): 'none', 'set', 'cancel', 'restore' or 'refuse'. The store's
// one rule, pg_order_status_move() (includes/fn/order_status.php), which the
// Workspace's order writer follows too.
function api_orders_status_move($from, $to) {

	return pg_order_status_move($from, $to);

}

function api_orders_update($params) {

	$id = (int)$params['id'];

	$existing = api_row("SELECT id, order_number, status FROM orders WHERE id = '" . $id . "' LIMIT 1");

	if ($existing === null) {

		api_fail_not_found(lang('Order'));

	}

	$app = api_current_app();

	$set = array();

	// Everything the body asks for is judged before anything is carried out.
	//
	// The order matters: cancelling runs the store's own cancellation path,
	// which refunds and mails, and it must not run only for the call to be
	// refused a few lines later. It is also what lets a dry run mean something
	// on this endpoint - the checks are above the first write, so X-Dry-Run
	// answers after all of them.
	$move = isset($params['status'])
		? api_orders_status_move($existing['status'], $params['status'])
		: 'none';

	if ($move === 'refuse') {

		api_fail_validation(pg_order_status_move_refusal($existing['status'], $params['status']), 'status');

	}

	$cancelling = ($move === 'cancel');
	$restoring  = ($move === 'restore');

	// A cancel that would void the payment moves money ('moves_money_path'):
	// refused to an app connected by sign-in over MCP before anything else is
	// checked or written, a dry run included.
	if ($cancelling) {

		api_orders_cancel_money_gate($id);

	}

	if (isset($params['notes'])) {

		// A longer text was refused by the parameter's max_length; the rest
		// of what the checkout does to a note is done here as well.
		require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_note.php');
		$note = pg_order_note_stored($params['notes']);
		$set[] = 'notes = ' . (($note === null) ? 'NULL' : "'" . escape($note) . "'");

	}

	if (isset($params['staff_note'])) {

		require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_staff_note.php');

		if (!pg_order_staff_note_ready()) {

			api_fail_validation(lang('The staff note of an order waits for a database update. Run the update, then try again.'), 'staff_note');

		}

		$staff_note = pg_order_staff_note_text($params['staff_note']);
		$set[] = 'staff_note = ' . (($staff_note === '') ? 'NULL' : "'" . escape($staff_note) . "'");

	}

	if ($move === 'set') {

		$set[] = "status = '" . escape($params['status']) . "'";

	}

	if (empty($set) && !isset($params['status'])) {

		api_fail_validation(lang('No writable field was sent.'));

	}

	// cancel_subscriptions left out: the default, the running subscriptions
	// the order started are cancelled with it.
	$cancel_subscriptions = isset($params['cancel_subscriptions']) ? (bool)$params['cancel_subscriptions'] : null;

	// cancel_booking left out: nobody was asked, so the booking stays.
	$cancel_booking = isset($params['cancel_booking']) ? (bool)$params['cancel_booking'] : null;

	if ($cancelling && $cancel_booking) {

		api_orders_cancel_booking_gate($id);

	}

	// A rehearsal hears that the payment a cancel would refund pays another
	// invoice, too; the cancel itself asks again under its lock.
	if ($cancelling && api_dry_run_requested()) {

		require_once(PG_FUNCTIONS_DIR . '/includes/fn/refund_money_elsewhere.php');

		$elsewhere = pg_refund_elsewhere_cancel($id);

		if (pg_refund_elsewhere_asks($elsewhere, !empty($params['confirm_money_elsewhere']))) {

			api_fail(409, 'refund_money_elsewhere', pg_refund_elsewhere_text($elsewhere), 'confirm_money_elsewhere');

		}

	}

	api_dry_run_stop('updated', 'order', array(
		'id'        => $id,
		'status'    => isset($params['status']) ? $params['status'] : null,
		'cancelling' => $cancelling,
		'restoring' => $restoring
	) + ($cancelling ? array('subscriptions' => api_orders_cancel_subscriptions($id, $cancel_subscriptions), 'pickup_note' => api_orders_cancel_pickup_note($id, $params)) : array()));

	$audit_before = pg_audit_fetch('orders', $id);

	// Cancelling is not a status write.
	//
	// The store has one cancellation path, process_order_cancellation(), and it
	// does more than set a column: it refuses an order that has already
	// shipped, records who cancelled it and why, attempts the refund through
	// whichever gateway took the payment, and emails the customer. An API that
	// wrote the column itself would produce an order that is cancelled in the
	// list and unrefunded in the ledger, with the customer never told.
	//
	// It is called as an administrator because an application only reaches this
	// endpoint when its owner deliberately granted orders:write, and the
	// pre-shipment guard exists to stop a CUSTOMER cancelling behind the
	// operator's back - not the operator's own integration.
	if ($cancelling) {

		$reason = isset($params['cancellation_reason'])
			? $params['cancellation_reason']
			: function () use ($app) {
				return lang(array('string' => 'Cancelled through the API by {var:1}.', 'vars' => $app['name']));
			};

		// put_stock_back is about the units that have not left the shop, put
		// back when it is left out (pg_order_cancel_stock_back()).
		$put_stock_back = isset($params['put_stock_back']) ? (bool)$params['put_stock_back'] : null;

		$outcome = process_order_cancellation($id, $reason, true, (int)$app['owner']['id'], null, $put_stock_back, $cancel_subscriptions, !empty($params['confirm_money_elsewhere']), $cancel_booking,
			array('sent_stock_back' => !empty($params['put_sent_stock_back'])));

		// Part of the payment the cancel would refund pays another invoice.
		if ($outcome['status'] === 'money_elsewhere') {

			api_fail(409, 'refund_money_elsewhere', $outcome['message'], 'confirm_money_elsewhere');

		}

		if ($outcome['status'] === 'not_found') {

			api_fail_not_found(lang('Order'));

		}

		if ($outcome['status'] === 'shipped') {

			api_fail(409, 'order_already_shipped', lang('This order has already shipped and cannot be cancelled.'));

		}

		// Another cancellation or a restore of the order did not end in time.
		if ($outcome['status'] === 'busy') {

			api_fail(409, 'order_busy', pg_order_cancel_busy_message(), 'status');

		}

		if ($outcome['status'] === 'error') {

			api_fail_server();

		}

	}

	// Out of cancelled the order goes the way the order screen's Restore
	// takes it. A plain status write left cancelled_at, the reason and a
	// manual_required refund flag on a completed order, and its gift cards
	// expired. False: another request moved it out of cancelled meanwhile,
	// or its money went back in full ($restore_refusal 'refunded'): a new
	// order sells it again.
	$restore_refusal = '';
	if ($restoring && !pg_order_restore_cancelled($id, $params['status'], $restore_refusal)) {

		if ($restore_refusal === 'refunded') {

			api_fail(409, 'order_refunded', pg_order_restore_refused_text($id), 'status');

		}

		if ($restore_refusal === 'refund_unclear') {

			require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_refund_attempts.php');
			$attempt = pg_refund_attempt_open($id);

			api_fail(409, 'refund_unclear', pg_order_restore_unclear_message(), 'status', null, ($attempt !== null) ? (int)$attempt['id'] : null);

		}

		if ($restore_refusal === 'busy') {

			api_fail(409, 'order_busy', pg_order_cancel_busy_message(), 'status');

		}

		api_fail_validation(lang('Only cancelled orders can be restored.'), 'status');

	}

	// A plain status move lands only while the order still has the status it
	// was read with (api_orders_update_sql()): a cancellation that came in
	// between is not written over, as the order list and the Workspace keep it.
	if (!empty($set) && (api_exec(api_orders_update_sql($id, $set, ($move === 'set') ? $existing['status'] : null)) < 1) && ($move === 'set')) {

		api_fail(409, 'order_changed', lang('The order changed in the meantime. Read it again and repeat the change.'), 'status');

	}

	log_activity(lang(array(
		'string' => 'Order ({var:1}) was changed through the API by the application {var:2} (key {var:3}).',
		'vars'   => array($existing['order_number'], $app['name'], $app['api_key'])
	)), $app['owner']['username']);

	pg_audit_record($cancelling ? 'cancel' : ($restoring ? 'restore' : 'update'), 'orders', $id, $audit_before);

	$row = api_row(api_order_select() . " WHERE orders.id = '" . $id . "' LIMIT 1");

	// Cancellation announces itself from inside process_order_cancellation(),
	// so only the other status moves are reported here.
	if (isset($params['status']) && $params['status'] !== 'cancelled' && $params['status'] !== $existing['status']) {

		pg_announce('order.status_changed', array(
			'id'           => $id,
			'order_number' => $row['order_number'],
			'status'       => $params['status'],
			'previous'     => $existing['status']
		), array('listeners' => false));

	}

	// A restored order whose one-use key code another order used meanwhile.
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_key_code.php');
	$key_code_note = $restoring ? pg_order_key_code_elsewhere_text($id) : '';

	api_ok(api_order_present(api_order_row_shipping($row)) + api_order_stock_put_back_notes($id) + (($key_code_note !== '') ? array('key_code_note' => $key_code_note) : array()) + ($cancelling ? api_orders_cancel_booking_answer(isset($outcome['booking']) ? $outcome['booking'] : null) : array()));

}

// Whether the caller may cancel the booking that order $id is the deposit of:
// what POST /bookings/{id}/cancel asks, the scope and the owner's own reach.
// Refused before anything is written, a dry run too. An order without such a
// booking has nothing to refuse.
function api_orders_cancel_booking_gate($id) {

	$facts = pg_booking_deposit_of_order((int)$id);

	if ($facts === null) {

		return;

	}

	require_once(PG_FUNCTIONS_DIR . '/includes/fn/booking_agenda.php');

	$reach = pg_booking_agenda_user_scope(api_current_app()['owner']);

	if (!api_has_scope(api_current_scopes(), 'bookings:write') || !pg_booking_agenda_scope_allows($reach, $facts['staff_id'])) {

		api_fail(403, 'forbidden', lang('This application may not cancel the booking of this order. Leave cancel_booking out: the booking then stays.'), 'cancel_booking');

	}

}

// What the answer of a cancel says of the booking whose deposit the order was
// ($result, the 'booking' of process_order_cancellation()'s answer); nothing
// for any other order.
function api_orders_cancel_booking_answer($result) {

	$notices = pg_booking_deposit_cancel_notices($result, false);

	if (!$notices) {

		return array();

	}

	return array(
		'booking'      => api_order_booking_present($result['facts']),
		'booking_note' => implode(' ', array_column($notices, 'text'))
	);

}

// The subscriptions a cancel of order $id would cancel with it, for its dry
// run: none when the caller keeps them ($cancel false).
function api_orders_cancel_subscriptions($id, $cancel) {

	if ($cancel === false) {

		return array();

	}

	require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_cancel_subscriptions.php');

	return array_map(function ($row) {

		return array(
			'id'           => (int)$row['id'],
			'product_name' => (string)$row['product_name'],
			'status'       => (string)$row['status']
		);

	}, pg_order_subscriptions_running($id));

}

// What the order screen's cancel box says of a parcel closed for pickup, for
// the dry run of a cancel: '' when none is. $params is the call's body.
function api_orders_cancel_pickup_note($id, $params) {

	require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_cancel_stock.php');

	$offer = pg_order_cancel_stock_offer($id);

	$line = pg_order_cancel_pickup_line($id, ($offer['here'] > 0) && (!isset($params['put_stock_back']) || (bool)$params['put_stock_back']));

	return ($line === null) ? '' : lang($line);

}

// The UPDATE of POST /orders/{id}: $set the assignments, stamped in the same
// statement. $from, when given, is the status the order was read with: a
// status move is written only while the order still has it, so a
// cancellation, a restore or an export between the read and the write leaves
// no row changed instead of being written over. Pure but for escape().
// Whether cancelling an order is refused to this caller: only to a caller the
// money tools are closed to ($closed, pg_mcp_caller_money_closed()), and only
// when the cancel would ask the payment service to void the payment, at once
// or after a confirmation that part of it pays another invoice. An unpaid
// order, a payment no driver can void, one a part of which went back already
// or auto refund off leave the cancel open. The cancel is never run without
// its refund instead: the shop chose that a cancelled order is refunded.
// $plan is pg_order_cancel_settle(). Pure.
function api_orders_cancel_money_refused($closed, $plan) {

	return $closed && (($plan['action'] === 'void') || !empty($plan['asks']));

}

// Refuse the cancel of order $id with 403 moves_money_closed when it would
// void the payment and the caller is an app connected by sign-in over MCP
// (api_orders_cancel_money_refused()). The REST API, an application key and a
// team devices session pass; includes/mcp/tools.php is loaded only over MCP.
// The order is read and its plan made the way process_order_cancellation()
// does it, with the site's auto refund setting.
function api_orders_cancel_money_gate($id) {

	if (!function_exists('pg_mcp_caller_money_closed') || !pg_mcp_caller_money_closed()) {

		return;

	}

	$order = pg_order_cancel_row($id);

	if ($order === null) {

		return;

	}

	if (api_orders_cancel_money_refused(true, pg_order_cancel_settle($order))) {

		list($status, $code, $message) = pg_mcp_money_closed_refusal();

		api_fail($status, $code, $message, 'status');

	}

}

function api_orders_update_sql($id, $set, $from = null) {

	return "UPDATE orders SET " . implode(', ', $set) . ", " . pg_order_touch_sql()
		. " WHERE id = '" . (int)$id . "'"
		. (($from === null) ? '' : " AND status = '" . escape((string)$from) . "'")
		. " LIMIT 1";

}

// Recording that an order went out.
//
// The number is the event, not the date. The store's own answer to "has this
// shipped" is whether a tracking number exists (pg_order_parcels_left()), because
// ship_tos.ship_date is a planned dispatch date on many configurations and is
// filled in when the order is placed. So this endpoint is about the numbers;
// the dates are there for a caller that keeps them.
//
// Written through update_order(), the function the order screen itself posts
// to, rather than into the two tables directly. That function is where the
// rest of the work lives: it removes the numbers this call did not send, marks
// the order modified, writes the activity line and - only when asked - triggers
// the store's "your order has shipped" mail. Writing the tables here would have
// produced a shipment the shop's own screens could disagree with.
//
// The mail is opt-in. An integration backfilling last month's shipments must
// not send a month of notifications to customers who received their parcels
// weeks ago, and an unwanted mail cannot be taken back.
function api_orders_ship($params) {

	$id = (int)$params['id'];

	$order = api_row("SELECT id, order_number, status, contact_id, billing_email_address, "
		. (pg_schema_has('orders', 'type') ? 'type' : "'' AS type")
		. " FROM orders WHERE id = '" . $id . "' LIMIT 1");

	if ($order === null) {

		api_fail_not_found(lang('Order'));

	}

	$refusal = api_orders_ship_refusal($order['status']);

	if ($refusal !== null) {

		api_fail($refusal['status'], $refusal['code'], $refusal['message']);

	}

	$app = api_current_app();

	$recipients = api_rows("SELECT id, ship_date, delivery_date, shipping_method_code
		FROM ship_tos WHERE order_id = '" . $id . "' ORDER BY id ASC");

	if (empty($recipients)) {

		api_fail(409, 'no_shipping_address',
			lang('This order has no shipping address, so there is nothing to ship.'));

	}

	// Which address. One is the normal case and naming it would be ceremony;
	// several is exactly the case where guessing puts the number on the wrong
	// parcel, so there the caller has to say.
	$recipient = null;

	if (isset($params['ship_to_id'])) {

		foreach ($recipients as $row) {

			if ((int)$row['id'] === (int)$params['ship_to_id']) {

				$recipient = $row;

				break;

			}

		}

		if ($recipient === null) {

			api_fail_validation(lang('That shipping address does not belong to this order.'), 'ship_to_id');

		}

	} elseif (count($recipients) === 1) {

		$recipient = $recipients[0];

	} else {

		api_fail_validation(
			lang('This order ships to more than one address: say which one this shipment is for.'), 'ship_to_id');

	}

	// The list, when sent, replaces what the address has, which is what the
	// order screen does with the same field: a shipment that lost a parcel has
	// to be able to go back to one number, and a caller that sends what it
	// knows every time can repeat the call without collecting duplicates. Left
	// out, the numbers are not touched (api_orders_ship_recipient()).
	$numbers = array();

	if (isset($params['tracking_numbers'])) {

		foreach ($params['tracking_numbers'] as $value) {

			if (!is_scalar($value)) {

				api_fail_validation(lang('A tracking number is a single line of text.'), 'tracking_numbers');

			}

			$number = trim((string)$value);

			if ($number === '') {

				continue;

			}

			if (mb_strlen($number) > 100) {

				api_fail_validation(lang('A tracking number cannot be longer than 100 characters.'), 'tracking_numbers');

			}

			if (pg_tracking_number_refusal($number) !== '') {

				api_fail_validation(pg_tracking_number_refusal($number), 'tracking_numbers');

			}

			if (!in_array($number, $numbers, true)) {

				$numbers[] = $number;

			}

		}

	}

	if (!isset($params['tracking_numbers']) && !isset($params['ship_date']) && !isset($params['delivery_date'])) {

		api_fail_validation(lang('No writable field was sent.'));

	}

	// Above: the order exists, it was not cancelled, the address belongs to it,
	// every tracking number is a line of text of a sane length, and the body
	// asks for something. Below: the first write.
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_ship_mark.php');

	$plan = api_orders_ship_plan($id, $recipient, $params, $numbers);

	$request = $plan['request'];

	$detail = array(
		'order_id'   => $id,
		'ship_to_id' => (int)$recipient['id']
	);

	// Only a list that was sent replaces anything, and the rehearsal says so
	// the same way.
	if (array_key_exists('tracking_numbers', $request)) {

		$detail['tracking_numbers'] = $request['tracking_numbers'];

	}

	// An unknown carrier is not refused: an integration that sends its own
	// courier's name must still be able to ship. It is kept as sent, and the
	// answer says it was not recognised (pg_shipment_api_carrier()).
	$carrier_answer = pg_shipment_api_carrier(isset($params['carrier']) ? $params['carrier'] : '');

	$detail += $carrier_answer;

	// What the customer hears of this call, the line View Order draws under
	// "Mark as shipped" (pg_order_ship_mark_mail_line()), so a client can say
	// whether the customer was told before and after it writes.
	$notice = array('customer_notice' => api_orders_ship_notice(
		isset($params['notify']) && $params['notify'],
		pg_order_cancellation_mails_customer($order),
		pg_order_shipped_mail_status(),
		pg_order_ship_mail_address($order),
		$plan['new']));

	$detail += $notice + array('waiting_lines' => $plan['waiting_lines']);

	require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_proof_ship.php');

	// Goods whose proof is not approved go only with a reason, as "Ship it
	// all the same" on the order screen, and in this call alone.
	pg_order_proof_ship_release((int)$recipient['id'], (string)($params['proof_reason'] ?? ''), (string)$app['owner']['username']);

	$proof_refusal = pg_order_proof_ship_check($id, array($request))['refusal'];

	if ($proof_refusal !== '') {

		api_fail(409, 'proof_not_approved', $proof_refusal);

	}

	api_dry_run_stop('updated', 'shipment', $detail);

	// One shipment of an order at a time: an import reads the address's numbers
	// and writes the list back whole, and would drop the one recorded here
	// between the two. A request that ends lets the lock go.
	if (!pg_order_ship_mark_lock($id)) {

		api_fail(409, 'shipment_in_progress',
			lang('Another shipment of this order is being recorded. Send the request again in a moment.'));

	}

	// Read again under the lock: a call sent twice at once, or an import that
	// ended in between, has changed what this one adds and whether it is news
	// to the customer.
	$recipient = array_merge($recipient, (array)api_row("SELECT ship_date, delivery_date, shipping_method_code
		FROM ship_tos WHERE id = '" . (int)$recipient['id'] . "' LIMIT 1"));

	$plan = api_orders_ship_plan($id, $recipient, $params, $numbers);

	$notice['customer_notice'] = api_orders_ship_notice(
		isset($params['notify']) && $params['notify'],
		pg_order_cancellation_mails_customer($order),
		pg_order_shipped_mail_status(),
		pg_order_ship_mail_address($order),
		$plan['new']);

	$notice['waiting_lines'] = $plan['waiting_lines'];

	// The carrier is written only into an empty slot. The code beside it is the
	// shipping method the customer chose and paid for; a fulfilment system
	// naming the carrier it happened to use must not overwrite that. A carrier
	// the store knows also goes on each number sent
	// (api_orders_ship_recipient()), where the parcel keeps it.
	if (isset($params['carrier'])) {

		$carrier = trim((string)$params['carrier']);

		if (($carrier !== '') && ($recipient['shipping_method_code'] === '')) {

			api_exec("UPDATE ship_tos SET shipping_method_code = '" . escape(mb_substr($carrier, 0, 50)) . "'
				WHERE id = '" . (int)$recipient['id'] . "' LIMIT 1");

		}

	}

	require_once(dirname(__FILE__) . '/../../../update_order.php');

	foreach (api_orders_ship_writes($plan['request'], $plan['new'], isset($params['delivery_date'])) as $request) {

		$outcome = update_order(array('source' => 'api', 'order' => array(
			'id'         => $id,
			'recipients' => array($request)
		)));

		if (!is_array($outcome) || !isset($outcome['status']) || ($outcome['status'] !== 'success')) {

			break;

		}

	}

	pg_order_ship_mark_unlock($id);

	pg_order_proof_ship_release((int)$recipient['id'], '');

	// A version was sent while the lock was waited for.
	if (is_array($outcome) && (($outcome['code'] ?? '') === 'proof_waits')) {

		api_fail(409, 'proof_not_approved', (string)$outcome['message']);

	}

	if (!is_array($outcome) || !isset($outcome['status']) || ($outcome['status'] !== 'success')) {

		api_fail_server();

	}

	log_activity(lang(array(
		'string' => 'A shipment for order ({var:1}) was recorded through the API by the application {var:2} (key {var:3}).',
		'vars'   => array($order['order_number'], $app['name'], $app['api_key'])
	)), $app['owner']['username']);

	// order.shipped is announced from inside update_order(), where the order
	// screen's own save passes as well, so the event means the same thing
	// wherever the shipment was recorded.

	$row = api_row(api_order_select() . " WHERE orders.id = '" . $id . "' LIMIT 1");

	api_ok(api_order_present(api_order_row_shipping($row), null, api_order_shipments($id)) + $carrier_answer + $notice);

}

// Why POST /orders/{id}/shipment refuses an order of this status, or null.
// A cancelled order takes no shipment (update_order() refuses it as well); a
// basket (incomplete) was never placed, so View Order draws no shipping
// fields for it and "Mark Shipped Selected" skips it: recording a shipment
// there would mail its owner that an order they never placed has shipped.
// Pure.
function api_orders_ship_refusal($status) {

	if ($status === 'cancelled') {

		return array('status' => 409, 'code' => 'order_cancelled',
			'message' => lang('This order was cancelled, so a shipment cannot be recorded against it.'));

	}

	if ($status === 'incomplete') {

		return array('status' => 409, 'code' => 'order_incomplete',
			'message' => lang('This order was never placed, so a shipment cannot be recorded against it.'));

	}

	return null;

}

// What POST /orders/{id}/shipment tells the customer: not_requested unless
// notify was true; marketplace for an order a marketplace sold (its buyer is
// told by the marketplace, update_order() holds the shop's mail back);
// nothing_new when the call records nothing the store did not have
// (pg_order_ship_report_new()), so nobody is told a second time; else
// by pg_order_shipped_mail_status(): email (the shipping e-mail goes out),
// flow (a flow took the e-mail over; whether it writes to the customer is the
// flow's) or none (no shipping e-mail is set up, or the order has no address
// to mail ($address, pg_order_ship_mail_address()): nobody is told). Pure.
function api_orders_ship_notice($notify, $mails_customer, $mail_status, $address, $new = true) {

	if (!$notify) {

		return 'not_requested';

	}

	if (!$mails_customer) {

		return 'marketplace';

	}

	if (!$new) {

		return 'nothing_new';

	}

	if ($mail_status === 'ready') {

		return ($address !== '') ? 'email' : 'none';

	}

	return ($mail_status === 'flow') ? 'flow' : 'none';

}

// What POST /orders/{id}/shipment writes as the store stands now: 'request',
// the address's part of the update_order() request with the lines the parcel
// counts as sent (pg_shipping_sent_items_read(), the tracking number file's
// own; a call without tracking_numbers reports no parcel and counts none),
// 'new', whether it records something new (pg_order_ship_report_new()), and
// 'waiting_lines', the lines counted short because the rest is not in the shop.
function api_orders_ship_plan($order_id, $recipient, $params, $numbers) {

	$ship_to_id = (int)$recipient['id'];

	$items = isset($params['tracking_numbers'])
		? pg_shipping_sent_items_read($order_id, $ship_to_id, $numbers)
		: array();

	$request = api_orders_ship_recipient($recipient, $params, $numbers, $items);

	$counted = $items ? (int)db_value("SELECT SUM(shipped_quantity) FROM order_items
		WHERE ship_to_id = '" . $ship_to_id . "' AND order_id = '" . (int)$order_id . "'") : 0;

	$carrier = isset($params['carrier']) ? trim((string)$params['carrier']) : '';

	return array(
		'request' => $request,
		'waiting_lines' => api_orders_ship_waiting_lines($items),
		'new'     => pg_order_ship_report_new(
			isset($request['tracking_numbers']) ? $request['tracking_numbers'] : array(),
			pg_shipping_sent_parcels($ship_to_id),
			array_sum(array_column($items, 'shipped_quantity')) > $counted,
			((string)$request['ship_date'] !== (string)$recipient['ship_date'])
				|| (($carrier !== '') && ((string)$recipient['shipping_method_code'] === '')))
	);

}

// What the answer says of the lines whose rest is not in the shop yet: the
// units counted as sent and those that keep waiting. Pure.
function api_orders_ship_waiting_lines($items) {

	$lines = array();

	foreach ($items as $item) {

		if (!empty($item['waits'])) {

			$lines[] = array(
				'line_id' => (int)$item['id'],
				'sent'    => (int)$item['shipped_quantity'],
				'waiting' => (int)$item['waits']
			);

		}

	}

	return $lines;

}

// The saves update_order() is given for the call. One that records nothing new
// holds the shipping e-mail, text message and review request back. That switch
// holds the delivery e-mail back too, so with notify a delivery date it reports
// is saved on its own, and the customer still hears of the arrival. Pure.
function api_orders_ship_writes($request, $new, $delivery_reported) {

	if ($new || !$request['shipped']) {

		return array($request);

	}

	$request['shipped'] = false;

	if (!$delivery_reported) {

		return array($request);

	}

	$dates = array(
		'id'            => $request['id'],
		'ship_date'     => $request['ship_date'],
		'delivery_date' => $request['delivery_date'],
		'items'         => array()
	);

	unset($request['ship_date'], $request['delivery_date']);

	return array($request, $dates);

}

// The address's part of the update_order() request behind
// POST /orders/{id}/shipment. $recipient is the ship_tos row (id, ship_date,
// delivery_date), $numbers the cleaned list read from tracking_numbers, $items
// the lines the parcel counts as sent.
//
// tracking_numbers is passed only when the caller sent the field.
// update_order() reads the key as "this is the address's whole list" and
// removes every row not in it, so an empty list built for a call that only
// reports a delivery date would remove the numbers the address has: the order
// would stop counting as shipped (customer cancellation, the unpaid-transfer
// job) and the delivery record kept on those rows would go with them, so the
// next date correction announced order.delivered again. An empty list sent on
// purpose still removes them, as documented.
function api_orders_ship_recipient($recipient, $params, $numbers, $items = array()) {

	// Both dates travel on every call. update_order() writes the pair whenever
	// either one is sent, so sending one alone would blank the other.
	//
	// Read back in the store's own timezone, not UTC. These two columns are
	// calendar days rather than instants, and the value arrives here as a unix
	// timestamp that was parsed in the store's timezone: "2026-01-25" from a
	// shop at UTC+3 is midnight local, which gmdate() would write back as the
	// 24th. A shipment dated the day before the one the caller sent is the kind
	// of thing nobody notices until a courier is asked about the wrong day.
	$ship_date = $recipient['ship_date'];

	$delivery_date = $recipient['delivery_date'];

	if (isset($params['ship_date'])) {

		$ship_date = date('Y-m-d', (int)$params['ship_date']);

	}

	if (isset($params['delivery_date'])) {

		$delivery_date = date('Y-m-d', (int)$params['delivery_date']);

	}

	$request = array(
		'id'            => (int)$recipient['id'],
		// Whether the customer is told. Set either way rather than left out:
		// update_order() reads a missing key as "work it out", and what it
		// works out is that a new number means mail.
		'shipped'       => (isset($params['notify']) && $params['notify']),
		'ship_date'     => $ship_date,
		'delivery_date' => $delivery_date,
		'items'         => $items
	);

	if (isset($params['tracking_numbers'])) {

		$request['tracking_numbers'] = pg_shipment_numbers_with_carrier($numbers,
			isset($params['carrier']) ? (string)$params['carrier'] : '');

	}

	return $request;

}

// The legal documents kept with an order: the pre-information form and the
// distance sales contract the customer accepted at checkout and the KVKK
// notice with its explicit consent, each as the HTML the customer saw. The copy is the row's
// own: a template edited afterwards changes nothing here, which is the point
// of keeping it - what an integration archives is what was agreed to.
//
// accepted_at is null on a copy that was stored without acceptance (a checkout
// that did not show the box); accepted says the same thing as a boolean so a
// client need not compare timestamps to null. source is 'panel' where staff
// accepted while they acted as the customer, and empty for the buyer.
function api_order_document_present($row, $types = null) {

	if ($types === null) {

		$types = pg_legal_document_labels();

	}

	$accepted = (int)$row['accepted_at'];

	return array(
		'id'               => (int)$row['id'],
		'type'             => $row['type'],
		'label'            => isset($types[$row['type']]) ? $types[$row['type']] : null,
		'accepted'         => ($accepted > 0),
		'accepted_at'      => api_time($accepted),
		'accepted_at_unix' => ($accepted > 0) ? $accepted : null,
		'ip'               => (string)$row['ip'],
		'user_agent'       => (string)$row['user_agent'],
		'source'           => (string)($row['source'] ?? ''),
		'created_at'       => api_time($row['created_at']),
		'created_at_unix'  => (int)$row['created_at'],
		'html'             => (string)$row['html']
	);

}

// GET /orders/{id}/documents
//
// One page, never more than one row per document type, so there is no cursor.
// An installation upgraded before the legal documents step, or one that never
// switched them on, answers an empty list rather than an error: the order
// exists, it simply has no documents. The switch being off today does not hide
// what was kept while it was on.
function api_orders_documents($params) {

	$id = (int)$params['id'];

	$order = api_row("SELECT id FROM orders WHERE id = '" . $id . "' LIMIT 1");

	if ($order === null) {

		api_fail_not_found(lang('Order'));

	}

	$out = array();

	if (pg_schema_has('order_documents')) {

		$types = pg_legal_document_labels();

		foreach (api_rows("SELECT id, type, html, accepted_at, ip, user_agent, " . (pg_schema_has('order_documents', 'source') ? 'source, ' : '') . "created_at
			FROM order_documents
			WHERE order_id = '" . $id . "'
			ORDER BY id ASC") as $row) {

			$out[] = api_order_document_present($row, $types);

		}

	}

	api_ok_list($out, max(1, count($out)), null);

}

// What api_order_document_present() returns, declared for the OpenAPI document.
function api_order_document_schema() {

	return array(
		'id'               => 'integer',
		'type'             => 'string',
		'label'            => 'string?',
		'accepted'         => 'boolean',
		'accepted_at'      => 'datetime?',
		'accepted_at_unix' => 'integer?',
		'ip'               => 'string',
		'user_agent'       => 'string',
		'source'           => 'string',
		'created_at'       => 'datetime?',
		'created_at_unix'  => 'integer',
		'html'             => 'string'
	);

}

// The stock changes of a call as the answer and a rehearsal list them.
// quantity is signed; location_id is null on a site without stock locations.
function api_return_stock_moves_present($changes) {

	$moves = array();

	foreach ((array)$changes as $change) {

		if ((int)$change['delta'] === 0) {

			continue;

		}

		$moves[] = array(
			'order_item_id' => (int)$change['item_id'],
			'product_id'    => (int)$change['product_id'],
			'location_id'   => ((int)$change['location_id'] > 0) ? (int)$change['location_id'] : null,
			'quantity'      => (int)$change['delta'],
			'fit'           => (bool)$change['fit']
		);

	}

	return $moves;

}

// A customer return (includes/fn/returns.php): one request to send back goods
// of one delivery of the order, as pg_return_load() and pg_returns_of_order()
// read it. The lines are the order's own line ids and how many of each go
// back; their names are in GET /orders/{id}.
//
// Each status reached keeps its own time, null until it is reached. decided_at
// is the approval's or the rejection's. carrier is null until staff named the
// carrier the goods go back with (a key such as yurtici when the site knows
// it, otherwise the text given). reason_label is null for a code this version
// has no name for. refund is api_order_return_refund_present()'s, withdrawal
// api_order_return_withdrawal_present()'s, from $windows: the deliveries'
// return windows, prepared once per request by api_order_return_windows().
// refund_deadline and payment_recorded are read from $payments, prepared by
// api_order_return_payments(): both null while no refund falls due, as is
// refund_may_wait: the money of a withdrawal, whose goods are not on their way.
function api_order_return_present($row, $reasons = null, $windows = array(), $payments = array()) {

	if ($reasons === null) {

		$reasons = pg_return_reasons();

	}

	if (!isset($row['part_rows'])) {

		$row = api_order_returns_with_parts(array($row))[0];

	}

	$items = array();

	foreach ((array)(isset($row['items']) ? $row['items'] : array()) as $item) {

		$items[] = array(
			'order_item_id'   => (int)$item['order_item_id'],
			'quantity'        => (int)$item['quantity'],
			// A set's products: their units in the returned sets, those the
			// buyer kept and those fit for sale (null: no stock is kept of
			// it). Empty for another line, and while nobody has said.
			'parts'           => isset($row['part_rows'][(int)$item['order_item_id']]) ? array_values($row['part_rows'][(int)$item['order_item_id']]) : array(),
			// How many of them were found fit for sale, null while nobody has
			// said, and the stock location that took them.
			'fit_quantity'    => isset($item['fit_quantity']) ? (int)$item['fit_quantity'] : null,
			'fit_location_id' => !empty($item['fit_location_id']) ? (int)$item['fit_location_id'] : null,
			// How many of them had never left the shop, as the return said or
			// its refund counted; null while nobody knows.
			'unsent_quantity' => !empty($item['never_left']) ? (int)$item['quantity'] : (isset($item['unsent_quantity']) ? (int)$item['unsent_quantity'] : null),
			// Which pieces of the line, null while it was not said.
			'pieces'          => !empty($item['pieces']) ? $item['pieces'] : null,
			// The variant the customer wants instead, null for money back.
			'exchange_product_id' => !empty($item['exchange_product_id']) ? (int)$item['exchange_product_id'] : null
		);

	}

	$reason = (string)$row['reason'];

	$payment = isset($payments[(int)$row['order_id']]) ? $payments[(int)$row['order_id']] : null;

	// The exchange order, for a caller that may read orders.
	$made = null;

	if (((int)($row['exchange_order_id'] ?? 0) > 0) && api_has_scope(api_current_scopes(), 'orders:read')) {

		require_once(PG_FUNCTIONS_DIR . '/includes/fn/return_exchange_order.php');

		$made = pg_return_exchange_order($row);

	}

	$refund_due = ($payment !== null) ? pg_return_refund_due($row, $payment['status'], $payment['money']) : '';

	return array(
		'id'              => (int)$row['id'],
		'order_id'        => (int)$row['order_id'],
		'order_number'    => api_record_number($row['order_number'] ?? ''),
		'ship_to_id'      => (int)$row['ship_to_id'],
		'status'          => (string)$row['status'],
		'status_label'    => pg_return_status_label((string)$row['status']),
		'reason'          => $reason,
		'reason_label'    => isset($reasons[$reason]) ? $reasons[$reason] : null,
		// The shop does not want them back: refunded, or to be, without them.
		'without_goods'   => pg_return_without_goods($row),
		'customer_note'   => (string)$row['customer_note'],
		'decision_note'   => (string)$row['decision_note'],
		'source'          => (string)$row['source'],
		'carrier'         => ((string)$row['carrier'] !== '') ? (string)$row['carrier'] : null,
		'carrier_code'    => (string)$row['carrier_code'],
		'tracking_number' => (string)$row['tracking_number'],
		'items'           => $items,
		// What this call moved in the stock (POST /returns/{id}), empty on a read.
		'stock_moves'     => api_return_stock_moves_present(isset($row['stock_moves']) ? $row['stock_moves'] : array()),
		// The units its refund put back in stock because they had never left the
		// shop, 0 on a read.
		'stock_put_back'  => isset($row['stock_put_back']) ? (int)$row['stock_put_back'] : 0,
		'requested_at'    => api_time($row['requested_at']),
		'decided_at'      => api_time($row['decided_at']),
		'shipped_at'      => api_time($row['shipped_at']),
		'received_at'     => api_time($row['received_at']),
		'refunded_at'     => api_time($row['refunded_at']),
		'closed_at'       => api_time($row['closed_at']),
		// The last change (order_returns.updated_at), which GET
		// /returns?modified_since= walks; null before the step adds it.
		'modified_at'     => api_time(isset($row['updated_at']) ? $row['updated_at'] : 0),
		'refund'          => api_order_return_refund_present($row),
		'withdrawal'      => api_order_return_withdrawal_present($row, $windows),
		// Who pays for sending the goods back, as the customer is told it:
		// shop, customer, or null while nothing is told.
		'return_shipping_paid_by' => api_order_return_shipping_present($row, $windows),
		// The last day of the refund, and whether a payment of the order is
		// recorded, in full or in part, to give back by then.
		'refund_deadline'  => ($refund_due !== '') ? $refund_due : null,
		'payment_recorded' => ($refund_due !== '') ? ($payment['payment'] !== 'none') : null,
		'refund_may_wait'  => ($refund_due !== '') ? pg_return_refund_waits($row) : null,
		// What the return's screen suggests giving back, where one return was
		// asked for and it can be refunded (api_return_with_suggestion()).
		'refund_suggested' => isset($row['refund_suggested']) ? (int)$row['refund_suggested'] : null,
		// What was paid back by hand beside the order's refunds, for who is
		// about to refund it through the payment service.
		'paid_back_by_hand' => isset($row['paid_back_by_hand']) ? (int)$row['paid_back_by_hand'] : null,
		// The order the return was exchanged for, null for none and for one
		// cancelled since.
		'exchange_order_id'     => ($made !== null) ? (int)$made['id'] : null,
		'exchange_order_number' => ($made !== null) ? $made['order_number'] : null
	);

}

// These returns with the parts of their sets beside them (part_rows: order
// line id => product id => row) and what their exchange orders say, each read
// once for all of them (pg_return_stock_part_rows(),
// pg_return_rows_exchanged()).
function api_order_returns_with_parts($rows) {

	$rows = pg_return_rows_exchanged($rows);

	require_once(PG_FUNCTIONS_DIR . '/includes/fn/returns_stock.php');

	$parts = pg_return_stock_part_rows(array_column($rows, 'id'));

	foreach ($rows as $index => $row) {

		$rows[$index]['part_rows'] = isset($parts[(int)$row['id']]) ? $parts[(int)$row['id']] : array();

	}

	return $rows;

}

// What the refund dates of these returns need to know of their orders, read
// once for all of them (pg_return_payments_of_returns()).
function api_order_return_payments($rows) {

	require_once(PG_FUNCTIONS_DIR . '/includes/fn/return_payment.php');

	return pg_return_payments_of_returns($rows);

}

// Whether a return came in time, as the panel's side column shows it
// (pg_return_timing()): the day its delivery was delivered, or is taken to
// have been (delivered_estimated: worked out from the ship date or the
// expected delivery date), the last day of the return period, and whether
// the request was made by then. Read from the delivery as it is known today,
// so a delivery date learned later moves the deadline and can change the
// answer. A return opened from a statement of withdrawal came in time when the
// statement did, whatever an estimated delivery says. null when no date is
// known for the delivery, when the delivery is gone, or when $windows was not
// prepared for it.
function api_order_return_withdrawal_present($row, $windows) {

	$ship_to_id = (int)$row['ship_to_id'];

	$window = (is_array($windows) && isset($windows[$ship_to_id])) ? $windows[$ship_to_id] : null;

	$requested_day = ((int)$row['requested_at'] > 0) ? date('Y-m-d', (int)$row['requested_at']) : '';

	$timing = pg_return_timing($window, $requested_day, $windows['statements'][(int)($row['withdrawal_id'] ?? 0)] ?? null);

	if ($timing === null) {

		return null;

	}

	return array(
		'delivered_on'        => $timing['delivered'],
		'delivered_estimated' => $timing['estimated'],
		'deadline'            => $timing['deadline'],
		'requested_in_time'   => $timing['in_time']
	);

}

// Who pays for sending a return's goods back (pg_return_shipping_of()): shop,
// customer, or null while the shop has not saved its return settings, on a
// counter sale, and when no day is known for the delivery and it depends on it.
function api_order_return_shipping_present($row, $windows) {

	$ship_to_id = (int)$row['ship_to_id'];

	$window = (is_array($windows) && isset($windows[$ship_to_id])) ? $windows[$ship_to_id] : null;

	$payer = pg_return_shipping_of($row, $window)['payer'];

	return ($payer !== '') ? $payer : null;

}

// The return window of each delivery the returns name, read once per
// delivery (pg_return_delivery_state() as of today), so a page of an order's
// returns asks for each delivery once. ship_to_id => pg_return_window(), or
// null when the delivery has no date or is gone; under 'statements', where a
// return was opened from one, statement id => pg_return_statement_timing().
function api_order_return_windows($rows) {

	$windows = array();

	foreach ((array)$rows as $row) {

		$ship_to_id = (int)$row['ship_to_id'];

		$statement_id = (int)($row['withdrawal_id'] ?? 0);

		if (($statement_id > 0) && !array_key_exists($statement_id, $windows['statements'] ?? array())) {

			$windows['statements'][$statement_id] = pg_return_statement_timing($row);

		}

		if (array_key_exists($ship_to_id, $windows)) {

			continue;

		}

		$state = pg_return_delivery_state((int)$row['order_id'], $ship_to_id);

		$windows[$ship_to_id] = is_array($state) ? $state['window'] : null;

	}

	return $windows;

}

// The refund a return keeps (order_returns.refund_*, 11.0.34): the amount,
// method and unclear the order.return.refunded event carries (as amount,
// refund_method and unclear), and the reference, which the event does not
// carry. null until the return was refunded, and on a site whose upgrade
// has not added the columns yet; a return closed after its refund keeps
// it. amount is in minor units (0 is a refund recorded as 0). method is
// driver (through the payment service), credit (given as store credit; the
// reference is the card id) or manual (made another way and
// recorded). Both are null for a return refunded before the columns whose
// refund could not be found again. reference is the service's refund id or
// the typed reference, null when none. unclear: the service gave no clear
// answer, so the refund is booked but unconfirmed; it is also true while
// the service is being asked.
function api_order_return_refund_present($row) {

	if (((int)$row['refunded_at'] <= 0) || !array_key_exists('refund_method', $row)) {

		return null;

	}

	$method = (string)$row['refund_method'];

	$known = in_array($method, array('driver', 'manual', 'credit'), true);

	$reference = isset($row['refund_reference']) ? (string)$row['refund_reference'] : '';

	return array(
		'amount'    => $known ? (int)(isset($row['refund_amount']) ? $row['refund_amount'] : 0) : null,
		'method'    => $known ? $method : null,
		'reference' => ($reference !== '') ? $reference : null,
		'unclear'   => ((int)(isset($row['refund_unclear']) ? $row['refund_unclear'] : 0) === 1)
	);

}

// GET /orders/{id}/returns
//
// One page, newest first: an order has a handful of returns at most, so there
// is no cursor. A site not yet updated to the version that keeps returns
// answers an empty list, as an order without returns does
// (pg_returns_of_order() reads nothing before the tables are there).
function api_orders_returns($params) {

	$id = (int)$params['id'];

	$order = api_row("SELECT id FROM orders WHERE id = '" . $id . "' LIMIT 1");

	if ($order === null) {

		api_fail_not_found(lang('Order'));

	}

	$reasons = pg_return_reasons();

	$rows = api_rows_numbered(pg_returns_of_order($id));

	// Before the payments, which ask each row whether its refund still falls due.
	$rows = pg_return_rows_exchanged($rows);

	$windows = api_order_return_windows($rows);

	$payments = api_order_return_payments($rows);

	$rows = api_order_returns_with_parts($rows);

	$out = array();

	foreach ($rows as $row) {

		$out[] = api_order_return_present($row, $reasons, $windows, $payments);

	}

	api_ok_list($out, max(1, count($out)), null);

}

// The lines POST /orders/{id}/returns names, as pg_return_create() takes them:
// order item id => quantity. Only the shape is judged here - an object with a
// whole order_item_id of 1 or more and a single quantity, each line once; the
// quantity itself, and whether the line is the delivery's, are the return
// model's to judge (pg_return_check_lines()), so the API and My Account meet
// one set of refusals. An empty list is the model's too.
//
// pieces, when given, is a list of the line's unit numbers; which of them may
// come back is the model's too (pg_return_pieces_check()).
//
// exchange_product_id, when given, is the variant wanted instead; whether it
// may be asked for is the model's (pg_return_exchange_check()).
//
// parts, when given, names the parts of a set returned before that the buyer
// kept and returns now, each a product_id and a quantity; the line's own
// quantity is 0 then, or left out. What may come back is the model's
// (pg_return_later_check()).
//
// Returns ok, error, quantities, pieces (order item id => numbers), exchange
// (order item id => product id) and parts (order item id => product id =>
// quantity).
function api_order_returns_lines($items) {

	$refuse = function ($error) {

		return array('ok' => false, 'error' => $error, 'quantities' => array(), 'pieces' => array(), 'exchange' => array(), 'parts' => array());

	};

	$quantities = array();

	$pieces = array();

	$exchange = array();

	$parts = array();

	foreach ((array)$items as $item) {

		if (is_array($item) && !empty($item['parts'])) {

			$item += array('quantity' => 0);

		}

		if (!is_array($item) || !isset($item['order_item_id']) || !array_key_exists('quantity', $item)
			|| !is_scalar($item['order_item_id']) || !(is_scalar($item['quantity']) || ($item['quantity'] === null))) {

			return $refuse(lang('Each item is an object of order_item_id and quantity.'));

		}

		$line = $item['order_item_id'];

		if (!(is_int($line) || (is_string($line) && ctype_digit($line))) || ((int)$line < 1)) {

			return $refuse(lang('order_item_id is the id of one of the order\'s lines.'));

		}

		// array_key_exists(): a quantity left null is stored as null, and the
		// line is named all the same.
		if (array_key_exists((int)$line, $quantities)) {

			return $refuse(lang('Name each order line once.'));

		}

		$quantities[(int)$line] = $item['quantity'];

		if (isset($item['pieces'])) {

			$pieces[(int)$line] = pg_return_pieces_list($item['pieces']);

			if (!is_array($item['pieces']) || (count($pieces[(int)$line]) !== count($item['pieces']))) {

				return $refuse(lang('pieces is a list of different whole numbers of 1 or more.'));

			}

		}

		if (isset($item['exchange_product_id'])) {

			$wish = $item['exchange_product_id'];

			if (!(is_int($wish) || (is_string($wish) && ctype_digit($wish))) || ((int)$wish < 1)) {

				return $refuse(lang('exchange_product_id is the id of the product wanted instead, or null for money back.'));

			}

			$exchange[(int)$line] = (int)$wish;

		}

		foreach (is_array($item['parts'] ?? null) ? $item['parts'] : (isset($item['parts']) ? array(null) : array()) as $part) {

			$product = is_array($part) ? ($part['product_id'] ?? null) : null;

			if (!(is_int($product) || (is_string($product) && ctype_digit($product))) || ((int)$product < 1)
				|| isset($parts[(int)$line][(int)$product]) || !is_scalar($part['quantity'] ?? null)) {

				return $refuse(lang('Each entry of parts names a product_id of the set, each once, with the quantity that comes back.'));

			}

			$parts[(int)$line][(int)$product] = $part['quantity'];

		}

	}

	return array('ok' => true, 'error' => '', 'quantities' => $quantities, 'pieces' => $pieces, 'exchange' => $exchange, 'parts' => $parts);

}

// The kept parts a rehearsed request would return, as lines of its answer.
function api_order_returns_parts($parts) {

	$items = array();

	foreach ($parts as $item_id => $of_line) {

		$item = array('order_item_id' => (int)$item_id, 'quantity' => 0, 'parts' => array());

		foreach ($of_line as $product_id => $units) {

			$item['parts'][] = array('product_id' => (int)$product_id, 'quantity' => (int)$units);

		}

		$items[] = $item;

	}

	return $items;

}

// The lines a rehearsal says a return would be made of, each once: a line of
// which only kept parts come back is in the checked lines too, with 0. Pure.
function api_order_returns_asked($checked) {

	$items = array();

	foreach (array_diff_key($checked['lines'], $checked['parts']) as $item_id => $quantity) {

		$items[] = array('order_item_id' => (int)$item_id, 'quantity' => (int)$quantity, 'pieces' => !empty($checked['pieces'][$item_id]) ? $checked['pieces'][$item_id] : null, 'exchange_product_id' => !empty($checked['exchange'][$item_id]) ? (int)$checked['exchange'][$item_id] : null, 'parts' => array());

	}

	return array_merge($items, api_order_returns_parts($checked['parts']));

}

// Answers a refusal of pg_return_create_check() or pg_return_create(), by its
// code and field rather than by its sentence. $ship_to says how the delivery
// was chosen: sent (the caller named it), one (the order's only one), several
// or none (none was named and the order's goods went to several addresses, or
// to none). Never returns.
function api_orders_returns_refuse($result, $ship_to) {

	$code = (string)$result['code'];

	if ($code === 'not_installed') {

		api_fail(503, 'service_unavailable', $result['error']);

	}

	if ($code === 'order_missing') {

		api_fail_not_found(lang('Order'));

	}

	if ($code === 'order_not_returnable') {

		api_fail(409, 'order_not_returnable', $result['error']);

	}

	if ($code === 'busy') {

		api_fail(409, 'return_in_progress', $result['error']);

	}

	// Lines without a delivery of an order whose payment is not recorded.
	if ($code === 'order_unpaid') {

		api_fail(409, 'order_unpaid', $result['error']);

	}

	// The customer's timing rules, checked only with customer_rules.
	if ($code === 'not_sent') {

		api_fail(409, 'not_sent', $result['error']);

	}

	if ($code === 'delivery_date_unknown') {

		api_fail(409, 'delivery_date_unknown', $result['error']);

	}

	if ($code === 'window_closed') {

		api_fail(409, 'return_period_ended', $result['error']);

	}

	// No delivery was named and none could be taken for granted.
	if (($code === 'delivery_not_in_order') && ($ship_to === 'several')) {

		api_fail_validation(lang('This order\'s goods went to more than one address: say which delivery the return is for.'), 'ship_to_id');

	}

	if (($code === 'delivery_not_in_order') && ($ship_to === 'none')) {

		api_fail(409, 'no_shipping_address', lang('None of this order\'s goods went to an address, so there is nothing to send back.'));

	}

	api_fail_validation($result['error'], ($result['field'] !== '') ? $result['field'] : null);

}

// POST /orders/{id}/returns
//
// Recorded the way My Account records a customer's request
// (pg_return_create()), with source api and the application's owner as the
// person who asked. By default a request recorded for the shop skips the
// customer's timing rules, as a staff member's does: the return period,
// that the goods have left, that a delivery date is known. Staff decide on
// the panel, which shows whether the request came in time (and so does the
// answer's withdrawal); a delivery not yet sent is normally cancelled
// instead. An app acting for the customer sends customer_rules and is held
// to them, refused with 409 not_sent, delivery_date_unknown or
// return_period_ended. The checks are the model's, run once before the
// rehearsal stops (pg_return_create_check()) and again by pg_return_create()
// itself, which checks the lines once more under the order's lock.
//
// A new request rings the staff's bell and writes an activity line, as one
// from My Account does. Unlike My Account it also writes an audit line (the
// API's writes are audited), and it mails the customer only when notify is
// true (never for a return received at once, which asks nothing of staff but
// the refund), because a request a shop records for its customer may have been
// agreed with them already; My Account always mails. The webhook comes from
// pg_return_create().
// The same request sent again within PG_RETURN_REPEAT_SECONDS (a retry after
// a timeout) answers 200 with the return it repeats and does nothing else.
function api_orders_returns_create($params) {

	require_once(PG_FUNCTIONS_DIR . '/includes/fn/return_tickets.php');

	$id = (int)$params['id'];

	$order = api_row("SELECT id, order_number FROM orders WHERE id = '" . $id . "' LIMIT 1");

	if ($order === null) {

		api_fail_not_found(lang('Order'));

	}

	$app = api_current_app();

	$lines = api_order_returns_lines($params['items']);

	if (!$lines['ok']) {

		api_fail_validation($lines['error'], 'items');

	}

	// Which delivery. One is the normal case and naming it would be ceremony;
	// several is exactly the case where guessing sends back the wrong parcel,
	// so there the caller has to say. The deliveries are the ones goods can be
	// returned from, as the return model reads them: lines sent to an address
	// and not kept aside in the cart. Lines that went to no address (event
	// tickets, a counter sale's goods) are named without one, as staff record
	// them: such a return is received at once.
	$no_delivery = !isset($params['ship_to_id']) && empty($params['customer_rules']) && pg_return_all_undelivered($id, array_keys($lines['quantities']));

	if ($no_delivery) {

		$ship_to_id = 0;

		$ship_to = 'without';

	} elseif (isset($params['ship_to_id'])) {

		$ship_to_id = (int)$params['ship_to_id'];

		$ship_to = 'sent';

	} else {

		$deliveries = api_rows("SELECT DISTINCT ship_to_id FROM order_items
			WHERE (order_id = '" . $id . "') AND (ship_to_id > 0) AND (saved_for_later = 0)
			ORDER BY ship_to_id ASC");

		$ship_to_id = (count($deliveries) === 1) ? (int)$deliveries[0]['ship_to_id'] : 0;

		$ship_to = (count($deliveries) === 1) ? 'one' : (empty($deliveries) ? 'none' : 'several');

	}

	$note = isset($params['note']) ? $params['note'] : '';

	// customer_rules holds the request to the customer's timing rules, for an
	// app acting for the customer; the source stays api, so the repeat is
	// still looked for among this app owner's requests.
	$options = array(
		'source'         => 'api',
		'user_id'        => (int)$app['owner']['id'],
		'pieces'         => $lines['pieces'],
		'exchange'       => $lines['exchange'],
		'parts'          => $lines['parts'],
		'customer_rules' => (isset($params['customer_rules']) && $params['customer_rules']),
		'no_delivery'    => $no_delivery,
		'never_left'     => !empty($params['never_left'])
	);

	$checked = pg_return_create_check($id, $ship_to_id, $lines['quantities'], $params['reason'], $note, $options);

	if (!$checked['ok']) {

		api_orders_returns_refuse($checked, $ship_to);

	}

	// The same request again: nothing is written, so a rehearsal gets the same
	// answer as the call.
	if ($checked['repeat'] > 0) {

		$repeated = pg_return_load($checked['repeat']);

		if ($repeated !== null) {

			$repeated['order_number'] = $order['order_number'];

			api_ok(api_order_return_present($repeated, null, api_order_return_windows(array($repeated)), api_order_return_payments(array($repeated))));

		}

	}

	$detail = array(
		'order_id'   => $id,
		'ship_to_id' => $ship_to_id,
		'reason'     => $checked['reason']
	);

	$detail['items'] = api_order_returns_asked($checked);

	if ($options['never_left']) {

		$detail['never_left'] = true;

	}

	api_dry_run_stop('created', 'order_return', $detail);

	$created = pg_return_create($id, $ship_to_id, $lines['quantities'], $params['reason'], $note, $options);

	if (!$created['ok']) {

		api_orders_returns_refuse($created, $ship_to);

	}

	$row = pg_return_load($created['id']);

	if ($row === null) {

		api_fail_server();

	}

	$row['order_number'] = $order['order_number'];

	if ($created['repeat']) {

		api_ok(api_order_return_present($row, null, api_order_return_windows(array($row)), api_order_return_payments(array($row))));

	}

	// The request stands whatever happens to the bell, the log or the mail.
	pg_return_notify_staff($created['id'], 'requested');

	log_activity(lang(array(
		'string' => 'Return request {var:1} was recorded for order {var:2} through the API by the application {var:3} (key {var:4}).',
		'vars'   => array($created['id'], $order['order_number'], $app['name'], $app['api_key'])
	)), $app['owner']['username']);

	pg_audit('create', 'order_return', (int)$created['id'], array(), pg_return_audit_create_fields($row),
		lang(array('string' => 'Return {var:1} of order {var:2}', 'vars' => array((int)$created['id'], $order['order_number']))));

	if (isset($params['notify']) && $params['notify'] && !$checked['counter']) {

		pg_return_send_request_mail($created['id']);

	}

	api_ok(api_order_return_present($row, null, api_order_return_windows(array($row)), api_order_return_payments(array($row))), 201);

}

// What api_order_return_present() returns, declared for the OpenAPI document.
function api_order_return_schema() {

	return array(
		'id'              => 'integer',
		'order_id'        => 'integer',
		'order_number'    => 'string?',
		'ship_to_id'      => 'integer',
		'status'          => 'string',
		'status_label'    => 'string',
		'reason'          => 'string',
		'reason_label'    => 'string?',
		'without_goods'   => 'boolean',
		'customer_note'   => 'string',
		'decision_note'   => 'string',
		'source'          => 'string',
		'carrier'         => 'string?',
		'carrier_code'    => 'string',
		'tracking_number' => 'string',
		'items'           => array(array(
			'order_item_id'   => 'integer',
			'quantity'        => 'integer',
			'parts'           => array(array('product_id' => 'integer', 'quantity' => 'integer', 'kept_quantity' => 'integer', 'kept_amount' => 'integer', 'fit_quantity' => 'integer?')),
			'fit_quantity'    => 'integer?',
			'fit_location_id' => 'integer?',
			'unsent_quantity' => 'integer?',
			'pieces'          => 'integer[]?',
			'exchange_product_id' => 'integer?'
		)),
		'stock_moves'     => array(array(
			'order_item_id' => 'integer',
			'product_id'    => 'integer',
			'location_id'   => 'integer?',
			'quantity'      => 'integer',
			'fit'           => 'boolean'
		)),
		'stock_put_back'  => 'integer',
		'requested_at'    => 'datetime',
		'decided_at'      => 'datetime?',
		'shipped_at'      => 'datetime?',
		'received_at'     => 'datetime?',
		'refunded_at'     => 'datetime?',
		'closed_at'       => 'datetime?',
		'modified_at'     => 'datetime?',
		'refund'          => 'OrderReturnRefund?',
		'withdrawal'      => 'OrderReturnWithdrawal?',
		'return_shipping_paid_by' => 'string?',
		'refund_deadline' => 'date?',
		'payment_recorded' => 'boolean?',
		'refund_may_wait'  => 'boolean?',
		'refund_suggested' => 'integer?',
		'paid_back_by_hand' => 'integer?',
		'exchange_order_id' => 'integer?',
		'exchange_order_number' => 'string?'
	);

}

// What api_order_return_withdrawal_present() returns, declared for the
// OpenAPI document.
function api_order_return_withdrawal_schema() {

	return array(
		'delivered_on'        => 'string',
		'delivered_estimated' => 'boolean',
		'deadline'            => 'string',
		'requested_in_time'   => 'boolean'
	);

}

// What api_order_return_refund_present() returns, declared for the OpenAPI
// document.
function api_order_return_refund_schema() {

	return array(
		'amount'    => 'integer?',
		'method'    => 'string?',
		'reference' => 'string?',
		'unclear'   => 'boolean'
	);

}

// The answer of POST /orders/{id}/shipment: the order, and the carrier the
// call sent as pg_shipment_api_carrier() reads it, what the customer hears
// and the lines counted short.
function api_order_shipment_schema() {

	return api_order_schema() + array(
		'carrier'      => 'string?',
		'carrier_name' => 'string?',
		'warning'      => 'string?',
		'customer_notice' => 'string',
		'waiting_lines'   => array(array('line_id' => 'integer', 'sent' => 'integer', 'waiting' => 'integer'))
	);

}

// What api_order_present() returns, declared for the OpenAPI document. items
// and shipments are carried by the single-order endpoint only, as is
// parasut_invoice_total by GET /orders/{id}, and
// marketplace_notes by it only on a marketplace order; booking by it;
// stock_put_back_notes by it and by the answer of a change.
function api_order_schema() {

	return array(
		'id'             => 'integer',
		'order_number'   => 'string?',
		'status'         => 'string',
		'shipping_state' => 'string?',
		'placed_at'      => 'datetime?',
		'placed_at_unix' => 'integer',
		'modified_at'      => 'datetime?',
		'modified_at_unix' => 'integer',
		'customer' => array(
			'contact_id' => 'integer?',
			'member_id'  => 'string?',
			'first_name' => 'string?',
			'last_name'  => 'string?',
			'email'      => 'string?',
			'company'    => 'string?',
			'phone'      => 'string?'
		),
		'billing_address' => array(
			'line_1'  => 'string?',
			'line_2'  => 'string?',
			'city'    => 'string?',
			'state'   => 'string?',
			'zip'     => 'string?',
			'country' => 'string?'
		),
		// GET /orders only, and only where ?fields= names it.
		'delivery_addresses' => array(array(
			'id'       => 'integer',
			'line_1'   => 'string',
			'line_2'   => 'string',
			'district' => 'string',
			'city'     => 'string',
			'state'    => 'string',
			'zip'      => 'string',
			'country'  => 'string'
		)),
		'currency' => 'string',
		'prices_include_tax' => 'boolean?',
		'parasut_invoice_total' => 'integer?',
		'totals' => array(
			'subtotal'  => 'integer',
			'discount'  => 'integer',
			'tax'       => 'integer',
			'shipping'  => 'integer',
			'surcharge' => 'integer',
			'gift_card_discount'  => 'integer',
			'installment_charges' => 'integer',
			'total'     => 'integer'
		),
		'tax_lines' => array(api_order_tax_line_schema()),
		'payment' => array(
			'method'         => 'string',
			'transaction_id' => 'string?',
			'paid_with'      => 'string',
			'provider'       => 'string',
			'paid_at'          => 'datetime?',
			'awaiting_payment' => 'boolean?',
			'to_record'        => 'boolean?'
		),
		'offer_code' => 'string',
		'key_code'   => 'string?',
		'payment_installment' => 'integer',
		'type'                => 'string?',
		'cancelled_at'        => 'datetime?',
		'cancellation_reason' => 'string?',
		'refund_status'       => 'string?',
		'refunded_amount'     => 'integer?',
		'return_paid'         => 'integer?',
		'follows_kind'        => 'string?',
		'follows_order_id'    => 'integer?',
		'follows_order_number' => 'string?',
		'followed_by'         => array(array(
			'order_id'     => 'integer',
			'order_number' => 'string?',
			'follows_kind' => 'string',
			'status'       => 'string'
		)),
		'tax_exempt'          => 'boolean?',
		'certificate_on_file' => 'boolean?',
		'reverse_charge'      => 'boolean?',
		'vat_id'              => 'string?',
		'vat_checked_at'      => 'datetime?',
		'vat_request_id'      => 'string?',
		'tax_number'          => 'string',
		'tax_office'          => 'string',
		'notes'               => 'string?',
		'staff_note'          => 'string?',
		'items' => array(array(
			'id'             => 'integer',
			'product_id'     => 'integer?',
			'name'           => 'string',
			'product_title'  => 'string',
			'catalogue_name' => 'string?',
			'ship_to_id'     => 'integer?',
			'made_submissions' => array(array(
				'id'      => 'integer',
				'form_id' => 'integer'
			)),
			'quantity'       => 'integer',
			'price'          => 'integer',
			'tax'            => 'integer',
			'tax_lines'      => array(api_order_tax_line_schema()),
			'shipping'       => 'integer',
			'access_from'    => 'date?',
			'answers'        => array(api_order_answer_schema()),
			'answer_fields'  => array(api_order_answer_field_schema()),
			'answer_units'   => array(api_order_answer_unit_schema()),
			'components'     => array(array(
				'product_id'  => 'integer',
				'name'        => 'string?',
				'description' => 'string?',
				'product_title' => 'string',
				'quantity'    => 'integer'
			)),
			'proof'          => 'OrderProofState?'
		)),
		'shipments' => array(array(
			'id'   => 'integer',
			'name' => 'string',
			'recipient' => array(
				'salutation' => 'string',
				'first_name' => 'string',
				'last_name'  => 'string',
				'company'    => 'string',
				'phone'      => 'string'
			),
			'address' => array(
				'line_1'   => 'string',
				'line_2'   => 'string',
				'district' => 'string',
				'city'     => 'string',
				'state'    => 'string',
				'zip'      => 'string',
				'country'  => 'string'
			),
			'method' => array(
				'id'   => 'integer?',
				'name' => 'string?',
				'code' => 'string'
			),
			'shipping'          => 'integer',
			'requested_arrival' => 'string?',
			'ship_date'         => 'date?',
			'delivery_date'     => 'date?',
			// Only on an address that waits for a pre-order.
			'dates_estimated'   => 'boolean',
			'delivered_at'      => 'datetime?',
			'complete'          => 'boolean',
			'shipping_state'    => 'string?',
			'tracking_numbers'  => 'string[]',
			'parcels' => array(array(
				'number'       => 'string',
				'carrier'      => 'string?',
				'carrier_name' => 'string?',
				'tracking_url' => 'string?',
				'status'       => 'string',
				'shipped_at'   => 'datetime?',
				'delivered_at' => 'string?'
			)),
			'labels' => array(api_order_label_schema()),
			'answers' => array(api_order_answer_schema())
		)),
		// GET and POST /orders/{id}.
		'stock_put_back_notes' => array(array(
			'reason'        => 'string',
			'location_id'   => 'integer',
			'location_name' => 'string',
			'units'         => 'integer',
			'products' => array(array(
				'product_id' => 'integer',
				'name'       => 'string',
				'quantity'   => 'integer'
			)),
			'text' => 'string'
		)),
		// GET /orders/{id}; null for an order that is no booking's deposit.
		'booking' => 'OrderBooking?',
		// The answer of a cancel of a booking's deposit order only, with booking.
		'booking_note' => 'string',
		// The answer of a restore only, when another order has its key code.
		'key_code_note' => 'string',
		'buyer_mailed' => 'boolean?',
		// GET /orders/{id} of a marketplace order only.
		'marketplace_notes' => array(array(
			'note'   => 'string',
			'warned' => array(array(
				'name'     => 'string',
				'quantity' => 'integer',
				'amount'   => 'integer',
				'as'       => 'string'
			)),
			'dropped' => array(array(
				'name'     => 'string',
				'quantity' => 'integer',
				'amount'   => 'integer'
			))
		))
	);

}

// A carrier label (shipment_labels row) as GET /orders/{id} lists it under its
// shipment. Only what names the shipment at the service: the document itself,
// which carries the recipient's name and address, is fetched from
// document_url with the same credentials, never put inline. Pure.
function api_order_label_present($row, $base_url) {

	$format = (string)$row['label_format'];

	return array(
		'id'           => (int)$row['id'],
		'driver'       => (string)$row['driver'],
		'number'       => ((string)$row['number'] !== '') ? (string)$row['number'] : null,
		'reference'    => (string)$row['reference'],
		'barcode'      => ((string)$row['barcode'] !== '') ? (string)$row['barcode'] : null,
		'format'       => ($format !== '') ? $format : null,
		'state'        => (string)$row['state'],
		'is_return'    => ((int)$row['is_return'] === 1),
		'created_at'   => api_time((int)$row['created_at']),
		'cancelled_at' => api_time((int)$row['cancelled_at']),
		// isset() answers null on a site whose table lacks the pickup columns.
		'pickup_ref'   => (isset($row['pickup_ref']) && (string)$row['pickup_ref'] !== '') ? (string)$row['pickup_ref'] : null,
		'pickup_at'    => api_time(isset($row['pickup_at']) ? (int)$row['pickup_at'] : 0),
		'file_kept'    => (((string)$row['label_file'] !== '') && ((int)$row['label_removed_at'] === 0)),
		'document_url' => $base_url . '/orders/' . (int)$row['order_id'] . '/shipments/labels/' . (int)$row['id'] . '/document'
	);

}

function api_order_label_schema() {

	return array(
		'id'           => 'integer',
		'driver'       => 'string',
		'number'       => 'string?',
		'reference'    => 'string',
		'barcode'      => 'string?',
		'format'       => 'string?',
		'state'        => 'string',
		'is_return'    => 'boolean',
		'created_at'   => 'datetime?',
		'cancelled_at' => 'datetime?',
		'pickup_ref'   => 'string?',
		'pickup_at'    => 'datetime?',
		'file_kept'    => 'boolean',
		'document_url' => 'string'
	);

}

// The integration.php address the document links start from.
function api_order_label_base_url() {

	$scheme = defined('URL_SCHEME') ? URL_SCHEME : 'https://';

	$host = defined('HOSTNAME_SETTING') ? HOSTNAME_SETTING : '';

	$path = (defined('OUTPUT_PATH') ? OUTPUT_PATH : '') . (defined('OUTPUT_SOFTWARE_DIRECTORY') ? OUTPUT_SOFTWARE_DIRECTORY : '');

	return $scheme . $host . $path . '/integration.php';

}

// The order's labels by ship_to_id, in one query. Empty on a site whose
// database lacks the table.
function api_order_labels($order_id) {

	if (!pg_shipment_labels_ready()) {

		return array();

	}

	$base_url = api_order_label_base_url();

	$labels = array();

	foreach (api_rows("SELECT * FROM shipment_labels
			WHERE order_id = '" . (int)$order_id . "'
			ORDER BY created_at DESC, id DESC") as $row) {

		$labels[(int)$row['ship_to_id']][] = api_order_label_present($row, $base_url);

	}

	return $labels;

}

// The HTTP answer for a refusal of pg_shipment_label_create_check(), or of
// the service behind pg_shipment_label_create(): the same message the order
// screen shows. Pure.
function api_order_label_refusal($result) {

	$code = isset($result['code']) ? (string)$result['code'] : '';

	$map = array(
		'not_ready'     => array(503, 'service_unavailable'),
		'not_found'     => array(404, 'not_found'),
		'not_completed' => array(409, 'order_not_completed'),
		'label_exists'  => array(409, 'label_exists'),
		'busy'          => array(409, 'label_busy'),
		'asked_before'  => array(409, 'label_unclear'),
		'not_recorded'  => array(503, 'service_unavailable'),
		'no_driver'     => array(409, 'no_label_service'),
		'not_packed'    => array(409, 'pack_not_checked'),
		'proof_waits'   => array(409, 'proof_not_approved'),
		'cod_not_collected' => array(409, 'cod_not_collected'),
		'refunded_before_sending' => array(409, 'refunded_before_sending')
	);

	if (isset($map[$code])) {

		$confirm = ($code === 'refunded_before_sending') ? ' ' . lang('Send confirm_refunded true to create the label anyway.') : '';

		if ($code === 'asked_before') {

			$confirm = ' ' . lang('Send confirm_unclear true to create the label anyway.');

		}

		return array($map[$code][0], $map[$code][1], (string)$result['error'] . $confirm);

	}

	return array(409, !empty($result['unclear']) ? 'label_unclear' : 'label_refused', (string)$result['error']);

}

// POST /orders/{id}/shipments/label: the order screen's Create Label (or
// Create Return Label) for one address of the order, through
// pg_shipment_label_create(). A dry run stops after its check, before any
// service is called.
function api_orders_label_create($params) {

	$id = (int)$params['id'];

	$order = api_row("SELECT id, order_number FROM orders WHERE id = '" . $id . "' LIMIT 1");

	if ($order === null) {

		api_fail_not_found(lang('Order'));

	}

	$recipients = api_rows("SELECT id FROM ship_tos WHERE order_id = '" . $id . "' ORDER BY id ASC");

	if (empty($recipients)) {

		api_fail(409, 'no_shipping_address',
			lang('This order has no shipping address, so there is nothing to ship.'));

	}

	$ship_to_id = 0;

	if (isset($params['ship_to_id'])) {

		foreach ($recipients as $row) {

			if ((int)$row['id'] === (int)$params['ship_to_id']) {

				$ship_to_id = (int)$row['id'];

			}

		}

		if ($ship_to_id === 0) {

			api_fail_validation(lang('That shipping address does not belong to this order.'), 'ship_to_id');

		}

	} elseif (count($recipients) === 1) {

		$ship_to_id = (int)$recipients[0]['id'];

	} else {

		api_fail_validation(
			lang('This order ships to more than one address: say which one this shipment is for.'), 'ship_to_id');

	}

	$return = !empty($params['is_return']);
	// A cash-on-delivery order whose label service does not collect is
	// created only with this confirmation; never for a return label.
	$confirmed = !$return && !empty($params['confirm_no_collection']);
	// Units refunded before sending stand in the packed box, or nothing is
	// left to send.
	$confirmed_refunded = !$return && !empty($params['confirm_refunded']);
	$confirmed_unclear = !empty($params['confirm_unclear']);

	$app = api_current_app();

	// As on the shipment: a reason lets goods whose proof is not approved go.
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_proof_ship.php');

	pg_order_proof_ship_release($ship_to_id, $return ? '' : (string)($params['proof_reason'] ?? ''), (string)$app['owner']['username']);

	$proof_lines = $return ? array() : pg_order_proof_ship_lines($id, $ship_to_id);

	$check = pg_shipment_label_create_check($ship_to_id, $return, '', $confirmed, $confirmed_refunded);

	// The person looked at the service for the label it did not say it made.
	if ($confirmed_unclear && ($check['code'] === 'asked_before')) {

		$check = pg_shipment_label_create_check($ship_to_id, $return, '', $confirmed, $confirmed_refunded, true);

	}

	if (!$check['ok']) {

		$refusal = api_order_label_refusal($check);

		api_fail($refusal[0], $refusal[1], $refusal[2]);

	}

	api_dry_run_stop('created', 'shipment_label', array(
		'order_id'   => $id,
		'ship_to_id' => $ship_to_id,
		'driver'     => $check['driver'],
		'is_return'  => $return
	));
	// Past the dry run: this one writes.
	if ($confirmed_unclear) {
		pg_shipment_label_asked_looked($ship_to_id, $return);
	}

	$result = pg_shipment_label_create($ship_to_id, (int)$app['owner']['id'], $return, '', $confirmed, $confirmed_refunded);

	if ($result['ok']) {

		pg_order_proof_ship_log($id, $proof_lines);

	}

	pg_order_proof_ship_release($ship_to_id, '');

	if (!$result['ok']) {

		$refusal = api_order_label_refusal($result);

		api_fail($refusal[0], $refusal[1], $refusal[2]);

	}

	$row = api_row("SELECT * FROM shipment_labels WHERE id = '" . (int)$result['id'] . "' LIMIT 1");

	if ($row === null) {

		api_fail_server();

	}

	api_ok(api_order_label_present($row, api_order_label_base_url()), 201);

}

// GET /orders/{id}/shipments/labels/{label_id}/document: the kept file, else
// the service's copy, with the headers the panel's download uses. An SVG
// always goes as a sandboxed attachment: an API client has no print page.
function api_orders_label_document($params) {

	$id = (int)$params['id'];

	$row = pg_shipment_labels_ready()
		? api_row("SELECT * FROM shipment_labels WHERE id = '" . (int)$params['label_id'] . "' AND order_id = '" . $id . "' LIMIT 1")
		: null;

	if ($row === null) {

		api_fail_not_found(lang('Shipping Label'));

	}

	$document = pg_shipment_label_document($row);

	if (!$document['ok']) {

		api_fail(409, 'label_unavailable', $document['error']);

	}

	while ((ob_get_level() > 0) && @ob_end_clean()) {

	}

	if (!headers_sent()) {

		header('X-Request-Id: ' . api_request_id());

		foreach (api_order_label_headers((string)$document['format'], $row) as $header) {

			header($header);

		}

		header('Content-Length: ' . strlen($document['document']));

		http_response_code(200);

	}

	api_log_request(200, '');

	echo $document['document'];

	exit();

}

// The headers of a label document sent over the API: pg_shipment_label_headers()
// with the download form, so an SVG is an attachment under
// Content-Security-Policy: sandbox. Pure.
function api_order_label_headers($format, $row) {

	$file_name = 'label-' . preg_replace('/[^A-Za-z0-9-]+/', '', (string)(((string)$row['number'] !== '') ? $row['number'] : $row['id']));

	return pg_shipment_label_headers($format, $file_name, true);

}
