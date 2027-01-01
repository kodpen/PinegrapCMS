<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * ERP - the audit trail as its reader may see it.
 *
 * The audit trail shows a document's amounts to who may open that kind of
 * document. For any other reader the line stays: who, when and what kind of
 * document. Its amount, the till's or the bank's name and a text that repeats
 * them are left out. It is decided when a line is read, so it holds for every
 * line, whenever it was written.
 *
 * An event line has its record's kind beside it. A log line is only words, so
 * it is compared with the sentences the ERP writes, in every language the
 * software ships: one of the open list is shown as it is, one of the closed
 * list and any other gives way to a neutral line. No text is shown with a
 * piece cut out.
 *
 * Loaded by includes/erp/audit.php where the trail is read.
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
 * The kinds of record every reader of the trail may open. Receipts are
 * cash-gated, and a kind that is not named here counts as closed.
 *
 * @return string[]
 */
function erp_audit_open_types()
{
    return array_values(array_diff(array_keys(erp_audit_object_types()), array('receipt')));
}

/**
 * The log sentences that name no amount and no till of a cash-gated document.
 *
 * @return array  English sentence => the patterns of its {var:N} where they
 *                are narrower than any text
 */
function erp_audit_open_sentence_keys()
{
    return array(
        'a change of erp quote ({var:1}) was asked for through its guest link' => array(),
        'A list of hours was attached to invoice {var:1}' => array(),
        'A new link was made for the accountant pack of {var:1}.' => array(),
        'A public address was made for the PDF of invoice {var:1}.' => array(),
        'access denied to erp' => array(),
        'access denied to erp audit trail' => array(),
        'Accountant pack for {var:1} built with the documents.' => array(),
        'Accountant pack for {var:1} built without the documents.' => array(),
        'Accountant pack for {var:1} downloaded by link.' => array(),
        'Accountant pack for {var:1} downloaded.' => array(),
        'Accountant pack for {var:1} sent to {var:2}.' => array(),
        'Accountant {var:1} no longer has access to the accounting.' => array(),
        'Accountant {var:1} was invited.' => array(),
        'contact #{var:1} was linked to erp account #{var:2}' => array(),
        'contact #{var:1} was unlinked from erp account #{var:2}' => array(),
        'daily ERP job marked {var:1} issued invoice(s) of 0 as paid' => array(),
        'ERP account #{var:1} ({var:2}) was changed through the API: {var:3}.' => array(),
        'ERP account #{var:1} ({var:2}) was opened through the API.' => array(),
        'erp account ({var:1}) was aligned with {var:2}: {var:3}' => array(),
        'erp account ({var:1}) was changed' => array(),
        'erp account ({var:1}) was created' => array(),
        'erp account ({var:1}) was opened from a document form' => array(),
        'erp account ({var:1}) was opened under the name GİB registers for its tax number instead of {var:2}' => array(),
        'erp account ({var:1}) was sent to {var:2}' => array(),
        'erp account ({var:1}) was taken in from {var:2}' => array(),
        'erp account ({var:1}): an exchange difference written while a deposit was held was taken back ({var:2})' => array(),
        'erp account ({var:1}): the exchange difference left at a zero balance was written ({var:2})' => array(),
        'erp account sync handled in bulk ({var:1}: {var:2} done, {var:3} failed)' => array(),
        'ERP accounting rules changed: VAT withheld on sales {var:1}; exemption code for zero-rated lines {var:2}.' => array(),
        'erp accounts were imported from CSV ({var:1} created, {var:2} updated, {var:3} unchanged, {var:4} skipped, {var:5} failed)' => array(),
        'erp accounts were opened for {var:1} contact(s) with orders' => array(),
        'erp allocation was removed from invoice ({var:1})' => array(),
        'erp allocation was removed from payment (#{var:1})' => array(),
        'erp allocation was removed from receipt (#{var:1})' => array(),
        'erp audit trail was exported' => array(),
        'erp automatic receipt settings were changed' => array(),
        'erp bank statement (#{var:1}) was deleted' => array(),
        'erp bank statement (#{var:1}) was taken in' => array(),
        'erp bank statement (#{var:1}): the match of line #{var:2} was undone' => array(),
        'erp bank statement (#{var:1}): {var:2} line(s) matched to the books' => array(2 => '\d+'),
        'erp bank statement (#{var:1}): {var:2} suggested line(s) recorded' => array(2 => '\d+'),
        'ERP books locked up to {var:1} (was {var:2}).' => array(),
        'ERP books start day removed (was {var:1}).' => array(),
        'ERP books start on {var:1} (was {var:2}).' => array(),
        'ERP cheque or note #{var:1} was marked {var:2} through the API.' => array(2 => '[^\d():]{1,40}'),
        'ERP cheque or note #{var:1} was recorded through the API.' => array(),
        'erp cheque or note (#{var:1}) was marked {var:2}' => array(2 => '[^\d():]{1,40}'),
        'erp cheque or note (#{var:1}) was recorded' => array(),
        'erp delivery note ({var:1}) was cancelled' => array(),
        'erp delivery note ({var:1}) was created' => array(),
        'erp delivery note ({var:1}) was invoiced' => array(),
        'erp delivery note template was changed' => array(),
        'erp delivery note template was reset' => array(),
        'ERP delivery note {var:1} was cancelled through the API.' => array(),
        'ERP delivery note {var:1} was created through the API.' => array(),
        'ERP delivery note {var:1} was invoiced through the API.' => array(),
        'erp document ({var:1}) was cancelled' => array(),
        'erp e-documents handled in bulk ({var:1}: {var:2} done, {var:3} failed)' => array(),
        'erp e-fatura thresholds were changed' => array(),
        'ERP expense #{var:1} was cancelled through the API: {var:2}' => array(),
        'ERP expense #{var:1} was changed through the API.' => array(),
        'ERP expense #{var:1} was paid through the API.' => array(),
        'ERP expense #{var:1} was recorded through the API.' => array(),
        'erp expense categories were saved' => array(),
        'erp expense receipt was replaced' => array(),
        'erp expense repeat till was changed' => array(),
        'erp expense repeat was started' => array(),
        'erp expense repeat was stopped' => array(),
        'erp expense was cancelled' => array(),
        'erp expense was changed' => array(),
        'erp expense was paid' => array(),
        'erp expense was recorded' => array(),
        'erp export ({var:1}) was made with {var:2} record(s)' => array(),
        'ERP fiscal year starts on {var:1} (was {var:2}).' => array(),
        'erp invoice ({var:1}) took its order\'s ship date: {var:2} instead of {var:3}' => array(),
        'erp invoice ({var:1}) was created' => array(),
        'erp invoice ({var:1}) was handed to GİB through {var:2}' => array(),
        'erp invoice ({var:1}) was moved from {var:2} to {var:3} before it went to the provider' => array(),
        'erp invoice ({var:1}) was sent to {var:2} as an e-document' => array(),
        'erp invoice ({var:1}) was set to repeat' => array(),
        'erp invoice ({var:1}) was stopped repeating' => array(),
        'erp invoice ({var:1}) was taken back at {var:2}' => array(),
        'erp invoice ({var:1}): the buyer was completed on the account card and on the document copy ({var:2})' => array(),
        'ERP invoice draft #{var:1} was changed through the API.' => array(),
        'ERP invoice draft #{var:1} was deleted through the API.' => array(),
        'ERP invoice draft #{var:1} was written through the API.' => array(),
        'erp invoice draft ({var:1}) was deleted' => array(),
        'erp invoice draft ({var:1}) was saved' => array(),
        'erp invoice for cancelled order ({var:1}) was cancelled' => array(),
        'erp invoice template was changed' => array(),
        'erp invoice template was reset' => array(),
        'ERP invoice {var:1} was cancelled through the API.' => array(),
        'erp invoice {var:1} was e-mailed to {var:2}' => array(),
        'ERP invoice {var:1} was e-mailed to {var:2} through the API.' => array(),
        'ERP invoice {var:1} was issued from order #{var:2} through the API.' => array(),
        'ERP invoice {var:1} was issued through the API.' => array(),
        'ERP invoice {var:1} was set to repeat through the API.' => array(),
        'erp late payment fee draft (#{var:1}) was written for account #{var:2}' => array(),
        'erp late payment fee terms were changed' => array(),
        'erp limit for closing a small remainder was changed from {var:1} to {var:2}' => array(),
        'erp minimum stock of product ({var:1}) was changed from {var:2} to {var:3}' => array(),
        'ERP minimum stock was changed through the API for {var:1} product(s).' => array(),
        'erp next number of the series {var:1} was set to {var:2}' => array(),
        'erp opening balance of account #{var:1} ({var:2}) in {var:3} line(s) was moved from {var:4} to {var:5}' => array(),
        'erp opening balance of account #{var:1} ({var:2}) was changed from {var:3} to {var:4}' => array(),
        'erp opening balance of account #{var:1} ({var:2}) was entered in {var:3} line(s): {var:4}, dated {var:5}' => array(),
        'erp opening balances were entered for {var:1} account(s), dated {var:2}' => array(),
        'erp opening costs were changed for {var:1} product(s)' => array(),
        'erp overdue reminders for ({var:1}) were put off until {var:2}' => array(),
        'erp overdue reminders for ({var:1}) were resumed' => array(),
        'erp payment (#{var:1}) was allocated to {var:2} invoice(s)' => array(2 => '\d+'),
        'erp payment (#{var:1}) was cancelled' => array(),
        'erp payment {var:1} was e-mailed to {var:2}' => array(),
        'erp payment was recorded' => array(),
        'ERP period lock lifted (was {var:1}).' => array(),
        'erp price list of account ({var:1}) was changed' => array(),
        'erp price of product ({var:1}) for account ({var:2}) was changed: {var:3} from "{var:4}" to "{var:5}"' => array(),
        'erp product ({var:1}) was taken off the price list of account ({var:2})' => array(),
        'erp profitability settings were saved' => array(),
        'erp purchase order ({var:1}) was cancelled' => array(),
        'erp purchase order ({var:1}) was changed' => array(),
        'erp purchase order ({var:1}) was created' => array(),
        'erp purchase order ({var:1}) was marked sent' => array(),
        'erp purchase order ({var:1}) was opened again' => array(),
        'erp purchase order ({var:1}) was turned into a purchase invoice draft' => array(),
        'ERP purchase order {var:1} was changed through the API.' => array(),
        'erp purchase order {var:1} was e-mailed to {var:2}' => array(),
        'ERP purchase order {var:1} was e-mailed to {var:2} through the API.' => array(),
        'ERP purchase order {var:1} was marked {var:2} through the API.' => array(),
        'ERP purchase order {var:1} was turned into purchase invoice draft #{var:2} through the API.' => array(),
        'ERP purchase order {var:1} was written through the API.' => array(),
        'erp quote ({var:1}) got a new guest link' => array(),
        'erp quote ({var:1}) guest link was revoked' => array(),
        'erp quote ({var:1}) was changed' => array(),
        'erp quote ({var:1}) was created' => array(),
        'erp quote ({var:1}) was declined through its guest link' => array(),
        'erp quote ({var:1}) was marked {var:2}' => array(),
        'erp quote ({var:1}) was signed by {var:2}' => array(),
        'erp quote ({var:1}) was signed by {var:2} through its guest link' => array(),
        'erp quote ({var:1}) was turned into an invoice draft' => array(),
        'erp quote template ({var:1}) was deleted' => array(),
        'erp quote template ({var:1}) was saved' => array(),
        'ERP quote template {var:1} was deleted through the API.' => array(),
        'ERP quote template {var:1} was saved through the API.' => array(),
        'ERP quote {var:1} was changed through the API.' => array(),
        'erp quote {var:1} was e-mailed to {var:2}' => array(),
        'ERP quote {var:1} was e-mailed to {var:2} through the API.' => array(),
        'ERP quote {var:1} was marked {var:2} through the API.' => array(),
        'ERP quote {var:1} was turned into invoice draft #{var:2} through the API.' => array(),
        'ERP quote {var:1} was written through the API.' => array(),
        'ERP receipt #{var:1} for account #{var:2} was recorded through the API.' => array(),
        'erp receipt (#{var:1}) was allocated to {var:2} invoice(s)' => array(2 => '\d+'),
        'erp receipt (#{var:1}) was cancelled' => array(),
        'erp receipt (#{var:1}) was tied to order ({var:2})' => array(2 => '[0-9A-Za-z_-]+'),
        'erp receipt {var:1} was e-mailed to {var:2}' => array(),
        'ERP receipt {var:1} was e-mailed to {var:2} through the API.' => array(),
        'erp receipt was recorded' => array(),
        'erp reconciliation letter for account ({var:1}) was e-mailed to {var:2}' => array(),
        'erp reconciliation letter template was changed' => array(),
        'erp reconciliation letter template was reset' => array(),
        'erp remainder of {var:1} on invoice ({var:2}) was closed and given up' => array(),
        'erp remainder of {var:1} on invoice ({var:2}) was taken back; the invoice is open again' => array(),
        'erp return ({var:1}) was created' => array(),
        'ERP return {var:1} was raised against invoice {var:2} through the API.' => array(),
        'erp make ({var:1}) was saved' => array(),
        'erp make ({var:1}) was undone' => array(),
        'ERP make #{var:1} was saved through the API.' => array(),
        'ERP make #{var:1} was undone through the API.' => array(),
        'ERP stock count #{var:1} was started through the API.' => array(),
        'erp stock count (#{var:1}) was started' => array(),
        'erp stock count ({var:1}) was applied: {var:2} of {var:3} product(s) changed' => array(),
        'erp stock count ({var:1}) was cancelled' => array(),
        'ERP stock count {var:1} was applied through the API: {var:2} of {var:3} product(s) changed.' => array(),
        'ERP stock count {var:1} was cancelled through the API.' => array(),
        'ERP stock count {var:1} was changed through the API: {var:2} item(s).' => array(),
        'erp stock planning settings were changed' => array(),
        'erp transfer was recorded' => array(),
        'Marked as invoiced outside Pinegrap: {var:1}' => array(),
        'No longer marked as invoiced outside Pinegrap: {var:1}' => array(),
        'Order (#{var:1}) could not be invoiced automatically: {var:2}' => array(),
        'Order (#{var:1}) waits for its payment: the money was not taken at the counter.' => array(),
        'Order (#{var:1}) was invoiced automatically once it was paid: {var:2}.' => array(),
        'Order (#{var:1}) was invoiced automatically once it was shipped: {var:2}.' => array(),
        'Repeating ERP invoice #{var:1} was stopped through the API.' => array(),
        'The accountant invitation was sent again to {var:1}.' => array(),
        'The accountant pack for {var:1} - {var:2} could not be built: {var:3}' => array(),
        'The accountant pack for {var:1} - {var:2} was built but not sent: {var:3}' => array(),
        'The daily stock record could not be written; the next run tries again.' => array(),
        'The e-document of ERP invoice {var:1} was handed to GİB through the API.' => array(),
        'The e-document of ERP invoice {var:1} was sent through the API.' => array(),
        'The list of hours was taken off invoice {var:1}' => array(),
        'The list of hours was taken off invoice {var:1}: {var:2}' => array(),
        'The marketplace deductions could not be read; the next run tries again.' => array(),
        'The order profit could not be written; the next run tries again.' => array(),
        'The payment fee of order #{var:1} ({var:2} minor units of {var:3}) could not be converted into {var:4}: no exchange rate. The typed rate stays.' => array(),
        'The public address of the PDF of invoice {var:1} was taken back.' => array(),
        'The receipt of ERP expense #{var:1} was kept through the API.' => array(),
        'The receipt of ERP expense #{var:1} was replaced through the API.' => array(),
    );
}

/**
 * The log sentences that name an amount or a till of a cash-gated document,
 * or repeat words that may.
 *
 * @return array  English sentence => the kind its neutral line names
 */
function erp_audit_closed_sentence_keys()
{
    return array(
        'erp movement (#{var:1}): {var:2} is no longer marked as a deposit' => 'receipt',
        'erp movement (#{var:1}): {var:2} of the deposit was given back, movement #{var:3}' => 'receipt',
        'erp movement (#{var:1}): {var:2} of the deposit was set against invoice ({var:3})' => 'receipt',
        'erp movement (#{var:1}): {var:2} was marked as a deposit to be given back' => 'receipt',
        'erp payment (#{var:1}): {var:2} on invoice ({var:3}) was freed after a return and is unallocated' => 'receipt',
        'erp payment (#{var:1}): {var:2} was given in cash for {var:3} (cash rounding)' => 'receipt',
        'ERP receipt #{var:1} was cancelled through the API: {var:2}' => 'receipt',
        'erp receipt (#{var:1}): {var:2} on invoice ({var:3}) was freed after a return and is unallocated' => 'receipt',
        'erp receipt (#{var:1}): {var:2} was taken in cash for {var:3} (cash rounding)' => 'receipt',
        'erp receipt (#{var:1}): {var:2} was taken off invoice ({var:3}), as it went back with order #{var:4}' => 'receipt',
        'erp till ({var:1}) was changed' => 'till',
        'erp till ({var:1}) was deleted' => 'till',
        'erp till ({var:1}) was opened' => 'till',
        'ERP transfer #{var:1} from {var:2} to {var:3} was recorded through the API.' => 'till',
        'Money of order (#{var:1}) went back to the buyer, but it could not be taken out of the till automatically: {var:2}' => 'receipt',
        'Money of order (#{var:1}) went back to the buyer: {var:2} was taken out of {var:3} automatically, payment #{var:4}.' => 'receipt',
        'Order (#{var:1}) was paid, but its receipt could not be written automatically: {var:2}' => 'receipt',
        'Order (#{var:1}) was paid: receipt #{var:2} was written into {var:3} automatically.' => 'receipt',
        'Receipt #{var:1} could not be tied to the invoice of its order: {var:2}' => 'receipt',
        'The money of the returned invoice ({var:1}) could not be moved to the order\'s new invoice: {var:2}' => 'receipt',
    );
}

/**
 * What stands in the place of a text the reader is not shown.
 *
 * @param string $kind  receipt, till or ''
 * @return string
 */
function erp_audit_neutral_line($kind)
{
    if ($kind === 'receipt') {
        return lang('Receipt or payment: what this line says is shown to those who may open it.');
    }

    if ($kind === 'till') {
        return lang('Till or bank account: what this line says is shown to those who may open it.');
    }

    return lang('What this line says is shown to those who may open the receipts and the tills.');
}

/**
 * One pattern for a list of sentences in one language. Pure.
 *
 * @param array    $sentences  sentence => patterns of its {var:N}
 * @param string   $api        the word before the application's name
 * @param string   $operator   the sentence that names who acted as this user
 * @return string
 */
function erp_audit_reader_pattern(array $sentences, $api, $operator)
{
    $one = function ($sentence, array $shapes) {
        $pattern = '';
        $parts = preg_split('/\{var:(\d+)\}/', (string) $sentence, -1, PREG_SPLIT_DELIM_CAPTURE);

        foreach ($parts as $index => $part) {
            if ($index % 2) {
                // "#5" is a record's or an order's number, never free text.
                $numbered = (substr($parts[$index - 1], -1) === '#');
                $pattern .= '(?:' . ($shapes[(int) $part] ?? ($numbered ? '[0-9A-Za-z_-]+' : '.*')) . ')';
            } else {
                $pattern .= preg_quote($part, '/');
            }
        }

        return $pattern;
    };

    $all = array();

    foreach ($sentences as $sentence => $shapes) {
        $all[] = $one($sentence, (array) $shapes);
    }

    // The API adds the application to the sentence (erp_api_log()), and staff
    // who act as a customer are named after it (pg_log_operator_line()).
    return '/^(?:' . implode('|', $all) . ')(?: \(' . preg_quote((string) $api, '/') . ': .*\))?(?: ' . $one($operator, array()) . ')?$/Dsu';
}

/**
 * The patterns of both lists in every language, built once a request.
 *
 * @return array  closed: list of array(pattern, kind); open: list of patterns
 */
function erp_audit_reader_patterns()
{
    static $patterns = null;

    if ($patterns !== null) {
        return $patterns;
    }

    $patterns = array('closed' => array(), 'open' => array());
    $kinds = array();

    foreach (erp_audit_closed_sentence_keys() as $key => $kind) {
        $kinds[$kind][$key] = array();
    }

    foreach (erp_audit_languages() as $language) {
        $api = (string) (array_keys(erp_audit_sentences(array('API' => true), $language))[0] ?? 'API');
        $operator = (string) (array_keys(erp_audit_sentences(array('(done by {var:1}, logged in as this user)' => true), $language))[0] ?? '(done by {var:1}, logged in as this user)');

        foreach ($kinds as $kind => $keys) {
            if ($sentences = erp_audit_sentences($keys, $language)) {
                $patterns['closed'][] = array(erp_audit_reader_pattern($sentences, $api, $operator), $kind);
            }
        }

        if ($sentences = erp_audit_sentences(erp_audit_open_sentence_keys(), $language)) {
            $patterns['open'][] = erp_audit_reader_pattern($sentences, $api, $operator);
        }
    }

    return $patterns;
}

/**
 * A log line for a reader who may not open the cash-gated documents: itself
 * when it is one of the open sentences, else a neutral line. The closed list
 * is asked first, so a line that reads as both is closed.
 *
 * @param string $line
 * @return string
 */
function erp_audit_line_for_reader($line)
{
    $line = (string) $line;

    if ($line === '') {
        return '';
    }

    $patterns = erp_audit_reader_patterns();

    foreach ($patterns['closed'] as $closed) {
        // Not 0: a line the pattern cannot read is not known to be open.
        if (preg_match($closed[0], $line) !== 0) {
            return erp_audit_neutral_line($closed[1]);
        }
    }

    foreach ($patterns['open'] as $open) {
        if (preg_match($open, $line) === 1) {
            return $line;
        }
    }

    return erp_audit_neutral_line('');
}

/**
 * A stored line as its reader may see it: the one place that decides it for
 * the screen, the CSV and the Excel file.
 *
 * @param array     $row       An erp_audit_log row
 * @param bool|null $can_open  Whether the reader may open receipts and tills;
 *                             null reads the signed-in user's right
 * @return array  The row; an amount that is left out is null
 */
function erp_audit_row_for_reader(array $row, $can_open = null)
{
    if (erp_can_open_receipt($can_open)) {
        return $row;
    }

    $type = (string) ($row['object_type'] ?? '');

    if (in_array($type, erp_audit_open_types(), true)) {
        return $row;
    }

    if ((string) ($row['event'] ?? '') === 'log') {
        $line = erp_audit_line_for_reader((string) ($row['description'] ?? ''));

        if (($type === '') && ($line === (string) ($row['description'] ?? ''))) {
            return $row;
        }

        return array_merge($row, array('label' => '', 'amount' => null, 'currency' => '', 'description' => $line, 'detail' => null));
    }

    // The record's own number and what kind of movement it is.
    $detail = json_decode((string) ($row['detail'] ?? ''), true);
    $kept = ($type === 'receipt') && is_array($detail) ? array_intersect_key($detail, array_flip(array('id', 'number', 'direction', 'date'))) : array();

    return array_merge($row, array(
        'label' => preg_match('/^#\d+$/D', (string) ($row['label'] ?? '')) ? (string) $row['label'] : '',
        'amount' => null,
        'currency' => '',
        'description' => null,
        'detail' => $kept ? json_encode($kept, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : null,
    ));
}

/**
 * Whether a search found a line by something its reader is shown. Pure.
 *
 * @param array $row    The stored line, with what erp_audit_found_sql() reads
 * @param array $shown  The same line from erp_audit_row_for_reader()
 * @return bool
 */
function erp_audit_found_by_shown(array $row, array $shown)
{
    if (!empty($row['found_who'])) {
        return true;
    }

    foreach (array('found_label' => 'label', 'found_text' => 'description') as $found => $column) {
        if (!empty($row[$found]) && ((string) ($row[$column] ?? '') === (string) ($shown[$column] ?? ''))) {
            return true;
        }
    }

    return false;
}

/**
 * The requests a search finds for a reader who is not shown every text, with
 * the newest line found in each: what the GROUP BY of erp_audit_entries()
 * gives the others.
 *
 * @param array     $filters
 * @param int       $before    Requests whose newest found line is older than this id
 * @param int       $count
 * @param bool|null $can_open  see erp_audit_row_for_reader()
 * @return array  list of request_id, last_id
 */
function erp_audit_found_groups(array $filters, $before, $count, $can_open = null)
{
    $select = "SELECT *, " . erp_audit_found_sql((string) $filters['search']) . " FROM erp_audit_log WHERE " . erp_audit_where($filters);
    $before = (int) $before;
    $read = function ($last, $slice) use ($select, $before) {
        $under = ($last > 0) ? (int) $last : $before;

        return db_items($select . (($under > 0) ? " AND id < '" . $under . "'" : "") . " ORDER BY id DESC LIMIT " . (int) $slice);
    };
    $found = function (array $row) use ($can_open) {
        return erp_audit_found_by_shown($row, erp_audit_row_for_reader($row, $can_open));
    };
    $groups = array();
    $seen = array();

    foreach (erp_audit_lines($read) as $row) {
        $request = (string) $row['request_id'];

        if (isset($seen[$request]) || !$found($row)) {
            continue;
        }

        $seen[$request] = true;

        // Two requests can write at the same time: one with a found line at
        // or above the page's edge stood on the page before.
        if (($before > 0) && array_filter((array) db_items($select . " AND request_id = '" . escape($request) . "' AND id >= '" . $before . "'"), $found)) {
            continue;
        }

        $groups[] = array('request_id' => $request, 'last_id' => (int) $row['id']);

        if (count($groups) >= $count) {
            break;
        }
    }

    return $groups;
}
