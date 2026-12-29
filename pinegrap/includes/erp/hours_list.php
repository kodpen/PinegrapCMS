<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * ERP - the list of hours that goes with an invoice made from the time on a
 * channel's tasks: day by day what was done and how long it took, on staff's
 * choice by whom and at what rate, with a sum that is the invoice's own.
 *
 * It is a paper like the invoice, in its language and look, and kept with it
 * (includes/erp/archive.php, type 'hours'). On a draft the choice is kept and
 * a first drawing; the paper the customer gets is drawn when the invoice is
 * issued and stays as it is, whatever becomes of the hours afterwards.
 *
 * The amounts are the invoice's lines', never worked out anew: a line names
 * the task, or the task and person, whose hours it bills (source_line).
 *
 * Loaded where a list is made or handed out, not with the module.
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
 * The hours of an invoice laid against its lines. Each line's amount is
 * shared among its hours; where the hours or the price on a line were
 * changed by hand the hours keep what was worked and the difference stands
 * on its own. Time without a line is not billed and not listed. Pure.
 *
 * @param array $entries ws_task_time rows tied to the invoice
 * @param array $items   erp_invoice_items rows
 * @param int   $step    pg_currency_minor_step() of the invoice's currency
 * @return array error ('' | none | untied), hourly (every line is billed by
 *               the hour), rows (the entries by day, with rate, an exact price, and amount),
 *               adjusted, adjusted_minutes, discount, amount, minutes
 */
function erp_hours_list_rows($entries, $items, $step = 1)
{
    $list = array('error' => '', 'hourly' => true, 'rows' => array(), 'adjusted' => 0, 'adjusted_minutes' => 0, 'discount' => 0, 'amount' => 0, 'minutes' => 0);
    $lines = array();
    $worked = array();

    foreach ($items as $item) {
        $task_id = erp_source_line_task($item['source_line'] ?? '');

        if ($task_id <= 0) {
            continue;
        }

        $key = $task_id . ':' . erp_source_line_person($item['source_line']);
        $rate = erp_price_exact($item, 'unit_price');
        $line = $lines[$key] ?? array('quantity' => 0, 'total' => 0, 'rate' => $rate, 'hourly' => true);
        $line['quantity'] += (float) $item['quantity'];
        $line['total'] += (int) $item['line_total'];
        $line['hourly'] = $line['hourly'] && ((string) $item['unit_code'] === 'HUR') && ($line['rate'] === $rate);
        $lines[$key] = $line;
        $list['discount'] += (int) $item['discount_amount'];
    }

    if (empty($lines)) {
        return array_merge($list, array('error' => 'none'));
    }

    foreach ($entries as $entry) {
        $key = (int) $entry['task_id'] . ':' . (int) $entry['user_id'];
        $key = isset($lines[$key]) ? $key : ((int) $entry['task_id'] . ':0');

        if (isset($lines[$key])) {
            $worked[$key][] = $entry;
        }
    }

    foreach ($lines as $key => $line) {
        if (empty($worked[$key])) {
            return array_merge($list, array('error' => 'untied'));
        }

        $minutes = array_map('intval', array_column($worked[$key], 'minutes'));
        $hours = round(array_sum($minutes) / 60, 4);
        $amount = $line['total'];
        $list['minutes'] += array_sum($minutes);

        if (!$line['hourly']) {
            $list['hourly'] = false;
        } elseif (abs($hours - $line['quantity']) >= 0.00005) {
            $amount = (int) pg_round_to_step(erp_price_line_total($line['rate'], $hours), $step);
            $changed = (int) round($line['quantity'] * 60) - array_sum($minutes);
            $list['adjusted'] += $line['total'] - $amount;
            $list['adjusted_minutes'] += $changed;
            $list['minutes'] += $changed;
        }

        // Shared in the currency's own smallest unit; a line that is not a
        // whole number of them is shared as it stands.
        $unit = (($amount % max(1, $step)) === 0) ? max(1, $step) : 1;
        $shares = erp_allocate(intdiv($amount, $unit), $minutes);

        foreach ($worked[$key] as $index => $entry) {
            $list['rows'][] = array_merge($entry, array('rate' => $line['rate'], 'amount' => $shares[$index] * $unit));
        }

        $list['amount'] += $line['total'];
    }

    $list['amount'] -= $list['discount'];

    usort($list['rows'], function ($a, $b) {
        return strcmp((string) $a['worked_on'], (string) $b['worked_on']) ?: ((int) $a['id'] - (int) $b['id']);
    });

    return $list;
}

/**
 * Minutes as hours and minutes, exact where a decimal would be rounded. Pure.
 *
 * @param int $minutes
 * @return string
 */
function erp_hours_list_time($minutes)
{
    $size = abs((int) $minutes);

    return (((int) $minutes < 0) ? '-' : '') . intdiv($size, 60) . ':' . str_pad((string) ($size % 60), 2, '0', STR_PAD_LEFT);
}

/**
 * Staff's choice as it is kept beside the file (files.description). Pure.
 *
 * @param array $options names, rates (are they printed), draft (the drawing is not the final one)
 * @return string
 */
function erp_hours_list_options_text($options)
{
    return implode(' ', array_keys(array_filter(array(
        'names' => !empty($options['names']), 'rates' => !empty($options['rates']), 'draft' => !empty($options['draft']),
    ))));
}

/**
 * @param mixed $text from erp_hours_list_options_text()
 * @return array names, rates, draft
 */
function erp_hours_list_options_read($text)
{
    $words = explode(' ', (string) $text);

    return array('names' => in_array('names', $words, true), 'rates' => in_array('rates', $words, true), 'draft' => in_array('draft', $words, true));
}

/**
 * The words of the paper beside the invoice's own (erp_invoice_document_labels()).
 * All of them are in every language pack: one that is not would reach the
 * customer in English.
 *
 * @return array
 */
function erp_hours_list_labels()
{
    return array(
        'list_title' => lang('Time spent'),
        'day' => lang('Date'),
        'person' => lang('Team member'),
        'work' => lang('Work done'),
        'time' => lang('Duration'),
        'rate' => lang('Hourly rate'),
        'amount' => lang('Amount'),
        'difference' => lang('Difference'),
        'discount' => lang('Discount'),
        'sum' => lang('Total'),
        'other' => lang('Other'),
    );
}

/**
 * The paper's template. A store that prints its invoices from a template of
 * its own has that template's style over the built-in one.
 *
 * @param string $invoice_template the template the invoice is printed from
 * @return string
 */
function erp_hours_list_template($invoice_template)
{
    $template = (string) @file_get_contents(PG_FUNCTIONS_DIR . '/includes/erp/templates/hours_list.html');

    if (erp_template_is_built_in($invoice_template) || (preg_match('~<style\b[^>]*>(.*?)</style>~is', (string) $invoice_template, $found) !== 1)) {
        return $template;
    }

    return str_replace('/* invoice style */', $found[1], $template);
}

/**
 * What the paper says, for its template: erp_invoice_document_data() with the
 * hours in place of the lines. In lang()'s language.
 *
 * @param array $document from erp_invoice_document_data()
 * @param array $list     from erp_hours_list_rows()
 * @param array $names    user id => name
 * @param array $invoice  erp_invoices row
 * @param array $options  names, rates
 * @return array
 */
function erp_hours_list_view($document, $list, $names, $invoice, $options)
{
    $rates = !empty($options['rates']);
    $label = erp_hours_list_labels();
    $money = function ($amount) use ($invoice) {
        return erp_money_out_currency((int) $amount, (string) $invoice['currency']);
    };
    $rows = array();

    foreach ($list['rows'] as $row) {
        $rows[] = array(
            'day' => erp_document_date($row['worked_on']),
            'person' => (string) ($names[(int) $row['user_id']] ?? ''),
            'work' => (trim((string) $row['note']) !== '') ? (string) $row['note'] : $label['list_title'],
            'time' => erp_hours_list_time($row['minutes']),
            'rate' => $rates ? erp_price_out($row['rate'], (string) $invoice['currency']) : '',
            'amount' => $rates ? $money($row['amount']) : '',
        );
    }

    $changes = array();

    if (($list['adjusted_minutes'] !== 0) || ($rates && ($list['adjusted'] !== 0))) {
        $changes[] = array('caption' => $label['difference'], 'time' => ($list['adjusted_minutes'] !== 0) ? erp_hours_list_time($list['adjusted_minutes']) : '',
            'amount' => $rates ? $money($list['adjusted']) : '');
    }

    if ($rates && ($list['discount'] !== 0)) {
        $changes[] = array('caption' => $label['discount'], 'time' => '', 'amount' => $money(-$list['discount']));
    }

    // From the sum of the hours to what the invoice asks for.
    $totals = array();

    if ($rates) {
        $withheld = (int) ($invoice['withholding_total'] ?? 0);
        $other = (int) $invoice['subtotal'] - (int) $invoice['discount_total'] - $list['amount'];
        // tax_total holds both taxes; the invoice names each on its own line.
        $tax2 = (int) ($invoice['tax2_total'] ?? 0);
        $steps = array(
            array($label['other'], $other),
            array($document['label']['vat_total'] ?? '', (int) $invoice['tax_total'] - $tax2),
            array($document['label']['tax2'] ?? '', $tax2),
            array($document['label']['withholding'] ?? '', -$withheld),
        );

        foreach ($steps as $total) {
            if ($total[1] !== 0) {
                $totals[] = array('caption' => $total[0], 'amount' => $money($total[1]));
            }
        }

        $totals[] = array('caption' => $document['label'][($withheld !== 0) ? 'amount_payable' : 'grand_total'] ?? '', 'amount' => $money($invoice['grand_total']), 'grand' => true);
    }

    return array_merge($document, array(
        'label' => array_merge($document['label'], $label),
        'show_names' => !empty($options['names']),
        'show_rates' => $rates,
        'rows' => $rows,
        'changes' => $changes,
        'sum_time' => erp_hours_list_time($list['minutes']),
        'sum_amount' => $rates ? $money($list['amount']) : '',
        'invoice_totals' => $totals,
    ));
}

/**
 * Why no list can be made, in a sentence for staff.
 *
 * @param string $error '' | none | untied | hourly | pdf
 * @return string
 */
function erp_hours_list_refusal($error)
{
    $texts = array(
        '' => '',
        'none' => lang('The lines of this invoice name no hours any more, so a list of hours cannot be made of it.'),
        'untied' => lang('Hours billed on this invoice are no longer tied to it, so a list of hours would not agree with it.'),
        'hourly' => lang('A line of this invoice is no longer billed by the hour, so its list of hours can only be made without the rates.'),
    );

    return $texts[$error] ?? lang('The PDF could not be made.');
}

/**
 * An invoice's time, as the list and its card read it.
 *
 * @param int $invoice_id
 * @return array ws_task_time rows
 */
function erp_hours_list_entries($invoice_id)
{
    if (!waf_table_has_column('ws_task_time', 'invoice_id') || !erp_invoice_lines_have_source()) {
        return array();
    }

    return (array) db_items("SELECT id, task_id, user_id, minutes, worked_on, note FROM ws_task_time
        WHERE invoice_id = '" . (int) $invoice_id . "' AND minutes > 0 ORDER BY worked_on, id");
}

/**
 * The hours of an invoice as they are now.
 *
 * @param array $invoice erp_invoices row
 * @return array from erp_hours_list_rows()
 */
function erp_hours_list_of($invoice)
{
    // The column is there once the site's update has run.
    $fine = pg_schema_has('erp_invoice_items', 'unit_price_fine') ? ' unit_price_fine,' : '';

    return erp_hours_list_rows(
        erp_hours_list_entries($invoice['id']),
        (array) db_items("SELECT source_line, quantity, unit_code, unit_price," . $fine . " line_total, discount_amount FROM erp_invoice_items WHERE invoice_id = '" . (int) $invoice['id'] . "' ORDER BY line_no, id"),
        pg_currency_minor_step((string) $invoice['currency'])
    );
}

/**
 * The paper as HTML, in the language of the invoice.
 *
 * @param int   $invoice_id
 * @param array $options names, rates
 * @return array error, html
 */
function erp_hours_list_html($invoice_id, $options)
{
    $invoice = erp_mail_invoice($invoice_id);

    if (($invoice === null) || ((string) $invoice['direction'] !== 'sales')) {
        return array('error' => 'none', 'html' => '');
    }

    // The invoice's own sums, which the row of the e-mail does not hold.
    $invoice += (array) db_item("SELECT * FROM erp_invoices WHERE id = '" . (int) $invoice_id . "' LIMIT 1");

    $list = erp_hours_list_of($invoice);

    if (($list['error'] !== '') || (!empty($options['rates']) && !$list['hourly'])) {
        return array('error' => $list['error'] ?: 'hourly', 'html' => '');
    }

    return array('error' => '', 'html' => erp_mail_invoice_lang($invoice, function () use ($invoice, $list, $options) {
        $names = array();

        if (!empty($options['names'])) {
            require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');

            $names = array_column(ws_people(array_column($list['rows'], 'user_id')), 'name', 'id');
        }

        return erp_template_render(erp_hours_list_template(erp_invoice_template()),
            erp_hours_list_view(erp_invoice_document_data($invoice['id']), $list, $names, $invoice, $options));
    }));
}

/**
 * The newest list kept with an invoice, its file fetched or not.
 *
 * @param int $invoice_id
 * @return array|null files row and options
 */
function erp_hours_list_kept($invoice_id)
{
    if (!erp_archive_ready()) {
        return null;
    }

    $row = db_item("SELECT * FROM files WHERE erp_doc_type = 'hours' AND erp_doc_id = '" . (int) $invoice_id . "' ORDER BY id DESC LIMIT 1");

    return is_array($row) ? $row + array('options' => erp_hours_list_options_read($row['description'])) : null;
}

/**
 * Draws the list and keeps it with the invoice, in place of one kept before.
 *
 * @param int   $invoice_id
 * @param array $options names, rates
 * @param int   $user_id
 * @return string '' or an error of erp_hours_list_refusal()
 */
function erp_hours_list_keep($invoice_id, $options, $user_id = 0)
{
    $invoice = db_item("SELECT id, full_number, status FROM erp_invoices WHERE id = '" . (int) $invoice_id . "' LIMIT 1");

    if (!is_array($invoice) || ((string) $invoice['status'] === 'cancelled')) {
        return 'none';
    }

    $drawn = erp_hours_list_html($invoice_id, $options);
    $pdf = ($drawn['error'] === '') ? erp_invoice_pdf($drawn['html']) : false;

    if (!is_string($pdf) || ($pdf === '')) {
        return $drawn['error'] ?: 'pdf';
    }

    $options['draft'] = ((string) $invoice['status'] === 'draft');
    $before = erp_hours_list_kept($invoice_id);
    $kept = erp_archive_store('hours', $invoice_id, $pdf, $options['draft'] ? '' : (string) $invoice['full_number'], 'pdf', $user_id, true);

    if (($kept === null) || (($before !== null) && ((int) $kept['id'] === (int) $before['id']))) {
        return 'pdf';
    }

    db("UPDATE files SET description = '" . escape(erp_hours_list_options_text($options)) . "' WHERE id = '" . (int) $kept['id'] . "'");
    erp_hours_list_let_go($invoice_id, (int) $kept['id']);

    return '';
}

/**
 * Lets go of the lists kept with an invoice: a draft's drawing is deleted, a
 * paper that may have been sent stays on file and goes with the invoice no
 * more.
 *
 * @param int $invoice_id
 * @param int $except     the files row that stays
 * @return int how many there were
 */
function erp_hours_list_let_go($invoice_id, $except = 0)
{
    if (!erp_archive_ready()) {
        return 0;
    }

    $rows = (array) db_items("SELECT id, name, description FROM files
        WHERE erp_doc_type = 'hours' AND erp_doc_id = '" . (int) $invoice_id . "' AND id <> '" . (int) $except . "'");

    foreach ($rows as $row) {
        if (!erp_hours_list_options_read($row['description'])['draft']) {
            db("UPDATE files SET erp_doc_type = 'hours_old' WHERE id = '" . (int) $row['id'] . "'");
            continue;
        }

        erp_archive_delete($row, 'hours');
    }

    return count($rows);
}

/**
 * Draws the list chosen on a draft for good, once the invoice is issued. One
 * that no longer agrees with the invoice is let go of rather than sent.
 *
 * @param int $invoice_id
 * @return string '' or an error of erp_hours_list_refusal()
 */
function erp_hours_list_seal($invoice_id)
{
    $kept = erp_hours_list_kept($invoice_id);

    if (($kept === null) || !$kept['options']['draft']
        || in_array((string) db_value("SELECT status FROM erp_invoices WHERE id = '" . (int) $invoice_id . "' LIMIT 1"), array('', 'draft', 'cancelled'), true)) {
        return '';
    }

    $error = erp_hours_list_keep($invoice_id, $kept['options'], (int) $kept['user']);

    if (($error !== '') && ($error !== 'pdf')) {
        erp_hours_list_let_go($invoice_id);
        log_activity(lang(array('string' => 'The list of hours was taken off invoice {var:1}: {var:2}', 'vars' => array(erp_invoice_public_number($invoice_id), erp_hours_list_refusal($error)))), (string) ($_SESSION['sessionusername'] ?? 'ERP'));
    }

    return $error;
}

/**
 * The list that goes with an issued invoice to its customer, by reading
 * alone. A draft's drawing goes to nobody; one still waiting to be drawn for
 * good goes when it agrees with the invoice.
 *
 * @param int $invoice_id
 * @return array|null erp_hours_list_kept()
 */
function erp_hours_list_goes($invoice_id)
{
    $kept = erp_hours_list_kept($invoice_id);

    if (($kept === null) || !$kept['options']['draft']) {
        return $kept;
    }

    if (in_array((string) db_value("SELECT status FROM erp_invoices WHERE id = '" . (int) $invoice_id . "' LIMIT 1"), array('', 'draft', 'cancelled'), true)) {
        return null;
    }

    return in_array(erp_hours_list_html($invoice_id, $kept['options'])['error'], array('', 'pdf'), true) ? $kept : null;
}

/**
 * The file of the list that goes out with an issued invoice. One that is
 * there and cannot be read is an error: the invoice does not go without it
 * unseen.
 *
 * @param int  $invoice_id
 * @param bool $rehearse   write nothing: a list still to be drawn for good is
 *                         answered without its 'path'
 * @return array file (files row plus 'path', null when there is none), error
 */
function erp_hours_list_file($invoice_id, $rehearse = false)
{
    $error = $rehearse ? '' : erp_hours_list_seal($invoice_id);
    $kept = erp_hours_list_goes($invoice_id);

    if (($kept === null) || ($rehearse && $kept['options']['draft'])) {
        return array('file' => $kept, 'error' => '');
    }

    $file = $kept['options']['draft'] ? null : erp_archive_file('hours', $invoice_id);

    return array('file' => $file, 'error' => ($file !== null) ? '' : (($error !== '') ? erp_hours_list_refusal($error) : lang('The list of hours could not be read. Try again later.')));
}

/**
 * Which of these invoices have a list to hand out.
 *
 * @param int[] $invoice_ids
 * @return array invoice id => true
 */
function erp_hours_list_among($invoice_ids)
{
    $ids = implode(',', array_filter(array_map('intval', $invoice_ids)));

    if (($ids === '') || !erp_archive_ready()) {
        return array();
    }

    return array_fill_keys(array_map('intval', array_column((array) db_items("SELECT DISTINCT erp_doc_id FROM files
        WHERE erp_doc_type = 'hours' AND erp_doc_id IN (" . $ids . ") AND description NOT LIKE '%draft%'"), 'erp_doc_id')), true);
}

/**
 * The list's file name beside the invoice's.
 *
 * @param string $full_number
 * @param int    $invoice_id
 * @return string
 */
function erp_hours_list_name($full_number, $invoice_id)
{
    $number = trim(preg_replace('/[^A-Za-z0-9._-]+/', '_', (string) $full_number), '_');

    return (($number !== '') ? $number : ('invoice_' . (int) $invoice_id)) . '-hours.pdf';
}

/**
 * The tasks an invoice bills or billed: those its lines name, and those of
 * the time tied to it. The lines name them once the tie is undone, too.
 *
 * @param int   $invoice_id
 * @param array $entries from erp_hours_list_entries()
 * @return int[]
 */
function erp_hours_list_tasks($invoice_id, $entries)
{
    $lines = erp_invoice_lines_have_source()
        ? array_column((array) db_items("SELECT source_line FROM erp_invoice_items WHERE invoice_id = '" . (int) $invoice_id . "' AND source_line <> ''"), 'source_line') : array();

    return array_values(array_unique(array_filter(array_merge(array_map('erp_source_line_task', $lines), array_map('intval', array_column($entries, 'task_id'))))));
}

/**
 * May this person make an invoice's list of hours, or look at one drawn from
 * the hours as they are now? Whoever reads the
 * channels they were written in, as on the tasks themselves: the ERP right
 * alone opens no private channel.
 *
 * @param array $user  validate_user()
 * @param int[] $tasks from erp_hours_list_tasks()
 * @return bool
 */
function erp_hours_list_may_read($user, $tasks)
{
    if (empty($tasks) || !defined('WORKSPACE_ENABLED') || !WORKSPACE_ENABLED) {
        return false;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');

    $viewer = ws_viewer($user);
    $channels = array_fill_keys($tasks, 0);

    foreach ((array) db_items("SELECT id, channel_id FROM ws_tasks WHERE id IN (" . implode(',', array_keys($channels)) . ")") as $task) {
        $channels[(int) $task['id']] = (int) $task['channel_id'];
    }

    foreach (array_unique($channels) as $channel_id) {
        if (($channel_id <= 0) || !ws_can_read_channel($viewer, ws_channel($channel_id))) {
            return false;
        }
    }

    return true;
}

/**
 * The list as somebody who can open the invoice opens it in the panel: the
 * copy kept, on a draft the one drawn when it was attached. It is the
 * invoice's paper and asks for no right beyond the invoice's. A preview is
 * drawn from the hours as they are now, so it is for those who read their
 * channel.
 *
 * @param array      $user    validate_user()
 * @param array      $invoice erp_invoices row
 * @param array|null $preview names, rates: draw one anew; null opens the copy
 * @return array file (files row plus 'path', or null), html (a preview), error in words
 */
function erp_hours_list_open($user, $invoice, $preview = null)
{
    $invoice_id = (int) $invoice['id'];

    if ($preview !== null) {
        if (!erp_hours_list_may_read($user, erp_hours_list_tasks($invoice_id, erp_hours_list_entries($invoice_id)))) {
            return array('file' => null, 'html' => '', 'error' => lang('The hours are seen by the people of their channel alone.'));
        }

        $drawn = erp_hours_list_html($invoice_id, $preview);

        return array('file' => null, 'html' => $drawn['html'], 'error' => erp_hours_list_refusal($drawn['error']));
    }

    // erp_hours_list_file() hands out nothing of a draft: its drawing goes to
    // no customer.
    if (((string) $invoice['status'] === 'draft') && (erp_hours_list_kept($invoice_id) !== null)) {
        $file = erp_archive_file('hours', $invoice_id);
        $opened = array('file' => $file, 'error' => ($file !== null) ? '' : lang('The list of hours could not be read. Try again later.'));
    } else {
        $opened = erp_hours_list_file($invoice_id);
    }

    if (($opened['file'] === null) && ($opened['error'] === '')) {
        $opened['error'] = lang('No list of hours goes with this invoice.');
    }

    return $opened + array('html' => '');
}

/**
 * What the invoice's screens show of the list: whether there is one, what
 * may be done with it and why not. Null where the invoice has no hours.
 *
 * @param array $user    validate_user()
 * @param array $invoice erp_invoices row
 * @return array|null kept, may (make, renew and take off), readonly, error, hourly, no_note
 */
function erp_hours_list_state($user, $invoice)
{
    if (((string) $invoice['direction'] !== 'sales') || ((string) $invoice['doc_type'] !== 'invoice') || !erp_archive_ready()) {
        return null;
    }

    $kept = erp_hours_list_kept($invoice['id']);
    $entries = erp_hours_list_entries($invoice['id']);
    $list = empty($entries) ? array('error' => 'none') : erp_hours_list_of($invoice);

    if (($kept === null) && ($list['error'] === 'none')) {
        return null;
    }

    return array(
        'kept' => $kept,
        'may' => erp_hours_list_may_read($user, erp_hours_list_tasks($invoice['id'], $entries)),
        'readonly' => (defined('USER_ERP_READONLY') && USER_ERP_READONLY) || ((string) $invoice['status'] === 'cancelled'),
        'error' => $list['error'],
        'hourly' => !empty($list['hourly']),
        'no_note' => count(array_filter($list['rows'] ?? array(), function ($row) {
            return trim((string) $row['note']) === '';
        })),
    );
}

/**
 * The card of the list on an invoice's screen: the choice of names and rates
 * and, on an issued invoice, the list that is attached. The fields stand in
 * the draft's own form; an issued invoice's card is a form of its own.
 *
 * @param array  $state   from erp_hours_list_state()
 * @param array  $invoice erp_invoices row
 * @param string $action  the address an issued invoice's form is sent to
 * @return string HTML
 */
function erp_hours_list_card($state, $invoice, $action = '')
{
    $draft = ((string) $invoice['status'] === 'draft');
    $kept = $state['kept'];
    $choice = ($kept !== null) ? $kept['options'] : array('names' => true, 'rates' => $state['hourly']);
    $url = 'get_erp_invoice_pdf.php?id=' . (int) $invoice['id'] . '&hours=1';
    $body = '';

    $box = function ($name, $label, $checked, $class = 'pg-checkbox') {
        return '<div class="d-flex align-items-center gap-3 my-3">
                <input type="checkbox" class="' . $class . '"' . (($class === 'pg-switch') ? ' role="switch"' : '') . ' name="' . $name . '" id="' . $name . '" value="1"' . ($checked ? ' checked' : '') . '>
                <label for="' . $name . '">' . h($label) . '</label>
            </div>';
    };
    $link = function ($address, $icon, $label, $mark = '') {
        return '<a class="pg-button pg-button-sm pg-button-quiet" href="' . h($address) . '" target="_blank" rel="noopener"' . $mark . '><i class="bi ' . $icon . '" aria-hidden="true"></i>' . h($label) . '</a>';
    };

    $later = lang('It is drawn once more when the invoice is issued and stays as it is from then on.');

    // The copy kept opens for everybody who can open the invoice.
    if ($kept !== null) {
        $body .= '<p class="mb-3">' . h($draft
                ? (lang('A list of hours goes with this invoice.') . ($state['may'] ? '' : (' ' . $later)))
                : lang('A list of hours goes with this invoice. It stays as it was made, whatever is changed on the hours.')) . '</p>
            <div class="d-flex flex-wrap gap-3 mb-3">' . $link($url, 'bi-file-earmark-pdf', lang('Open the list')) . $link($url . '&download=1', 'bi-download', lang('Download')) . '</div>';
    }

    if (!$state['may']) {
        $body .= '<p class="small fg-secondary mb-0">' . h(lang('Only people who read the channel of these hours can make or replace the list.')) . '</p>';
    } elseif (!$state['readonly'] && (($state['error'] === '') || $draft)) {
        $fields = ($draft ? '<input type="hidden" name="hours_list_shown" value="1">' . $box('hours_list', lang('Attach a list of the hours'), $kept !== null, 'pg-switch') : '')
            . $box('hours_names', lang('With the names of the people'), $choice['names'])
            . $box('hours_rates', lang('With the hourly rates and amounts'), $choice['rates'])
            . '<p class="small fg-secondary">' . h(lang('Day by day, with the notes written beside the time as they stand. The customer gets it with the invoice, by e-mail and under My Invoices.'))
            . ' ' . h(lang('Whoever can open this invoice can open this list.'))
            . (($state['no_note'] > 0) ? ' ' . h(lang(array('string' => 'Time entries without a note: {var:1}. The list says "Time spent" there.', 'vars' => $state['no_note']))) : '')
            . ($draft ? ' ' . h($later) : '') . '</p>'
            . (($state['error'] !== '') ? '<div class="alert theme-warning small">' . h(erp_hours_list_refusal($state['error'])) . '</div>' : '');
        $preview = $link($url . '&preview=1&names=1&rates=1', 'bi-eye', $draft ? lang('Preview of the saved draft') : lang('Preview'), ' data-erp-hours-preview');

        $body .= $draft
            ? $fields . (($state['error'] === '') ? $preview : '')
            : '<form action="' . $action . '" method="post">' . get_token_field() . '
                <input type="hidden" name="id" value="' . (int) $invoice['id'] . '">
                ' . $fields . '
                <div class="d-flex flex-wrap gap-3">
                    <button type="submit" name="erp_action" value="hours_list" class="pg-button pg-button-sm pg-button-quiet"><i class="bi bi-paperclip" aria-hidden="true"></i>' . h(($kept !== null) ? lang('Replace the list') : lang('Attach the list')) . '</button>
                    ' . $preview . '
                    ' . (($kept !== null) ? '<button type="submit" name="erp_action" value="hours_list_off" class="pg-button pg-button-sm pg-button-ghost">' . h(lang('Take the list off')) . '</button>' : '') . '
                </div>
            </form>';
    } elseif ($kept === null) {
        $body .= '<p class="small fg-secondary mb-0">' . h(($state['error'] !== '') ? erp_hours_list_refusal($state['error']) : lang('No list of hours goes with this invoice.')) . '</p>';
    }

    // The preview opens with the boxes as they are ticked at that moment.
    return '
    <div class="card pg-card my-7" id="erp-hours-list">
        <h2 class="card-header bg-reset border-0 pg-title-section">' . h(lang('List of hours')) . '</h2>
        <div class="card-body">' . $body . '</div>
    </div>
    <script>
    document.addEventListener("click", function (event) {
        var link = event.target.closest ? event.target.closest("[data-erp-hours-preview]") : null;
        if (!link) { return; }
        ["names", "rates"].forEach(function (name) {
            link.href = link.href.replace(new RegExp("&" + name + "=[01]"), "&" + name + "=" + (document.getElementById("hours_" + name).checked ? "1" : "0"));
        });
    });
    </script>';
}

/**
 * What a form chose for the list, done: attached, attached anew or taken off.
 * A draft's list is left alone while the choice is what it was.
 *
 * @param array $user    validate_user()
 * @param array $invoice erp_invoices row, as stored now
 * @param array $choice  on, names, rates
 * @return string an error in words, '' when done
 */
function erp_hours_list_choose($user, $invoice, $choice)
{
    $state = erp_hours_list_state($user, $invoice);

    if (($state === null) || !$state['may'] || $state['readonly']) {
        return lang('Access denied');
    }

    $kept = $state['kept'];
    $by = (string) ($_SESSION['sessionusername'] ?? 'ERP');
    $named = ((string) $invoice['full_number'] !== '') ? (string) $invoice['full_number'] : ('#' . (int) $invoice['id']);

    if (empty($choice['on'])) {
        if (erp_hours_list_let_go($invoice['id']) > 0) {
            log_activity(lang(array('string' => 'The list of hours was taken off invoice {var:1}', 'vars' => $named)), $by);
        }

        return '';
    }

    if ($kept !== null && $kept['options']['draft'] && ((string) $invoice['status'] === 'draft') && ($state['error'] === '') && ($state['hourly'] || empty($choice['rates']))
        && ($kept['options']['names'] === !empty($choice['names'])) && ($kept['options']['rates'] === !empty($choice['rates']))) {
        return '';
    }

    $error = erp_hours_list_keep($invoice['id'], $choice, (int) $user['id']);

    if ($error !== '') {
        return erp_hours_list_refusal($error);
    }

    log_activity(lang(array('string' => 'A list of hours was attached to invoice {var:1}', 'vars' => $named)), $by);

    return '';
}
