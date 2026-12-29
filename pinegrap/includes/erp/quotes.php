<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * ERP - quotes.
 *
 * A priced offer to a customer: the lines of an invoice, with a date it runs
 * to instead of a due date. It moves no money, no stock and no tax, and lives
 * in its own table (erp_quotes, 4.92) so that no report has to learn to leave
 * it out. It is typed in the invoice editor, takes a number of its own series
 * when first saved, is printed with the invoice template and e-mailed like an
 * invoice. Once the customer says yes it becomes an invoice draft in one step,
 * at the prices quoted; the draft is issued the usual way.
 *
 * Status: open (editable; shown as expired once its date has passed),
 * accepted, rejected, cancelled, invoiced. An invoiced quote whose draft was
 * deleted, or whose invoice was cancelled, reads as accepted again and can be
 * invoiced once more.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_ERP_ENTRY')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/erp/invoice_search.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/on_behalf.php');

if (!defined('ERP_QUOTE_VALID_DAYS')) {
    define('ERP_QUOTE_VALID_DAYS', 30);
}

// true in config.php: a sales quote the hourly bell announces as about to
// run out also opens a Workspace follow-up (erp_quote_expiry_followups()).
// The Settings checkbox (config.erp_quote_expiry_followup) does the same;
// either one is enough (erp_quote_expiry_followup_on()).
if (!defined('ERP_QUOTE_EXPIRY_FOLLOWUP')) {
    define('ERP_QUOTE_EXPIRY_FOLLOWUP', false);
}

/**
 * Whether the follow-up runs: the Settings column is 1 or the config.php
 * constant is true.
 *
 * @param mixed $column    config.erp_quote_expiry_followup, null before the update
 * @param mixed $constant  ERP_QUOTE_EXPIRY_FOLLOWUP
 * @return bool
 */
function erp_quote_expiry_followup_switch($column, $constant)
{
    return ((int) $column === 1) || !empty($constant);
}

/**
 * The follow-up switch as the site has it, read once per request.
 *
 * @return bool
 */
function erp_quote_expiry_followup_on()
{
    static $on = null;

    if ($on === null) {
        $column = null;

        if (function_exists('waf_table_has_column') && waf_table_has_column('config', 'erp_quote_expiry_followup')) {
            $row = db_item("SELECT erp_quote_expiry_followup FROM config LIMIT 1");
            $column = is_array($row) ? $row['erp_quote_expiry_followup'] : null;
        }

        $on = erp_quote_expiry_followup_switch($column, defined('ERP_QUOTE_EXPIRY_FOLLOWUP') ? ERP_QUOTE_EXPIRY_FOLLOWUP : false);
    }

    return $on;
}

/**
 * Whether the 4.92 table is there.
 *
 * @return bool
 */
function erp_quotes_ready()
{
    static $ready = null;

    if ($ready === null) {
        $ready = function_exists('waf_table_has_column') && waf_table_has_column('erp_quotes', 'line_data');
    }

    return $ready;
}

/**
 * The series quotes are numbered in: config.php may name one
 * (ERP_QUOTE_SERIES); otherwise the invoice series with a T after it, the
 * way delivery notes take an S.
 *
 * @param string|null $invoice_series  the invoice series to work it out for;
 *                                     null for the one that is set
 * @return string
 */
function erp_quote_series($invoice_series = null)
{
    if (defined('ERP_QUOTE_SERIES') && (trim((string) ERP_QUOTE_SERIES) !== '')) {
        return trim((string) ERP_QUOTE_SERIES);
    }

    return erp_invoice_series('sales', $invoice_series) . 'T';
}

/**
 * @return array  state => [label, badge colour]
 */
function erp_quote_statuses()
{
    return array(
        'open' => array(lang('Open'), 'primary'),
        'expired' => array(lang('Expired'), 'secondary'),
        'accepted' => array(lang('Accepted'), 'success'),
        'rejected' => array(lang('Rejected'), 'danger'),
        'invoiced' => array(lang('Invoiced'), 'info'),
        'cancelled' => array(lang('Cancelled'), 'inverse'),
    );
}

/**
 * One quote with its account's live details.
 *
 * @param int $quote_id
 * @return array|null
 */
function erp_quote($quote_id)
{
    if (!erp_quotes_ready() || ((int) $quote_id <= 0)) {
        return null;
    }

    $invoice_email = waf_table_has_column('erp_accounts', 'invoice_email') ? 'a.invoice_email' : "''";

    $quote = db_item("SELECT q.*, a.title AS account_title, a.is_person AS account_is_person, a.email AS account_email, " . $invoice_email . " AS invoice_email,
            i.status AS invoice_status, i.full_number AS invoice_number,
            i.currency AS invoice_currency, i.grand_total AS invoice_grand_total,
            i.withholding_total AS invoice_withholding_total
        FROM erp_quotes q
        LEFT JOIN erp_accounts a ON a.id = q.account_id
        LEFT JOIN erp_invoices i ON i.id = q.invoice_id
        WHERE q.id = '" . (int) $quote_id . "' LIMIT 1");

    return is_array($quote) ? (erp_quote_rate_origin($quote) + $quote) : null;
}

/**
 * Where a quote's stored rate came from and the day it is of. erp_quotes has
 * no column for either; the form kept with the quote (form_data) names them
 * for the rate and currency it was saved with. When these are not the stored
 * ones, the source is unknown ('') and the day is the quote's own.
 *
 * Without the source the rate box of an edited quote read as typed by hand:
 * a quote moved to another day kept the old day's rate (erp_fx_rate_pick()).
 * Pure.
 *
 * @param array $quote  An erp_quotes row
 * @return array  exchange_rate_source and exchange_rate_date
 */
function erp_quote_rate_origin($quote)
{
    $form = json_decode((string) ($quote['form_data'] ?? ''), true);
    $kept = function ($name) use ($form) {
        return (is_array($form) && is_scalar($form[$name] ?? null)) ? (string) $form[$name] : '';
    };
    $same = ($kept('currency') !== '')
        && (strtoupper(trim($kept('currency'))) === strtoupper(trim((string) ($quote['currency'] ?? ''))))
        && erp_rate_same($kept('exchange_rate'), $quote['exchange_rate'] ?? 0);
    $date = $same ? $kept('exchange_rate_date') : '';

    return array(
        'exchange_rate_source' => $same ? $kept('exchange_rate_source') : '',
        'exchange_rate_date' => (preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) === 1) ? $date : (string) ($quote['issue_date'] ?? ''),
    );
}

/**
 * What the quote is now: its status, except that an open quote past its date
 * is expired and an invoiced one whose draft is gone, or whose invoice was
 * cancelled, is accepted again. A cancelled invoice stays on the books as a
 * cancelled document, so the quote behind it may be invoiced once more.
 *
 * @param array $quote  status, valid_until and invoice_status (the joined
 *                      invoice's status, '' when there is none)
 * @return string  A key of erp_quote_statuses()
 */
function erp_quote_state($quote)
{
    $status = (string) $quote['status'];
    $invoice_status = (string) ($quote['invoice_status'] ?? '');

    if (($status === 'invoiced') && (($invoice_status === '') || ($invoice_status === 'cancelled'))) {
        return 'accepted';
    }

    if (($status === 'open') && ((string) $quote['valid_until'] > '0000-00-00') && ((string) $quote['valid_until'] < date('Y-m-d'))) {
        return 'expired';
    }

    return $status;
}

/**
 * The name the signature card opens with: the customer's when the account is
 * a person. A firm does not sign, one of its people does, and the name is
 * sealed with the signature, so a firm's is left to be typed. Pure.
 *
 * @param array $quote  From erp_quote()
 * @return string  '' when nobody is known
 */
function erp_quote_signer_default($quote)
{
    return ((int) ($quote['account_is_person'] ?? 0) === 1) ? trim((string) ($quote['account_title'] ?? '')) : '';
}

/**
 * How much more the quote comes to than the invoice made from it: lines taken
 * off the draft, because only a part of the work is finished, are on no
 * document and the quote makes no second one. Nothing for a quote without a
 * live invoice, or for one in another currency. Both are read before the VAT
 * withheld comes off: the buyer pays that part to the tax office, and it is
 * billed all the same. Pure.
 *
 * @param array $quote  From erp_quote()
 * @return int  Minor units of the quote's currency, 0 for none
 */
function erp_quote_left_unbilled($quote)
{
    if ((erp_quote_state($quote) !== 'invoiced') || ((string) ($quote['invoice_currency'] ?? '') !== (string) $quote['currency'])) {
        return 0;
    }

    $quoted = (int) $quote['grand_total'] + (int) ($quote['withholding_total'] ?? 0);
    $billed = (int) ($quote['invoice_grand_total'] ?? 0) + (int) ($quote['invoice_withholding_total'] ?? 0);

    return max(0, $quoted - $billed);
}

/**
 * The lines as stored, shaped like erp_invoice_items rows.
 *
 * @param array $quote
 * @return array
 */
function erp_quote_lines($quote)
{
    $lines = json_decode((string) ($quote['line_data'] ?? ''), true);

    return is_array($lines) ? $lines : array();
}

/**
 * A quote's lines as they go onto a new document: a product deleted since
 * the quote was written is let go, and its line keeps its description,
 * quantity and price (erp_quote_template_lines_known()).
 *
 * @param array $lines  From erp_quote_lines()
 * @return array ['lines' => array, 'dropped' => int lines that lost their product]
 */
function erp_quote_lines_known($lines)
{
    $ids = array_filter(array_map('intval', array_column($lines, 'product_id')));
    $known = $ids ? (array) db_values("SELECT id FROM products WHERE id IN (" . implode(', ', array_unique($ids)) . ")") : array();

    return erp_quote_template_lines_known($lines, $known);
}

/**
 * What a stored quote line shows: its discount, its VAT rate and VAT, and its
 * total after the discount with the VAT added. The amounts were rounded when
 * the quote was saved, so the line totals add up to subtotal - discount + VAT,
 * the totals printed under the lines.
 *
 * @param array $line  A row of erp_quote_lines()
 * @return array  discount, tax_rate and tax2_rate (float), tax (both taxes) and total, in minor units
 */
function erp_quote_line_amounts($line)
{
    $discount = (int) ($line['discount_amount'] ?? 0);
    $tax = (int) ($line['tax_total'] ?? 0);

    return array(
        'discount' => $discount,
        'tax_rate' => (float) ($line['tax_rate'] ?? 0),
        'tax2_rate' => (float) ($line['tax2_rate'] ?? 0),
        'tax' => $tax,
        'total' => (int) ($line['line_total'] ?? 0) - $discount + $tax,
    );
}

/**
 * A quote's VAT and its second tax apart: tax_total holds both, and the
 * invoice and the PDF print them on a line each. Pure.
 *
 * @param array $quote  An erp_quotes row
 * @return array  tax and tax2, in minor units
 */
function erp_quote_tax_split($quote)
{
    $tax2 = (int) ($quote['tax2_total'] ?? 0);

    return array('tax' => (int) ($quote['tax_total'] ?? 0) - $tax2, 'tax2' => $tax2);
}

/**
 * The lines for the editor, with the product names the editor shows.
 *
 * @param array $quote
 * @return array
 */
function erp_quote_editor_rows($quote)
{
    $lines = erp_quote_lines($quote);
    $ids = array();

    foreach ($lines as $line) {
        if ((int) ($line['product_id'] ?? 0) > 0) {
            $ids[] = (int) $line['product_id'];
        }
    }

    $names = array();
    if (!empty($ids)) {
        foreach ((array) db_items("SELECT id, COALESCE(NULLIF(short_description, ''), name) AS product_name FROM products WHERE id IN (" . implode(', ', array_unique($ids)) . ")") as $row) {
            $names[(int) $row['id']] = (string) $row['product_name'];
        }
    }

    foreach ($lines as $index => $line) {
        $lines[$index]['product_name'] = $names[(int) ($line['product_id'] ?? 0)] ?? '';
    }

    return $lines;
}

/**
 * Save a new quote, which takes its number, or rewrite an open one.
 *
 * @param array $data      What erp_invoice_form_read() returns; due_date is
 *                         the date the quote runs to
 * @param int   $quote_id  0 for a new quote
 * @param int   $user_id
 * @param string $shown_hash  erp_quote_shown_hash() of the quote the form was
 *                            opened on; '' for a caller that has none
 * @return array ['success' => bool, 'quote_id' => int, 'full_number' => string, 'error' => string, 'field' => string],
 *               and 'changed_meanwhile' => true when somebody saved it since
 */
function erp_quote_save($data, $quote_id, $user_id, $shown_hash = '')
{
    $fail = function ($message, $field = '_error') {
        return array('success' => false, 'quote_id' => 0, 'full_number' => '', 'error' => $message, 'field' => $field);
    };

    if (!erp_quotes_ready()) {
        return $fail(lang('Quotes come with the software update; run the update to use them.'));
    }

    $data['direction'] = 'sales';
    $built_header = erp_manual_header_build($data);

    if ($built_header['error'] !== '') {
        return $fail($built_header['error'], $built_header['field']);
    }

    $header = $built_header['header'];

    // A caller that does not know the on-behalf mark leaves the stored one.
    $stored_quote = ((int) $quote_id > 0) ? erp_quote((int) $quote_id) : null;
    $data['lines'] = erp_on_behalf_fill_lines($data['lines'] ?? array(), is_array($stored_quote) ? erp_quote_lines($stored_quote) : array());
    $built = erp_manual_lines_build($data['lines'], pg_currency_minor_step($header['currency']));

    if ($built['error'] !== '') {
        return $fail($built['error'], $built['field']);
    }

    if (empty($built['lines'])) {
        return $fail(lang('Enter at least one line.'), 'lines[0][description]');
    }

    $valid_until = (string) ($data['due_date'] ?? '');
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $valid_until)) {
        $valid_until = date('Y-m-d', strtotime($header['issue_date'] . ' +' . (int) ERP_QUOTE_VALID_DAYS . ' days'));
    }

    if ($valid_until < $header['issue_date']) {
        return $fail(lang('The quote cannot run out before its date.'), 'due_date');
    }

    $totals = $built['totals'];
    $base = erp_base_currency();

    if (($header['currency'] !== $base) && !erp_base_amount_fits($totals['grand_total'], $header['exchange_rate'])) {
        return $fail(lang('The total is too large in the home currency.'), 'exchange_rate');
    }

    $grand_total_base = ($header['currency'] === $base)
        ? $totals['grand_total']
        : (($header['exchange_rate'] > 0) ? erp_home_value($totals['grand_total'], $header['exchange_rate']) : 0);

    $lines = array();
    foreach (array_values($built['lines']) as $index => $line) {
        $line['line_no'] = $index + 1;
        $lines[] = $line;
    }

    $data['due_date'] = $valid_until;
    $data['created_by'] = (int) $user_id;

    $set = "
            account_id = '" . (int) $header['account_id'] . "',
            issue_date = '" . escape($header['issue_date']) . "',
            valid_until = '" . escape($valid_until) . "',
            currency = '" . escape($header['currency']) . "',
            exchange_rate = '" . escape(erp_rate_text((float) $header['exchange_rate'])) . "',
            subtotal = '" . (int) $totals['subtotal'] . "',
            discount_total = '" . (int) $totals['discount_total'] . "',
            tax_total = '" . (int) $totals['tax_total'] . "',
            tax2_total = '" . (int) $totals['tax2_total'] . "',
            withholding_total = '" . (int) $totals['withholding_total'] . "',
            grand_total = '" . (int) $totals['grand_total'] . "',
            grand_total_base = '" . (int) $grand_total_base . "',
            form_data = '" . escape(json_encode($data, JSON_UNESCAPED_UNICODE)) . "',
            line_data = '" . escape(json_encode($lines, JSON_UNESCAPED_UNICODE)) . "',
            notes = '" . escape($header['notes']) . "',
            updated_at = UNIX_TIMESTAMP()";

    if (!erp_tx_begin()) {
        return $fail(erp_tx_error());
    }

    if ((int) $quote_id > 0) {
        $existing = db_item("SELECT * FROM erp_quotes WHERE id = '" . (int) $quote_id . "' LIMIT 1 FOR UPDATE");

        if (!is_array($existing)) {
            erp_tx_rollback();
            return $fail(lang('The quote could not be found.'));
        }

        if ((string) $existing['status'] !== 'open') {
            erp_tx_rollback();
            return $fail(lang('Only an open quote can be changed. Open it again first, or write a new one.'));
        }

        // Saved by somebody else since the form was opened: writing the
        // whole form over it would undo their change unseen.
        if (($shown_hash !== '') && !erp_quote_link_shown_matches($shown_hash, $existing)) {
            erp_tx_rollback();
            return $fail(lang('Somebody changed this quote while you were editing it. What you typed is still here: look at the saved quote in another tab, then save again to replace it.')) + array('changed_meanwhile' => true);
        }

        // A new date is a new run: the quote may be announced again as it
        // comes near (includes/erp/alerts.php).
        $notified_sql = (((string) $existing['valid_until'] !== $valid_until) && waf_table_has_column('erp_quotes', 'expiry_notified_at'))
            ? ", expiry_notified_at = 0"
            : '';

        if (erp_query("UPDATE erp_quotes SET " . $set . $notified_sql . " WHERE id = '" . (int) $quote_id . "'") === false) {
            $error = erp_db_error();
            erp_tx_rollback();
            return $fail($error);
        }

        // Announced in the transaction, as a new quote is below: the audit
        // trail shows who changed the quote, and the total it had before.
        erp_event_quote((int) $quote_id, 'erp.quote.changed', array(
            'previous_grand_total' => (int) $existing['grand_total'],
            'previous_currency' => (string) $existing['currency'],
        ));

        if (!erp_tx_commit()) {
            $error = erp_db_error();
            erp_tx_rollback();
            return $fail($error);
        }

        return array('success' => true, 'quote_id' => (int) $quote_id, 'full_number' => (string) $existing['full_number'], 'error' => '', 'field' => '');
    }

    $numbered = erp_next_number(erp_quote_series(), 'proforma', $header['issue_date']);

    if (empty($numbered['success'])) {
        erp_tx_rollback();
        return $fail((string) $numbered['error']);
    }

    $ok = erp_query("INSERT INTO erp_quotes SET
            series = '" . escape(erp_quote_series()) . "',
            number = '" . (int) $numbered['number'] . "',
            issue_year = '" . (int) $numbered['year'] . "',
            full_number = '" . escape((string) $numbered['full']) . "',
            status = 'open',
            created_by = '" . (int) $user_id . "',
            created_at = UNIX_TIMESTAMP()," . $set);

    if ($ok === false) {
        $error = erp_db_error();
        erp_tx_rollback();
        return $fail($error);
    }

    $new_id = (int) mysqli_insert_id(db::$con);

    // Announced inside the writer's transaction, the way expenses are: the
    // queue row and the audit line roll back with the quote they announce.
    erp_event_quote($new_id, 'erp.quote.created');

    if (!erp_tx_commit()) {
        $error = erp_db_error();
        erp_tx_rollback();
        return $fail($error);
    }

    return array('success' => true, 'quote_id' => $new_id, 'full_number' => (string) $numbered['full'], 'error' => '', 'field' => '');
}

/**
 * Why a quote cannot be moved to a status by hand, or '' when it can.
 *
 * Pure: the external API asks it before anything is written, and
 * erp_quote_set_status() asks it for the screen's buttons.
 *
 * @param array  $quote  From erp_quote()
 * @param string $to     open | accepted | rejected | cancelled
 * @return string
 */
function erp_quote_status_refusal($quote, $to)
{
    $state = erp_quote_state($quote);
    $allowed = array(
        'open' => array('accepted', 'rejected', 'cancelled'),
        'expired' => array('open', 'accepted', 'rejected', 'cancelled'),
        'accepted' => array('open', 'rejected', 'cancelled'),
        'rejected' => array('open'),
        'cancelled' => array('open'),
        'invoiced' => array(),
    );

    if (in_array((string) $to, $allowed[$state] ?? array(), true)) {
        return '';
    }

    return ($state === 'invoiced')
        ? lang('The quote has become an invoice; the invoice is where it goes on from here.')
        : lang('The quote cannot be moved to that status.');
}

/**
 * Move a quote to another status by hand.
 *
 * @param int    $quote_id
 * @param string $to       open | accepted | rejected | cancelled
 * @param int    $user_id
 * @param string|null $customer_note  What the customer wrote declining the
 *                         quote through its link ('' for nothing); null for
 *                         a move of staff
 * @return array ['success' => bool, 'error' => string]
 */
function erp_quote_set_status($quote_id, $to, $user_id, $customer_note = null)
{
    $quote = erp_quote($quote_id);

    if ($quote === null) {
        return array('success' => false, 'error' => lang('The quote could not be found.'));
    }

    $refusal = erp_quote_status_refusal($quote, $to);

    if ($refusal !== '') {
        return array('success' => false, 'error' => $refusal);
    }

    // Opening an expired quote again gives it the usual run from today.
    $valid_sql = '';
    if (($to === 'open') && ((string) $quote['valid_until'] < date('Y-m-d'))) {
        $valid_sql = ", valid_until = '" . escape(date('Y-m-d', strtotime('+' . (int) ERP_QUOTE_VALID_DAYS . ' days'))) . "'";
    }

    // An open quote again is announced again as its date comes near.
    if (($to === 'open') && waf_table_has_column('erp_quotes', 'expiry_notified_at')) {
        $valid_sql .= ", expiry_notified_at = 0";
    }

    // Guarded on the status and invoice the move was judged on: a move read
    // before the quote became an invoice (the guest link's acceptance, a
    // button pressed at the same moment) would otherwise write over
    // 'invoiced' and leave the quote invoiceable a second time. No row moved
    // means another request got there first; its refusal is read again.
    $written = db("UPDATE erp_quotes SET status = '" . escape($to) . "', invoice_id = IF('" . escape($to) . "' = 'open', 0, invoice_id),
            decided_by = '" . (($to === 'open') ? 0 : (int) $user_id) . "', decided_at = " . (($to === 'open') ? '0' : 'UNIX_TIMESTAMP()') . $valid_sql . ",
            updated_at = UNIX_TIMESTAMP()
        WHERE id = '" . (int) $quote['id'] . "'
            AND status = '" . escape((string) $quote['status']) . "'
            AND invoice_id = '" . (int) $quote['invoice_id'] . "'");

    if ($written === false) {
        return array('success' => false, 'error' => erp_db_error());
    }

    if (mysqli_affected_rows(db::$con) !== 1) {
        $now = erp_quote((int) $quote['id']);
        $refusal = is_array($now) ? erp_quote_status_refusal($now, $to) : '';

        return array('success' => false, 'error' => ($refusal !== '') ? $refusal : lang('The quote cannot be moved to that status.'));
    }

    if ($to === 'rejected') {
        erp_event_quote((int) $quote['id'], 'erp.quote.rejected', array(
            'answered_by' => ($customer_note !== null) ? 'customer' : 'staff',
            'note' => (string) $customer_note,
        ));

        return array('success' => true, 'error' => '');
    }

    $events = array(
        'open' => 'erp.quote.reopened',
        'accepted' => 'erp.quote.accepted',
        'cancelled' => 'erp.quote.cancelled',
    );
    erp_event_quote((int) $quote['id'], $events[$to]);

    return array('success' => true, 'error' => '');
}

/**
 * Why the quote cannot become an invoice draft now, or ''. An open, expired
 * or accepted quote can; an invoiced, rejected or cancelled one cannot.
 * Shared by the quote screen (erp_quote_to_invoice()) and the Workspace's
 * change card.
 *
 * @param array $quote  From erp_quote(): status, valid_until, invoice_status
 * @return string
 */
function erp_quote_invoice_refusal($quote)
{
    $state = erp_quote_state($quote);

    if (in_array($state, array('open', 'expired', 'accepted'), true)) {
        return '';
    }

    return ($state === 'invoiced')
        ? lang('The quote has already become an invoice.')
        : lang('A rejected or cancelled quote is not invoiced. Open it again first.');
}

/**
 * The invoice draft a quote becomes, as erp_invoice_draft_save() takes it:
 * dated today, due by the account's terms, at today's recorded rate (none
 * yet: the issue looks again), with the quote's lines and a note naming it.
 * Shared by erp_quote_to_invoice() and the API's rehearsal of it.
 *
 * @param array $quote    From erp_quote()
 * @param int   $user_id
 * @return array|null  Null when the quote's form cannot be read
 */
function erp_quote_invoice_data($quote, $user_id)
{
    $data = json_decode((string) $quote['form_data'], true);

    if (!is_array($data)) {
        return null;
    }

    $base = erp_base_currency();
    $data['direction'] = 'sales';
    $data['account_id'] = (int) $quote['account_id'];
    $data['issue_date'] = date('Y-m-d');
    $data['due_date'] = '';
    $data['series'] = defined('ERP_DEFAULT_SERIES') ? ERP_DEFAULT_SERIES : 'PGF';
    $data['created_by'] = (int) $user_id;
    $data['lines'] = erp_on_behalf_as_stored(erp_quote_lines_known(erp_quote_lines($quote))['lines']);
    $data['quote_id'] = (int) $quote['id'];

    if (strtoupper((string) $quote['currency']) !== $base) {
        $recorded = erp_fx_rate_for((string) $quote['currency'], date('Y-m-d'));
        $data['exchange_rate'] = is_array($recorded) ? $recorded['rate'] : 0;
        $data['exchange_rate_date'] = is_array($recorded) ? $recorded['rate_date'] : date('Y-m-d');
        $data['exchange_rate_source'] = is_array($recorded) ? $recorded['source'] : '';
    }

    // Printed on the invoice, so in the language the invoice is written in.
    $reference = erp_outsider_lang(erp_account_language($quote['account_id']), function () use ($quote) {
        return lang(array('string' => 'Quote {var:1}', 'vars' => (string) $quote['full_number']));
    });
    $data['notes'] = trim(trim((string) ($data['notes'] ?? '')) . "\n" . $reference);

    return $data;
}

/**
 * What the person who invoices a quote is told when the draft does not add
 * up to the quote: both totals, and that the quote's second tax was left out
 * because the settings no longer name one. Pure but for lang() and the
 * number format.
 *
 * @param array $quote        currency, grand_total, tax2_total
 * @param int   $grand_total  the draft's, minor units of the same currency
 * @param bool  $tax2_on      erp_tax2_enabled()
 * @return string  '' when the two are the same
 */
function erp_quote_invoice_differs($quote, $grand_total, $tax2_on)
{
    if ((int) $quote['grand_total'] === (int) $grand_total) {
        return '';
    }

    $currency = (string) $quote['currency'];
    $said = lang(array('string' => 'The invoice draft adds up to {var:1}, the quote to {var:2}. Check the draft before you issue it.',
        'vars' => array(erp_money_out_currency((int) $grand_total, $currency), erp_money_out_currency((int) $quote['grand_total'], $currency))));

    if (!$tax2_on && ((int) ($quote['tax2_total'] ?? 0) !== 0)) {
        $said .= ' ' . lang('The quote\'s second tax is not on the draft: Site Settings › Accounting › Documents no longer names a second tax.');
    }

    return $said;
}

/**
 * Turn the quote into an invoice draft at the prices quoted, dated today.
 *
 * A quote in another currency leaves the draft without a rate, so the rate
 * of the day the invoice is issued is used.
 *
 * @param int $quote_id
 * @param int $user_id
 * @return array ['success' => bool, 'invoice_id' => int, 'error' => string,
 *               'notice' => string, erp_quote_invoice_differs()]
 */
function erp_quote_to_invoice($quote_id, $user_id)
{
    $fail = function ($message) {
        erp_tx_rollback();
        return array('success' => false, 'invoice_id' => 0, 'error' => $message);
    };

    // The quote row is locked before its state is read, so two presses at
    // once (screen, API or Workspace) cannot both find it invoiceable and
    // make two drafts: the second waits, then reads it as invoiced.
    if (!erp_tx_begin()) {
        return array('success' => false, 'invoice_id' => 0, 'error' => erp_tx_error());
    }

    db("SELECT id FROM erp_quotes WHERE id = '" . (int) $quote_id . "' LIMIT 1 FOR UPDATE");

    $quote = erp_quote($quote_id);

    if ($quote === null) {
        return $fail(lang('The quote could not be found.'));
    }

    $refusal = erp_quote_invoice_refusal($quote);

    if ($refusal !== '') {
        return $fail($refusal);
    }

    $data = erp_quote_invoice_data($quote, $user_id);

    if (!is_array($data)) {
        return $fail(lang('The quote\'s lines could not be read.'));
    }

    $saved = erp_invoice_draft_save($data, 0);

    if (empty($saved['success'])) {
        return $fail((string) $saved['error']);
    }

    $marked = db("UPDATE erp_quotes SET status = 'invoiced', invoice_id = '" . (int) $saved['invoice_id'] . "',
            decided_by = IF(decided_at > 0, decided_by, '" . (int) $user_id . "'),
            decided_at = IF(decided_at > 0, decided_at, UNIX_TIMESTAMP()),
            updated_at = UNIX_TIMESTAMP()
        WHERE id = '" . (int) $quote['id'] . "'");

    if (($marked === false) || !erp_tx_commit()) {
        return $fail(lang('The invoice draft could not be saved.'));
    }

    erp_event_quote((int) $quote['id'], 'erp.quote.invoiced');

    $grand_total = (int) db("SELECT grand_total FROM erp_invoices WHERE id = '" . (int) $saved['invoice_id'] . "'");

    return array('success' => true, 'invoice_id' => (int) $saved['invoice_id'], 'error' => '',
        'notice' => erp_quote_invoice_differs($quote, $grand_total, erp_tax2_enabled()));
}

/**
 * The quote as the invoice template reads a document.
 *
 * @param array $quote  From erp_quote()
 * @return array  erp_invoice_document_data()'s $source
 */
function erp_quote_document_source($quote)
{
    $account = db_item("SELECT * FROM erp_accounts WHERE id = '" . (int) $quote['account_id'] . "' LIMIT 1");
    $account = is_array($account) ? $account : array();

    $row = array(
        'id' => (int) $quote['id'],
        'full_number' => (string) $quote['full_number'],
        'issue_date' => (string) $quote['issue_date'],
        'due_date' => (string) $quote['valid_until'],
        'doc_type' => 'proforma',
        'status' => 'issued',
        'direction' => 'sales',
        'order_id' => 0,
        'order_number' => '',
        'parent_invoice_id' => 0,
        'currency' => (string) $quote['currency'],
        'exchange_rate' => (float) $quote['exchange_rate'],
        'exchange_rate_date' => (string) ($quote['exchange_rate_date'] ?? $quote['issue_date']),
        'grand_total_base' => (int) $quote['grand_total_base'],
        'is_internet_sale' => 0,
        'payment_method' => '',
        'payment_date' => '0000-00-00',
        'shipment_date' => '0000-00-00',
        'carrier_title' => '',
        'carrier_vkn' => '',
        'web_address' => '',
        'notes' => (string) $quote['notes'],
        'supplier_invoice_no' => '',
        'supplier_invoice_date' => '0000-00-00',
        'subtotal' => (int) $quote['subtotal'],
        'discount_total' => (int) $quote['discount_total'],
        'shipping_total' => 0,
        'surcharge_total' => 0,
        'gift_card_total' => 0,
        'tax_total' => (int) $quote['tax_total'],
        'tax2_total' => (int) $quote['tax2_total'],
        'withholding_total' => (int) $quote['withholding_total'],
        'grand_total' => (int) $quote['grand_total'],
        // No copy of the account is kept on a quote: it is printed with the
        // account as it reads today.
        'account_title' => '',
        'live_title' => (string) ($account['title'] ?? ''),
        'live_is_person' => (int) ($account['is_person'] ?? 0),
        'live_tax_number' => (string) ($account['tax_number'] ?? ''),
        'live_tax_office' => (string) ($account['tax_office'] ?? ''),
        'live_address' => (string) ($account['address'] ?? ''),
        'live_district' => (string) ($account['district'] ?? ''),
        'live_city' => (string) ($account['city'] ?? ''),
        'live_state' => (string) ($account['state'] ?? ''),
        'live_country_code' => (string) ($account['country_code'] ?? ''),
        'live_postcode' => (string) ($account['postcode'] ?? ''),
        'live_email' => (string) ($account['email'] ?? ''),
        'live_phone' => (string) ($account['phone'] ?? ''),
    );

    return array(
        'invoice' => $row,
        'items' => erp_quote_lines($quote),
        'signature' => function_exists('erp_signature_document_block') ? erp_signature_document_block('quote', (int) $quote['id'], $quote) : array(),
        'title' => lang('QUOTE'),
        'label' => array(
            'invoice_no' => lang('Quote No'),
            'invoice_date' => lang('Quote Date'),
            'due_date' => lang('Valid until'),
        ),
    );
}

/**
 * The quote as a complete HTML document, in the store's invoice template
 * and the account's language.
 *
 * @param int $quote_id
 * @return string|false
 */
function erp_quote_html($quote_id)
{
    $quote = erp_quote($quote_id);

    if ($quote === null) {
        return false;
    }

    return erp_outsider_lang(erp_account_language($quote['account_id']), function () use ($quote) {
        $data = erp_invoice_document_data(0, erp_quote_document_source($quote));

        return ($data === false) ? false : erp_template_render(erp_invoice_template(), $data);
    });
}

/**
 * The quote's file name, without the extension.
 *
 * @param array $quote
 * @return string
 */
function erp_quote_file_name($quote)
{
    $name = preg_replace('/[^A-Za-z0-9._-]+/', '_', (string) $quote['full_number']);

    return (trim((string) $name, '_') !== '') ? $name : ('quote_' . (int) $quote['id']);
}

/**
 * The covering sentence of the quote's e-mail. The valid until day itself
 * counts, as in erp_quote_state(); a quote past it, accepted or not, is not
 * said to be valid still.
 *
 * @param array  $quote  From erp_quote(): valid_until
 * @param string $today  Y-m-d
 * @return string
 */
function erp_quote_mail_text($quote, $today)
{
    $until = (string) $quote['valid_until'];
    $date = erp_document_date($until);

    if (($until > '0000-00-00') && ($until < $today)) {
        return lang(array('string' => 'Please find our quote attached. It was valid until {var:1}.', 'vars' => $date));
    }

    return lang(array('string' => 'Please find our quote attached. It is valid until {var:1}.', 'vars' => $date));
}

/**
 * What a new e-mail of the quote starts with, in the account's language.
 *
 * @param array $quote
 * @return array ['to', 'subject', 'message']
 */
function erp_quote_mail_defaults($quote)
{
    $to = erp_mail_paper_recipient($quote['account_email'] ?? '', $quote['invoice_email'] ?? '');

    return erp_outsider_lang(erp_account_language($quote['account_id'] ?? 0), function () use ($quote, $to) {
        return array(
            'to' => $to,
            'subject' => ORGANIZATION_NAME . ' - ' . lang('Sales quote') . ' ' . (string) $quote['full_number'],
            'message' => erp_quote_mail_text($quote, date('Y-m-d')),
        );
    });
}

/**
 * Why the quote cannot be e-mailed now, whoever it would go to, or ''.
 *
 * @param array $quote
 * @return string
 */
function erp_quote_mail_refusal($quote)
{
    if (in_array(erp_quote_state($quote), array('cancelled', 'rejected'), true)) {
        return lang('A rejected or cancelled quote is not sent. Open it again first.');
    }

    if (!function_exists('erp_mail_ready') || !erp_mail_ready()) {
        return lang('Sending documents by e-mail comes with the software update; run the update to use it.');
    }

    return (function_exists('erp_reconciliation_sender') && (erp_reconciliation_sender() !== '')) ? '' : lang('The store has no e-mail address to send from. Set one in Site Settings › Ecommerce › Store.');
}

/**
 * E-mail the quote, with its PDF, and record it with the quote.
 *
 * @param int    $quote_id
 * @param string $to
 * @param string $subject
 * @param string $message
 * @param int    $user_id
 * @param string $link_url  A guest link to accept the quote by (erp_quote_link_url()), or ''
 * @return array ['success' => bool, 'error' => string]
 */
function erp_quote_mail_send($quote_id, $to, $subject, $message, $user_id, $link_url = '')
{
    $mail_id = 0;
    $fail = function ($message) use (&$mail_id) {
        if ($mail_id > 0) {
            erp_mail_settle($mail_id, false, '', $message);
        }
        return array('success' => false, 'error' => $message);
    };

    $quote = erp_quote($quote_id);

    if ($quote === null) {
        return $fail(lang('The quote could not be found.'));
    }

    $refusal = erp_quote_mail_refusal($quote);

    if ($refusal !== '') {
        return $fail($refusal);
    }

    $addresses = erp_mail_addresses($to);

    if ($addresses['error'] !== '') {
        return $fail($addresses['error']);
    }

    $defaults = erp_quote_mail_defaults($quote);
    $subject = (trim((string) $subject) !== '') ? mb_substr(trim((string) $subject), 0, 255) : $defaults['subject'];
    $message = (trim((string) $message) !== '') ? mb_substr(trim((string) $message), 0, 5000) : $defaults['message'];
    $sender = erp_reconciliation_sender();

    $mail_id = erp_mail_record('quote', (int) $quote['id'], 'manual', implode(', ', $addresses['addresses']), $subject, $message, $user_id);

    $html = erp_quote_html((int) $quote['id']);
    $pdf = ($html !== false) ? erp_invoice_pdf($html) : false;

    if ($pdf === false) {
        return $fail(lang('The PDF library is not installed.'));
    }

    $file = erp_quote_file_name($quote) . '.pdf';
    $language = erp_account_language($quote['account_id']);

    // The page the link opens speaks the mail's language too.
    if ($link_url !== '') {
        $link_url = erp_quote_link_for_account($link_url, (int) $quote['account_id']);
    }

    $body = erp_outsider_lang($language, function () use ($quote, $message, $sender, $link_url) {
        return erp_quote_mail_html($quote, $message, $sender, $link_url);
    });
    $sent = email(array(
        'to' => $addresses['addresses'],
        'from_name' => ORGANIZATION_NAME,
        'from_email_address' => $sender,
        'reply_to' => $sender,
        'subject' => $subject,
        'format' => 'html',
        'body' => $body,
        'type' => 'system',
        'attachments' => array(
            array('name' => $file, 'content' => $pdf, 'type' => 'application/pdf'),
        ),
    ));

    if (!$sent) {
        $error = pg_mail_failure_sentence(lang('The e-mail could not be sent.'));
        erp_mail_settle($mail_id, false, $file, $error);
        return array('success' => false, 'error' => $error);
    }

    erp_mail_settle($mail_id, true, $file, '');

    log_activity(lang(array(
        'string' => 'erp quote {var:1} was e-mailed to {var:2}',
        'vars' => array((string) $quote['full_number'], implode(', ', $addresses['addresses'])),
    )), (string) ($_SESSION['sessionusername'] ?? ''));

    return array('success' => true, 'error' => '');
}

/**
 * The e-mail itself: the covering text and the quote's figures.
 *
 * @param array  $quote
 * @param string $message
 * @param string $sender
 * @param string $link_url  The guest link, or ''
 * @return string
 */
function erp_quote_mail_html($quote, $message, $sender, $link_url = '')
{
    $paragraph = 'font-size: 14px; margin: 0 0 12px 0;';
    $cell = 'font-size: 14px; padding: 4px 16px 4px 0; vertical-align: top;';
    $title = trim((string) ($quote['account_title'] ?? ''));

    $rows = array(
        array(lang('Sales quote'), (string) $quote['full_number']),
        array(lang('Date'), erp_document_date($quote['issue_date'])),
        array(lang('Valid until'), erp_document_date($quote['valid_until'])),
    );

    // As on the attached paper: the part of the total passed on.
    $on_behalf = erp_on_behalf_sums(erp_quote_lines($quote));

    if ($on_behalf['count'] > 0) {
        $rows[] = array(lang('Paid on the customer\'s behalf'), erp_money_out_currency($on_behalf['on_behalf'], (string) $quote['currency']));
    }

    $rows[] = array(lang('Total'), erp_money_out_currency((int) $quote['grand_total'], (string) $quote['currency']));

    $output_rows = '';
    foreach ($rows as $row) {
        $output_rows .= '<tr><td style="' . $cell . ' color: #666666;">' . h($row[0]) . '</td><td style="' . $cell . ' font-weight: bold;">' . h($row[1]) . '</td></tr>';
    }

    return '<!DOCTYPE html>
<html>
<head>
<meta charset="utf-8">
<title>' . h(lang('Sales quote')) . '</title>
</head>
<body style="font-family: Arial, Helvetica, sans-serif; color: #222222; background: #ffffff; margin: 0; padding: 20px;">
    <div style="max-width: 640px; margin: 0 auto;">
        <h2 style="font-size: 18px; margin: 0 0 16px 0;">' . h(ORGANIZATION_NAME) . ' &middot; ' . h(lang('Sales quote')) . ' ' . h((string) $quote['full_number']) . '</h2>
        ' . (($title !== '') ? '<p style="' . $paragraph . '">' . h(lang(array('string' => 'Dear {var:1},', 'vars' => $title))) . '</p>' : '') . '
        <p style="' . $paragraph . '">' . nl2br(h(trim((string) $message))) . '</p>
        <table style="border-collapse: collapse; margin: 8px 0 16px 0;">' . $output_rows . '</table>
        ' . (($link_url !== '') ? '<p style="' . $paragraph . '"><a href="' . h($link_url) . '" style="color: #0d6efd;">' . h(lang('Read the quote and accept it online')) . '</a></p>' : '') . '
        <p style="' . $paragraph . '">' . h(lang('If you have a question about this quote, simply reply to this e-mail.')) . '</p>
        <p style="' . $paragraph . '">' . h(ORGANIZATION_NAME) . (($sender !== '') ? '<br>' . h($sender) : '') . '</p>
    </div>
</body>
</html>';
}

/**
 * Text as a search compares it: without case or accents, and with I, İ, ı and
 * i as one letter.
 *
 * @param string $text
 * @return string
 */
function erp_quote_search_plain($text)
{
    return pg_list_search_bare(pg_list_search_fold($text));
}

/**
 * Whether a word stands in the text of one of a quote's lines. Only the
 * descriptions are read: not the names the stored JSON gives its values
 * ("unit_price"), nor its numbers. Pure.
 *
 * @param mixed  $line_data erp_quotes.line_data
 * @param string $term
 * @return bool
 */
function erp_quote_search_line_has($line_data, $term)
{
    $lines = json_decode((string) $line_data, true);
    $term = erp_quote_search_plain($term);

    if (!is_array($lines) || ($term === '')) {
        return false;
    }

    foreach ($lines as $line) {
        $text = is_array($line) ? ($line['description'] ?? null) : null;

        if (is_string($text) && (strpos(erp_quote_search_plain($text), $term) !== false)) {
            return true;
        }
    }

    return false;
}

/**
 * The quotes whose stored lines may hold a word (alias q), for
 * erp_quote_search_line_has() to decide: the word as the JSON writes it, with
 * its slashes escaped or not, or a row that writes letters as \u codes.
 *
 * @param string      $term
 * @param string|null $turkish as pg_list_search_where() takes it
 * @return array array('sql', 'params')
 */
function erp_quote_search_line_where($term, $turkish = null)
{
    $parts = array('q.line_data LIKE ?');
    $params = array(pg_list_like_pattern('\\u'));

    foreach (array_unique(array(
        substr((string) json_encode((string) $term, JSON_UNESCAPED_UNICODE), 1, -1),
        substr((string) json_encode((string) $term, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), 1, -1),
    )) as $written) {
        $where = pg_list_search_where(array($written), array('q.line_data'), array(), $turkish);
        $parts[] = $where['sql'];
        $params = array_merge($params, $where['params']);
    }

    return array('sql' => '(' . implode(' OR ', $parts) . ')', 'params' => $params);
}

/**
 * The quotes with a word in the text of their lines, read a part at a time.
 *
 * @param string      $term
 * @param string|null $turkish as pg_list_search_where() takes it
 * @return int[]
 */
function erp_quote_search_line_ids($term, $turkish = null)
{
    $where = erp_quote_search_line_where($term, $turkish);
    $condition = pg_db_bind($where['sql'], $where['params'], 'escape');
    $ids = array();
    $last = 0;
    $size = 2000;

    do {
        $rows = (array) db_items("SELECT q.id, q.line_data FROM erp_quotes q
            WHERE q.id > " . $last . " AND " . $condition . "
            ORDER BY q.id
            LIMIT " . $size);

        foreach ($rows as $row) {
            $last = (int) $row['id'];

            if (erp_quote_search_line_has($row['line_data'], $term)) {
                $ids[] = $last;
            }
        }
    } while (count($rows) === $size);

    return $ids;
}

/**
 * The condition of a search box over every quote (alias q), its words read as
 * the invoice register reads them (erp_document_search_where()): in the quote
 * itself, in its lines, in its account or in the number of its invoice.
 *
 * @param string        $search   erp_invoice_search_text()
 * @param string|null   $turkish  as pg_list_search_where() takes it
 * @param callable|null $line_ids the quotes with a word in their lines; null
 *                                asks the database
 * @return array array('sql' => '' without a word, 'params')
 */
function erp_quote_search_where($search, $turkish = null, $line_ids = null)
{
    return erp_document_search_where($search, function ($term) use ($turkish, $line_ids) {
        $own = pg_list_search_where(array($term), array(
            'q.full_number',
            'q.notes',
            array('expr' => 'q.grand_total', 'term' => 'erp_invoice_search_amount'),
            array('expr' => 'q.grand_total_base', 'term' => 'erp_invoice_search_amount'),
            array('expr' => 'q.tax_total', 'term' => 'erp_invoice_search_amount'),
            array('expr' => 'q.issue_date', 'term' => 'erp_invoice_search_date'),
            array('expr' => 'q.valid_until', 'term' => 'erp_invoice_search_date'),
        ), array(), $turkish);
        $account = erp_document_search_account_where($term, $turkish);
        $invoice = pg_list_search_where(array($term), array('si.full_number'), array(), $turkish);
        $ids = ($line_ids === null) ? erp_quote_search_line_ids($term, $turkish) : call_user_func($line_ids, $term);

        return array(
            'sql' => '(' . $own['sql']
                . ' OR q.id IN (' . ($ids ? implode(', ', array_map('intval', $ids)) : '0') . ')'
                . ' OR q.account_id IN (' . $account['sql'] . ')'
                . ' OR q.invoice_id IN (SELECT si.id FROM erp_invoices si WHERE ' . $invoice['sql'] . '))',
            'params' => array_merge($own['params'], $account['params'], $invoice['params']),
        );
    });
}

/**
 * erp_quote_search_where() with its values in place, for the list of quotes
 * and the Workspace's # list.
 *
 * @param string      $search  the search box
 * @param string|null $turkish as pg_list_search_where() takes it
 * @return string '' without a word
 */
function erp_quote_search_sql($search, $turkish = null)
{
    $where = erp_quote_search_where(erp_invoice_search_text($search), $turkish);

    return ($where['sql'] === '') ? '' : (string) pg_db_bind($where['sql'], $where['params'], 'escape');
}

/**
 * The quotes for the list, newest first.
 *
 * @param array $filters  state (a key of erp_quote_statuses(), or ''), search, account_id, limit
 * @return array
 */
function erp_quote_rows($filters = array())
{
    if (!erp_quotes_ready()) {
        return array();
    }

    $today = escape(date('Y-m-d'));
    $where = array('1 = 1');
    $state = (string) ($filters['state'] ?? '');

    if ($state === 'open') {
        $where[] = "q.status = 'open' AND (q.valid_until = '0000-00-00' OR q.valid_until >= '" . $today . "')";
    } elseif ($state === 'expired') {
        $where[] = "q.status = 'open' AND q.valid_until > '0000-00-00' AND q.valid_until < '" . $today . "'";
    } elseif ($state === 'accepted') {
        $where[] = "(q.status = 'accepted' OR (q.status = 'invoiced' AND (i.id IS NULL OR i.status = 'cancelled')))";
    } elseif ($state === 'invoiced') {
        $where[] = "q.status = 'invoiced' AND i.id IS NOT NULL AND i.status <> 'cancelled'";
    } elseif (in_array($state, array('rejected', 'cancelled'), true)) {
        $where[] = "q.status = '" . escape($state) . "'";
    }

    if ((int) ($filters['account_id'] ?? 0) > 0) {
        $where[] = "q.account_id = '" . (int) $filters['account_id'] . "'";
    }

    $search_sql = erp_quote_search_sql((string) ($filters['search'] ?? ''));
    if ($search_sql !== '') {
        $where[] = $search_sql;
    }

    // signed: 1 when the customer signed the quote (8.58); one signature per
    // quote (uniq_doc), so the join adds no rows.
    $signed = (function_exists('erp_signatures_ready') && erp_signatures_ready());

    $rows = (array) db_items("SELECT q.id, q.full_number, q.account_id, q.issue_date, q.valid_until, q.currency, q.grand_total,
            q.status, q.invoice_id, a.title AS account_title,
            i.status AS invoice_status, i.full_number AS invoice_number,
            " . ($signed ? "(s.id IS NOT NULL)" : "0") . " AS signed
        FROM erp_quotes q
        LEFT JOIN erp_accounts a ON a.id = q.account_id
        LEFT JOIN erp_invoices i ON i.id = q.invoice_id"
        . ($signed ? "
        LEFT JOIN erp_signatures s ON s.doc_type = 'quote' AND s.doc_id = q.id" : "") . "
        WHERE " . implode(' AND ', $where) . "
        ORDER BY q.id DESC
        LIMIT " . max(1, min(1000, (int) ($filters['limit'] ?? 300))));

    // signed_changed: 1 when the quote was changed after it was signed, so
    // the total beside the mark is not the one the customer signed.
    $signed_ids = array();

    foreach ($rows as $index => $row) {
        $rows[$index]['signed_changed'] = 0;

        if (!empty($row['signed'])) {
            $signed_ids[(int) $row['id']] = $index;
        }
    }

    if (!empty($signed_ids)) {
        foreach ((array) db_items("SELECT q.*, s.document_hash FROM erp_quotes q
            INNER JOIN erp_signatures s ON s.doc_type = 'quote' AND s.doc_id = q.id
            WHERE q.id IN (" . implode(', ', array_keys($signed_ids)) . ")") as $quote) {
            $rows[$signed_ids[(int) $quote['id']]]['signed_changed'] = (erp_signature_document_matches($quote, $quote) === false) ? 1 : 0;
        }
    }

    return $rows;
}

/**
 * The pen beside a signed quote's status; a quote changed after it was
 * signed says so.
 *
 * @param bool $changed
 * @return string HTML
 */
function erp_quote_signed_mark($changed)
{
    $label = h($changed ? lang('Changed after it was signed') : lang('Signed'));

    return ' <i class="bi bi-pen ' . ($changed ? 'fg-warning' : 'fg-success') . ' fs-md align-middle" title="' . $label . '" aria-hidden="true"></i><span class="visually-hidden">' . $label . '</span>';
}

/**
 * How many quotes are open and still running.
 *
 * @param int $account_id  Only this account's quotes; 0 for all
 * @return int
 */
function erp_quote_open_count($account_id = 0)
{
    if (!erp_quotes_ready()) {
        return 0;
    }

    return (int) db_value("SELECT COUNT(*) FROM erp_quotes WHERE status = 'open' AND (valid_until = '0000-00-00' OR valid_until >= '" . escape(date('Y-m-d')) . "')"
        . (((int) $account_id > 0) ? " AND account_id = '" . (int) $account_id . "'" : ''));
}

/**
 * How many open quotes run out within the next days, today included.
 *
 * @param int $days
 * @return int
 */
function erp_quote_expiring_count($days = 7)
{
    if (!erp_quotes_ready()) {
        return 0;
    }

    list($today, $last) = erp_quote_expiry_window(date('Y-m-d'), $days);

    return (int) db_value("SELECT COUNT(*) FROM erp_quotes WHERE status = 'open' AND valid_until BETWEEN '" . escape($today) . "' AND '" . escape($last) . "'");
}

/**
 * The days a quote about to run out is looked for in: today and the days
 * ahead, both ends included. Shared by the dashboard count and the bell.
 *
 * @param string $today Y-m-d
 * @param int    $days
 * @return array [first day, last day], Y-m-d
 */
function erp_quote_expiry_window($today, $days)
{
    return array($today, date('Y-m-d', strtotime($today . ' +' . max(0, (int) $days) . ' days')));
}

/**
 * The Workspace follow-up an open quote about to run out becomes, as
 * ws_followup_task_open() takes it: tagged with the quote, for the person
 * who made it, due on its last day until 23:59 (the quote is valid through
 * it) and reminded that day at the Workspace's reminder time. One that is
 * already past that time on its last day is reminded at once. The title
 * names the quote by its number, never its account: whoever sees the task
 * without the ERP right reads the tag only by kind and number.
 *
 * @param array  $quote      id, full_number, valid_until, created_by
 * @param int    $channel_id the customer's channel, 0 for none
 * @param string $day_time   H:MM, the day's reminder time
 * @return array|null null when there is nobody to open it as or no date
 */
function erp_quote_followup_input($quote, $channel_id, $day_time)
{
    $id = (int) ($quote['id'] ?? 0);
    $created_by = (int) ($quote['created_by'] ?? 0);
    $valid_until = (string) ($quote['valid_until'] ?? '');

    if (($id <= 0) || ($created_by <= 0) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $valid_until) || ($valid_until === '0000-00-00')) {
        return null;
    }

    $number = trim((string) ($quote['full_number'] ?? ''));
    $parts = array_map('intval', explode(':', (string) $day_time) + array(0, 0));

    return array(
        'title'          => lang(array('string' => 'Sales quote {var:1} runs out', 'vars' => array(($number !== '') ? $number : '#' . $id))),
        'refs'           => array(array('type' => 'erp_quote', 'id' => $id)),
        'channel_id'     => max(0, (int) $channel_id),
        'assignees'      => array($created_by),
        'due_date'       => $valid_until,
        'due_time'       => '23:59',
        'remind_minutes' => max(0, (23 * 60 + 59) - ($parts[0] * 60 + $parts[1])),
    );
}
