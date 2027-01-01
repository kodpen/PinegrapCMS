<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * ERP - e-mailing an issued invoice to the customer.
 *
 * The invoice goes as a PDF attached to a short covering e-mail. Where the
 * store works through an e-document provider and GIB has accepted the
 * invoice, the attachment is the provider's official copy (kept once, the way
 * the invoice screen keeps it); otherwise it is the store's own PDF, the copy
 * kept when the invoice was issued.
 *
 * Every e-mail is a row in erp_document_mails (4.97), written 'queued' before
 * the send and settled after it: the invoice screen lists them, a failed one
 * can be sent again, and one that never finished shows as queued rather than
 * vanishing.
 *
 * An invoice can also go on its own (config.erp_invoice_mail_auto). The
 * trigger is the invoice's own announcement (erp_event_invoice()): when it is
 * issued, or, where e-documents are in use, when GIB accepts it, so the
 * customer gets the official copy and not a rendering of it. The e-mail is
 * queued inside the writer's transaction and sent once the request is over,
 * after what was committed can be read back; a writer that rolled back leaves
 * a row pointing at nothing, which the send finds and drops.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_ERP_ENTRY')) {
    exit;
}

if (!defined('ERP_MAIL_MAX_RECIPIENTS')) {
    define('ERP_MAIL_MAX_RECIPIENTS', 5);
}

/**
 * Whether the 4.97 table is there.
 *
 * @return bool
 */
function erp_mail_ready()
{
    static $ready = null;

    if ($ready === null) {
        $ready = function_exists('waf_table_has_column') && waf_table_has_column('erp_document_mails', 'doc_id');
    }

    return $ready;
}

/**
 * The two settings on the config row (4.97), read once per request.
 *
 * @param string $name  'auto' | 'message'
 * @return mixed
 */
function erp_mail_setting($name)
{
    static $settings = null;

    if ($settings === null) {
        $settings = array('auto' => 0, 'message' => '');

        if (erp_mail_ready() && waf_table_has_column('config', 'erp_invoice_mail_auto')) {
            $row = db_item("SELECT erp_invoice_mail_auto, erp_invoice_mail_message FROM config LIMIT 1");

            if (is_array($row)) {
                $settings['auto'] = (int) $row['erp_invoice_mail_auto'];
                $settings['message'] = (string) $row['erp_invoice_mail_message'];
            }
        }
    }

    return $settings[$name] ?? null;
}

/**
 * Whether issued invoices go to the customer on their own.
 *
 * @return bool
 */
function erp_mail_auto_on()
{
    return ((int) erp_mail_setting('auto') === 1);
}

/**
 * The invoice as the e-mail needs it, with its account's addresses.
 *
 * @param int $invoice_id
 * @return array|null
 */
function erp_mail_invoice($invoice_id)
{
    $has_columns = function_exists('waf_table_has_column') && waf_table_has_column('erp_accounts', 'invoice_email');

    // The language the order was placed in, for the text around the document.
    $has_language = pg_schema_has('orders', 'legal_acceptance');

    $row = db_item("SELECT i.id, i.order_id, i.full_number, i.direction, i.doc_type, i.status, i.issue_date, i.due_date, i.currency, i.exchange_rate,
            i.grand_total, i.paid_total, i.account_id, i.account_title, i.edoc_provider, i.edoc_status, i.gib_number,
            a.title AS live_account_title, a.email AS account_email,
            (SELECT COALESCE(SUM(r.grand_total), 0) FROM erp_invoices r
                WHERE r.parent_invoice_id = i.id AND r.doc_type = 'return' AND r.status <> 'cancelled') AS returned_total"
            . ($has_columns ? ", a.invoice_email, a.invoice_mail" : ", '' AS invoice_email, 1 AS invoice_mail")
            . ($has_language ? ", o.legal_acceptance" : ", NULL AS legal_acceptance") . "
        FROM erp_invoices i
        LEFT JOIN erp_accounts a ON a.id = i.account_id"
            . ($has_language ? "
        LEFT JOIN orders o ON o.id = i.order_id" : "") . "
        WHERE i.id = '" . (int) $invoice_id . "'
        LIMIT 1");

    if (!is_array($row)) {
        return null;
    }

    if (((string) $row['doc_type'] === 'invoice') && ((int) $row['order_id'] > 0)) {
        require_once(PG_FUNCTIONS_DIR . '/includes/erp/order_exchange_money.php');
        $orders = erp_overdue_orders(array($row));
        $row['exchange_asked'] = erp_exchange_orders_asked($orders)[(int) $row['order_id']] ?? null;
        $row['order_paid'] = (bool) erp_storefront_paid_ids(array($row), $orders);
    }

    if ((int) $row['order_id'] === 0) {
        $row = erp_mail_invoice_orders($row, $has_language);
    }

    return $row;
}

/**
 * The invoice's row with its orders, where it stands for several: orders, each
 * with its part of the total, and the language they were all placed in.
 *
 * @param array $row           From erp_mail_invoice()
 * @param bool  $has_language  orders.legal_acceptance is there
 * @return array  the row; orders and one_language are set only then
 */
function erp_mail_invoice_orders($row, $has_language)
{
    $orders = erp_invoice_orders_named($row);

    if (count($orders) < 2) {
        return $row;
    }

    $parts = erp_invoice_order_parts($row, (array) db_items("SELECT order_id, line_total, discount_amount, tax_total, withholding_amount
        FROM erp_invoice_items WHERE invoice_id = '" . (int) $row['id'] . "'"));

    foreach ($orders as $at => $order) {
        $orders[$at]['part'] = $parts[$order['id']] ?? 0;
    }

    $row['orders'] = $orders;

    if ((string) $row['doc_type'] === 'invoice') {
        $row = erp_mail_invoice_orders_asked($row, erp_overdue_orders(array($row)));
    }

    if ($has_language) {
        $spoken = array();

        foreach ((array) db_values("SELECT legal_acceptance FROM orders WHERE id IN (" . implode(', ', array_column($orders, 'id')) . ")") as $kept) {
            $spoken[pg_order_legal_acceptance_read($kept, '', 0, pg_tr_served_languages())['language']] = $kept;
        }

        if (count($spoken) === 1) {
            $row['legal_acceptance'] = reset($spoken);
            $row['one_language'] = true;
        }
    }

    return $row;
}

/**
 * What an invoice of several orders still asks for by the reminders' own rule
 * (erp_overdue_unpaid_documents()): an order paid through a service leaves the
 * invoice open until its receipt is written, and is asked for no more. Pure.
 *
 * @param array $row     erp_invoices row (id, order_id, grand_total,
 *                       paid_total) with returned_total when there is one
 * @param array $orders  erp_overdue_orders() of it
 * @return array  the row with order_paid (none is left to pay) and orders_asked
 */
function erp_mail_invoice_orders_asked($row, $orders)
{
    $open = max(0, (int) $row['grand_total'] - (int) $row['paid_total'] - (int) ($row['returned_total'] ?? 0));
    $asked = erp_overdue_unpaid_documents(array(array('open' => $open) + $row), $orders);

    return array('order_paid' => !$asked, 'orders_asked' => $asked ? (int) $asked[0]['open'] : 0) + $row;
}

/**
 * Runs a builder of a document made out to an account, or of the text it
 * is e-mailed with, in the document's language: for an order's the one the
 * customer ordered in (pg_order_mail_lang()), for one of several orders the
 * one they were all placed in, otherwise the account's
 * (erp_account_language()) - whoever issues, prints or sends it. The mail
 * and the document attached to it both ask here.
 *
 * @param array    $invoice  From erp_mail_invoice(); order_id, account_id
 *                           and legal_acceptance are read
 * @param callable $build
 * @return mixed  what the builder returns
 */
function erp_mail_invoice_lang($invoice, callable $build)
{
    if (((int) ($invoice['order_id'] ?? 0) > 0) || !empty($invoice['one_language'])) {
        return pg_order_mail_lang($invoice, $build);
    }

    return erp_outsider_lang(erp_account_language($invoice['account_id'] ?? 0), $build);
}

/**
 * Why an invoice cannot be e-mailed, or ''.
 *
 * A purchase invoice is the supplier's document and a draft is not one yet;
 * a cancelled invoice is not sent again as if it stood.
 *
 * @param array $invoice  From erp_mail_invoice()
 * @return string
 */
function erp_mail_invoice_refusal($invoice)
{
    if (!erp_mail_ready()) {
        return lang('Sending invoices by e-mail comes with the software update; run the update to use it.');
    }
    if ((string) $invoice['direction'] !== 'sales') {
        return lang('A purchase invoice is the supplier\'s document; it is not e-mailed from here.');
    }
    if ((string) $invoice['status'] === 'draft') {
        return lang('A draft is not a document yet; issue it first.');
    }
    if ((string) $invoice['status'] === 'cancelled') {
        return lang('A cancelled document is not sent.');
    }

    return '';
}

/**
 * Where the account's invoices go: its invoice address when it has one, its
 * main address otherwise.
 *
 * @param array $invoice  From erp_mail_invoice()
 * @return string
 */
function erp_mail_invoice_recipient($invoice)
{
    $invoice_email = trim((string) ($invoice['invoice_email'] ?? ''));

    return ($invoice_email !== '') ? $invoice_email : trim(pg_privacy_shown_address($invoice['account_email'] ?? ''));
}

/**
 * Where a paper that is no invoice goes (a quote, a purchase order, a
 * reconciliation letter): the account's main address, its invoice address
 * only when it has no other. A link to sign must not reach an accounts
 * department because of a default. Pure.
 *
 * @param mixed $main     erp_accounts.email
 * @param mixed $invoice  erp_accounts.invoice_email
 * @return string  '' for an account with neither
 */
function erp_mail_paper_recipient($main, $invoice)
{
    $main = trim(pg_privacy_shown_address($main));

    return ($main !== '') ? $main : trim((string) $invoice);
}

/**
 * The addresses in what was typed: commas, semicolons or spaces between them.
 *
 * @param string $text
 * @return array ['addresses' => string[], 'error' => string]
 */
function erp_mail_addresses($text)
{
    $addresses = array();

    foreach (preg_split('/[\s,;]+/', trim(pg_email_list_spelling($text))) as $address) {
        if ($address === '') {
            continue;
        }
        if (!filter_var($address, FILTER_VALIDATE_EMAIL)) {
            return array('addresses' => array(), 'error' => lang(array('string' => '{var:1} is not an e-mail address.', 'vars' => $address)));
        }
        $addresses[strtolower($address)] = $address;
    }

    if (empty($addresses)) {
        return array('addresses' => array(), 'error' => lang('Enter the e-mail address to send it to.'));
    }

    if (count($addresses) > ERP_MAIL_MAX_RECIPIENTS) {
        return array('addresses' => array(), 'error' => lang(array('string' => 'At most {var:1} addresses at a time.', 'vars' => ERP_MAIL_MAX_RECIPIENTS)));
    }

    return array('addresses' => array_values($addresses), 'error' => '');
}

/**
 * The paper an invoice of a seller in India is by its goods, as the attached
 * document is titled.
 *
 * @param array $invoice  From erp_mail_invoice()
 * @return string '' | bill | invoice_and_bill
 */
function erp_mail_india_title($invoice)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/erp/india_papers.php');

    $invoice_id = (int) ($invoice['id'] ?? 0);

    return ($invoice_id > 0) ? (erp_india_invoice_titles(array($invoice_id))[$invoice_id] ?? '') : '';
}

/**
 * What the document is called in the e-mail.
 *
 * @param array $invoice
 * @return string
 */
function erp_mail_invoice_kind($invoice)
{
    $goods_title = erp_mail_india_title($invoice);

    if ($goods_title !== '') {
        return erp_india_title_name($goods_title);
    }

    return ((string) $invoice['doc_type'] === 'return') ? lang('Return invoice') : lang('Invoice');
}

/**
 * The store's own covering text, or the built-in one: a return invoice's
 * does not thank the customer for a purchase they sent back.
 *
 * @param array $invoice
 * @return string
 */
function erp_mail_default_message($invoice)
{
    $stored = trim((string) erp_mail_setting('message'));

    if ($stored !== '') {
        return $stored;
    }

    if (erp_mail_india_title($invoice) === 'bill') {
        return lang('Thank you for your purchase. Your bill of supply is attached to this e-mail.');
    }

    return ((string) ($invoice['doc_type'] ?? '') === 'return')
        ? lang('Your return invoice is attached to this e-mail.')
        : lang('Thank you for your purchase. Your invoice is attached to this e-mail.');
}

/**
 * The subject and the covering text a new e-mail starts with.
 *
 * @param array $invoice
 * @return array ['to', 'subject', 'message']
 */
function erp_mail_invoice_defaults($invoice)
{
    return erp_mail_invoice_lang($invoice, function () use ($invoice) {
        return array(
            'to' => erp_mail_invoice_recipient($invoice),
            'subject' => ORGANIZATION_NAME . ' - ' . erp_mail_invoice_kind($invoice) . ' ' . (string) $invoice['full_number'],
            'message' => erp_mail_default_message($invoice),
        );
    });
}

/**
 * Whether the official copy is what goes: GIB has accepted the document.
 *
 * @param array $invoice
 * @return bool
 */
function erp_mail_invoice_official($invoice)
{
    return ((string) $invoice['edoc_provider'] !== '') && ((string) $invoice['edoc_status'] === 'accepted');
}

/**
 * The name the recipient sees on the invoice's own file: the official number
 * on an official copy, the invoice's otherwise.
 *
 * @param array $invoice  From erp_mail_invoice()
 * @return string
 */
function erp_mail_invoice_attachment_name($invoice)
{
    $label = (erp_mail_invoice_official($invoice) && ((string) $invoice['gib_number'] !== '')) ? (string) $invoice['gib_number'] : (string) $invoice['full_number'];
    $name = preg_replace('/[^A-Za-z0-9._-]+/', '_', $label);

    return ((trim($name, '_') !== '') ? $name : ('invoice_' . (int) $invoice['id'])) . '.pdf';
}

/**
 * The file the e-mail carries: the official copy of an accepted e-document,
 * the store's kept PDF otherwise.
 *
 * @param array $invoice  From erp_mail_invoice()
 * @return array ['name', 'content', 'type', 'official' => bool, 'error' => string]
 */
function erp_mail_invoice_attachment($invoice)
{
    $invoice_id = (int) $invoice['id'];
    $fail = function ($message) {
        return array('name' => '', 'content' => '', 'type' => '', 'official' => false, 'error' => $message);
    };

    if (erp_mail_invoice_official($invoice)) {
        $kept = function_exists('erp_archive_file') ? erp_archive_file('edoc', $invoice_id) : null;
        $bytes = ($kept !== null) ? (string) @file_get_contents($kept['path']) : '';

        // Not kept yet: asked of the provider once, and kept, the way the
        // invoice screen's official-copy link does it.
        $provider_error = '';

        if (($bytes === '') && function_exists('erp_edoc_invoice_document')) {
            $result = erp_edoc_invoice_document($invoice_id, 'pdf');
            $provider_error = trim((string) ($result['error'] ?? ''));

            if (!empty($result['success']) && (strncmp((string) $result['content'], '%PDF', 4) === 0)) {
                $bytes = (string) $result['content'];

                if (function_exists('erp_archive_edoc')) {
                    erp_archive_edoc($invoice_id, $bytes, (string) $result['mime']);
                }
            }
        }

        if ($bytes !== '') {
            return array(
                'name' => erp_mail_invoice_attachment_name($invoice),
                'content' => $bytes,
                'type' => 'application/pdf',
                'official' => true,
                'error' => '',
            );
        }

        return $fail(($provider_error !== '')
            ? lang(array('string' => 'The official copy could not be fetched from the e-document provider: {var:1}', 'vars' => $provider_error))
            : lang('The official copy could not be fetched from the e-document provider. Try again later.'));
    }

    $kept = function_exists('erp_archive_invoice') ? erp_archive_invoice($invoice_id) : null;
    $bytes = ($kept !== null) ? (string) @file_get_contents($kept['path']) : '';

    if ($bytes === '') {
        $html = erp_invoice_html($invoice_id);
        $pdf = ($html !== false) ? erp_invoice_pdf($html) : false;
        $bytes = ($pdf !== false) ? (string) $pdf : '';
    }

    if ($bytes === '') {
        return $fail(lang('The PDF could not be made.'));
    }

    return array(
        'name' => erp_mail_invoice_attachment_name($invoice),
        'content' => $bytes,
        'type' => 'application/pdf',
        'official' => false,
        'error' => '',
    );
}

/**
 * Everything an invoice's e-mail carries: its own file, and the list of
 * hours that goes with it (hours_list.php). The one place that decides it,
 * for the e-mail and for its rehearsal.
 *
 * @param array $invoice   From erp_mail_invoice()
 * @param bool  $rehearse  Name the files; none is made, kept or asked of the
 *                         provider, and none is handed out
 * @return array ['files' => [['name', 'content', 'type'], ...], 'error' => string]
 *               a rehearsal's files have a name alone
 */
function erp_mail_invoice_attachments($invoice, $rehearse = false)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/erp/hours_list.php');

    $own = $rehearse ? array('name' => erp_mail_invoice_attachment_name($invoice), 'error' => '') : erp_mail_invoice_attachment($invoice);

    if ($own['error'] !== '') {
        return array('files' => array(), 'error' => $own['error']);
    }

    $hours = erp_hours_list_file((int) $invoice['id'], $rehearse);

    if ($hours['error'] !== '') {
        return array('files' => array(), 'error' => $hours['error']);
    }

    $files = array($rehearse ? array('name' => $own['name']) : array('name' => $own['name'], 'content' => $own['content'], 'type' => $own['type']));

    if ($hours['file'] !== null) {
        $name = erp_hours_list_name((string) $invoice['full_number'], (int) $invoice['id']);
        $files[] = $rehearse ? array('name' => $name)
            : array('name' => $name, 'content' => (string) @file_get_contents($hours['file']['path']), 'type' => 'application/pdf');
    }

    return array('files' => $files, 'error' => '');
}

/**
 * What the invoice e-mail gives as still owed (pure): the total less what was
 * paid and what live returns credited back, as the invoice screen and the
 * overdue reminders count it. A return credits the invoice without a
 * payment, so leaving it out asked the customer for goods they had sent back.
 * On the invoice of an exchange order it is at most the difference its buyer
 * still owes, on that of several orders what the unpaid ones come to; on that
 * of a paid order it is nothing, though the invoice waits for the receipt, as
 * My Invoices says (erp_storefront_paid_ids()).
 *
 * @param array $invoice  grand_total, paid_total, returned_total (kurus),
 *                        exchange_asked (erp_exchange_orders_asked()) or none,
 *                        orders_asked (erp_mail_invoice_orders_asked()) or none,
 *                        order_paid or none
 * @return int  kurus, never below 0
 */
function erp_mail_invoice_amount_due($invoice)
{
    if (!empty($invoice['order_paid'])) {
        return 0;
    }

    $open = max(0, (int) $invoice['grand_total'] - (int) $invoice['paid_total'] - (int) ($invoice['returned_total'] ?? 0));

    $at_most = $invoice['exchange_asked'] ?? $invoice['orders_asked'] ?? null;

    return ($at_most !== null) ? min($open, (int) $at_most) : $open;
}

/**
 * The rows of money in one currency. Pure.
 *
 * @param array  $rows      erp_held_money()
 * @param string $currency  the invoice's: money in another one cannot close it
 * @return array
 */
function erp_mail_invoice_held_rows($rows, $currency)
{
    return array_values(array_filter($rows, function ($row) use ($currency) {
        return (string) $row['currency'] === (string) $currency;
    }));
}

/**
 * The money the account holds that no invoice has taken (a deposit paid
 * before the work), as My Invoices counts it. Empty for an invoice that asks
 * for nothing, and for one of a paid order: that money may be the order's own
 * receipt.
 *
 * @param array $invoice  From erp_mail_invoice()
 * @return array  erp_held_money() rows in the invoice's currency
 */
function erp_mail_invoice_held($invoice)
{
    if (((string) $invoice['doc_type'] !== 'invoice') || (erp_mail_invoice_amount_due($invoice) <= 0)) {
        return array();
    }

    // An invoice dated ahead is among the open ones from its own day only.
    $as_of = max(date('Y-m-d'), (string) $invoice['issue_date']);
    $open_rows = erp_aging_invoices('', $as_of, array('account_id' => (int) $invoice['account_id']));
    $asked = erp_overdue_unpaid_documents($open_rows, erp_overdue_orders(array_filter($open_rows, function ($row) {
        return (string) $row['direction'] === 'sales';
    })));
    $currency = erp_fx_money_currency($invoice);

    return erp_mail_invoice_held_rows(
        erp_held_money((int) $invoice['account_id'], $as_of, 'sales', $asked),
        ($currency === '') ? erp_base_currency() : $currency
    );
}

/**
 * The deposit the account is to get back, in the invoice's currency, said
 * where the mail names held money: it pays no part of the invoice.
 *
 * @param array $invoice  From erp_mail_invoice()
 * @return array  erp_held_deposit_amounts()
 */
function erp_mail_invoice_deposits($invoice)
{
    if (((string) $invoice['doc_type'] !== 'invoice') || (erp_mail_invoice_amount_due($invoice) <= 0)) {
        return array();
    }

    $currency = erp_fx_money_currency($invoice);

    return array_intersect_key(erp_held_deposit_amounts((int) $invoice['account_id']), array((($currency === '') ? erp_base_currency() : $currency) => true));
}

/**
 * The held money as the customer reads it under the amount due. Pure.
 *
 * @param array $invoice  From erp_mail_invoice(), with held from erp_mail_invoice_held()
 * @return string  Plain text, '' when there is nothing to say
 */
function erp_mail_invoice_held_text($invoice)
{
    if (((string) $invoice['doc_type'] === 'return') || (erp_mail_invoice_amount_due($invoice) <= 0)) {
        return '';
    }

    return implode(' ', erp_held_money_texts((array) ($invoice['held'] ?? array())));
}

/**
 * The e-mail itself: the covering text, and the document's figures so the
 * customer does not have to open the file to know what it is for.
 *
 * @param array  $invoice
 * @param string $message
 * @return string
 */
function erp_mail_invoice_html($invoice, $message)
{
    $paragraph = 'font-size: 14px; margin: 0 0 12px 0;';
    $cell = 'font-size: 14px; padding: 4px 16px 4px 0; vertical-align: top;';
    $sender = function_exists('erp_reconciliation_sender') ? erp_reconciliation_sender() : '';
    $currency = strtoupper(trim((string) $invoice['currency']));
    $title = (trim((string) $invoice['account_title']) !== '') ? (string) $invoice['account_title'] : (string) ($invoice['live_account_title'] ?? '');
    $open = erp_mail_invoice_amount_due($invoice);
    $date = 'erp_document_date';
    $held_text = erp_mail_invoice_held_text($invoice);
    $output_deposit = '';

    foreach (erp_held_deposit_texts((array) ($invoice['held_deposits'] ?? array())) as $text) {
        $output_deposit .= '
        <p style="' . $paragraph . '">' . h($text) . '</p>';
    }

    $rows = array(
        array(erp_mail_invoice_kind($invoice), (string) $invoice['full_number']),
        array(lang('Date'), $date($invoice['issue_date'])),
    );

    if ((string) $invoice['gib_number'] !== '' && erp_mail_invoice_official($invoice)) {
        $rows[] = array(lang('GİB Number'), (string) $invoice['gib_number']);
    }

    foreach ((array) ($invoice['orders'] ?? array()) as $order) {
        $rows[] = array(erp_invoice_order_heading($order), erp_money_out_currency((int) $order['part'], $currency));
    }

    // As on the attached paper: the part of the total passed on.
    require_once(PG_FUNCTIONS_DIR . '/includes/erp/on_behalf_paper.php');
    $on_behalf = erp_on_behalf_invoice_total((int) ($invoice['id'] ?? 0));

    if ($on_behalf !== null) {
        $rows[] = array(lang('Paid on the customer\'s behalf'), erp_money_out_currency($on_behalf, $currency));
    }

    $rows[] = array(lang('Total'), erp_money_out_currency((int) $invoice['grand_total'], $currency));

    if (((string) $invoice['doc_type'] !== 'return') && ($open > 0)) {
        $rows[] = array(lang('Amount due'), erp_money_out_currency($open, $currency));

        if ($date($invoice['due_date']) !== '') {
            $rows[] = array(lang('Due Date'), $date($invoice['due_date']));
        }
    } elseif (!empty($invoice['order_paid']) && ((int) ($invoice['returned_total'] ?? 0) < (int) $invoice['grand_total'])) {
        // Goods all given back read as returned, not as paid.
        $rows[] = array(lang('Status'), lang('Paid'));
    }

    $output_rows = '';
    foreach ($rows as $row) {
        if ((string) $row[1] === '') {
            continue;
        }
        $output_rows .= '<tr><td style="' . $cell . ' color: #666666;">' . h($row[0]) . '</td><td style="' . $cell . ' font-weight: bold;">' . h($row[1]) . '</td></tr>';
    }

    return '<!DOCTYPE html>
<html>
<head>
<meta charset="utf-8">
<title>' . h(erp_mail_invoice_kind($invoice)) . '</title>
</head>
<body style="font-family: Arial, Helvetica, sans-serif; color: #222222; background: #ffffff; margin: 0; padding: 20px;">
    <div style="max-width: 640px; margin: 0 auto;">
        <h2 style="font-size: 18px; margin: 0 0 16px 0;">' . h(ORGANIZATION_NAME) . ' &middot; ' . h(erp_mail_invoice_kind($invoice)) . ' ' . h((string) $invoice['full_number']) . '</h2>
        ' . (($title !== '') ? '<p style="' . $paragraph . '">' . h(lang(array('string' => 'Dear {var:1},', 'vars' => $title))) . '</p>' : '') . '
        <p style="' . $paragraph . '">' . nl2br(h(trim((string) $message))) . '</p>
        <table style="border-collapse: collapse; margin: 8px 0 16px 0;">' . $output_rows . '</table>' . (($held_text !== '') ? '
        <p style="' . $paragraph . '">' . h($held_text) . '</p>' : '') . $output_deposit . '
        <p style="' . $paragraph . '">' . h(lang('If you have a question about this invoice, simply reply to this e-mail.')) . '</p>
        <p style="' . $paragraph . '">' . h(ORGANIZATION_NAME) . (($sender !== '') ? '<br>' . h($sender) : '') . '</p>
    </div>
</body>
</html>';
}

/**
 * Write the row an e-mail is recorded in, before it is sent.
 *
 * @return int  The row, or 0
 */
function erp_mail_record($doc_type, $doc_id, $mode, $to, $subject, $message, $user_id)
{
    if (!erp_mail_ready()) {
        return 0;
    }

    $saved = db("INSERT INTO erp_document_mails (doc_type, doc_id, mode, status, to_address, subject, message, created_by, created_at)
        VALUES (
            '" . escape((string) $doc_type) . "',
            '" . (int) $doc_id . "',
            '" . (($mode === 'auto') ? 'auto' : 'manual') . "',
            'queued',
            '" . escape(mb_substr((string) $to, 0, 500)) . "',
            '" . escape(mb_substr((string) $subject, 0, 255)) . "',
            '" . escape((string) $message) . "',
            '" . (int) $user_id . "',
            '" . time() . "')");

    return ($saved !== false) ? (int) mysqli_insert_id(db::$con) : 0;
}

/**
 * Settle a recorded e-mail.
 *
 * @param int    $mail_id
 * @param bool   $sent
 * @param string $attachments  The file names that went
 * @param string $error
 */
function erp_mail_settle($mail_id, $sent, $attachments, $error)
{
    if ((int) $mail_id <= 0) {
        return;
    }

    db("UPDATE erp_document_mails SET
            status = '" . ($sent ? 'sent' : 'failed') . "',
            attachments = '" . escape(mb_substr((string) $attachments, 0, 500)) . "',
            error = '" . escape(mb_substr((string) $error, 0, 255)) . "',
            sent_at = '" . ($sent ? time() : 0) . "'
        WHERE id = '" . (int) $mail_id . "'");
}

/**
 * Send an invoice to one or more addresses.
 *
 * @param int    $invoice_id
 * @param string $to        Addresses, comma separated
 * @param string $subject
 * @param string $message   The covering text
 * @param int    $user_id
 * @param string $mode      'manual' | 'auto'
 * @param int    $mail_id   A row already recorded (the automatic path), or 0
 * @return array ['success' => bool, 'error' => string, 'field' => string, 'official' => bool, 'attachments' => string[]]
 *               field: the form field the error belongs to ('mail_to' or '_error');
 *               attachments: the names of the files that went, once sent
 */
function erp_mail_invoice_send($invoice_id, $to, $subject, $message, $user_id = 0, $mode = 'manual', $mail_id = 0)
{
    // An address refusal belongs to the To box; everything else is about
    // the invoice, the settings or the mail server.
    $fail = function ($message, $field = '_error') use (&$mail_id) {
        erp_mail_settle($mail_id, false, '', $message);
        return array('success' => false, 'error' => $message, 'field' => $field, 'official' => false);
    };

    $invoice = erp_mail_invoice($invoice_id);

    if ($invoice === null) {
        return $fail(lang('The invoice could not be found.'));
    }

    $refusal = erp_mail_invoice_refusal($invoice);

    if ($refusal !== '') {
        return $fail($refusal);
    }

    $addresses = erp_mail_addresses($to);

    if ($addresses['error'] !== '') {
        return $fail($addresses['error'], 'mail_to');
    }

    $subject = trim((string) $subject);
    $defaults = erp_mail_invoice_defaults($invoice);
    $subject = ($subject !== '') ? mb_substr($subject, 0, 255) : $defaults['subject'];
    $message = (trim((string) $message) !== '') ? mb_substr(trim((string) $message), 0, 5000) : $defaults['message'];

    $sender = function_exists('erp_reconciliation_sender') ? erp_reconciliation_sender() : '';

    if ($sender === '') {
        return $fail(lang('The store has no e-mail address to send from. Set one in Site Settings › Ecommerce › Store.'));
    }

    if ((int) $mail_id <= 0) {
        $mail_id = erp_mail_record('invoice', (int) $invoice['id'], $mode, implode(', ', $addresses['addresses']), $subject, $message, $user_id);
    }

    $going = erp_mail_invoice_attachments($invoice);

    if ($going['error'] !== '') {
        return $fail($going['error']);
    }

    $attachments = $going['files'];
    $official = erp_mail_invoice_official($invoice);
    $attached = implode(', ', array_column($attachments, 'name'));
    $invoice['held'] = erp_mail_invoice_held($invoice);
    $invoice['held_deposits'] = erp_mail_invoice_deposits($invoice);

    $body = erp_mail_invoice_lang($invoice, function () use ($invoice, $message) {
        return erp_mail_invoice_html($invoice, $message);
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
        'attachments' => $attachments,
    ));

    if (!$sent) {
        $error = pg_mail_failure_sentence(lang('The e-mail could not be sent.'));
        erp_mail_settle($mail_id, false, $attached, $error);
        return array('success' => false, 'error' => $error, 'field' => '_error', 'official' => $official);
    }

    erp_mail_settle($mail_id, true, $attached, '');

    log_activity(pg_log_lang(array(
        'string' => 'erp invoice {var:1} was e-mailed to {var:2}',
        'vars' => array((string) $invoice['full_number'], implode(', ', $addresses['addresses'])),
    )), ($mode === 'auto') ? 'SYSTEM' : (string) ($_SESSION['sessionusername'] ?? ''));

    return array('success' => true, 'error' => '', 'official' => $official, 'attachments' => array_column($attachments, 'name'));
}

/**
 * The e-mails a document went out in, newest first.
 *
 * @param string $doc_type
 * @param int    $doc_id
 * @return array
 */
function erp_mail_history($doc_type, $doc_id)
{
    if (!erp_mail_ready()) {
        return array();
    }

    return (array) db_items("SELECT m.*, u.user_username AS created_by_name
        FROM erp_document_mails m
        LEFT JOIN user u ON u.user_id = m.created_by
        WHERE m.doc_type = '" . escape((string) $doc_type) . "' AND m.doc_id = '" . (int) $doc_id . "'
        ORDER BY m.id DESC");
}

/**
 * The statuses, as the screens name them.
 *
 * @return array  status => [label, colour]
 */
function erp_mail_statuses()
{
    return array(
        'queued' => array(lang('Waiting to be sent'), 'warning'),
        'sent' => array(lang('Sent'), 'success'),
        'failed' => array(lang('Not sent'), 'danger'),
    );
}

/**
 * Who an invoice's automatic e-mail goes to at this moment, or '' when this
 * is not the moment for it (the setting aside).
 *
 * The moment is the issue, or, where e-documents are in use, GIB's
 * acceptance. An invoice goes on its own once: a second acceptance notice, a
 * retry or an e-mail already sent by hand does not send it again.
 *
 * @param int    $invoice_id
 * @param string $event  'erp.invoice.created' | 'erp.invoice.edoc_changed'
 * @return string
 */
function erp_mail_auto_target($invoice_id, $event)
{
    $invoice = erp_mail_invoice($invoice_id);

    if (($invoice === null) || (erp_mail_invoice_refusal($invoice) !== '')) {
        return '';
    }

    $edocs = function_exists('erp_edoc_in_use') && erp_edoc_in_use();

    if ($edocs) {
        if (($event !== 'erp.invoice.edoc_changed') || !erp_mail_invoice_official($invoice)) {
            return '';
        }
    } elseif ($event !== 'erp.invoice.created') {
        return '';
    }

    if ((int) ($invoice['invoice_mail'] ?? 1) !== 1) {
        return '';
    }

    $to = erp_mail_invoice_recipient($invoice);

    if (($to === '') || !filter_var($to, FILTER_VALIDATE_EMAIL)) {
        return '';
    }

    if ((int) db_value("SELECT COUNT(*) FROM erp_document_mails
        WHERE doc_type = 'invoice' AND doc_id = '" . (int) $invoice['id'] . "' AND (mode = 'auto' OR status = 'sent')") > 0) {
        return '';
    }

    return $to;
}

/**
 * Called where an invoice announces itself (erp_event_invoice()): queue its
 * automatic e-mail when the store sends them and this is the moment.
 *
 * @param int    $invoice_id
 * @param string $event
 * @return void
 */
function erp_mail_auto_consider($invoice_id, $event)
{
    if (!erp_mail_auto_on()) {
        return;
    }

    $to = erp_mail_auto_target($invoice_id, $event);

    if ($to === '') {
        return;
    }

    $defaults = erp_mail_invoice_defaults(erp_mail_invoice($invoice_id));
    $mail_id = erp_mail_record('invoice', (int) $invoice_id, 'auto', $to, $defaults['subject'], $defaults['message'], 0);

    if ($mail_id > 0) {
        erp_mail_defer($mail_id);
    }
}

/**
 * Send a queued automatic e-mail once this request is over, when what the
 * writer committed can be read back.
 *
 * @param int $mail_id
 * @return void
 */
function erp_mail_defer($mail_id)
{
    static $queue = null;

    // Emptied as it is taken, like erp_archive_defer()'s: an invoice written
    // once the response is out (pg_erp_auto_invoice()) registers a new
    // shutdown function rather than joining a queue that was already sent.
    if ($queue === null) {
        $queue = array();
        register_shutdown_function(function () use (&$queue) {
            $ids = (array) $queue;
            $queue = null;

            if (empty($ids)) {
                return;
            }

            // The page is answered first where the server allows it, so
            // the person who issued the invoice does not wait on the mail.
            if (function_exists('fastcgi_finish_request')) {
                if (session_status() === PHP_SESSION_ACTIVE) {
                    session_write_close();
                }
                fastcgi_finish_request();
            }

            erp_mail_send_queue($ids);
        });
    }

    $queue[] = (int) $mail_id;
}

/**
 * Send one queued e-mail. A row whose invoice is gone (a writer that rolled
 * back) or no longer mailable is dropped as not sent, with the reason.
 *
 * @param int $mail_id
 * @return bool
 */
function erp_mail_send_queued($mail_id)
{
    $row = db_item("SELECT * FROM erp_document_mails WHERE id = '" . (int) $mail_id . "' AND status = 'queued' LIMIT 1");

    if (!is_array($row) || ((string) $row['doc_type'] !== 'invoice')) {
        return false;
    }

    $result = erp_mail_invoice_send((int) $row['doc_id'], pg_privacy_shown_address($row['to_address']), (string) $row['subject'], (string) $row['message'],
        (int) $row['created_by'], (string) $row['mode'], (int) $row['id']);

    return !empty($result['success']);
}

/**
 * Send the queued e-mails of one run and tell the bell, once for the run, of
 * the ones that did not leave. One dropped because its invoice is gone or is
 * no longer mailable tells nobody: there is nothing to send again.
 *
 * @param array $mail_ids
 * @return int[]  The invoices whose e-mail did not leave
 */
function erp_mail_send_queue($mail_ids)
{
    $unsent = array();

    foreach ((array) $mail_ids as $mail_id) {
        if (erp_mail_send_queued($mail_id)) {
            continue;
        }

        $row = db_item("SELECT doc_type, doc_id, status FROM erp_document_mails WHERE id = '" . (int) $mail_id . "' LIMIT 1");

        if (!is_array($row) || ((string) $row['doc_type'] !== 'invoice') || ((string) $row['status'] !== 'failed')) {
            continue;
        }

        $invoice = erp_mail_invoice((int) $row['doc_id']);

        if (($invoice !== null) && (erp_mail_invoice_refusal($invoice) === '')) {
            $unsent[] = (int) $row['doc_id'];
        }
    }

    if (!empty($unsent) && function_exists('erp_alert_invoice_mail_failed')) {
        erp_alert_invoice_mail_failed($unsent);
    }

    return $unsent;
}
