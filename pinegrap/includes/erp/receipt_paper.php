<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * ERP - the paper of a receipt and of a payment.
 *
 * What the other side of a movement holds in its hand: the number, the day,
 * who paid or was paid, the amount and the way it was paid, the documents it
 * was set against and what is left to pay on them. It is drawn from the books
 * each time, with the template engine, the languages and the PDF of the other
 * ERP documents, so after a change of the allocations the next one shows the
 * new state; it says of which day that is.
 *
 * It leaves the store: the till, who wrote the movement and the reasons staff
 * typed are not on it.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_ERP_ENTRY')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/cash_rounding.php');

/**
 * A receipt or a payment with everything its paper reads.
 *
 * @param int $cash_id
 * @return array|null  receipt: erp_receipt(); account: its card; cheque:
 *                     erp_cheque_for_cash(); description: as an outsider
 *                     reads it; reversed_on: Y-m-d or ''; rounding: what cash
 *                     was rounded by; settled: erp_txn_settlements() rows with
 *                     open_amount, issue_date and supplier_invoice_no;
 *                     unallocated: minor units; deposit:
 *                     erp_held_deposit_state(), with the name of the movement
 *                     it gives back as gives_back_name; as_of: Y-m-d
 */
function erp_receipt_paper($cash_id)
{
    $receipt = erp_receipt($cash_id);

    if ($receipt === null) {
        return null;
    }

    $ledger_id = (int) $receipt['ledger_id'];
    $account = erp_account((int) $receipt['account_id']);
    $movement = db_item("SELECT * FROM erp_account_transactions WHERE id = '" . $ledger_id . "' LIMIT 1");
    $rounding = pg_cash_rounding_of(array((int) $receipt['id']));

    $paper = array(
        'receipt' => $receipt,
        'account' => is_array($account) ? $account : array(),
        'cheque' => erp_cheque_for_cash((int) $receipt['id']),
        'description' => is_array($movement) ? (string) erp_outsider_statement_rows(array($movement))[0]['description'] : '',
        'reversed_on' => '',
        'rounding' => (int) ($rounding[(int) $receipt['id']]['amount'] ?? 0),
        'settled' => array(),
        'unallocated' => 0,
        'deposit' => erp_held_deposit_state($receipt) + array('gives_back_name' => ''),
        'as_of' => date('Y-m-d'),
    );

    if ((int) $receipt['reversal_id'] > 0) {
        $paper['reversed_on'] = (string) db_value("SELECT doc_date FROM erp_cash_transactions WHERE id = '" . (int) $receipt['reversal_id'] . "' LIMIT 1");
    }

    if ($paper['deposit']['gives_back'] > 0) {
        $deposit = erp_receipt($paper['deposit']['gives_back']);
        $paper['deposit']['gives_back_name'] = is_array($deposit) ? erp_receipt_name($deposit) : '';
    }

    // Money that was taken back pays nothing and is left over for nothing.
    if (!erp_receipt_paper_stands($paper)) {
        return $paper;
    }

    $settled = erp_txn_settlements($ledger_id);
    $documents = array();

    if ($settled) {
        foreach ((array) db_items("SELECT id, issue_date, supplier_invoice_no FROM erp_invoices
            WHERE id IN (" . implode(',', array_map('intval', array_column($settled, 'invoice_id'))) . ")") as $document) {
            $documents[(int) $document['id']] = $document;
        }
    }

    $returned = erp_invoices_returned_totals($documents);

    foreach ($settled as $row) {
        $id = (int) $row['invoice_id'];

        $paper['settled'][] = $row + array(
            'open_amount' => erp_invoice_open_amount(array(
                'id' => $id,
                'doc_type' => (string) $row['invoice_doc_type'],
                'grand_total' => (int) $row['grand_total'],
                'paid_total' => (int) $row['paid_total'],
                'status' => (string) $row['invoice_status'],
            ), (int) ($returned[$id] ?? 0)),
            'issue_date' => (string) ($documents[$id]['issue_date'] ?? ''),
            'supplier_invoice_no' => (string) ($documents[$id]['supplier_invoice_no'] ?? ''),
        );
    }

    $paper['unallocated'] = erp_txn_unallocated($ledger_id);

    return $paper;
}

/**
 * Whether the movement's cheque or note came back unpaid. Pure.
 *
 * @param array $paper  erp_receipt_paper()
 * @return bool
 */
function erp_receipt_paper_bounced(array $paper)
{
    return is_array($paper['cheque']) && ((string) $paper['cheque']['status'] === 'bounced');
}

/**
 * Whether the money still counts: not cancelled, and not a cheque's that came
 * back unpaid. Pure.
 *
 * @param array $paper  erp_receipt_paper()
 * @return bool
 */
function erp_receipt_paper_stands(array $paper)
{
    return ((int) $paper['receipt']['reversal_id'] <= 0) && !erp_receipt_paper_bounced($paper);
}

/**
 * Why a movement has no paper, or ''. The row that sends a bounced cheque
 * back is written as a payment, or as a receipt for one the store gave, but
 * nobody was paid by it: the paper of the movement it undoes says so.
 *
 * @param array $paper  erp_receipt_paper()
 * @return string
 */
function erp_receipt_paper_refusal(array $paper)
{
    if (!erp_receipt_paper_bounced($paper) || ((int) $paper['cheque']['close_cash_id'] !== (int) $paper['receipt']['id'])) {
        return '';
    }

    return lang('This movement sends a bounced cheque or note back and pays nobody, so it has no paper. The paper of the movement that took the cheque in or gave it says that it was returned unpaid.');
}

/**
 * Why a paper is not e-mailed, or ''. A cancelled one is not, like the other
 * ERP documents.
 *
 * @param array $paper  erp_receipt_paper()
 * @return string
 */
function erp_receipt_mail_refusal(array $paper)
{
    if (($refusal = erp_receipt_paper_refusal($paper)) !== '') {
        return $refusal;
    }

    return ((int) $paper['receipt']['reversal_id'] > 0) ? lang('A cancelled document is not sent.') : '';
}

/**
 * How the money was paid, a cheque or a note with what is written on it.
 *
 * @param array $paper  erp_receipt_paper()
 * @return string
 */
function erp_receipt_paper_method(array $paper)
{
    $methods = array(
        'cash' => lang('Cash'),
        'transfer' => lang('Bank transfer'),
        'card' => lang('Card'),
        'cheque' => lang('Cheque'),
        'other' => lang('Other'),
    );
    $method = (string) $paper['receipt']['payment_method'];
    $cheque = $paper['cheque'];

    if (!is_array($cheque)) {
        return $methods[$method] ?? $method;
    }

    $kinds = erp_cheque_kinds();
    $due = erp_document_date($cheque['due_date']);

    return implode(' · ', array_filter(array(
        trim(($kinds[(string) $cheque['kind']] ?? '') . ' ' . (string) $cheque['serial_no']),
        trim((string) $cheque['bank_name']),
        ($due !== '') ? lang('Due Date') . ' ' . $due : '',
    ), 'strlen'));
}

/**
 * What the paper is called in a sentence: "Receipt PGFR2026000000012", or by
 * its day when it was written before receipts had numbers.
 *
 * @param array $receipt  erp_receipt()
 * @return string
 */
function erp_receipt_paper_name(array $receipt)
{
    $kind = ((string) $receipt['doc_type'] === 'payment') ? lang('Payment') : lang('Receipt');
    $number = trim((string) ($receipt['full_number'] ?? ''));

    return $kind . ' ' . (($number !== '') ? $number : erp_document_date($receipt['doc_date']));
}

/**
 * Everything the template sees. Called while the reader's language is held.
 *
 * @param array $paper  erp_receipt_paper()
 * @return array  seller, account, receipt, documents, label, language, paper, generated_at
 */
function erp_receipt_paper_data(array $paper)
{
    $receipt = $paper['receipt'];
    $card = $paper['account'];
    $is_payment = ((string) $receipt['doc_type'] === 'payment');
    $currency = strtoupper(trim((string) $receipt['currency']));
    $base = erp_base_currency();
    $is_foreign = erp_document_rate_shown($currency, $receipt['exchange_rate'], $base);
    $stands = erp_receipt_paper_stands($paper);
    $money = function ($minor) use ($currency) {
        return erp_money_out_currency((int) $minor, $currency);
    };

    // What was typed about a person goes with the person.
    $erased = pg_privacy_order_erased(array(
        'billing_email_address' => $card['email'] ?? '',
        'billing_first_name' => $card['title'] ?? '',
    ));

    $account = array(
        'title' => (string) $receipt['account_title'],
        'tax_number' => (string) $receipt['account_tax_number'],
        'tax_office' => (string) ($card['tax_office'] ?? ''),
        'address' => (string) ($card['address'] ?? ''),
        'district' => (string) ($card['district'] ?? ''),
        'city' => (string) ($card['city'] ?? ''),
        'state' => (string) ($card['state'] ?? ''),
        'country' => (string) ($card['country_code'] ?? ''),
        'postcode' => (string) ($card['postcode'] ?? ''),
        'email' => pg_privacy_shown_address($card['email'] ?? ''),
        'phone' => (string) ($card['phone'] ?? ''),
    );
    $account['locality'] = erp_address_locality($account, $account['country']);
    $account['address_lines'] = erp_template_text_rows(erp_address_lines($account, $account['country']));

    $documents = array();

    foreach ($paper['settled'] as $row) {
        $documents[] = array(
            'number' => (string) $row['full_number'],
            // The supplier knows its invoice by its own number.
            'their_number' => ($is_payment && ((string) $row['supplier_invoice_no'] !== (string) $row['full_number'])) ? (string) $row['supplier_invoice_no'] : '',
            'date' => erp_document_date($row['issue_date']),
            'amount' => $money($row['amount']),
            'amount_base' => $is_foreign ? erp_money_out((int) $row['amount_base']) : '',
            'open' => erp_money_out_currency((int) $row['open_amount'], strtoupper(trim((string) $row['invoice_currency']))),
        );
    }

    $returned_text = '';

    if (erp_receipt_paper_bounced($paper)) {
        $returned_text = lang(array(
            'string' => ((string) $paper['cheque']['kind'] === 'note') ? 'The promissory note was returned unpaid on {var:1}.' : 'The cheque was returned unpaid on {var:1}.',
            'vars' => erp_document_date($paper['cheque']['closed_date']),
        ));
    }

    // A deposit to be given back is held, not waiting for a document.
    $unallocated = $stands ? (int) $paper['unallocated'] : 0;
    $is_deposit = $stands && ((int) $paper['deposit']['mark'] === 1);
    $given_back = $is_deposit ? (int) array_sum(array_column($paper['deposit']['given'], 'amount')) : 0;
    $as_of = '';

    if (($documents !== array()) || ($unallocated > 0) || $is_deposit) {
        $as_of = lang(array(
            'string' => $is_deposit ? 'The deposit still held and what is left to pay are told as of {var:1}.' : 'What is left to pay and what is not set against a document are told as of {var:1}.',
            'vars' => erp_document_date($paper['as_of']),
        ));
    }

    return array(
        'seller' => erp_document_seller(erp_document_seller_kept((int) $receipt['created_at'])),
        'account' => $account,
        'receipt' => array(
            'title' => $is_payment ? lang('PAYMENT VOUCHER') : lang('RECEIPT'),
            'name' => erp_receipt_paper_name($receipt),
            'is_payment' => $is_payment,
            'full_number' => trim((string) ($receipt['full_number'] ?? '')),
            'date' => erp_document_date($receipt['doc_date']),
            'payment_method' => $erased ? erp_receipt_paper_method(array('cheque' => null) + $paper) : erp_receipt_paper_method($paper),
            'amount' => $money($receipt['amount']),
            'currency' => $currency,
            'is_foreign' => $is_foreign,
            'exchange_rate' => $is_foreign ? erp_fx_rate_text((float) $receipt['exchange_rate']) : '',
            'amount_base' => $is_foreign ? erp_money_out((int) $receipt['amount_base']) : '',
            'rounding' => ((int) $paper['rounding'] !== 0)
                ? lang(array('string' => '{var:1}; it stands for {var:2}', 'vars' => array($money($paper['rounding']), $money((int) $receipt['amount'] + (int) $paper['rounding']))))
                : '',
            // A cheque's own words, in the language of who recorded it, only
            // repeat what the way of paying says.
            'notes' => ($erased || (is_array($paper['cheque']) && ((int) $paper['cheque']['open_cash_id'] === (int) $receipt['id']))) ? '' : trim((string) $paper['description']),
            'is_cancelled' => ((int) $receipt['reversal_id'] > 0),
            'cancelled_text' => ((int) $receipt['reversal_id'] > 0) ? lang(array('string' => 'Cancelled on {var:1}', 'vars' => erp_document_date($paper['reversed_on']))) : '',
            'returned_text' => $returned_text,
            'has_documents' => ($documents !== array()),
            'unallocated' => (($unallocated > 0) || $is_deposit) ? $money($unallocated) : '',
            'given_back' => ($given_back > 0) ? $money($given_back) : '',
            'gives_back' => ($paper['deposit']['gives_back_name'] !== '') ? lang(array('string' => 'Gives back the deposit of {var:1}', 'vars' => $paper['deposit']['gives_back_name'])) : '',
            'as_of' => $as_of,
        ),
        'documents' => $documents,
        'label' => erp_receipt_paper_labels($is_payment, $account['country'], $is_deposit),
        'language' => (string) lang(array('info' => '')),
        'paper' => erp_paper_size(),
        'generated_at' => erp_document_date(date('Y-m-d H:i:s'), 'date and time'),
    );
}

/**
 * The captions of the paper, in the language held.
 *
 * @param bool   $is_payment
 * @param string $country     The account's
 * @param bool   $is_deposit  it is held to be given back
 * @return array  name => caption
 */
function erp_receipt_paper_labels($is_payment, $country, $is_deposit = false)
{
    return array(
        'number' => $is_payment ? lang('Payment No') : lang('Receipt No'),
        'date' => lang('Date'),
        'payment_method' => lang('Payment Method'),
        'exchange_rate' => lang(array('string' => 'Exchange Rate ({var:1})', 'vars' => array(erp_base_currency()))),
        'party' => $is_payment ? lang('PAID TO') : lang('RECEIVED FROM'),
        'tax_id' => erp_tax_id_label(),
        'account_tax_id' => erp_tax_id_label((string) $country),
        'tax_office' => lang('Tax Office'),
        'amount' => $is_payment ? lang('Amount paid') : lang('Amount received'),
        'rounding' => lang('Cash rounding'),
        'description' => lang('Description'),
        'documents' => $is_payment ? lang('The payment was set against') : lang('The receipt was set against'),
        'document' => lang('Document'),
        'your_number' => lang('Your document number'),
        'document_date' => lang('Document date'),
        'settled' => lang('Amount set against it'),
        'open' => lang('Left to pay on it'),
        'unallocated' => $is_deposit ? lang('Held as a deposit, to be given back') : lang('Not set against any document'),
        'given_back' => lang('Given back so far'),
        'cancelled' => lang('CANCELLED'),
        'generated_at' => lang('Generated at'),
    );
}

/**
 * The paper as a complete HTML document, in the account's language.
 *
 * @param int        $cash_id
 * @param array|null $paper  erp_receipt_paper(), when the caller has it
 * @return string|false  false when there is no such movement or it has no paper
 */
function erp_receipt_paper_html($cash_id, $paper = null)
{
    $paper = ($paper === null) ? erp_receipt_paper($cash_id) : $paper;

    if (($paper === null) || (erp_receipt_paper_refusal($paper) !== '')) {
        return false;
    }

    return erp_outsider_lang(erp_account_language($paper['receipt']['account_id']), function () use ($paper) {
        return erp_template_render((string) @file_get_contents(PG_FUNCTIONS_DIR . '/includes/erp/templates/receipt.html'), erp_receipt_paper_data($paper));
    });
}

/**
 * What the paper's PDF cannot draw (erp_pdf_letters()).
 *
 * @param array $paper  erp_receipt_paper()
 * @return array
 */
function erp_receipt_paper_letters(array $paper)
{
    return erp_pdf_letters(erp_receipt_paper_html((int) $paper['receipt']['id'], $paper), function () use ($paper) {
        return erp_receipt_paper_data($paper);
    });
}

/**
 * The paper's file name, without the extension: its number, or its day.
 *
 * @param array $receipt  erp_receipt()
 * @return string
 */
function erp_receipt_file_name(array $receipt)
{
    $name = trim((string) preg_replace('/[^A-Za-z0-9._-]+/', '_', (string) ($receipt['full_number'] ?? '')), '_');

    return ($name !== '') ? $name : ((((string) $receipt['doc_type'] === 'payment') ? 'payment_' : 'receipt_') . $receipt['doc_date']);
}

/**
 * What a new e-mail of the paper starts with, in the account's language.
 *
 * @param array $paper  erp_receipt_paper()
 * @return array ['to', 'subject', 'message']
 */
function erp_receipt_mail_defaults(array $paper)
{
    $to = erp_mail_paper_recipient($paper['account']['email'] ?? '', $paper['account']['invoice_email'] ?? '');

    return erp_outsider_lang(erp_account_language($paper['receipt']['account_id']), function () use ($paper, $to) {
        if (erp_receipt_paper_bounced($paper)) {
            $message = lang('The cheque or note this paper is about was returned unpaid. The paper is attached to this e-mail.');
        } else {
            $message = ((string) $paper['receipt']['doc_type'] === 'payment')
                ? lang('We have made a payment to you. Its details are attached to this e-mail.')
                : lang('We have received your payment. The receipt is attached to this e-mail.');
        }

        return array(
            'to' => $to,
            'subject' => ORGANIZATION_NAME . ' - ' . erp_receipt_paper_name($paper['receipt']),
            'message' => $message,
        );
    });
}

/**
 * E-mail the paper as a PDF and record it with the movement.
 *
 * @param int    $cash_id
 * @param string $to       Addresses, comma separated
 * @param string $subject
 * @param string $message  The covering text
 * @param int    $user_id
 * @return array ['success' => bool, 'error' => string, 'field' => 'mail_to' | '_error']
 */
function erp_receipt_mail_send($cash_id, $to, $subject, $message, $user_id = 0)
{
    $mail_id = 0;
    $file = '';
    $fail = function ($error, $field = '_error') use (&$mail_id, &$file) {
        erp_mail_settle($mail_id, false, $file, $error);

        return array('success' => false, 'error' => $error, 'field' => $field);
    };

    $paper = erp_receipt_paper($cash_id);

    if ($paper === null) {
        return $fail(lang('The receipt could not be found.'));
    }

    if (!erp_mail_ready()) {
        return $fail(lang('Sending documents by e-mail comes with the software update; run the update to use it.'));
    }

    if (($refusal = erp_receipt_mail_refusal($paper)) !== '') {
        return $fail($refusal);
    }

    $addresses = erp_mail_addresses($to);

    if ($addresses['error'] !== '') {
        return $fail($addresses['error'], 'mail_to');
    }

    $defaults = erp_receipt_mail_defaults($paper);
    $subject = (trim((string) $subject) !== '') ? mb_substr(trim((string) $subject), 0, 255) : $defaults['subject'];
    $message = (trim((string) $message) !== '') ? mb_substr(trim((string) $message), 0, 5000) : $defaults['message'];
    $sender = erp_reconciliation_sender();

    if ($sender === '') {
        return $fail(lang('The store has no e-mail address to send from. Set one in Site Settings › Ecommerce › Store.'));
    }

    $mail_id = erp_mail_record('receipt', (int) $cash_id, 'manual', implode(', ', $addresses['addresses']), $subject, $message, $user_id);
    $html = erp_receipt_paper_html($cash_id, $paper);
    $pdf = ($html !== false) ? erp_invoice_pdf($html) : false;

    if ($pdf === false) {
        return $fail(lang('The PDF library is not installed.'));
    }

    $file = erp_receipt_file_name($paper['receipt']) . '.pdf';

    $sent = email(array(
        'to' => $addresses['addresses'],
        'from_name' => ORGANIZATION_NAME,
        'from_email_address' => $sender,
        'reply_to' => $sender,
        'subject' => $subject,
        'format' => 'html',
        'body' => erp_outsider_lang(erp_account_language($paper['receipt']['account_id']), function () use ($paper, $message, $sender) {
            return erp_receipt_mail_html($paper, $message, $sender);
        }),
        'type' => 'system',
        'attachments' => array(array('name' => $file, 'content' => $pdf, 'type' => 'application/pdf')),
    ));

    if (!$sent) {
        return $fail(pg_mail_failure_sentence(lang('The e-mail could not be sent.')));
    }

    erp_mail_settle($mail_id, true, $file, '');

    log_activity(pg_log_lang(array(
        'string' => ((string) $paper['receipt']['doc_type'] === 'payment') ? 'erp payment {var:1} was e-mailed to {var:2}' : 'erp receipt {var:1} was e-mailed to {var:2}',
        'vars' => array(erp_receipt_name($paper['receipt']), implode(', ', $addresses['addresses'])),
    )), (string) ($_SESSION['sessionusername'] ?? ''));

    return array('success' => true, 'error' => '', 'field' => '');
}

/**
 * The e-mail itself: the covering text and the movement's figures.
 *
 * @param array  $paper  erp_receipt_paper()
 * @param string $message
 * @param string $sender
 * @return string
 */
function erp_receipt_mail_html(array $paper, $message, $sender)
{
    $paragraph = 'font-size: 14px; margin: 0 0 12px 0;';
    $cell = 'font-size: 14px; padding: 4px 16px 4px 0; vertical-align: top;';
    $data = erp_receipt_paper_data($paper);
    $title = trim((string) $data['account']['title']);
    $output_rows = '';

    foreach (array(
        array($data['label']['number'], $data['receipt']['full_number']),
        array($data['label']['date'], $data['receipt']['date']),
        array($data['label']['amount'], $data['receipt']['amount']),
        array($data['label']['payment_method'], $data['receipt']['payment_method']),
    ) as $row) {
        $output_rows .= ($row[1] === '') ? '' : '<tr><td style="' . $cell . ' color: #666666;">' . h($row[0]) . '</td><td style="' . $cell . ' font-weight: bold;">' . h($row[1]) . '</td></tr>';
    }

    return '<!DOCTYPE html>
<html>
<head>
<meta charset="utf-8">
<title>' . h($data['receipt']['name']) . '</title>
</head>
<body style="font-family: Arial, Helvetica, sans-serif; color: #222222; background: #ffffff; margin: 0; padding: 20px;">
    <div style="max-width: 640px; margin: 0 auto;">
        <h2 style="font-size: 18px; margin: 0 0 16px 0;">' . h(ORGANIZATION_NAME) . ' &middot; ' . h($data['receipt']['name']) . '</h2>
        ' . (($title !== '') ? '<p style="' . $paragraph . '">' . h(lang(array('string' => 'Dear {var:1},', 'vars' => $title))) . '</p>' : '') . '
        <p style="' . $paragraph . '">' . nl2br(h(trim((string) $message))) . '</p>
        <table style="border-collapse: collapse; margin: 8px 0 16px 0;">' . $output_rows . '</table>' . (($data['receipt']['returned_text'] !== '') ? '
        <p style="' . $paragraph . ' font-weight: bold;">' . h($data['receipt']['returned_text']) . '</p>' : '') . '
        <p style="' . $paragraph . '">' . h(lang('If you have a question about this payment, simply reply to this e-mail.')) . '</p>
        <p style="' . $paragraph . '">' . h(ORGANIZATION_NAME) . (($sender !== '') ? '<br>' . h($sender) : '') . '</p>
    </div>
</body>
</html>';
}
