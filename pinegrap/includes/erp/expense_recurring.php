<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * ERP - repeating expenses.
 *
 * Rent, the internet line, a software subscription: the same expense every
 * month, every three months or every year. A recurrence is started from an
 * expense and keeps what the next one is made of - category, supplier,
 * amount, tax - and when it is due (next_date). Each one that has come due is
 * written as an expense of its own through erp_expense_save(), with the
 * lock, the tax and the till rules every expense has; the recurrence then
 * moves on to the next date.
 *
 * The next one is left to pay (with a due date, when the recurrence has a
 * term), or paid from the till the recurrence names on its own date - for a
 * direct debit or a card subscription. A bill whose amount changes every
 * month (electricity) is left to pay: the operator corrects the amount before
 * paying it.
 *
 * The run is the daily job (erp_expense_recurring_job.php) and a visit to the
 * expenses list by someone who may change them, so a store without a crontab
 * still gets its rent written. A run catches up at most twelve missed
 * occurrences of one recurrence; a date inside a locked period is skipped and
 * said so on the recurrence and on the bell.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_ERP_ENTRY')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/repeat_date.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/on_behalf.php');

/**
 * Whether the recurrence table is there (2026.4.4, 4.96).
 *
 * @return bool
 */
function erp_expense_recurring_ready()
{
    static $ready = null;

    if ($ready === null) {
        $ready = function_exists('erp_expenses_ready') && erp_expenses_ready()
            && waf_table_has_column('erp_expense_recurrences', 'next_date')
            && waf_table_has_column('erp_expenses', 'recurrence_id');
    }

    return $ready;
}

/**
 * How often a recurrence may come round, as the screens name it.
 *
 * @return array  months => label
 */
function erp_expense_recurring_periods()
{
    return array(
        1 => lang('Every month'),
        3 => lang('Every three months'),
        6 => lang('Every six months'),
        12 => lang('Every year'),
    );
}

/**
 * Whether a typed first or end date of a repeat is a calendar day. The
 * Y-m-d pattern alone let 30 February or month 13 through; the server then
 * refused the row or stored 0000-00-00, which reads as "never due" for a
 * first date and "no end" for an end date.
 *
 * @param mixed $date
 * @return bool
 */
function erp_recurring_date_ok($date)
{
    if (!is_string($date) || (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $date, $parts) !== 1)) {
        return false;
    }

    return checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1]);
}

/**
 * Serialise the start of a repeat or a fee draft for one document. The
 * "already repeats" or "draft waiting" look and the insert are two
 * statements: a form sent twice (a double click, two tabs) passed the look
 * twice and left two active repeats, each writing every period. GET_LOCK
 * names belong to the whole server, hence the database in the name. A
 * server that refuses named locks (NULL) goes on unlocked, as before.
 *
 * @param string $kind  invoice_recurrence | expense_recurrence | late_fee
 * @param int    $id
 * @param int    $wait  Seconds to wait for a request that holds it
 * @return bool  false when another request holds it past the wait
 */
function erp_start_lock($kind, $id, $wait = 10)
{
    $locked = db_value("SELECT GET_LOCK(CONCAT('pg_erp_', '" . escape((string) $kind) . "', '.', MD5(CONCAT(DATABASE(), '.', '" . (int) $id . "'))), " . max(0, (int) $wait) . ")");

    return ($locked === null) || ((int) $locked === 1);
}

/**
 * @param string $kind
 * @param int    $id
 * @return void
 */
function erp_start_unlock($kind, $id)
{
    db_value("SELECT RELEASE_LOCK(CONCAT('pg_erp_', '" . escape((string) $kind) . "', '.', MD5(CONCAT(DATABASE(), '.', '" . (int) $id . "'))))");
}

/**
 * The date a number of months after another, on the day of the month the
 * recurrence keeps - the last day of a shorter month when it has no such day
 * (rent on the 31st is due on 30 April and 28 February).
 *
 * @param string $date    Y-m-d
 * @param int    $months
 * @param int    $day     1-31
 * @return string  Y-m-d
 */
function erp_expense_recurring_step($date, $months, $day)
{
    return pg_repeat_date((string) $date, 'monthly', (int) $months, 1, (int) $day);
}

/**
 * The first date a recurrence is due. Started for the first time, one period
 * after the expense. Started again after a stop, it goes on from the date the
 * stopped one was due, moved on to today or later: the dates before were
 * written already or passed while it was stopped, and writing them again
 * would count the same rent twice.
 *
 * @param string $expense_date  Y-m-d
 * @param int    $every_months
 * @param int    $day           1-31
 * @param string $resume_date   Y-m-d the stopped recurrence was due, or ''
 * @param string $today         Y-m-d
 * @return string  Y-m-d
 */
function erp_expense_recurring_first_date($expense_date, $every_months, $day, $resume_date = '', $today = '')
{
    $resume_date = (string) $resume_date;

    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $resume_date) || ($resume_date === '0000-00-00')) {
        return erp_expense_recurring_step((string) $expense_date, $every_months, $day);
    }

    $date = $resume_date;

    // Bounded: a hundred years of monthly dates.
    for ($round = 0; ($date < (string) $today) && ($round < 1200); $round++) {
        $date = erp_expense_recurring_step($date, $every_months, $day);
    }

    return $date;
}

/**
 * The date a stopped recurrence was due next, the latest among the
 * recurrences started from the same expense, or '' when none was. A restart
 * goes on from it (erp_expense_recurring_first_date()).
 *
 * @param array $recurrence  The stopped recurrence
 * @return string  Y-m-d or ''
 */
function erp_expense_recurrence_resume_date($recurrence)
{
    $date = (string) db_value("SELECT MAX(next_date) FROM erp_expense_recurrences
        WHERE id = '" . (int) $recurrence['id'] . "' OR source_expense_id = '" . (int) $recurrence['source_expense_id'] . "'");

    return (preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) && ($date !== '0000-00-00')) ? $date : '';
}

/**
 * One recurrence with its category and till names, or null.
 *
 * @param int $id
 * @return array|null
 */
function erp_expense_recurrence($id)
{
    if (!erp_expense_recurring_ready()) {
        return null;
    }

    $row = db_item("SELECT r.*, c.name AS category_name, t.name AS till_name
        FROM erp_expense_recurrences r
        LEFT JOIN erp_expense_categories c ON c.id = r.category_id
        LEFT JOIN erp_cash_accounts t ON t.id = r.cash_account_id
        WHERE r.id = '" . (int) $id . "'
        LIMIT 1");

    return is_array($row) ? $row : null;
}

/**
 * The recurrence an expense started or came from, or null. The expenses of
 * one repeat are the one it started from, those it wrote and those its
 * restarts wrote (a restart keeps the first expense as its source); the
 * active recurrence among them comes first, then the latest stopped one.
 *
 * @param array $expense  erp_expenses row
 * @return array|null
 */
function erp_expense_recurrence_of($expense)
{
    if (!erp_expense_recurring_ready()) {
        return null;
    }

    $linked = (int) ($expense['recurrence_id'] ?? 0);
    $family = "(source_expense_id = '" . (int) $expense['id'] . "' OR id = '" . $linked . "'
        OR source_expense_id = (SELECT l.source_expense_id FROM erp_expense_recurrences l WHERE l.id = '" . $linked . "'))";

    $id = (int) db_value("SELECT id FROM erp_expense_recurrences WHERE status = 'active' AND " . $family . " ORDER BY id DESC LIMIT 1");

    if ($id === 0) {
        $id = (int) db_value("SELECT id FROM erp_expense_recurrences WHERE " . $family . " ORDER BY id DESC LIMIT 1");
    }

    return ($id > 0) ? erp_expense_recurrence($id) : null;
}

/**
 * Whether the family of an expense has an active repeat.
 *
 * @param array $expense  erp_expenses row
 * @return bool
 */
function erp_expense_repeats($expense)
{
    $recurrence = erp_expense_recurrence_of($expense);

    return is_array($recurrence) && ((string) $recurrence['status'] === 'active');
}

/**
 * Why an expense that is all tax (erp_expense_tax_only()) and a repeat do not
 * go together: each customs paper has a tax of its own.
 *
 * @return string
 */
function erp_expense_tax_only_repeat_refusal()
{
    return lang(array(
        'string' => 'An expense that is all {var:1}, paid at customs, cannot repeat: each customs paper has its own amount.',
        'vars' => erp_tax_label('tax'),
    ));
}

/**
 * The recurrences, active first, the soonest due first.
 *
 * @param bool $active_only
 * @return array
 */
function erp_expense_recurrences($active_only = true)
{
    if (!erp_expense_recurring_ready()) {
        return array();
    }

    return (array) db_items("SELECT r.*, c.name AS category_name, t.name AS till_name
        FROM erp_expense_recurrences r
        LEFT JOIN erp_expense_categories c ON c.id = r.category_id
        LEFT JOIN erp_cash_accounts t ON t.id = r.cash_account_id"
        . ($active_only ? " WHERE r.status = 'active'" : "") . "
        ORDER BY r.status ASC, r.next_date ASC, r.id ASC");
}

/**
 * What a repeat is called on a list: its supplier, else its description,
 * else its category. An expense needs neither of the first two.
 *
 * @param array $recurrence  From erp_expense_recurrences()
 * @return string
 */
function erp_expense_recurring_label($recurrence)
{
    foreach (array('supplier', 'description', 'category_name') as $column) {
        $words = trim((string) ($recurrence[$column] ?? ''));

        if ($words !== '') {
            return $words;
        }
    }

    return lang('Expense');
}

/**
 * The id a repeat of an expense is started under (erp_start_lock()): the
 * first expense of its family when it has repeated before, so every expense
 * of one repeat shares the lock; else the expense itself.
 *
 * @param int        $expense_id
 * @param array|null $current  erp_expense_recurrence_of() for the expense
 * @return int
 */
function erp_expense_recurrence_lock_id($expense_id, $current)
{
    $source = is_array($current) ? (int) ($current['source_expense_id'] ?? 0) : 0;

    return ($source > 0) ? $source : (int) $expense_id;
}

/**
 * Start repeating an expense. The next one is due the given number of months
 * after the expense's date, on the same day of the month; started again
 * after a stop, it goes on from where the stopped one was due and does not
 * write the dates that passed (erp_expense_recurring_first_date()).
 *
 * @param int   $expense_id
 * @param array $options   every_months (1, 3, 6, 12), due_days, pay (bool:
 *                         write the next ones as paid), cash_account_id,
 *                         payment_method, end_date (Y-m-d or '')
 * @param int   $user_id
 * @return array ['success' => bool, 'id' => int, 'error' => string,
 *               'field' => string]: field names the option the error is about
 */
function erp_expense_recurrence_create($expense_id, $options, $user_id = 0)
{
    $fail = function ($message, $field = '') {
        return array('success' => false, 'id' => 0, 'error' => $message, 'field' => $field);
    };

    if (!erp_expense_recurring_ready()) {
        return $fail(lang('Repeating expenses come with the software update; run the update to use them.'));
    }

    // One lock for the whole family: a restart sent from two of its
    // expenses at once (two tabs) would otherwise take two locks, both pass
    // the "repeats already" look and leave two active repeats, each writing
    // every period. The family is asked again under the lock.
    $expense = erp_expense((int) $expense_id);
    $lock_id = erp_expense_recurrence_lock_id((int) $expense_id, is_array($expense) ? erp_expense_recurrence_of($expense) : null);

    if (!erp_start_lock('expense_recurrence', $lock_id)) {
        return $fail(lang('This expense repeats already.'));
    }

    $made = erp_expense_recurrence_create_locked((int) $expense_id, $options, $user_id, $fail);
    erp_start_unlock('expense_recurrence', $lock_id);

    return $made;
}

/**
 * erp_expense_recurrence_create() under its lock.
 *
 * @param int      $expense_id
 * @param array    $options
 * @param int      $user_id
 * @param callable $fail
 * @return array
 */
function erp_expense_recurrence_create_locked($expense_id, $options, $user_id, $fail)
{
    $expense = erp_expense($expense_id);

    if ($expense === null) {
        return $fail(lang('The expense could not be found.'));
    }
    if ((string) $expense['status'] === 'cancelled') {
        return $fail(lang('A cancelled expense does not repeat.'));
    }
    if (erp_expense_tax_only($expense)) {
        return $fail(erp_expense_tax_only_repeat_refusal());
    }

    $current = erp_expense_recurrence_of($expense);

    if (is_array($current) && ((string) $current['status'] === 'active')) {
        return $fail(lang('This expense repeats already.'));
    }

    // Started again, from the expense the stopped one started from or from
    // one it wrote, the recurrence belongs to that first expense: the one
    // erp_expense_recurrence_of() finds for any of its expenses, so a second
    // recurrence of the same expenses is refused above.
    $source_id = is_array($current) ? (int) $current['source_expense_id'] : (int) $expense['id'];

    $every = (int) ($options['every_months'] ?? 1);

    if (!isset(erp_expense_recurring_periods()[$every])) {
        return $fail(lang('Choose how often the expense repeats.'));
    }

    $pay = !empty($options['pay']);
    $cash_account_id = $pay ? (int) ($options['cash_account_id'] ?? 0) : 0;
    $method = $pay ? (string) ($options['payment_method'] ?? 'cash') : '';

    if ($pay) {
        if (($refusal = erp_expense_till_refusal($cash_account_id, strtoupper((string) $expense['currency']), $expense['exchange_rate'] ?? 1)) !== '') {
            return $fail($refusal);
        }
        if (!in_array($method, erp_cash_payment_methods(), true)) {
            return $fail(lang('Choose a payment method.'));
        }
    }

    $end_date = trim((string) ($options['end_date'] ?? ''));

    if (($end_date !== '') && !erp_recurring_date_ok($end_date)) {
        return $fail(lang('Please enter a valid date.'), 'repeat_end');
    }

    $end_date = ($end_date !== '') ? $end_date : '0000-00-00';

    $day = (int) substr((string) $expense['expense_date'], 8, 2);
    $resume = '';

    if (is_array($current)) {
        $day = ((int) $current['day_of_month'] > 0) ? (int) $current['day_of_month'] : $day;
        $resume = erp_expense_recurrence_resume_date($current);
    }

    $next = erp_expense_recurring_first_date((string) $expense['expense_date'], $every, $day, $resume, date('Y-m-d'));

    // An end before the first one would save a repeat that never writes.
    if (($end_date !== '0000-00-00') && ($next > $end_date)) {
        return $fail(lang(array(
            'string' => 'The end date must be on or after {var:1}, the date of the first repeat.',
            'vars' => prepare_form_data_for_output($next, 'date', false),
        )), 'repeat_end');
    }

    // What the next one is made of: the amount as the receipt printed it, so
    // the tax is worked out again at the same rate.
    $ok = db("INSERT INTO erp_expense_recurrences SET
            source_expense_id = '" . $source_id . "',
            category_id = '" . (int) $expense['category_id'] . "',
            supplier = '" . escape((string) $expense['supplier']) . "',
            supplier_tax_number = '" . escape((string) $expense['supplier_tax_number']) . "',
            description = '" . escape((string) $expense['description']) . "',
            currency = '" . escape((string) $expense['currency']) . "',
            amount = '" . (int) $expense['total_amount'] . "',
            includes_tax = 1,
            tax_rate = '" . escape((string) $expense['tax_rate']) . "',
            tax_deductible = '" . ((int) $expense['tax_deductible'] === 1 ? 1 : 0) . "',
            every_months = '" . $every . "',
            day_of_month = '" . $day . "',
            due_days = '" . min(365, max(0, (int) ($options['due_days'] ?? 0))) . "',
            pay_mode = '" . ($pay ? 'paid' : 'unpaid') . "',
            cash_account_id = '" . $cash_account_id . "',
            payment_method = '" . escape($method) . "',
            next_date = '" . escape($next) . "',
            end_date = '" . escape($end_date) . "',
            status = 'active',
            created_by = '" . (int) $user_id . "',
            created_at = '" . time() . "',
            updated_at = '" . time() . "'");

    if ($ok === false) {
        return $fail(lang('The repeat could not be saved.'));
    }

    $id = (int) mysqli_insert_id(db::$con);

    db("UPDATE erp_expenses SET recurrence_id = '" . $id . "' WHERE id = '" . (int) $expense['id'] . "'");

    return array('success' => true, 'id' => $id, 'error' => '', 'field' => '');
}

/**
 * What a changed expense hands to the active repeat of its family: the
 * columns of erp_expense_recurrences whose value differs from the expense
 * (category, supplier, tax number, description, tax_deductible, and the
 * amount as the receipt printed it with its tax rate). How often it repeats,
 * the day, the end and the till stay. In another currency the amount and the
 * rate stay too: that is not a corrected amount, and a repeat written as paid
 * pays from a till in its own currency. An expense that is all tax hands over
 * nothing: it is another kind of paper than the ones the repeat writes.
 *
 * @param array      $expense     erp_expenses row as saved
 * @param array|null $recurrence  erp_expense_recurrences row, or null
 * @return array column => value; empty when there is nothing to write
 */
function erp_expense_recurrence_changes($expense, $recurrence)
{
    if (!is_array($recurrence) || ((string) ($recurrence['status'] ?? '') !== 'active') || erp_expense_tax_only($expense)) {
        return array();
    }

    $wanted = array(
        'category_id' => (int) ($expense['category_id'] ?? 0),
        'supplier' => (string) ($expense['supplier'] ?? ''),
        'supplier_tax_number' => (string) ($expense['supplier_tax_number'] ?? ''),
        'description' => (string) ($expense['description'] ?? ''),
        'tax_deductible' => ((int) ($expense['tax_deductible'] ?? 0) === 1) ? 1 : 0,
    );

    if (strtoupper((string) ($expense['currency'] ?? '')) === strtoupper((string) ($recurrence['currency'] ?? ''))) {
        $wanted['amount'] = (int) ($expense['total_amount'] ?? 0);
        $wanted['tax_rate'] = (string) ($expense['tax_rate'] ?? '0');
    }

    $changes = array();

    foreach ($wanted as $column => $value) {
        $same = ($column === 'tax_rate')
            ? ((float) ($recurrence[$column] ?? 0) === (float) $value)
            : ((string) ($recurrence[$column] ?? '') === (string) $value);

        if (!$same) {
            $changes[$column] = $value;
        }
    }

    return $changes;
}

/**
 * Hand a changed expense's figures to the active repeat of its family
 * (erp_expense_recurrence_of()), so the next ones it writes carry the
 * correction; the expenses it wrote already stay. Called inside the
 * expense's transaction.
 *
 * @param int $expense_id
 * @return bool false when the update failed
 */
function erp_expense_recurrence_follow($expense_id)
{
    if (!erp_expense_recurring_ready()) {
        return true;
    }

    $expense = erp_expense((int) $expense_id);

    if ($expense === null) {
        return true;
    }

    $recurrence = erp_expense_recurrence_of($expense);
    $changes = erp_expense_recurrence_changes($expense, $recurrence);

    if (empty($changes)) {
        return true;
    }

    $sets = array();
    foreach ($changes as $column => $value) {
        $sets[] = $column . " = '" . escape((string) $value) . "'";
    }
    $sets[] = "updated_at = '" . time() . "'";

    return erp_query("UPDATE erp_expense_recurrences SET " . implode(', ', $sets) . " WHERE id = '" . (int) $recurrence['id'] . "' AND status = 'active'") !== false;
}

/**
 * Stop a recurrence. The expenses it wrote stay as they are.
 *
 * @param int $id
 * @param int $user_id
 * @return bool
 */
function erp_expense_recurrence_stop($id, $user_id = 0)
{
    if (!erp_expense_recurring_ready()) {
        return false;
    }

    return (db("UPDATE erp_expense_recurrences SET status = 'stopped', stopped_at = '" . time() . "', stopped_by = '" . (int) $user_id . "',
            updated_at = '" . time() . "'
        WHERE id = '" . (int) $id . "' AND status = 'active'") !== false);
}

/**
 * Whether cancelling an expense stops a recurrence: only an active one
 * started from that very expense. An expense the repeat wrote, or the one a
 * restart was made from, is not its source (a restart keeps the first
 * expense as source), so cancelling it leaves the repeat running.
 *
 * Asked at the cancel and never by the run: a restart after this stop keeps
 * the cancelled first expense as source and must go on.
 *
 * @param array|null $recurrence  erp_expense_recurrences row
 * @param int        $expense_id  the expense being cancelled
 * @return bool
 */
function erp_expense_recurring_source_cancel_stops($recurrence, $expense_id)
{
    return is_array($recurrence)
        && ((string) ($recurrence['status'] ?? '') === 'active')
        && ((int) $expense_id > 0)
        && ((int) ($recurrence['source_expense_id'] ?? 0) === (int) $expense_id);
}

/**
 * The reason kept on a recurrence stopped by the cancel of its source.
 *
 * @return string
 */
function erp_expense_recurring_source_cancelled_reason()
{
    return lang('Stopped: the expense it repeats was cancelled.');
}

/**
 * The active recurrences a cancel of the expense would stop. Read with the
 * expense's cancel; under FOR UPDATE when called inside its transaction.
 *
 * @param int  $expense_id
 * @param bool $for_update
 * @return array erp_expense_recurrences rows
 */
function erp_expense_recurrences_stopped_by_cancel($expense_id, $for_update = false)
{
    if (!erp_expense_recurring_ready() || ((int) $expense_id <= 0)) {
        return array();
    }

    $rows = (array) db_items("SELECT * FROM erp_expense_recurrences
        WHERE source_expense_id = '" . (int) $expense_id . "' AND status = 'active'"
        . ($for_update ? " FOR UPDATE" : ""));
    $stops = array();

    foreach ($rows as $row) {
        if (erp_expense_recurring_source_cancel_stops($row, $expense_id)) {
            $stops[] = $row;
        }
    }

    return $stops;
}

/**
 * Stop the active recurrences started from an expense being cancelled, with
 * the reason kept in last_error. Runs inside the cancel's transaction, so
 * the expense and its repeat are cancelled and stopped together.
 *
 * @param int $expense_id
 * @param int $user_id
 * @return int|false  how many were stopped, false on a database error
 */
function erp_expense_recurrences_stop_for_cancel($expense_id, $user_id = 0)
{
    $stopped = 0;

    foreach (erp_expense_recurrences_stopped_by_cancel($expense_id, true) as $row) {
        $ok = erp_query("UPDATE erp_expense_recurrences SET status = 'stopped', stopped_at = '" . time() . "',
                stopped_by = '" . (int) $user_id . "', updated_at = '" . time() . "',
                last_error = '" . escape(mb_substr(erp_expense_recurring_source_cancelled_reason(), 0, 255)) . "'
            WHERE id = '" . (int) $row['id'] . "' AND status = 'active'");

        if ($ok === false) {
            return false;
        }

        $stopped += (mysqli_affected_rows(db::$con) === 1) ? 1 : 0;
    }

    return $stopped;
}

/**
 * Why an active repeat written as paid cannot move to a till with a method,
 * or ''. The till goes through the gate every expense payment does
 * (erp_expense_till_row_refusal()): missing, taken off, or kept in another
 * currency while foreign currency is on.
 *
 * @param array      $recurrence  erp_expense_recurrences row
 * @param array|null $till        id, currency, is_active
 * @param string     $method
 * @return string
 */
function erp_expense_recurrence_till_refusal($recurrence, $till, $method)
{
    if ((string) ($recurrence['status'] ?? '') !== 'active') {
        return lang('Only an active repeat can change its till.');
    }

    if ((string) ($recurrence['pay_mode'] ?? '') !== 'paid') {
        return lang('Only a repeat written as paid takes money from a till.');
    }

    if (($refusal = erp_expense_till_row_refusal($till, strtoupper((string) ($recurrence['currency'] ?? '')))) !== '') {
        return $refusal;
    }

    if (!in_array((string) $method, erp_cash_payment_methods(), true)) {
        return lang('Choose a payment method.');
    }

    return '';
}

/**
 * Pay the next ones of an active repeat from another till or with another
 * method. Only what is still to come changes: the expenses it wrote keep
 * their till. The last error is cleared, since it is usually the till that
 * was taken off; a date that was given back is written on the next run, and
 * whatever still stands in the way is said again then.
 *
 * @param int    $id
 * @param int    $cash_account_id
 * @param string $method
 * @return array ['success' => bool, 'error' => string]
 */
function erp_expense_recurrence_set_till($id, $cash_account_id, $method)
{
    if (!erp_expense_recurring_ready()) {
        return array('success' => false, 'error' => lang('Repeating expenses come with the software update; run the update to use them.'));
    }

    $recurrence = erp_expense_recurrence($id);

    if ($recurrence === null) {
        return array('success' => false, 'error' => lang('The repeat could not be found.'));
    }

    $till = db_item("SELECT id, currency, is_active FROM erp_cash_accounts WHERE id = '" . (int) $cash_account_id . "' LIMIT 1");

    if (($refusal = erp_expense_recurrence_till_refusal($recurrence, $till, $method)) !== '') {
        return array('success' => false, 'error' => $refusal);
    }

    $ok = db("UPDATE erp_expense_recurrences SET
            cash_account_id = '" . (int) $cash_account_id . "',
            payment_method = '" . escape((string) $method) . "',
            last_error = '',
            updated_at = '" . time() . "'
        WHERE id = '" . (int) $recurrence['id'] . "' AND status = 'active' AND pay_mode = 'paid'");

    if ($ok === false) {
        return array('success' => false, 'error' => lang('The repeat could not be saved.'));
    }

    return array('success' => true, 'error' => '');
}

/**
 * The words that say what a recurrence's expense is, with its month:
 * "Shop rent (October 2026)".
 *
 * @param array  $recurrence
 * @param string $date
 * @return string
 */
function erp_expense_recurring_description($recurrence, $date)
{
    $month = get_month_name_from_number(substr((string) $date, 5, 2)) . ' ' . substr((string) $date, 0, 4);
    $words = trim((string) $recurrence['description']);

    // A description that already names its month (copied from the first one)
    // loses that name rather than carrying two. Only a month's name counts:
    // a phone or subscriber number in brackets belongs to the words.
    $names = array('January', 'February', 'March', 'April', 'May', 'June',
        'July', 'August', 'September', 'October', 'November', 'December');

    for ($number = 1; $number <= 12; $number++) {
        $names[] = get_month_name_from_number(sprintf('%02d', $number));
    }

    $names = array_map(function ($name) {
        return preg_quote((string) $name, '/');
    }, array_unique($names));
    $words = trim((string) preg_replace('/\s*\((?:' . implode('|', $names) . ') \d{4}\)\s*$/u', '', $words));

    // The words are cut to the column, never the month.
    $words = rtrim(mb_substr($words, 0, max(0, 255 - mb_strlen($month) - 3)));

    return (($words !== '') ? $words . ' ' : '') . '(' . $month . ')';
}

/**
 * What a repeat says about the dates a run skipped in the locked period, ''
 * when it skipped none.
 *
 * @param array $dates  Y-m-d
 * @return string
 */
function erp_expense_recurring_skipped_text($dates)
{
    if (empty($dates)) {
        return '';
    }

    $shown = array();

    foreach ($dates as $date) {
        $shown[] = prepare_form_data_for_output($date, 'date', false);
    }

    return mb_substr(lang(array(
        'string' => (count($shown) > 1)
            ? '{var:1} were not written: the books are locked up to {var:2}.'
            : '{var:1} was not written: the books are locked up to {var:2}.',
        'vars' => array(implode(', ', $shown), prepare_form_data_for_output(erp_lock_date(), 'date', false)),
    )), 0, 255);
}

/**
 * Write the expense of one due date of a repeat, or skip the date when it
 * falls in a locked period. The repeat's row is locked and read again, its
 * date moved on and the expense written in one transaction: a run beside
 * this one waits and then finds the date gone, a repeat changed or stopped
 * meanwhile is written as it is now, and a run that ends half way leaves the
 * date to the next one.
 *
 * @param int    $id
 * @param string $date     Y-m-d the repeat is due
 * @param array  $skipped  Dates this run has skipped before it, Y-m-d: kept
 *                         on the repeat beside the expense written after
 * @return array ['state' => 'written' | 'skipped' | 'failed' | 'gone',
 *               'next_date' => string, 'ended' => bool, 'error' => string,
 *               'tell' => string[] (what the bell says of the date, kinds of erp_alert_expense_repeat())]
 */
function erp_expense_recurring_write($id, $date, $skipped = array())
{
    $answer = function ($state, $next_date = '', $ended = false, $error = '', $tell = array()) {
        return array('state' => $state, 'next_date' => $next_date, 'ended' => $ended, 'error' => $error, 'tell' => $tell);
    };

    if (!erp_tx_begin()) {
        return $answer('failed', '', false, erp_tx_error());
    }

    $recurrence = db_item("SELECT * FROM erp_expense_recurrences
        WHERE id = '" . (int) $id . "' AND next_date = '" . escape($date) . "' AND status = 'active'
        LIMIT 1 FOR UPDATE");

    if (!is_array($recurrence)) {
        erp_tx_rollback();
        return $answer('gone');
    }

    $following = erp_expense_recurring_step($date, (int) $recurrence['every_months'], (int) $recurrence['day_of_month']);
    $ended = ((string) $recurrence['end_date'] !== '0000-00-00') && ($following > (string) $recurrence['end_date']);
    $moved = "next_date = '" . escape($following) . "', updated_at = '" . time() . "'"
        . ($ended ? ", status = 'stopped', stopped_at = '" . time() . "'" : '');

    // The date stays where it is, so the next run tries again once whatever
    // stood in the way (a till, a rate) is put right.
    $fail = function ($error) use ($answer, $id, $date) {
        erp_tx_rollback();
        db("UPDATE erp_expense_recurrences SET last_error = '" . escape(mb_substr($error, 0, 255)) . "', updated_at = '" . time() . "'
            WHERE id = '" . (int) $id . "' AND next_date = '" . escape($date) . "' AND status = 'active'");

        return $answer('failed', '', false, $error, array('failed'));
    };

    if (erp_lock_refusal($date) !== '') {
        $skipped[] = $date;
        db("UPDATE erp_expense_recurrences SET " . $moved . ", last_error = '" . escape(erp_expense_recurring_skipped_text($skipped)) . "'
            WHERE id = '" . (int) $id . "'");

        return erp_tx_commit() ? $answer('skipped', $following, $ended, '', $ended ? array('skipped', 'ended') : array('skipped')) : $fail(lang('The repeat could not be saved.'));
    }

    // The save would refuse both in the words of its form, which has a box
    // for them; the repeat has none.
    $category = db_item("SELECT name, is_active FROM erp_expense_categories WHERE id = '" . (int) $recurrence['category_id'] . "' LIMIT 1");

    if (is_array($category) && ((int) $category['is_active'] !== 1)) {
        return $fail(lang(array(
            'string' => 'The category {var:1} is switched off, so the expense was not written. Switch it on again, or change the category of the expense.',
            'vars' => (string) $category['name'],
        )));
    }

    $pay = ((string) $recurrence['pay_mode'] === 'paid');
    $base = erp_base_currency();
    $currency = strtoupper((string) $recurrence['currency']);
    $rate = 1.0;
    $rate_date = $date;
    $rate_source = 'base';

    // A foreign-currency expense takes the rate recorded for its day; with
    // none recorded it cannot be written yet.
    if ($currency !== $base) {
        $recorded = erp_fx_rate_for($currency, $date);

        if (!is_array($recorded)) {
            return $fail(lang(array(
                'string' => 'No exchange rate is recorded for {var:1} on {var:2}. Run Update Exchange Rates; the expense is written on the next run.',
                'vars' => array($currency, prepare_form_data_for_output($date, 'date', false)),
            )));
        }

        $rate = (float) $recorded['rate'];
        $rate_date = (string) $recorded['rate_date'];
        $rate_source = (string) $recorded['source'];
    }

    $saved = erp_expense_save(array(
        'expense_date' => $date,
        'category_id' => (int) $recurrence['category_id'],
        'supplier' => (string) $recurrence['supplier'],
        'supplier_tax_number' => (string) $recurrence['supplier_tax_number'],
        'document_no' => '',
        'description' => erp_expense_recurring_description($recurrence, $date),
        'currency' => $currency,
        'exchange_rate' => $rate,
        'exchange_rate_date' => $rate_date,
        'exchange_rate_source' => $rate_source,
        'amount' => (int) $recurrence['amount'],
        'includes_tax' => ((int) $recurrence['includes_tax'] === 1),
        'tax_rate' => (float) $recurrence['tax_rate'],
        'tax_amount' => null,
        'tax_deductible' => ((int) $recurrence['tax_deductible'] === 1),
        'on_behalf' => erp_on_behalf_recurrence($recurrence),
        'due_date' => (!$pay && ((int) $recurrence['due_days'] > 0)) ? date('Y-m-d', strtotime($date . ' +' . (int) $recurrence['due_days'] . ' day')) : '',
        'pay' => $pay,
        'cash_account_id' => (int) $recurrence['cash_account_id'],
        'payment_method' => (string) $recurrence['payment_method'],
        'paid_date' => $date,
    ), (int) $recurrence['created_by']);

    if (!$saved['success']) {
        return $fail((string) $saved['error']);
    }

    db("UPDATE erp_expenses SET recurrence_id = '" . (int) $id . "' WHERE id = '" . (int) $saved['id'] . "'");
    db("UPDATE erp_expense_recurrences SET " . $moved . ", occurrences = occurrences + 1, last_expense_id = '" . (int) $saved['id'] . "',
            last_error = '" . escape(erp_expense_recurring_skipped_text($skipped)) . "'
        WHERE id = '" . (int) $id . "'");

    return erp_tx_commit() ? $answer('written', $following, $ended, '', $ended ? array('ended') : array()) : $fail(lang('The expense was not saved.'));
}

/**
 * Write every expense that has come due. Safe to call often: one indexed read
 * when nothing is due, and each date is written under the lock of its repeat
 * (erp_expense_recurring_write()), so two runs cannot write the same one.
 *
 * @param string|null $today  Y-m-d, today when null
 * @param int         $limit  Recurrences looked at in one run
 * @return array ['written' => int, 'skipped' => int, 'errors' => string[]]
 */
function erp_expense_recurring_run($today = null, $limit = 50)
{
    $result = array('written' => 0, 'skipped' => 0, 'errors' => array());

    if (!erp_expense_recurring_ready()) {
        return $result;
    }

    $today = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $today) ? (string) $today : date('Y-m-d');

    foreach ((array) db_items("SELECT id, next_date FROM erp_expense_recurrences
        WHERE status = 'active' AND next_date > '0000-00-00' AND next_date <= '" . escape($today) . "'
        ORDER BY next_date ASC, id ASC
        LIMIT " . max(1, (int) $limit)) as $recurrence) {

        $date = (string) $recurrence['next_date'];
        $skipped = array();

        for ($round = 0; ($round < 12) && ($date <= $today); $round++) {
            $made = erp_expense_recurring_write((int) $recurrence['id'], $date, $skipped);

            if ($made['state'] === 'written') {
                $result['written']++;
            } elseif ($made['state'] === 'skipped') {
                $result['skipped']++;
                $skipped[] = $date;
            } elseif ($made['state'] === 'failed') {
                $result['errors'][] = '#' . (int) $recurrence['id'] . ' ' . $date . ': ' . $made['error'];
            }

            // Said outside the transaction, once the date's fate is settled.
            foreach ($made['tell'] as $kind) {
                erp_alert_expense_repeat((int) $recurrence['id'], $kind, $date);
            }

            if ($made['ended'] || ($made['next_date'] === '')) {
                break;
            }

            $date = $made['next_date'];
        }
    }

    return $result;
}
