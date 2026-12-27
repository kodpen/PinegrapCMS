<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

// Offers: the campaign rules the cart is checked against at checkout.
//
// An offer here is a discount rule - a percentage off the order, a gift product
// dropped in the basket, free shipping on a method - and not a sales quote sent
// to a customer. What an outside system asks of one is whether it is running,
// what the cart has to contain for it to apply, and what it then does, which is
// what these two endpoints answer.
//
// Building an offer means writing seven tables in step with each other; a new
// offer or a copy goes through the editor's own validate and save
// (offers_create.php). An existing offer's update writes the part that is one
// row: whether the offer is switched on, the message it shows, and the dates
// it runs between - which is what a campaign calendar kept in another system
// needs. Its rules and results are changed in the editor.
//
// The row references the tables use between themselves - the rule id, the
// action ids, the upsell page id, the user who last saved - stay inside. A
// client sees the offer as one object with its conditions and its results
// flattened into readable objects: products and groups are named, amounts are
// minor units, percentages are whole numbers.
//
// Nothing is computed on read beyond what the offers screen itself derives:
// the status from the enabled switch and the date range, and the incomplete
// flag for an offer that is saved but cannot do anything at checkout.

if (!defined('PG_API_ENTRY') && !defined('PG_API_PANEL')) {
	exit;
}

require_once(dirname(dirname(__FILE__)) . '/sale_flag_gate.php');
require_once(dirname(dirname(__FILE__)) . '/list_order.php');

// The offer screen's loader is the one reading of the seven offer tables, and
// the API reuses it rather than restating the joins. The file holds only
// function definitions and a guarded constant, so it is safe to include from
// an entry point that has no session.
function api_offer_library() {

	static $loaded = false;

	if ($loaded) {

		return;

	}

	$directory = defined('PG_FUNCTIONS_DIR') ? PG_FUNCTIONS_DIR : dirname(dirname(dirname(__FILE__)));

	require_once($directory . '/edit_offer_f.php');

	$loaded = true;

}

function api_offer_select() {

	return "SELECT offers.id, offers.code, offers.description, offers.require_code, offers.status,
			offers.start_date, offers.end_date, offers.scope, offers.multiple_recipients,
			offers.only_apply_best_offer, offers.upsell, offers.upsell_message,
			offers.upsell_trigger_subtotal, offers.upsell_trigger_quantity,
			offers.upsell_action_button_label, offers.timestamp
		FROM offers";

}

function api_offer_statuses() {

	return array('active', 'scheduled', 'expired', 'disabled');

}

// The derived status as a WHERE condition. Today's date comes from PHP rather
// than CURDATE(), so the filter agrees with _pg_offer_status() and with the
// offers screen even when the database runs in another timezone.
function api_offer_status_clause($status) {

	$today = escape(date('Y-m-d'));

	switch ($status) {

		case 'disabled':

			return "(offers.status != 'enabled')";

		case 'scheduled':

			return "(offers.status = 'enabled' AND offers.start_date > '" . $today . "')";

		case 'expired':

			return "(offers.status = 'enabled' AND offers.start_date <= '" . $today . "' AND offers.end_date < '" . $today . "')";

	}

	return "(offers.status = 'enabled' AND offers.start_date <= '" . $today . "' AND offers.end_date >= '" . $today . "')";

}

function api_offer_present($row, $state, $with_details) {

	api_offer_library();

	$out = array(
		'id'                    => (int)$row['id'],
		'code'                  => (string)$row['code'],
		'description'           => (string)$row['description'],
		'enabled'               => ($row['status'] === 'enabled'),
		'offer_status'          => _pg_offer_status($row),
		'incomplete'            => _pg_offer_is_incomplete($state),
		'require_code'          => ((int)$row['require_code'] === 1),
		'start_date'            => (string)$row['start_date'],
		// The stored end of an open-ended offer is a far-off date the screen
		// never shows; a client should not have to know which date that is.
		'end_date'              => ($row['end_date'] === PG_OFFER_OPEN_END_DATE) ? null : (string)$row['end_date'],
		'scope'                 => ($row['scope'] === 'recipient') ? 'recipient' : 'order',
		'multiple_recipients'   => ((int)$row['multiple_recipients'] === 1),
		'only_apply_best_offer' => ((int)$row['only_apply_best_offer'] === 1),
		'upsell' => array(
			'enabled'          => ((int)$row['upsell'] === 1),
			'message'          => (string)$row['upsell_message'],
			'trigger_subtotal' => api_money($row['upsell_trigger_subtotal']),
			'trigger_quantity' => (int)$row['upsell_trigger_quantity'],
			'button_label'     => (string)$row['upsell_action_button_label']
		),
		'updated_at'            => api_time($row['timestamp']),
		'updated_at_unix'       => (int)$row['timestamp']
	);

	if ($with_details) {

		$lookups = api_offer_lookups($state);

		$out['conditions'] = api_offer_conditions_out($state['conditions'], $lookups);

		$out['actions']    = api_offer_actions_out($state['actions'], $lookups);

	}

	return $out;

}

/* ---------------------------------------------------------------------------
   Referenced records
   ---------------------------------------------------------------------------
   Conditions and results point at products, product groups and shipping
   methods by id. Every id the offer refers to is collected first and each
   table is read once, so presenting an offer costs at most three queries on
   top of the loader's own.
   --------------------------------------------------------------------------- */

function api_offer_lookups($state) {

	$product_ids = array();

	$group_ids = array();

	$method_ids = array();

	foreach ($state['conditions'] as $condition) {

		if (($condition['type'] === 'products') && !empty($condition['product_ids'])) {

			$product_ids = array_merge($product_ids, $condition['product_ids']);

		}

		if (($condition['type'] === 'product group') && !empty($condition['group_ids'])) {

			$group_ids = array_merge($group_ids, $condition['group_ids']);

		}

	}

	foreach ($state['actions'] as $action) {

		if (!empty($action['product_id'])) {

			$product_ids[] = $action['product_id'];

		}

		if (!empty($action['group_id'])) {

			$group_ids[] = $action['group_id'];

		}

		if (!empty($action['shipping_method_ids'])) {

			$method_ids = array_merge($method_ids, $action['shipping_method_ids']);

		}

	}

	$bin = pg_schema_has('products', 'recycled') && pg_schema_has('product_groups', 'recycled');

	return array(
		'products' => api_offer_rows_by_id(api_offer_lookup_select('products', $bin), $product_ids),
		'groups'   => api_offer_rows_by_id(api_offer_lookup_select('groups', $bin), $group_ids),
		'methods'  => api_offer_rows_by_id(api_offer_lookup_select('methods', $bin), $method_ids)
	);

}

// The SELECT each lookup runs. A product or group in the catalogue's Recycle
// Bin is still a row, so its bin column is read too; a site whose catalogue
// has no bin yet reads every row as outside it.
function api_offer_lookup_select($table, $bin) {

	$recycled = $bin ? 'recycled' : "'0' AS recycled";

	switch ($table) {

		case 'products':

			return "SELECT id, name, short_description, " . $recycled . " FROM products";

		case 'groups':

			return "SELECT id, name, " . $recycled . " FROM product_groups";

	}

	return "SELECT id, name, code FROM shipping_methods";

}

// Rows of one table for a set of ids, keyed by id. An empty set costs no query.
function api_offer_rows_by_id($select, $ids) {

	$ids = array_values(array_unique(array_filter(array_map('intval', $ids))));

	if (empty($ids)) {

		return array();

	}

	$out = array();

	foreach (api_rows($select . " WHERE id IN (" . implode(',', $ids) . ")") as $row) {

		$out[(int)$row['id']] = $row;

	}

	return $out;

}

// A product the offer points at. "name" is the merchant's own identifier, as
// the products endpoint reports it; "title" is the text shown to shoppers. A
// product that has since been deleted is still listed by its id with the
// names null, because the offer still refers to it and hiding the reference
// would misreport what the offer does. One in the Recycle Bin keeps its names
// and says recycled: it is off the shop, so the offer cannot give it or count
// it until it is restored, which the offer editor flags as well.
function api_offer_product_ref($id, $lookups) {

	$id = (int)$id;

	$row = isset($lookups['products'][$id]) ? $lookups['products'][$id] : null;

	return array(
		'id'       => $id,
		'name'     => ($row === null) ? null : (string)$row['name'],
		'title'    => ($row === null) ? null : (string)$row['short_description'],
		'recycled' => api_offer_row_recycled($row)
	);

}

function api_offer_group_ref($id, $lookups) {

	$id = (int)$id;

	$row = isset($lookups['groups'][$id]) ? $lookups['groups'][$id] : null;

	return array(
		'id'       => $id,
		'name'     => ($row === null) ? null : (string)$row['name'],
		'recycled' => api_offer_row_recycled($row)
	);

}

function api_offer_row_recycled($row) {

	return ($row !== null) && isset($row['recycled']) && ((int)$row['recycled'] === 1);

}

function api_offer_shipping_method_ref($id, $lookups) {

	$id = (int)$id;

	$row = isset($lookups['methods'][$id]) ? $lookups['methods'][$id] : null;

	return array(
		'id'   => $id,
		'name' => ($row === null) ? null : (string)$row['name'],
		'code' => ($row === null) ? null : (string)$row['code']
	);

}

function api_offer_refs($ids, $lookups, $builder) {

	$out = array();

	foreach ($ids as $id) {

		$out[] = call_user_func($builder, $id, $lookups);

	}

	return $out;

}

/* ---------------------------------------------------------------------------
   Conditions and results
   ---------------------------------------------------------------------------
   The stored type names carry spaces ('discount order', 'product group');
   they cross the wire as snake_case identifiers, which is what a client
   switches on.
   --------------------------------------------------------------------------- */

function api_offer_conditions_out($conditions, $lookups) {

	$out = array();

	foreach ($conditions as $condition) {

		switch ($condition['type']) {

			case 'subtotal':

				$out[] = array(
					'type'   => 'subtotal',
					'amount' => api_money($condition['amount'])
				);

				break;

			case 'products':

				$out[] = array(
					'type'     => 'products',
					'quantity' => (int)$condition['quantity'],
					'products' => api_offer_refs($condition['product_ids'], $lookups, 'api_offer_product_ref')
				);

				break;

			case 'product group':

				$out[] = array(
					'type'     => 'product_group',
					'quantity' => (int)$condition['quantity'],
					'groups'   => api_offer_refs($condition['group_ids'], $lookups, 'api_offer_group_ref')
				);

				break;

			case 'cart quantity':

				$out[] = array(
					'type'     => 'cart_quantity',
					'quantity' => (int)$condition['quantity']
				);

				break;

			case 'usage limit':

				// Zero on either side means that side is not limited.
				$out[] = array(
					'type'           => 'usage_limit',
					'total_limit'    => ((int)$condition['total_limit'] > 0) ? (int)$condition['total_limit'] : null,
					'customer_limit' => ((int)$condition['customer_limit'] > 0) ? (int)$condition['customer_limit'] : null
				);

				break;

			case 'new customer':

				// The day count only means something when the condition looks
				// at how recently the customer registered.
				$out[] = array(
					'type' => 'new_customer',
					'mode' => (string)$condition['mode'],
					'days' => ($condition['mode'] === 'no_orders') ? null : (int)$condition['days']
				);

				break;

			case 'contact group':

				// Only a signed-in customer whose contact is in the group.
				$out[] = array(
					'type'             => 'contact_group',
					'contact_group_id' => (int)$condition['group_id']
				);

				break;

		}

	}

	return $out;

}

// A discount is stored as one value with a unit; on the wire it is two fields
// of which exactly one is set, so a client never has to look at a unit.
function api_offer_discount_fields($action) {

	if ($action['unit'] === 'amount') {

		return array('amount' => api_money($action['value']), 'percentage' => null);

	}

	return array('amount' => null, 'percentage' => (int)$action['value']);

}

function api_offer_actions_out($actions, $lookups) {

	$out = array();

	foreach ($actions as $action) {

		switch ($action['type']) {

			case 'discount order':

				$tiers = array();

				foreach ($action['tiers'] as $tier) {

					$tiers[] = array(
						'min_subtotal' => api_money($tier['min']),
						'percentage'   => (int)$tier['percent']
					);

				}

				$out[] = array_merge(
					array('type' => 'discount_order'),
					api_offer_discount_fields($action),
					array('tiers' => $tiers)
				);

				break;

			case 'discount product':

				$target = in_array($action['target'], array('group', 'cheapest'), true) ? $action['target'] : 'product';

				$out[] = array_merge(
					array(
						'type'    => 'discount_product',
						'target'  => $target,
						'product' => (($target === 'product') && ($action['product_id'] > 0)) ? api_offer_product_ref($action['product_id'], $lookups) : null,
						'group'   => (($target === 'group') && ($action['group_id'] > 0)) ? api_offer_group_ref($action['group_id'], $lookups) : null,
						'repeat'  => !empty($action['repeat']),
						'from_condition' => !empty($action['group'])
					),
					api_offer_discount_fields($action)
				);

				break;

			case 'add product':

				// The discount here is the one applied to the added product.
				$out[] = array_merge(
					array(
						'type'     => 'add_product',
						'product'  => ($action['product_id'] > 0) ? api_offer_product_ref($action['product_id'], $lookups) : null,
						'quantity' => (int)$action['quantity']
					),
					api_offer_discount_fields($action)
				);

				break;

			case 'discount shipping':

				$out[] = array(
					'type'             => 'discount_shipping',
					'percentage'       => (int)$action['value'],
					'shipping_methods' => api_offer_refs($action['shipping_method_ids'], $lookups, 'api_offer_shipping_method_ref')
				);

				break;

		}

	}

	return $out;

}

/* ---------------------------------------------------------------------------
   Endpoints
   --------------------------------------------------------------------------- */

function api_offers_list($params) {

	api_offer_library();

	$where = array();

	if (isset($params['status']) && $params['status'] !== '') {

		$where[] = api_offer_status_clause($params['status']);

	}

	if (isset($params['code']) && $params['code'] !== '') {

		$where[] = "offers.code = '" . escape($params['code']) . "'";

	}

	if (isset($params['updated_since'])) {

		$where[] = "offers.timestamp >= '" . (int)$params['updated_since'] . "'";

	}

	// The cursor is kept apart from the filters so the optional count answers
	// the whole result rather than the tail of it. Timestamp and id are
	// compared as a pair, so offers saved in the same second neither repeat
	// nor go missing across a page boundary.
	$cursor_clause = '';

	// sort=newest walks the last change and id the other way (list_order.php).
	$descending = api_list_descending($params);

	$cursor = api_list_cursor($params, $descending);

	if ($cursor !== null) {

		$cursor_clause = api_list_keyset_sql(api_list_column($params, 'offers.timestamp'), 'offers.id', $cursor, $descending);

	}

	$paged_where = $where;

	if ($cursor_clause !== '') {

		$paged_where[] = $cursor_clause;

	}

	$where_sql = empty($paged_where) ? '' : ' WHERE ' . implode(' AND ', $paged_where);

	$limit = isset($params['limit']) ? (int)$params['limit'] : 50;

	$rows = api_rows(api_offer_select() . $where_sql . "
		ORDER BY " . api_list_order_sql(api_list_column($params, 'offers.timestamp'), 'offers.id', $descending) . "
		LIMIT " . ($limit + 1));

	$has_more = (count($rows) > $limit);

	if ($has_more) {

		array_pop($rows);

	}

	$next_cursor = null;

	if ($has_more && !empty($rows)) {

		$last = $rows[count($rows) - 1];

		$next_cursor = api_list_cursor_encode($last['timestamp'], $last['id'], $descending, api_list_by_added($params));

	}

	$total = null;

	if (!empty($params['include_count'])) {

		$total = (int)api_value("SELECT COUNT(*) FROM offers"
			. (empty($where) ? '' : ' WHERE ' . implode(' AND ', $where)));

	}

	$out = array();

	foreach ($rows as $row) {

		// The incomplete flag needs the conditions and the results, so each
		// row is loaded in full. The offers screen does the same for every
		// row it lists; a site has tens of offers, not thousands.
		$state = _pg_offer_load($row['id']);

		if ($state === false) {

			continue;

		}

		$out[] = api_offer_present($row, $state, false);

	}

	api_ok_list($out, $limit, $next_cursor, $total);

}

function api_offers_get($params) {

	api_offer_library();

	$row = api_row(api_offer_select() . " WHERE offers.id = '" . (int)$params['id'] . "' LIMIT 1");

	if ($row === null) {

		api_fail_not_found(lang('Offer'));

	}

	$state = _pg_offer_load($row['id']);

	if ($state === false) {

		api_fail_not_found(lang('Offer'));

	}

	api_ok(api_offer_present($row, $state, true));

}

// Switching an offer on or off, rewording it, or moving its dates.
//
// One row of the seven, written the way the offer editor writes it: the dates
// are Y-m-d, an empty end date is an offer that runs until it is switched
// off, and the end may not come before the start. The conditions and the
// results are not touched, so an offer the editor marked incomplete stays
// incomplete - switching it on does not make it do anything at checkout, and
// the answer's incomplete flag says so.
function api_offers_update($params) {

	api_sale_flag_stop($params);

	api_offer_library();

	$app = api_current_app();

	$id = (int)$params['id'];

	$row = api_row(api_offer_select() . " WHERE offers.id = '" . $id . "' LIMIT 1");

	if ($row === null) {

		api_fail_not_found(lang('Offer'));

	}

	$set = array();

	if (array_key_exists('enabled', $params)) {

		$set[] = "status = '" . ($params['enabled'] ? 'enabled' : 'disabled') . "'";

	}

	if (array_key_exists('description', $params)) {

		$set[] = "description = '" . escape(trim((string)$params['description'])) . "'";

	}

	$start = (string)$row['start_date'];

	$end = (string)$row['end_date'];

	if (array_key_exists('start_date', $params)) {

		$start = trim((string)$params['start_date']);

		if (!_pg_offer_valid_date($start)) {

			api_fail_validation(lang('start_date must be a date as YYYY-MM-DD.'), 'start_date');

		}

	}

	if (array_key_exists('end_date', $params)) {

		$end = trim((string)$params['end_date']);

		if ($end === '') {

			$end = PG_OFFER_OPEN_END_DATE;

		} elseif (!_pg_offer_valid_date($end)) {

			api_fail_validation(lang('end_date must be a date as YYYY-MM-DD, or empty for an offer with no end.'), 'end_date');

		}

	}

	if (array_key_exists('start_date', $params) || array_key_exists('end_date', $params)) {

		if ($start > $end) {

			api_fail_validation(lang('The end date must not be before the start date.'), 'end_date');

		}

		$set[] = "start_date = '" . escape($start) . "'";

		$set[] = "end_date = '" . escape($end) . "'";

	}

	if (empty($set)) {

		api_fail_validation(lang('No writable field was sent.'));

	}

	api_dry_run_stop('updated', 'offer', array('id' => $id, 'code' => (string)$row['code'], 'fields' => count($set)));

	$audit_before = _pg_offer_audit_state($id);

	api_exec("UPDATE offers SET " . implode(', ', $set) . ",
			user = '" . (int)$app['owner']['id'] . "',
			timestamp = UNIX_TIMESTAMP()
		WHERE id = '" . $id . "'
		LIMIT 1");

	log_activity(lang(array(
		'string' => 'Offer ({var:1}) was changed through the API by the application {var:2} (key {var:3}).',
		'vars'   => array((string)$row['code'], $app['name'], $app['api_key'])
	)), $app['owner']['username']);

	pg_audit('update', 'offer', $id, $audit_before, _pg_offer_audit_state($id), (string)$row['code']);

	$row = api_row(api_offer_select() . " WHERE offers.id = '" . $id . "' LIMIT 1");

	// Translate on save: its new texts go to the engine.
	if (function_exists('pg_tr_owner_auto_saved')) {
		pg_tr_owner_auto_saved('offer', (int)$id, (int)$app['owner']['id']);
	}

	pg_announce('offer.updated', array('id' => $id, 'code' => (string)$row['code'], 'enabled' => ($row['status'] === 'enabled')));

	$state = _pg_offer_load($id);

	if ($state === false) {

		api_fail_not_found(lang('Offer'));

	}

	api_ok(api_offer_present($row, $state, true));

}

// Taking an offer off the shop.
//
// A season that is over should not have to be cleared by hand.
//
// There is no recycle bin for offers, in the panel or here, so the deletion is
// final. The same cleanup the offers screen performs is reused rather than
// copied: the offer row, its condition rows, and the rule and result rows that
// no other offer is still pointing at.
//
// An offer that is running today is refused unless the caller says force. The
// panel has no such refusal, and that is the difference between an operator
// and an application: an operator deleting a live campaign is a decision made
// while looking at the shop, and an integration doing it is a discount that
// vanished from the checkout with nobody having decided anything.
function api_offers_delete($params) {

	api_offer_library();

	$app = api_current_app();

	$id = (int)$params['id'];

	$row = api_row("SELECT id, code, status, start_date, end_date FROM offers WHERE id = '" . $id . "' LIMIT 1");

	if ($row === null) {

		api_fail_not_found(lang('Offer'));

	}

	$status = _pg_offer_status($row);

	if (($status === 'active') && empty($params['force'])) {

		api_fail(409, 'offer_active', lang(array(
			'string' => 'The offer {var:1} is running today. Send force=true to remove it anyway.',
			'vars'   => (string)$row['code']
		)));

	}

	api_dry_run_stop('deleted', 'offer', array(
		'id'           => $id,
		'code'         => (string)$row['code'],
		'offer_status' => $status
	));

	$deleted = _pg_offer_delete($id, $app['owner']['username'], lang(array(
		'string' => 'Offer ({var:1}) was deleted through the API by the application {var:2} (key {var:3}).',
		'vars'   => array((string)$row['code'], $app['name'], $app['api_key'])
	)));

	if (!$deleted) {

		api_fail_not_found(lang('Offer'));

	}

	api_ok(array(
		'id'           => $id,
		'code'         => (string)$row['code'],
		'deleted'      => true,
		'offer_status' => $status
	));

}

// What api_offer_present() returns, declared for the OpenAPI document.
function api_offer_schema() {

	return array(
		'id'                    => 'integer',
		'code'                  => 'string',
		'description'           => 'string',
		'enabled'               => 'boolean',
		'offer_status'          => 'string',
		'incomplete'            => 'boolean',
		'require_code'          => 'boolean',
		'start_date'            => 'date',
		'end_date'              => 'date?',
		'scope'                 => 'string',
		'multiple_recipients'   => 'boolean',
		'only_apply_best_offer' => 'boolean',
		'upsell' => array(
			'enabled'          => 'boolean',
			'message'          => 'string',
			'trigger_subtotal' => 'integer',
			'trigger_quantity' => 'integer',
			'button_label'     => 'string'
		),
		'updated_at'      => 'datetime?',
		'updated_at_unix' => 'integer',
		// The single-offer endpoint adds these two. Each entry carries a type
		// and the fields that type needs - a subtotal condition has an amount,
		// a products condition has a quantity and a product list - so they are
		// declared as objects rather than as one shape they do not share. The
		// endpoint description lists the types.
		'conditions' => 'object[]',
		'actions'    => 'object[]'
	);

}
