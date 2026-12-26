<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * ERP - an account's statement for a period, as a PDF.
 *
 * The sheet a customer or a supplier is handed: the opening balance, every
 * movement with its running balance, the closing balance and who owes whom,
 * in the account's language and in the words an outsider reads
 * (movement_words.php). The figures are the ledger's own
 * (erp_account_statement(), erp_reconciliation_balance()) and the PDF is
 * drawn by the invoice's renderer. Nothing is written and nothing is kept.
 *
 * Loaded by its own doors, not by the ERP's bootstrap.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_ERP_ENTRY')) {
    exit;
}

if (!defined('ERP_STATEMENT_PDF_MAX_ROWS')) {
    // More movements than this and the earliest ones are folded into the
    // opening balance, and the sheet says how many. The renderer's time and
    // memory grow faster than the rows: 400 take two seconds and 75 MB,
    // 1000 take nearly ten and 285 MB.
    define('ERP_STATEMENT_PDF_MAX_ROWS', 400);
}

/**
 * A day as an address or a form gives it: Y-m-d, or '' for anything else.
 * Pure.
 *
 * @param mixed $value
 * @return string
 */
function erp_statement_pdf_day($value)
{
    $value = is_scalar($value) ? trim((string) $value) : '';

    if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})\z/', $value, $part)) {
        return '';
    }

    return checkdate((int) $part[2], (int) $part[3], (int) $part[1]) ? $value : '';
}

/**
 * The period of a statement. An empty end is open; ends given the wrong way
 * round are turned, since no movement lies in such a period and the closing
 * figure would be the later day's opening one. Pure.
 *
 * @param mixed $from
 * @param mixed $to
 * @return array  from and to, Y-m-d or ''
 */
function erp_statement_pdf_period($from, $to)
{
    $from = erp_statement_pdf_day($from);
    $to = erp_statement_pdf_day($to);

    if (($from !== '') && ($to !== '') && ($from > $to)) {
        return array('from' => $to, 'to' => $from);
    }

    return array('from' => $from, 'to' => $to);
}

/**
 * The document number of a movement and the words left beside it. An invoice
 * and a return are described by their number alone, a receipt by its number
 * or by what staff wrote for its reader. A movement that only points at
 * another document (a cancellation, an exchange difference) names it in its
 * words and has no number of its own. Pure but for lang().
 *
 * @param array $row  one of erp_outsider_statement_rows()
 * @return array  number and text
 */
function erp_statement_pdf_words(array $row)
{
    $type = (string) ($row['doc_type'] ?? '');
    $text = trim((string) ($row['description'] ?? ''));

    if ((string) ($row['kind'] ?? '') === 'opening') {
        return array('number' => '', 'text' => lang('Opening balance'));
    }

    if (in_array($type, array('invoice', 'return'), true)) {
        return array('number' => $text, 'text' => ($type === 'invoice') ? lang('Invoice') : lang('Return'));
    }

    if (!in_array($type, array('collection', 'payment'), true)) {
        return array('number' => '', 'text' => $text);
    }

    $number = trim((string) ($row['full_number'] ?? ''));
    $number = ($number !== '') ? $number : ('#' . (int) ($row['doc_id'] ?? 0));
    $word = ($type === 'collection') ? lang('Receipt') : lang('Payment');

    // The words may hold the number already: "Receipt #12".
    if ($text === ($word . ' ' . $number)) {
        $text = '';
    } elseif (strpos($text, $number . ' · ') === 0) {
        $text = substr($text, strlen($number . ' · '));
    }

    return array('number' => $number, 'text' => ($text === '') ? $word : $text);
}

/**
 * A statement in the account's own currency: the movements made in it with
 * their running balance. A movement in another currency stays in the list
 * and adds nothing, as in the account's own-currency balance
 * (erp_account_refresh_balance()). Pure.
 *
 * @param array  $rows      erp_account_statement()['rows']
 * @param int    $opening   in $currency
 * @param string $currency
 * @return array  the rows with figure, figure_currency, running and counted
 */
function erp_statement_pdf_own_rows(array $rows, $opening, $currency)
{
    $running = (int) $opening;

    foreach ($rows as $index => $row) {
        $row_currency = strtoupper(trim((string) $row['currency']));
        $counted = ($row_currency === $currency);

        if ($counted) {
            $running += ((string) $row['direction'] === 'debit') ? (int) $row['amount'] : -((int) $row['amount']);
        }

        $rows[$index]['figure'] = (int) $row['amount'];
        $rows[$index]['figure_currency'] = $row_currency;
        $rows[$index]['running'] = $running;
        $rows[$index]['counted'] = $counted;
    }

    return $rows;
}

/**
 * Who owes whom, in the reconciliation letter's own sentences.
 *
 * @param int    $balance  signed; positive is owed to the store
 * @param string $currency
 * @param string $day      the day as it is printed
 * @return string
 */
function erp_statement_pdf_sentence($balance, $currency, $day)
{
    $amount = erp_money_out_currency(abs((int) $balance), $currency, false);

    if ((int) $balance > 0) {
        return lang(array('string' => 'As of {var:1}, your account in our records shows a debit balance of {var:2} in our favour.', 'vars' => array($day, $amount)));
    }

    if ((int) $balance < 0) {
        return lang(array('string' => 'As of {var:1}, your account in our records shows a credit balance of {var:2} in your favour.', 'vars' => array($day, $amount)));
    }

    return lang(array('string' => 'As of {var:1}, your account in our records shows a zero balance.', 'vars' => $day));
}

/**
 * Everything the sheet says of one account for a period. Called while the
 * account's language is held (erp_statement_pdf_html()).
 *
 * An account kept in another currency than the store's is written in its
 * own. Money of a third currency on it is listed in that currency and not
 * added; what it comes to is then told in the store's currency as well.
 *
 * @param int    $account_id
 * @param string $from  Y-m-d, '' for the beginning
 * @param string $to    Y-m-d, '' for everything
 * @return array|false  false when the account does not exist
 */
function erp_statement_pdf_data($account_id, $from = '', $to = '')
{
    $account = erp_account((int) $account_id);

    if (!is_array($account)) {
        return false;
    }

    $account_id = (int) $account['id'];
    $period = erp_statement_pdf_period($from, $to);
    $statement = erp_account_statement($account_id, $period['from'], $period['to']);
    $rows = $statement['rows'];
    $last = $rows ? (string) $rows[count($rows) - 1]['doc_date'] : '';

    // An end that has not come yet tells the balance of today, or of a later
    // movement that is in the books already.
    $as_of = max(date('Y-m-d'), $last);
    $as_of = ($period['to'] !== '') ? min($period['to'], $as_of) : $as_of;

    $base = erp_base_currency();
    $currency = strtoupper(trim((string) $account['currency']));
    $own = erp_fx_enabled() && ($currency !== '') && ($currency !== $base);
    $currency = $own ? $currency : $base;
    $opening = (int) $statement['opening'];
    $end = null;

    if ($own) {
        $end = erp_reconciliation_balance($account_id, ($period['to'] !== '') ? $period['to'] : '9999-12-31');
        $opening = ($period['from'] !== '')
            ? (int) erp_reconciliation_balance($account_id, date_create($period['from'])->modify('-1 day')->format('Y-m-d'))['fc'] : 0;
        $rows = erp_statement_pdf_own_rows($rows, $opening, $currency);
        $closing = (int) $end['fc'];
    } else {
        $closing = (int) $statement['closing'];
    }

    $folded = max(0, count($rows) - (int) ERP_STATEMENT_PDF_MAX_ROWS);

    if ($folded > 0) {
        $opening = (int) $rows[$folded - 1][$own ? 'running' : 'running_balance'];
        $rows = array_slice($rows, $folded);
    }

    // The sheet leaves the store: a reason staff typed stays in the books.
    $movements = array();
    $others = false;
    $fx = erp_fx_enabled();

    foreach (erp_outsider_statement_rows($rows) as $row) {
        $words = erp_statement_pdf_words($row);
        $row_currency = strtoupper(trim((string) $row['currency']));

        if ($own) {
            $figure = erp_money_out_currency($row['figure'], $row['figure_currency'], false);
            $figure = $row['counted'] ? $figure : ('(' . $figure . ')');
            $others = $others || !$row['counted'];
        } else {
            $figure = erp_money_out((int) $row['amount_base'], false);

            if ($fx && ($row_currency !== '') && ($row_currency !== $base)) {
                $figure .= ' (' . erp_money_out_currency((int) $row['amount'], $row_currency, false) . ')';
            }
        }

        $debit = ((string) $row['direction'] === 'debit');
        $movements[] = array(
            'date' => erp_document_date($row['doc_date']),
            'number' => $words['number'],
            'description' => $words['text'],
            'debit' => $debit ? $figure : '',
            'credit' => $debit ? '' : $figure,
            'balance' => erp_money_out_currency((int) ($own ? $row['running'] : $row['running_balance']), $currency),
        );
    }

    $day = erp_document_date($as_of);
    $sentence = erp_statement_pdf_sentence($closing, $currency, $day);

    // Money of another currency is on the account too: its own-currency
    // figure is a part of the position, so the whole is told first.
    if ($own && ((int) $end['other'] !== 0)) {
        $sentence = trim(erp_statement_pdf_sentence((int) $end['base'], $base, $day)
            . ' ' . erp_reconciliation_fc_sentence($closing, (int) $end['base'], $currency, (int) $end['other']));
    }

    $first = ($period['from'] !== '') ? $period['from'] : ($statement['rows'] ? (string) $statement['rows'][0]['doc_date'] : '');
    $constant = function ($name) {
        return defined($name) ? trim((string) constant($name)) : '';
    };
    $logo = erp_document_logo();
    $seller = array(
        'title' => $constant('ORGANIZATION_NAME'),
        'address_1' => $constant('ORGANIZATION_ADDRESS_1'),
        'address_2' => $constant('ORGANIZATION_ADDRESS_2'),
        'city' => $constant('ORGANIZATION_CITY'),
        'state' => $constant('ORGANIZATION_STATE'),
        'zip_code' => $constant('ORGANIZATION_ZIP_CODE'),
        'country' => $constant('ORGANIZATION_COUNTRY'),
        'vkn' => $constant('ERP_SELLER_VKN'),
        'tax_office' => $constant('ERP_SELLER_TAX_OFFICE'),
        'web_address' => $constant('ERP_WEB_ADDRESS'),
        'logo_data_uri' => $logo['data_uri'],
    );
    $seller['address_lines'] = erp_template_text_rows(erp_seller_lines($seller));
    $party = array(
        'title' => (string) $account['title'],
        'tax_number' => (string) $account['tax_number'],
        'tax_office' => (string) $account['tax_office'],
        'address' => (string) $account['address'],
        'district' => (string) $account['district'],
        'city' => (string) $account['city'],
        'state' => (string) ($account['state'] ?? ''),
        'country' => (string) $account['country_code'],
        'postcode' => (string) $account['postcode'],
    );
    $party['address_lines'] = erp_template_text_rows(erp_address_lines($party, $party['country']));

    return array(
        'seller' => $seller,
        'account' => $party,
        'statement' => array(
            'period' => ($first !== '') ? ($day === erp_document_date($first) ? $day : (erp_document_date($first) . ' – ' . $day)) : $day,
            'currency' => $currency,
            'opening_balance' => erp_money_out_currency($opening, $currency),
            'closing_balance' => erp_money_out_currency($closing, $currency),
            'sentence' => $sentence,
            'has_movements' => (count($movements) > 0),
            'folded_sentence' => ($folded > 0) ? lang(array('string' => 'The opening balance includes {var:1} earlier movement(s) in this period that are not listed.', 'vars' => $folded)) : '',
            'others_sentence' => $others ? lang('A figure in brackets is in another currency than your account\'s and is not added to this balance.') : '',
        ),
        'movements' => $movements,
        'label' => array(
            'title' => lang('Statement'),
            'period' => lang('Period'),
            'currency' => lang('Currency'),
            'tax_id' => erp_tax_id_label(),
            'account_tax_id' => erp_tax_id_label($party['country']),
            'tax_office' => lang('Tax Office'),
            'to' => lang('Account'),
            'date' => lang('Date'),
            'number' => lang('Document number'),
            'description' => lang('Description'),
            'debit' => lang('Debit'),
            'credit' => lang('Credit'),
            'balance' => lang('Balance'),
            'opening_balance' => lang('Opening Balance'),
            'closing_balance' => lang('Closing Balance'),
            'no_movements' => lang('There were no movements in this period.'),
            'generated_at' => lang('Generated at'),
            'page' => lang('Page'),
        ),
        'language' => (string) lang(array('info' => '')),
        'paper' => erp_paper_size(),
        'generated_at' => erp_document_date(date('Y-m-d H:i:s'), 'date and time'),
    );
}

/**
 * The statement as HTML, in the account's language.
 *
 * @param int    $account_id
 * @param string $from  Y-m-d or ''
 * @param string $to    Y-m-d or ''
 * @return string|false  false when the account does not exist
 */
function erp_statement_pdf_html($account_id, $from = '', $to = '')
{
    return erp_outsider_lang(erp_account_language($account_id), function () use ($account_id, $from, $to) {
        $data = erp_statement_pdf_data($account_id, $from, $to);

        return ($data === false) ? false
            : erp_template_render((string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/erp/templates/statement_default.html'), $data);
    });
}

/**
 * The statement of one account for a period as a PDF.
 *
 * @param int    $account_id
 * @param string $from  Y-m-d, '' for the beginning
 * @param string $to    Y-m-d, '' for everything
 * @return string|false  false when the account does not exist or the PDF library is missing
 */
function erp_account_statement_pdf($account_id, $from = '', $to = '')
{
    $html = erp_statement_pdf_html($account_id, $from, $to);

    return ($html === false) ? false : erp_invoice_pdf($html);
}

/**
 * The name the file is saved under, without its extension. Pure.
 *
 * @param int   $account_id
 * @param array $period  erp_statement_pdf_period()
 * @return string
 */
function erp_statement_pdf_file_name($account_id, array $period)
{
    return implode('_', array_filter(array('statement-' . (int) $account_id, $period['from'], $period['to']), 'strlen'));
}
