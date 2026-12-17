<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * ERP - repeating invoices.
 *
 * A maintenance contract, a rent the store collects, a monthly service: the
 * same sales invoice every month, every three months or every year. A
 * recurrence is started from an issued invoice typed in the ERP and keeps
 * what the next one is made of - the account, the currency, the lines at
 * their prices, the note - and when it is due (next_date). Each one that has
 * come due is written through the invoice module's own doors: as a draft for
 * the operator to check and issue (the default), or issued straight away
 * with the next number (erp_invoice_create_manual()), in which case the
 * store's e-document and e-mail settings take it from there.
 *
 * Only an invoice typed in the ERP can repeat: an order's invoice carries its
 * shipping and fees in the header rather than on lines, and a copy of its
 * lines would bill less than the order did.
 *
 * The run is the daily job (erp_invoice_recurring_job.php) and a visit to
 * the invoice list, the way repeating expenses run. A date inside a locked
 * period is skipped and said so; any other failure gives the date back so
 * the next run tries again.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_ERP_ENTRY')) {
    exit;
}

/**
 * Whether the 4.93 table is there.
 *
 * @return bool
 */
function erp_invoice_recurring_ready()
{
    static $ready = null;

    if ($ready === null) {
        $ready = function_exists('waf_table_has_column') && waf_table_has_column('erp_invoice_recurrences', 'next_date');
    }

    return $ready;
}

/**
 * @return array  mode => label
 */
function erp_invoice_recurring_modes()
{
    return array(
        'draft' => lang('As a draft to check and issue'),
        'issue' => lang('Issued straight away'),
    );
}

/**
 * Why an invoice cannot be made to repeat, or '' when it can.
 *
 * @param array $invoice  erp_invoices row
 * @return string
 */
function erp_invoice_recurring_refusal($invoice)
{
    if ((string) $invoice['direction'] !== 'sales' || (string) $invoice['doc_type'] !== 'invoice') {
        return lang('Only a sales invoice can repeat.');
    }

    if (in_array((string) $invoice['status'], array('draft', 'cancelled'), true)) {
        return lang('Only an issued invoice can repeat.');
    }

    if ((int) $invoice['order_id'] > 0) {
        return lang('An order\'s invoice does not repeat: its shipping and fees are not on its lines. Type the invoice in the ERP to repeat it.');
    }

    return '';
}

/**
 * The day of the month a recurrence keeps. It is the first date's day, unless
 * the first date is the last day of a month shorter than the invoice's day:
 * an invoice of the 31st, first repeated on 28 February, goes on to 31 March
 * and 30 April rather than staying on the 28th. A first date moved to another
 * day keeps that day.
 *
 * @param string $issue_date  Y-m-d, the invoice repeated
 * @param string $first_date  Y-m-d, the first repeat
 * @return int  1-31
 */
function erp_invoice_recurring_day($issue_date, $first_date)
{
    $day = (int) substr((string) $first_date, 8, 2);
    $source_day = (int) substr((string) $issue_date, 8, 2);
    $month_end = (int) date('t', mktime(0, 0, 0, (int) substr((string) $first_date, 5, 2), 1, (int) substr((string) $first_date, 0, 4)));

    if (($day === $month_end) && ($source_day > $day)) {
        $day = $source_day;
    }

    return min(31, max(1, $day));
}

/**
 * Whether the state of the invoice a recurrence repeats stops it: a
 * cancelled invoice cannot be started repeating, and one cancelled while it
 * repeated must not go on being copied. A source no longer there (null)
 * leaves the recurrence running on its own copy of the lines.
 *
 * @param string|null $status  erp_invoices.status of the source, null when gone
 * @return bool
 */
function erp_invoice_recurring_source_stops($status)
{
    return ($status !== null) && ((string) $status === 'cancelled');
}

/**
 * The recurrence started from an invoice that is still running, or null.
 *
 * @param int $invoice_id
 * @return array|null
 */
function erp_invoice_recurrence_of($invoice_id)
{
    if (!erp_invoice_recurring_ready()) {
        return null;
    }

    $row = db_item("SELECT * FROM erp_invoice_recurrences
        WHERE source_invoice_id = '" . (int) $invoice_id . "' AND status = 'active'
        ORDER BY id DESC LIMIT 1");

    return is_array($row) ? $row : null;
}

/**
 * One recurrence, or null.
 *
 * @param int $id
 * @return array|null
 */
function erp_invoice_recurrence($id)
{
    if (!erp_invoice_recurring_ready()) {
        return null;
    }

    $row = db_item("SELECT * FROM erp_invoice_recurrences WHERE id = '" . (int) $id . "' LIMIT 1");

    return is_array($row) ? $row : null;
}

/**
 * The recurrences for the list, with their account and invoices.
 *
 * @param bool $active_only
 * @return array
 */
function erp_invoice_recurrences($active_only = true)
{
    if (!erp_invoice_recurring_ready()) {
        return array();
    }

    return (array) db_items("SELECT r.*, a.title AS account_title,
            s.full_number AS source_number, s.status AS source_status, l.id AS last_id, l.full_number AS last_number, l.status AS last_status
        FROM erp_invoice_recurrences r
        LEFT JOIN erp_accounts a ON a.id = r.account_id
        LEFT JOIN erp_invoices s ON s.id = r.source_invoice_id
        LEFT JOIN erp_invoices l ON l.id = r.last_invoice_id
        " . ($active_only ? "WHERE r.status = 'active'" : "") . "
        ORDER BY (r.status = 'active') DESC, r.next_date ASC, r.id DESC
        LIMIT 500");
}

/**
 * The first date proposed for a new recurrence: one period after the invoice,
 * but never earlier than tomorrow. A first date in the past would make the
 * next visit to the invoices list write every missed date at once, back-dated
 * and, in the "issue" mode, numbered.
 *
 * Started again after a stop, it goes on from the date the stopped repeat
 * was due next, on its day, moved on to today or later: the dates before it
 * were written or passed while it was stopped, and one period after the
 * invoice (or tomorrow) billed a period the stopped repeat had written.
 *
 * @param string $issue_date    Y-m-d
 * @param string $today         Y-m-d
 * @param string $resume_date   Y-m-d a stopped repeat was due next, or ''
 * @param int    $every_months  The stopped repeat's period
 * @param int    $day           The stopped repeat's day of the month
 * @return string  Y-m-d
 */
function erp_invoice_recurring_first_default($issue_date, $today, $resume_date = '', $every_months = 1, $day = 0)
{
    if (preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $resume_date) && ((string) $resume_date !== '0000-00-00')) {
        $day = ((int) $day > 0) ? (int) $day : (int) substr((string) $resume_date, 8, 2);

        return erp_expense_recurring_first_date((string) $issue_date, max(1, (int) $every_months), $day, (string) $resume_date, (string) $today);
    }

    $step = erp_expense_recurring_step((string) $issue_date, 1, (int) substr((string) $issue_date, 8, 2));
    $tomorrow = date('Y-m-d', strtotime((string) $today . ' +1 day'));

    return ($step > $tomorrow) ? $step : $tomorrow;
}

/**
 * Whether a new recurrence's first date lies before today. Only a new
 * recurrence is held to it: a running one keeps catching up dates its job
 * missed.
 *
 * @param string $first_date  Y-m-d
 * @param string $today       Y-m-d
 * @return bool
 */
function erp_invoice_recurring_first_in_past($first_date, $today)
{
    return ((string) $first_date < (string) $today);
}

/**
 * Whether a first date lies before the date a stopped repeat of the same
 * invoice was due next: that repeat wrote the invoices up to it, and a
 * first date before it billed one of those periods a second time. Pure.
 *
 * @param string $first_date   Y-m-d
 * @param string $resume_date  Y-m-d, or '' when the invoice never repeated
 * @return bool
 */
function erp_invoice_recurring_first_before_resume($first_date, $resume_date)
{
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $resume_date) || ((string) $resume_date === '0000-00-00')) {
        return false;
    }

    return ((string) $first_date < (string) $resume_date);
}

/**
 * The stopped repeat of an invoice that was due latest, or null: a new
 * repeat of the invoice goes on from its next date.
 *
 * @param int $invoice_id
 * @return array|null
 */
function erp_invoice_recurrence_stopped_of($invoice_id)
{
    if (!erp_invoice_recurring_ready()) {
        return null;
    }

    $row = db_item("SELECT * FROM erp_invoice_recurrences
        WHERE source_invoice_id = '" . (int) $invoice_id . "' AND status = 'stopped' AND next_date > '0000-00-00'
        ORDER BY next_date DESC, id DESC LIMIT 1");

    return is_array($row) ? $row : null;
}

/**
 * Why a new repeat of an invoice cannot start on a date, or ''. The form,
 * the API and its dry run ask the same.
 *
 * @param array  $invoice     erp_invoices row: id, issue_date
 * @param string $first_date  Y-m-d
 * @return string
 */
function erp_invoice_recurring_first_refusal($invoice, $first_date)
{
    if ((string) $first_date <= (string) $invoice['issue_date']) {
        return lang('The next invoice has to be dated after this one.');
    }

    if (erp_invoice_recurring_first_in_past($first_date, date('Y-m-d'))) {
        return lang('The first date of a new recurrence cannot be in the past.');
    }

    $stopped = erp_invoice_recurrence_stopped_of((int) $invoice['id']);

    if (is_array($stopped) && erp_invoice_recurring_first_before_resume($first_date, (string) $stopped['next_date'])) {
        return lang(array(
            'string' => 'The stopped repeat of this invoice wrote the invoices before {var:1}; the next one can be on that day or later.',
            'vars' => prepare_form_data_for_output((string) $stopped['next_date'], 'date', false),
        ));
    }

    return '';
}

/**
 * Start repeating an invoice.
 *
 * @param int   $invoice_id
 * @param array $options  every_months (1, 3, 6, 12), first_date (Y-m-d), end_date (Y-m-d or ''), mode (draft | issue)
 * @param int   $user_id
 * @return array ['success' => bool, 'id' => int, 'error' => string, 'field' => string]
 */
function erp_invoice_recurrence_create($invoice_id, $options, $user_id)
{
    $fail = function ($message, $field = '_error') {
        return array('success' => false, 'id' => 0, 'error' => $message, 'field' => $field);
    };

    if (!erp_invoice_recurring_ready()) {
        return $fail(lang('Repeating invoices come with the software update; run the update to use them.'));
    }

    if (!erp_start_lock('invoice_recurrence', (int) $invoice_id)) {
        return $fail(lang('This invoice already repeats. Stop it first to start it again differently.'));
    }

    $made = erp_invoice_recurrence_create_locked((int) $invoice_id, $options, $user_id, $fail);
    erp_start_unlock('invoice_recurrence', (int) $invoice_id);

    return $made;
}

/**
 * erp_invoice_recurrence_create() under its lock (erp_start_lock()), so
 * a form sent twice cannot start two active repeats of one invoice.
 *
 * @param int      $invoice_id
 * @param array    $options
 * @param int      $user_id
 * @param callable $fail
 * @return array
 */
function erp_invoice_recurrence_create_locked($invoice_id, $options, $user_id, $fail)
{
    $invoice = db_item("SELECT * FROM erp_invoices WHERE id = '" . (int) $invoice_id . "' LIMIT 1");

    if (!is_array($invoice)) {
        return $fail(lang('The invoice could not be found.'));
    }

    if (($refusal = erp_invoice_recurring_refusal($invoice)) !== '') {
        return $fail($refusal);
    }

    if (erp_invoice_recurrence_of((int) $invoice['id']) !== null) {
        return $fail(lang('This invoice already repeats. Stop it first to start it again differently.'));
    }

    $months = (int) ($options['every_months'] ?? 1);
    if (!array_key_exists($months, erp_expense_recurring_periods())) {
        return $fail(lang('Choose how often it repeats.'), 'recur_every');
    }

    $first = (string) ($options['first_date'] ?? '');
    if (!erp_recurring_date_ok($first)) {
        return $fail(lang('Please enter a valid date.'), 'recur_first');
    }

    if (($refusal = erp_invoice_recurring_first_refusal($invoice, $first)) !== '') {
        return $fail($refusal, 'recur_first');
    }

    $end = (string) ($options['end_date'] ?? '');
    if (($end !== '') && (!erp_recurring_date_ok($end) || ($end < $first))) {
        return $fail(lang('The end date must come after the first date.'), 'recur_end');
    }

    $mode = ((string) ($options['mode'] ?? 'draft') === 'issue') ? 'issue' : 'draft';

    $lines = array();
    foreach ((array) db_items("SELECT * FROM erp_invoice_items WHERE invoice_id = '" . (int) $invoice['id'] . "' ORDER BY line_no ASC, id ASC") as $row) {
        $lines[] = array(
            'product_id' => (int) $row['product_id'],
            'description' => (string) $row['description'],
            'quantity' => (float) $row['quantity'],
            'unit_code' => (string) $row['unit_code'],
            'unit_price' => (int) $row['unit_price'],
            'offer_id' => (int) ($row['offer_id'] ?? 0),
            'offer_discount_rate' => (float) ($row['offer_discount_rate'] ?? 0),
            'discount_rate' => (float) $row['discount_rate'],
            'tax_rate' => (float) $row['tax_rate'],
            'tax2_rate' => (float) ($row['tax2_rate'] ?? 0),
            'withholding_code' => (string) $row['withholding_code'],
            'withholding_rate' => (float) $row['withholding_rate'],
        );
    }

    if (empty($lines)) {
        return $fail(lang('The invoice has no lines to repeat.'));
    }

    $data = array(
        'direction' => 'sales',
        'account_id' => (int) $invoice['account_id'],
        'currency' => (string) $invoice['currency'],
        'series' => (string) $invoice['series'],
        'notes' => (string) $invoice['notes'],
        'lines' => $lines,
    );

    $ok = db("INSERT INTO erp_invoice_recurrences SET
            source_invoice_id = '" . (int) $invoice['id'] . "',
            account_id = '" . (int) $invoice['account_id'] . "',
            every_months = '" . $months . "',
            day_of_month = '" . erp_invoice_recurring_day((string) $invoice['issue_date'], $first) . "',
            next_date = '" . escape($first) . "',
            end_date = '" . escape(($end !== '') ? $end : '0000-00-00') . "',
            mode = '" . $mode . "',
            form_data = '" . escape(json_encode($data, JSON_UNESCAPED_UNICODE)) . "',
            grand_total = '" . (int) $invoice['grand_total'] . "',
            currency = '" . escape((string) $invoice['currency']) . "',
            status = 'active',
            created_by = '" . (int) $user_id . "',
            created_at = UNIX_TIMESTAMP(),
            updated_at = UNIX_TIMESTAMP()");

    if ($ok === false) {
        return $fail(erp_db_error());
    }

    return array('success' => true, 'id' => (int) mysqli_insert_id(db::$con), 'error' => '', 'field' => '');
}

/**
 * Stop a recurrence. The invoices it wrote stay.
 *
 * A screen names the invoice the recurrence must repeat: without it a
 * recurrence id posted from another invoice's screen stopped that other
 * invoice's recurrence and logged it under this one.
 *
 * @param int $id
 * @param int $user_id
 * @param int $source_invoice_id  0 to stop whatever invoice it repeats
 * @return bool
 */
function erp_invoice_recurrence_stop($id, $user_id, $source_invoice_id = 0)
{
    db("UPDATE erp_invoice_recurrences SET status = 'stopped', stopped_at = UNIX_TIMESTAMP(), stopped_by = '" . (int) $user_id . "', updated_at = UNIX_TIMESTAMP()
        WHERE id = '" . (int) $id . "' AND status = 'active'"
        . (((int) $source_invoice_id > 0) ? " AND source_invoice_id = '" . (int) $source_invoice_id . "'" : ''));

    return (mysqli_affected_rows(db::$con) === 1);
}

/**
 * The sentence a recurrence is described by: how often, the next date, how.
 *
 * @param array $recurrence
 * @return string
 */
function erp_invoice_recurrence_text($recurrence)
{
    $periods = erp_expense_recurring_periods();
    $modes = erp_invoice_recurring_modes();

    return lang(array('string' => '{var:1}; next on {var:2}, {var:3}.', 'vars' => array(
        $periods[(int) $recurrence['every_months']] ?? '',
        prepare_form_data_for_output((string) $recurrence['next_date'], 'date', false),
        mb_strtolower($modes[(string) $recurrence['mode']] ?? ''),
    )));
}

/**
 * Write every invoice that has come due.
 *
 * @param string|null $today  Y-m-d, today when null
 * @param int         $limit  Recurrences in one run
 * @return array ['written' => int, 'skipped' => int, 'errors' => string[]]
 */
function erp_invoice_recurring_run($today = null, $limit = 50)
{
    $result = array('written' => 0, 'skipped' => 0, 'errors' => array());

    if (!erp_invoice_recurring_ready()) {
        return $result;
    }

    $today = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $today) ? (string) $today : date('Y-m-d');

    foreach ((array) db_items("SELECT r.*, s.status AS source_status FROM erp_invoice_recurrences r
        LEFT JOIN erp_invoices s ON s.id = r.source_invoice_id
        WHERE r.status = 'active' AND r.next_date > '0000-00-00' AND r.next_date <= '" . escape($today) . "'
        ORDER BY r.next_date ASC, r.id ASC
        LIMIT " . max(1, (int) $limit)) as $recurrence) {

        // The invoice it repeats was cancelled since: stopped, and said so
        // on the invoice and the repeats screen, instead of copying it on.
        if (erp_invoice_recurring_source_stops($recurrence['source_status'] ?? null)) {
            db("UPDATE erp_invoice_recurrences SET status = 'stopped', stopped_at = UNIX_TIMESTAMP(), updated_at = UNIX_TIMESTAMP(),
                    last_error = '" . escape(mb_substr(lang('Stopped: the invoice it repeats was cancelled.'), 0, 255)) . "'
                WHERE id = '" . (int) $recurrence['id'] . "' AND status = 'active'");
            $result['skipped']++;
            continue;
        }

        for ($round = 0; ($round < 12) && ((string) $recurrence['next_date'] <= $today); $round++) {
            $date = (string) $recurrence['next_date'];
            $following = erp_expense_recurring_step($date, (int) $recurrence['every_months'], (int) $recurrence['day_of_month']);
            $ended = ((string) $recurrence['end_date'] !== '0000-00-00') && ($following > (string) $recurrence['end_date']);

            // Claim this date: only the run that moves it on writes it.
            db("UPDATE erp_invoice_recurrences SET next_date = '" . escape($following) . "', updated_at = UNIX_TIMESTAMP()"
                . ($ended ? ", status = 'stopped', stopped_at = UNIX_TIMESTAMP()" : '') . "
                WHERE id = '" . (int) $recurrence['id'] . "' AND next_date = '" . escape($date) . "' AND status = 'active'");

            if (mysqli_affected_rows(db::$con) !== 1) {
                break;
            }

            $recurrence['next_date'] = $following;

            if (($refusal = erp_lock_refusal($date)) !== '') {
                $result['skipped']++;
                db("UPDATE erp_invoice_recurrences SET last_error = '" . escape(mb_substr(lang(array(
                    'string' => '{var:1} was not written: the books are locked up to {var:2}.',
                    'vars' => array(prepare_form_data_for_output($date, 'date', false), prepare_form_data_for_output(erp_lock_date(), 'date', false)),
                )), 0, 255)) . "' WHERE id = '" . (int) $recurrence['id'] . "'");
            } else {
                $saved = erp_invoice_recurring_write($recurrence, $date);

                if ($saved['success']) {
                    $result['written']++;
                    db("UPDATE erp_invoice_recurrences SET occurrences = occurrences + 1, last_invoice_id = '" . (int) $saved['invoice_id'] . "', last_error = ''
                        WHERE id = '" . (int) $recurrence['id'] . "'");
                } else {
                    // Given back its date, so the next run tries again once
                    // whatever stood in the way (an account, a rate) is put right.
                    $result['errors'][] = '#' . (int) $recurrence['id'] . ' ' . $date . ': ' . $saved['error'];
                    // Only while the date is still the one this run moved
                    // it to: a run beside it that has written that later
                    // date since would otherwise be wound back under it and
                    // the later invoice written twice.
                    db("UPDATE erp_invoice_recurrences SET next_date = '" . escape($date) . "', last_error = '" . escape(mb_substr((string) $saved['error'], 0, 255)) . "'"
                        . ($ended ? ", status = 'active', stopped_at = 0" : '') . "
                        WHERE id = '" . (int) $recurrence['id'] . "' AND next_date = '" . escape($following) . "'");

                    if (mysqli_affected_rows(db::$con) !== 1) {
                        db("UPDATE erp_invoice_recurrences SET last_error = '" . escape(mb_substr((string) $saved['error'], 0, 255)) . "' WHERE id = '" . (int) $recurrence['id'] . "'");
                    }
                    break;
                }
            }

            if ($ended) {
                break;
            }
        }
    }

    return $result;
}

/**
 * Write one invoice of a recurrence, dated $date.
 *
 * @param array  $recurrence
 * @param string $date  Y-m-d
 * @return array ['success' => bool, 'invoice_id' => int, 'error' => string]
 */
function erp_invoice_recurring_write($recurrence, $date)
{
    $data = json_decode((string) $recurrence['form_data'], true);

    if (!is_array($data)) {
        return array('success' => false, 'invoice_id' => 0, 'error' => lang('The recurrence\'s lines could not be read.'));
    }

    $base = erp_base_currency();
    $currency = strtoupper((string) ($data['currency'] ?? $base));

    $data['issue_date'] = $date;
    $data['due_date'] = '';
    $data['created_by'] = (int) $recurrence['created_by'];
    $data['exchange_rate'] = 1.0;
    $data['exchange_rate_date'] = $date;
    $data['exchange_rate_source'] = 'base';

    // A foreign-currency invoice takes the rate recorded for its day; a
    // draft may wait for one, an issued invoice may not.
    if ($currency !== $base) {
        $recorded = erp_fx_rate_for($currency, $date);
        $data['exchange_rate'] = is_array($recorded) ? (float) $recorded['rate'] : 0.0;
        $data['exchange_rate_date'] = is_array($recorded) ? (string) $recorded['rate_date'] : $date;
        $data['exchange_rate_source'] = is_array($recorded) ? (string) $recorded['source'] : '';
    }

    if ((string) $recurrence['mode'] === 'issue') {
        $made = erp_invoice_create_manual($data);

        if (!empty($made['success']) && function_exists('log_activity')) {
            log_activity(lang(array('string' => 'erp invoice ({var:1}) was created', 'vars' => $made['full_number'])), 'SYSTEM');
        }

        return array('success' => !empty($made['success']), 'invoice_id' => (int) ($made['invoice_id'] ?? 0), 'error' => (string) ($made['error'] ?? ''));
    }

    $saved = erp_invoice_draft_save($data, 0);

    if (!empty($saved['success']) && function_exists('log_activity')) {
        log_activity(lang(array('string' => 'erp invoice draft ({var:1}) was saved', 'vars' => (int) $saved['invoice_id'])), 'SYSTEM');
    }

    return array('success' => !empty($saved['success']), 'invoice_id' => (int) ($saved['invoice_id'] ?? 0), 'error' => (string) ($saved['error'] ?? ''));
}
