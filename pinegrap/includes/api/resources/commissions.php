<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

// Commissions: what the affiliate program owes the affiliates who brought an
// order in.
//
// One is written when an order placed with an affiliate's code carries
// commissionable products, and one per period for a recurring product, from
// its recurring commission profile. The commissions screen then moves it from
// pending to payable, ineligible or paid; POST /commissions/{id} makes the
// same move through the screen's own write (pg_commission_status_save()).
// Paying an affiliate happens outside the site. The recurring profiles are
// read here too, and a contact is approved as an affiliate the way the
// approval link's screen does it (pg_affiliate_approve()).

if (!defined('PG_API_ENTRY') && !defined('PG_API_PANEL')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/commission_list.php');
require_once(dirname(dirname(__FILE__)) . '/list_order.php');

function api_commission_statuses() {

	return array('pending', 'payable', 'ineligible', 'paid');

}

// The affiliate is the contact the commissions screen's own join finds: the
// oldest one whose code the column calls equal, whatever the spelling.
function api_commission_select() {

	return "SELECT commissions.*, orders.order_number,
			recurring_commission_profiles.period,
			recurring_commission_profiles.product_name,
			recurring_commission_profiles.product_short_description,
			contacts.id AS affiliate_contact_id, contacts.affiliate_name,
			created_user.user_username AS created_username,
			last_modified_user.user_username AS last_modified_username"
			. pg_commission_order_follows_sql(pg_schema_has('orders', 'follows_order_id') && pg_schema_has('orders', 'follows_kind')) . "
		FROM commissions
		" . pg_commission_affiliate_join('commissions.affiliate_code') . "
		LEFT JOIN orders ON orders.id = commissions.order_id
		LEFT JOIN recurring_commission_profiles ON recurring_commission_profiles.id = commissions.recurring_commission_profile_id
		LEFT JOIN user AS created_user ON created_user.user_id = commissions.created_user_id
		LEFT JOIN user AS last_modified_user ON last_modified_user.user_id = commissions.last_modified_user_id";

}

// The recurring commissions that have fallen due are written when someone
// opens the commissions screen or their own account page, at most once a day.
// Asked here too, so the API never reports fewer commissions than the screen
// would show at the same moment.
function api_commissions_catch_up() {

	// While the shop moves to another base currency the amounts are converted
	// first.
	if (function_exists('update_recurring_commissions') && defined('LAST_RECURRING_COMMISSION_CHECK_TIMESTAMP') && pg_base_move_settle('recurring_commission_profiles')) {

		update_recurring_commissions();

	}

}

function api_commission_present($row) {

	$affiliate_id = (int)$row['affiliate_contact_id'];

	$affiliate_name = (string)$row['affiliate_name'];

	$profile_id = (int)$row['recurring_commission_profile_id'];

	$period = isset($row['period']) ? (string)$row['period'] : '';

	$product = isset($row['product_name']) ? (string)$row['product_name'] : '';

	$product_description = isset($row['product_short_description']) ? (string)$row['product_short_description'] : '';

	$order_number = isset($row['order_number']) ? (string)$row['order_number'] : '';

	return array(
		'id'                   => (int)$row['id'],
		// The code the screens and the affiliate's account page show.
		'reference_code'       => (string)$row['reference_code'],
		// pending, payable, ineligible or paid.
		'status'               => (string)$row['status'],
		// One paid out before the shop moved to another base currency is kept
		// in the old one and answered in the new.
		'amount'               => api_money(pg_base_move_past_commission_base($row, pg_base_move_past())),
		'affiliate_code'       => (string)$row['affiliate_code'],
		// affiliate, or referral: a customer's reward for a friend's order,
		// given as store credit and set by the order, never by hand.
		'kind'                 => pg_referral_commission_kind($row['affiliate_code']),
		'affiliate_name'       => ($affiliate_name !== '') ? $affiliate_name : null,
		// The affiliate's contact, for GET /customers/{id}.
		'affiliate_contact_id' => ($affiliate_id > 0) ? $affiliate_id : null,
		'order_id'             => ((int)$row['order_id'] > 0) ? (int)$row['order_id'] : null,
		'order_number'         => ($order_number !== '') ? $order_number : null,
		// The order an exchange order was made for; null for any other order.
		'exchange_for_order_number' => ((string)($row['exchanged_order_number'] ?? '') !== '') ? (string)$row['exchanged_order_number'] : null,
		// Written from a recurring commission profile, once a period, rather
		// than for the order itself.
		'recurring'            => ($profile_id > 0),
		'recurring_profile_id' => ($profile_id > 0) ? $profile_id : null,
		// monthly or yearly; null for a commission on an order.
		'period'               => ($period !== '') ? $period : null,
		'product_name'         => ($product !== '') ? $product : null,
		'product_description'  => ($product_description !== '') ? $product_description : null,
		'created_by'           => ((string)$row['created_username'] !== '') ? (string)$row['created_username'] : null,
		'created_at'           => api_time($row['created_timestamp']),
		'updated_by'           => ((string)$row['last_modified_username'] !== '') ? (string)$row['last_modified_username'] : null,
		'updated_at'           => api_time($row['last_modified_timestamp']),
		'updated_at_unix'      => (int)$row['last_modified_timestamp']
	);

}

function api_commission_schema() {

	return array(
		'id'                   => 'integer',
		'reference_code'       => 'string',
		'status'               => 'string',
		'amount'               => 'integer',
		'affiliate_code'       => 'string',
		'kind'                 => 'string',
		'affiliate_name'       => 'string?',
		'affiliate_contact_id' => 'integer?',
		'order_id'             => 'integer?',
		'order_number'         => 'string?',
		'exchange_for_order_number' => 'string?',
		'recurring'            => 'boolean',
		'recurring_profile_id' => 'integer?',
		'period'               => 'string?',
		'product_name'         => 'string?',
		'product_description'  => 'string?',
		'created_by'           => 'string?',
		'created_at'           => 'datetime?',
		'updated_by'           => 'string?',
		'updated_at'           => 'datetime?',
		'updated_at_unix'      => 'integer'
	);

}

// The filters of the list as conditions, apart from the cursor.
function api_commissions_where($params) {

	$where = array();

	if (isset($params['status'])) {

		$where[] = "commissions.status = '" . escape($params['status']) . "'";

	}

	if (isset($params['affiliate_code']) && $params['affiliate_code'] !== '') {

		$where[] = "commissions.affiliate_code = '" . escape($params['affiliate_code']) . "'";

	}

	if (isset($params['reference_code']) && $params['reference_code'] !== '') {

		$where[] = "commissions.reference_code = '" . escape($params['reference_code']) . "'";

	}

	if (isset($params['order_id'])) {

		$where[] = "commissions.order_id = '" . (int)$params['order_id'] . "'";

	}

	if (isset($params['created_since'])) {

		$where[] = "commissions.created_timestamp >= '" . (int)$params['created_since'] . "'";

	}

	if (isset($params['created_before'])) {

		$where[] = "commissions.created_timestamp < '" . (int)$params['created_before'] . "'";

	}

	if (isset($params['updated_since'])) {

		$where[] = "commissions.last_modified_timestamp >= '" . (int)$params['updated_since'] . "'";

	}

	return $where;

}

// By when each was last changed, then by id, so updated_since walks forward
// without repeating a row, and a commission whose status moves comes round
// again at the end.
function api_commissions_list($params) {

	api_commissions_catch_up();

	$where = api_commissions_where($params);

	// sort=newest walks the last change and id the other way (list_order.php).
	$descending = api_list_descending($params);

	$cursor = api_list_cursor($params, $descending);

	if ($cursor !== null) {

		$where[] = api_list_keyset_sql('commissions.last_modified_timestamp', 'commissions.id', $cursor, $descending);

	}

	$limit = (int)$params['limit'];

	$rows = api_rows(api_commission_select()
		. (empty($where) ? '' : ' WHERE ' . implode(' AND ', $where)) . "
		ORDER BY " . api_list_order_sql('commissions.last_modified_timestamp', 'commissions.id', $descending) . "
		LIMIT " . ($limit + 1));

	$next = null;

	if (count($rows) > $limit) {

		array_pop($rows);

		$last = end($rows);

		$next = api_list_cursor_encode((int)$last['last_modified_timestamp'], (int)$last['id'], $descending);

	}

	$out = array();

	foreach ($rows as $row) {

		$out[] = api_commission_present($row);

	}

	api_ok_list($out, $limit, $next);

}

function api_commissions_get($params) {

	api_commissions_catch_up();

	$row = api_row(api_commission_select() . " WHERE commissions.id = '" . (int)$params['id'] . "' LIMIT 1");

	if ($row === null) {

		api_fail_not_found(lang('Commission'));

	}

	api_ok(api_commission_present($row));

}

// The status write of edit_commission.php: the same function, so the cancel
// marker is cleared and commission.status_changed announced as on the screen.
function api_commissions_update($params) {

	api_commissions_catch_up();

	$row = api_row(api_commission_select() . " WHERE commissions.id = '" . (int)$params['id'] . "' LIMIT 1");

	if ($row === null) {

		api_fail_not_found(lang('Commission'));

	}

	if (pg_referral_commission_kind($row['affiliate_code']) === 'referral') {

		api_fail_validation(lang('This is a referral\'s reward: its order sets the status, so it cannot be changed here.'), 'status');

	}

	// The router checked the enum; the screen's own check keeps the write
	// honest should the two lists ever drift apart.
	$status = pg_commission_posted_status($params['status']);

	if ($status === '') {

		api_fail_validation(lang('Please select a status.'), 'status');

	}

	api_dry_run_stop('updated', 'commission', array('id' => (int)$row['id'], 'status' => $status, 'previous_status' => (string)$row['status']));

	$app = api_current_app();

	$save_error = '';

	if (pg_commission_status_save((int)$row['id'], $status, (int)$app['owner']['id'], $save_error) === false) {

		// Other saves kept moving the status meanwhile: the client reads
		// the commission again and decides, as on a stale write.
		if ($save_error === 'changed') {

			api_fail(409, 'commission_changed', lang('This record changed meanwhile; reload it and try again.'));

		}

		if ($save_error === 'not_found') {

			api_fail_not_found(lang('Commission'));

		}

		api_fail_server();

	}

	log_activity(lang(array('string' => 'Commission ({var:1}) was set to {var:2} through the API by the application {var:3} (key {var:4}).', 'vars' => array($row['reference_code'], $status, $app['name'], $app['api_key']))), $app['owner']['username']);

	api_commissions_get(array('id' => (int)$row['id']));

}

/* ----- Recurring commission profiles ---------------------------------- */

// A profile is written at checkout for a recurring product bought with an
// affiliate's code. While it is enabled, a store-run subscription's line gets
// one commission per paid renewal order
// (pg_subscription_renewal_commission_write()); a legacy gateway's line gets
// one per period from the daily check (update_recurring_commissions()). The
// screen only switches it on and off.
function api_commission_recurring_profile_select() {

	return "SELECT recurring_commission_profiles.*, orders.order_number,
			" . pg_recurring_commission_store_run_sql(pg_schema_has('subscriptions')) . " AS store_run,
			contacts.id AS affiliate_contact_id, contacts.affiliate_name,
			created_user.user_username AS created_username,
			last_modified_user.user_username AS last_modified_username
		FROM recurring_commission_profiles
		" . pg_commission_affiliate_join('recurring_commission_profiles.affiliate_code') . "
		LEFT JOIN orders ON orders.id = recurring_commission_profiles.order_id
		LEFT JOIN user AS created_user ON created_user.user_id = recurring_commission_profiles.created_user_id
		LEFT JOIN user AS last_modified_user ON last_modified_user.user_id = recurring_commission_profiles.last_modified_user_id";

}

function api_commission_recurring_profile_present($row) {

	$affiliate_id = (int)$row['affiliate_contact_id'];

	$affiliate_name = (string)$row['affiliate_name'];

	$limit = (int)$row['number_of_commissions'];

	$product = (string)$row['product_name'];

	$product_description = (string)$row['product_short_description'];

	$order_number = isset($row['order_number']) ? (string)$row['order_number'] : '';

	return array(
		'id'                   => (int)$row['id'],
		'affiliate_code'       => (string)$row['affiliate_code'],
		'affiliate_name'       => ($affiliate_name !== '') ? $affiliate_name : null,
		'affiliate_contact_id' => ($affiliate_id > 0) ? $affiliate_id : null,
		'enabled'              => ((int)$row['enabled'] === 1),
		'amount'               => api_money($row['amount']),
		'start_date'           => (string)$row['start_date'],
		// monthly or yearly.
		'period'               => (string)$row['period'],
		// How many commissions the profile writes in all; null is without
		// limit (0 on the screen, shown as Unlimited).
		'commission_limit'     => ($limit > 0) ? $limit : null,
		// One commission per paid renewal of a store-run subscription, not by
		// the calendar; commission_limit is not read then.
		'follows_renewals'     => !empty($row['store_run']),
		'order_id'             => ((int)$row['order_id'] > 0) ? (int)$row['order_id'] : null,
		'order_number'         => ($order_number !== '') ? $order_number : null,
		'order_item_id'        => ((int)$row['order_item_id'] > 0) ? (int)$row['order_item_id'] : null,
		'product_name'         => ($product !== '') ? $product : null,
		'product_description'  => ($product_description !== '') ? $product_description : null,
		// Switched off by the order's cancellation (a restore switches it
		// back on); false on a site whose database update has not run.
		'disabled_by_cancel'   => !empty($row['disabled_by_cancel']),
		'created_by'           => ((string)$row['created_username'] !== '') ? (string)$row['created_username'] : null,
		'created_at'           => api_time($row['created_timestamp']),
		'updated_by'           => ((string)$row['last_modified_username'] !== '') ? (string)$row['last_modified_username'] : null,
		'updated_at'           => api_time($row['last_modified_timestamp']),
		'updated_at_unix'      => (int)$row['last_modified_timestamp']
	);

}

function api_commission_recurring_profile_schema() {

	return array(
		'id'                   => 'integer',
		'affiliate_code'       => 'string',
		'affiliate_name'       => 'string?',
		'affiliate_contact_id' => 'integer?',
		'enabled'              => 'boolean',
		'amount'               => 'integer',
		'start_date'           => 'string',
		'period'               => 'string',
		'commission_limit'     => 'integer?',
		'follows_renewals'     => 'boolean',
		'order_id'             => 'integer?',
		'order_number'         => 'string?',
		'order_item_id'        => 'integer?',
		'product_name'         => 'string?',
		'product_description'  => 'string?',
		'disabled_by_cancel'   => 'boolean',
		'created_by'           => 'string?',
		'created_at'           => 'datetime?',
		'updated_by'           => 'string?',
		'updated_at'           => 'datetime?',
		'updated_at_unix'      => 'integer'
	);

}

// The filters of the list as conditions, apart from the cursor.
function api_commission_recurring_profiles_where($params) {

	$where = array();

	if (isset($params['affiliate_code']) && $params['affiliate_code'] !== '') {

		$where[] = "recurring_commission_profiles.affiliate_code = '" . escape($params['affiliate_code']) . "'";

	}

	if (isset($params['enabled'])) {

		$where[] = "recurring_commission_profiles.enabled = '" . ($params['enabled'] ? 1 : 0) . "'";

	}

	if (isset($params['order_id'])) {

		$where[] = "recurring_commission_profiles.order_id = '" . (int)$params['order_id'] . "'";

	}

	if (isset($params['updated_since'])) {

		$where[] = "recurring_commission_profiles.last_modified_timestamp >= '" . (int)$params['updated_since'] . "'";

	}

	return $where;

}

// Ordered as the commissions are: by when each was last changed, then by id.
function api_commission_recurring_profiles_list($params) {

	$where = api_commission_recurring_profiles_where($params);

	// sort=newest walks the last change and id the other way (list_order.php).
	$descending = api_list_descending($params);

	$cursor = api_list_cursor($params, $descending);

	if ($cursor !== null) {

		$where[] = api_list_keyset_sql('recurring_commission_profiles.last_modified_timestamp', 'recurring_commission_profiles.id', $cursor, $descending);

	}

	$limit = (int)$params['limit'];

	$rows = api_rows(api_commission_recurring_profile_select()
		. (empty($where) ? '' : ' WHERE ' . implode(' AND ', $where)) . "
		ORDER BY " . api_list_order_sql('recurring_commission_profiles.last_modified_timestamp', 'recurring_commission_profiles.id', $descending) . "
		LIMIT " . ($limit + 1));

	$next = null;

	if (count($rows) > $limit) {

		array_pop($rows);

		$last = end($rows);

		$next = api_list_cursor_encode((int)$last['last_modified_timestamp'], (int)$last['id'], $descending);

	}

	$out = array();

	foreach ($rows as $row) {

		$out[] = api_commission_recurring_profile_present($row);

	}

	api_ok_list($out, $limit, $next);

}

function api_commission_recurring_profiles_get($params) {

	$row = api_row(api_commission_recurring_profile_select() . " WHERE recurring_commission_profiles.id = '" . (int)$params['id'] . "' LIMIT 1");

	if ($row === null) {

		api_fail_not_found(lang('Recurring commission profile'));

	}

	api_ok(api_commission_recurring_profile_present($row));

}

/* ----- Affiliates ----------------------------------------------------- */

// The affiliate side of a contact record. The contact's commission rate and
// code are written by a person on the contact screen (POST /customers/{id}
// leaves them alone); the approval is the one move an outside system makes,
// through the same function as the approval link's screen.
function api_affiliate_columns() {

	return 'contacts.id, contacts.email_address, contacts.affiliate_name, contacts.affiliate_code, contacts.affiliate_approved, contacts.affiliate_commission_rate';

}

// Per cent, two decimals: the rate an affiliate's orders earn. $default_rate is
// the program's default commission rate, which counts while the contact has no
// rate of its own (pg_order_affiliate_rate_of()). Pure.
function api_affiliate_rate($own_rate, $default_rate) {

	return round((float)(((float)$own_rate == 0) ? $default_rate : $own_rate), 2);

}

function api_affiliate_present($row, $default_rate = 0) {

	$name = (string)$row['affiliate_name'];

	$code = (string)$row['affiliate_code'];

	return array(
		// The contact's id, as GET /customers/{id} has it.
		'id'              => (int)$row['id'],
		'email'           => (string)$row['email_address'],
		'affiliate_name'  => ($name !== '') ? $name : null,
		// Made at the approval when the affiliate chose none.
		'affiliate_code'  => ($code !== '') ? $code : null,
		'approved'        => ((int)$row['affiliate_approved'] === 1),
		'commission_rate' => api_affiliate_rate($row['affiliate_commission_rate'], $default_rate)
	);

}

function api_affiliate_schema() {

	return array(
		'id'              => 'integer',
		'email'           => 'string',
		'affiliate_name'  => 'string?',
		'affiliate_code'  => 'string?',
		'approved'        => 'boolean',
		'commission_rate' => 'number'
	);

}

// The customers row rule applies (api_customer_reachable_or_fail()), as the
// contact screen's own check does; approve_affiliate.php asks for the
// contacts right, which customers:write stands for.
function api_affiliates_approve($params) {

	require_once(dirname(__FILE__) . '/customers.php');

	$id = (int)$params['id'];

	$row = api_customer_reachable_or_fail($id, api_affiliate_columns());

	if (!defined('AFFILIATE_PROGRAM') || AFFILIATE_PROGRAM != true) {

		api_fail(409, 'affiliate_program_off', lang('The affiliate program is switched off.'));

	}

	if ((int)$row['affiliate_approved'] === 1) {

		api_fail(409, 'affiliate_already_approved', lang('The affiliate is already approved.'));

	}

	if ((string)$row['email_address'] === '') {

		api_fail_validation(lang('The contact has no e-mail address for the welcome e-mail.'));

	}

	api_dry_run_stop('approved', 'affiliate', array('id' => $id, 'affiliate_code' => ((string)$row['affiliate_code'] !== '') ? (string)$row['affiliate_code'] : null));

	$app = api_current_app();

	$done = pg_affiliate_approve($id, (int)$app['owner']['id']);

	if ($done === 'already_approved') {

		api_fail(409, 'affiliate_already_approved', lang('The affiliate is already approved.'));

	}

	if (!$done) {

		api_fail_server();

	}

	log_activity(lang(array('string' => 'Affiliate ({var:1}) was approved through the API by the application {var:2} (key {var:3}).', 'vars' => array($done['affiliate_code'], $app['name'], $app['api_key']))), $app['owner']['username']);

	api_ok(api_affiliate_present(api_row("SELECT " . api_affiliate_columns() . " FROM contacts WHERE contacts.id = '" . $id . "' LIMIT 1"), defined('AFFILIATE_DEFAULT_COMMISSION_RATE') ? AFFILIATE_DEFAULT_COMMISSION_RATE : 0));

}
