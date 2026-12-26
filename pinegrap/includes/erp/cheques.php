<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * ERP - cheques and promissory notes.
 *
 * A customer's cheque or note is money that arrives later: it is recorded as
 * a collection into a portfolio (a till the store keeps for them), so the
 * customer's debt comes down the day it is taken, and it waits there until
 * it is paid in, passed on or bounces. A cheque or note the store gives a
 * supplier is a payment out of a till for given cheques, and it is settled
 * when the bank pays it. Every step moves money through the ledger's own
 * doors - erp_post_receipt() and erp_post_transfer() - so the tills, the
 * accounts, the lock and the audit trail see it the way they see any
 * receipt:
 *
 *   received  portfolio -> deposited (handed to the bank, no money moves)
 *             portfolio | deposited -> collected: portfolio till to the bank
 *             portfolio -> endorsed: a payment to a supplier out of the portfolio
 *             portfolio | deposited -> bounced: a payment back to the customer
 *                                       out of the portfolio, so they owe it again
 *   given     given -> paid: the bank to the given-cheques till
 *
 * A step is dated on its own day and never rewrites the movement before it,
 * so a period locked in between stays as it was filed.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_ERP_ENTRY')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/erp/account_copy.php');

/**
 * Whether the 4.101 table is there.
 *
 * @return bool
 */
function erp_cheques_ready()
{
    static $ready = null;

    if ($ready === null) {
        $ready = function_exists('waf_table_has_column') && waf_table_has_column('erp_cheques', 'close_cash_id');
    }

    return $ready;
}

/**
 * @return array  status => [label, badge colour]
 */
function erp_cheque_statuses()
{
    return array(
        'portfolio' => array(lang('In the portfolio'), 'primary'),
        'deposited' => array(lang('At the bank'), 'info'),
        'collected' => array(lang('Collected'), 'success'),
        'endorsed' => array(lang('Passed on'), 'secondary'),
        'bounced' => array(lang('Bounced'), 'danger'),
        'given' => array(lang('Given'), 'warning'),
        'paid' => array(lang('Paid'), 'success'),
    );
}

/**
 * @return array  kind => label
 */
function erp_cheque_kinds()
{
    return array(
        'cheque' => lang('Cheque'),
        'note' => lang('Promissory note'),
    );
}

/**
 * One cheque or note, with its account and tills.
 *
 * @param int $id
 * @return array|null
 */
function erp_cheque($id)
{
    if (!erp_cheques_ready()) {
        return null;
    }

    $row = db_item("SELECT c.*, " . erp_account_copy_select('erp_cheques', 'c', 'a') . ", e.title AS endorsed_title,
            p.name AS portfolio_name, b.name AS bank_till_name
        FROM erp_cheques c
        LEFT JOIN erp_accounts a ON a.id = c.account_id
        LEFT JOIN erp_accounts e ON e.id = c.endorsed_account_id
        LEFT JOIN erp_cash_accounts p ON p.id = c.portfolio_till_id
        LEFT JOIN erp_cash_accounts b ON b.id = c.bank_till_id
        WHERE c.id = '" . (int) $id . "' LIMIT 1");

    return is_array($row) ? $row : null;
}

/**
 * The cheque or note a receipt belongs to: the collection or payment that
 * took it in or gave it (open_cash_id), or the payment that passed it on or
 * sent it back (close_cash_id). Null for any other receipt.
 *
 * @param int $cash_id erp_cash_transactions.id
 * @return array|null erp_cheque()
 */
function erp_cheque_for_cash($cash_id)
{
    if (!erp_cheques_ready() || ((int) $cash_id <= 0)) {
        return null;
    }

    $id = (int) db_value("SELECT id FROM erp_cheques
        WHERE (open_cash_id = '" . (int) $cash_id . "') OR (close_cash_id = '" . (int) $cash_id . "')
        LIMIT 1");

    return ($id > 0) ? erp_cheque($id) : null;
}

/**
 * Why a receipt of a cheque or note is not cancelled on its own: the
 * cheque would stay where it was (in the portfolio after its receipt was
 * taken back), and its next step would move the money a second time (a
 * bounce owing the customer again, a collection out of an empty
 * portfolio). It changes only by its own steps.
 *
 * @param array $cheque erp_cheque()
 * @return string
 */
function erp_cheque_receipt_refusal($cheque)
{
    $kinds = erp_cheque_kinds();
    $name = trim(($kinds[(string) ($cheque['kind'] ?? '')] ?? $kinds['cheque']) . ' ' . (string) ($cheque['serial_no'] ?? ''));

    return lang(array(
        'string' => 'This movement is a step of {var:1}, which changes only by its own steps on its screen; it cannot be cancelled on its own.',
        'vars' => $name,
    ));
}

/**
 * Why a movement of a bounced cheque or note takes no allocation: the
 * collection that took it in and the payment that sent it back cancel each
 * other out, so neither paid an invoice. Allocating the collection again
 * would close the invoice the bounce reopened; the payment could close a
 * purchase invoice of the same account. Empty for any other cheque, and for
 * a receipt that belongs to none.
 *
 * @param array|null $cheque erp_cheque()
 * @return string
 */
function erp_cheque_allocation_refusal($cheque)
{
    if (!is_array($cheque) || ((string) ($cheque['status'] ?? '') !== 'bounced')) {
        return '';
    }

    $kinds = erp_cheque_kinds();
    $name = trim(($kinds[(string) ($cheque['kind'] ?? '')] ?? $kinds['cheque']) . ' ' . (string) ($cheque['serial_no'] ?? ''));

    return lang(array(
        'string' => '{var:1} bounced: the movement that took it in and the one that sent it back cancel each other out, so neither is allocated to an invoice.',
        'vars' => $name,
    ));
}

/**
 * The allocations still on a bounced cheque's or note's receipt. A bounce
 * takes them off in its own step; one bounced before it did leaves the
 * invoices reading as paid by money that never came.
 *
 * @param array $cheque erp_cheque()
 * @return array erp_txn_settlements() rows, empty for any other cheque
 */
function erp_cheque_bounced_allocations($cheque)
{
    if (((string) ($cheque['status'] ?? '') !== 'bounced') || ((int) ($cheque['open_cash_id'] ?? 0) <= 0)) {
        return array();
    }

    $receipt = erp_receipt((int) $cheque['open_cash_id']);

    return is_array($receipt) ? erp_txn_settlements((int) $receipt['ledger_id']) : array();
}

/**
 * The WHERE of the register, over erp_cheques c and its account a.
 *
 * @param array $filters  direction ('received'|'given'|''), status, search
 * @return string
 */
function erp_cheque_where_sql($filters)
{
    $where = array('1 = 1');

    if (in_array((string) ($filters['direction'] ?? ''), array('received', 'given'), true)) {
        $where[] = "c.direction = '" . escape((string) $filters['direction']) . "'";
    }

    $status = (string) ($filters['status'] ?? '');
    if ($status === 'open') {
        $where[] = "c.status IN ('portfolio', 'deposited', 'given')";
    } elseif (array_key_exists($status, erp_cheque_statuses())) {
        $where[] = "c.status = '" . escape($status) . "'";
    }

    $search = trim((string) ($filters['search'] ?? ''));
    if ($search !== '') {
        $like = "'%" . escape(addcslashes($search, '%_\\')) . "%'";
        $columns = array_merge(array('c.serial_no', 'c.drawer', 'c.bank_name'), erp_account_copy_search_columns('erp_cheques', 'c', 'a'));
        $where[] = '(' . implode(" LIKE " . $like . " OR ", $columns) . " LIKE " . $like . ")";
    }

    return implode(' AND ', $where);
}

/**
 * The register's order: what is still open first, soonest due first, then
 * the closed ones, latest due first, so a list that is cut loses the oldest.
 * Pure.
 *
 * @return string
 */
function erp_cheque_order_sql()
{
    $open = "c.status IN ('portfolio', 'deposited', 'given')";

    return "(" . $open . ") DESC, IF(" . $open . ", c.due_date, NULL) ASC, c.due_date DESC, c.id DESC";
}

/**
 * The register, in erp_cheque_order_sql()'s order.
 *
 * @param array $filters  direction ('received'|'given'|''), status, search, limit
 * @return array
 */
function erp_cheque_rows($filters = array())
{
    if (!erp_cheques_ready()) {
        return array();
    }

    return (array) db_items("SELECT c.*, " . erp_account_copy_select('erp_cheques', 'c', 'a') . "
        FROM erp_cheques c
        LEFT JOIN erp_accounts a ON a.id = c.account_id
        WHERE " . erp_cheque_where_sql($filters) . "
        ORDER BY " . erp_cheque_order_sql() . "
        LIMIT " . max(1, (int) ($filters['limit'] ?? 500)));
}

/**
 * How many cheques and notes the filters match, drawn or not.
 *
 * @param array $filters  as erp_cheque_rows()
 * @return int
 */
function erp_cheque_count($filters = array())
{
    if (!erp_cheques_ready()) {
        return 0;
    }

    return (int) db_value("SELECT COUNT(*)
        FROM erp_cheques c
        LEFT JOIN erp_accounts a ON a.id = c.account_id
        WHERE " . erp_cheque_where_sql($filters));
}

/**
 * What is still open: in the portfolio or at the bank, and given out.
 *
 * @return array ['received' => [count, amount], 'given' => [count, amount],
 *                'due_week' => count due from today to a week on, 'overdue' => count past due]
 */
function erp_cheque_totals()
{
    $out = array('received' => array(0, 0), 'given' => array(0, 0), 'due_week' => 0, 'overdue' => 0);

    if (!erp_cheques_ready()) {
        return $out;
    }

    foreach ((array) db_items("SELECT direction, COUNT(*) AS count, COALESCE(SUM(amount_base), 0) AS amount
        FROM erp_cheques WHERE status IN ('portfolio', 'deposited', 'given') GROUP BY direction") as $row) {
        $out[(string) $row['direction']] = array((int) $row['count'], (int) $row['amount']);
    }

    // The coming week only, as the invoice list's "Due this week": a cheque
    // past its date is counted apart, not as one about to fall due.
    $out['due_week'] = (int) db_value("SELECT COUNT(*) FROM erp_cheques
        WHERE status IN ('portfolio', 'deposited', 'given') AND due_date >= CURDATE() AND due_date <= DATE_ADD(CURDATE(), INTERVAL 7 DAY)");
    $out['overdue'] = (int) db_value("SELECT COUNT(*) FROM erp_cheques
        WHERE status IN ('portfolio', 'deposited', 'given') AND due_date < CURDATE()");

    return $out;
}

/**
 * The rate of a till's currency on a day, for a movement in it.
 *
 * @param int    $till_id
 * @param string $date
 * @return array ['currency', 'rate', 'rate_date', 'source', 'error']
 */
function erp_cheque_till_rate($till_id, $date)
{
    $base = erp_base_currency();
    $currency = erp_fx_enabled() ? strtoupper(trim((string) db_value("SELECT currency FROM erp_cash_accounts WHERE id = '" . (int) $till_id . "' LIMIT 1"))) : $base;
    $currency = ($currency !== '') ? $currency : $base;

    if ($currency === $base) {
        return array('currency' => $base, 'rate' => 1.0, 'rate_date' => $date, 'source' => 'base', 'error' => '');
    }

    $known = erp_fx_rate_for($currency, $date);

    if (!is_array($known)) {
        return array('currency' => $currency, 'rate' => 0.0, 'rate_date' => $date, 'source' => '', 'error' => lang(array(
            'string' => 'No exchange rate is recorded for {var:1} on {var:2}. Run Update Exchange Rates or enter the rate.',
            'vars' => array($currency, prepare_form_data_for_output($date, 'date')),
        )));
    }

    return array('currency' => $currency, 'rate' => (float) $known['rate'], 'rate_date' => (string) $known['rate_date'], 'source' => (string) $known['source'], 'error' => '');
}

/**
 * The rate a bounce is posted at, taken from the receipt that took the cheque
 * in, or null when that receipt cannot give one (none, another currency, no
 * rate): then the rate of the bounce day is used.
 *
 * A bounce sends back what that receipt took in, so the two cancel out on the
 * account in the main currency too. At the rate of the bounce day the
 * customer was left owing the difference, with no invoice and no exchange
 * line behind it.
 *
 * @param array|null $receipt   erp_receipt() row: currency, exchange_rate, exchange_rate_date, exchange_rate_source
 * @param string     $currency  The portfolio till's currency
 * @return array|null ['currency', 'rate', 'rate_date', 'source', 'error']
 */
function erp_cheque_bounce_receipt_rate($receipt, $currency)
{
    if (!is_array($receipt) || (strtoupper(trim((string) ($receipt['currency'] ?? ''))) !== (string) $currency)) {
        return null;
    }

    $rate = (float) ($receipt['exchange_rate'] ?? 0);

    if ($rate <= 0) {
        return null;
    }

    return array(
        'currency' => (string) $currency,
        'rate' => $rate,
        'rate_date' => (string) ($receipt['exchange_rate_date'] ?? ''),
        'source' => (string) ($receipt['exchange_rate_source'] ?? ''),
        'error' => '',
    );
}

/**
 * The rate an endorse or bounce payment out of the portfolio is posted at:
 * a bounce at the rate of the receipt that took the cheque in, a pass-on at
 * the rate of its own day. What the step and the API both ask.
 *
 * @param array  $cheque  erp_cheques row: portfolio_till_id, open_cash_id
 * @param string $step    endorse | bounce
 * @param string $date    The step's date, Y-m-d
 * @return array erp_cheque_till_rate()
 */
function erp_cheque_step_rate($cheque, $step, $date)
{
    $rate = erp_cheque_till_rate((int) ($cheque['portfolio_till_id'] ?? 0), $date);

    if (((string) $step === 'bounce') && ((int) ($cheque['open_cash_id'] ?? 0) > 0)) {
        $own = erp_cheque_bounce_receipt_rate(erp_receipt((int) $cheque['open_cash_id']), (string) $rate['currency']);

        if ($own !== null) {
            return $own;
        }
    }

    return $rate;
}

/**
 * Whether a step is dated. A deposit moves no money and keeps no date, and
 * its form has no date box: asking its date refused a cheque taken on a
 * later day with a date nobody could change.
 *
 * @param string $step
 * @return bool
 */
function erp_cheque_step_is_dated($step)
{
    return ((string) $step !== 'deposit');
}

/**
 * Largest amount a cheque or note may carry, in minor units: just under a
 * trillion in the till's currency. Far below the BIGINT columns, so the till
 * and account balances that add many of them up cannot run past their limit.
 */
const ERP_CHEQUE_MAX_AMOUNT = 99999999999999;

/**
 * Why an amount in minor units cannot be a cheque's, or '' when it can.
 *
 * Takes the float erp_kurus() returns for a figure past PHP_INT_MAX and
 * answers without casting it, so no "not representable as an int" warning.
 *
 * @param int|float|string $amount
 * @return string
 */
function erp_cheque_amount_refusal($amount)
{
    if (!is_int($amount) && !is_float($amount) && !(is_string($amount) && is_numeric($amount))) {
        return lang('Enter an amount greater than zero.');
    }

    $amount = is_string($amount) ? (float) $amount : $amount;

    if ($amount > ERP_CHEQUE_MAX_AMOUNT) {
        return lang('The amount is too large.');
    }

    if ($amount < 1) {
        return lang('Enter an amount greater than zero.');
    }

    return '';
}

/**
 * A cheque's notes with a step's reason added: the step's name in front of
 * it, so it reads as what happened, and the old notes shortened at their end
 * when both do not fit the 255 characters of the column. Before, the reason
 * was glued on without a label and lost whole once the notes were long.
 *
 * @param string $notes   The notes the cheque has
 * @param string $label   The status the step leads to ('Bounced')
 * @param string $reason  At most 150 characters
 * @return string
 */
function erp_cheque_notes_with_reason($notes, $label, $reason)
{
    $notes = trim((string) $notes);
    $reason = mb_substr(trim((string) $reason), 0, 150);

    if ($reason === '') {
        return mb_substr($notes, 0, 255);
    }

    $added = trim((string) $label) . ': ' . $reason;

    if ($notes === '') {
        return mb_substr($added, 0, 255);
    }

    $separator = ' · ';
    $room = 255 - mb_strlen($added) - mb_strlen($separator);

    if (mb_strlen($notes) > $room) {
        $notes = rtrim(mb_substr($notes, 0, max(0, $room - 1))) . '…';
    }

    return mb_substr($notes . $separator . $added, 0, 255);
}

/**
 * Record a cheque or note: taken from a customer into the portfolio, or
 * given to a supplier out of the given-cheques till.
 *
 * @param array $data  direction, kind, account_id, amount (kurus), doc_date, due_date,
 *                     serial_no, bank_name, branch, drawer, till_id, notes
 * @param int   $user_id
 * @return array ['success' => bool, 'id' => int, 'error' => string, 'field' => string]
 */
function erp_cheque_create($data, $user_id)
{
    $fail = function ($message, $field = '_error') {
        return array('success' => false, 'id' => 0, 'error' => $message, 'field' => $field);
    };

    if (!erp_cheques_ready()) {
        return $fail(lang('Cheques and notes come with the software update; run the update to use them.'));
    }

    $direction = ((string) ($data['direction'] ?? '') === 'given') ? 'given' : 'received';
    $kind = ((string) ($data['kind'] ?? '') === 'note') ? 'note' : 'cheque';
    // Compared before the cast: (int) of a float past PHP_INT_MAX warned and
    // turned a huge typed figure into 0, refused as "greater than zero".
    $amount = $data['amount'] ?? 0;
    if (($refusal = erp_cheque_amount_refusal($amount)) !== '') {
        return $fail($refusal, 'amount');
    }
    $amount = (int) $amount;
    $doc_date = (string) ($data['doc_date'] ?? '');
    $due_date = (string) ($data['due_date'] ?? '');
    $till_id = (int) ($data['till_id'] ?? 0);

    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $doc_date)) {
        return $fail(lang('Please enter a valid date.'), 'doc_date');
    }
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $due_date)) {
        return $fail(lang('Enter the date it falls due.'), 'due_date');
    }
    if ($till_id <= 0) {
        return $fail(lang('Choose where it is kept.'), 'till_id');
    }
    // Asked here, not left to the receipt, so the error marks the Account field.
    if ((int) ($data['account_id'] ?? 0) <= 0) {
        return $fail(lang('Choose an account.'), 'account_id');
    }

    $rate = erp_cheque_till_rate($till_id, $doc_date);
    if ($rate['error'] !== '') {
        return $fail($rate['error']);
    }

    $kinds = erp_cheque_kinds();
    $serial = mb_substr(trim((string) ($data['serial_no'] ?? '')), 0, 40);
    $description = trim($kinds[$kind] . ' ' . $serial) . ' · ' . lang(array('string' => 'due {var:1}', 'vars' => prepare_form_data_for_output($due_date, 'date', false)));

    if (!erp_tx_begin()) {
        return $fail(erp_tx_error());
    }

    $posted = erp_post_receipt(array(
        'direction' => ($direction === 'received') ? 'collection' : 'payment',
        'account_id' => (int) ($data['account_id'] ?? 0),
        'cash_account_id' => $till_id,
        'amount' => $amount,
        'doc_date' => $doc_date,
        'currency' => $rate['currency'],
        'exchange_rate' => $rate['rate'],
        'exchange_rate_date' => $rate['rate_date'],
        'exchange_rate_source' => $rate['source'],
        'payment_method' => ($kind === 'cheque') ? 'cheque' : 'other',
        'description' => mb_substr($description, 0, 255),
        'created_by' => (int) $user_id,
        // A given cheque leaves its till before the bank pays it, so the
        // given-cheques till is below zero until then.
        'allow_below_zero' => true,
        // A cheque keeps the dates written on it and its steps.
        'allow_future_date' => true,
    ));

    if (empty($posted['success'])) {
        erp_tx_rollback();
        return $fail((string) $posted['error']);
    }

    $copy = erp_account_copy('erp_cheques', (int) $data['account_id']);

    $ok = erp_query("INSERT INTO erp_cheques SET
            kind = '" . $kind . "',
            direction = '" . $direction . "',
            account_id = '" . (int) $data['account_id'] . "',"
            . ($copy ? "
            account_title = '" . escape($copy['account_title']) . "',
            account_tax_number = '" . escape($copy['account_tax_number']) . "'," : '') . "
            amount = '" . $amount . "',
            currency = '" . escape($rate['currency']) . "',
            amount_base = '" . (int) $posted['amount_base'] . "',
            doc_date = '" . escape($doc_date) . "',
            due_date = '" . escape($due_date) . "',
            serial_no = '" . escape($serial) . "',
            bank_name = '" . escape(mb_substr(trim((string) ($data['bank_name'] ?? '')), 0, 100)) . "',
            branch = '" . escape(mb_substr(trim((string) ($data['branch'] ?? '')), 0, 100)) . "',
            drawer = '" . escape(mb_substr(trim((string) ($data['drawer'] ?? '')), 0, 150)) . "',
            status = '" . (($direction === 'received') ? 'portfolio' : 'given') . "',
            portfolio_till_id = '" . $till_id . "',
            open_cash_id = '" . (int) $posted['cash_id'] . "',
            notes = '" . escape(mb_substr(trim((string) ($data['notes'] ?? '')), 0, 255)) . "',
            created_by = '" . (int) $user_id . "',
            created_at = UNIX_TIMESTAMP(),
            updated_at = UNIX_TIMESTAMP()");

    if ($ok === false) {
        $error = erp_db_error();
        erp_tx_rollback();
        return $fail($error);
    }

    $id = (int) mysqli_insert_id(db::$con);

    if (!erp_tx_commit()) {
        $error = erp_db_error();
        erp_tx_rollback();
        return $fail($error);
    }

    return array('success' => true, 'id' => $id, 'error' => '', 'field' => '');
}

/**
 * Where each step can be taken from.
 *
 * @return array  step => statuses it starts from
 */
function erp_cheque_step_from()
{
    return array(
        'deposit' => array('portfolio'),
        'collect' => array('portfolio', 'deposited'),
        'endorse' => array('portfolio'),
        'bounce' => array('portfolio', 'deposited'),
        'pay' => array('given'),
    );
}

/**
 * The note shown once a step is taken, saying what it did: handing a cheque
 * to the bank moves no money, collecting it or the bank paying a given one is
 * a transfer between the business's own tills, and passing it on or a bounce
 * is a movement on the till and the account.
 *
 * A bounce also says how many invoices it opened again.
 *
 * @param string $step     deposit | collect | endorse | bounce | pay
 * @param int    $reopened Invoices a bounce opened again
 * @return string
 */
function erp_cheque_step_note($step, $reopened = 0)
{
    switch ((string) $step) {
        case 'deposit':
            return lang('Handed to the bank for collection. The money moves when the bank collects it.');
        case 'collect':
        case 'pay':
            return lang('Done. The amount moved between your tills as a transfer.');
        case 'bounce':
            $note = lang('Done. The movement is in the till and on the account.');
            $count = (int) $reopened;

            if ($count === 1) {
                return $note . ' ' . lang('The invoice the cheque or note had closed is open again.');
            }

            return ($count > 1) ? $note . ' ' . lang(array('string' => 'The {var:1} invoices the cheque or note had closed are open again.', 'vars' => $count)) : $note;
        default:
            return lang('Done. The movement is in the till and on the account.');
    }
}

/**
 * The date a step's form sent, as the step takes it: today when the box was
 * left empty, the ISO date as it came, a date in the site's order turned to
 * ISO. Anything else is passed on as typed, so erp_cheque_step_date_refusal()
 * refuses it; before, it became today and the money moved on a day nobody
 * chose.
 *
 * @param string $typed
 * @return string
 */
function erp_cheque_typed_step_date($typed)
{
    $typed = trim((string) $typed);

    if ($typed === '') {
        return date('Y-m-d');
    }

    if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $typed)) {
        return $typed;
    }

    return validate_date($typed) ? (string) prepare_form_data_for_input($typed, 'date') : $typed;
}

/**
 * Why a step cannot carry this date, or '' when it can.
 *
 * A step is dated on or after the day the cheque or note was taken or given
 * (doc_date): dated before it, the money would leave the portfolio before it
 * came in and the till would read below zero for the days in between.
 *
 * @param string $date      Y-m-d
 * @param string $doc_date  The cheque's own date, Y-m-d
 * @return string
 */
function erp_cheque_step_date_refusal($date, $doc_date)
{
    $date = (string) $date;
    $doc_date = (string) $doc_date;

    // The shape alone let 2026-02-30 through to the till movement: a day that
    // is not on the calendar, which MySQL zeroes or refuses by its SQL mode.
    if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $date, $parts) || !checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1])) {
        return lang('Please enter a valid date.');
    }

    if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $doc_date) && (strcmp($date, $doc_date) < 0)) {
        return lang(array(
            'string' => 'The date of a step cannot be before the cheque or note\'s own date ({var:1}).',
            'vars' => prepare_form_data_for_output($doc_date, 'date', false),
        ));
    }

    return '';
}

/**
 * Why a till cannot be the bank side of a deposit, collect or pay step, or ''.
 *
 * The screen and the API ask the same: the till exists, is active, is not the
 * cheque's own portfolio, and keeps the portfolio's currency, since collecting
 * and paying move the money between the two. A bank taken off after the
 * cheque went to it stays usable for that cheque, so it can still be collected.
 *
 * @param array|null $till             erp_cash_accounts row: id, is_active
 * @param array      $cheque           erp_cheques row: bank_till_id, portfolio_till_id
 * @param string     $kept_currency    the portfolio till's currency
 * @param string     $bank_currency    the bank till's currency
 * @return string
 */
function erp_cheque_bank_till_refusal($till, $cheque, $kept_currency, $bank_currency)
{
    $stored = is_array($till) && ((int) $till['id'] === (int) ($cheque['bank_till_id'] ?? 0));

    if (($refusal = erp_cash_till_row_refusal($till, $stored)) !== '') {
        return $refusal;
    }

    if ((int) $till['id'] === (int) ($cheque['portfolio_till_id'] ?? 0)) {
        return lang('Choose two different accounts.');
    }

    if ((string) $kept_currency !== (string) $bank_currency) {
        return lang(array(
            'string' => 'The two accounts are kept in different currencies ({var:1} and {var:2}); a transfer has to stay in one.',
            'vars' => array((string) $kept_currency, (string) $bank_currency),
        ));
    }

    return '';
}

/**
 * erp_cheque_bank_till_refusal() for a till by its id, with the currencies of
 * that till and the cheque's portfolio read from the database: what the step
 * and the API both ask.
 *
 * @param int   $bank_till_id
 * @param array $cheque  erp_cheques row: bank_till_id, portfolio_till_id
 * @return string
 */
function erp_cheque_bank_till_id_refusal($bank_till_id, $cheque)
{
    $bank_row = db_item("SELECT id, is_active, currency FROM erp_cash_accounts WHERE id = '" . (int) $bank_till_id . "' LIMIT 1");
    $portfolio_row = db_item("SELECT id, currency FROM erp_cash_accounts WHERE id = '" . (int) ($cheque['portfolio_till_id'] ?? 0) . "' LIMIT 1");
    $base = erp_base_currency();
    $currency_of = function ($row) use ($base) {
        $currency = (is_array($row) && erp_fx_enabled()) ? strtoupper(trim((string) ($row['currency'] ?? ''))) : '';

        return ($currency !== '') ? $currency : $base;
    };

    return erp_cheque_bank_till_refusal($bank_row, $cheque, $currency_of($portfolio_row), $currency_of($bank_row));
}

/**
 * The tills a cheque's bank step may choose, as a WHERE condition on
 * erp_cash_accounts: the active ones but its portfolio, and the bank it was
 * handed to even when that bank was taken off since, the one
 * erp_cheque_bank_till_refusal() still lets it be collected at. Without it the
 * list lacked that bank and the form posted the first active till instead.
 *
 * @param array $cheque  erp_cheques row: bank_till_id, portfolio_till_id
 * @return string
 */
function erp_cheque_bank_till_choices_where($cheque)
{
    $stored = (int) ($cheque['bank_till_id'] ?? 0);
    $active = ($stored > 0) ? "(is_active = 1 OR id = '" . $stored . "')" : 'is_active = 1';

    return $active . " AND id <> '" . (int) ($cheque['portfolio_till_id'] ?? 0) . "'";
}

/**
 * Why a cheque or note cannot be passed on to this account, or ''.
 *
 * The screen and the API ask the same: the account exists, is active, and is
 * not the one the cheque came from. Passed back to its own customer, the step
 * was a payment to them that left the invoices the cheque had closed reading
 * as paid, which only a bounce opens again.
 *
 * @param array|null $account  erp_account() row: id, status
 * @param array      $cheque   erp_cheques row: account_id
 * @return string
 */
function erp_cheque_endorse_account_refusal($account, $cheque)
{
    if (!is_array($account)) {
        return lang('That account could not be found.');
    }

    if ((string) ($account['status'] ?? '') !== 'active') {
        return lang('That account is not active.');
    }

    if ((int) $account['id'] === (int) ($cheque['account_id'] ?? 0)) {
        return lang('Pass it on to an account other than the one it came from.');
    }

    return '';
}

/**
 * Whether a step's movement may take the till it leaves below zero: only
 * when that till is the cheque's own (its portfolio, or the given-cheques
 * till, which lives below zero between the giving and the bank's payment).
 * Paying a given cheque takes the money out of the till chosen as the bank,
 * and a cash drawer chosen there refuses what it does not hold, as on any
 * transfer (erp_till_outflow_row_refusal()).
 *
 * @param int   $from_till_id  the till the money leaves
 * @param array $cheque        erp_cheques row: portfolio_till_id
 * @return bool
 */
function erp_cheque_step_skips_below_zero($from_till_id, $cheque)
{
    $own = (int) ($cheque['portfolio_till_id'] ?? 0);

    return ($own > 0) && ((int) $from_till_id === $own);
}

/**
 * The next step of a cheque or note.
 *
 * @param int    $id
 * @param string $step     deposit | collect | endorse | bounce | pay
 * @param array  $options  date, bank_till_id, account_id (endorse), reason
 * @param int    $user_id
 * @return array ['success' => bool, 'error' => string]
 */
function erp_cheque_step($id, $step, $options, $user_id)
{
    $fail = function ($message) {
        return array('success' => false, 'error' => $message);
    };

    $cheque = erp_cheque($id);

    if ($cheque === null) {
        return $fail(lang('The cheque or note could not be found.'));
    }

    $status = (string) $cheque['status'];
    $allowed = erp_cheque_step_from();

    if (!in_array($status, $allowed[$step] ?? array(), true)) {
        return $fail(lang('It cannot take that step from where it is now.'));
    }

    $date = (string) ($options['date'] ?? date('Y-m-d'));
    if (erp_cheque_step_is_dated($step) && (($refusal = erp_cheque_step_date_refusal($date, (string) $cheque['doc_date'])) !== '')) {
        return $fail($refusal);
    }

    $kinds = erp_cheque_kinds();
    $name = trim($kinds[(string) $cheque['kind']] . ' ' . (string) $cheque['serial_no']);
    $bank_till = (int) ($options['bank_till_id'] ?? 0);

    if (in_array($step, array('deposit', 'collect', 'pay'), true) && ($bank_till <= 0)) {
        $bank_till = (int) $cheque['bank_till_id'];
    }

    if (in_array($step, array('deposit', 'collect', 'pay'), true) && ($bank_till <= 0)) {
        return $fail(lang('Choose the bank account.'));
    }

    if (in_array($step, array('deposit', 'collect', 'pay'), true)
        && (($refusal = erp_cheque_bank_till_id_refusal($bank_till, $cheque)) !== '')) {
        return $fail($refusal);
    }

    if ($step === 'deposit') {
        db("UPDATE erp_cheques SET status = 'deposited', bank_till_id = '" . $bank_till . "', updated_at = UNIX_TIMESTAMP()
            WHERE id = '" . (int) $cheque['id'] . "' AND status = 'portfolio'");

        return (mysqli_affected_rows(db::$con) === 1) ? array('success' => true, 'error' => '') : $fail(lang('It cannot take that step from where it is now.'));
    }

    // What a bounce opens again, read before the transaction as
    // erp_receipt_cancel() reads it.
    $opened = (($step === 'bounce') && ((int) $cheque['open_cash_id'] > 0)) ? erp_receipt((int) $cheque['open_cash_id']) : null;
    $invoice_ids = is_array($opened) ? array_column(erp_txn_settlements((int) $opened['ledger_id']), 'invoice_id') : array();

    if (!erp_tx_begin()) {
        return $fail(erp_tx_error());
    }

    // Claimed first: a second click, or a second screen, takes no step.
    $claimed = db_item("SELECT id FROM erp_cheques WHERE id = '" . (int) $cheque['id'] . "' AND status = '" . escape($status) . "' LIMIT 1 FOR UPDATE");

    if (!is_array($claimed)) {
        erp_tx_rollback();
        return $fail(lang('It cannot take that step from where it is now.'));
    }

    // The tills, then the invoices, before the money is posted to the account
    // (erp_lock_rows()).
    if (!erp_lock_rows('erp_cash_accounts', array((int) $cheque['portfolio_till_id'], $bank_till))
        || !erp_lock_rows('erp_invoices', $invoice_ids)) {
        $error = erp_db_error();
        erp_tx_rollback();
        return $fail($error);
    }

    $close_id = 0;
    $endorsed = 0;
    $reopened = array();

    if (($step === 'collect') || ($step === 'pay')) {
        $from_till = ($step === 'collect') ? (int) $cheque['portfolio_till_id'] : $bank_till;

        $moved = erp_post_transfer(array(
            'from_id' => $from_till,
            'to_id' => ($step === 'collect') ? $bank_till : (int) $cheque['portfolio_till_id'],
            'amount' => (int) $cheque['amount'],
            'doc_date' => $date,
            'description' => mb_substr((($step === 'collect') ? lang(array('string' => '{var:1} collected', 'vars' => $name)) : lang(array('string' => '{var:1} paid by the bank', 'vars' => $name))), 0, 255),
            'created_by' => (int) $user_id,
            // Paying a given cheque takes the money out of the till chosen
            // as the bank, which keeps the balance check of any outflow.
            'allow_below_zero' => erp_cheque_step_skips_below_zero($from_till, $cheque),
            // A cheque keeps the dates written on it and its steps.
            'allow_future_date' => true,
            // The cheque already sits in its portfolio; taking that till off
            // must not strand it there.
            'allow_inactive_till' => true,
        ));

        if (empty($moved['success'])) {
            erp_tx_rollback();
            return $fail((string) $moved['error']);
        }

        $close_id = (int) $moved['in_id'];
    } else {
        // Passed on to a supplier, or back to the customer: money out of the
        // portfolio to that account, which settles or restores the debt.
        $to_account = ($step === 'endorse') ? (int) ($options['account_id'] ?? 0) : (int) $cheque['account_id'];

        if ($to_account <= 0) {
            erp_tx_rollback();
            return $fail(lang('Choose an account.'));
        }

        if (($step === 'endorse') && (($refusal = erp_cheque_endorse_account_refusal(erp_account($to_account), $cheque)) !== '')) {
            erp_tx_rollback();
            return $fail($refusal);
        }

        // A bounce at the rate its receipt took the cheque in at, so the two
        // cancel out on the account; a pass-on at the rate of its day.
        $rate = erp_cheque_step_rate($cheque, $step, $date);
        if ($rate['error'] !== '') {
            erp_tx_rollback();
            return $fail($rate['error']);
        }

        $reason = mb_substr(trim((string) ($options['reason'] ?? '')), 0, 150);
        $posted = erp_post_receipt(array(
            'direction' => 'payment',
            'closes_deposit' => is_array($opened) && (erp_held_deposit_state($opened)['mark'] === 1),
            'account_id' => $to_account,
            'cash_account_id' => (int) $cheque['portfolio_till_id'],
            'amount' => (int) $cheque['amount'],
            'doc_date' => $date,
            'currency' => $rate['currency'],
            'exchange_rate' => $rate['rate'],
            'exchange_rate_date' => $rate['rate_date'],
            'exchange_rate_source' => $rate['source'],
            'payment_method' => ((string) $cheque['kind'] === 'cheque') ? 'cheque' : 'other',
            'undoes_receipt' => ($step === 'bounce'),
            'description' => mb_substr((($step === 'endorse')
                ? lang(array('string' => '{var:1} passed on', 'vars' => $name))
                : lang(array('string' => '{var:1} bounced', 'vars' => $name))) . (($reason !== '') ? ': ' . $reason : ''), 0, 255),
            'created_by' => (int) $user_id,
            'allow_below_zero' => true,
            // A cheque keeps the dates written on it and its steps.
            'allow_future_date' => true,
            'allow_inactive_till' => true,
            // A bounce goes to the name the cheque was taken from; a pass-on
            // is a new paper to another account, with the name it has now.
            'account_copy' => ($step === 'bounce') ? erp_account_copy_held('erp_cheques', (int) $cheque['id']) : null,
        ));

        if (empty($posted['success'])) {
            erp_tx_rollback();
            return $fail((string) $posted['error']);
        }

        $close_id = (int) $posted['cash_id'];
        $endorsed = ($step === 'endorse') ? $to_account : 0;

        // A bounced cheque never paid what its receipt closed: the invoices
        // ask for their money again, as when a receipt is cancelled, so the
        // returned debt shows on open invoices, aging and overdue lists.
        if (is_array($opened)) {
            $unsettled = erp_txn_unsettle_all((int) $opened['ledger_id'], (int) $user_id, $date);

            if ($unsettled === false) {
                $error = erp_db_error();
                erp_tx_rollback();
                return $fail(($error !== '') ? $error : lang('The allocation could not be removed.'));
            }

            $reopened = array_values($unsettled);
        }
    }

    $new_status = array('collect' => 'collected', 'pay' => 'paid', 'endorse' => 'endorsed', 'bounce' => 'bounced');
    $statuses = erp_cheque_statuses();
    $notes = erp_cheque_notes_with_reason((string) $cheque['notes'], $statuses[$new_status[$step]][0], (string) ($options['reason'] ?? ''));

    $ok = erp_query("UPDATE erp_cheques SET status = '" . $new_status[$step] . "',
            bank_till_id = IF('" . $bank_till . "' > 0, '" . $bank_till . "', bank_till_id),
            endorsed_account_id = '" . $endorsed . "',
            close_cash_id = '" . $close_id . "',
            closed_date = '" . escape($date) . "',
            notes = '" . escape($notes) . "',
            updated_at = UNIX_TIMESTAMP()
        WHERE id = '" . (int) $cheque['id'] . "'");

    if (($ok === false) || !erp_tx_commit()) {
        $error = erp_db_error();
        erp_tx_rollback();
        return $fail($error);
    }

    return array('success' => true, 'error' => '', 'reopened' => $reopened);
}
