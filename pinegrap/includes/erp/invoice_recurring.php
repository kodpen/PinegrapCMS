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
 * their prices, the note - and when it is due (next_date). A line started at
 * its product's tax rate takes the rate the product has on the day
 * (erp_invoice_recurring_line_today()). Each one that has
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
 * period is skipped and said so; any other failure leaves the date where it
 * is, so the next run tries again. The date moves on in the transaction that
 * writes its invoice (erp_invoice_recurring_write()).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_ERP_ENTRY')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/erp/on_behalf.php');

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

    if (!erp_invoice_is_typed($invoice)) {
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
 * The days to pay a repeat keeps from its invoice: null when the invoice
 * fell due by the account's term, so its repeats follow that term as it
 * stands on their day. Pure.
 *
 * @param string $issue_date  Y-m-d
 * @param string $due_date    Y-m-d
 * @param string $term_due    Y-m-d, erp_account_due_date() of the invoice
 * @return int|null
 */
function erp_invoice_recurring_due_days($issue_date, $due_date, $term_due)
{
    if (!erp_recurring_date_ok((string) $issue_date) || !erp_recurring_date_ok((string) $due_date)
        || ((string) $due_date < (string) $issue_date) || ((string) $due_date === (string) $term_due)) {
        return null;
    }

    return (int) date_create((string) $issue_date)->diff(date_create((string) $due_date))->days;
}

/**
 * The day a repeat's invoice of a date falls due: its own days to pay
 * (erp_invoice_recurring_due_days()), or the account's term.
 *
 * @param array|null $data        The repeat's form_data
 * @param int        $account_id
 * @param string     $date        Y-m-d
 * @return string  Y-m-d
 */
function erp_invoice_recurring_due_date($data, $account_id, $date)
{
    if (!isset($data['due_days'])) {
        return erp_account_due_date((int) $account_id, (string) $date);
    }

    return date('Y-m-d', strtotime((string) $date . ' +' . max(0, (int) $data['due_days']) . ' days'));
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
 * The tax rates a line may follow its product in. A mark of its own for
 * each: '<rate>_follows' on the line kept in form_data.
 *
 * @return string[]
 */
function erp_invoice_recurring_rate_fields()
{
    return array('tax_rate', 'tax2_rate');
}

/**
 * Whether two tax rates are the same at the places a line stores.
 *
 * @param mixed $one
 * @param mixed $other
 * @return bool
 */
function erp_invoice_recurring_same_rate($one, $other)
{
    return number_format((float) $one, 3, '.', '') === number_format((float) $other, 3, '.', '');
}

/**
 * A line of a repeat being started, marked in each tax rate that is its
 * product's: it follows the product from then on. A line without a product,
 * or at a rate typed by hand, is not marked. Pure.
 *
 * @param array      $line
 * @param array|null $rates  The product's rates of the day by field
 *                           (tax_rate, tax2_rate); null when it is gone, a
 *                           field left out when the product has no such rate
 * @return array
 */
function erp_invoice_recurring_mark_line($line, $rates)
{
    foreach (erp_invoice_recurring_rate_fields() as $field) {
        if (((int) ($line['product_id'] ?? 0) > 0) && isset($rates[$field]) && erp_invoice_recurring_same_rate($line[$field] ?? 0, $rates[$field])) {
            $line[$field . '_follows'] = true;
        }
    }

    return $line;
}

/**
 * A repeat's line as today's invoice takes it: a marked tax rate is the
 * product's of the day, or the stored one when that cannot be read; the
 * rest is copied. The marks are left out. Pure.
 *
 * @param array      $line
 * @param array|null $rates  See erp_invoice_recurring_mark_line()
 * @return array ['line' => array, 'unread' => bool]  unread: a marked rate had to stay the stored one
 */
function erp_invoice_recurring_line_today($line, $rates)
{
    $unread = false;

    foreach (erp_invoice_recurring_rate_fields() as $field) {
        if (!empty($line[$field . '_follows'])) {
            if (isset($rates[$field])) {
                $line[$field] = (float) $rates[$field];
            } else {
                $unread = true;
            }
        }

        unset($line[$field . '_follows']);
    }

    return array('line' => $line, 'unread' => $unread);
}

/**
 * Whether a line keeps a tax rate that is not its product's today. Pure.
 *
 * @param array      $line
 * @param array|null $rates  See erp_invoice_recurring_mark_line()
 * @return bool
 */
function erp_invoice_recurring_rate_differs($line, $rates)
{
    foreach (erp_invoice_recurring_rate_fields() as $field) {
        if (((int) ($line['product_id'] ?? 0) > 0) && empty($line[$field . '_follows']) && isset($rates[$field])
            && !erp_invoice_recurring_same_rate($line[$field] ?? 0, $rates[$field])) {
            return true;
        }
    }

    return false;
}

/**
 * The rates of a line's product, as the invoice form fills them in when it
 * is picked (erp_product_line_rate()); a product keeps no second tax rate.
 * A line paid on the customer's behalf carries no tax and follows no rate. A
 * product marked so has lost its own rate, and the zone's is not its rate: a
 * line that is not marked keeps the one it was agreed with.
 *
 * @param array $line
 * @param int   $account_id
 * @param array $products    erp_product_rate_rows()
 * @return array|null
 */
function erp_invoice_recurring_product_rates($line, $account_id, $products)
{
    if (erp_on_behalf_marked($line)) {
        return null;
    }

    $product = $products[(int) ($line['product_id'] ?? 0)] ?? null;

    if (!is_array($product) || erp_on_behalf_marked($product)) {
        return null;
    }

    return array('tax_rate' => erp_product_line_rate($product, (int) $account_id)['rate']);
}

/**
 * The product ids on a repeat's lines.
 *
 * @param array $lines
 * @return int[]
 */
function erp_invoice_recurring_product_ids($lines)
{
    return array_values(array_unique(array_filter(array_map('intval', array_column((array) $lines, 'product_id')))));
}

/**
 * What a repeat says about the lines written at their stored rate because
 * their product could not be read, '' when there are none.
 *
 * @param string[] $names  The lines' descriptions
 * @return string
 */
function erp_invoice_recurring_unread_text($names)
{
    if (empty($names)) {
        return '';
    }

    return lang(array(
        'string' => '{var:1}: no tax rate could be read from the product, so the stored rate was used.',
        'vars' => erp_invoice_recurring_short(implode(', ', $names)),
    ));
}

/**
 * What a repeat says about an invoice a run issued with lines at 0 nobody
 * was asked about, '' when it has none.
 *
 * @param array  $lines     erp_invoice_items rows: line_total, unit_price, description, product_id
 * @param string $currency
 * @return string
 */
function erp_invoice_recurring_zero_text($lines, $currency)
{
    $zero_lines = erp_zero_price_lines($lines);

    if (empty($zero_lines)) {
        return '';
    }

    return lang(array(
        'string' => 'Issued with lines at {var:1}: {var:2}.',
        'vars' => array(erp_money_out_currency(0, $currency), erp_invoice_recurring_short(erp_zero_price_names($zero_lines))),
    ));
}

/**
 * Names short enough to leave the sentence round them whole in last_error.
 *
 * @param string $text
 * @return string
 */
function erp_invoice_recurring_short($text)
{
    return (mb_strlen($text) > 100) ? (mb_substr($text, 0, 99) . '…') : $text;
}

/**
 * Running repeats with what their next invoice comes to today: next_total,
 * at today's rate for the lines that follow their product, and rate_differs,
 * whether a line keeps a rate that is not its product's. A stopped repeat,
 * and one no rate of which has moved, keeps the source invoice's total.
 *
 * @param array $rows  erp_invoice_recurrences rows: status, account_id, form_data, grand_total
 * @return array
 */
function erp_invoice_recurrences_today($rows)
{
    $lines = array();
    $steps = array();
    $ids = array();

    foreach ($rows as $key => $row) {
        $data = ((string) $row['status'] === 'active') ? json_decode((string) ($row['form_data'] ?? ''), true) : null;
        $lines[$key] = (is_array($data) && is_array($data['lines'] ?? null)) ? $data['lines'] : array();
        $steps[$key] = pg_currency_minor_step((is_array($data) && is_string($data['currency'] ?? null)) ? $data['currency'] : erp_base_currency());
        $ids = array_merge($ids, erp_invoice_recurring_product_ids($lines[$key]));
    }

    $products = $ids ? erp_product_rate_rows($ids) : array();

    foreach ($rows as $key => $row) {
        $today = array();
        $moved = false;
        $differs = false;

        foreach ($lines[$key] as $line) {
            $rates = erp_invoice_recurring_product_rates($line, (int) $row['account_id'], $products);
            $taken = erp_invoice_recurring_line_today($line, $rates)['line'];
            $differs = $differs || erp_invoice_recurring_rate_differs($line, $rates);

            foreach (erp_invoice_recurring_rate_fields() as $field) {
                $moved = $moved || !erp_invoice_recurring_same_rate($line[$field] ?? 0, $taken[$field] ?? 0);
            }

            $today[] = $taken;
        }

        $built = $moved ? erp_manual_lines_build($today, $steps[$key]) : null;
        $rows[$key]['rate_differs'] = $differs;
        $rows[$key]['next_total'] = (is_array($built) && ($built['error'] === '')) ? (int) $built['totals']['grand_total'] : (int) $row['grand_total'];
    }

    return $rows;
}

/**
 * Why an invoice a running repeat wrote last does not start a repeat of its
 * own: both would bill every period. The last invoice of a stopped repeat may
 * (an agreement renewed from it). An older invoice of a repeat carries no
 * link back to it.
 *
 * @param int $invoice_id
 * @return string  '' when no running repeat wrote it last
 */
function erp_invoice_recurring_written_refusal($invoice_id)
{
    if (!erp_invoice_recurring_ready() || ((int) $invoice_id <= 0)) {
        return '';
    }

    $source = db_item("SELECT i.id, i.full_number FROM erp_invoice_recurrences r
        INNER JOIN erp_invoices i ON i.id = r.source_invoice_id
        WHERE r.last_invoice_id = '" . (int) $invoice_id . "' AND r.source_invoice_id <> '" . (int) $invoice_id . "' AND r.status = 'active'
        ORDER BY r.id DESC LIMIT 1");

    if (!is_array($source)) {
        return '';
    }

    return lang(array(
        'string' => 'This invoice was written by the repeat of invoice {var:1}, which is still running. Stop that repeat first, or each period is billed twice.',
        'vars' => ((string) $source['full_number'] !== '') ? (string) $source['full_number'] : ('#' . (int) $source['id']),
    ));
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
 * The recurrences for the list, with their account and invoices, and what
 * the next invoice comes to (erp_invoice_recurrences_today()).
 *
 * @param bool   $active_only
 * @param int    $limit  0 for all: a sum is never made over a cut list
 * @param string $until  only those whose next invoice is on or before this day, '' for any
 * @return array
 */
function erp_invoice_recurrences($active_only = true, $limit = 500, $until = '')
{
    if (!erp_invoice_recurring_ready()) {
        return array();
    }

    return erp_invoice_recurrences_today((array) db_items("SELECT r.*, a.title AS account_title,
            s.full_number AS source_number, s.status AS source_status, l.id AS last_id, l.full_number AS last_number, l.status AS last_status
        FROM erp_invoice_recurrences r
        LEFT JOIN erp_accounts a ON a.id = r.account_id
        LEFT JOIN erp_invoices s ON s.id = r.source_invoice_id
        LEFT JOIN erp_invoices l ON l.id = r.last_invoice_id
        WHERE " . ($active_only ? "r.status = 'active'" : "1 = 1") . (($until !== '') ? " AND r.next_date <= '" . escape($until) . "'" : "") . "
        ORDER BY (r.status = 'active') DESC, r.next_date ASC, r.id DESC" . (((int) $limit > 0) ? "
        LIMIT " . (int) $limit : "")));
}

/**
 * How many recurrences there are, whatever part of them the list draws.
 *
 * @param bool $active_only
 * @return int
 */
function erp_invoice_recurrences_count($active_only = true)
{
    return erp_invoice_recurring_ready()
        ? (int) db_value("SELECT COUNT(*) FROM erp_invoice_recurrences" . ($active_only ? " WHERE status = 'active'" : ""))
        : 0;
}

/**
 * The running recurrences of an account beside the one of an invoice.
 *
 * @param int $account_id
 * @param int $invoice_id
 * @return array rows with source_number, source_status and total_text, the
 *               total as it is written
 */
function erp_invoice_recurrences_beside($account_id, $invoice_id)
{
    if (!erp_invoice_recurring_ready()) {
        return array();
    }

    $rows = (array) db_items("SELECT r.*, s.full_number AS source_number, s.status AS source_status
        FROM erp_invoice_recurrences r
        LEFT JOIN erp_invoices s ON s.id = r.source_invoice_id
        WHERE r.status = 'active' AND r.account_id = '" . (int) $account_id . "' AND r.source_invoice_id != '" . (int) $invoice_id . "'
        ORDER BY r.next_date ASC, r.id ASC
        LIMIT 20");

    foreach ($rows as $index => $row) {
        $rows[$index]['total_text'] = erp_money_out_currency((int) $row['grand_total'], (string) $row['currency']);
    }

    return $rows;
}

/**
 * What the "Repeat this invoice" card says of the account's other running
 * repeats. A price that goes up is a new invoice repeated in place of the old
 * one, and the old one runs on until it is stopped: both are then billed. An
 * account may well have two, so it is said and nothing is refused.
 *
 * @param array  $rows     erp_invoice_recurrences_beside()
 * @param string $url_base the invoice screen's address up to the id
 * @return string  HTML, '' when none runs
 */
function erp_invoice_recurring_beside_html($rows, $url_base)
{
    $items = '';

    foreach ((array) $rows as $row) {
        // A repeat whose invoice was cancelled is stopped by its next run.
        if (erp_invoice_recurring_source_stops((string) ($row['source_status'] ?? ''))) {
            continue;
        }

        $items .= '<li><a href="' . h($url_base . (int) $row['source_invoice_id'] . '#erp-recurring') . '">' . h((string) $row['source_number']) . '</a>, '
            . h((string) $row['total_text']) . '. ' . h(erp_invoice_recurrence_text($row)) . '</li>';
    }

    return ($items === '') ? '' : '<div class="alert theme-warning small py-3 mb-0">'
        . h(lang('This account already has a repeating invoice that runs. If this one takes its place, stop that one as well, or both are billed:'))
        . '<ul class="mb-0 mt-2">' . $items . '</ul></div>';
}

/**
 * The running repeat an invoice belongs to: started from it, or the one that
 * wrote it last. An older invoice of a repeat carries no link back to it.
 *
 * @param int $invoice_id
 * @return array|null  the row with source_number and source_status
 */
function erp_invoice_recurrence_reaching($invoice_id)
{
    if (!erp_invoice_recurring_ready() || ((int) $invoice_id <= 0)) {
        return null;
    }

    $row = db_item("SELECT r.*, s.full_number AS source_number, s.status AS source_status
        FROM erp_invoice_recurrences r
        INNER JOIN erp_invoices s ON s.id = r.source_invoice_id
        WHERE r.status = 'active' AND (r.source_invoice_id = '" . (int) $invoice_id . "' OR r.last_invoice_id = '" . (int) $invoice_id . "')
        ORDER BY r.id DESC LIMIT 1");

    return is_array($row) ? $row : null;
}

/**
 * What a return says of the repeat its invoice belongs to: a return gives
 * back what was billed and stops nothing, so a customer who has left is
 * billed the next period.
 *
 * @param array|null $row      erp_invoice_recurrence_reaching()
 * @param string     $url_base the invoice screen's address up to the id
 * @return string  HTML, '' when none runs
 */
function erp_invoice_recurring_returned_html($row, $url_base)
{
    if (!is_array($row) || erp_invoice_recurring_source_stops((string) ($row['source_status'] ?? ''))) {
        return '';
    }

    return lang(array(
        'string' => 'Repeating invoice {var:1} still runs and is written next on {var:2}. If this return ends the agreement, stop the repeat there.',
        'vars' => array(
            '<a href="' . h($url_base . (int) $row['source_invoice_id'] . '#erp-recurring') . '">' . h((string) $row['source_number']) . '</a>',
            h(prepare_form_data_for_output((string) $row['next_date'], 'date', false)),
        ),
    ));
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
 * @param int    $every_months  The period chosen
 * @param int    $day           The stopped repeat's day of the month
 * @return string  Y-m-d
 */
function erp_invoice_recurring_first_default($issue_date, $today, $resume_date = '', $every_months = 1, $day = 0)
{
    if (preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $resume_date) && ((string) $resume_date !== '0000-00-00')) {
        $day = ((int) $day > 0) ? (int) $day : (int) substr((string) $resume_date, 8, 2);

        return erp_expense_recurring_first_date((string) $issue_date, max(1, (int) $every_months), $day, (string) $resume_date, (string) $today);
    }

    $step = erp_expense_recurring_step((string) $issue_date, max(1, (int) $every_months), (int) substr((string) $issue_date, 8, 2));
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
 * @param array $options  every_months (1, 3, 6, 12), first_date (Y-m-d), end_date (Y-m-d or ''), mode (draft | issue),
 *                        zero_price_ok (bool: the lines at 0 were seen)
 * @param int   $user_id
 * @return array ['success' => bool, 'id' => int, 'error' => string, 'field' => string,
 *               'zero_price' => bool (on a refusal: the lines at 0 are what it asks about)]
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

    if (($refusal = erp_invoice_recurring_written_refusal((int) $invoice['id'])) !== '') {
        return $fail($refusal);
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
    $rows = (array) db_items("SELECT * FROM erp_invoice_items WHERE invoice_id = '" . (int) $invoice['id'] . "' ORDER BY line_no ASC, id ASC");
    foreach ($rows as $row) {
        $lines[] = erp_price_fine_of($row, 'unit_price') + array(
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
            'on_behalf' => erp_on_behalf_marked($row) ? 1 : 0,
        );
    }

    if (empty($lines)) {
        return $fail(lang('The invoice has no lines to repeat.'));
    }

    // Asked here because nobody is there when a run issues the invoice; a
    // draft is asked about when somebody issues it.
    if (($mode === 'issue') && empty($options['zero_price_ok'])
        && (($refusal = erp_zero_price_refusal($rows, (string) $invoice['currency'], 'sales')) !== '')) {
        return array_merge($fail($refusal), array('zero_price' => true));
    }

    $products = erp_product_rate_rows(erp_invoice_recurring_product_ids($lines));

    foreach ($lines as $index => $line) {
        $lines[$index] = erp_invoice_recurring_mark_line($line, erp_invoice_recurring_product_rates($line, (int) $invoice['account_id'], $products));
    }

    $data = array(
        'direction' => 'sales',
        'account_id' => (int) $invoice['account_id'],
        'currency' => (string) $invoice['currency'],
        'series' => (string) $invoice['series'],
        'notes' => (string) $invoice['notes'],
        'lines' => $lines,
    );

    $due_days = erp_invoice_recurring_due_days((string) $invoice['issue_date'], (string) $invoice['due_date'],
        erp_account_due_date((int) $invoice['account_id'], (string) $invoice['issue_date']));

    if ($due_days !== null) {
        $data['due_days'] = $due_days;
    }

    // Kept, so a run does not report lines somebody said yes to.
    if (($mode === 'issue') && !empty($options['zero_price_ok'])) {
        $data['zero_price_ok'] = true;
    }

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
 * What a repeat says about the dates a run skipped in the locked period, ''
 * when it skipped none.
 *
 * @param array $dates  Y-m-d
 * @return string
 */
function erp_invoice_recurring_skipped_text($dates)
{
    if (empty($dates)) {
        return '';
    }

    $shown = array();

    foreach ($dates as $date) {
        $shown[] = prepare_form_data_for_output($date, 'date', false);
    }

    return lang(array(
        'string' => (count($shown) > 1)
            ? '{var:1} were not written: the books are locked up to {var:2}.'
            : '{var:1} was not written: the books are locked up to {var:2}.',
        'vars' => array(implode(', ', $shown), prepare_form_data_for_output(erp_lock_date(), 'date', false)),
    ));
}

/**
 * Write every invoice that has come due. Each date is written under the lock
 * of its repeat (erp_invoice_recurring_write()), so two runs cannot write the
 * same one.
 *
 * @param string|null $today  Y-m-d, today when null
 * @param int         $limit  Recurrences in one run
 * @return array ['written' => int, 'skipped' => int, 'errors' => string[]]
 */
function erp_invoice_recurring_run($today = null, $limit = 50)
{
    static $guarded = false;

    $result = array('written' => 0, 'skipped' => 0, 'errors' => array());

    if (!erp_invoice_recurring_ready()) {
        return $result;
    }

    $today = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $today) ? (string) $today : date('Y-m-d');

    // The e-mail and the kept PDF of an issued invoice are put off to the end
    // of the request. A request that ends inside the transaction (a failed
    // query, a time limit) would still read the invoice there on its own
    // connection and mail one that is then undone, so the transaction is
    // undone first. Registered before the first invoice, it runs before them.
    if (!$guarded) {
        $guarded = true;
        register_shutdown_function(function () {
            if (erp_tx_depth() > 0) {
                erp_tx_rollback();
            }
        });
    }

    foreach ((array) db_items("SELECT id, next_date FROM erp_invoice_recurrences
        WHERE status = 'active' AND next_date > '0000-00-00' AND next_date <= '" . escape($today) . "'
        ORDER BY next_date ASC, id ASC
        LIMIT " . max(1, (int) $limit)) as $recurrence) {

        $date = (string) $recurrence['next_date'];
        $skipped = array();

        for ($round = 0; ($round < 12) && ($date <= $today); $round++) {
            $made = erp_invoice_recurring_write((int) $recurrence['id'], $date, $skipped);

            if ($made['state'] === 'written') {
                $result['written']++;
            } elseif ($made['state'] === 'skipped') {
                $result['skipped']++;
                $skipped[] = $date;
            } elseif ($made['state'] === 'stopped') {
                $result['skipped']++;
            } elseif ($made['state'] === 'failed') {
                $result['errors'][] = '#' . (int) $recurrence['id'] . ' ' . $date . ': ' . $made['error'];
            }

            foreach ($made['tell'] as $kind) {
                erp_alert_invoice_repeat((int) $recurrence['id'], $kind, $date);
            }

            if ($made['next_date'] === '') {
                break;
            }

            $date = $made['next_date'];
        }
    }

    return $result;
}

/**
 * Write the invoice of one due date of a repeat, or skip the date when it
 * falls in a locked period. The repeat's row is locked and read again, its
 * date moved on and the invoice written in one transaction: a run beside
 * this one waits and then finds the date gone, a repeat stopped meanwhile
 * writes nothing, and a run that ends half way leaves the date to the next
 * one. What may only follow a kept invoice, the stock counts and the log
 * line, comes after the commit.
 *
 * @param int    $id
 * @param string $date     Y-m-d the repeat is due
 * @param array  $skipped  Dates this run has skipped before it, Y-m-d: kept
 *                         on the repeat beside the invoice written after
 * @return array ['state' => 'written' | 'skipped' | 'stopped' | 'failed' | 'gone',
 *               'next_date' => string ('' when nothing more is to be written), 'error' => string,
 *               'tell' => string[] (what the bell says of the date, kinds of erp_alert_invoice_repeat())]
 */
function erp_invoice_recurring_write($id, $date, $skipped = array())
{
    $answer = function ($state, $next_date = '', $error = '', $tell = array()) {
        return array('state' => $state, 'next_date' => $next_date, 'error' => $error, 'tell' => $tell);
    };

    if (!erp_tx_begin()) {
        return $answer('failed', '', erp_tx_error());
    }

    // Nothing is written on the row here: whoever holds it would be waited
    // for a second time.
    if (!erp_lock_rows('erp_invoice_recurrences', array((int) $id))) {
        $error = erp_db_error();
        erp_tx_rollback();
        return $answer('failed', '', $error);
    }

    $recurrence = db_item("SELECT * FROM erp_invoice_recurrences
        WHERE id = '" . (int) $id . "' AND next_date = '" . escape($date) . "' AND status = 'active'
        LIMIT 1");

    if (!is_array($recurrence) || empty($recurrence)) {
        erp_tx_rollback();
        return $answer('gone');
    }

    // The date stays where it is, so the next run tries again once whatever
    // stood in the way (an account, a rate) is put right.
    $fail = function ($error) use ($answer, $id, $date, $skipped) {
        erp_tx_rollback();
        db("UPDATE erp_invoice_recurrences SET last_error = '" . escape(mb_substr(trim($error . ' ' . erp_invoice_recurring_skipped_text($skipped)), 0, 255)) . "', updated_at = UNIX_TIMESTAMP()
            WHERE id = '" . (int) $id . "' AND next_date = '" . escape($date) . "' AND status = 'active'");

        return $answer('failed', '', $error, array('failed'));
    };

    // The invoice it repeats was cancelled since: stopped, and said so on
    // the invoice and the repeats screen, instead of copying it on.
    if (erp_invoice_recurring_source_stops(db_value("SELECT status FROM erp_invoices WHERE id = '" . (int) $recurrence['source_invoice_id'] . "'"))) {
        db("UPDATE erp_invoice_recurrences SET status = 'stopped', stopped_at = UNIX_TIMESTAMP(), updated_at = UNIX_TIMESTAMP(),
                last_error = '" . escape(mb_substr(lang('Stopped: the invoice it repeats was cancelled.'), 0, 255)) . "'
            WHERE id = '" . (int) $id . "'");

        return erp_tx_commit() ? $answer('stopped', '', '', array('stopped')) : $fail(lang('The repeat could not be saved.'));
    }

    $following = erp_expense_recurring_step($date, (int) $recurrence['every_months'], (int) $recurrence['day_of_month']);
    $ended = ((string) $recurrence['end_date'] !== '0000-00-00') && ($following > (string) $recurrence['end_date']);
    $next_date = $ended ? '' : $following;
    $moved = "next_date = '" . escape($following) . "', updated_at = UNIX_TIMESTAMP()"
        . ($ended ? ", status = 'stopped', stopped_at = UNIX_TIMESTAMP()" : '');

    if (erp_lock_refusal($date) !== '') {
        $told = erp_invoice_recurring_skipped_text(array_merge($skipped, array($date)));
        db("UPDATE erp_invoice_recurrences SET " . $moved . ", last_error = '" . escape(mb_substr($told, 0, 255)) . "'
            WHERE id = '" . (int) $id . "'");

        return erp_tx_commit() ? $answer('skipped', $next_date, '', $ended ? array('skipped', 'ended') : array('skipped')) : $fail(lang('The repeat could not be saved.'));
    }

    $saved = erp_invoice_recurring_make($recurrence, $date);

    if (!$saved['success']) {
        return $fail($saved['error']);
    }

    $note = mb_substr(trim($saved['note'] . ' ' . erp_invoice_recurring_skipped_text($skipped)), 0, 255);

    db("UPDATE erp_invoice_recurrences SET " . $moved . ", occurrences = occurrences + 1, last_invoice_id = '" . (int) $saved['invoice_id'] . "',
            last_error = '" . escape($note) . "'
        WHERE id = '" . (int) $id . "'");

    if (!erp_tx_commit()) {
        return $fail(((string) $recurrence['mode'] === 'issue') ? lang('The invoice was not issued.') : lang('The draft could not be saved.'));
    }

    if ((string) $recurrence['mode'] === 'issue') {
        erp_stock_apply_pending();

        // Nobody is at the screen: the lines in a unit of measure are named
        // on the repeat, after what it already says.
        require_once(PG_FUNCTIONS_DIR . '/includes/erp/stock_measure.php');
        $measure = erp_stock_measure_short(erp_stock_measure_rows(erp_stock_measure_moves((int) $saved['invoice_id'])), 254 - mb_strlen($note));

        if ($measure !== '') {
            db("UPDATE erp_invoice_recurrences SET last_error = '" . escape(trim($note . ' ' . $measure)) . "'
                WHERE id = '" . (int) $id . "' AND last_invoice_id = '" . (int) $saved['invoice_id'] . "'");
        }
    }

    if (function_exists('log_activity')) {
        log_activity($saved['log'], 'SYSTEM');
    }

    return $answer('written', $next_date, '', $ended ? array('ended') : array());
}

/**
 * Write one invoice of a recurrence, dated $date. Called inside the
 * transaction of erp_invoice_recurring_write(), which writes the log line
 * once the invoice is kept.
 *
 * @param array  $recurrence
 * @param string $date  Y-m-d
 * @return array ['success' => bool, 'invoice_id' => int, 'error' => string, 'log' => string,
 *               'note' => string]  note: what the repeat says beside an invoice that was written
 */
function erp_invoice_recurring_make($recurrence, $date)
{
    $data = json_decode((string) $recurrence['form_data'], true);

    if (!is_array($data)) {
        return array('success' => false, 'invoice_id' => 0, 'error' => lang('The recurrence\'s lines could not be read.'), 'log' => '', 'note' => '');
    }

    // The lines of the invoice that repeats: one without the on-behalf mark
    // stays without it, whatever its product became since.
    $lines = erp_on_behalf_as_stored((array) ($data['lines'] ?? array()));
    $ids = erp_invoice_recurring_product_ids($lines);
    $products = $ids ? erp_product_rate_rows($ids) : array();
    $unread = array();

    foreach ($lines as $index => $line) {
        $today = erp_invoice_recurring_line_today($line, erp_invoice_recurring_product_rates($line, (int) $recurrence['account_id'], $products));
        $data['lines'][$index] = $today['line'];

        if ($today['unread']) {
            $unread[] = (string) ($line['description'] ?? '');
        }
    }

    $base = erp_base_currency();
    $currency = strtoupper((string) ($data['currency'] ?? $base));

    $data['issue_date'] = $date;
    $data['due_date'] = erp_invoice_recurring_due_date($data, (int) $recurrence['account_id'], $date);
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

    $zero_text = '';

    if ((string) $recurrence['mode'] === 'issue') {
        // The lines at 0 were asked about when the repeat was started. One
        // started before the question existed goes on too, and says so.
        $zero_price_seen = !empty($data['zero_price_ok']);
        $data['zero_price_ok'] = true;
        $saved = erp_invoice_create_manual($data);
        $log = array('string' => 'erp invoice ({var:1}) was created', 'vars' => (string) ($saved['full_number'] ?? ''));

        if (!$zero_price_seen && !empty($saved['success'])) {
            $zero_text = erp_invoice_recurring_zero_text((array) db_items("SELECT product_id, description, unit_price, line_total FROM erp_invoice_items
                WHERE invoice_id = '" . (int) $saved['invoice_id'] . "' ORDER BY line_no ASC, id ASC"), $currency);
        }
    } else {
        $saved = erp_invoice_draft_save($data, 0);
        $log = array('string' => 'erp invoice draft ({var:1}) was saved', 'vars' => (int) ($saved['invoice_id'] ?? 0));
    }

    return array(
        'success' => !empty($saved['success']),
        'invoice_id' => (int) ($saved['invoice_id'] ?? 0),
        'error' => (string) ($saved['error'] ?? ''),
        'log' => lang($log),
        'note' => trim($zero_text . ' ' . erp_invoice_recurring_unread_text($unread)),
    );
}
