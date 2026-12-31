<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * ERP - the handlers behind the module's API routes, and the shapes they
 * answer with.
 *
 * Reading goes straight to the tables the panel screens read; writing goes
 * through the same functions the screens call (erp_account_save(),
 * erp_post_receipt()), so an application cannot record anything an operator
 * could not, and everything it records announces itself the same way.
 *
 * Every presenter has its schema function beside it, one line per field: the
 * OpenAPI document is generated from the schema, and a field the presenter
 * adds without a line there is a field no client can see.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_API_ENTRY') && !defined('PG_API_PANEL') && !defined('PG_INIT_LOADED')) {
    exit;
}

require_once(dirname(dirname(__FILE__)) . '/api/list_order.php');
require_once(dirname(dirname(__FILE__)) . '/api/record_numbers.php');
require_once(dirname(dirname(__FILE__)) . '/fn/erp_settled.php');

/* ---------------------------------------------------------------------------
   Shared
   --------------------------------------------------------------------------- */

/**
 * A DATE column on the wire: null for the empty date.
 *
 * @param string $value
 * @return string|null
 */
function erp_api_date($value)
{
    $value = (string) $value;

    return (($value === '') || ($value === '0000-00-00')) ? null : $value;
}

/**
 * A unix moment as the day it falls on, for the DATE columns the filters hit.
 *
 * @param int $unix
 * @return string  Y-m-d
 */
function erp_api_day($unix)
{
    return date('Y-m-d', (int) $unix);
}

/**
 * One page of rows, walked on (sort column, id).
 *
 * @param string $select      Everything up to and including FROM ... JOIN ...
 * @param array  $where       Conditions without the cursor
 * @param string $sort        Column the cursor walks, '' to walk the id alone
 * @param string $id_column   The id column, table-qualified
 * @param array  $params      limit, cursor, include_count
 * @param string $count_from  FROM ... for the count, when it differs from $select's
 * @param bool   $descending  Walk the newest first (a list declaring sort=newest)
 * @return array ['rows' => array, 'next_cursor' => string|null, 'total' => int|null, 'limit' => int]
 */
function erp_api_page($select, $where, $sort, $id_column, $params, $count_from, $descending = false)
{
    $limit = isset($params['limit']) ? (int) $params['limit'] : 50;
    $cursor = api_list_cursor($params, $descending);

    $paged = $where;

    if ($cursor !== null) {
        $paged[] = api_list_keyset_sql($sort, $id_column, $cursor, $descending);
    }

    $order = api_list_order_sql($sort, $id_column, $descending);

    $rows = (array) db_items($select
        . (empty($paged) ? '' : ' WHERE ' . implode(' AND ', $paged))
        . " ORDER BY " . $order . " LIMIT " . ($limit + 1));

    $has_more = (count($rows) > $limit);

    if ($has_more) {
        array_pop($rows);
    }

    $next_cursor = null;

    if ($has_more && !empty($rows)) {
        $last = $rows[count($rows) - 1];
        $next_cursor = api_list_cursor_encode(($sort === '') ? 0 : (int) $last['_sort'], (int) $last['id'], $descending);
    }

    $total = null;

    if (!empty($params['include_count'])) {
        $total = (int) db_value("SELECT COUNT(*) " . $count_from
            . (empty($where) ? '' : ' WHERE ' . implode(' AND ', $where)));
    }

    return array('rows' => $rows, 'next_cursor' => $next_cursor, 'total' => $total, 'limit' => $limit);
}

/**
 * The application owner as the ERP sees them: id, username and whether they
 * hold the cash right, from the owner the API loaded for this request.
 *
 * @return array ['id' => int, 'username' => string, 'cash' => bool]
 */
function erp_api_owner()
{
    static $owner = null;

    if ($owner === null) {
        $app = api_current_app();
        $owner = erp_api_owner_from($app['owner'] ?? array());
    }

    return $owner;
}

/**
 * The ERP's view of an owner row as api_load_owner() builds it. That row
 * already carries every permission column, so the cash right is its
 * manage_erp_cash key; role < 3 holds it regardless.
 *
 * @param array $owner
 * @return array ['id' => int, 'username' => string, 'cash' => bool]
 */
function erp_api_owner_from(array $owner)
{
    $role = (int) ($owner['role'] ?? 9);

    return array(
        'id' => (int) ($owner['id'] ?? 0),
        'username' => (string) ($owner['username'] ?? ''),
        'cash' => ($role < 3) || ((int) ($owner['manage_erp_cash'] ?? 0) === 1),
    );
}

/**
 * The line the panel's own screens leave in the activity log for a write.
 *
 * @param string $what  Translated sentence
 */
function erp_api_log($what)
{
    $app = api_current_app();

    if (function_exists('log_activity')) {
        log_activity($what . ' (' . lang('API') . ': ' . (string) ($app['name'] ?? '') . ', ' . (string) ($app['api_key'] ?? '') . ')',
            (string) ($app['owner']['username'] ?? ''));
    }
}

/* ---------------------------------------------------------------------------
   Accounts
   --------------------------------------------------------------------------- */

/**
 * @param array $owner  whose contacts may be read: the calling application's
 *                      owner, or the person who asked the assistant
 * @return string
 */
function erp_api_account_select($owner)
{
    return "SELECT a.*, " . erp_api_account_contact_email_sql((array) api_current_scopes(), (array) $owner) . " AS contact_email, a.updated_at AS _sort" . erp_credit_held_select('a') . " FROM erp_accounts a";
}

/**
 * The linked contact's e-mail address, for a key that could read it as a
 * customer: customers:read, and a contact the owner may open
 * (api_customer_owner_filter()). NULL otherwise and without a contact. Pure.
 *
 * @param array $scopes  api_current_scopes()
 * @param array $owner   id, role
 * @return string  SQL over erp_accounts a
 */
function erp_api_account_contact_email_sql(array $scopes, array $owner)
{
    if (!api_has_scope($scopes, 'customers:read')) {
        return 'NULL';
    }

    return "(SELECT COALESCE(c.email_address, '') FROM contacts c WHERE c.id = a.contact_id AND c.erp_account_id = a.id"
        . (((int) ($owner['role'] ?? 9) < 3) ? '' : ' AND ' . pg_contact_owner_sql((int) ($owner['id'] ?? 0), 'c.id')) . ")";
}

/**
 * What an account owes in its own currency. The stored balance_fc counts only
 * the movements made in that currency; for an account kept in the home
 * currency the ledger's balance is that figure, whatever its money came in.
 * Pure.
 *
 * @param array  $row   erp_accounts row (currency, balance, balance_fc)
 * @param string $base  erp_base_currency()
 * @return int  Kurus, signed
 */
function erp_api_account_balance_fc($row, $base)
{
    $currency = strtoupper(trim((string) $row['currency']));

    return (int) ((($currency === '') || ($currency === $base)) ? $row['balance'] : $row['balance_fc']);
}

/**
 * The accounts with_balance asks for: a balance, or for one kept in another
 * currency an own-currency figure beside a zero balance. Pure.
 *
 * @param string $base  erp_base_currency()
 * @return string
 */
function erp_api_accounts_with_balance_sql($base)
{
    return "(a.balance <> 0 OR (a.balance_fc <> 0 AND a.currency NOT IN ('', '" . escape($base) . "')))";
}

/**
 * Where a signed-in person opens the account's statement as a PDF.
 *
 * @param int $account_id
 * @return string
 */
function erp_api_account_statement_url($account_id)
{
    return (defined('URL_SCHEME') ? URL_SCHEME . HOSTNAME_SETTING . PATH . SOFTWARE_DIRECTORY . '/' : '')
        . 'get_erp_statement_pdf.php?id=' . (int) $account_id;
}

function erp_api_account_present($row)
{
    return array(
        'id' => (int) $row['id'],
        'kind' => (string) $row['kind'],
        'title' => (string) $row['title'],
        'is_person' => ((int) $row['is_person'] === 1),
        'tax_number' => (string) $row['tax_number'],
        'tax_office' => (string) $row['tax_office'],
        'email' => pg_privacy_shown_address($row['email'], 'api'),
        'phone' => (string) $row['phone'],
        'address' => array(
            'line_1' => (string) $row['address'],
            'district' => (string) $row['district'],
            'city' => (string) $row['city'],
            'state' => (string) ($row['state'] ?? ''),
            'postcode' => (string) $row['postcode'],
            'country' => (string) $row['country_code'],
        ),
        'currency' => erp_account_own_currency($row['currency']),
        'balance' => api_money($row['balance']),
        'balance_fc' => api_money(erp_api_account_balance_fc($row, erp_base_currency())),
        'held_deposits' => $row['held_deposits'] ?? (erp_api_accounts_deposits(array((int) $row['id']))[(int) $row['id']] ?? array()),
        'contact_id' => (int) $row['contact_id'],
        // An erased person's column holds a token in place of the address.
        'contact_email' => isset($row['contact_email']) ? ((strpos((string) $row['contact_email'], '@') === false) ? '' : trim((string) $row['contact_email'])) : null,
        'payment_days' => (int) ($row['payment_days'] ?? 0),
        'credit_limit' => api_money($row['credit_limit'] ?? 0),
        // What the limit is weighed against: balance without the deposits.
        'credit_owed' => ((int) ($row['credit_limit'] ?? 0) > 0) ? api_money(erp_credit_owed($row)['owed']) : null,
        'invoice_email' => (string) ($row['invoice_email'] ?? ''),
        'language' => erp_account_language_known($row['language'] ?? ''),
        'price_account_id' => (int) ($row['price_account_id'] ?? 0),
        'discount_rate' => (float) ($row['discount_rate'] ?? 0),
        'status' => (string) $row['status'],
        'notes' => (string) $row['notes'],
        'created_at' => api_time($row['created_at']),
        'updated_at' => api_time($row['updated_at']),
        'statement_url' => erp_api_account_statement_url($row['id']),
    );
}

/**
 * The deposits to be given back that accounts hold: direction collection for
 * money of the account, payment for money left with it. They are inside
 * balance and cover no document.
 *
 * @param int[] $account_ids
 * @return array  account id => [{direction, currency, amount}]
 */
function erp_api_accounts_deposits(array $account_ids)
{
    $out = array();

    foreach (array('sales' => 'collection', 'purchase' => 'payment') as $side => $direction) {
        foreach (erp_held_deposit_sums(erp_held_deposit_rows($account_ids, $side)) as $account_id => $currencies) {
            foreach ($currencies as $code => $sum) {
                $out[$account_id][] = array('direction' => $direction, 'currency' => (string) $code, 'amount' => api_money($sum['amount']));
            }
        }
    }

    return $out;
}

/**
 * The document language a caller sent, as the site writes the code. A
 * language the site does not have is refused rather than dropped: the
 * documents would go out in another one than the caller asked for.
 *
 * @param mixed $value
 * @return string  '' for the site's own language
 */
function erp_api_account_language($value)
{
    $value = trim((string) $value);
    $language = erp_account_language_known($value);

    if (($value !== '') && ($language === '')) {
        api_fail_validation(lang('The site does not have this language.'), 'language');
    }

    return $language;
}

// What erp_api_account_present() returns, declared for the OpenAPI document.
function erp_api_account_schema()
{
    return array(
        'id' => 'integer',
        'kind' => 'string',
        'title' => 'string',
        'is_person' => 'boolean',
        'tax_number' => 'string',
        'tax_office' => 'string',
        'email' => 'string?',
        'phone' => 'string',
        'address' => array(
            'line_1' => 'string',
            'district' => 'string',
            'city' => 'string',
            'state' => 'string',
            'postcode' => 'string',
            'country' => 'string',
        ),
        'currency' => 'string',
        'balance' => 'integer',
        'balance_fc' => 'integer',
        'held_deposits' => array(array(
            'direction' => 'string',
            'currency' => 'string',
            'amount' => 'integer',
        )),
        'contact_id' => 'integer',
        'contact_email' => 'string?',
        'payment_days' => 'integer',
        'credit_limit' => 'integer',
        'credit_owed' => 'integer?',
        'invoice_email' => 'string',
        'language' => 'string',
        'price_account_id' => 'integer',
        'discount_rate' => 'number',
        'status' => 'string',
        'notes' => 'string',
        'created_at' => 'datetime?',
        'updated_at' => 'datetime?',
        'statement_url' => 'string',
    );
}

function erp_api_accounts_list($params)
{
    erp_api_accounts_list_for((array) (api_current_app()['owner'] ?? array()), $params);
}

// The list for $owner; the assistant passes the person who asked.
function erp_api_accounts_list_for($owner, $params)
{
    $where = array();

    if (isset($params['search']) && ($params['search'] !== '')) {
        $search = escape(escape_like($params['search']));
        $where[] = "(a.title LIKE '%" . $search . "%' OR a.tax_number LIKE '%" . $search . "%' OR a.email LIKE '%" . $search . "%'" . pg_email_search_or_sql(array('a.email'), $params['search']) . pg_phone_search_or_sql(array('a.phone'), $params['search']) . ")";
    }

    if (isset($params['kind'])) {
        $where[] = ($params['kind'] === 'both')
            ? "a.kind = 'both'"
            : "(a.kind = '" . escape($params['kind']) . "' OR a.kind = 'both')";
    }

    if (isset($params['status'])) {
        $where[] = "a.status = '" . escape($params['status']) . "'";
    }

    if (isset($params['tax_number']) && ($params['tax_number'] !== '')) {
        $where[] = "a.tax_number = '" . escape($params['tax_number']) . "'";
    }

    if (isset($params['contact_id'])) {
        $where[] = 'a.id IN (' . implode(',', pg_contact_account_all((int) $params['contact_id']) ?: array(0)) . ')';
    }

    if (!empty($params['with_balance'])) {
        $where[] = erp_api_accounts_with_balance_sql(erp_base_currency());
    }

    if (isset($params['updated_since'])) {
        $where[] = "a.updated_at >= '" . (int) $params['updated_since'] . "'";
    }

    $page = erp_api_page(erp_api_account_select($owner), $where, 'a.updated_at', 'a.id', $params, "FROM erp_accounts a");

    $out = array();

    $deposits = erp_api_accounts_deposits(array_column($page['rows'], 'id'));

    foreach ($page['rows'] as $row) {
        $out[] = erp_api_account_present($row + array('held_deposits' => $deposits[(int) $row['id']] ?? array()));
    }

    api_ok_list($out, $page['limit'], $page['next_cursor'], $page['total']);
}

function erp_api_accounts_get($params)
{
    erp_api_accounts_get_for((array) (api_current_app()['owner'] ?? array()), $params);
}

// One account for $owner; the assistant passes the person who asked.
function erp_api_accounts_get_for($owner, $params)
{
    $row = db_item(erp_api_account_select($owner) . " WHERE a.id = '" . (int) $params['id'] . "' LIMIT 1");

    if (!is_array($row)) {
        api_fail_not_found(lang('Account'));
    }

    api_ok(erp_api_account_present($row));
}

function erp_api_account_transaction_present($row)
{
    return array(
        'id' => (int) $row['id'],
        'account_id' => (int) $row['account_id'],
        'date' => erp_api_date($row['doc_date']),
        'kind' => (string) $row['kind'],
        'direction' => (string) $row['direction'],
        'amount' => api_money($row['amount']),
        'currency' => (string) $row['currency'],
        'exchange_rate' => (float) $row['exchange_rate'],
        'amount_base' => api_money($row['amount_base']),
        'doc_type' => (string) $row['doc_type'],
        'doc_id' => (int) $row['doc_id'],
        'held_deposit' => ((int) ($row['held_deposit'] ?? 0) === 1),
        'closes_deposit' => ((int) ($row['held_deposit'] ?? 0) === 2),
        'description' => (string) $row['description'],
        'created_at' => api_time($row['created_at']),
    );
}

// What erp_api_account_transaction_present() returns.
function erp_api_account_transaction_schema()
{
    return array(
        'id' => 'integer',
        'account_id' => 'integer',
        'date' => 'date?',
        'kind' => 'string',
        'direction' => 'string',
        'amount' => 'integer',
        'currency' => 'string',
        'exchange_rate' => 'number',
        'amount_base' => 'integer',
        'doc_type' => 'string',
        'doc_id' => 'integer',
        'held_deposit' => 'boolean',
        'closes_deposit' => 'boolean',
        'description' => 'string',
        'created_at' => 'datetime?',
    );
}

function erp_api_accounts_transactions($params)
{
    $account_id = (int) $params['id'];

    if (!is_array(erp_account($account_id))) {
        api_fail_not_found(lang('Account'));
    }

    $where = array("t.account_id = '" . $account_id . "'");

    if (isset($params['from'])) {
        $where[] = "t.doc_date >= '" . escape(erp_api_day($params['from'])) . "'";
    }

    if (isset($params['to'])) {
        $where[] = "t.doc_date <= '" . escape(erp_api_day($params['to'])) . "'";
    }

    if (isset($params['kind'])) {
        $where[] = "t.kind = '" . escape($params['kind']) . "'";
    }

    // The statement order is the day, then the row: the same order the panel
    // prints, so a running balance summed from the pages matches the screen.
    $page = erp_api_page("SELECT t.*, UNIX_TIMESTAMP(t.doc_date) AS _sort FROM erp_account_transactions t",
        $where, 'UNIX_TIMESTAMP(t.doc_date)', 't.id', $params, "FROM erp_account_transactions t");

    $out = array();

    foreach ($page['rows'] as $row) {
        $out[] = erp_api_account_transaction_present($row);
    }

    api_ok_list($out, $page['limit'], $page['next_cursor'], $page['total']);
}

function erp_api_accounts_create($params)
{
    $owner = erp_api_owner();
    $country_refusal = erp_account_country_refusal((string) ($params['country_code'] ?? ''));

    if ($country_refusal !== '') {
        api_fail_validation($country_refusal, 'country_code');
    }

    // Checked by the rules of the account's country (erp_tax_number_check()):
    // a Turkish VKN/TCKN by its digits, any other number as written.
    $tax = erp_tax_number_check((string) ($params['tax_number'] ?? ''), (string) ($params['country_code'] ?? ''));

    if ($tax['error'] !== '') {
        api_fail_validation($tax['error'], 'tax_number');
    }

    $tax_number = $tax['value'];

    if ($tax_number !== '') {
        $existing = (int) (erp_account_by_tax_number($tax_number, 0, true)['id'] ?? 0);

        if ($existing > 0) {
            api_fail_validation(lang(array(
                'string' => 'An account with this tax number already exists (#{var:1}).',
                'vars' => $existing,
            )), 'tax_number');
        }
    }

    if (isset($params['email']) && ($params['email'] !== '') && function_exists('validate_email_address') && !validate_email_address($params['email'])) {
        api_fail_validation(lang('That is not an e-mail address.'), 'email');
    }

    $currency = strtoupper(trim((string) ($params['currency'] ?? '')));

    if ($currency === '') {
        $currency = erp_base_currency();
    }

    if (($currency !== erp_base_currency()) && (!erp_fx_enabled() || !erp_fx_currency_allowed($currency))) {
        api_fail_validation(lang('That currency is not enabled for the ERP.'), 'currency');
    }

    $contact_id = (int) ($params['contact_id'] ?? 0);

    if ($contact_id > 0) {
        if ((int) db_value("SELECT COUNT(*) FROM contacts WHERE id = '" . $contact_id . "'") === 0) {
            api_fail_validation(lang('That customer could not be found.'), 'contact_id');
        }

        $taken = (int) (erp_account_contact_other($contact_id, 0)['id'] ?? 0);

        if ($taken > 0) {
            api_fail_validation(lang(array(
                'string' => 'That customer is already linked to account #{var:1}.',
                'vars' => $taken,
            )), 'contact_id');
        }
    }

    $data = array(
        'id' => 0,
        'title' => (string) $params['title'],
        'kind' => (string) ($params['kind'] ?? 'customer'),
        'is_person' => array_key_exists('is_person', $params) ? !empty($params['is_person']) : true,
        'tax_number' => $tax_number,
        'tax_office' => (string) ($params['tax_office'] ?? ''),
        'email' => (string) ($params['email'] ?? ''),
        'phone' => (string) ($params['phone'] ?? ''),
        'address' => (string) ($params['address'] ?? ''),
        'district' => (string) ($params['district'] ?? ''),
        'city' => (string) ($params['city'] ?? ''),
        'state' => (string) ($params['state'] ?? ''),
        'postcode' => (string) ($params['postcode'] ?? ''),
        'currency' => $currency,
        'payment_days' => (int) ($params['payment_days'] ?? 0),
        'notes' => (string) ($params['notes'] ?? ''),
        'created_by' => $owner['id'],
    );

    if (isset($params['credit_limit'])) {
        $data['credit_limit'] = (int) $params['credit_limit'];
    }

    if (isset($params['invoice_email']) && ($params['invoice_email'] !== '')) {
        if (!filter_var((string) $params['invoice_email'], FILTER_VALIDATE_EMAIL)) {
            api_fail_validation(lang('That is not an e-mail address.'), 'invoice_email');
        }

        $data['invoice_email'] = (string) $params['invoice_email'];
    }

    if (isset($params['language'])) {
        $data['language'] = erp_api_account_language($params['language']);
    }

    if (isset($params['country_code']) && (trim((string) $params['country_code']) !== '')) {
        $data['country_code'] = strtoupper(trim((string) $params['country_code']));
    }

    $data = erp_api_account_state_rule($data);

    if ($contact_id > 0) {
        $data['contact_id'] = $contact_id;
    }

    if (trim($data['title']) === '') {
        api_fail_validation(lang('Enter a name.'), 'title');
    }

    // The opening entry is refused in a locked period; asked before the card
    // is written, so a refused opening leaves no card behind.
    $opening = (int) ($params['opening_balance'] ?? 0);
    $opening_date = isset($params['opening_date']) ? erp_api_day($params['opening_date']) : date('Y-m-d');

    if (($opening !== 0) && (($refusal = erp_lock_refusal($opening_date)) !== '')) {
        api_fail_validation($refusal, 'opening_date');
    }

    $opening_rate = ($opening !== 0) ? erp_api_account_opening_rate($opening, $currency, $opening_date) : array();

    // The discount on everything is written by the panel's own save, after
    // the card.
    $discount_rate = isset($params['discount_rate']) ? erp_api_account_discount_rate($params['discount_rate']) : '';

    api_dry_run_stop('created', 'erp_account', array(
        'title' => $data['title'],
        'kind' => $data['kind'],
        'currency' => $currency,
        'contact_id' => ($contact_id > 0) ? $contact_id : null,
        'opening_balance' => $opening,
        'opening_date' => ($opening !== 0) ? $opening_date : null,
    ));

    // Both sides of the link with it, the way the account form writes it.
    $saved = erp_account_save_linked($data);

    if (empty($saved['success'])) {
        api_fail_validation((string) $saved['error'], ($saved['field'] !== '') ? $saved['field'] : null);
    }

    $account_id = (int) $saved['id'];

    if (erp_account_discount_rate_parse($discount_rate) > 0) {
        $discounted = erp_account_discount_save($account_id, $discount_rate);

        if (empty($discounted['success'])) {
            // The card is open; its discount is what failed.
            api_fail_validation((string) $discounted['error'], 'discount_rate');
        }
    }

    if ($opening !== 0) {
        $opened = erp_account_open($opening_rate + array(
            'account_id' => $account_id,
            'amount' => $opening,
            'doc_date' => $opening_date,
            'currency' => $currency,
            'created_by' => $owner['id'],
        ));

        if (empty($opened['success'])) {
            // The card is open; the opening entry is what failed. Said plainly
            // rather than answered 201 as if everything went in.
            api_fail_validation((string) $opened['error'], 'opening_balance');
        }
    }

    erp_api_log(lang(array(
        'string' => 'ERP account #{var:1} ({var:2}) was opened through the API.',
        'vars' => array($account_id, $data['title']),
    )));

    $row = db_item(erp_api_account_select((array) (api_current_app()['owner'] ?? array())) . " WHERE a.id = '" . $account_id . "' LIMIT 1");

    api_ok(erp_api_account_present($row), 201);
}

/**
 * The rate an opening balance sent through the API is booked at, as the
 * account form takes it: the recorded one of its day. Without one the request
 * is refused before anything is written.
 *
 * @param int    $amount    Minor units, signed
 * @param string $currency  The card's
 * @param string $date      Y-m-d
 * @return array  exchange_rate, exchange_rate_date, exchange_rate_source
 */
function erp_api_account_opening_rate($amount, $currency, $date)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/erp/account_form.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/erp_openings.php');

    $rate = erp_openings_rate('', erp_fx_rate_for($currency, $date), $currency, $date);

    if ($rate['error'] !== '') {
        api_fail_validation($rate['error'], 'opening_date');
    }

    if (($refusal = erp_account_opening_refusal(abs((int) $amount), (float) $rate['rate'])) !== '') {
        api_fail_validation($refusal, 'opening_balance');
    }

    return array('exchange_rate' => $rate['rate'], 'exchange_rate_date' => $rate['rate_date'], 'exchange_rate_source' => $rate['source']);
}

/**
 * The opening entry of an account as a change request leaves it: the figure
 * sent or the one it has, on the day sent or its own.
 *
 * @param int   $account_id
 * @param array $params  opening_balance and opening_date, either or both
 * @return array  erp_opening_change()'s $new
 */
function erp_api_account_opening_new($account_id, $params)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/erp_opening_change.php');

    $entry = erp_opening_entry($account_id);

    // The day of lines is changed for all of them together; their amounts are
    // the lines' own.
    if (!$entry && !isset($params['opening_balance']) && erp_opening_lines_rows(" AND t.account_id = '" . (int) $account_id . "'")) {
        return array('all_lines' => true, 'doc_date' => erp_api_day($params['opening_date']));
    }

    if (!$entry) {
        api_fail_validation(erp_opening_none_text($account_id), 'opening_balance');
    }

    $amount = isset($params['opening_balance'])
        ? (int) $params['opening_balance']
        : (int) $entry['amount'] * (((string) $entry['direction'] === 'credit') ? -1 : 1);
    $date = isset($params['opening_date']) ? erp_api_day($params['opening_date']) : (string) $entry['doc_date'];
    $rate = array_intersect_key($entry, array_flip(array('exchange_rate', 'exchange_rate_date', 'exchange_rate_source')));

    // A rate typed by hand stays; a recorded one follows the day.
    if (($date !== (string) $entry['doc_date']) && erp_fx_rate_source_recorded((string) $entry['exchange_rate_source'])) {
        $rate = erp_api_account_opening_rate($amount, ((string) $entry['currency'] !== '') ? (string) $entry['currency'] : erp_base_currency(), $date);
    }

    return array('amount' => $amount, 'doc_date' => $date) + $rate;
}

/**
 * A Turkish address has no state: the province is the city (il), the way the
 * account form and the CSV import keep it. A state sent for one fills an
 * empty city and is not stored, so a card opened through the API reads like
 * one opened in the panel - on documents and in the tax zone lookup alike.
 *
 * @param array $data  erp_account_save() input; country_code may be absent
 * @return array
 */
function erp_api_account_state_rule($data)
{
    if (erp_account_country((string) ($data['country_code'] ?? '')) !== 'TR') {
        return $data;
    }

    $state = trim((string) ($data['state'] ?? ''));

    if ((trim((string) ($data['city'] ?? '')) === '') && ($state !== '')) {
        $data['city'] = $state;
    }

    $data['state'] = '';

    return $data;
}

/**
 * The card's own columns in the shape erp_account_save() takes, so a partial
 * update can be laid over them: the save writes every column it knows, and a
 * field the caller did not send must keep its value rather than fall to the
 * default.
 *
 * @param array $account  Row from erp_account()
 * @return array
 */
function erp_api_account_save_data($account)
{
    $data = array(
        'id' => (int) $account['id'],
        'title' => (string) $account['title'],
        'kind' => (string) $account['kind'],
        'is_person' => ((int) $account['is_person'] === 1),
        'tax_number' => (string) $account['tax_number'],
        'tax_office' => (string) $account['tax_office'],
        'email' => (string) $account['email'],
        'phone' => (string) $account['phone'],
        'address' => (string) $account['address'],
        'district' => (string) $account['district'],
        'city' => (string) $account['city'],
        'state' => (string) ($account['state'] ?? ''),
        'country_code' => (string) $account['country_code'],
        'postcode' => (string) $account['postcode'],
        'currency' => (string) $account['currency'],
        'status' => (string) $account['status'],
        'notes' => (string) $account['notes'],
        'payment_days' => (int) ($account['payment_days'] ?? 0),
        'lead_days' => (int) ($account['lead_days'] ?? 0),
    );

    if (array_key_exists('overdue_notify_days', $account)) {
        $data['overdue_notify_days'] = (int) $account['overdue_notify_days'];
    }

    if (array_key_exists('overdue_notify_customer', $account)) {
        $data['overdue_notify_customer'] = ((int) $account['overdue_notify_customer'] === 1);
    }

    return $data;
}

function erp_api_accounts_update($params)
{
    $account_id = (int) $params['id'];
    $account = erp_account($account_id);

    if (!is_array($account)) {
        api_fail_not_found(lang('Account'));
    }

    $owner = erp_api_owner();

    $data = erp_api_account_save_data($account);

    $writable = array('title', 'kind', 'is_person', 'tax_number', 'tax_office', 'email', 'phone',
        'address', 'district', 'city', 'state', 'country_code', 'postcode', 'payment_days', 'status', 'notes',
        'credit_limit', 'invoice_email', 'language');

    $changed = array();

    foreach ($writable as $name) {
        if (!array_key_exists($name, $params)) {
            continue;
        }

        $value = $params[$name];

        if (in_array($name, array('title', 'tax_number', 'tax_office', 'email', 'phone', 'address', 'district', 'city', 'state', 'country_code', 'postcode', 'notes', 'invoice_email'), true)) {
            $value = trim((string) $value);
        }

        if ($name === 'credit_limit') {
            $value = (int) $value;
        }

        if (($name === 'invoice_email') && ($value !== '') && !filter_var($value, FILTER_VALIDATE_EMAIL)) {
            api_fail_validation(lang('That is not an e-mail address.'), 'invoice_email');
        }

        if ($name === 'language') {
            $value = erp_api_account_language($value);
        }

        if ($name === 'country_code') {
            $value = strtoupper($value);
            $country_refusal = erp_account_country_refusal($value, (string) ($account['country_code'] ?? ''));

            if ($country_refusal !== '') {
                api_fail_validation($country_refusal, 'country_code');
            }
        }

        $data[$name] = $value;
        $changed[] = $name;
    }

    $links_contact = array_key_exists('contact_id', $params);
    $contact_id = $links_contact ? (int) $params['contact_id'] : (int) $account['contact_id'];
    // The number the account carries already, sent, says whose the account is.
    $relinks = $links_contact && (($contact_id !== (int) $account['contact_id']) || !in_array(pg_contact_account_holder($account_id, $contact_id), array('', 'theirs'), true));

    if ($links_contact) {
        $changed[] = 'contact_id';
    }

    // Whose prices the account buys at is written by the panel's own save,
    // after the card, so the card's fields are counted apart from it.
    $card_changed = !empty($changed);
    $points = array_key_exists('price_account_id', $params);
    $price_account_id = $points ? max(0, (int) $params['price_account_id']) : (int) ($account['price_account_id'] ?? 0);

    if ($points) {
        $changed[] = 'price_account_id';
    }

    // So is its discount on everything.
    $discounts = isset($params['discount_rate']);
    $discount_rate = $discounts ? erp_api_account_discount_rate($params['discount_rate']) : '';

    if ($discounts) {
        $changed[] = 'discount_rate';
    }

    // And its opening balance, whose entry has rules of its own.
    $opens = array_values(array_filter(array('opening_balance', 'opening_date'), function ($name) use ($params) {
        return isset($params[$name]);
    }));
    $changed = array_merge($changed, $opens);
    $opening = $opens ? erp_api_account_opening_new($account_id, $params) : array();

    if (empty($changed)) {
        api_fail_validation(lang('No writable field was sent.'));
    }

    if (trim((string) $data['title']) === '') {
        api_fail_validation(lang('Enter a name.'), 'title');
    }

    $tax = erp_tax_number_check((string) $data['tax_number'], (string) ($data['country_code'] ?? ''));

    if ($tax['error'] !== '') {
        api_fail_validation($tax['error'], 'tax_number');
    }

    $data['tax_number'] = $tax['value'];

    $data = erp_api_account_state_rule($data);

    if (in_array('tax_number', $changed, true) && ($data['tax_number'] !== '')) {
        $existing = (int) (erp_account_by_tax_number($data['tax_number'], $account_id, true)['id'] ?? 0);

        if ($existing > 0) {
            api_fail_validation(lang(array(
                'string' => 'An account with this tax number already exists (#{var:1}).',
                'vars' => $existing,
            )), 'tax_number');
        }
    }

    if (($data['email'] !== '') && ($data['email'] !== (string) $account['email']) && function_exists('validate_email_address') && !validate_email_address($data['email'])) {
        api_fail_validation(lang('That is not an e-mail address.'), 'email');
    }

    if ($relinks && ($contact_id > 0)) {
        if ((int) db_value("SELECT COUNT(*) FROM contacts WHERE id = '" . $contact_id . "'") === 0) {
            api_fail_validation(lang('That customer could not be found.'), 'contact_id');
        }

        $taken = (int) (erp_account_contact_other($contact_id, $account_id)['id'] ?? 0);

        if ($taken > 0) {
            api_fail_validation(lang(array(
                'string' => 'That customer is already linked to account #{var:1}.',
                'vars' => $taken,
            )), 'contact_id');
        }
    }

    if ($points) {
        if (!erp_shared_prices_ready()) {
            api_fail_validation(lang('Shared prices are not available until the site is updated.'), 'price_account_id');
        }

        $refusal = erp_account_price_pointer_check($account_id, $price_account_id);

        if ($refusal !== '') {
            api_fail_validation($refusal, 'price_account_id');
        }
    }

    // Asked before anything is written, so a refused opening changes nothing
    // on the card.
    if ($opens && (($checked = erp_opening_change($account_id, $opening, (int) $owner['id'], true))['error'] !== '')) {
        api_fail_validation($checked['error'], ($checked['field'] === 'date') ? 'opening_date' : 'opening_balance');
    }

    api_dry_run_stop('updated', 'erp_account', array(
        'id' => $account_id,
        'changed' => $changed,
    ));

    // The link first, so a refused link changes nothing on the card.
    if ($relinks) {
        $linked = erp_account_link_contact($account_id, $contact_id);

        if (empty($linked['success'])) {
            api_fail_validation((string) $linked['error'], 'contact_id');
        }
    }

    if ($card_changed) {
        $saved = erp_account_save($data);

        if (empty($saved['success'])) {
            api_fail_validation((string) $saved['error']);
        }
    }

    if ($points && ($price_account_id !== (int) ($account['price_account_id'] ?? 0))) {
        $pointed = erp_account_price_pointer_save($account_id, $price_account_id);

        if (empty($pointed['success'])) {
            api_fail_validation((string) $pointed['error'], 'price_account_id');
        }
    }

    if ($discounts) {
        $discounted = erp_account_discount_save($account_id, $discount_rate);

        if (empty($discounted['success'])) {
            api_fail_validation((string) $discounted['error'], 'discount_rate');
        }
    }

    if ($opens && (($opened = erp_opening_change($account_id, $opening, (int) $owner['id']))['error'] !== '')) {
        api_fail_validation($opened['error'], ($opened['field'] === 'date') ? 'opening_date' : 'opening_balance');
    }

    erp_api_log(lang(array(
        'string' => 'ERP account #{var:1} ({var:2}) was changed through the API: {var:3}.',
        'vars' => array($account_id, $data['title'], implode(', ', $changed)),
    )));

    $row = db_item(erp_api_account_select((array) (api_current_app()['owner'] ?? array())) . " WHERE a.id = '" . $account_id . "' LIMIT 1");

    api_ok(erp_api_account_present($row));
}

function erp_api_accounts_reconciliation($params)
{
    $account_id = (int) $params['id'];

    if (!is_array(erp_account($account_id))) {
        api_fail_not_found(lang('Account'));
    }

    $options = erp_reconciliation_options(array(
        'as_of' => isset($params['as_of']) ? erp_api_day($params['as_of']) : '',
        'from' => isset($params['from']) ? erp_api_day($params['from']) : '',
        'reply_days' => $params['reply_days'] ?? 7,
    ));

    $html = erp_reconciliation_html($account_id, $options);
    $pdf = ($html === false) ? false : erp_invoice_pdf($html);

    if ($pdf === false) {
        api_fail(503, 'service_unavailable', lang('The PDF library is not installed.'));
    }

    erp_pdf_letters_api_warn('reconciliation', $account_id, lang('Reconciliation Letter'), $options, $html);

    $balance = erp_reconciliation_balance($account_id, $options['as_of']);

    require_once(PG_FUNCTIONS_DIR . '/includes/erp/reconciliation_sums.php');

    api_ok(erp_api_reconciliation_present(
        erp_api_document_present(erp_reconciliation_file_name($account_id, $options['as_of']) . '.pdf', 'application/pdf', $pdf),
        $options['as_of'],
        $balance,
        erp_reconciliation_sums($account_id, $options['as_of'], $balance)
    ));
}

/**
 * The letter's file and the sums it asks the other side to agree to.
 *
 * @param array      $document  erp_api_document_present()
 * @param string     $as_of     Y-m-d
 * @param array      $balance   erp_reconciliation_balance()
 * @param array|null $sums      erp_reconciliation_sums()
 * @return array
 */
function erp_api_reconciliation_present($document, $as_of, $balance, $sums)
{
    $owed = ($sums !== null) ? $sums['owed'] : $balance;
    $deposits = array();

    foreach (($sums['deposits'] ?? array()) as $deposit) {
        $deposits[] = array(
            'direction' => ($deposit['direction'] === 'purchase') ? 'payment' : 'collection',
            'currency' => $deposit['currency'],
            'amount' => api_money($deposit['amount']),
        );
    }

    return $document + array(
        'as_of' => (string) $as_of,
        'currency' => erp_account_own_currency($balance['currency']),
        'owed' => api_money($owed['base']),
        'owed_fc' => api_money($owed['fc']),
        'held_deposits' => $deposits,
        'balance' => api_money($balance['base']),
        'balance_fc' => api_money($balance['fc']),
    );
}

// What erp_api_reconciliation_present() returns.
function erp_api_reconciliation_schema()
{
    return erp_api_document_schema() + array(
        'as_of' => 'date',
        'currency' => 'string',
        'owed' => 'integer',
        'owed_fc' => 'integer',
        'held_deposits' => array(array(
            'direction' => 'string',
            'currency' => 'string',
            'amount' => 'integer',
        )),
        'balance' => 'integer',
        'balance_fc' => 'integer',
    );
}

/* ---------------------------------------------------------------------------
   Invoices
   --------------------------------------------------------------------------- */

function erp_api_invoice_select()
{
    return "SELECT i.*, i.updated_at AS _sort, a.title AS live_account_title
        FROM erp_invoices i
        LEFT JOIN erp_accounts a ON a.id = i.account_id";
}

/**
 * The lines of a page of invoices in one query, keyed by invoice.
 *
 * @param array $invoice_ids
 * @return array  invoice_id => lines
 */
function erp_api_invoice_lines($invoice_ids)
{
    $invoice_ids = array_values(array_filter(array_map('intval', (array) $invoice_ids)));

    if (empty($invoice_ids)) {
        return array();
    }

    $rows = (array) db_items("SELECT l.*, p.short_description AS product_title, p.name AS product_sku
        FROM erp_invoice_items l
        LEFT JOIN products p ON p.id = l.product_id
        WHERE l.invoice_id IN (" . implode(',', $invoice_ids) . ")
        ORDER BY l.invoice_id ASC, l.line_no ASC, l.id ASC");

    require_once(PG_FUNCTIONS_DIR . '/includes/erp/document_taxes.php');

    $taxes = erp_document_tax_parts($invoice_ids);
    $lines = array();

    foreach ($rows as $row) {
        $row['taxes'] = $taxes[(int) $row['invoice_id']][(int) $row['id']] ?? array();
        $lines[(int) $row['invoice_id']][] = erp_api_invoice_line_present($row);
    }

    return $lines;
}

/**
 * The purchase order line's key a stored line carries. A line of the
 * workspace's hours names its task in the same column: that is no order's
 * key, and a draft sent back with it would be refused. Nor has a line kept
 * as a wrong delivery one: it delivers nothing to the order.
 *
 * @param string $source_line
 * @return string '' for none
 */
function erp_api_invoice_line_order_key($source_line)
{
    if (erp_source_line_task($source_line) > 0) {
        return '';
    }

    $tie = erp_source_line_read($source_line);

    return ($tie['answer'] === 'wrong') ? '' : $tie['key'];
}

function erp_api_invoice_line_present($row)
{
    return array(
        'id' => (int) $row['id'],
        'line_no' => (int) $row['line_no'],
        'product_id' => (int) $row['product_id'],
        'sku' => (string) ($row['product_sku'] ?? ''),
        'description' => (string) $row['description'],
        'quantity' => (float) $row['quantity'],
        'unit' => (string) $row['unit_code'],
        'unit_price' => api_money($row['unit_price']),
        'unit_price_exact' => erp_price_exact($row, 'unit_price'),
        'discount_rate' => (float) $row['discount_rate'],
        'offer_id' => (int) ($row['offer_id'] ?? 0),
        'offer_discount_rate' => (float) ($row['offer_discount_rate'] ?? 0),
        'discount_amount' => api_money($row['discount_amount']),
        'tax_rate' => (float) $row['tax_rate'],
        'tax_total' => api_money($row['tax_total']),
        'tax2_rate' => (float) ($row['tax2_rate'] ?? 0),
        'tax2_amount' => api_money($row['tax2_amount'] ?? 0),
        // The line's tax by name (GST, QST); empty for a document without names.
        'tax_lines' => empty($row['taxes']) ? array() : erp_document_taxes_api($row['taxes']),
        'vat_exemption_code' => (string) $row['vat_exemption_code'],
        'withholding_rate' => (float) $row['withholding_rate'],
        'withholding_code' => (string) $row['withholding_code'],
        'withholding_amount' => api_money($row['withholding_amount'] ?? 0),
        'line_total' => api_money($row['line_total']),
        'on_behalf' => erp_on_behalf_marked($row),
        'returned_quantity' => (float) $row['returned_qty'],
        // The key of the purchase order line this line delivers; '' for none.
        'purchase_order_line' => erp_api_invoice_line_order_key($row['source_line'] ?? ''),
        // Another product than the order's, taken as its replacement.
        'purchase_order_replacement' => (erp_source_line_read($row['source_line'] ?? '')['answer'] === 'replacement'),
    );
}

/**
 * The document type in plain English beside GİB's code (invoice_type): a
 * client outside Turkey reads sale / return / withholding rather than SATIS /
 * IADE / TEVKIFAT. A code without an English name comes through lowercased.
 *
 * @param string $code
 * @return string
 */
function erp_api_invoice_type_code($code)
{
    $map = array(
        'SATIS' => 'sale',
        'IADE' => 'return',
        'TEVKIFAT' => 'withholding',
        'ISTISNA' => 'exempt',
        'OZELMATRAH' => 'special_base',
        'IHRACAT' => 'export',
        'IHRACKAYITLI' => 'export_registered',
    );
    $code = strtoupper(trim((string) $code));

    return isset($map[$code]) ? $map[$code] : strtolower($code);
}

/**
 * The payment method in plain English beside the e-archive code
 * (payment_method): card, transfer, cash_on_delivery, intermediary, other.
 *
 * @param string $code
 * @return string
 */
function erp_api_payment_method_code($code)
{
    $map = array(
        'KREDIKARTI/BANKAKARTI' => 'card',
        'EFT/HAVALE' => 'transfer',
        'KAPIDAODEME' => 'cash_on_delivery',
        'ODEMEARACISI' => 'intermediary',
        'DIGER' => 'other',
    );
    $code = strtoupper(trim((string) $code));

    return isset($map[$code]) ? $map[$code] : strtolower($code);
}

// The names an invoice's row holds the ids of numbered records under.
function erp_api_invoice_numbered_ids()
{
    return array('order_id', 'parent_invoice_id', 'quote_id', 'purchase_order_id');
}

/**
 * Invoice rows with what the answer names beside them: the numbers of the
 * records they point at, and the orders they stand for.
 *
 * @param array $rows  erp_invoices rows
 * @return array
 */
function erp_api_invoice_rows($rows)
{
    $orders = erp_invoices_orders($rows);
    $rows = api_rows_numbered($rows, erp_api_invoice_numbered_ids());

    foreach ($rows as $index => $row) {
        $rows[$index]['order_ids'] = $orders[(int) $row['id']];
    }

    return $rows;
}

function erp_api_invoice_present($row, $lines)
{
    // A draft is owed by nobody until it is issued.
    $open = ((string) $row['status'] === 'draft') ? 0 : erp_invoice_open_amount($row);
    $named = array_column($lines, 'tax_lines');

    if (array_filter($named)) {
        require_once(PG_FUNCTIONS_DIR . '/includes/erp/document_taxes.php');
    }

    return array(
        'id' => (int) $row['id'],
        'number' => (string) $row['full_number'],
        'direction' => (string) $row['direction'],
        'doc_type' => (string) $row['doc_type'],
        'invoice_type' => (string) $row['invoice_type'],
        'invoice_type_code' => erp_api_invoice_type_code($row['invoice_type']),
        'status' => (string) $row['status'],
        'account_id' => (int) $row['account_id'],
        'account_title' => (trim((string) ($row['account_title'] ?? '')) !== '') ? (string) $row['account_title'] : (string) ($row['live_account_title'] ?? ''),
        'account_tax_number' => (string) ($row['account_tax_number'] ?? ''),
        // 0 on an invoice of several orders; order_ids names every one.
        'order_id' => (int) $row['order_id'],
        'order_ids' => $row['order_ids'] ?? erp_invoice_orders($row),
        'order_number' => api_record_number($row['order_number'] ?? '', 'orders:read'),
        'parent_invoice_id' => (int) $row['parent_invoice_id'],
        'parent_invoice_number' => api_record_number($row['parent_invoice_number'] ?? ''),
        // The quote the invoice was made from (8.58); 0 for none.
        'quote_id' => (int) ($row['quote_id'] ?? 0),
        'quote_number' => api_record_number($row['quote_number'] ?? ''),
        // The purchase order a purchase invoice was made from (10.58); 0 for none.
        'purchase_order_id' => (int) ($row['purchase_order_id'] ?? 0),
        'purchase_order_number' => api_record_number($row['purchase_order_number'] ?? ''),
        // On a late payment fee invoice, the last day it charges (10.61); null otherwise.
        'late_fee_through' => erp_api_date($row['late_fee_through'] ?? ''),
        'supplier_invoice_no' => (string) $row['supplier_invoice_no'],
        'issue_date' => erp_api_date($row['issue_date']),
        'due_date' => erp_api_date($row['due_date']),
        'currency' => (string) $row['currency'],
        'exchange_rate' => (float) $row['exchange_rate'],
        'totals' => array(
            'subtotal' => api_money($row['subtotal']),
            'discount' => api_money($row['discount_total']),
            'shipping' => api_money($row['shipping_total']),
            'surcharge' => api_money($row['surcharge_total']),
            'gift_card' => api_money($row['gift_card_total']),
            'tax' => api_money($row['tax_total']),
            'tax2' => api_money($row['tax2_total'] ?? 0),
            'withholding' => api_money($row['withholding_total']),
            'grand_total' => api_money($row['grand_total']),
            'grand_total_base' => api_money($row['grand_total_base'] ?? $row['grand_total']),
            'paid' => api_money($row['paid_total']),
            'open' => api_money($open),
            // Money a return left on the invoice, more than it asks for.
            'over_allocated' => api_money(erp_over_allocated($row)['over']),
        ),
        'is_internet_sale' => ((int) $row['is_internet_sale'] === 1),
        'payment_method' => (string) $row['payment_method'],
        'payment_method_code' => erp_api_payment_method_code($row['payment_method']),
        'payment_date' => erp_api_date($row['payment_date']),
        'shipment_date' => erp_api_date($row['shipment_date']),
        'carrier' => array(
            'title' => (string) $row['carrier_title'],
            'tax_number' => (string) $row['carrier_vkn'],
        ),
        'edoc' => array(
            'kind' => (string) $row['edoc_kind'],
            'status' => (string) $row['edoc_status'],
            'provider' => (string) ($row['edoc_provider'] ?? ''),
            'external_id' => (string) ($row['edoc_external_id'] ?? ''),
            'gib_number' => (string) $row['gib_number'],
            'gib_uuid' => (string) $row['gib_uuid'],
            'sent_at' => api_time($row['edoc_sent_at'] ?? 0),
        ),
        'notes' => (string) $row['notes'],
        // The document's tax by name, its lines' tax_lines added up.
        'tax_lines' => array_filter($named) ? erp_document_taxes($named, (int) $row['tax_total']) : array(),
        'lines' => $lines,
        'created_at' => api_time($row['created_at']),
        'updated_at' => api_time($row['updated_at']),
    );
}

// What erp_api_edocument_present() (api_edocument.php) returns.
function erp_api_edocument_schema()
{
    return array(
        'invoice_id' => 'integer',
        'number' => 'string',
        'status' => 'string',
        'kind' => 'string',
        'provider' => 'string',
        'external_id' => 'string',
        'gib_number' => 'string',
        'gib_uuid' => 'string',
        'sent_at' => 'datetime?',
        'message' => 'string',
        'is_test' => 'boolean',
        'can_send' => 'boolean',
        'send_refusal' => 'string?',
        'send_refusal_message' => 'string?',
        'can_hand_over' => 'boolean',
        'can_refresh' => 'boolean',
    );
}

// What erp_api_invoice_present() returns, declared for the OpenAPI document.
function erp_api_invoice_schema()
{
    return array(
        'id' => 'integer',
        'number' => 'string',
        'direction' => 'string',
        'doc_type' => 'string',
        'invoice_type' => 'string',
        'invoice_type_code' => 'string',
        'status' => 'string',
        'account_id' => 'integer',
        'account_title' => 'string',
        'account_tax_number' => 'string',
        'order_id' => 'integer',
        'order_ids' => 'integer[]',
        'order_number' => 'string?',
        'parent_invoice_id' => 'integer',
        'parent_invoice_number' => 'string?',
        'quote_id' => 'integer',
        'quote_number' => 'string?',
        'purchase_order_id' => 'integer',
        'purchase_order_number' => 'string?',
        'late_fee_through' => 'date?',
        'supplier_invoice_no' => 'string',
        'issue_date' => 'date?',
        'due_date' => 'date?',
        'currency' => 'string',
        'exchange_rate' => 'number',
        'totals' => array(
            'subtotal' => 'integer',
            'discount' => 'integer',
            'shipping' => 'integer',
            'surcharge' => 'integer',
            'gift_card' => 'integer',
            'tax' => 'integer',
            'tax2' => 'integer',
            'withholding' => 'integer',
            'grand_total' => 'integer',
            'grand_total_base' => 'integer',
            'paid' => 'integer',
            'open' => 'integer',
            'over_allocated' => 'integer',
        ),
        'is_internet_sale' => 'boolean',
        'payment_method' => 'string',
        'payment_method_code' => 'string',
        'payment_date' => 'date?',
        'shipment_date' => 'date?',
        'carrier' => array(
            'title' => 'string',
            'tax_number' => 'string',
        ),
        'edoc' => array(
            'kind' => 'string',
            'status' => 'string',
            'provider' => 'string',
            'external_id' => 'string',
            'gib_number' => 'string',
            'gib_uuid' => 'string',
            'sent_at' => 'datetime?',
        ),
        'notes' => 'string',
        'tax_lines' => array(array('name' => 'string?', 'rate' => 'number', 'amount' => 'integer')),
        'lines' => array(array(
            'id' => 'integer',
            'line_no' => 'integer',
            'product_id' => 'integer',
            'sku' => 'string',
            'description' => 'string',
            'quantity' => 'number',
            'unit' => 'string',
            'unit_price' => 'integer',
            'unit_price_exact' => 'string',
            'discount_rate' => 'number',
            'offer_id' => 'integer',
            'offer_discount_rate' => 'number',
            'discount_amount' => 'integer',
            'tax_rate' => 'number',
            'tax_total' => 'integer',
            'tax2_rate' => 'number',
            'tax2_amount' => 'integer',
            'tax_lines' => array(array('name' => 'string?', 'rate' => 'number', 'amount' => 'integer')),
            'vat_exemption_code' => 'string',
            'withholding_rate' => 'number',
            'withholding_code' => 'string',
            'withholding_amount' => 'integer',
            'line_total' => 'integer',
            'on_behalf' => 'boolean',
            'returned_quantity' => 'number',
            'purchase_order_line' => 'string',
            'purchase_order_replacement' => 'boolean',
        )),
        'created_at' => 'datetime?',
        'updated_at' => 'datetime?',
    );
}

function erp_api_invoices_list($params)
{
    // A draft is not a document: it has no number and may still be thrown
    // away. The wire carries what was issued, and the drafts only to a
    // caller who asks for them by name.
    $where = (($params['status'] ?? '') === 'draft') ? array() : array("i.status <> 'draft'");

    if (isset($params['account_id'])) {
        $where[] = "i.account_id = '" . (int) $params['account_id'] . "'";
    }

    if (isset($params['order_id'])) {
        $where[] = erp_invoice_of_orders_sql((int) $params['order_id']);
    }

    if (isset($params['purchase_order_id'])) {
        $where[] = erp_purchase_orders_ready() ? "i.purchase_order_id = '" . (int) $params['purchase_order_id'] . "'" : '1 = 0';
    }

    if (isset($params['number']) && ($params['number'] !== '')) {
        $where[] = "i.full_number = '" . escape($params['number']) . "'";
    }

    if (isset($params['direction'])) {
        $where[] = "i.direction = '" . escape($params['direction']) . "'";
    }

    if (isset($params['doc_type'])) {
        $where[] = "i.doc_type = '" . escape($params['doc_type']) . "'";
    }

    if (isset($params['status'])) {
        $where[] = "i.status = '" . escape($params['status']) . "'";
    }

    if (!empty($params['open'])) {
        $where[] = "i.status IN ('issued', 'partially_paid') AND i.doc_type <> 'return'";
    }

    if (isset($params['issued_from'])) {
        $where[] = "i.issue_date >= '" . escape(erp_api_day($params['issued_from'])) . "'";
    }

    if (isset($params['issued_to'])) {
        $where[] = "i.issue_date <= '" . escape(erp_api_day($params['issued_to'])) . "'";
    }

    if (isset($params['updated_since'])) {
        $where[] = "i.updated_at >= '" . (int) $params['updated_since'] . "'";
    }

    $page = erp_api_page(erp_api_invoice_select(), $where, 'i.updated_at', 'i.id', $params, "FROM erp_invoices i", api_list_descending($params));

    $ids = array();

    foreach ($page['rows'] as $row) {
        $ids[] = (int) $row['id'];
    }

    $lines = erp_api_invoice_lines($ids);

    $out = array();

    foreach (erp_api_invoice_rows($page['rows']) as $row) {
        $out[] = erp_api_invoice_present($row, $lines[(int) $row['id']] ?? array());
    }

    api_ok_list($out, $page['limit'], $page['next_cursor'], $page['total']);
}

/**
 * One invoice row, or a 404. A draft is found only where the caller takes
 * drafts: it has no number and no printed document yet.
 *
 * @param int  $invoice_id
 * @param bool $drafts
 * @return array
 */
function erp_api_invoice_row($invoice_id, $drafts = false)
{
    $row = db_item(erp_api_invoice_select() . " WHERE i.id = '" . (int) $invoice_id . "'"
        . ($drafts ? '' : " AND i.status <> 'draft'") . " LIMIT 1");

    if (!is_array($row)) {
        api_fail_not_found(lang('Invoice'));
    }

    return erp_api_invoice_rows(array($row))[0];
}

function erp_api_invoices_get($params)
{
    $row = erp_api_invoice_row((int) $params['id'], true);

    $lines = erp_api_invoice_lines(array((int) $row['id']));

    api_ok(erp_api_invoice_present($row, $lines[(int) $row['id']] ?? array()));
}

function erp_api_document_present($filename, $content_type, $content)
{
    return array(
        'filename' => (string) $filename,
        'content_type' => (string) $content_type,
        'size' => strlen($content),
        'content_base64' => base64_encode($content),
    );
}

// What erp_api_document_present() returns.
function erp_api_document_schema()
{
    return array(
        'filename' => 'string',
        'content_type' => 'string',
        'size' => 'integer',
        'content_base64' => 'string',
    );
}

function erp_api_invoices_document($params)
{
    $row = erp_api_invoice_row((int) $params['id']);

    // The supplier's document is the invoice: the sales layout would show the
    // store as its seller (get_erp_invoice_pdf.php).
    if (!erp_archive_keeps_rendering((string) $row['direction'])) {
        api_fail(404, 'not_found', lang('A purchase invoice has no document of the store\'s own; the supplier\'s document is the invoice.'));
    }

    $pdf = erp_archive_pdf('invoice', (int) $row['id'], (string) $row['status']);

    if ($pdf === false) {
        api_fail(503, 'service_unavailable', lang('The PDF library is not installed.'));
    }

    $file_name = preg_replace('/[^A-Za-z0-9._-]+/', '_', (string) $row['full_number']);

    if (trim($file_name, '_') === '') {
        $file_name = 'invoice_' . (int) $row['id'];
    }

    erp_pdf_letters_api_warn('invoice', (int) $row['id'], (string) $row['full_number']);

    api_ok(erp_api_document_present($file_name . '.pdf', 'application/pdf', $pdf));
}

/* ---------------------------------------------------------------------------
   Receipts and payments
   --------------------------------------------------------------------------- */

function erp_api_receipt_select()
{
    return "SELECT c.*, c.id AS _sort, t.name AS cash_account_name, " . erp_account_copy_select('erp_cash_transactions', 'c', 'a') . ",
            (SELECT l.id FROM erp_account_transactions l WHERE l.doc_type = c.doc_type AND l.doc_id = c.id LIMIT 1) AS ledger_id,
            (SELECT r.id FROM erp_cash_transactions r WHERE r.doc_type = 'cancel' AND r.doc_id = c.id LIMIT 1) AS reversal_id,
            " . (erp_held_deposit_ready() ? "(SELECT h.held_deposit FROM erp_account_transactions h WHERE h.doc_type = c.doc_type AND h.doc_id = c.id LIMIT 1)" : '0') . " AS held_deposit,
            " . erp_held_deposit_tie_sql('c') . " AS gives_back_receipt_id,
            (SELECT COALESCE(SUM(IF((l.direction = 'credit') = (c.direction = 'in'), l.amount, -l.amount)), 0)
                FROM erp_account_transactions l WHERE l.doc_type = 'cash_rounding' AND l.doc_id = c.id) AS cash_rounding
        FROM erp_cash_transactions c
        LEFT JOIN erp_cash_accounts t ON t.id = c.cash_account_id
        LEFT JOIN erp_accounts a ON a.id = c.account_id";
}

/**
 * The invoices a page of receipts was allocated to, keyed by ledger row.
 *
 * @param array $ledger_ids
 * @return array  account_txn_id => [{invoice_id, invoice_number, opening_line_id, amount, over_allocated}],
 *                invoice_id 0 for one on a line of the account's opening balance
 */
function erp_api_receipt_settlements($ledger_ids)
{
    $ledger_ids = array_values(array_filter(array_map('intval', (array) $ledger_ids)));

    if (empty($ledger_ids)) {
        return array();
    }

    $rows = (array) db_items("SELECT s.account_txn_id, s.invoice_id, s.opening_txn_id, s.amount, i.full_number
        FROM " . pg_erp_settlements_sql('e.account_txn_id IN (' . implode(',', $ledger_ids) . ')') . " s
        LEFT JOIN erp_invoices i ON i.id = s.invoice_id
        ORDER BY s.id ASC");

    if (array_filter(array_column($rows, 'opening_txn_id'))) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/erp_opening_lines.php');
        $rows = erp_opening_lines_named($rows);
    }

    $out = array();
    $over = erp_over_allocated_receipts($ledger_ids);

    foreach ($rows as $row) {
        $out[(int) $row['account_txn_id']][] = array(
            'invoice_id' => (int) $row['invoice_id'],
            'invoice_number' => (string) $row['full_number'],
            'opening_line_id' => (int) $row['opening_txn_id'],
            'amount' => api_money($row['amount']),
            // What a return left on the invoice from this receipt, more than it asks for.
            'over_allocated' => api_money($over[(int) $row['account_txn_id']][(int) $row['invoice_id']]['own']['over'] ?? 0),
        );
    }

    return $out;
}

/**
 * What a receipt still holds that no invoice took, as its screen shows it: 0
 * for a cancelled one and for a bounced cheque's, whose movements cancel each
 * other out. The cheque is looked up only where one can stand. Of a deposit it
 * is what is still held (held_deposit.php); erp_api_receipt_present() names it.
 *
 * @param array $row          erp_api_receipt_row()
 * @param array $settlements  Its rows from erp_api_receipt_settlements()
 * @return int
 */
function erp_api_receipt_unallocated($row, $settlements)
{
    // What cash was rounded up by is in the till and on no account.
    $open = (int) $row['amount'] + min(0, (int) ($row['cash_rounding'] ?? 0)) - array_sum(array_column($settlements, 'amount'));

    if ((int) ($row['held_deposit'] ?? 0) > 0) {
        $open -= erp_held_deposit_gone(array('doc_id' => $row['id']) + $row);
    }

    if (((int) ($row['reversal_id'] ?? 0) > 0) || ((int) ($row['ledger_id'] ?? 0) <= 0) || ($open <= 0)) {
        return 0;
    }

    if (in_array((string) $row['payment_method'], array('cheque', 'other'), true)
        && (erp_cheque_allocation_refusal(erp_cheque_for_cash((int) $row['id'])) !== '')) {
        return 0;
    }

    return $open;
}

function erp_api_receipt_present($row, $settlements)
{
    $mark = (int) ($row['held_deposit'] ?? 0);
    $left = erp_api_receipt_unallocated($row, $settlements);

    return array(
        'id' => (int) $row['id'],
        'number' => (string) ($row['full_number'] ?? ''),
        'direction' => (string) $row['doc_type'],
        'date' => erp_api_date($row['doc_date']),
        'amount' => api_money($row['amount']),
        'currency' => (string) $row['currency'],
        'exchange_rate' => (float) $row['exchange_rate'],
        'amount_base' => api_money($row['amount_base']),
        'account_id' => (int) $row['account_id'],
        'account_title' => (string) ($row['account_title'] ?? ''),
        'cash_account_id' => (int) $row['cash_account_id'],
        'cash_account_name' => (string) ($row['cash_account_name'] ?? ''),
        'payment_method' => (string) $row['payment_method'],
        'description' => (string) $row['description'],
        'cancelled' => ((int) ($row['reversal_id'] ?? 0) > 0),
        'settlements' => $settlements,
        'unallocated' => api_money(($mark === 0) ? $left : 0),
        // Money to be given back is no money to allocate, so it is named apart.
        'held_deposit' => ($mark === 1),
        'deposit_left' => api_money(($mark === 1) ? $left : 0),
        'gives_back_receipt_id' => (($mark === 2) && ((int) ($row['gives_back_receipt_id'] ?? 0) > 0)) ? (int) $row['gives_back_receipt_id'] : null,
        'gives_back_receipt_number' => ($mark === 2) ? api_record_number($row['gives_back_receipt_number'] ?? '') : null,
        // What the money stands for less the cash that moved.
        'cash_rounding' => api_money($row['cash_rounding'] ?? 0),
        'created_at' => api_time($row['created_at']),
    );
}

// What erp_api_receipt_present() returns, declared for the OpenAPI document.
function erp_api_receipt_schema()
{
    return array(
        'id' => 'integer',
        'number' => 'string',
        'direction' => 'string',
        'date' => 'date?',
        'amount' => 'integer',
        'currency' => 'string',
        'exchange_rate' => 'number',
        'amount_base' => 'integer',
        'account_id' => 'integer',
        'account_title' => 'string',
        'cash_account_id' => 'integer',
        'cash_account_name' => 'string',
        'payment_method' => 'string',
        'description' => 'string',
        'cancelled' => 'boolean',
        'settlements' => array(array(
            'invoice_id' => 'integer',
            'invoice_number' => 'string',
            'opening_line_id' => 'integer',
            'amount' => 'integer',
            'over_allocated' => 'integer',
        )),
        'unallocated' => 'integer',
        'held_deposit' => 'boolean',
        'deposit_left' => 'integer',
        'gives_back_receipt_id' => 'integer?',
        'gives_back_receipt_number' => 'string?',
        'cash_rounding' => 'integer',
        'created_at' => 'datetime?',
    );
}

function erp_api_receipts_list($params)
{
    $where = array("c.doc_type IN ('collection', 'payment')");

    if (isset($params['account_id'])) {
        $where[] = "c.account_id = '" . (int) $params['account_id'] . "'";
    }

    if (isset($params['cash_account_id'])) {
        $where[] = "c.cash_account_id = '" . (int) $params['cash_account_id'] . "'";
    }

    if (isset($params['number'])) {
        $where[] = erp_receipt_number_select('c') . " = '" . escape($params['number']) . "'";
    }

    if (isset($params['direction'])) {
        $where[] = "c.doc_type = '" . escape($params['direction']) . "'";
    }

    if (isset($params['payment_method'])) {
        $where[] = "c.payment_method = '" . escape($params['payment_method']) . "'";
    }

    if (isset($params['from'])) {
        $where[] = "c.doc_date >= '" . escape(erp_api_day($params['from'])) . "'";
    }

    if (isset($params['to'])) {
        $where[] = "c.doc_date <= '" . escape(erp_api_day($params['to'])) . "'";
    }

    if (isset($params['created_since'])) {
        $where[] = "c.created_at >= '" . (int) $params['created_since'] . "'";
    }

    $page = erp_api_page(erp_api_receipt_select(), $where, '', 'c.id', $params, "FROM erp_cash_transactions c");

    $ledger_ids = array();

    foreach ($page['rows'] as $row) {
        $ledger_ids[] = (int) $row['ledger_id'];
    }

    $settlements = erp_api_receipt_settlements($ledger_ids);

    $out = array();

    foreach (api_rows_numbered($page['rows'], array('gives_back_receipt_id')) as $row) {
        $out[] = erp_api_receipt_present($row, $settlements[(int) $row['ledger_id']] ?? array());
    }

    api_ok_list($out, $page['limit'], $page['next_cursor'], $page['total']);
}

function erp_api_receipt_row($cash_id)
{
    $row = db_item(erp_api_receipt_select() . " WHERE c.id = '" . (int) $cash_id . "' AND c.doc_type IN ('collection', 'payment') LIMIT 1");

    if (!is_array($row)) {
        api_fail_not_found(lang('Receipt'));
    }

    return api_rows_numbered(array($row), array('gives_back_receipt_id'))[0];
}

function erp_api_receipts_get($params)
{
    $row = erp_api_receipt_row((int) $params['id']);

    $settlements = erp_api_receipt_settlements(array((int) $row['ledger_id']));

    api_ok(erp_api_receipt_present($row, $settlements[(int) $row['ledger_id']] ?? array()));
}

/**
 * What the paper of a receipt or a payment reads, or a 404 for a movement
 * that is not there or has no paper. Its file is loaded here, by the two
 * calls that need it.
 *
 * @param int $cash_id
 * @return array  erp_receipt_paper()
 */
function erp_api_receipt_paper($cash_id)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/erp/receipt_paper.php');

    $paper = erp_receipt_paper((int) $cash_id);

    if ($paper === null) {
        api_fail_not_found(lang('Receipt'));
    }

    if (($refusal = erp_receipt_paper_refusal($paper)) !== '') {
        api_fail(404, 'not_found', $refusal);
    }

    return $paper;
}

/**
 * The parts the paper's PDF cannot draw, among the warnings of the answer.
 *
 * @param array $paper  erp_receipt_paper()
 */
function erp_api_receipt_paper_warn(array $paper)
{
    if ($letters = erp_receipt_paper_letters($paper)) {
        api_answer_warnings(array(erp_pdf_letters_sentence($letters, erp_receipt_name($paper['receipt']))));
    }
}

function erp_api_receipts_document($params)
{
    $paper = erp_api_receipt_paper((int) $params['id']);

    $pdf = erp_invoice_pdf(erp_receipt_paper_html((int) $paper['receipt']['id'], $paper));

    if ($pdf === false) {
        api_fail(503, 'service_unavailable', lang('The PDF library is not installed.'));
    }

    erp_api_receipt_paper_warn($paper);

    api_ok(erp_api_document_present(erp_receipt_file_name($paper['receipt']) . '.pdf', 'application/pdf', $pdf));
}

function erp_api_receipts_email($params)
{
    $owner = erp_api_owner();

    if (!$owner['cash']) {
        api_fail(403, 'forbidden', lang('The application owner does not hold the ERP cash right.'));
    }

    $paper = erp_api_receipt_paper((int) $params['id']);
    $receipt_id = (int) $paper['receipt']['id'];

    if (!erp_mail_ready()) {
        api_fail(503, 'service_unavailable', lang('Sending documents by e-mail comes with the software update; run the update to use it.'));
    }

    if (($refusal = erp_receipt_mail_refusal($paper)) !== '') {
        api_fail(409, 'receipt_not_sendable', $refusal);
    }

    $to = trim((string) ($params['to'] ?? ''));
    $to = ($to !== '') ? $to : erp_receipt_mail_defaults($paper)['to'];
    $addresses = erp_mail_addresses($to);

    if ($addresses['error'] !== '') {
        api_fail_validation($addresses['error'], 'to');
    }

    if (erp_reconciliation_sender() === '') {
        api_fail_validation(lang('The store has no e-mail address to send from. Set one in Site Settings › Ecommerce › Store.'));
    }

    erp_api_receipt_paper_warn($paper);

    api_dry_run_stop('sent', 'erp_receipt_email', array('receipt_id' => $receipt_id, 'to' => $addresses['addresses']));

    $sent = erp_receipt_mail_send($receipt_id, implode(', ', $addresses['addresses']),
        (string) ($params['subject'] ?? ''), (string) ($params['message'] ?? ''), $owner['id']);

    if (empty($sent['success'])) {
        api_fail(503, 'service_unavailable', (string) $sent['error']);
    }

    erp_api_log(lang(array(
        'string' => 'ERP receipt {var:1} was e-mailed to {var:2} through the API.',
        'vars' => array(erp_receipt_name($paper['receipt']), implode(', ', $addresses['addresses'])),
    )));

    api_ok(array('receipt_id' => $receipt_id, 'to' => $addresses['addresses']));
}

function erp_api_receipts_create($params)
{
    $owner = erp_api_owner();

    // The panel keeps the till behind a right of its own; an application is
    // capped by what its owner holds, and the API's own ceiling does not know
    // this right, so it is read here.
    if (!$owner['cash']) {
        api_fail(403, 'forbidden', lang('The application owner does not hold the ERP cash right.'));
    }

    $account_id = (int) $params['account_id'];

    if (!is_array(erp_account($account_id))) {
        api_fail_validation(lang('That account could not be found.'), 'account_id');
    }

    $till = db_item("SELECT id, is_active FROM erp_cash_accounts WHERE id = '" . (int) $params['cash_account_id'] . "' LIMIT 1");

    if (!is_array($till)) {
        api_fail_validation(lang('That till or bank account could not be found.'), 'cash_account_id');
    }

    if ((int) $till['is_active'] !== 1) {
        api_fail_validation(lang('That till or bank account is not active.'), 'cash_account_id');
    }

    $direction = (string) ($params['direction'] ?? 'collection');

    $invoice_id = (int) ($params['invoice_id'] ?? 0);

    if ($invoice_id > 0) {
        $invoice = db_item("SELECT id, account_id, doc_type, status FROM erp_invoices WHERE id = '" . $invoice_id . "' LIMIT 1");

        if (!is_array($invoice) || ((string) $invoice['status'] === 'draft')) {
            api_fail_validation(lang('That invoice could not be found.'), 'invoice_id');
        }

        // A return (or any document that is not an invoice) is not closed by
        // money; erp_post_receipt() refuses it as well.
        if ((string) $invoice['doc_type'] !== 'invoice') {
            api_fail_validation(lang('That document is not an invoice; a receipt does not close it.'), 'invoice_id');
        }

        if ((int) $invoice['account_id'] !== $account_id) {
            api_fail_validation(lang('That invoice does not belong to this account.'), 'invoice_id');
        }
    }

    $data = array(
        'direction' => $direction,
        'account_id' => $account_id,
        'cash_account_id' => (int) $params['cash_account_id'],
        'amount' => (int) $params['amount'],
        'doc_date' => isset($params['date']) ? erp_api_day($params['date']) : date('Y-m-d'),
        'payment_method' => (string) ($params['payment_method'] ?? 'transfer'),
        'description' => mb_substr((string) ($params['description'] ?? ''), 0, 255),
        'invoice_id' => $invoice_id,
        'held_deposit' => !empty($params['held_deposit']),
        'created_by' => $owner['id'],
    );

    if (($refusal = erp_held_deposit_post_refusal($data)) !== '') {
        api_fail_validation($refusal, 'held_deposit');
    }

    if (isset($params['currency']) && (trim((string) $params['currency']) !== '')) {
        $data['currency'] = strtoupper(trim((string) $params['currency']));
        $data['exchange_rate'] = (float) ($params['exchange_rate'] ?? 0);
        $data['exchange_rate_source'] = 'api';
    }

    // The receipt function's own checks: the period lock, the currency and
    // rate, and the invoice it closes (its side and whether it is still open).
    $refusal = erp_post_receipt_check($data);

    if ($refusal !== '') {
        api_fail_validation($refusal, ($invoice_id > 0) ? 'invoice_id' : 'amount');
    }

    api_dry_run_stop('created', 'erp_receipt', array(
        'account_id' => $account_id,
        'cash_account_id' => (int) $data['cash_account_id'],
        'direction' => $direction,
        'amount' => (int) $data['amount'],
        'date' => $data['doc_date'],
        'invoice_id' => ($invoice_id > 0) ? $invoice_id : null,
        'held_deposit' => $data['held_deposit'],
    ));

    $posted = erp_post_receipt($data);

    if (empty($posted['success'])) {
        // The receipt function names what it refused; the field is the one it
        // most likely concerns, so a client can point at it.
        api_fail_validation((string) $posted['error'], ($invoice_id > 0) ? 'invoice_id' : 'amount');
    }

    $cash_id = (int) $posted['cash_id'];

    api_idempotency_written('erp_api_receipt_answer', array($cash_id, 201));

    erp_api_log(lang(array(
        'string' => 'ERP receipt #{var:1} for account #{var:2} was recorded through the API.',
        'vars' => array($cash_id, $account_id),
    )));

    erp_api_receipt_answer($cash_id, 201);
}

/** Answers one receipt with what it settles. */
function erp_api_receipt_answer($cash_id, $status)
{
    $row = erp_api_receipt_row((int) $cash_id);

    $settlements = erp_api_receipt_settlements(array((int) $row['ledger_id']));

    api_ok(erp_api_receipt_present($row, $settlements[(int) $row['ledger_id']] ?? array()), $status);
}

function erp_api_receipts_cancel($params)
{
    $owner = erp_api_owner();

    if (!$owner['cash']) {
        api_fail(403, 'forbidden', lang('The application owner does not hold the ERP cash right.'));
    }

    $row = erp_api_receipt_row((int) $params['id']);

    // Asked before the cheque and reason checks, so a second cancel says so
    // whatever else it sends.
    if (($refusal = erp_receipt_cancelled_refusal($row)) !== '') {
        api_fail_validation($refusal, 'id');
    }

    // A cheque's or note's movement is changed by the cheque's steps
    // (POST /erp/cheques/{id}/{step}), never cancelled on its own.
    $cheque = function_exists('erp_cheque_for_cash') ? erp_cheque_for_cash((int) $row['id']) : null;

    if ($cheque !== null) {
        api_fail(409, 'receipt_belongs_to_cheque', erp_cheque_receipt_refusal($cheque));
    }

    $reason = trim((string) ($params['reason'] ?? ''));

    if ($reason === '') {
        api_fail_validation(lang('The reason is required.'), 'reason');
    }

    // The cancel function's own checks, the period lock among them.
    $checked = erp_receipt_cancel_check((int) $row['id'], $reason);

    if ($checked['error'] !== '') {
        api_fail_validation($checked['error'], 'id');
    }

    api_dry_run_stop('cancelled', 'erp_receipt', array(
        'id' => (int) $row['id'],
        'amount' => (int) $checked['receipt']['amount'],
        'reopened_invoice_ids' => erp_txn_reopened_ids(erp_txn_settlements((int) $checked['receipt']['ledger_id'])),
    ));

    $cancelled = erp_receipt_cancel((int) $row['id'], $reason, $owner['id']);

    if (empty($cancelled['success'])) {
        api_fail_validation((string) $cancelled['error'], 'id');
    }

    erp_api_log(lang(array(
        'string' => 'ERP receipt #{var:1} was cancelled through the API: {var:2}',
        'vars' => array((int) $row['id'], $reason),
    )));

    $row = erp_api_receipt_row((int) $row['id']);

    $settlements = erp_api_receipt_settlements(array((int) $row['ledger_id']));

    api_ok(erp_api_receipt_present($row, $settlements[(int) $row['ledger_id']] ?? array()));
}

/* ---------------------------------------------------------------------------
   Tills
   --------------------------------------------------------------------------- */

// $country is the store's: it names the bank's local code.
function erp_api_cash_account_present($row, $country)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/bank_number.php');

    return array(
        'id' => (int) $row['id'],
        'name' => (string) $row['name'],
        'kind' => (string) $row['kind'],
        'currency' => (string) $row['currency'],
        'bank_name' => (string) $row['bank_name'],
        // One column holds both: an account without an IBAN keeps its number there.
        'iban' => (pg_bank_number_kind($row['iban']) === 'account') ? '' : (string) $row['iban'],
        'account_number' => (pg_bank_number_kind($row['iban']) === 'account') ? (string) $row['iban'] : '',
        'routing_code' => (string) ($row['routing_code'] ?? ''),
        'routing_code_label' => pg_bank_country_rules($country)['code'],
        'swift_code' => (string) ($row['swift_code'] ?? ''),
        'balance' => api_money($row['balance']),
        'is_active' => ((int) $row['is_active'] === 1),
    );
}

// What erp_api_cash_account_present() returns.
function erp_api_cash_account_schema()
{
    return array(
        'id' => 'integer',
        'name' => 'string',
        'kind' => 'string',
        'currency' => 'string',
        'bank_name' => 'string',
        'iban' => 'string',
        'account_number' => 'string',
        'routing_code' => 'string',
        'routing_code_label' => 'string',
        'swift_code' => 'string',
        'balance' => 'integer',
        'is_active' => 'boolean',
    );
}

function erp_api_cash_accounts_list($params)
{
    $where = array();

    if (isset($params['active'])) {
        $where[] = "is_active = '" . (!empty($params['active']) ? 1 : 0) . "'";
    }

    $rows = (array) db_items("SELECT * FROM erp_cash_accounts"
        . (empty($where) ? '' : ' WHERE ' . implode(' AND ', $where))
        . " ORDER BY sort_order ASC, id ASC");

    $out = array();

    foreach ($rows as $row) {
        $out[] = erp_api_cash_account_present($row, erp_default_country_code());
    }

    // A store has a handful of tills, never a page of them.
    api_ok_list($out, max(1, count($out)), null, count($out));
}

/* ---------------------------------------------------------------------------
   Delivery notes
   --------------------------------------------------------------------------- */

function erp_api_waybill_select()
{
    return "SELECT w.*, w.updated_at AS _sort, a.title AS live_account_title, o.order_number, i.full_number AS invoice_number
        FROM erp_waybills w
        LEFT JOIN erp_accounts a ON a.id = w.account_id
        LEFT JOIN orders o ON o.id = w.order_id
        LEFT JOIN erp_invoices i ON i.id = w.invoice_id";
}

function erp_api_waybill_lines($waybill_ids)
{
    $waybill_ids = array_values(array_filter(array_map('intval', (array) $waybill_ids)));

    if (empty($waybill_ids)) {
        return array();
    }

    $rows = (array) db_items("SELECT l.*, p.name AS product_sku
        FROM erp_waybill_items l
        LEFT JOIN products p ON p.id = l.product_id
        WHERE l.waybill_id IN (" . implode(',', $waybill_ids) . ")
        ORDER BY l.waybill_id ASC, l.line_no ASC, l.id ASC");

    $lines = array();

    foreach ($rows as $row) {
        $lines[(int) $row['waybill_id']][] = array(
            'id' => (int) $row['id'],
            'line_no' => (int) $row['line_no'],
            'product_id' => (int) $row['product_id'],
            'sku' => (string) ($row['product_sku'] ?? ''),
            'description' => (string) $row['description'],
            'quantity' => (float) $row['quantity'],
            'unit' => (string) $row['unit_code'],
        );
    }

    return $lines;
}

function erp_api_waybill_present($row, $lines)
{
    // The driver's identity number stays off the wire: it is on the printed
    // note because the road wants it there, not because an integration does.
    return array(
        'id' => (int) $row['id'],
        'number' => (string) $row['full_number'],
        'status' => (string) $row['status'],
        'account_id' => (int) $row['account_id'],
        'account_title' => erp_waybill_account_title($row),
        'order_id' => (int) $row['order_id'],
        'order_number' => (string) ($row['order_number'] ?? ''),
        'ship_to_id' => (int) ($row['ship_to_id'] ?? 0),
        'invoice_id' => (int) $row['invoice_id'],
        'invoice_number' => (string) ($row['invoice_number'] ?? ''),
        'issue_date' => erp_api_date($row['issue_date']),
        'ship_date' => erp_api_date($row['ship_date']),
        'ship_time' => ((string) $row['ship_time'] === '00:00:00') ? null : substr((string) $row['ship_time'], 0, 5),
        'carrier' => array(
            'title' => (string) $row['carrier_title'],
            'tax_number' => (string) $row['carrier_vkn'],
            'plate' => (string) $row['plate'],
            'driver_name' => (string) $row['driver_name'],
        ),
        'ship_to' => array(
            'title' => (string) $row['ship_to_title'],
            'line_1' => (string) $row['ship_to_address'],
            'district' => (string) $row['ship_to_district'],
            'city' => (string) $row['ship_to_city'],
            'state' => (string) ($row['ship_to_state'] ?? ''),
            'country' => (string) $row['ship_to_country'],
        ),
        'notes' => (string) $row['notes'],
        'lines' => $lines,
        'created_at' => api_time($row['created_at']),
        'updated_at' => api_time($row['updated_at']),
    );
}

// What erp_api_waybill_present() returns, declared for the OpenAPI document.
function erp_api_waybill_schema()
{
    return array(
        'id' => 'integer',
        'number' => 'string',
        'status' => 'string',
        'account_id' => 'integer',
        'account_title' => 'string',
        'order_id' => 'integer',
        'order_number' => 'string',
        'ship_to_id' => 'integer',
        'invoice_id' => 'integer',
        'invoice_number' => 'string',
        'issue_date' => 'date?',
        'ship_date' => 'date?',
        'ship_time' => 'string?',
        'carrier' => array(
            'title' => 'string',
            'tax_number' => 'string',
            'plate' => 'string',
            'driver_name' => 'string',
        ),
        'ship_to' => array(
            'title' => 'string',
            'line_1' => 'string',
            'district' => 'string',
            'city' => 'string',
            'state' => 'string',
            'country' => 'string',
        ),
        'notes' => 'string',
        'lines' => array(array(
            'id' => 'integer',
            'line_no' => 'integer',
            'product_id' => 'integer',
            'sku' => 'string',
            'description' => 'string',
            'quantity' => 'number',
            'unit' => 'string',
        )),
        'created_at' => 'datetime?',
        'updated_at' => 'datetime?',
    );
}

function erp_api_waybills_list($params)
{
    $where = array("w.status <> 'draft'");

    if (isset($params['account_id'])) {
        $where[] = "w.account_id = '" . (int) $params['account_id'] . "'";
    }

    if (isset($params['order_id'])) {
        $where[] = "w.order_id = '" . (int) $params['order_id'] . "'";
    }

    if (isset($params['invoice_id'])) {
        $where[] = "w.invoice_id = '" . (int) $params['invoice_id'] . "'";
    }

    if (isset($params['status'])) {
        $where[] = "w.status = '" . escape($params['status']) . "'";
    }

    if (isset($params['shipped_from'])) {
        $where[] = "w.ship_date >= '" . escape(erp_api_day($params['shipped_from'])) . "'";
    }

    if (isset($params['shipped_to'])) {
        $where[] = "w.ship_date <= '" . escape(erp_api_day($params['shipped_to'])) . "'";
    }

    if (isset($params['updated_since'])) {
        $where[] = "w.updated_at >= '" . (int) $params['updated_since'] . "'";
    }

    $page = erp_api_page(erp_api_waybill_select(), $where, 'w.updated_at', 'w.id', $params, "FROM erp_waybills w");

    $ids = array();

    foreach ($page['rows'] as $row) {
        $ids[] = (int) $row['id'];
    }

    $lines = erp_api_waybill_lines($ids);

    $out = array();

    foreach ($page['rows'] as $row) {
        $out[] = erp_api_waybill_present($row, $lines[(int) $row['id']] ?? array());
    }

    api_ok_list($out, $page['limit'], $page['next_cursor'], $page['total']);
}

function erp_api_waybills_get($params)
{
    erp_api_waybill_answer((int) $params['id']);
}

/**
 * Answer with one delivery note, or a 404.
 *
 * @param int $waybill_id
 * @param int $status  200, or 201 for a note just written
 * @return void
 */
function erp_api_waybill_answer($waybill_id, $status = 200)
{
    $row = db_item(erp_api_waybill_select() . " WHERE w.id = '" . (int) $waybill_id . "' AND w.status <> 'draft' LIMIT 1");

    if (!is_array($row)) {
        api_fail_not_found(lang('Delivery Note'));
    }

    $lines = erp_api_waybill_lines(array((int) $row['id']));

    api_ok(erp_api_waybill_present($row, $lines[(int) $row['id']] ?? array()), $status);
}

function erp_api_waybills_document($params)
{
    $row = db_item("SELECT id, full_number, status FROM erp_waybills WHERE id = '" . (int) $params['id'] . "' AND status <> 'draft' LIMIT 1");

    if (!is_array($row)) {
        api_fail_not_found(lang('Delivery Note'));
    }

    $pdf = erp_archive_pdf('waybill', (int) $row['id'], (string) $row['status']);

    if ($pdf === false) {
        api_fail(503, 'service_unavailable', lang('The PDF library is not installed.'));
    }

    $file_name = preg_replace('/[^A-Za-z0-9._-]+/', '_', (string) $row['full_number']);

    if (trim($file_name, '_') === '') {
        $file_name = 'waybill_' . (int) $row['id'];
    }

    erp_pdf_letters_api_warn('waybill', (int) $row['id'], (string) $row['full_number']);

    api_ok(erp_api_document_present($file_name . '.pdf', 'application/pdf', $pdf));
}

/* ---------------------------------------------------------------------------
   Expenses
   --------------------------------------------------------------------------- */

/**
 * A 503 for a store that has not run the update that brings the expense
 * tables (4.95): the routes are declared, the tables are not there yet.
 */
function erp_api_expenses_ready()
{
    if (!erp_expenses_ready()) {
        api_fail(503, 'service_unavailable', lang('Expenses come with the software update; run the update to use them.'));
    }
}

function erp_api_expense_category_present($row)
{
    return array(
        'id' => (int) $row['id'],
        'name' => (string) $row['name'],
        'code' => (string) $row['code'],
        'sort_order' => (int) $row['sort_order'],
        'active' => ((int) $row['is_active'] === 1),
        'tax_deductible' => !isset($row['tax_deductible']) || ((int) $row['tax_deductible'] === 1),
        'on_behalf' => erp_on_behalf_marked($row),
    );
}

// What erp_api_expense_category_present() returns.
function erp_api_expense_category_schema()
{
    return array(
        'id' => 'integer',
        'name' => 'string',
        'code' => 'string',
        'sort_order' => 'integer',
        'active' => 'boolean',
        'tax_deductible' => 'boolean',
        'on_behalf' => 'boolean',
    );
}

function erp_api_expense_categories_list($params)
{
    erp_api_expenses_ready();

    $out = array();

    // erp_expense_categories() writes the default list on a store's first
    // call, as the panel does.
    foreach (erp_expense_categories() as $row) {
        if (isset($params['active']) && (((int) $row['is_active'] === 1) !== !empty($params['active']))) {
            continue;
        }

        $out[] = erp_api_expense_category_present($row);
    }

    // A store has a few dozen categories at most, never a page of them.
    api_ok_list($out, max(1, count($out)), null, count($out));
}

/**
 * The expense rows with their category, their till and the receipt file in
 * use (the newest kept one; a replaced file stays behind it).
 *
 * @return string  SELECT ... FROM ... JOIN ..., for erp_api_page()
 */
function erp_api_expense_select()
{
    $kept = erp_archive_ready();

    return "SELECT e.*, e.updated_at AS _sort, c.name AS category_name, c.code AS category_code, t.name AS cash_account_name"
        . ($kept
            ? ", kf.id AS kept_file_id, kf.type AS kept_type, kf.size AS kept_size, kf.timestamp AS kept_at,
                (SELECT COUNT(*) FROM files f3 WHERE f3.erp_doc_type = 'expense' AND f3.erp_doc_id = e.id) AS kept_versions"
            : ", 0 AS kept_file_id, '' AS kept_type, 0 AS kept_size, 0 AS kept_at, 0 AS kept_versions") . "
        FROM erp_expenses e
        LEFT JOIN erp_expense_categories c ON c.id = e.category_id
        LEFT JOIN erp_cash_accounts t ON t.id = e.cash_account_id"
        . ($kept ? " LEFT JOIN files kf ON kf.id = (SELECT MAX(f2.id) FROM files f2 WHERE f2.erp_doc_type = 'expense' AND f2.erp_doc_id = e.id)" : '');
}

function erp_api_expense_present($row)
{
    $kept = !empty($row['kept_file_id']);

    return array(
        'id' => (int) $row['id'],
        'date' => erp_api_date($row['expense_date']),
        'category_id' => (int) $row['category_id'],
        'category_name' => (string) ($row['category_name'] ?? ''),
        'category_code' => (string) ($row['category_code'] ?? ''),
        'supplier' => (string) $row['supplier'],
        'supplier_tax_number' => (string) $row['supplier_tax_number'],
        'document_no' => (string) $row['document_no'],
        'description' => (string) $row['description'],
        'currency' => (string) $row['currency'],
        'exchange_rate' => (float) $row['exchange_rate'],
        'net_amount' => api_money($row['net_amount']),
        'tax_rate' => (float) $row['tax_rate'],
        'tax_amount' => api_money($row['tax_amount']),
        'total_amount' => api_money($row['total_amount']),
        'tax_only' => erp_expense_tax_only($row),
        'net_base' => api_money($row['net_base']),
        'tax_base' => api_money($row['tax_base']),
        'total_base' => api_money($row['total_base']),
        'tax_deductible' => ((int) $row['tax_deductible'] === 1),
        'on_behalf' => erp_on_behalf_marked($row),
        'status' => (string) $row['status'],
        'due_date' => erp_api_date($row['due_date']),
        'paid_date' => erp_api_date($row['paid_date']),
        'cash_account_id' => (int) $row['cash_account_id'],
        'cash_account_name' => (string) ($row['cash_account_name'] ?? ''),
        'payment_method' => (string) $row['payment_method'],
        'cash_id' => (int) $row['cash_id'],
        'cancel_reason' => (string) $row['cancel_reason'],
        'cancelled_at' => api_time($row['cancelled_at']),
        'recurrence_id' => (int) ($row['recurrence_id'] ?? 0),
        'receipt' => array(
            'kept' => $kept,
            'content_type' => $kept ? erp_expense_receipt_mime((string) $row['kept_type']) : '',
            'size' => $kept ? (int) $row['kept_size'] : 0,
            'kept_at' => $kept ? api_time($row['kept_at']) : null,
            'replaced' => $kept ? max(0, (int) $row['kept_versions'] - 1) : 0,
        ),
        'created_at' => api_time($row['created_at']),
        'updated_at' => api_time($row['updated_at']),
    );
}

// What erp_api_expense_present() returns, declared for the OpenAPI document.
function erp_api_expense_schema()
{
    return array(
        'id' => 'integer',
        'date' => 'date?',
        'category_id' => 'integer',
        'category_name' => 'string',
        'category_code' => 'string',
        'supplier' => 'string',
        'supplier_tax_number' => 'string',
        'document_no' => 'string',
        'description' => 'string',
        'currency' => 'string',
        'exchange_rate' => 'number',
        'net_amount' => 'integer',
        'tax_rate' => 'number',
        'tax_amount' => 'integer',
        'total_amount' => 'integer',
        'tax_only' => 'boolean',
        'net_base' => 'integer',
        'tax_base' => 'integer',
        'total_base' => 'integer',
        'tax_deductible' => 'boolean',
        'on_behalf' => 'boolean',
        'status' => 'string',
        'due_date' => 'date?',
        'paid_date' => 'date?',
        'cash_account_id' => 'integer',
        'cash_account_name' => 'string',
        'payment_method' => 'string',
        'cash_id' => 'integer',
        'cancel_reason' => 'string',
        'cancelled_at' => 'datetime?',
        'recurrence_id' => 'integer',
        'receipt' => array(
            'kept' => 'boolean',
            'content_type' => 'string',
            'size' => 'integer',
            'kept_at' => 'datetime?',
            'replaced' => 'integer',
        ),
        'created_at' => 'datetime?',
        'updated_at' => 'datetime?',
    );
}

function erp_api_expense_row($expense_id)
{
    $row = db_item(erp_api_expense_select() . " WHERE e.id = '" . (int) $expense_id . "' LIMIT 1");

    if (!is_array($row)) {
        api_fail_not_found(lang('Expense'));
    }

    return $row;
}

/**
 * The API's name for a field erp_expense_save() refused.
 *
 * @param string $field
 * @return string|null
 */
function erp_api_expense_field($field)
{
    if ((string) $field === '') {
        return null;
    }

    return ((string) $field === 'expense_date') ? 'date' : (string) $field;
}

/**
 * The bytes of a receipt sent as base64, checked before anything is written:
 * the size, and a type read from the bytes.
 *
 * @param string $value
 * @param string $field
 * @return string
 */
function erp_api_expense_receipt_bytes($value, $field)
{
    // A data: address pasted whole, and the line breaks some encoders add,
    // are both still the file.
    $value = preg_replace('/^data:[a-z0-9.+\/-]+;base64,/i', '', trim((string) $value));
    $bytes = base64_decode(preg_replace('/\s+/', '', (string) $value), true);

    if (($bytes === false) || ($bytes === '')) {
        api_fail_validation(lang(array('string' => '{var:1} is not valid base64.', 'vars' => $field)), $field);
    }

    if (strlen($bytes) > ERP_EXPENSE_FILE_MAX_BYTES) {
        api_fail_validation(lang(array('string' => 'The file can be at most {var:1} MB.', 'vars' => (int) (ERP_EXPENSE_FILE_MAX_BYTES / 1048576))), $field);
    }

    if (erp_expense_receipt_type($bytes) === '') {
        api_fail_validation(lang('Choose a picture (JPG, PNG, WEBP) or a PDF of the receipt.'), $field);
    }

    return $bytes;
}

/**
 * A till that can take a payment: there, and active. The currency is checked
 * by the expense functions, which know the expense's.
 *
 * @param int $cash_account_id
 */
function erp_api_expense_till($cash_account_id)
{
    $till = db_item("SELECT id, is_active FROM erp_cash_accounts WHERE id = '" . (int) $cash_account_id . "' LIMIT 1");

    if (!is_array($till)) {
        api_fail_validation(lang('That till or bank account could not be found.'), 'cash_account_id');
    }

    if ((int) $till['is_active'] !== 1) {
        api_fail_validation(lang('That till or bank account is not active.'), 'cash_account_id');
    }
}

/**
 * Money moves only with the till right: the scope on the key, and the right
 * of the key's owner in the panel, which the API's own ceiling does not know.
 */
function erp_api_expense_cash_gate()
{
    if (!api_has_scope(api_current_scopes(), 'erp_cash:write')) {
        api_fail_scope('erp_cash:write');
    }

    if (!erp_api_owner()['cash']) {
        api_fail(403, 'forbidden', lang('The application owner does not hold the ERP cash right.'));
    }
}

/**
 * Whether the key may put money back into a till: what
 * erp_api_expense_cash_gate() asks, as a yes or no for the cancel, which
 * judges a paid expense on its own locked row.
 *
 * @return bool
 */
function erp_api_expense_may_refund()
{
    return api_has_scope(api_current_scopes(), 'erp_cash:write') && !empty(erp_api_owner()['cash']);
}

function erp_api_expenses_list($params)
{
    erp_api_expenses_ready();

    $where = array();

    if (isset($params['category_id'])) {
        $where[] = "e.category_id = '" . (int) $params['category_id'] . "'";
    }

    if (isset($params['status'])) {
        $where[] = "e.status = '" . escape($params['status']) . "'";
    }

    if (isset($params['search']) && ($params['search'] !== '')) {
        $search = escape(escape_like($params['search']));
        $where[] = "(e.supplier LIKE '%" . $search . "%' OR e.supplier_tax_number LIKE '%" . $search . "%'"
            . " OR e.document_no LIKE '%" . $search . "%' OR e.description LIKE '%" . $search . "%')";
    }

    if (isset($params['from'])) {
        $where[] = "e.expense_date >= '" . escape(erp_api_day($params['from'])) . "'";
    }

    if (isset($params['to'])) {
        $where[] = "e.expense_date <= '" . escape(erp_api_day($params['to'])) . "'";
    }

    if (isset($params['updated_since'])) {
        $where[] = "e.updated_at >= '" . (int) $params['updated_since'] . "'";
    }

    $page = erp_api_page(erp_api_expense_select(), $where, 'e.updated_at', 'e.id', $params, "FROM erp_expenses e");

    $out = array();

    foreach ($page['rows'] as $row) {
        $out[] = erp_api_expense_present($row);
    }

    api_ok_list($out, $page['limit'], $page['next_cursor'], $page['total']);
}

function erp_api_expenses_get($params)
{
    erp_api_expenses_ready();

    api_ok(erp_api_expense_present(erp_api_expense_row((int) $params['id'])));
}

function erp_api_expenses_receipt($params)
{
    erp_api_expenses_ready();

    $row = erp_api_expense_row((int) $params['id']);
    $file = erp_archive_file('expense', (int) $row['id']);
    $bytes = ($file !== null) ? @file_get_contents($file['path']) : false;

    if (($bytes === false) || ($bytes === '')) {
        api_fail_not_found(lang('The receipt'));
    }

    // The day and the receipt number, the way the accountant's pack names it.
    $label = ((string) $row['document_no'] !== '') ? (string) $row['document_no'] : ('G' . (int) $row['id']);
    $extension = strtolower((string) $file['type']);
    $file_name = preg_replace('/[^A-Za-z0-9._-]+/', '_', (string) $row['expense_date'] . '_' . $label) . '.' . preg_replace('/[^a-z0-9]/', '', $extension);

    api_ok(erp_api_document_present($file_name, erp_expense_receipt_mime($extension), $bytes));
}

/**
 * Refuse the till path of a route marked 'moves_money_path' to a caller the
 * money tools are closed to: an app connected by sign-in over MCP
 * (pg_mcp_caller_money_closed()). Same answer as a route marked
 * 'moves_money'. The REST API and MCP for an application key or a team
 * devices session pass; includes/mcp/tools.php is loaded only over MCP.
 *
 * @param string $field
 */
function erp_api_till_path_gate($field)
{
    if (function_exists('pg_mcp_caller_money_closed') && pg_mcp_caller_money_closed()) {
        list($status, $code, $message) = pg_mcp_money_closed_refusal();
        api_fail($status, $code, $message, $field);
    }
}

function erp_api_expenses_create($params)
{
    erp_api_expenses_ready();

    $owner = erp_api_owner();
    $pay = isset($params['cash_account_id']);

    foreach (array('payment_method', 'paid_date') as $field) {
        if (!$pay && isset($params[$field])) {
            api_fail_validation(lang(array('string' => '{var:1} is only taken with cash_account_id.', 'vars' => $field)), $field);
        }
    }

    if ($pay) {
        erp_api_till_path_gate('cash_account_id');
        erp_api_expense_cash_gate();
        erp_api_expense_till((int) $params['cash_account_id']);
    }

    $base = erp_base_currency();
    $currency = strtoupper(trim((string) ($params['currency'] ?? '')));
    $currency = ($currency !== '') ? $currency : $base;

    // The save quietly keeps the store currency while foreign currency is
    // off; a caller who named another one is told instead.
    if (($currency !== $base) && (!erp_fx_enabled() || !erp_fx_currency_allowed($currency))) {
        api_fail_validation(lang('That currency is not enabled for the ERP.'), 'currency');
    }

    // Checked before the expense is written, so a bad file costs nothing.
    $bytes = (isset($params['receipt_base64']) && ($params['receipt_base64'] !== ''))
        ? erp_api_expense_receipt_bytes($params['receipt_base64'], 'receipt_base64')
        : null;

    $data = array(
        'expense_date' => erp_api_day($params['date']),
        'category_id' => (int) $params['category_id'],
        'supplier' => (string) ($params['supplier'] ?? ''),
        'supplier_tax_number' => (string) ($params['supplier_tax_number'] ?? ''),
        'document_no' => (string) ($params['document_no'] ?? ''),
        'description' => (string) ($params['description'] ?? ''),
        'currency' => $currency,
        'exchange_rate' => (float) ($params['exchange_rate'] ?? 0),
        'exchange_rate_source' => 'api',
        'amount' => (int) $params['amount'],
        'includes_tax' => array_key_exists('includes_tax', $params) ? !empty($params['includes_tax']) : true,
        'tax_rate' => (float) ($params['tax_rate'] ?? 0),
        'tax_amount' => isset($params['tax_amount']) ? (int) $params['tax_amount'] : null,
        'tax_only' => !empty($params['tax_only']),
        'tax_deductible' => array_key_exists('tax_deductible', $params) ? !empty($params['tax_deductible']) : erp_expense_category_deductible((int) ($params['category_id'] ?? 0)),
        'due_date' => isset($params['due_date']) ? erp_api_day($params['due_date']) : '',
    );

    // Left out, the category decides (erp_on_behalf_expense()).
    if (array_key_exists('on_behalf', $params)) {
        erp_api_on_behalf_check($params['on_behalf'], 'erp_expenses', 'on_behalf');
        $data['on_behalf'] = !empty($params['on_behalf']);
    }

    if ($pay) {
        $data['pay'] = true;
        $data['cash_account_id'] = (int) $params['cash_account_id'];
        $data['payment_method'] = (string) ($params['payment_method'] ?? 'cash');
        $data['paid_date'] = isset($params['paid_date']) ? erp_api_day($params['paid_date']) : '';
    }

    // The save function's own checks: the category, the period lock, the
    // figures and, for one paid on the spot, the payment day and the till.
    $checked = erp_expense_save_check($data);

    if ($checked['error'] !== '') {
        api_fail_validation($checked['error'], erp_api_expense_field($checked['field']));
    }

    api_dry_run_stop('created', 'erp_expense', array(
        'date' => $checked['columns']['expense_date'],
        'category_id' => (int) $checked['columns']['category_id'],
        'currency' => $checked['columns']['currency'],
        'net_amount' => (int) $checked['columns']['net_amount'],
        'tax_amount' => (int) $checked['columns']['tax_amount'],
        'total_amount' => (int) $checked['columns']['total_amount'],
        'tax_only' => erp_expense_tax_only($checked['columns']),
        'paid' => $checked['pay'],
        'cash_account_id' => $checked['pay'] ? (int) $data['cash_account_id'] : null,
        'receipt' => ($bytes !== null),
    ));

    $saved = erp_expense_save($data, $owner['id']);

    if (empty($saved['success'])) {
        api_fail_validation((string) $saved['error'], erp_api_expense_field((string) $saved['field']));
    }

    $expense_id = (int) $saved['id'];

    api_idempotency_written('erp_api_expense_answer', array($expense_id, 201));

    // The expense is in; a file that then fails to reach the disk shows as
    // receipt.kept false rather than undoing it.
    if ($bytes !== null) {
        erp_expense_keep_receipt($expense_id, $bytes, $owner['id'], false);
    }

    erp_api_log(lang(array(
        'string' => 'ERP expense #{var:1} was recorded through the API.',
        'vars' => $expense_id,
    )));

    erp_api_expense_answer($expense_id, 201);
}

/** Answers one expense. */
function erp_api_expense_answer($expense_id, $status)
{
    api_ok(erp_api_expense_present(erp_api_expense_row((int) $expense_id)), $status);
}

function erp_api_expenses_update($params)
{
    erp_api_expenses_ready();

    $owner = erp_api_owner();
    $existing = erp_expense((int) $params['id']);

    if ($existing === null) {
        api_fail_not_found(lang('Expense'));
    }

    $figure_fields = array('date', 'amount', 'includes_tax', 'tax_rate', 'tax_amount', 'tax_only', 'due_date', 'exchange_rate');

    // What left the till is not rewritten; said, rather than dropped.
    if ((string) $existing['status'] === 'paid') {
        foreach ($figure_fields as $field) {
            if (array_key_exists($field, $params)) {
                api_fail_validation(lang('A paid expense keeps its date and its figures: they are what left the till.'), $field);
            }
        }
    }

    $sent = function ($field) use ($params) {
        return array_key_exists($field, $params);
    };
    $due = (string) $existing['due_date'];

    $data = array(
        'expense_date' => $sent('date') ? erp_api_day($params['date']) : (string) $existing['expense_date'],
        'category_id' => $sent('category_id') ? (int) $params['category_id'] : (int) $existing['category_id'],
        'supplier' => $sent('supplier') ? (string) $params['supplier'] : (string) $existing['supplier'],
        'supplier_tax_number' => $sent('supplier_tax_number') ? (string) $params['supplier_tax_number'] : (string) $existing['supplier_tax_number'],
        'document_no' => $sent('document_no') ? (string) $params['document_no'] : (string) $existing['document_no'],
        'description' => $sent('description') ? (string) $params['description'] : (string) $existing['description'],
        'tax_deductible' => $sent('tax_deductible') ? !empty($params['tax_deductible']) : ((int) $existing['tax_deductible'] === 1),
        'currency' => (string) $existing['currency'],
        'exchange_rate' => $sent('exchange_rate') ? (float) $params['exchange_rate'] : (float) $existing['exchange_rate'],
        'exchange_rate_date' => (string) $existing['exchange_rate_date'],
        'exchange_rate_source' => $sent('exchange_rate') ? 'api' : (string) $existing['exchange_rate_source'],
        'due_date' => $sent('due_date')
            ? (((string) $params['due_date'] === '') ? '' : erp_api_day($params['due_date']))
            : (($due > '0000-00-00') ? $due : ''),
    );

    if ($sent('on_behalf')) {
        erp_api_on_behalf_check($params['on_behalf'], 'erp_expenses', 'on_behalf');
        $data['on_behalf'] = !empty($params['on_behalf']);
    }

    $data['tax_only'] = $sent('tax_only') ? !empty($params['tax_only']) : erp_expense_tax_only($existing);

    if ($sent('amount') || $sent('includes_tax') || $sent('tax_rate') || $sent('tax_amount') || $sent('tax_only')) {
        // One that is all tax keeps no net to work from.
        $includes_tax = ($sent('includes_tax') && !$data['tax_only']) ? !empty($params['includes_tax']) : true;

        // Without a new amount the one kept is used, as a total or as a net
        // to match what includes_tax now says.
        $data['amount'] = $sent('amount')
            ? (int) $params['amount']
            : ($includes_tax ? (int) $existing['total_amount'] : (int) $existing['net_amount']);
        $data['includes_tax'] = $includes_tax;
        $data['tax_rate'] = $sent('tax_rate') ? (float) $params['tax_rate'] : (float) $existing['tax_rate'];
        $data['tax_amount'] = ($sent('tax_amount') && ((string) $params['tax_amount'] !== '')) ? (int) $params['tax_amount'] : null;
    } else {
        // The figures as they are: the kept total, VAT and rate give back
        // the same net to the kurus.
        $data['amount'] = (int) $existing['total_amount'];
        $data['includes_tax'] = true;
        $data['tax_rate'] = (float) $existing['tax_rate'];
        $data['tax_amount'] = (int) $existing['tax_amount'];
    }

    $checked = erp_expense_save_check($data, (int) $existing['id']);

    if ($checked['error'] !== '') {
        api_fail_validation($checked['error'], erp_api_expense_field($checked['field']));
    }

    api_dry_run_stop('updated', 'erp_expense', array(
        'id' => (int) $existing['id'],
        'changed' => array_values(array_filter(array('date', 'category_id', 'amount', 'includes_tax', 'tax_rate', 'tax_amount', 'tax_only', 'tax_deductible', 'on_behalf', 'supplier', 'supplier_tax_number', 'document_no', 'description', 'due_date', 'exchange_rate'), $sent)),
    ));

    $saved = erp_expense_save($data, $owner['id'], (int) $existing['id']);

    if (empty($saved['success'])) {
        api_fail_validation((string) $saved['error'], erp_api_expense_field((string) $saved['field']));
    }

    erp_api_log(lang(array(
        'string' => 'ERP expense #{var:1} was changed through the API.',
        'vars' => (int) $existing['id'],
    )));

    api_ok(erp_api_expense_present(erp_api_expense_row((int) $existing['id'])));
}

function erp_api_expenses_pay($params)
{
    erp_api_expenses_ready();

    $owner = erp_api_owner();

    if (!$owner['cash']) {
        api_fail(403, 'forbidden', lang('The application owner does not hold the ERP cash right.'));
    }

    $row = erp_api_expense_row((int) $params['id']);

    erp_api_expense_till((int) $params['cash_account_id']);

    $payment = array(
        'cash_account_id' => (int) $params['cash_account_id'],
        'payment_method' => (string) ($params['payment_method'] ?? 'cash'),
        'paid_date' => isset($params['date']) ? erp_api_day($params['date']) : date('Y-m-d'),
    );

    // The pay function's own checks: waiting to be paid, the day, the
    // period lock and the till's currency.
    $checked = erp_expense_pay_check((int) $row['id'], $payment);

    if ($checked['error'] !== '') {
        api_fail_validation($checked['error']);
    }

    api_dry_run_stop('paid', 'erp_expense', array(
        'id' => (int) $row['id'],
        'cash_account_id' => $payment['cash_account_id'],
        'amount' => (int) $checked['expense']['total_amount'],
        'date' => $payment['paid_date'],
    ));

    $paid = erp_expense_pay((int) $row['id'], $payment, $owner['id']);

    if (empty($paid['success'])) {
        api_fail_validation((string) $paid['error']);
    }

    erp_api_log(lang(array(
        'string' => 'ERP expense #{var:1} was paid through the API.',
        'vars' => (int) $row['id'],
    )));

    api_ok(erp_api_expense_present(erp_api_expense_row((int) $row['id'])));
}

function erp_api_expenses_cancel($params)
{
    erp_api_expenses_ready();

    $owner = erp_api_owner();
    $row = erp_api_expense_row((int) $params['id']);

    if ((string) $row['status'] === 'cancelled') {
        api_fail_validation(lang('That expense has already been cancelled.'), 'id');
    }

    // Cancelling a paid expense puts its money back into the till.
    if ((string) $row['status'] === 'paid') {
        erp_api_till_path_gate('id');
        erp_api_expense_cash_gate();
    }

    $reason = trim((string) ($params['reason'] ?? ''));

    if ($reason === '') {
        api_fail_validation(lang('The reason is required.'), 'reason');
    }

    // The cancel function's own checks, the period lock of the expense and
    // of its payment among them.
    $checked = erp_expense_cancel_check((int) $row['id'], $reason);

    if ($checked['error'] !== '') {
        api_fail_validation($checked['error'], 'id');
    }

    api_dry_run_stop('cancelled', 'erp_expense', array(
        'id' => (int) $row['id'],
        'amount' => (int) $checked['expense']['total_amount'],
        'refunded_cash_account_id' => is_array($checked['movement']) ? (int) $checked['movement']['cash_account_id'] : null,
    ));

    $cancelled = erp_expense_cancel((int) $row['id'], $reason, $owner['id'], erp_api_expense_may_refund());

    if (empty($cancelled['success'])) {
        api_fail_validation((string) $cancelled['error'], 'id');
    }

    erp_api_log(lang(array(
        'string' => 'ERP expense #{var:1} was cancelled through the API: {var:2}',
        'vars' => array((int) $row['id'], $reason),
    )));

    api_ok(erp_api_expense_present(erp_api_expense_row((int) $row['id'])));
}

/**
 * Answer a receipt file that was not kept, by erp_expense_keep_receipt()'s
 * code.
 *
 * @param string $code
 * @param string $error
 */
function erp_api_expense_receipt_fail($code, $error)
{
    switch ((string) $code) {
        case 'exists':
            api_fail(409, 'expense_has_receipt', lang('This expense already has its receipt. Send replace true to take the new file in its place.'), 'replace');
            break;
        case 'not_ready':
            api_fail(503, 'service_unavailable', (string) $error);
            break;
        case 'disk':
            api_fail_server((string) $error);
            break;
        case 'refused':
            api_fail_validation((string) $error, 'replace');
            break;
        default:
            api_fail_validation((string) $error, 'content_base64');
    }
}

function erp_api_expenses_receipt_put($params)
{
    erp_api_expenses_ready();

    $owner = erp_api_owner();
    $row = erp_api_expense_row((int) $params['id']);
    $bytes = erp_api_expense_receipt_bytes($params['content_base64'], 'content_base64');

    // The keep function's own checks: a file already kept, and whether it
    // may still be replaced.
    $checked = erp_expense_receipt_check((int) $row['id'], $bytes, !empty($params['replace']));

    if ($checked['error'] !== '') {
        erp_api_expense_receipt_fail($checked['code'], $checked['error']);
    }

    api_dry_run_stop(($checked['existing'] !== null) ? 'replaced' : 'created', 'erp_expense_receipt', array(
        'id' => (int) $row['id'],
        'type' => $checked['extension'],
        'size' => strlen($bytes),
    ));

    $kept = erp_expense_keep_receipt((int) $row['id'], $bytes, $owner['id'], !empty($params['replace']));

    if (empty($kept['success'])) {
        erp_api_expense_receipt_fail((string) $kept['code'], (string) $kept['error']);
    }

    if ($kept['replaced']) {
        erp_api_log(lang(array(
            'string' => 'The receipt of ERP expense #{var:1} was replaced through the API.',
            'vars' => (int) $row['id'],
        )));
    } else {
        erp_api_log(lang(array(
            'string' => 'The receipt of ERP expense #{var:1} was kept through the API.',
            'vars' => (int) $row['id'],
        )));
    }

    api_ok(erp_api_expense_present(erp_api_expense_row((int) $row['id'])));
}

/* ---------------------------------------------------------------------------
   Quotes
   --------------------------------------------------------------------------- */

/**
 * A 503 for a store that has not run the update that brings the quote table
 * (4.92).
 */
function erp_api_quotes_ready()
{
    if (!erp_quotes_ready()) {
        api_fail(503, 'service_unavailable', lang('Quotes come with the software update; run the update to use them.'));
    }
}

/**
 * The quote rows with the columns erp_quote() gives the presenter. form_data
 * stays out: it is the form as it was typed, kept for the invoice draft, and
 * a page of it is a lot of text nobody reads. Every column
 * erp_signature_document_hash_quote() covers is read here: a column left out
 * would read every signed quote as changed.
 *
 * @return string  SELECT ... FROM ... JOIN ..., for erp_api_page()
 */
function erp_api_quote_select()
{
    return "SELECT q.id, q.full_number, q.account_id, q.issue_date, q.valid_until, q.currency, q.exchange_rate,
            q.subtotal, q.discount_total, q.tax_total, q.tax2_total, q.withholding_total, q.grand_total, q.grand_total_base,
            q.status, q.invoice_id, q.line_data, q.notes, q.decided_at, q.created_at, q.updated_at, q.updated_at AS _sort,
            a.title AS account_title, i.status AS invoice_status, i.full_number AS invoice_number
        FROM erp_quotes q
        LEFT JOIN erp_accounts a ON a.id = q.account_id
        LEFT JOIN erp_invoices i ON i.id = q.invoice_id";
}

/**
 * The lines of a page of quotes, keyed by quote, with the product codes read
 * in one query.
 *
 * @param array $rows  Quote rows carrying line_data
 * @return array  quote_id => lines
 */
function erp_api_quote_lines($rows)
{
    $decoded = array();
    $product_ids = array();

    foreach ((array) $rows as $row) {
        $decoded[(int) $row['id']] = erp_quote_lines($row);

        foreach ($decoded[(int) $row['id']] as $line) {
            if ((int) ($line['product_id'] ?? 0) > 0) {
                $product_ids[] = (int) $line['product_id'];
            }
        }
    }

    $skus = array();

    if (!empty($product_ids)) {
        foreach ((array) db_items("SELECT id, name FROM products WHERE id IN (" . implode(',', array_unique($product_ids)) . ")") as $product) {
            $skus[(int) $product['id']] = (string) $product['name'];
        }
    }

    $lines = array();

    foreach ($decoded as $quote_id => $quote_lines) {
        $lines[$quote_id] = array();

        foreach ($quote_lines as $index => $line) {
            $lines[$quote_id][] = erp_api_quote_line_present($line, $index + 1, $skus[(int) ($line['product_id'] ?? 0)] ?? '');
        }
    }

    return $lines;
}

/**
 * One quote line. The lines are kept on the quote as they were worked out,
 * shaped like erp_invoice_items rows but without an id of their own.
 *
 * @param array  $line
 * @param int    $position  The line's place, for a line saved without line_no
 * @param string $sku
 * @return array
 */
function erp_api_quote_line_present($line, $position, $sku)
{
    return array(
        'line_no' => (int) ($line['line_no'] ?? $position),
        'product_id' => (int) ($line['product_id'] ?? 0),
        'sku' => (string) $sku,
        'description' => (string) ($line['description'] ?? ''),
        'quantity' => (float) ($line['quantity'] ?? 0),
        'unit' => (string) ($line['unit_code'] ?? ''),
        'unit_price' => api_money($line['unit_price'] ?? 0),
        'unit_price_exact' => erp_price_exact($line, 'unit_price'),
        'discount_rate' => (float) ($line['discount_rate'] ?? 0),
        'offer_id' => (int) ($line['offer_id'] ?? 0),
        'offer_discount_rate' => (float) ($line['offer_discount_rate'] ?? 0),
        'discount_amount' => api_money($line['discount_amount'] ?? 0),
        'tax_rate' => (float) ($line['tax_rate'] ?? 0),
        'tax_total' => api_money($line['tax_total'] ?? 0),
        'tax2_rate' => (float) ($line['tax2_rate'] ?? 0),
        'tax2_amount' => api_money($line['tax2_amount'] ?? 0),
        'withholding_rate' => (float) ($line['withholding_rate'] ?? 0),
        'withholding_code' => (string) ($line['withholding_code'] ?? ''),
        'withholding_amount' => api_money($line['withholding_amount'] ?? 0),
        'line_total' => api_money($line['line_total'] ?? 0),
        'on_behalf' => erp_on_behalf_marked($line),
    );
}

/**
 * The signatures of a page of quotes, keyed by quote, read in one query.
 * Every column the seal covers is read so the seal can be checked; what
 * leaves the server is decided by erp_api_quote_signature_present().
 *
 * @param array $quote_ids
 * @return array  quote_id => erp_signatures row
 */
function erp_api_quote_signatures($quote_ids)
{
    $ids = array();

    foreach ((array) $quote_ids as $id) {
        if ((int) $id > 0) {
            $ids[(int) $id] = (int) $id;
        }
    }

    if (empty($ids) || !erp_signatures_ready()) {
        return array();
    }

    $signatures = array();

    foreach ((array) db_items("SELECT doc_type, doc_id, file_id, image_hash, document_hash, signer_name, signed_at,
            ip_address, user_agent, user_id, seal
        FROM erp_signatures
        WHERE doc_type = 'quote' AND doc_id IN (" . implode(',', $ids) . ")") as $signature) {
        $signatures[(int) $signature['doc_id']] = $signature;
    }

    return $signatures;
}

/**
 * A quote's signature, or null while it carries none. document_changed is
 * the quote screen's own reading (edit_erp_quote.php): only a stored hash
 * that no longer matches counts as a change. The drawing, its file, the
 * address and the browser stay with the panel: they are evidence about a
 * person, not data an integration needs.
 *
 * @param array      $quote      The quote row, with the columns the hash covers
 * @param array|null $signature  erp_signatures row
 * @return array|null
 */
function erp_api_quote_signature_present($quote, $signature)
{
    if (!is_array($signature)) {
        return null;
    }

    return array(
        'signer_name' => (string) $signature['signer_name'],
        'signed_at' => api_time($signature['signed_at']),
        'document_changed' => (erp_signature_document_matches($signature, $quote) === false),
        'seal_valid' => erp_signature_verify($signature),
    );
}

// What erp_api_quote_signature_present() returns, declared for the OpenAPI document.
function erp_api_quote_signature_schema()
{
    return array(
        'signer_name' => 'string',
        'signed_at' => 'datetime',
        'document_changed' => 'boolean',
        'seal_valid' => 'boolean',
    );
}

/**
 * The customer's last answer through the guest link, or null. waiting turns
 * false once anything else happened to the quote.
 *
 * @param array $answers  From erp_quote_answers_of(), newest first
 * @return array|null
 */
function erp_api_quote_customer_answer_present(array $answers)
{
    if (empty($answers)) {
        return null;
    }

    return array(
        'kind' => $answers[0]['kind'],
        'note' => $answers[0]['note'],
        'answered_at' => api_time($answers[0]['at']),
        'waiting' => $answers[0]['waiting'],
    );
}

// What erp_api_quote_customer_answer_present() returns, declared for the OpenAPI document.
function erp_api_quote_customer_answer_schema()
{
    return array(
        'kind' => 'string',
        'note' => 'string',
        'answered_at' => 'datetime',
        'waiting' => 'boolean',
    );
}

/**
 * @param array      $row
 * @param array      $lines      From erp_api_quote_lines()
 * @param array|null $signature  erp_signatures row, null for an unsigned quote
 * @param array      $answers    From erp_quote_answers(), of this quote
 * @return array
 */
function erp_api_quote_present($row, $lines, $signature = null, array $answers = array())
{
    // An invoiced quote whose draft was deleted names no invoice any more;
    // erp_quote_state() reads it as accepted again.
    $invoiced = ((string) ($row['invoice_status'] ?? '') !== '');

    return array(
        'id' => (int) $row['id'],
        'number' => (string) $row['full_number'],
        'status' => (string) $row['status'],
        'state' => erp_quote_state($row),
        'account_id' => (int) $row['account_id'],
        'account_title' => (string) ($row['account_title'] ?? ''),
        'issue_date' => erp_api_date($row['issue_date']),
        'valid_until' => erp_api_date($row['valid_until']),
        'currency' => (string) $row['currency'],
        'exchange_rate' => (float) $row['exchange_rate'],
        'totals' => array(
            'subtotal' => api_money($row['subtotal']),
            'discount' => api_money($row['discount_total']),
            'tax' => api_money($row['tax_total']),
            'tax2' => api_money($row['tax2_total']),
            'withholding' => api_money($row['withholding_total']),
            'grand_total' => api_money($row['grand_total']),
            'grand_total_base' => api_money($row['grand_total_base']),
        ),
        'invoice_id' => $invoiced ? (int) $row['invoice_id'] : 0,
        'invoice_number' => $invoiced ? (string) ($row['invoice_number'] ?? '') : '',
        'invoice_status' => $invoiced ? (string) $row['invoice_status'] : '',
        'notes' => (string) $row['notes'],
        'lines' => $lines,
        'signature' => erp_api_quote_signature_present($row, $signature),
        'customer_answer' => erp_api_quote_customer_answer_present($answers),
        'decided_at' => api_time($row['decided_at']),
        'created_at' => api_time($row['created_at']),
        'updated_at' => api_time($row['updated_at']),
    );
}

// What erp_api_quote_present() returns, declared for the OpenAPI document.
function erp_api_quote_schema()
{
    return array(
        'id' => 'integer',
        'number' => 'string',
        'status' => 'string',
        'state' => 'string',
        'account_id' => 'integer',
        'account_title' => 'string',
        'issue_date' => 'date?',
        'valid_until' => 'date?',
        'currency' => 'string',
        'exchange_rate' => 'number',
        'totals' => array(
            'subtotal' => 'integer',
            'discount' => 'integer',
            'tax' => 'integer',
            'tax2' => 'integer',
            'withholding' => 'integer',
            'grand_total' => 'integer',
            'grand_total_base' => 'integer',
        ),
        'invoice_id' => 'integer',
        'invoice_number' => 'string',
        'invoice_status' => 'string',
        'notes' => 'string',
        'lines' => array(array(
            'line_no' => 'integer',
            'product_id' => 'integer',
            'sku' => 'string',
            'description' => 'string',
            'quantity' => 'number',
            'unit' => 'string',
            'unit_price' => 'integer',
            'unit_price_exact' => 'string',
            'discount_rate' => 'number',
            'offer_id' => 'integer',
            'offer_discount_rate' => 'number',
            'discount_amount' => 'integer',
            'tax_rate' => 'number',
            'tax_total' => 'integer',
            'tax2_rate' => 'number',
            'tax2_amount' => 'integer',
            'withholding_rate' => 'number',
            'withholding_code' => 'string',
            'withholding_amount' => 'integer',
            'line_total' => 'integer',
            'on_behalf' => 'boolean',
        )),
        // A nested object cannot be nullable inline; a nullable reference can.
        'signature' => 'ErpQuoteSignature?',
        'customer_answer' => 'ErpQuoteCustomerAnswer?',
        'decided_at' => 'datetime?',
        'created_at' => 'datetime?',
        'updated_at' => 'datetime?',
    );
}

function erp_api_quotes_list($params)
{
    erp_api_quotes_ready();

    $where = array();
    $today = escape(date('Y-m-d'));

    // The states erp_quote_rows() filters the panel list by, worked out the
    // way erp_quote_state() names them, so the filter and the state field
    // agree on every row.
    switch ((string) ($params['status'] ?? '')) {
        case 'open':
            $where[] = "q.status = 'open' AND (q.valid_until = '0000-00-00' OR q.valid_until >= '" . $today . "')";
            break;
        case 'expired':
            $where[] = "q.status = 'open' AND q.valid_until > '0000-00-00' AND q.valid_until < '" . $today . "'";
            break;
        case 'accepted':
            $where[] = "(q.status = 'accepted' OR (q.status = 'invoiced' AND (i.id IS NULL OR i.status = 'cancelled')))";
            break;
        case 'invoiced':
            $where[] = "q.status = 'invoiced' AND i.id IS NOT NULL AND i.status <> 'cancelled'";
            break;
        case 'rejected':
        case 'cancelled':
            $where[] = "q.status = '" . escape($params['status']) . "'";
            break;
    }

    if (isset($params['account_id'])) {
        $where[] = "q.account_id = '" . (int) $params['account_id'] . "'";
    }

    if (isset($params['number']) && ($params['number'] !== '')) {
        $where[] = "q.full_number = '" . escape($params['number']) . "'";
    }

    if (isset($params['issued_from'])) {
        $where[] = "q.issue_date >= '" . escape(erp_api_day($params['issued_from'])) . "'";
    }

    if (isset($params['issued_to'])) {
        $where[] = "q.issue_date <= '" . escape(erp_api_day($params['issued_to'])) . "'";
    }

    if (isset($params['updated_since'])) {
        $where[] = "q.updated_at >= '" . (int) $params['updated_since'] . "'";
    }

    // Before the update that brings the signature table no quote is signed:
    // asking for signed ones finds none, asking for unsigned ones finds all.
    if (isset($params['signed'])) {
        if (erp_signatures_ready()) {
            $where[] = ($params['signed'] ? '' : 'NOT ') . "EXISTS (SELECT 1 FROM erp_signatures s WHERE s.doc_type = 'quote' AND s.doc_id = q.id)";
        } elseif ($params['signed']) {
            $where[] = '1 = 0';
        }
    }

    $page = erp_api_page(erp_api_quote_select(), $where, 'q.updated_at', 'q.id', $params,
        "FROM erp_quotes q LEFT JOIN erp_invoices i ON i.id = q.invoice_id", api_list_descending($params));

    $lines = erp_api_quote_lines($page['rows']);
    $signatures = erp_api_quote_signatures(array_column($page['rows'], 'id'));
    $answers = erp_quote_answers(array_column($page['rows'], 'id'));

    $out = array();

    foreach ($page['rows'] as $row) {
        $out[] = erp_api_quote_present($row, $lines[(int) $row['id']] ?? array(), $signatures[(int) $row['id']] ?? null, $answers[(int) $row['id']] ?? array());
    }

    api_ok_list($out, $page['limit'], $page['next_cursor'], $page['total']);
}

function erp_api_quotes_get($params)
{
    erp_api_quotes_ready();

    $quote = erp_quote((int) $params['id']);

    if ($quote === null) {
        api_fail_not_found(lang('Sales quote'));
    }

    $lines = erp_api_quote_lines(array($quote));
    $answers = erp_quote_answers(array((int) $quote['id']));

    api_ok(erp_api_quote_present($quote, $lines[(int) $quote['id']] ?? array(), erp_signature('quote', (int) $quote['id']), $answers[(int) $quote['id']] ?? array()));
}

/* ---------------------------------------------------------------------------
   Cheques and promissory notes
   --------------------------------------------------------------------------- */

/**
 * A 503 for a store that has not run the update that brings the cheque table
 * (4.101).
 */
function erp_api_cheques_ready()
{
    if (!erp_cheques_ready()) {
        api_fail(503, 'service_unavailable', lang('Cheques and notes come with the software update; run the update to use them.'));
    }
}

/**
 * The cheque rows with the account and till names erp_cheque() joins.
 *
 * @return string  SELECT ... FROM ... JOIN ..., for erp_api_page()
 */
function erp_api_cheque_select()
{
    return "SELECT c.*, c.updated_at AS _sort, " . erp_account_copy_select('erp_cheques', 'c', 'a') . ", e.title AS endorsed_title,
            p.name AS portfolio_name, b.name AS bank_till_name
        FROM erp_cheques c
        LEFT JOIN erp_accounts a ON a.id = c.account_id
        LEFT JOIN erp_accounts e ON e.id = c.endorsed_account_id
        LEFT JOIN erp_cash_accounts p ON p.id = c.portfolio_till_id
        LEFT JOIN erp_cash_accounts b ON b.id = c.bank_till_id";
}

function erp_api_cheque_present($row)
{
    return array(
        'id' => (int) $row['id'],
        'kind' => (string) $row['kind'],
        'direction' => (string) $row['direction'],
        'status' => (string) $row['status'],
        'account_id' => (int) $row['account_id'],
        'account_title' => (string) ($row['account_title'] ?? ''),
        'amount' => api_money($row['amount']),
        'currency' => (string) $row['currency'],
        'amount_base' => api_money($row['amount_base']),
        'date' => erp_api_date($row['doc_date']),
        'due_date' => erp_api_date($row['due_date']),
        'serial_no' => (string) $row['serial_no'],
        'bank_name' => (string) $row['bank_name'],
        'branch' => (string) $row['branch'],
        'drawer' => (string) $row['drawer'],
        'portfolio_cash_account_id' => (int) $row['portfolio_till_id'],
        'portfolio_cash_account_name' => (string) ($row['portfolio_name'] ?? ''),
        'bank_cash_account_id' => (int) $row['bank_till_id'],
        'bank_cash_account_name' => (string) ($row['bank_till_name'] ?? ''),
        'endorsed_account_id' => (int) $row['endorsed_account_id'],
        'endorsed_account_title' => (string) ($row['endorsed_title'] ?? ''),
        'open_cash_id' => (int) $row['open_cash_id'],
        'close_cash_id' => (int) $row['close_cash_id'],
        'closed_date' => erp_api_date($row['closed_date']),
        'notes' => (string) $row['notes'],
        'created_at' => api_time($row['created_at']),
        'updated_at' => api_time($row['updated_at']),
    );
}

// What erp_api_cheque_present() returns, declared for the OpenAPI document.
function erp_api_cheque_schema()
{
    return array(
        'id' => 'integer',
        'kind' => 'string',
        'direction' => 'string',
        'status' => 'string',
        'account_id' => 'integer',
        'account_title' => 'string',
        'amount' => 'integer',
        'currency' => 'string',
        'amount_base' => 'integer',
        'date' => 'date?',
        'due_date' => 'date?',
        'serial_no' => 'string',
        'bank_name' => 'string',
        'branch' => 'string',
        'drawer' => 'string',
        'portfolio_cash_account_id' => 'integer',
        'portfolio_cash_account_name' => 'string',
        'bank_cash_account_id' => 'integer',
        'bank_cash_account_name' => 'string',
        'endorsed_account_id' => 'integer',
        'endorsed_account_title' => 'string',
        'open_cash_id' => 'integer',
        'close_cash_id' => 'integer',
        'closed_date' => 'date?',
        'notes' => 'string',
        'created_at' => 'datetime?',
        'updated_at' => 'datetime?',
    );
}

function erp_api_cheques_list($params)
{
    erp_api_cheques_ready();

    $where = array();

    if (isset($params['direction'])) {
        $where[] = "c.direction = '" . escape($params['direction']) . "'";
    }

    if (isset($params['kind'])) {
        $where[] = "c.kind = '" . escape($params['kind']) . "'";
    }

    // open is the register's own grouping (erp_cheque_rows()): still waiting
    // in the portfolio, at the bank, or given and not yet paid.
    if (isset($params['status'])) {
        $where[] = ($params['status'] === 'open')
            ? "c.status IN ('portfolio', 'deposited', 'given')"
            : "c.status = '" . escape($params['status']) . "'";
    }

    if (isset($params['account_id'])) {
        $where[] = "c.account_id = '" . (int) $params['account_id'] . "'";
    }

    if (isset($params['due_from'])) {
        $where[] = "c.due_date >= '" . escape(erp_api_day($params['due_from'])) . "'";
    }

    if (isset($params['due_to'])) {
        $where[] = "c.due_date <= '" . escape(erp_api_day($params['due_to'])) . "'";
    }

    if (isset($params['updated_since'])) {
        $where[] = "c.updated_at >= '" . (int) $params['updated_since'] . "'";
    }

    $page = erp_api_page(erp_api_cheque_select(), $where, 'c.updated_at', 'c.id', $params, "FROM erp_cheques c");

    $out = array();

    foreach ($page['rows'] as $row) {
        $out[] = erp_api_cheque_present($row);
    }

    api_ok_list($out, $page['limit'], $page['next_cursor'], $page['total']);
}

function erp_api_cheques_get($params)
{
    erp_api_cheques_ready();

    $cheque = erp_cheque((int) $params['id']);

    if ($cheque === null) {
        api_fail(404, 'not_found', lang('The cheque or note could not be found.'));
    }

    api_ok(erp_api_cheque_present($cheque));
}

/* ---------------------------------------------------------------------------
   Stock
   --------------------------------------------------------------------------- */

/**
 * A 503 for a store that has not run the update that brings the minimum
 * stock table (4.99).
 */
function erp_api_stock_minimums_ready()
{
    if (!erp_stock_minimums_ready()) {
        api_fail(503, 'service_unavailable', lang('Minimum stock comes with the software update; run the update to use it.'));
    }
}

/**
 * A 503 for a store that has not run the update that brings the stock
 * movements (4.77).
 */
function erp_api_stock_moves_ready()
{
    if (!erp_stock_ready()) {
        api_fail(503, 'service_unavailable', lang('Stock and cost come with the software update; run the update to use them.'));
    }
}

function erp_api_stock_level_present($row)
{
    $quantity = (int) $row['inventory_quantity'];
    $minimum = (int) $row['min_quantity'];

    return array(
        'product_id' => (int) $row['id'],
        'sku' => (string) $row['product_sku'],
        'name' => erp_stock_product_label($row),
        'enabled' => ((int) $row['enabled'] === 1),
        'quantity' => $quantity,
        // Units at locations closed to sale: in neither quantity nor low.
        'closed_quantity' => (int) ($row['closed_quantity'] ?? 0),
        'minimum' => $minimum,
        // A set's minimum is bought as its parts; a part says what they need.
        'bundle' => ((string) ($row['bundle'] ?? '0') === '1'),
        'minimum_for_bundles' => (int) ($row['set_minimum'] ?? 0),
        // The Minimum stock screen's rule: on sale and at or under a minimum.
        'low' => erp_stock_level_low($row),
    );
}

// What erp_api_stock_level_present() returns.
function erp_api_stock_level_schema()
{
    return array(
        'product_id' => 'integer',
        'sku' => 'string',
        'name' => 'string',
        'enabled' => 'boolean',
        'quantity' => 'integer',
        'closed_quantity' => 'integer',
        'minimum' => 'integer',
        'bundle' => 'boolean',
        'minimum_for_bundles' => 'integer',
        'low' => 'boolean',
    );
}

function erp_api_stock_levels($params)
{
    erp_api_stock_minimums_ready();

    // The products erp_stock_minimum_rows() lists: the ones that track stock,
    // outside the catalogue's Recycle Bin.
    $where = array("p.inventory = '1'" . pg_catalog_bin_live_sql('p'));

    if (!empty($params['low'])) {
        $where[] = erp_stock_low_sql();
    }

    if (isset($params['search']) && ($params['search'] !== '')) {
        $where[] = pg_product_search_sql($params['search'], 'p');
    }

    $from = "FROM products p LEFT JOIN erp_stock_minimums m ON m.product_id = p.id";

    $page = erp_api_page("SELECT p.id, p.name AS product_sku, p.short_description AS product_name,
            p.inventory_quantity, p.enabled, " . erp_stock_minimum_columns_sql() . " " . $from,
        $where, '', 'p.id', $params, $from);

    $out = array();
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/stock_closed_report.php');

    foreach (pg_stock_closed_attach($page['rows'], 'id') as $row) {
        $out[] = erp_api_stock_level_present($row);
    }

    api_ok_list($out, $page['limit'], $page['next_cursor'], $page['total']);
}

/**
 * What a movement did to the count, as a word: none (a cost record only, or
 * counting switched off), waiting (written, applied once the document's
 * transaction committed), applied, or untracked (the product stopped tracking
 * stock before it was applied). The states erp_stock_effect_text() words.
 *
 * @param array $row  erp_stock_moves row
 * @return string
 */
function erp_api_stock_effect($row)
{
    if ((int) $row['stock_wanted'] !== 1) {
        return 'none';
    }

    switch ((int) $row['stock_applied']) {
        case 1:
            return 'applied';
        case 2:
            return 'untracked';
    }

    return 'waiting';
}

/**
 * @param array $row
 * @param int   $make_id  the make it belongs to, 0 for a document's movement
 * @return array
 */
function erp_api_stock_move_present($row, $make_id = 0)
{
    $effect = erp_api_stock_effect($row);

    return array(
        'id' => (int) $row['id'],
        'date' => erp_api_date($row['doc_date']),
        'product_id' => (int) $row['product_id'],
        'sku' => (string) ($row['product_sku'] ?? ''),
        'product_name' => erp_stock_product_label($row),
        'kind' => (string) $row['kind'],
        'direction' => (string) $row['direction'],
        'quantity' => (float) $row['quantity'],
        'unit_cost' => api_money($row['unit_cost']),
        'unit_cost_exact' => erp_price_exact($row, 'unit_cost'),
        'cost_total' => api_money(pg_round_to_step((int) $row['cost_total'], erp_home_unit())),
        'stock_effect' => $effect,
        'stock_after' => ($effect === 'applied') ? (int) $row['stock_after'] : null,
        'invoice_id' => (int) $row['invoice_id'],
        'invoice_number' => (string) ($row['full_number'] ?? ''),
        'invoice_direction' => (string) ($row['document_direction'] ?? ''),
        'invoice_doc_type' => (string) ($row['document_type'] ?? ''),
        'make_id' => (int) $make_id,
        'reverses_id' => (int) $row['reverses_id'],
        'created_at' => api_time($row['created_at']),
    );
}

// What erp_api_stock_move_present() returns.
function erp_api_stock_move_schema()
{
    return array(
        'id' => 'integer',
        'date' => 'date?',
        'product_id' => 'integer',
        'sku' => 'string',
        'product_name' => 'string',
        'kind' => 'string',
        'direction' => 'string',
        'quantity' => 'number',
        'unit_cost' => 'integer',
        'unit_cost_exact' => 'string',
        'cost_total' => 'integer',
        'stock_effect' => 'string',
        'stock_after' => 'integer?',
        'invoice_id' => 'integer',
        'invoice_number' => 'string',
        'invoice_direction' => 'string',
        'invoice_doc_type' => 'string',
        'make_id' => 'integer',
        'reverses_id' => 'integer',
        'created_at' => 'datetime?',
    );
}

function erp_api_stock_moves($params)
{
    erp_api_stock_moves_ready();

    $where = array();

    if (isset($params['product_id'])) {
        $where[] = "m.product_id = '" . (int) $params['product_id'] . "'";
    }

    if (isset($params['invoice_id'])) {
        $where[] = "m.invoice_id = '" . (int) $params['invoice_id'] . "'";
    }

    if (isset($params['kind'])) {
        $where[] = "m.kind = '" . escape($params['kind']) . "'";
    }

    if (isset($params['from'])) {
        $where[] = "m.doc_date >= '" . escape(erp_api_day($params['from'])) . "'";
    }

    if (isset($params['to'])) {
        $where[] = "m.doc_date <= '" . escape(erp_api_day($params['to'])) . "'";
    }

    // The joins erp_stock_recent_moves() reads, walked by id: a movement is
    // written once and never rewritten, so the id order is the order they
    // happened in.
    $page = erp_api_page("SELECT m.*, p.name AS product_sku, p.short_description AS product_name,
            i.full_number, i.direction AS document_direction, i.doc_type AS document_type
        FROM erp_stock_moves m
        LEFT JOIN products p ON p.id = m.product_id
        LEFT JOIN erp_invoices i ON i.id = m.invoice_id",
        $where, '', 'm.id', $params, "FROM erp_stock_moves m");

    // An invoice line can have the number of a make's item.
    $of_make = function ($row) {
        return in_array((string) $row['kind'], array('make_out', 'make_in', 'make_undo'), true);
    };
    $makes = erp_makes_of_items(array_column(array_filter($page['rows'], $of_make), 'line_id'));
    $out = array();

    foreach ($page['rows'] as $row) {
        $out[] = erp_api_stock_move_present($row, $of_make($row) ? ($makes[(int) $row['line_id']]['id'] ?? 0) : 0);
    }

    api_ok_list($out, $page['limit'], $page['next_cursor'], $page['total']);
}

/* ---------------------------------------------------------------------------
   Stock counts
   --------------------------------------------------------------------------- */

/**
 * A 503 for a store that has not run the update that brings the stock count
 * tables (4.100).
 */
function erp_api_stock_counts_ready()
{
    if (!erp_stock_counts_ready()) {
        api_fail(503, 'service_unavailable', lang('Stock counts come with the software update; run the update to use them.'));
    }
}

/**
 * One line of a count. What the store had before is written when the count
 * is applied; until then system_before is the column's default and says
 * nothing, so it goes out as null. The difference is the one the count's
 * screen shows (erp_stock_count_line_change()): null where the screen has a
 * dash, for a product the apply left alone. The line of a product deleted
 * since has the figures of the apply (erp_stock_count_gone_row()) and null for
 * what only the product knows.
 *
 * @param array $row      erp_stock_count_items() or erp_stock_count_gone_items() row
 * @param bool  $applied  Whether the count has been applied
 * @param array $context  bundles: pg_bundle_ids_among(); moved:
 *                        erp_stock_count_moved(); costs:
 *                        erp_stock_count_costs(); held: pg_stock_count_held()
 *                        on an open count, else empty; currency: the books'
 * @return array
 */
function erp_api_stock_count_item_present($row, $applied, array $context)
{
    $product_id = (int) $row['product_id'];
    $gone = !isset($row['inventory']);
    $change = $gone
        ? erp_stock_count_gone_row($row, $applied ? 'applied' : 'open', $context['moved'])
        : erp_stock_count_line_change($row, $applied, isset($context['bundles'][$product_id]), $context['moved']);
    $left_alone = (!$gone && ($change['skip'] !== ''));
    $difference = ($applied && !$left_alone) ? (int) $change['diff'] : null;
    $value = ($difference === null) ? null : erp_stock_count_value($context['costs'][$product_id] ?? null, $difference, $context['currency']);

    // The line keeps the held pieces with the stock at its scan; without that
    // figure applying sets what was counted and keeps none.
    $kept = (!$gone && !$left_alone && isset($context['held'][$product_id]) && (erp_stock_count_line_scan_stock($row) !== null))
        ? (int) array_sum($context['held'][$product_id])
        : null;

    return array(
        'product_id' => $product_id,
        'sku' => $gone ? null : (string) ($row['product_sku'] ?? ''),
        'name' => $gone ? null : erp_stock_product_label($row),
        'counted' => (int) $row['counted'],
        'stock_before' => $applied ? (int) $row['system_before'] : null,
        'stock_now' => $gone ? null : (int) $row['inventory_quantity'],
        'difference' => $difference,
        'difference_value' => ($value === null) ? null : api_money($value),
        'currency' => (string) $context['currency'],
        'kept_for_orders' => $kept,
    );
}

// What erp_api_stock_count_item_present() returns.
function erp_api_stock_count_item_schema()
{
    return array(
        'product_id' => 'integer',
        'sku' => 'string?',
        'name' => 'string?',
        'counted' => 'integer',
        'stock_before' => 'integer?',
        'stock_now' => 'integer?',
        'difference' => 'integer?',
        'difference_value' => 'integer?',
        'currency' => 'string',
        'kept_for_orders' => 'integer?',
    );
}

/**
 * @param array      $row         erp_stock_counts row
 * @param int        $line_count
 * @param array|null $items       Presented lines, or null in a listing
 * @return array
 */
function erp_api_stock_count_present($row, $line_count, $items)
{
    return array(
        'id' => (int) $row['id'],
        'title' => (string) $row['title'],
        'status' => (string) $row['status'],
        'line_count' => (int) $line_count,
        'items' => $items,
        'created_at' => api_time($row['created_at']),
        'applied_at' => api_time($row['applied_at']),
        'updated_at' => api_time($row['updated_at']),
    );
}

// What erp_api_stock_count_present() returns, declared for the OpenAPI document.
function erp_api_stock_count_schema()
{
    return array(
        'id' => 'integer',
        'title' => 'string',
        'status' => 'string',
        'line_count' => 'integer',
        'items' => 'ErpStockCountItem[]?',
        'created_at' => 'datetime?',
        'applied_at' => 'datetime?',
        'updated_at' => 'datetime?',
    );
}

function erp_api_stock_counts_list($params)
{
    erp_api_stock_counts_ready();

    $where = array();

    if (isset($params['status'])) {
        $where[] = "c.status = '" . escape($params['status']) . "'";
    }

    if (isset($params['updated_since'])) {
        $where[] = "c.updated_at >= '" . (int) $params['updated_since'] . "'";
    }

    // The lines are left to the single read: a count of the whole shop is
    // thousands of them, and a page of counts would carry every one.
    $page = erp_api_page("SELECT c.*, c.updated_at AS _sort,
            (SELECT COUNT(*) FROM erp_stock_count_items i WHERE i.count_id = c.id) AS line_count
        FROM erp_stock_counts c",
        $where, 'c.updated_at', 'c.id', $params, "FROM erp_stock_counts c");

    $out = array();

    foreach ($page['rows'] as $row) {
        $out[] = erp_api_stock_count_present($row, (int) $row['line_count'], null);
    }

    api_ok_list($out, $page['limit'], $page['next_cursor'], $page['total']);
}

function erp_api_stock_counts_get($params)
{
    erp_api_stock_counts_ready();

    erp_api_stock_count_answer((int) $params['id']);
}

/**
 * Answer with one stock count and its lines, or a 404.
 *
 * @param int $count_id
 * @param int $status  200, or 201 for a count just started
 * @return void
 */
function erp_api_stock_count_answer($count_id, $status = 200)
{
    $count = erp_stock_count((int) $count_id);

    if ($count === null) {
        api_fail_not_found(lang('Stock count'));
    }

    // Loaded here: only this answer reads what the count's screen reads.
    require_once(PG_FUNCTIONS_DIR . '/includes/erp/stock_count_screen.php');

    $applied = ((string) $count['status'] === 'applied');
    $rows = erp_stock_count_items((int) $count['id']);
    $product_ids = array_column($rows, 'product_id');
    $items = array();

    // Read once for the whole count, which can be thousands of lines.
    $context = array(
        'bundles' => pg_bundle_ids_among($product_ids),
        'moved' => $applied ? erp_stock_count_moved($count) : null,
        'costs' => $applied ? erp_stock_count_costs((int) $count['id']) : array(),
        'held' => ((string) $count['status'] === 'open') ? pg_stock_count_held($product_ids) : array(),
        'currency' => erp_base_currency(),
    );

    // The lines of products deleted since come last, as on the screen, so
    // line_count is the one the list of counts gives.
    $rows = array_merge($rows, erp_stock_count_gone_items((int) $count['id']));

    foreach ($rows as $row) {
        $items[] = erp_api_stock_count_item_present($row, $applied, $context);
    }

    api_ok(erp_api_stock_count_present($count, count($items), $items), $status);
}

/* ---------------------------------------------------------------------------
   Reports
   --------------------------------------------------------------------------- */

// The age buckets of erp_aging_buckets(), one field each.
function erp_api_aging_buckets_schema()
{
    return array(
        'current' => 'integer',
        'd1_30' => 'integer',
        'd31_60' => 'integer',
        'd61_90' => 'integer',
        'd90p' => 'integer',
    );
}

/**
 * @param array $buckets  bucket key => kurus, from erp_aging_by_account()
 * @return array
 */
function erp_api_aging_buckets_present($buckets)
{
    return array(
        'current' => api_money($buckets['current'] ?? 0),
        'd1_30' => api_money($buckets['d1_30'] ?? 0),
        'd31_60' => api_money($buckets['d31_60'] ?? 0),
        'd61_90' => api_money($buckets['d61_90'] ?? 0),
        'd90p' => api_money($buckets['d90p'] ?? 0),
    );
}

/**
 * One account line of the aging report.
 *
 * @param array $account  erp_aging_by_account()['accounts'] entry
 * @return array
 */
function erp_api_aging_account_present($account)
{
    return array(
        'account_id' => (int) $account['id'],
        'title' => (string) $account['title'],
        'count' => (int) $account['count'],
        'oldest_days' => (int) $account['oldest_days'],
        'total' => api_money($account['total']),
        'unallocated' => api_money($account['unallocated']),
        'held_deposit' => api_money($account['held_deposit']),
        'own_debt' => api_money($account['own_debt']),
        'unexplained' => api_money($account['unexplained']),
        'buckets' => erp_api_aging_buckets_present($account['buckets']),
    );
}

/**
 * @param string $direction  sales | purchase
 * @param string $as_of      Y-m-d
 * @param array  $folded     erp_aging_by_account()
 * @param array  $openings   erp_openings_left() of the same side and day
 * @return array
 */
function erp_api_aging_report_present($direction, $as_of, $folded, $openings)
{
    return array(
        'direction' => (string) $direction,
        'as_of' => (string) $as_of,
        'currency' => erp_base_currency(),
        'count' => (int) $folded['totals']['count'],
        'total' => api_money($folded['totals']['total']),
        'unallocated' => api_money($folded['totals']['unallocated']),
        'held_deposit' => api_money($folded['totals']['held_deposit']),
        'own_debt' => api_money($folded['totals']['own_debt']),
        'unexplained' => api_money($folded['totals']['unexplained']),
        'openings' => api_money($openings['amount']),
        'openings_count' => count($openings['accounts']),
        'openings_by_account' => array_map(function ($account) {
            return array('account_id' => (int) $account['id'], 'title' => (string) $account['title'], 'amount' => api_money($account['amount']));
        }, array_values($openings['accounts'])),
        'buckets' => erp_api_aging_buckets_present($folded['totals']['buckets']),
        'accounts' => array_values(array_map('erp_api_aging_account_present', $folded['accounts'])),
    );
}

// What erp_api_aging_report_present() returns, declared for the OpenAPI document.
function erp_api_aging_report_schema()
{
    return array(
        'direction' => 'string',
        'as_of' => 'date',
        'currency' => 'string',
        'count' => 'integer',
        'total' => 'integer',
        'unallocated' => 'integer',
        'held_deposit' => 'integer',
        'own_debt' => 'integer',
        'unexplained' => 'integer',
        'openings' => 'integer',
        'openings_count' => 'integer',
        'openings_by_account' => array(array('account_id' => 'integer', 'title' => 'string', 'amount' => 'integer')),
        'buckets' => erp_api_aging_buckets_schema(),
        'accounts' => array(array(
            'account_id' => 'integer',
            'title' => 'string',
            'count' => 'integer',
            'oldest_days' => 'integer',
            'total' => 'integer',
            'unallocated' => 'integer',
            'held_deposit' => 'integer',
            'own_debt' => 'integer',
            'unexplained' => 'integer',
            'buckets' => erp_api_aging_buckets_schema(),
        )),
    );
}

function erp_api_reports_aging($params)
{
    $direction = (string) ($params['direction'] ?? 'sales');
    $as_of = erp_aging_as_of(isset($params['as_of']) ? erp_api_day($params['as_of']) : '');

    // The aging screen's own reading: the invoices open on the day, folded
    // into one line per account.
    $folded = erp_aging_report($direction, $as_of, (int) ($params['account_id'] ?? 0));

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/erp_openings.php');

    api_ok(erp_api_aging_report_present($direction, $as_of, $folded, erp_openings_left($direction, $as_of, (int) ($params['account_id'] ?? 0))));
}

// The figures of one kind of document in the VAT report, one field each.
function erp_api_vat_kind_schema()
{
    return array(
        'count' => 'integer',
        'net' => 'integer',
        'vat' => 'integer',
        'tax2' => 'integer',
        'on_behalf_tax' => 'integer',
        'withholding' => 'integer',
        'total' => 'integer',
    );
}

/**
 * @param array $figures  erp_vat_report()['kinds'] entry
 * @return array
 */
function erp_api_vat_kind_present($figures)
{
    return array(
        'count' => (int) ($figures['count'] ?? 0),
        'net' => api_money($figures['net'] ?? 0),
        'vat' => api_money($figures['vat'] ?? 0),
        'tax2' => api_money($figures['tax2'] ?? 0),
        'on_behalf_tax' => api_money($figures['on_behalf_tax'] ?? 0),
        'withholding' => api_money($figures['withholding'] ?? 0),
        'total' => api_money($figures['total'] ?? 0),
    );
}

/**
 * One rate line: the tax (vat, or tax2 for the second tax) of one kind of
 * document at one rate.
 *
 * @param array $item  erp_vat_report()['rates'] entry
 * @return array
 */
function erp_api_vat_rate_present($item)
{
    return array(
        'kind' => (string) $item['key'],
        'tax' => (string) $item['tax'],
        'rate' => (float) $item['rate'],
        'net' => api_money($item['net']),
        'tax_amount' => api_money($item['tax_amount']),
        'documents' => (int) $item['documents'],
        'at_import' => !empty($item['import']),
    );
}

/**
 * One withholding line: one kind of document, one code, one rate.
 *
 * @param array $item  erp_vat_report()['withholding'] entry
 * @return array
 */
function erp_api_vat_withholding_present($item)
{
    return array(
        'kind' => (string) $item['key'],
        'code' => (string) $item['code'],
        'rate' => (float) $item['rate'],
        'net' => api_money($item['net']),
        'tax_amount' => api_money($item['tax_amount']),
        'amount' => api_money($item['amount']),
        'documents' => (int) $item['documents'],
    );
}

/**
 * One month of the period.
 *
 * @param string $month    Y-m
 * @param array  $figures  erp_vat_report()['months'] entry
 * @return array
 */
function erp_api_vat_month_present($month, $figures)
{
    return array(
        'month' => (string) $month,
        'calculated' => api_money($figures['calculated']),
        'withheld_sales' => api_money($figures['withheld_sales']),
        'deductible_purchases' => api_money($figures['deductible_purchases']),
        'deductible_expenses' => api_money($figures['deductible_expenses']),
        'difference' => api_money($figures['difference']),
    );
}

/**
 * The VAT report on the wire. The document list the screen prints under the
 * figures stays out: the documents are on /erp/invoices and /erp/expenses.
 *
 * @param array $report  erp_vat_report()
 * @return array
 */
function erp_api_vat_report_present($report)
{
    $totals = $report['totals'];
    $kinds = $report['kinds'];

    return array(
        'from' => (string) $report['from'],
        'to' => (string) $report['to'],
        'currency' => erp_base_currency(),
        'net_withholding' => !empty($report['net_withholding']),
        'has_tax2' => !empty($report['has_tax2']),
        'totals' => array(
            'calculated' => api_money($totals['calculated']),
            'deductible_purchases' => api_money($totals['deductible_purchases']),
            'deductible_expenses' => api_money($totals['deductible_expenses']),
            'deductible' => api_money($totals['deductible']),
            'difference' => api_money($totals['difference']),
            'withheld_sales' => api_money($totals['withheld_sales']),
            'withheld_purchases' => api_money($totals['withheld_purchases']),
            'tax2_calculated' => api_money($totals['tax2_calculated']),
            'tax2_deductible' => api_money($totals['tax2_deductible']),
            'expense_not_deductible' => api_money($totals['expense_not_deductible']),
        ),
        'kinds' => array(
            'sales' => erp_api_vat_kind_present($kinds['sales'] ?? array()),
            'sales_return' => erp_api_vat_kind_present($kinds['sales_return'] ?? array()),
            'purchase' => erp_api_vat_kind_present($kinds['purchase'] ?? array()),
            'purchase_return' => erp_api_vat_kind_present($kinds['purchase_return'] ?? array()),
            'expense' => erp_api_vat_kind_present($kinds['expense'] ?? array()),
        ),
        'rates' => array_values(array_map('erp_api_vat_rate_present', $report['rates'])),
        'tax_names' => erp_vat_names_api($report['names']),
        'withholding' => array_values(array_map('erp_api_vat_withholding_present', $report['withholding'])),
        'on_behalf' => array_values(array_map('erp_api_vat_rate_present', $report['on_behalf'])),
        'months' => array_values(array_map('erp_api_vat_month_present', array_keys($report['months']), array_values($report['months']))),
        'cancelled' => (int) $report['cancelled'],
        'uninvoiced_orders' => array(
            'count' => (int) $report['orders']['count'],
            'tax' => api_money($report['orders']['tax']),
            'outside_count' => (int) ($report['orders']['outside_count'] ?? 0),
            'outside_tax' => api_money($report['orders']['outside_tax'] ?? 0),
            'before_books_count' => (int) ($report['orders']['before_count'] ?? 0),
            'before_books_tax' => api_money($report['orders']['before_tax'] ?? 0),
        ),
    );
}

// What erp_api_vat_report_present() returns, declared for the OpenAPI document.
function erp_api_vat_report_schema()
{
    return array(
        'from' => 'date',
        'to' => 'date',
        'currency' => 'string',
        'net_withholding' => 'boolean',
        'has_tax2' => 'boolean',
        'totals' => array(
            'calculated' => 'integer',
            'deductible_purchases' => 'integer',
            'deductible_expenses' => 'integer',
            'deductible' => 'integer',
            'difference' => 'integer',
            'withheld_sales' => 'integer',
            'withheld_purchases' => 'integer',
            'tax2_calculated' => 'integer',
            'tax2_deductible' => 'integer',
            'expense_not_deductible' => 'integer',
        ),
        'kinds' => array(
            'sales' => erp_api_vat_kind_schema(),
            'sales_return' => erp_api_vat_kind_schema(),
            'purchase' => erp_api_vat_kind_schema(),
            'purchase_return' => erp_api_vat_kind_schema(),
            'expense' => erp_api_vat_kind_schema(),
        ),
        'rates' => array(array(
            'kind' => 'string',
            'tax' => 'string',
            'rate' => 'number',
            'net' => 'integer',
            'tax_amount' => 'integer',
            'documents' => 'integer',
            'at_import' => 'boolean',
        )),
        'tax_names' => array(array(
            'name' => 'string?',
            'rate' => 'number?',
            'net' => 'integer',
            'tax_amount' => 'integer',
        )),
        'withholding' => array(array(
            'kind' => 'string',
            'code' => 'string',
            'rate' => 'number',
            'net' => 'integer',
            'tax_amount' => 'integer',
            'amount' => 'integer',
            'documents' => 'integer',
        )),
        'on_behalf' => array(array(
            'kind' => 'string',
            'tax' => 'string',
            'rate' => 'number',
            'net' => 'integer',
            'tax_amount' => 'integer',
            'documents' => 'integer',
            'at_import' => 'boolean',
        )),
        'months' => array(array(
            'month' => 'string',
            'calculated' => 'integer',
            'withheld_sales' => 'integer',
            'deductible_purchases' => 'integer',
            'deductible_expenses' => 'integer',
            'difference' => 'integer',
        )),
        'cancelled' => 'integer',
        'uninvoiced_orders' => array(
            'count' => 'integer',
            'tax' => 'integer',
            'outside_count' => 'integer',
            'outside_tax' => 'integer',
            'before_books_count' => 'integer',
            'before_books_tax' => 'integer',
        ),
    );
}

/**
 * The period a report names: a month, or from and to; the current month
 * when neither is sent. Two years at most.
 *
 * @param array $params
 * @return array ['from' => Y-m-d, 'to' => Y-m-d]
 */
function erp_api_report_period($params)
{
    $month = trim((string) ($params['month'] ?? ''));
    $from = isset($params['from']) ? erp_api_day($params['from']) : '';
    $to = isset($params['to']) ? erp_api_day($params['to']) : '';

    // One way of naming the period at a time: a month, or both ends.
    if (($month !== '') && (($from !== '') || ($to !== ''))) {
        api_fail_validation(lang('Choose a month, or a start date on or before the end date.'), 'month');
    }

    if ($month !== '') {
        if ((preg_match('/^(\d{4})-(\d{2})$/', $month, $parts) !== 1) || !checkdate((int) $parts[2], 1, (int) $parts[1])) {
            api_fail_validation(lang('Choose a month, or a start date on or before the end date.'), 'month');
        }

        $period = erp_profit_period(array('range' => 'month', 'month' => $month));

        // A year the report does not reach comes back as this month with an
        // error; answering it would give this month's figures for the month asked.
        if ($period['error'] !== '') {
            api_fail_validation($period['error'], 'month');
        }
    } elseif (($from !== '') || ($to !== '')) {
        if (($from === '') || ($to === '') || ($from > $to)) {
            api_fail_validation(lang('Choose a month, or a start date on or before the end date.'), ($from === '') ? 'from' : 'to');
        }

        // The screen brings a longer period's end forward; a caller is told
        // instead, so the figures never cover less than was asked for.
        if ($to > date('Y-m-d', strtotime($from . ' +2 year -1 day'))) {
            api_fail_validation(lang('The report covers at most two years at a time.'), 'to');
        }

        $period = erp_profit_period(array('range' => 'dates', 'from' => $from, 'to' => $to));

        // The years the report reaches; outside them erp_profit_period()
        // falls back to this month.
        if ($period['error'] !== '') {
            $from_year = (int) substr($from, 0, 4);
            api_fail_validation($period['error'], (($from_year < ERP_PROFIT_FIRST_YEAR) || ($from_year > ERP_PROFIT_LAST_YEAR)) ? 'from' : 'to');
        }
    } else {
        $period = erp_profit_period(array('range' => 'month', 'month' => date('Y-m')));
    }

    return array('from' => $period['from'], 'to' => $period['to']);
}

function erp_api_reports_vat($params)
{
    $period = erp_api_report_period($params);

    api_ok(erp_api_vat_report_present(erp_vat_report($period['from'], $period['to'])));
}
