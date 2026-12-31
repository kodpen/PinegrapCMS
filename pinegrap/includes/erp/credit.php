<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * ERP - a customer's credit limit.
 *
 * The limit is the most a customer may owe the store (erp_accounts.credit_limit,
 * 4.98), in the base currency and in kurus like erp_accounts.balance, with 0
 * for none. It is weighed against what the account owes (erp_credit_owed()) -
 * the ledger's balance without the deposits that are to be given back and the
 * invoices of paid orders whose receipt is not written yet - plus the invoice
 * about to be issued.
 *
 * What a sale past the limit does is the store's choice, one for the invoices
 * typed in the ERP (config.erp_credit_limit_mode, erp_invoice_issue()):
 * 'warn' issues it and says so, 'block' refuses it before it takes a number;
 * and one for counter sales and POST /orders (erp_credit_counter_mode()),
 * weighed on what the sale leaves owed before it is completed
 * (pg_local_order_credit()). An order's invoice records a sale that has
 * already happened and is never held back.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_ERP_ENTRY')) {
    exit;
}

require_once(__DIR__ . '/held_deposit.php');
require_once(__DIR__ . '/credit_paid_orders.php');
require_once(__DIR__ . '/invoice_orders.php');

/**
 * What an account owes as its limit weighs it: the ledger's balance without
 * the deposits that are to be given back (held_deposit.php), which pay
 * nothing, and without the invoices of paid orders whose receipt is not
 * written yet (credit_paid_orders.php), which the customer has paid. Every
 * place that asks about the limit takes this figure; a list takes its SQL
 * twin, erp_credit_owed_sql(), over the same fragments.
 *
 * @param array $account  erp_accounts row: id, balance; held_position and
 *                        paid_position when the caller has read them, under a
 *                        lock or with a list (erp_credit_held_select())
 * @return array  owed (kurus, base currency), deposit: the account's own money
 *                held apart, paid: the paid orders' part left out (kurus,
 *                never negative)
 */
function erp_credit_owed($account)
{
    $id = (int) ($account['id'] ?? 0);
    $held = isset($account['held_position']) ? (int) $account['held_position'] : (($id > 0) ? erp_held_deposit_position($id) : 0);
    $paid = isset($account['paid_position']) ? (int) $account['paid_position'] : (($id > 0) ? (erp_credit_paid_positions(array($id))[$id] ?? 0) : 0);

    return array('owed' => (int) ($account['balance'] ?? 0) - $held - $paid, 'deposit' => max(0, -$held), 'paid' => $paid);
}

/**
 * erp_credit_owed()'s owed as SQL over erp_accounts.
 *
 * @return string
 */
function erp_credit_owed_sql()
{
    return '(erp_accounts.balance - ' . erp_held_deposit_position_sql('erp_accounts.id') . ' - ' . erp_credit_paid_position_sql('erp_accounts.id') . ')';
}

/**
 * The columns a list reads with its accounts for erp_credit_owed(), so that no
 * row asks a query of its own: ', … AS held_position, … AS paid_position'.
 *
 * @param string $alias  the alias of erp_accounts
 * @return string
 */
function erp_credit_held_select($alias = 'erp_accounts')
{
    return ', ' . erp_held_deposit_position_sql($alias . '.id') . ' AS held_position, ' . erp_credit_paid_position_sql($alias . '.id') . ' AS paid_position';
}

/**
 * The sentence that names the deposit a limit leaves out, with a space before
 * it, or ''.
 *
 * @param int $deposit  erp_credit_owed()'s
 * @return string
 */
function erp_credit_deposit_text($deposit)
{
    return ((int) $deposit > 0)
        ? ' ' . lang(array('string' => 'The deposit of {var:1} that is to be given back is not counted.', 'vars' => erp_money_out((int) $deposit)))
        : '';
}

/**
 * Whether the 4.98 column is there.
 *
 * @return bool
 */
function erp_credit_ready()
{
    static $ready = null;

    if ($ready === null) {
        $ready = function_exists('waf_table_has_column') && waf_table_has_column('erp_accounts', 'credit_limit');
    }

    return $ready;
}

/**
 * The name of the lock that keeps two sales to one account from both being
 * weighed against the same figures: two orders put on the account at
 * checkout, or two invoices issued at once. GET_LOCK names belong to the
 * whole database server, so the name carries the database.
 *
 * @param int $account_id
 * @return string
 */
function erp_credit_lock_name($account_id)
{
    $database = defined('DB_DATABASE') ? DB_DATABASE . '@' . (defined('DB_HOST') ? DB_HOST : '') : (string) db_value("SELECT DATABASE()");

    return 'pg_erp_credit_' . md5($database) . '_' . (int) $account_id;
}

/**
 * Takes the account's credit lock (erp_credit_lock_name()), waiting a few
 * seconds for a sale already being weighed. The connection keeps it until
 * erp_credit_unlock() or the end of the request.
 *
 * @param int $account_id
 * @return bool  False when it was not got in time
 */
function erp_credit_lock($account_id)
{
    return ((int) db_value("SELECT GET_LOCK('" . e(erp_credit_lock_name($account_id)) . "', 10)") === 1);
}

/**
 * Gives the account's credit lock back.
 *
 * @param int $account_id
 * @return void
 */
function erp_credit_unlock($account_id)
{
    db_value("SELECT RELEASE_LOCK('" . e(erp_credit_lock_name($account_id)) . "')");
}

/**
 * What a sale past the limit does: 'warn' or 'block'.
 *
 * @return string
 */
function erp_credit_mode()
{
    static $mode = null;

    if ($mode === null) {
        $mode = 'warn';

        if (erp_credit_ready() && waf_table_has_column('config', 'erp_credit_limit_mode')) {
            $mode = ((string) db_value("SELECT erp_credit_limit_mode FROM config LIMIT 1") === 'block') ? 'block' : 'warn';
        }
    }

    return $mode;
}

/**
 * What a counter sale, or an order over the API, past the limit does:
 * 'warn' (as on a site that never chose) or 'block'.
 *
 * @return string
 */
function erp_credit_counter_mode()
{
    return (pg_config_text('erp_credit_counter_mode') === 'block') ? 'block' : 'warn';
}

/**
 * Where an account stands against its limit, with an amount about to be
 * added to what it owes.
 *
 * @param array $account   erp_accounts row (id, credit_limit, balance)
 * @param int   $adding    Kurus in the base currency, 0 for today's standing
 * @return array|null  ['limit', 'owed', 'deposit' and 'paid' (erp_credit_owed()), 'after', 'available', 'over', 'over_after'], null without a limit
 */
function erp_credit_state($account, $adding = 0)
{
    $limit = erp_credit_ready() ? (int) ($account['credit_limit'] ?? 0) : 0;

    if ($limit <= 0) {
        return null;
    }

    $weighed = erp_credit_owed($account);
    $owed = $weighed['owed'];
    $after = $owed + max(0, (int) $adding);

    return array(
        'limit' => $limit,
        'owed' => $owed,
        'deposit' => $weighed['deposit'],
        'paid' => $weighed['paid'],
        'after' => $after,
        'available' => $limit - $owed,
        'over' => ($owed > $limit),
        'over_after' => ($after > $limit),
    );
}

/**
 * The sentence that says a sale takes the account past its limit.
 *
 * @param array $state  From erp_credit_state()
 * @return string
 */
function erp_credit_sentence($state)
{
    return lang(array(
        'string' => 'The account\'s credit limit is {var:1}; with this invoice it would owe {var:2}, {var:3} over.',
        'vars' => array(erp_money_out($state['limit']), erp_money_out($state['after']), erp_money_out($state['after'] - $state['limit'])),
    )) . erp_credit_deposit_text($state['deposit']);
}

/**
 * Why a sales invoice cannot be issued for its credit limit, or ''. Only in
 * block mode; in warn mode the invoice goes and the screen says so.
 *
 * @param array $account
 * @param int   $adding   The invoice total in the base currency
 * @return string
 */
function erp_credit_refusal($account, $adding)
{
    if (erp_credit_mode() !== 'block') {
        return '';
    }

    $state = erp_credit_state($account, $adding);

    if (($state === null) || !$state['over_after']) {
        return '';
    }

    return erp_credit_sentence($state) . ' ' . lang('Take a payment first, or raise the limit on the account card.');
}

/**
 * erp_credit_refusal() for an invoice being issued inside its transaction,
 * with the account's limit and balance read by a locking read: a plain read
 * misses an invoice another request issued to the account meanwhile, and two
 * invoices that each fit alone would both be issued. The row stays locked
 * until the transaction ends, so the next issue waits and reads this one's
 * balance. The deposits are read the same way: one taken meanwhile is in that
 * balance. The paid orders are plain reads, so nothing is left out for them
 * when the balance moved meanwhile: the receipt of one may be what moved it.
 * Only in block mode; in warn mode nothing is refused or locked.
 *
 * @param int $account_id
 * @param int $adding      The invoice total in the base currency
 * @return string
 */
function erp_credit_refusal_locked($account_id, $adding)
{
    if (erp_credit_mode() !== 'block') {
        return '';
    }

    $account = db_item("SELECT id, credit_limit, balance FROM erp_accounts WHERE id = '" . (int) $account_id . "' LIMIT 1 FOR UPDATE");

    if (is_array($account) && erp_held_deposit_ready()) {
        $account['held_position'] = erp_held_deposit_position((int) $account_id, '', '', true);
    }

    if (is_array($account)) {
        $account['paid_position'] = erp_credit_paid_positions(array((int) $account_id))[(int) $account_id] ?? 0;

        if (($account['paid_position'] > 0)
            && ((int) db_value("SELECT balance FROM erp_accounts WHERE id = '" . (int) $account_id . "' LIMIT 1") !== (int) $account['balance'])) {
            $account['paid_position'] = 0;
        }
    }

    return is_array($account) ? erp_credit_refusal($account, $adding) : '';
}

/**
 * The warning a screen shows for an account that is, or would be, past its
 * limit, or ''.
 *
 * @param array $account
 * @param int   $adding
 * @return string
 */
function erp_credit_warning($account, $adding = 0)
{
    $state = erp_credit_state($account, $adding);

    if ($state === null) {
        return '';
    }

    if ((int) $adding > 0) {
        if (!$state['over_after']) {
            return '';
        }

        return erp_credit_sentence($state) . ' ' . ((erp_credit_mode() === 'block')
            ? lang('It cannot be issued until a payment comes in or the limit is raised.')
            : lang('It can still be issued.'));
    }

    return $state['over']
        ? lang(array(
            'string' => 'Over its credit limit: owes {var:1} against a limit of {var:2}.',
            'vars' => array(erp_money_out($state['owed']), erp_money_out($state['limit'])),
        )) . erp_credit_deposit_text($state['deposit'])
        : '';
}

/**
 * How many waiting orders a warning names.
 */
define('ERP_CREDIT_WAITING_NAMED', 5);

/**
 * The waiting orders' numbers as a warning names them, a longer list cut and
 * counted. Pure.
 *
 * @param string[] $numbers  the first of them
 * @param int      $count    how many there are in all
 * @return string
 */
function erp_credit_waiting_names($numbers, $count)
{
    $left = (int) $count - count($numbers);

    return implode(', ', $numbers) . (($left > 0) ? ' ' . lang(array('string' => 'and {var:1} more', 'vars' => array($left))) : '');
}

/**
 * The warning of a typed sales invoice, before it is issued or after: the
 * account past its limit (erp_credit_warning()) and the account's orders on
 * account that have no invoice yet. The checkout and the counter add those
 * orders to what is owed; here they are named with their sum and stop
 * nothing: the refusal weighs what is owed alone, and one of them may be what
 * the invoice was typed for. Every place that warns about a typed invoice
 * takes this sentence.
 *
 * @param array $account   erp_accounts row
 * @param int   $adding    the invoice about to be issued, 0 once it is in the balance
 * @param int   $order_id  the order the invoice is made from, 0 for none
 * @return string  '' when the limit holds with the waiting orders too
 */
function erp_credit_invoice_warning($account, $adding = 0, $order_id = 0)
{
    $state = erp_credit_state($account, $adding);

    if ($state === null) {
        return '';
    }

    $warning = erp_credit_warning($account, $adding);

    if (!pg_schema_has('orders', 'erp_on_account')) {
        return $warning;
    }

    $waiting = erp_storefront_on_account_waiting((int) $account['id'], $order_id);
    $with = $state['after'] + $waiting['total'];

    if (($waiting['total'] <= 0) || (($warning === '') && ($with <= $state['limit']))) {
        return $warning;
    }

    $names = erp_credit_waiting_names(erp_storefront_on_account_waiting_numbers((int) $account['id'], $order_id, ERP_CREDIT_WAITING_NAMED, $waiting['paid'] > 0), $waiting['count']);

    if ($warning !== '') {
        return $warning . ' ' . lang(array(
            'string' => 'Its orders on account without an invoice yet are not counted: {var:1}, {var:2} in all.',
            'vars' => array($names, erp_money_out($waiting['total'])),
        ));
    }

    $vars = array($names, erp_money_out($waiting['total']), erp_money_out($with), erp_money_out($with - $state['limit']), erp_money_out($state['limit']));

    return ((int) $adding > 0)
        ? lang(array('string' => 'The account has orders on account without an invoice yet: {var:1}, {var:2} in all. With them and this invoice it would owe {var:3}, {var:4} over its credit limit of {var:5}.', 'vars' => $vars))
            . erp_credit_deposit_text($state['deposit']) . ' ' . lang('It can still be issued.')
        : lang(array('string' => 'The account has orders on account without an invoice yet: {var:1}, {var:2} in all. With them it owes {var:3}, {var:4} over its credit limit of {var:5}.', 'vars' => $vars))
            . erp_credit_deposit_text($state['deposit']);
}

/**
 * The limit as the account form shows it: the figure with the store's
 * separators, empty for none.
 *
 * @param int $kurus
 * @return string
 */
function erp_credit_input_value($kurus)
{
    if ((int) $kurus <= 0) {
        return '';
    }

    $separators = erp_number_separators();

    $amount = (int) $kurus / 100;

    return number_format($amount, pg_money_decimals($amount, erp_base_currency()), $separators['decimal'], $separators['thousands']);
}

/**
 * Whether a credit limit typed on the account form can be read: digits and
 * the separators the site's figures use, no sign. The form fills the box
 * with erp_credit_input_value(), whose thousands mark is a no-break space
 * where the figures are grouped with a space, so that mark passes as a space
 * does; erp_kurus() drops it like any other group mark. Pure.
 *
 * @param string $text  trimmed
 * @return bool
 */
function erp_credit_limit_text_valid($text)
{
    return preg_match('/^[0-9.,\s]+$/', str_replace("\xC2\xA0", ' ', (string) $text)) === 1;
}

/**
 * The SQL of erp_credit_over_summary(): the accounts the Accounts list shows
 * under "Over their credit limit", counted and added up. Pure.
 *
 * @return string
 */
function erp_credit_over_summary_sql()
{
    $owed = erp_credit_owed_sql();

    return "SELECT COUNT(*) AS count, COALESCE(SUM(" . $owed . " - credit_limit), 0) AS total
        FROM erp_accounts
        WHERE credit_limit > 0 AND status = 'active' AND " . $owed . " > credit_limit";
}

/**
 * How many accounts are over their limit, and by how much in all.
 *
 * @return array ['count' => int, 'total' => int (kurus, base currency)]
 */
function erp_credit_over_summary()
{
    $row = erp_credit_ready() ? db_item(erp_credit_over_summary_sql()) : null;

    return array(
        'count' => is_array($row) ? (int) $row['count'] : 0,
        'total' => is_array($row) ? (int) $row['total'] : 0,
    );
}

/**
 * The warning for a sales invoice just issued whose account is now past its
 * limit, its orders without an invoice counted in
 * (erp_credit_invoice_warning()), or ''. It only speaks in warn mode.
 *
 * @param int $invoice_id
 * @return string
 */
function erp_credit_issued_warning($invoice_id)
{
    if (!erp_credit_ready() || (erp_credit_mode() !== 'warn')) {
        return '';
    }

    $invoice = db_item("SELECT id, direction, account_id, order_id FROM erp_invoices WHERE id = '" . (int) $invoice_id . "' LIMIT 1");

    if (!is_array($invoice) || ((string) $invoice['direction'] !== 'sales')) {
        return '';
    }

    $account = erp_account((int) $invoice['account_id']);

    return is_array($account) ? erp_credit_invoice_warning($account, 0, erp_invoice_one_order($invoice)) : '';
}

/**
 * What a draft adds to its account's balance, in base-currency kurus. A
 * draft in another currency saved without a rate keeps no base total: it is
 * converted at the rate recorded for its date, the rate issuing it takes
 * (erp_invoice_issue()). Its total in its own currency is never weighed as
 * base currency. Pure.
 *
 * @param array       $draft     erp_invoices row: currency, grand_total, grand_total_base, exchange_rate
 * @param string      $base      The base currency
 * @param array|false $recorded  erp_fx_rate_for() of the draft's currency and date
 * @return int|null  null when no rate is known to convert it
 */
function erp_credit_draft_adding($draft, $base, $recorded)
{
    $total = (int) ($draft['grand_total'] ?? 0);
    $currency = strtoupper(trim((string) ($draft['currency'] ?? '')));

    if (($currency === '') || ($currency === strtoupper((string) $base))) {
        return $total;
    }

    if ((int) ($draft['grand_total_base'] ?? 0) > 0) {
        return (int) $draft['grand_total_base'];
    }

    if ($total === 0) {
        return 0;
    }

    $rate = ((float) ($draft['exchange_rate'] ?? 0) > 0)
        ? (float) $draft['exchange_rate']
        : (is_array($recorded) ? (float) ($recorded['rate'] ?? 0) : 0.0);

    return ($rate > 0) ? erp_home_value($total, $rate) : null;
}

/**
 * The warning a sales draft shows when issuing it would take its account
 * past the limit, its orders without an invoice counted in
 * (erp_credit_invoice_warning()), or ''.
 *
 * @param array $draft  erp_invoices row
 * @return string
 */
function erp_credit_draft_warning($draft)
{
    if (!erp_credit_ready() || ((string) ($draft['direction'] ?? '') !== 'sales') || ((int) ($draft['account_id'] ?? 0) <= 0)) {
        return '';
    }

    $account = erp_account((int) $draft['account_id']);

    if (!is_array($account)) {
        return '';
    }

    $base = erp_base_currency();
    $currency = strtoupper(trim((string) ($draft['currency'] ?? '')));
    $recorded = (($currency !== '') && ($currency !== $base) && ((int) ($draft['grand_total_base'] ?? 0) <= 0))
        ? erp_fx_rate_for($currency, (string) ($draft['issue_date'] ?? date('Y-m-d')))
        : false;
    $adding = erp_credit_draft_adding($draft, $base, $recorded);

    if ($adding === null) {
        return '';
    }

    return erp_credit_invoice_warning($account, erp_credit_adding($draft, $draft['grand_total'] ?? 0, $adding), erp_invoice_one_order($draft));
}
