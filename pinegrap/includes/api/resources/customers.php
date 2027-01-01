<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

// Customers.
//
// This replaces the old users endpoint, which was a different thing wearing the
// same word: it listed the site's own operator accounts, with their email
// addresses and their roles, to any application that held the permission. An
// integration has no use for the people who run the site; what it needs is the
// people who buy, which is the contacts table.
//
// Writing is deliberately narrow: the plain fields of the address book record -
// who they are, how to reach them, where they are. What it does NOT touch, and
// why:
//
//   contact groups and opt-in rows  Consent. The panel's own screen ticks a
//     group and writes an opt_in row because an operator is looking at a person
//     and deciding; an endpoint importing a marketplace's buyer list has no such
//     decision to pass on. The one group a create files the record in
//     (contact_group_id) is the exception, and its list's choice is recorded
//     only when opt_in is sent.
//   member_id and expiration_date   Membership identity, issued by the
//     membership system and looked up by it. A machine assigning one would be
//     writing somebody a key.
//   affiliate fields                They carry a commission rate and a code
//     that must stay unique; an affiliate is approved by a person. They are
//     read only: the affiliate part of the answer and the list's filter.
//   the ERP columns                 They belong to the module that owns them.
//
// Nothing here de-duplicates by e-mail or phone either: the contacts table does
// not, the panel does not, and two people at one address or one number is a
// real thing. An integration
// that wants an upsert looks first with GET /customers?email=.
//
// Which records an application reaches follows its owner, as on the contact
// screens: every contact from the manager role up, below that only the ones
// filed in a contact group given to the account (validate_contact_access()).
// A record outside answers as if it did not exist, and a record made by such an
// account is filed in one of its groups, or it could not open it again.

if (!defined('PG_API_ENTRY') && !defined('PG_API_PANEL')) {
	exit;
}

require_once(dirname(dirname(__FILE__)) . '/list_order.php');

function api_customer_present($row) {

	return array(
		'id'         => (int)$row['id'],
		'member_id'  => $row['member_id'],
		'salutation' => $row['salutation'] ?? null,
		'first_name' => $row['first_name'],
		'last_name'  => $row['last_name'],
		'email'      => $row['email_address'],
		'opt_in'     => ((int)($row['opt_in'] ?? 0) === 1),
		'opt_in_unasked' => ((int)($row['opt_in_unasked'] ?? 0) === 1),
		'company'    => $row['company'],
		'title'      => $row['title'] ?? null,
		'phone'      => api_customer_phone($row),
		'address' => array(
			'line_1'  => $row['business_address_1'],
			'line_2'  => $row['business_address_2'] ?? null,
			'city'    => $row['business_city'],
			'state'   => $row['business_state'],
			'zip'     => $row['business_zip_code'],
			'country' => $row['business_country']
		),
		'lead_source' => $row['lead_source'],
		'email_suppressed' => !empty($row['email_suppressed']),
		'interest_score' => isset($row['lead_interest']) ? (int)$row['lead_interest'] : null,
		'topics' => api_customer_topics(isset($row['lead_topics']) ? $row['lead_topics'] : null),
		'affiliate' => api_customer_affiliate_present(
			$row,
			defined('AFFILIATE_PROGRAM') && (AFFILIATE_PROGRAM == true),
			defined('AFFILIATE_DEFAULT_COMMISSION_RATE') ? AFFILIATE_DEFAULT_COMMISSION_RATE : 0
		),
		'tax_exemptions' => array_map('api_customer_exemption_present', $row['tax_exemptions'] ?? array())
	);

}

// Customer rows with their tax exemption certificates, read in one query for
// all of them: what every answer hands to api_customer_present().
function api_customer_rows_exemptions(array $rows) {

	$found = pg_tax_exemptions_of_contacts(array_column($rows, 'id'));

	foreach ($rows as $index => $row) {

		$rows[$index]['tax_exemptions'] = $found[(int)$row['id']] ?? array();

	}

	return $rows;

}

// One certificate; valid says whether its last day has passed on the site's
// own day. Pure but for the clock.
function api_customer_exemption_present($row) {

	return array(
		'country'            => ((string)$row['country'] !== '') ? (string)$row['country'] : null,
		'state'              => ((string)$row['state'] !== '') ? (string)$row['state'] : null,
		'certificate_number' => (string)$row['certificate_number'],
		'valid_until'        => ($row['valid_until'] !== null) ? (string)$row['valid_until'] : null,
		'note'               => ((string)$row['note'] !== '') ? (string)$row['note'] : null,
		'valid'              => pg_tax_exemption_valid($row, date('Y-m-d'))
	);

}

function api_customer_exemption_schema() {

	return array(
		'country'            => 'string?',
		'state'              => 'string?',
		'certificate_number' => 'string',
		'valid_until'        => 'date?',
		'note'               => 'string?',
		'valid'              => 'boolean'
	);

}

// The certificates a write sends, checked as the contact screen checks them:
// null when tax_exemptions was not sent, else the whole list to keep. Refuses
// with every fault, each by its place in the list.
function api_customer_exemptions_sent($params) {

	if (!isset($params['tax_exemptions'])) {

		return null;

	}

	if (!pg_tax_exemptions_ready()) {

		api_fail(503, 'service_unavailable', lang('The database has to be updated first.'));

	}

	$places = $params['tax_exemptions'] ? pg_tax_exemption_places() : array();

	$list = array();

	$errors = array();

	foreach (array_values($params['tax_exemptions']) as $index => $sent) {

		$checked = pg_tax_exemption_checked(is_array($sent) ? $sent : array(), $places);

		foreach ($checked['errors'] as $field => $message) {

			$errors[] = api_field_error('tax_exemptions[' . $index . '].' . $field, 'invalid', $message);

		}

		$list[] = $checked['row'];

	}

	if ($errors) {

		api_fail_field_errors($errors);

	}

	return $list;

}

// The affiliate part of a contact, as the contact screen shows it: null while
// the affiliate program is off, and for a contact that is not approved and has
// no affiliate name, code or rate ("Not an affiliate" there). The fields carry
// the names and the rate rule of the Affiliate object the approval answers.
// Pure.
function api_customer_affiliate_present($row, $program_on, $default_rate = 0) {

	require_once(dirname(__FILE__) . '/commissions.php');

	$approved = (int)($row['affiliate_approved'] ?? 0) === 1;

	$name = trim((string)($row['affiliate_name'] ?? ''));

	$code = trim((string)($row['affiliate_code'] ?? ''));

	$rate = (float)($row['affiliate_commission_rate'] ?? 0);

	if (!$program_on || (!$approved && ($name === '') && ($code === '') && ($rate == 0))) {

		return null;

	}

	return array(
		'approved'        => $approved,
		'affiliate_name'  => ($name !== '') ? $name : null,
		'affiliate_code'  => ($code !== '') ? $code : null,
		'commission_rate' => api_affiliate_rate($rate, $default_rate)
	);

}

function api_customer_affiliate_schema() {

	return array(
		'approved'        => 'boolean',
		'affiliate_name'  => 'string?',
		'affiliate_code'  => 'string?',
		'commission_rate' => 'number'
	);

}

// The ?affiliate= condition, '' for no filter: the approved ones, or those
// whose affiliate part says approved false (api_customer_affiliate_present()).
// Pure.
function api_customer_affiliate_sql($affiliate) {

	if ($affiliate === 'approved') {

		return "contacts.affiliate_approved = '1'";

	}

	if ($affiliate === 'not_approved') {

		return "((contacts.affiliate_approved != '1')
			AND ((TRIM(COALESCE(contacts.affiliate_name, '')) != '')
				OR (TRIM(COALESCE(contacts.affiliate_code, '')) != '')
				OR (contacts.affiliate_commission_rate > 0)))";

	}

	return '';

}

// The names of a contact's interests, strongest first, from
// contact_scores.topics (JSON of {id, kind, name, weight}); empty before the
// scheduled job scored the contact. Pure.
function api_customer_topics($json) {

	$names = array();

	$topics = is_string($json) ? json_decode($json, true) : null;

	foreach (is_array($topics) ? $topics : array() as $topic) {

		if (is_array($topic) && isset($topic['name']) && ((string)$topic['name'] !== '')) {

			$names[] = (string)$topic['name'];

		}

	}

	return $names;

}

// One phone number, from the three columns a contact may carry. Mobile first:
// it is the one a courier and a marketplace both want.
function api_customer_phone($row) {

	foreach (array('mobile_phone', 'business_phone', 'home_phone') as $column) {

		if (!empty($row[$column])) {

			return $row[$column];

		}

	}

	return null;

}

// The condition that keeps a query to the contacts an owner may open; empty
// from the manager role up. Below that a contact is opened only through a
// group given to the account, so a contact in no group, or only in groups
// given to others, is not there for it.
function api_customer_owner_filter($owner) {

	if ((int)$owner['role'] < 3) {

		return '';

	}

	return pg_contact_owner_sql($owner['id'], 'contacts.id');

}

// One contact the application's owner may open, with the columns asked for; one
// outside its reach is answered as if there were none.
function api_customer_reachable_or_fail($id, $columns) {

	$app = api_current_app();

	$where = array("contacts.id = '" . (int)$id . "'");

	$owner = api_customer_owner_filter($app['owner']);

	if ($owner !== '') {

		$where[] = $owner;

	}

	$row = api_row("SELECT " . $columns . " FROM contacts WHERE " . implode(' AND ', $where) . " LIMIT 1");

	if ($row === null) {

		api_fail_not_found(lang('Customer'));

	}

	return $row;

}

// The contact group a new customer is filed in: 0 for none, a group id, or the
// name of the reason it cannot be made. From the manager role up it is the one
// sent, if any (the caller checks that it exists). Below that the add-contact
// screen asks for one of the account's own groups, so the one sent has to be
// among them, and with none sent the account's only group is taken; with
// several the caller has to say which. Pure, so the rule can be tested
// without a database.
function api_customer_create_group($role, $own_group_ids, $sent) {

	$sent = (int)$sent;

	if ((int)$role < 3) {

		return max(0, $sent);

	}

	$own = array();

	foreach ((array)$own_group_ids as $group_id) {

		if ((int)$group_id > 0) {

			$own[(int)$group_id] = (int)$group_id;

		}

	}

	if ($sent > 0) {

		return isset($own[$sent]) ? $sent : 'not_found';

	}

	if (empty($own)) {

		return 'no_group';

	}

	if (count($own) > 1) {

		return 'choose';

	}

	return reset($own);

}

function api_customer_select() {

	return "SELECT contacts.id, contacts.member_id, contacts.salutation, contacts.first_name, contacts.last_name,
			contacts.email_address, contacts.company, contacts.title,
			" . api_customer_opt_in_select_sql(pg_contact_unasked_ready()) . "
			contacts.mobile_phone, contacts.business_phone, contacts.home_phone,
			contacts.business_address_1, contacts.business_address_2, contacts.business_city,
			contacts.business_state, contacts.business_zip_code, contacts.business_country,
			contacts.lead_source,
			contacts.affiliate_approved, contacts.affiliate_name, contacts.affiliate_code, contacts.affiliate_commission_rate,
			" . api_customer_suppressed_sql(pg_mail_bounces_ready(), pg_mail_bounce_idn_aliases()) . " AS email_suppressed,
			" . api_customer_score_sql(api_customer_scores_ready());

}

// The opt-in columns of the Customer answer: the contact's own switch for
// campaign e-mail, and the mark of one that is off only because nobody asked;
// 0 before the upgrade has added its column. Pure.
function api_customer_opt_in_select_sql($ready) {

	return 'contacts.opt_in, ' . ($ready ? 'contacts.opt_in_unasked' : '0 AS opt_in_unasked') . ',';

}

// Whether the visitor journey's scores table is there.
function api_customer_scores_ready() {

	return function_exists('pg_lead_ready') && pg_lead_ready() && pg_schema_has('contact_scores', 'scored_at');

}

// The interest score and interests of the Customer answer, with the table they
// come from; nulls before the scores table exists. One scores row a contact at
// most (its key), so the join never doubles a row. Pure.
function api_customer_score_sql($ready) {

	return $ready
		? "contact_scores.interest AS lead_interest, contact_scores.topics AS lead_topics
		FROM contacts
		LEFT JOIN contact_scores ON contact_scores.contact_id = contacts.id"
		: "NULL AS lead_interest, NULL AS lead_topics
		FROM contacts";

}

// Whether the contact's address is suppressed (a hard bounce, a complaint, a
// manual block or the soft limit), as the suppressed badge of the contact
// screens shows it; 0 before the mail_bounces table exists. $aliases are
// the other spellings of suppressed IDN addresses
// (pg_mail_bounce_idn_aliases()). Pure.
function api_customer_suppressed_sql($ready, array $aliases = array()) {

	return $ready ? pg_mail_bounce_suppressed_sql('contacts.email_address', $aliases) : '0';

}

function api_customers_list($params) {

	$app = api_current_app();

	$where = array();

	$owner = api_customer_owner_filter($app['owner']);

	if ($owner !== '') {

		$where[] = $owner;

	}

	if (isset($params['email']) && $params['email'] !== '') {

		$where[] = pg_email_address_sql('contacts.email_address', pg_email_address_from_query($params['email']));

	}

	if (isset($params['phone']) && (trim((string)$params['phone']) !== '')) {

		$phone = (string)$params['phone'];

		// An empty list would read as "no such customer".
		if (pg_phone_search_national($phone) === '') {

			api_fail_validation(lang('Give a phone number of at least seven digits.'), 'phone');

		}

		require_once(PG_FUNCTIONS_DIR . '/includes/fn/contact_phone_search.php');

		$where[] = pg_contact_phone_search_sql($phone);

	}

	$search = api_customer_search_sql(isset($params['search']) ? $params['search'] : '', pg_list_search_turkish_charset());

	if ($search !== '') {

		$where[] = $search;

	}

	$affiliate = api_customer_affiliate_sql(isset($params['affiliate']) ? $params['affiliate'] : '');

	if ($affiliate !== '') {

		// The contact screens show no affiliate part then, and an empty list
		// would read as "nobody applied".
		if (!defined('AFFILIATE_PROGRAM') || AFFILIATE_PROGRAM != true) {

			api_fail(409, 'affiliate_program_off', lang('The affiliate program is switched off.'));

		}

		$where[] = $affiliate;

	}

	// Contacts carry no change timestamp, so the cursor walks the id alone. That
	// is a stable order and it resumes correctly; what it cannot do is offer an
	// updated_since filter, which is why this endpoint does not pretend to.
	// sort=newest walks the same id the other way (list_order.php).
	$descending = api_list_descending($params);

	$cursor = api_list_cursor($params, $descending);

	$cursor_clause = ($cursor === null) ? '' : api_list_keyset_sql('', 'contacts.id', $cursor, $descending);

	$paged_where = $where;

	if ($cursor_clause !== '') {

		$paged_where[] = $cursor_clause;

	}

	$where_sql = empty($paged_where) ? '' : ' WHERE ' . implode(' AND ', $paged_where);

	$limit = isset($params['limit']) ? (int)$params['limit'] : 50;

	$rows = api_rows(api_customer_select() . $where_sql . "
		ORDER BY " . api_list_order_sql('', 'contacts.id', $descending) . "
		LIMIT " . ($limit + 1));

	$has_more = (count($rows) > $limit);

	if ($has_more) {

		array_pop($rows);

	}

	$next_cursor = null;

	if ($has_more && !empty($rows)) {

		$last = $rows[count($rows) - 1];

		$next_cursor = api_list_cursor_encode(0, $last['id'], $descending);

	}

	$total = null;

	if (!empty($params['include_count'])) {

		$total = (int)api_value("SELECT COUNT(*) FROM contacts"
			. (empty($where) ? '' : ' WHERE ' . implode(' AND ', $where)));

	}

	$out = array();

	foreach (api_customer_rows_exemptions($rows) as $row) {

		$out[] = api_customer_present($row);

	}

	api_ok_list($out, $limit, $next_cursor, $total);

}

// The ?search= condition, '' for no word: as the contact list searches, every
// word (pg_list_search_terms()) has to be in the name, the e-mail address or
// the member number, so a full name finds its contact, whatever marks it is
// typed with (pg_name_search_where()); with $turkish (the
// connection charset, pg_list_search_turkish_charset()) I and ı match as one
// letter. Pure.
function api_customer_search_sql($search, $turkish) {

	$condition = pg_list_search_where(
		pg_list_search_terms($search),
		array(pg_name_search_column('contacts.first_name'), pg_name_search_column('contacts.last_name'), 'contacts.email_address', 'contacts.member_id'),
		array(),
		(string)$turkish
	);

	if ($condition['sql'] === '') {

		return '';

	}

	return (string)pg_db_bind($condition['sql'], $condition['params'], 'escape');

}

function api_customers_get($params) {

	$app = api_current_app();

	$where = array("contacts.id = '" . (int)$params['id'] . "'");

	$owner = api_customer_owner_filter($app['owner']);

	if ($owner !== '') {

		$where[] = $owner;

	}

	$row = api_row(api_customer_select() . " WHERE " . implode(' AND ', $where) . " LIMIT 1");

	if ($row === null) {

		api_fail_not_found(lang('Customer'));

	}

	api_ok(api_customer_present(api_customer_rows_exemptions(array($row))[0]));

}

// A customer's favourites (includes/fn/wishlist.php): the products the
// accounts of this contact saved with the heart, newest first, cursor paged by
// row. A visitor's list before signing in is kept under a cookie that names
// nobody; it is here once it joins the account at sign-in. A product deleted
// since is gone from the list; one switched off or in the Recycle Bin stays,
// available false.
function api_customers_wishlist($params) {

	$id = (int)$params['id'];

	api_customer_reachable_or_fail($id, 'contacts.id');

	$before = 0;

	if (isset($params['cursor']) && $params['cursor'] !== '') {

		$cursor = api_cursor_decode($params['cursor']);

		if ($cursor === null) {

			api_fail(400, 'invalid_cursor', lang('The cursor is not readable. Start the listing again without one.'), 'cursor');

		}

		$before = (int)$cursor['i'];

	}

	$limit = isset($params['limit']) ? (int)$params['limit'] : 50;

	$rows = pg_wishlist_ready() ? api_rows(api_customer_wishlist_sql($id, $before, $limit + 1)) : array();

	$next = null;

	if (count($rows) > $limit) {

		array_pop($rows);

		$last = end($rows);

		$next = api_cursor_encode((int)$last['id'], (int)$last['id']);

	}

	$out = array();

	foreach ($rows as $row) {

		$out[] = api_wishlist_item_present($row);

	}

	api_ok_list($out, $limit, $next);

}

// The page of a contact's favourites: rows of its accounts (user.user_contact),
// newest first, before the row $before (0 for the first page).
function api_customer_wishlist_sql($contact_id, $before, $rows) {

	return "SELECT wishlist_items.id, wishlist_items.product_id, wishlist_items.added_at,
			products.name, products.short_description, products.enabled
		FROM wishlist_items
		INNER JOIN user ON user.user_id = wishlist_items.user_id
		LEFT JOIN products ON products.id = wishlist_items.product_id
		WHERE (wishlist_items.user_id > 0) AND (user.user_contact = '" . (int)$contact_id . "')"
		. (((int)$before > 0) ? " AND (wishlist_items.id < '" . (int)$before . "')" : '') . "
		ORDER BY wishlist_items.id DESC
		LIMIT " . max(1, (int)$rows);

}

function api_wishlist_item_present($row) {

	$found = isset($row['enabled']) && ($row['enabled'] !== null);

	return array(
		'product_id'        => (int)$row['product_id'],
		'sku'               => (string)(int)$row['product_id'],
		'name'              => $found ? (string)$row['name'] : null,
		'short_description' => ($found && $row['short_description'] !== null) ? (string)$row['short_description'] : null,
		'available'         => $found && ((int)$row['enabled'] === 1),
		'added_at'          => api_time($row['added_at']),
		'added_at_unix'     => (int)$row['added_at']
	);

}

function api_wishlist_item_schema() {

	return array(
		'product_id'        => 'integer',
		'sku'               => 'string',
		'name'              => 'string?',
		'short_description' => 'string?',
		'available'         => 'boolean',
		'added_at'          => 'datetime?',
		'added_at_unix'     => 'integer'
	);

}

// A customer's consent record (consent_log, includes/fn/privacy.php): the rows
// of the contact and of the accounts linked to it, newest first by the time of
// the answer, cursor paged by that time and the row. Cookie notice answers are left out; ip and user_agent stay on the
// site.
function api_customers_consents($params) {

	$id = (int)$params['id'];

	api_customer_reachable_or_fail($id, 'contacts.id');

	$before = 0;

	$before_at = 0;

	if (isset($params['cursor']) && $params['cursor'] !== '') {

		$cursor = api_cursor_decode($params['cursor']);

		if ($cursor === null) {

			api_fail(400, 'invalid_cursor', lang('The cursor is not readable. Start the listing again without one.'), 'cursor');

		}

		$before = (int)$cursor['i'];

		$before_at = (int)$cursor['v'];

	}

	$limit = isset($params['limit']) ? (int)$params['limit'] : 50;

	$rows = pg_consent_log_ready() ? api_rows(api_customer_consents_sql($id, $before, $limit + 1, $before_at)) : array();

	$next = null;

	if (count($rows) > $limit) {

		array_pop($rows);

		$last = end($rows);

		$next = api_cursor_encode((int)$last['created_at'], (int)$last['id']);

	}

	$out = array();

	foreach ($rows as $row) {

		$out[] = api_consent_present($row);

	}

	api_ok_list($out, $limit, $next);

}

// The page of a contact's consent rows: its own and its accounts'
// (user.user_contact), newest first, before the row $before answered at
// $before_at (0 for the first page). The order is the one the answer in force is
// read by (pg_consent_log_current()): a row may be written later with an earlier
// time.
function api_customer_consents_sql($contact_id, $before, $rows, $before_at = 0) {

	$contact_id = (int)$contact_id;

	return "SELECT id, created_at, channel, purpose, status, source
		FROM consent_log
		WHERE ((contact_id = '" . $contact_id . "'" . pg_contact_since_sql('consent_log', $contact_id) . ")
				OR ((user_id > 0) AND user_id IN (SELECT user_id FROM user WHERE user_contact = '" . $contact_id . "')))
			AND (channel <> 'cookie')"
		. (((int)$before > 0) ? " AND ((created_at < '" . (int)$before_at . "') OR ((created_at = '" . (int)$before_at . "') AND (id < '" . (int)$before . "')))" : '') . "
		ORDER BY created_at DESC, id DESC
		LIMIT " . max(1, (int)$rows);

}

function api_consent_present($row) {

	return array(
		'id'              => (int)$row['id'],
		'channel'         => (string)$row['channel'],
		'purpose'         => (string)$row['purpose'],
		'status'          => (string)$row['status'],
		'source'          => (string)$row['source'],
		'submission_id'   => pg_consent_log_submission($row['source']) ?: null,
		'created_at'      => api_time($row['created_at']),
		'created_at_unix' => (int)$row['created_at']
	);

}

function api_consent_schema() {

	return array(
		'id'              => 'integer',
		'channel'         => 'string',
		'purpose'         => 'string',
		'status'          => 'string',
		'source'          => 'string',
		'submission_id'   => 'integer?',
		'created_at'      => 'datetime?',
		'created_at_unix' => 'integer'
	);

}

// A customer's store-run subscriptions (includes/fn/subscriptions.php): the
// rows of the accounts linked to the contact (user.user_contact), newest
// first, cursor paged by row.
function api_customers_subscriptions($params) {

	api_subscriptions_open_or_fail();

	$id = (int)$params['id'];

	api_customer_reachable_or_fail($id, 'contacts.id');

	$before = 0;

	if (isset($params['cursor']) && $params['cursor'] !== '') {

		$cursor = api_cursor_decode($params['cursor']);

		if ($cursor === null) {

			api_fail(400, 'invalid_cursor', lang('The cursor is not readable. Start the listing again without one.'), 'cursor');

		}

		$before = (int)$cursor['i'];

	}

	$limit = isset($params['limit']) ? (int)$params['limit'] : 50;

	$rows = pg_subscriptions_ready() ? api_rows(api_customer_subscriptions_sql($id, $before, $limit + 1)) : array();

	$next = null;

	if (count($rows) > $limit) {

		array_pop($rows);

		$last = end($rows);

		$next = api_cursor_encode((int)$last['id'], (int)$last['id']);

	}

	$out = array();

	foreach (api_subscription_rows_skip_ends(pg_subscription_rows_addresses(pg_subscription_rows_price_pending($rows))) as $row) {

		$out[] = api_subscription_present($row, api_subscription_order_data_shown(api_current_scopes()));

	}

	api_ok_list($out, $limit, $next);

}

// The columns a subscription is presented with, the product's name from the
// first order's line (the name it was bought under) or the product, and the
// customer: the account's contact record, the name on the first order and the
// e-mail address the account has now. The card token and
// the payment service's ids are never read here. GET /subscriptions reads
// the same columns (includes/api/resources/subscriptions.php).
function api_customer_subscriptions_select_sql() {

	return "SELECT s.id, s.user_id, s.product_id, s.order_id, o.order_number, s.driver, s.status, s.period, s.amount, s.currency,
			s.next_charge_at, s.retry_count, s.card_last4, s.created_at, s.updated_at, s.cancelled_at, s.ended_at,
			" . pg_subscription_skip_facts_sql() . ",
			" . pg_subscription_product_code_sql() . " AS product_name,
			COALESCE(" . (pg_subscription_line_ready() ? 's.quantity, ' : '') . "oi.quantity) AS line_quantity,
			COALESCE(u.user_contact, 0) AS customer_id,
			TRIM(CONCAT(COALESCE(o.billing_first_name, ''), ' ', COALESCE(o.billing_last_name, ''))) AS customer_name,
			" . pg_subscription_customer_email_sql() . " AS customer_email
		FROM subscriptions AS s
		LEFT JOIN order_items AS oi ON oi.id = s.order_item_id
		LEFT JOIN products AS p ON p.id = s.product_id
		LEFT JOIN orders AS o ON o.id = s.order_id
		LEFT JOIN user AS u ON u.user_id = s.user_id";

}

// The page of a contact's subscriptions before the row $before (0 for the
// first page).
function api_customer_subscriptions_sql($contact_id, $before, $rows) {

	return api_customer_subscriptions_select_sql() . "
		WHERE s.user_id IN (SELECT user_id FROM user WHERE user_contact = '" . (int)$contact_id . "')"
		. (((int)$before > 0) ? " AND (s.id < '" . (int)$before . "')" : '') . "
		ORDER BY s.id DESC
		LIMIT " . max(1, (int)$rows);

}

// Whether a subscription names its buyer and card: the name and e-mail are
// the first order's billing data and the card digits payment data, so the key
// must hold orders:read beside customers:read. The effective scopes already
// carry the owner's ceiling (the e-commerce right, a store that is on).
function api_subscription_order_data_shown($scopes) {

	return api_has_scope($scopes, 'orders:read');

}

// What a skip that stands leaves without access, as skip_ends, read for all
// such rows at once (pg_subscription_skip_ends()).
function api_subscription_rows_skip_ends($rows) {

	$skipped = array_filter($rows, function ($row) {

		return pg_subscription_skip_left_out($row) !== '';

	});

	if (!$skipped) {

		return $rows;

	}

	require_once(PG_FUNCTIONS_DIR . '/includes/fn/subscription_skip_ends.php');

	$ends = pg_subscription_skip_ends($skipped);

	foreach ($skipped as $key => $row) {

		$rows[$key]['skip_ends'] = $ends[(int)$row['id']] ?? array();

	}

	return $rows;

}

// $row: a row of api_customer_subscriptions_select_sql() with price_pending
// (pg_subscription_rows_price_pending()), delivery
// (pg_subscription_rows_addresses()) and skip_ends
// (api_subscription_rows_skip_ends()).
// $order_data: api_subscription_order_data_shown() for the calling key; false
// leaves the order's number and the buyer's name, e-mail, card digits and
// delivery address out.
function api_subscription_present($row, $order_data = false) {

	$order_data = ($order_data === true);

	$told = pg_subscription_price_pending_fields($row);

	return array(
		'id'             => (int)$row['id'],
		'product_id'     => (int)$row['product_id'],
		'product_name'   => (string)$row['product_name'],
		// How many each renewal holds; null when the first order's line is gone.
		'quantity'       => ((int)($row['line_quantity'] ?? 0) > 0) ? (int)$row['line_quantity'] : null,
		'order_id'       => (int)$row['order_id'],
		// The number people know the order by; 0 is an order not completed.
		'order_number'   => ($order_data && ((int)($row['order_number'] ?? 0) > 0)) ? (string)$row['order_number'] : null,
		// The contact record of the account, for GET /customers/{id}; null
		// for an account that is no contact.
		'customer_id'    => ((int)($row['customer_id'] ?? 0) > 0) ? (int)$row['customer_id'] : null,
		'customer_name'  => ($order_data && ((string)($row['customer_name'] ?? '') !== '')) ? (string)$row['customer_name'] : null,
		'customer_email' => ($order_data && ((string)($row['customer_email'] ?? '') !== '')) ? pg_privacy_shown_address($row['customer_email'], 'api') : null,
		'status'         => (string)$row['status'],
		'period'         => (string)$row['period'],
		'amount'         => (int)$row['amount'],
		'currency'       => (string)$row['currency'],
		// The service that charges it: another one once the customer's new
		// card was saved with the service the store uses now.
		'payment_service' => (string)($row['driver'] ?? ''),
		// The stored date outlives the last charge: an ended row, and one
		// cancelled with a payment due, is never charged on it.
		'next_charge_at' => api_time(pg_subscription_operator_next_charge($row)),
		// A price change told but not charged yet, named as the webhooks do.
		'new_amount'     => $told['new_amount'],
		'new_amount_date' => $told['new_amount_date'],
		'new_amount_reason' => $told['new_amount_reason'],
		'retry_count'    => (int)$row['retry_count'],
		'card_last4'     => $order_data ? (string)$row['card_last4'] : null,
		// The day of the delivery left out, until the next charge.
		'skipped_date'   => (pg_subscription_skip_left_out($row) !== '') ? pg_subscription_skip_left_out($row) : null,
		// The last day of the folder access that comes with it, when a skip
		// leaves days without it; the next charge opens it again.
		'access_ends_date' => $row['skip_ends']['access'] ?? null,
		'actions'        => array_values(array_diff(pg_subscription_customer_actions($row), array('update_card'))),
		'delivery_address' => ($order_data && is_array($row['delivery']['address'] ?? null)) ? api_subscription_address_present($row['delivery']) : null,
		'created_at'     => api_time($row['created_at']),
		// What GET /subscriptions?updated_since= compares and pages by.
		'updated_at'     => api_time($row['updated_at'] ?? 0),
		'cancelled_at'   => api_time($row['cancelled_at']),
		'ended_at'       => api_time($row['ended_at'])
	);

}

function api_subscription_schema() {

	return array(
		'id'             => 'integer',
		'product_id'     => 'integer',
		'product_name'   => 'string',
		'quantity'       => 'integer?',
		'order_id'       => 'integer',
		'order_number'   => 'string?',
		'customer_id'    => 'integer?',
		'customer_name'  => 'string?',
		'customer_email' => 'string?',
		'status'         => 'string',
		'period'         => 'string',
		'amount'         => 'integer',
		'currency'       => 'string',
		'payment_service' => 'string',
		'next_charge_at' => 'datetime?',
		'new_amount'     => 'integer?',
		'new_amount_date' => 'date?',
		'new_amount_reason' => 'string?',
		'retry_count'    => 'integer',
		'card_last4'     => 'string?',
		'skipped_date'   => 'date?',
		'access_ends_date' => 'date?',
		'actions'        => 'string[]',
		'delivery_address' => 'SubscriptionAddress?',
		'created_at'     => 'datetime?',
		'updated_at'     => 'datetime?',
		'cancelled_at'   => 'datetime?',
		'ended_at'       => 'datetime?'
	);

}

// The recipient and the place of an address book entry or an order's recipient,
// in the shape of an order's shipments.
function api_subscription_address_place($row) {

	return array(
		'name'      => (string)$row['ship_to_name'],
		'recipient' => array(
			'salutation' => (string)$row['salutation'],
			'first_name' => (string)$row['first_name'],
			'last_name'  => (string)$row['last_name'],
			'company'    => (string)$row['company'],
			'phone'      => (string)$row['phone_number']
		),
		'address'   => array(
			'line_1'   => (string)$row['address_1'],
			'line_2'   => (string)$row['address_2'],
			'district' => (string)($row['district'] ?? ''),
			'city'     => (string)$row['city'],
			'state'    => (string)$row['state'],
			'zip'      => (string)$row['zip_code'],
			'country'  => (string)$row['country']
		)
	);

}

function api_subscription_address_place_schema() {

	return array(
		'name'      => 'string',
		'recipient' => array('salutation' => 'string', 'first_name' => 'string', 'last_name' => 'string', 'company' => 'string', 'phone' => 'string'),
		'address'   => array('line_1' => 'string', 'line_2' => 'string', 'district' => 'string', 'city' => 'string', 'state' => 'string', 'zip' => 'string', 'country' => 'string')
	);

}

// $to: pg_subscription_address_of() with an address.
function api_subscription_address_present($to) {

	return array(
		'source'          => (string)$to['source'],
		'address_book_id' => (int)$to['entry_id'],
		'fell_back'       => !empty($to['fell_back'])
	) + api_subscription_address_place($to['address']);

}

function api_subscription_address_schema() {

	return array('source' => 'string', 'address_book_id' => 'integer', 'fell_back' => 'boolean') + api_subscription_address_place_schema();

}

// What a choice does to the amount (pg_subscription_address_preview()).
function api_subscription_address_amounts($change) {

	$stays = is_array($change) && !empty($change['stays']);

	$new = (is_array($change) && !$stays) ? $change : null;

	return array(
		'new_amount'      => ($new !== null) ? (int)$new['amount'] : null,
		'new_amount_date' => (($new !== null) && ((string)$new['date'] !== '')) ? (string)$new['date'] : null,
		'amount_stays'    => $stays
	);

}

// One entry of a customer's address book, with what the panel's own picker
// shows to choose it by and nothing else of it.
function api_subscription_address_choice_present($entry) {

	pg_widget_load('account');

	$who = pg_trim_letters(trim((string)$entry['first_name'] . ' ' . (string)$entry['last_name']) . ' · ' . (string)$entry['company'], ' ·');

	return array(
		'address_book_id' => (int)$entry['id'],
		'label'           => pg_address_book_label($entry),
		'name'            => $who,
		'line_1'          => (string)$entry['address_1'],
		'line_2'          => (string)$entry['address_2'],
		'city'            => (string)$entry['city'],
		'state'           => (string)$entry['state'],
		'zip'             => (string)$entry['zip_code'],
		'country'         => (string)$entry['country']
	);

}

function api_subscription_address_choice_schema() {

	return array(
		'address_book_id' => 'integer',
		'label'           => 'string',
		'name'            => 'string',
		'line_1'          => 'string',
		'line_2'          => 'string',
		'city'            => 'string',
		'state'           => 'string',
		'zip'             => 'string',
		'country'         => 'string'
	);

}

// What the address move answers, and what its rehearsal says.
function api_subscription_address_change_present($row, $entry_id, $changed, $change) {

	return array(
		'id'              => (int)$row['id'],
		'address_book_id' => (int)$entry_id,
		'changed'         => (bool)$changed,
		'amount'          => (int)$row['amount'],
		'currency'        => (string)$row['currency']
	) + api_subscription_address_amounts($change);

}

function api_subscription_address_change_schema() {

	return array(
		'id'              => 'integer',
		'address_book_id' => 'integer',
		'changed'         => 'boolean',
		'amount'          => 'integer',
		'currency'        => 'string',
		'new_amount'      => 'integer?',
		'new_amount_date' => 'date?',
		'amount_stays'    => 'boolean'
	);

}

// The entries of the customer's address book a subscription can be sent to.
function api_customers_subscriptions_addresses($params) {

	$row = api_customer_subscription_row_or_fail($params);

	$out = array_map('api_subscription_address_choice_present', pg_subscription_address_choosable($row));

	api_ok_list($out, max(1, count($out)), null);

}

// Sends the renewals of a customer's subscription to another address.
function api_customers_subscriptions_address($params) {

	$row = api_customer_subscription_row_or_fail($params);

	$id = (int)$row['id'];

	$entry_id = (int)$params['address_book_id'];

	$code = pg_subscription_address_check($id, $entry_id, null);

	// Nothing is sent for it: said before anything about the entry is.
	if (($entry_id > 0) && !in_array($code, array('not_found', 'closed', 'not_sent'), true)
		&& (pg_subscription_rows_addresses(array($row))[0]['delivery'] === null)) {

		$code = 'pickup';

	}

	if ($code !== '') {

		api_subscription_address_refuse($code);

	}

	$changed = ((int)($row['address_book_id'] ?? 0) !== $entry_id);

	if (api_dry_run_requested()) {

		$entry = ($entry_id > 0) ? api_row("SELECT * FROM address_book WHERE id = '" . $entry_id . "'") : null;

		$change = $changed ? pg_subscription_address_preview($id, $entry) : null;

		api_dry_run_stop('changed', 'subscription_address', api_subscription_address_change_present($row, $entry_id, $changed, $change));

	}

	$answer = pg_subscription_address_set($id, $entry_id, null, api_subscription_move_detail(api_current_app()));

	if (!in_array($answer['result'], array('done', 'unchanged'), true)) {

		api_subscription_address_refuse($answer['result']);

	}

	$changed = ($answer['result'] === 'done');

	api_ok(api_subscription_address_change_present($row, $entry_id, $changed, $changed ? pg_subscription_address_set_change($id, $row['amount'], $answer) : null));

}

// Refuses an address: 404 for a subscription that is gone, 409 for one whose
// address cannot be changed, and one 422 in the same words for every entry
// that cannot be chosen: one that is gone, another customer's, an incomplete
// one and one the product is not delivered to.
function api_subscription_address_refuse($code) {

	if ($code === 'not_found') {

		api_fail_not_found(lang('Subscription'));

	}

	if (in_array($code, array('entry', 'incomplete', 'not_delivered'), true)) {

		api_fail_validation(lang('This address cannot be chosen for the subscription. The addresses a subscription can be sent to, with their numbers, are on the Subscriptions screen of the panel.'), 'address_book_id');

	}

	api_fail(409, 'subscription_move_refused', pg_subscription_address_refusal_text($code));

}

// What a subscription can be changed to: the products the customer is offered
// in My Account, each with its quantities and the fields of its form.
function api_customers_subscriptions_choices($params) {
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/subscription_change_account.php');


	$row = api_customer_subscription_row_or_fail($params);

	$now = pg_subscription_line_ready() ? call_user_func(pg_subscription_change_io()['read'], (int)$row['id']) : null;

	$out = array();

	if (is_array($now) && (pg_subscription_change_refusal($now) === '')) {

		foreach (pg_subscription_change_products($now) as $product) {

			$out[] = api_subscription_choice_present($product, (int)$product['id'] === (int)$now['change_product_id']);

		}

	}

	api_ok_list($out, max(1, count($out)), null);

}

function api_subscription_choice_present($product, $current) {
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/subscription_change_account.php');


	list($least, $most) = pg_subscription_change_quantity_range($product);

	$fields = pg_subscription_change_fields($product);

	$options = pg_subscription_change_options($fields);

	$out = array();

	foreach ($fields as $field) {

		if (in_array((string)$field['type'], array('information', 'file upload'), true)) {

			continue;

		}

		$out[] = array(
			'field_id' => (int)$field['id'],
			'label'    => ((string)$field['label'] !== '') ? (string)$field['label'] : (string)$field['name'],
			'type'     => (string)$field['type'],
			'required' => !empty($field['required']),
			'multiple' => !empty($field['multiple']) || ((string)$field['type'] === 'check box'),
			'options'  => array_column(isset($options[(int)$field['id']]) ? $options[(int)$field['id']] : array(), 'value')
		);

	}

	return array(
		'product_id'      => (int)$product['id'],
		'product_name'    => pg_product_store_name($product['short_description'], $product['name']),
		'current'         => (bool)$current,
		'quantity_min'    => (int)$least,
		'quantity_max'    => (int)$most,
		'answers_by_unit' => ((int)$product['form'] === 1) && ((string)$product['form_quantity_type'] === 'One Form per Quantity'),
		'answer_fields'   => $out
	);

}

function api_subscription_choice_schema() {

	return array(
		'product_id'      => 'integer',
		'product_name'    => 'string',
		'current'         => 'boolean',
		'quantity_min'    => 'integer',
		'quantity_max'    => 'integer',
		'answers_by_unit' => 'boolean',
		'answer_fields'   => 'SubscriptionChoiceField[]'
	);

}

function api_subscription_choice_field_schema() {

	return array(
		'field_id' => 'integer',
		'label'    => 'string',
		'type'     => 'string',
		'required' => 'boolean',
		'multiple' => 'boolean',
		'options'  => 'string[]'
	);

}

// Changes the product, the quantity or the form answers from the next charge
// on. The rules, the amount and the write are those of the Subscriptions
// screen, an amount that goes up told two weeks ahead included.
function api_customers_subscriptions_change($params) {

	require_once(PG_FUNCTIONS_DIR . '/includes/fn/subscription_change_shop.php');

	$row = api_customer_subscription_row_or_fail($params);

	if (!isset($params['product_id']) && !isset($params['quantity']) && !isset($params['answers'])) {

		api_fail_validation(lang('Send at least one of product_id, quantity and answers.'));

	}

	$plan = pg_subscription_change_shop_plan((int)$row['id'], (int)($params['product_id'] ?? 0), (int)($params['quantity'] ?? 0), $params['answers'] ?? null);

	if (!in_array($plan['result'], array('', 'same'), true)) {

		api_subscription_change_refuse($plan['result'], $plan['errors']);

	}

	$seen = api_subscription_change_present($plan, true);

	// Another amount, day or subscription than the caller looked at is a
	// question to ask again, never a change.
	if ((isset($params['state']) && ((string)$params['state'] !== '') && ((string)$params['state'] !== $plan['post']['state']))
		|| (isset($params['amount']) && ((int)$params['amount'] !== (int)($seen['new_amount'] ?? $seen['amount'])))
		|| (isset($params['date']) && ((string)$params['date'] !== '') && ((string)$params['date'] !== $plan['post']['day']))) {

		api_subscription_change_refuse('amount', array(pg_subscription_change_refusal_text('amount')));

	}

	$changed = ($plan['result'] === '');

	api_dry_run_stop('changed', 'subscription_change', api_subscription_change_present($plan, $changed));

	if ($changed) {

		$saved = pg_subscription_change_posted(null, (int)$row['id'], $plan['post'], api_subscription_move_detail(api_current_app()));

		$changed = ($saved['result'] === 'done');

		if (!$changed && ($saved['result'] !== 'same')) {

			api_subscription_change_refuse($saved['result'], $saved['errors']);

		}

	}

	api_ok(api_subscription_change_present($plan, $changed));

}

function api_subscription_change_refuse($code, $errors) {

	$fields = array('product' => 'product_id', 'currency' => 'product_id', 'quantity' => 'quantity', 'stock' => 'quantity', 'answers' => 'answers');

	if ($code === 'not_found') {

		api_fail_not_found(lang('Subscription'));

	}

	if (isset($fields[$code])) {

		api_fail_validation(implode(' ', $errors), $fields[$code]);

	}

	api_fail(409, 'subscription_move_refused', implode(' ', $errors));

}

// What the change answers, and what its rehearsal says.
function api_subscription_change_present($plan, $changed) {

	$effect = $plan['effect'];

	return array(
		'id'              => (int)$plan['row']['id'],
		'product_id'      => (int)$plan['product']['id'],
		'product_name'    => pg_product_store_name($plan['product']['short_description'], $plan['product']['name']),
		'quantity'        => (int)$plan['quantity'],
		'changed'         => (bool)$changed,
		// A paused one whose day has passed has none until it is resumed.
		'next_charge_at'  => api_time(pg_subscription_operator_next_charge($plan['row'])),
		'amount'          => (int)$effect['until'],
		'currency'        => (string)$plan['row']['currency'],
		'new_amount'      => ($effect['from'] > 0) ? (int)$effect['amount'] : null,
		'new_amount_date' => ($effect['from'] > 0) ? date('Y-m-d', $effect['from']) : null,
		'amount_stays'    => (bool)$effect['ends'],
		'told_before'     => array_map(function($step) {
			return array('amount' => (int)$step['amount'], 'date' => (string)$step['date']);
		}, $effect['steps']),
		'state'           => (string)$plan['post']['state']
	);

}

function api_subscription_change_schema() {

	return array(
		'id'              => 'integer',
		'product_id'      => 'integer',
		'product_name'    => 'string',
		'quantity'        => 'integer',
		'changed'         => 'boolean',
		'next_charge_at'  => 'datetime?',
		'amount'          => 'integer',
		'currency'        => 'string',
		'new_amount'      => 'integer?',
		'new_amount_date' => 'date?',
		'amount_stays'    => 'boolean',
		'told_before'     => 'SubscriptionToldAmount[]',
		'state'           => 'string'
	);

}

function api_subscription_told_amount_schema() {

	return array(
		'amount' => 'integer',
		'date'   => 'date'
	);

}

// Each move rehearses with X-Dry-Run: everything above the stop is the real
// call's checks.
function api_customers_subscriptions_pause($params) {

	$row = api_customer_subscription_move_check($params, 'pause');

	api_dry_run_stop('paused', 'subscription', array('id' => (int)$row['id'], 'status' => 'paused'));

	api_customer_subscription_move($row, 'pause');

}

function api_customers_subscriptions_resume($params) {

	$row = api_customer_subscription_move_check($params, 'resume');

	api_dry_run_stop('resumed', 'subscription', array('id' => (int)$row['id'], 'status' => 'active'));

	api_customer_subscription_move($row, 'resume');

}

function api_customers_subscriptions_skip($params) {

	$row = api_customer_subscription_move_check($params, 'skip');
	api_customer_subscription_day_or_fail($row, 'skip', $params['date'] ?? null);

	require_once(PG_FUNCTIONS_DIR . '/includes/fn/subscription_skip_ends.php');

	api_dry_run_stop('skipped', 'subscription', array(
		'id' => (int)$row['id'],
		'next_charge_at' => api_time(pg_subscription_skip_date($row)),
		'access_ends_date' => pg_subscription_skip_ends(array($row))[(int)$row['id']]['access'] ?? null
	));

	api_customer_subscription_move($row, 'skip');

}

function api_customers_subscriptions_unskip($params) {

	$row = api_customer_subscription_move_check($params, 'unskip');
	api_customer_subscription_day_or_fail($row, 'unskip', $params['date'] ?? null);

	api_dry_run_stop('unskipped', 'subscription', array('id' => (int)$row['id'], 'next_charge_at' => api_time(pg_subscription_skip_back_date($row))));

	api_customer_subscription_move($row, 'unskip');

}

// Refuses a skip or its take back asked for another day than the row's: a
// charge or another move came after the caller read it. No day is no question.
function api_customer_subscription_day_or_fail($row, $action, $day) {

	if (($day !== null) && ($day !== '') && !pg_subscription_skip_shown_fits($row, $action, $day)) {

		api_fail(409, 'subscription_move_refused', lang('The subscription changed meanwhile. Look at it again and retry.'));

	}

}

function api_customers_subscriptions_cancel($params) {

	$row = api_customer_subscription_move_check($params, 'cancel');

	api_dry_run_stop('cancelled', 'subscription', array('id' => (int)$row['id'], 'status' => 'cancelled'));

	api_customer_subscription_move($row, 'cancel');

}

// The line the subscription's history keeps for a move made through the API:
// the application, as the operator's screen names its user.
function api_subscription_move_detail($app) {

	$suffix = ' (#' . (int)($app['id'] ?? 0) . ')';

	$name = trim((string)($app['name'] ?? ''));

	return 'api: ' . ltrim(mb_substr($name, 0, 255 - 5 - mb_strlen($suffix)) . $suffix);

}

// The Subscriptions screen is the store's, so the application's owner has to
// open it. Every route that reads or changes a subscription asks this before a
// row is read, a dry run too.
function api_subscriptions_open_or_fail() {

	if (!api_owner_opens_subscriptions(api_current_app()['owner'])) {

		api_fail_scope('orders:write');

	}

}

// A subscription of the customer named in the path, for an owner who opens the
// Subscriptions screen and under the customers row rule, or 404.
function api_customer_subscription_row_or_fail($params) {

	api_subscriptions_open_or_fail();

	$id = (int)$params['id'];

	api_customer_reachable_or_fail($id, 'contacts.id');

	$row = pg_subscriptions_ready()
		? api_row(pg_subscription_with_skip_facts_sql((int)$params['subscription_id']) . "
				AND s.user_id IN (SELECT user_id FROM user WHERE user_contact = '" . $id . "')
			LIMIT 1")
		: null;

	if ($row === null) {

		api_fail_not_found(lang('Subscription'));

	}

	return $row;

}

// Pause, resume, skip, its take back or cancel at the period's end: the moves
// the customer has in My Account, under the same status rules. Answers the row, or refuses with
// 404 (not this customer's subscription) or 409.
function api_customer_subscription_move_check($params, $action) {

	$row = api_customer_subscription_row_or_fail($params);

	$refusal = pg_subscription_operator_refusal($row, $action);

	if ($refusal !== '') {

		api_fail(409, 'subscription_move_refused', $refusal);

	}

	return $row;

}

// Makes the checked move through the shared one (pg_subscription_store_move()),
// so the event, the mail and the webhook are those of My Account, and answers
// the row as it stands.
function api_customer_subscription_move($row, $action) {

	if (!pg_subscription_store_move($row, $action, api_subscription_move_detail(api_current_app()), pg_subscription_customer_io())) {

		api_fail(409, 'subscription_move_refused', lang('The subscription changed meanwhile. Look at it again and retry.'));

	}

	$rows = api_subscription_rows_skip_ends(pg_subscription_rows_addresses(pg_subscription_rows_price_pending(api_rows(api_customer_subscriptions_select_sql() . " WHERE s.id = '" . (int)$row['id'] . "' LIMIT 1"))));

	api_ok(api_subscription_present($rows[0], api_subscription_order_data_shown(api_current_scopes())));

}

// What api_customer_present() returns, declared for the OpenAPI document.
//
// Every column but the id may be null: a contact is created with what is known
// of the person - an e-mail address alone from the e-mail preferences page, a
// name alone from POST /customers - and the columns nobody wrote stay NULL.
// phone is null when none of the three is filled in.
function api_customer_schema() {

	return array(
		'id'         => 'integer',
		'member_id'  => 'string?',
		'salutation' => 'string?',
		'first_name' => 'string?',
		'last_name'  => 'string?',
		'email'      => 'string?',
		'opt_in'     => 'boolean',
		'opt_in_unasked' => 'boolean',
		'company'    => 'string?',
		'title'      => 'string?',
		'phone'      => 'string?',
		'address'    => array(
			'line_1'  => 'string?',
			'line_2'  => 'string?',
			'city'    => 'string?',
			'state'   => 'string?',
			'zip'     => 'string?',
			'country' => 'string?'
		),
		'lead_source' => 'string?',
		'email_suppressed' => 'boolean',
		'interest_score' => 'integer?',
		'topics' => 'string[]',
		'affiliate' => 'CustomerAffiliate?',
		'tax_exemptions' => 'CustomerTaxExemption[]'
	);

}

// What a create answers with: the customer, and the group it was filed in
// (api_customer_create_group_or_fail()), null for none. Only the create says
// it: a customer may be in several groups later. Pure.
function api_customer_created_present($customer, $group) {

	return $customer + array('contact_group_id' => ($group !== null) ? (int)$group['id'] : null);

}

function api_customer_created_schema() {

	return api_customer_schema() + array('contact_group_id' => 'integer?');

}

// The columns a write may set, by the name the endpoint uses for them. The read
// side presents one phone from three columns and the business address as "the"
// address, so the write side puts them back where they came from.
function api_customer_writable() {

	return array(
		'salutation'  => 'salutation',
		'first_name'  => 'first_name',
		'last_name'   => 'last_name',
		'company'     => 'company',
		'title'       => 'title',
		'email'       => 'email_address',
		'phone'       => 'mobile_phone',
		'address_1'   => 'business_address_1',
		'address_2'   => 'business_address_2',
		'city'        => 'business_city',
		'state'       => 'business_state',
		'zip'         => 'business_zip_code',
		'country'     => 'business_country',
		'description' => 'description'
	);

}

// The lead source a write would store, checked against the store's referral
// sources: null when lead_source was not sent, otherwise the check's answer
// (pg_contact_lead_source_check()). $current is the record's stored value, ''
// for a new one, so an old free text the record holds is kept as it is.
function api_customer_lead_source($params, array $sources, $current) {

	if (!array_key_exists('lead_source', $params)) {

		return null;

	}

	return pg_contact_lead_source_check($params['lead_source'], $sources, $current);

}

// The SET list both writes are built from, plus the e-mail and lead source
// checks. $lead_source_current is the record's stored lead source ('' on
// create).
function api_customer_set_clauses($params, $lead_source_current = '') {

	$set = array();

	foreach (api_customer_writable() as $name => $column) {

		if (!isset($params[$name])) {

			continue;

		}

		$value = trim((string)$params[$name]);

		if ($name === 'phone') {

			require_once(PG_FUNCTIONS_DIR . '/includes/fn/contact_identity.php');

			$value = pg_contact_phone_text($value);

		}

		if (($name === 'email') && ($value !== '') && !validate_email_address($value)) {

			api_fail_validation(lang('That is not an e-mail address.'), 'email');

		}

		if ($column === 'company') {

			api_fail_text_too_long($name, $value, pg_contact_company_length());

		} elseif ($column === 'business_zip_code') {

			api_fail_text_too_long($name, $value, pg_contact_postcode_length());

		}

		$set[] = $column . " = '" . escape($value) . "'";

	}

	// The referral sources are read only when a lead source was sent.
	$lead_source = array_key_exists('lead_source', $params)
		? api_customer_lead_source($params, pg_referral_sources(), $lead_source_current)
		: null;

	if ($lead_source !== null) {

		if ($lead_source['error'] !== '') {

			api_fail_validation($lead_source['error'], 'lead_source');

		}

		$set[] = "lead_source = '" . escape($lead_source['value']) . "'";

	}

	// Consent, and only when the caller says so. It is stored as the person's
	// own flag rather than as a subscription to a group, because a group is a
	// decision an operator makes in front of the record.
	$opt_in = api_customer_opt_in_sent($params);

	if ($opt_in !== null) {

		$set[] = "opt_in = '" . $opt_in . "'" . pg_contact_answered_sql();

	}

	return $set;

}

// The opt-in flag a write stores, '1' or '0', or null when opt_in was not
// sent. Pure.
function api_customer_opt_in_sent($params) {

	if (!isset($params['opt_in'])) {

		return null;

	}

	return ((int)$params['opt_in'] === 1) ? '1' : '0';

}

// Gives the other contacts of the address the opt-in status just written to
// one of them, as the contact screens do (pg_contact_form_sync_opt_in()): the
// campaigns read the flag per record, so an opt-out left on one record only
// would still be mailed through another. Nothing without an address or an
// opt-in sent ($opt_in null).
function api_customer_sync_opt_in($contact_id, $email, $opt_in) {

	$email = trim((string)$email);

	if (($email === '') || ($opt_in === null)) {

		return;

	}

	$audit_before = pg_audit_fetch_by('contacts', 'email_address', $email);

	unset($audit_before[(int)$contact_id]);

	if (empty($audit_before)) {

		return;

	}

	api_exec("UPDATE contacts SET opt_in = '" . (($opt_in === '1') ? '1' : '0') . "'" . pg_contact_answered_sql() . "
		WHERE (" . pg_email_address_sql('email_address', $email) . ") AND (id <> '" . (int)$contact_id . "')");

	pg_audit_record_many('update', 'contacts', $audit_before);

}

// Keeps the opt-in an application sent in the consent log, with the address
// (includes/fn/consent_staff.php). Nothing when none was sent ($opt_in null).
function api_customer_log_opt_in($contact_id, $email, $opt_in) {

	if ($opt_in === null) {

		return;

	}

	require_once(PG_FUNCTIONS_DIR . '/includes/fn/consent_staff.php');

	pg_consent_log_staff($contact_id, $email, $opt_in === '1');

}

function api_customers_create($params) {

	$app = api_current_app();

	$set = api_customer_set_clauses($params);

	$exemptions = api_customer_exemptions_sent($params);

	// A record that says nobody is not a customer, it is an empty row somebody
	// has to clean up later. The rule is the contact screens' and the
	// Workspace's own: a phone number alone is enough.
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/contact_identity.php');

	$columns = array();

	foreach (api_customer_writable() as $name => $column) {

		$columns[$column] = isset($params[$name]) ? $params[$name] : '';

	}

	if (!pg_contact_identified($columns)) {

		api_fail_validation(pg_contact_identity_message());

	}

	$group = api_customer_create_group_or_fail($app['owner'], isset($params['contact_group_id']) ? $params['contact_group_id'] : 0);

	// Who made it and when, the same stamp the panel's own screen leaves.
	$set[] = "user = '" . (int)$app['owner']['id'] . "'";

	$set[] = "timestamp = '" . time() . "'";

	// No opt_in sent: nobody was asked, so the customer is neither subscribed
	// nor a refusal of its address.
	$asked = (api_customer_opt_in_sent($params) !== null);

	if (!$asked) {

		$set[] = pg_contact_opt_in_sql(false, true, 0);

	}

	api_dry_run_stop('created', 'customer', array('fields' => count($set)));

	require_once(PG_FUNCTIONS_DIR . '/includes/fn/contact_number.php');

	$id = pg_contact_insert(implode(', ', $set));

	api_customer_sync_opt_in($id, isset($params['email']) ? $params['email'] : '', api_customer_opt_in_sent($params));

	// An address without an opt_in: one its contacts opted out stays so. The
	// 0 the customer itself starts with is no opt-out.
	$refused = false;

	if (!$asked && isset($params['email'])) {

		require_once(PG_FUNCTIONS_DIR . '/includes/fn/email_address_moved.php');

		$refused = pg_email_keep_opt_out($id, (string)$params['email'], false, false, false);

	}

	pg_audit_record('create', 'contacts', $id);

	if ($exemptions) {

		pg_tax_exemptions_replace($id, $exemptions, $app['owner']['id']);

	}

	if ($group !== null) {

		api_exec("INSERT INTO contacts_contact_groups_xref (contact_id, contact_group_id) VALUES ('" . $id . "', '" . (int)$group['id'] . "')");

		// The list's choice is the opt_in that was sent. Without one no row is
		// written, since a 0 would stand as the person's refusal of the list,
		// but a list another contact of the address left stays left.
		if (((int)$group['email_subscription'] === 1) && !$asked) {

			pg_contact_import_keep_list_opt_outs($id, isset($params['email']) ? $params['email'] : '', array((int)$group['id']));

		} elseif ((int)$group['email_subscription'] === 1) {

			api_exec("INSERT INTO opt_in (contact_id, contact_group_id, opt_in)
				VALUES ('" . $id . "', '" . (int)$group['id'] . "', '" . (!empty($params['opt_in']) ? '1' : '0') . "')");

		}

		pg_announce_contact_group_members((int)$group['id'], array($id), array(), $group['name']);

	}

	log_activity(lang(array(
		'string' => 'Customer ({var:1}) was created through the API by the application {var:2} (key {var:3}).',
		'vars'   => array($id, $app['name'], $app['api_key'])
	)), $app['owner']['username']);

	$row = api_row(api_customer_select() . " WHERE contacts.id = '" . $id . "' LIMIT 1");

	pg_announce('customer.created', array(
		'id'    => $id,
		'email' => isset($params['email']) ? trim((string)$params['email']) : ''
	), array('listeners' => false));

	// The answer goes to the consent log, whose event follows the customer's.
	if ($asked || $refused) {

		api_customer_log_opt_in($id, isset($params['email']) ? $params['email'] : '', $asked ? api_customer_opt_in_sent($params) : '0');

	}

	api_ok(api_customer_created_present(api_customer_present(api_customer_rows_exemptions(array($row))[0]), $group), 201);

}

// The group a create files the customer in, loaded, or null for none; a create
// that cannot be filed where its owner reaches it stops here, before a dry run
// reports success.
function api_customer_create_group_or_fail($owner, $sent) {

	require_once(dirname(__FILE__) . '/contact_groups.php');

	$own = array();

	if ((int)$owner['role'] >= 3) {

		foreach (api_rows("SELECT users_contact_groups_xref.contact_group_id FROM users_contact_groups_xref
			INNER JOIN contact_groups ON contact_groups.id = users_contact_groups_xref.contact_group_id
			WHERE users_contact_groups_xref.user_id = '" . (int)$owner['id'] . "'") as $row) {

			$own[] = (int)$row['contact_group_id'];

		}

	}

	$choice = api_customer_create_group($owner['role'], $own, $sent);

	if ($choice === 'choose') {

		api_fail_validation(lang('Send contact_group_id: the owner of this application reaches customers only through the contact groups given to it, and it has more than one.'), 'contact_group_id');

	}

	if ($choice === 'no_group') {

		api_fail_validation(lang('The owner of this application has no contact group to file a customer in, so it could not open the customer again.'), 'contact_group_id');

	}

	if ($choice === 0) {

		return null;

	}

	$group = ($choice === 'not_found') ? null : api_row("SELECT id, name, email_subscription FROM contact_groups WHERE id = '" . (int)$choice . "' LIMIT 1");

	if ($group === null) {

		api_fail_validation(lang(array(
			'string' => 'There is no contact group with the id {var:1}.',
			'vars'   => array((int)$sent)
		)), 'contact_group_id');

	}

	api_contact_group_hand_or_fail($group['id']);

	return $group;

}

function api_customers_update($params) {

	$id = (int)$params['id'];

	$existing = api_customer_reachable_or_fail($id, 'contacts.id, contacts.lead_source, contacts.email_address');

	$app = api_current_app();

	$set = api_customer_set_clauses($params, (string)$existing['lead_source']);

	$exemptions = api_customer_exemptions_sent($params);

	if (empty($set) && ($exemptions === null)) {

		api_fail_validation(lang('No writable field was sent.'));

	}

	$set[] = "timestamp = '" . time() . "'";

	api_dry_run_stop('updated', 'customer', array('id' => $id, 'fields' => count($set)));

	$audit_before = pg_audit_fetch('contacts', $id);

	api_exec("UPDATE contacts SET " . implode(', ', $set) . " WHERE id = '" . $id . "' LIMIT 1");

	pg_audit_record('update', 'contacts', $id, $audit_before);

	pg_contact_left_behind(array($id => $audit_before));

	if ($exemptions !== null) {

		pg_tax_exemptions_replace($id, $exemptions, $app['owner']['id']);

	}

	// The account's carts and coming bookings take the new details.
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/contact_details_moved.php');
	pg_contact_details_moved($id, $audit_before);

	$email = (string)api_value("SELECT email_address FROM contacts WHERE id = '" . $id . "' LIMIT 1");

	api_customer_sync_opt_in($id, $email, api_customer_opt_in_sent($params));

	api_customer_log_opt_in($id, $email, api_customer_opt_in_sent($params));

	require_once(PG_FUNCTIONS_DIR . '/includes/fn/email_address_moved.php');

	// A new address without an opt_in: one its contacts opted out stays so.
	if ((api_customer_opt_in_sent($params) === null) && pg_email_given($existing['email_address'], $email)) {

		pg_email_keep_opt_out($id, $email);

	}

	pg_email_move_waiting_mail($existing['email_address'], $email);

	log_activity(lang(array(
		'string' => 'Customer ({var:1}) was changed through the API by the application {var:2} (key {var:3}).',
		'vars'   => array($id, $app['name'], $app['api_key'])
	)), $app['owner']['username']);

	$row = api_row(api_customer_select() . " WHERE contacts.id = '" . $id . "' LIMIT 1");

	pg_announce('customer.updated', array(
		'id'    => $id,
		'email' => (string)$row['email_address']
	), array('listeners' => false));

	api_ok(api_customer_present(api_customer_rows_exemptions(array($row))[0]));

}

// Removing a customer record.
//
// The address-book record and what hangs off it - its contact groups, its
// opt-in rows and its tax exemption certificates - as the contact screen
// deletes them.
//
// Three records are refused, as the panel refuses them. A contact that is a
// user account's own is the name and address of somebody who signs in, and the
// account would be left without them. A contact linked to an ERP account
// carries the ledger's name for that account. A contact whose finished order
// has no invoice yet is the buyer the invoice is made out to. All are decisions
// an operator makes while looking at the person, so the API says which one it
// is and stops.
//
// Orders keep their own copy of the billing and shipping details, so an order
// placed by this customer stays complete; its contact_id points at nothing
// afterwards, which is what the panel's delete leaves as well. So stay the
// forms they submitted, their site chats and the line in the audit trail: an
// erasure request is finished in the panel, under Personal data erasure.
function api_customers_delete($params) {

	$app = api_current_app();

	$id = (int)$params['id'];

	$existing = api_customer_reachable_or_fail($id, 'contacts.id, contacts.email_address');

	// The panel's rule (pg_contact_delete_refusals()): a user account's own
	// contact, one an ERP account is linked to, or one whose order waits for
	// its invoice, stays. The order is named to who reads orders.
	$refusals = pg_contact_delete_refusals(array($id));

	if (isset($refusals[$id]) && ($refusals[$id]['reason'] === 'account')) {

		api_fail(409, 'customer_has_account', lang('This contact belongs to a user account and is not deleted through the API.'));

	}

	if (isset($refusals[$id]) && ($refusals[$id]['reason'] === 'order')) {

		api_fail(409, 'customer_has_order_to_invoice', pg_contact_delete_refusal_text($refusals[$id], api_has_scope(api_current_scopes(), 'orders:read')));

	}

	if (isset($refusals[$id])) {

		api_fail(409, 'customer_has_erp_account', lang('This contact is linked to an ERP account and is not deleted through the API.'));

	}

	api_dry_run_stop('deleted', 'customer', array('id' => $id));

	$audit_before = pg_audit_fetch('contacts', $id);

	api_exec("DELETE FROM contacts WHERE id = '" . $id . "' LIMIT 1");

	pg_audit_record('delete', 'contacts', $id, $audit_before);

	pg_contact_left_behind(array($id => $audit_before));

	api_exec("DELETE FROM contacts_contact_groups_xref WHERE contact_id = '" . $id . "'");

	api_exec("DELETE FROM opt_in WHERE contact_id = '" . $id . "'");

	pg_tax_exemptions_contact_deleted(array($id));

	log_activity(lang(array(
		'string' => 'Customer ({var:1}) was deleted through the API by the application {var:2} (key {var:3}).',
		'vars'   => array($id, $app['name'], $app['api_key'])
	)), $app['owner']['username']);

	pg_announce('customer.deleted', array(
		'id'    => $id,
		'email' => (string)$existing['email_address']
	), array('listeners' => false));

	api_ok(array('id' => $id, 'deleted' => true));

}

// "Allow again" on the suppressed badge of the contact card: lifts the block
// on the customer's stored address through the screen's own call
// (pg_mail_bounce_allow_contact()), which reads the address from the contact
// and writes the activity line. An address that is not suppressed is refused,
// so a rehearsal says whether the real call would lift anything.
function api_customers_allow_mail($params) {

	$id = (int)$params['id'];

	$row = api_customer_reachable_or_fail($id, 'contacts.id, contacts.email_address, ' . api_customer_suppressed_sql(pg_mail_bounces_ready(), pg_mail_bounce_idn_aliases()) . ' AS email_suppressed');

	$refusal = api_customer_allow_mail_refusal($row);

	if ($refusal !== '') {

		api_fail(409, $refusal, lang('No block stops e-mail to this customer\'s address.'));

	}

	api_dry_run_stop('allowed', 'customer', array('id' => $id, 'email_suppressed' => false));

	if (!pg_mail_bounce_allow_contact($id)) {

		api_fail(409, 'email_not_suppressed', lang('No block stops e-mail to this customer\'s address.'));

	}

	$row = api_row(api_customer_select() . " WHERE contacts.id = '" . $id . "' LIMIT 1");

	if ($row === null) {

		api_fail_not_found(lang('Customer'));

	}

	api_ok(api_customer_present(api_customer_rows_exemptions(array($row))[0]));

}

// Why the block cannot be lifted, '' when it can: a customer with no address,
// or an address nothing suppresses. Pure.
function api_customer_allow_mail_refusal($row) {

	if (trim((string)($row['email_address'] ?? '')) === '' || empty($row['email_suppressed'])) {

		return 'email_not_suppressed';

	}

	return '';

}
