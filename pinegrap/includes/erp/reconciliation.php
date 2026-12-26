<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * ERP - the account reconciliation letter.
 *
 * A letter to a counterparty: "as of this date our records show this balance
 * on your account; here are the movements behind it; please tell us whether
 * you agree". It is read from the ledger and rendered like the invoice and the
 * delivery note - the same template engine, the same PDF library. Nothing is
 * written: a reconciliation letter is a statement of what the books say, and
 * the books are not changed by sending one.
 *
 * The figures are the ledger's, taken as of a date, so a letter for the end
 * of last month says what the account looked like then even when movements
 * have been posted since. The cached balance on the account row is never
 * used here for the same reason.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_ERP_ENTRY')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/erp/fiscal_year.php');


if (!defined('ERP_RECONCILIATION_MAX_ROWS')) {
    // More than this many movements in the period and the earliest ones are
    // folded into the opening balance; the letter says how many. A statement
    // that runs to forty pages is not read, and the closing figure is what the
    // counterparty is asked to agree to.
    define('ERP_RECONCILIATION_MAX_ROWS', 400);
}

if (!defined('ERP_RECONCILIATION_MAX_REPLY_DAYS')) {
    define('ERP_RECONCILIATION_MAX_REPLY_DAYS', 90);
}

/**
 * Normalise what the screen or the URL asked for.
 *
 * Dates arrive as Y-m-d. The balance date cannot be after today (a balance as
 * of tomorrow is a forecast, not a statement) and the period cannot start
 * after it ends. Anything unusable falls back to a default rather than to an
 * error: a letter can always be produced.
 *
 * @param array $input  as_of, from, reply_days (all optional)
 * @return array  ['as_of' => Y-m-d, 'from' => Y-m-d, 'reply_days' => int]
 */
function erp_reconciliation_options($input)
{
    $input = (array) $input;
    $today = date('Y-m-d');

    // An array (?as_of[]=x) is no date: it wrote "Array to string conversion".
    $valid = function ($value) {
        $value = is_scalar($value) ? trim((string) $value) : '';

        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
            return '';
        }

        $parts = explode('-', $value);

        return checkdate((int) $parts[1], (int) $parts[2], (int) $parts[0]) ? $value : '';
    };

    $as_of = $valid($input['as_of'] ?? '');
    if (($as_of === '') || ($as_of > $today)) {
        $as_of = $today;
    }

    $from = $valid($input['from'] ?? '');
    if (($from === '') || ($from > $as_of)) {
        $from = erp_fiscal_year_of($as_of, erp_fiscal_year_start())['first'];
    }

    // One number: an array (?reply_days[]=x) cast to 1 and gave the
    // counterparty one day.
    $reply_days = is_scalar($input['reply_days'] ?? null) ? (int) $input['reply_days'] : 7;
    if (($reply_days < 0) || ($reply_days > ERP_RECONCILIATION_MAX_REPLY_DAYS)) {
        $reply_days = 7;
    }

    return array('as_of' => $as_of, 'from' => $from, 'reply_days' => $reply_days);
}

/**
 * The letter's reference: date and account, readable and reproducible, so
 * two letters for the same account and date carry the same reference and a
 * reply can quote it. It is not a document number and spends nothing from
 * any series.
 *
 * @param int    $account_id
 * @param string $as_of  Y-m-d
 * @return string
 */
function erp_reconciliation_reference($account_id, $as_of)
{
    return 'MUT-' . str_replace('-', '', (string) $as_of) . '-' . (int) $account_id;
}

/**
 * The day a reply is asked for by. The letter says "within N days, by
 * <date>", and the counterparty reads the days from the day the letter is
 * written, so the term runs from today, or from the balance date should that
 * be later. Counting from an earlier balance date gave fewer days than the
 * letter names. Pure.
 *
 * @param string $as_of       Y-m-d, the balance date
 * @param int    $reply_days  0 for no deadline
 * @param string $today       Y-m-d
 * @return string  Y-m-d, or '' when no deadline is asked
 */
function erp_reconciliation_reply_by($as_of, $reply_days, $today)
{
    $reply_days = (int) $reply_days;

    if ($reply_days <= 0) {
        return '';
    }

    $start = max((string) $as_of, (string) $today);

    return date_create($start)->modify('+' . $reply_days . ' days')->format('Y-m-d');
}

/**
 * An account's position as of a date, straight from the ledger.
 *
 * Positive is a debit balance (the counterparty owes the store), negative a
 * credit balance (the store owes the counterparty) - the ledger's own sign.
 * The own-currency figure counts only the movements made in the account's
 * currency, the way erp_account_refresh_balance() does. other is what the
 * movements in any other currency come to: not zero, the own-currency figure
 * is only a part of the position. An exchange difference is left out of it,
 * since it only evens out the rates of the account's own currency.
 *
 * @param int    $account_id
 * @param string $as_of  Y-m-d, inclusive
 * @return array  ['base' => int kurus, 'fc' => int, 'other' => int (base kurus), 'currency' => string]
 */
function erp_reconciliation_balance($account_id, $as_of)
{
    $account_id = (int) $account_id;
    $currency = strtoupper(trim((string) db_value("SELECT currency FROM erp_accounts WHERE id = '" . $account_id . "' LIMIT 1")));

    $base = (int) db_value("SELECT COALESCE(SUM(CASE WHEN direction = 'debit' THEN amount_base ELSE -amount_base END), 0)
        FROM erp_account_transactions
        WHERE account_id = '" . $account_id . "' AND doc_date <= '" . escape($as_of) . "'");

    $fc = $base;
    $other = 0;
    if (($currency !== '') && ($currency !== erp_base_currency())) {
        $fc = (int) db_value("SELECT COALESCE(SUM(CASE WHEN direction = 'debit' THEN amount ELSE -amount END), 0)
            FROM erp_account_transactions
            WHERE account_id = '" . $account_id . "' AND doc_date <= '" . escape($as_of) . "' AND currency = '" . escape($currency) . "'");
        $other = (int) db_value("SELECT COALESCE(SUM(CASE WHEN direction = 'debit' THEN amount_base ELSE -amount_base END), 0)
            FROM erp_account_transactions
            WHERE account_id = '" . $account_id . "' AND doc_date <= '" . escape($as_of) . "' AND currency <> '" . escape($currency) . "' AND kind <> 'fx_diff'");
    }

    return array('base' => $base, 'fc' => $fc, 'other' => $other, 'currency' => $currency);
}

/**
 * The letter's sentence on the balance in the account's own currency, read
 * after the base-balance sentence. The base sentence says the side; when the
 * own-currency figure runs the same way it only restates the amount, and when
 * it runs the other way or the base balance is zero
 * (erp_balance_fc_names_side()) it names its own side, worded as the base
 * sentence is: a debit in our favour, a credit in your favour. The amount is
 * the money formatter's alone, which already writes the symbol or the code.
 *
 * With money of another currency on the account the two figures are not one
 * balance in two currencies: 1,000.00 EUR invoiced and 550.00 USD paid read
 * "a debit balance of 550.00 USD ... that is 1,000.00 EUR". The sentence then
 * says that it counts the movements in the account's currency alone.
 *
 * @param int    $balance_fc    Signed, in the account's currency; positive is a debit
 * @param int    $balance_base  Signed, in the base currency
 * @param string $currency_code The account's currency
 * @param int    $other         What the movements in other currencies come to
 *                              (erp_reconciliation_balance())
 * @return string
 */
function erp_reconciliation_fc_sentence($balance_fc, $balance_base, $currency_code, $other = 0)
{
    $balance_fc = (int) $balance_fc;
    $amount = erp_money_out_currency(abs($balance_fc), $currency_code, false);

    if (((int) $other !== 0) && ($balance_fc !== 0)) {
        return ($balance_fc > 0)
            ? lang(array('string' => 'The movements made in the currency of your account, taken alone, show a debit balance of {var:1} in our favour.', 'vars' => $amount))
            : lang(array('string' => 'The movements made in the currency of your account, taken alone, show a credit balance of {var:1} in your favour.', 'vars' => $amount));
    }

    if (!erp_balance_fc_names_side($balance_fc, $balance_base)) {
        return lang(array('string' => 'In the currency of your account that is {var:1}.', 'vars' => $amount));
    }

    if ($balance_fc > 0) {
        return lang(array('string' => 'In the currency of your account that is a debit balance of {var:1} in our favour.', 'vars' => $amount));
    }

    return lang(array('string' => 'In the currency of your account that is a credit balance of {var:1} in your favour.', 'vars' => $amount));
}

/**
 * What the letter says of money no invoice has taken, read after the balance
 * sentence: the balance has it taken off already, so without a word the
 * account cannot tell an open invoice it has paid from one it has not. An
 * account that is both a customer and a supplier can be told of both sides.
 *
 * A deposit to be given back is in the balance too and covers nothing: it has a
 * sentence of its own, also when nothing is open.
 *
 * It is part of letter.sentence, so a letter template saved by the shop says
 * it too.
 *
 * @param int        $account_id
 * @param string     $as_of  Y-m-d
 * @param array|null $sums   erp_reconciliation_sums() of the same date
 * @return string  '' when there is neither
 */
function erp_reconciliation_held_sentence($account_id, $as_of, $sums)
{
    $open_rows = erp_aging_invoices('', $as_of, array('account_id' => (int) $account_id));
    $texts = array();

    foreach (array('sales', 'purchase') as $direction) {
        $held = erp_held_money($account_id, $as_of, $direction, $open_rows);
        $texts = array_merge($texts, erp_held_money_texts($held, $direction), erp_reconciliation_later_texts($held),
            erp_held_deposit_texts(erp_reconciliation_sums_held($sums, $direction), $direction));
    }

    return implode(' ', $texts);
}

/**
 * What the balance has taken off beside the firm's due debt: its invoices that
 * are not due yet. With it the figures of the letter add up: the open invoices
 * less the money held, less what is due and less this is the balance. Pure.
 *
 * @param array $rows  erp_held_money()
 * @return string[]  plain text
 */
function erp_reconciliation_later_texts($rows)
{
    $texts = array();

    foreach ($rows as $row) {
        if (((int) $row['own'] > 0) && ((int) $row['later'] > 0)) {
            $texts[] = lang(array('string' => 'The balance also counts {var:1} we owe you on invoices that are not due yet.', 'vars' => erp_money_out_currency((int) $row['later'], (string) $row['currency'], false)));
        }
    }

    return $texts;
}

/**
 * The own-currency figure the letter's balance box prints under the base
 * amount, above the base balance's Debit / Credit caption. When the figure
 * runs the other way or the base balance is zero
 * (erp_balance_fc_names_side()) it carries its own caption, so it never reads
 * under the base one. The amount is the money formatter's alone.
 *
 * @param int    $balance_fc    Signed, in the account's currency; positive is a debit
 * @param int    $balance_base  Signed, in the base currency
 * @param string $currency_code The account's currency
 * @return string
 */
function erp_reconciliation_fc_figure($balance_fc, $balance_base, $currency_code)
{
    $balance_fc = (int) $balance_fc;
    $amount = erp_money_out_currency(abs($balance_fc), $currency_code, false);

    if (!erp_balance_fc_names_side($balance_fc, $balance_base)) {
        return $amount;
    }

    return $amount . ' ' . (($balance_fc > 0) ? lang('Debit') : lang('Credit'));
}

/**
 * The captions the letter prints, in the site language.
 *
 * @return array
 */
function erp_reconciliation_labels()
{
    return array(
        'title' => lang('ACCOUNT RECONCILIATION LETTER'),
        'reference' => lang('Reference'),
        'letter_date' => lang('Date'),
        'as_of' => lang('Balance as of'),
        // The sender's number is named by the store's country, the
        // addressee's by theirs (set per letter).
        'tax_id' => erp_tax_id_label(),
        'account_tax_id' => erp_tax_id_label(),
        'tax_office' => lang('Tax Office'),
        'to' => lang('Addressed to'),
        'dear' => lang('Dear Sirs,'),
        'intro' => lang('Please compare this balance with your own records and let us know whether you agree.'),
        'movements' => lang('Movements'),
        'date' => lang('Date'),
        'description' => lang('Description'),
        'debit' => lang('Debit'),
        'credit' => lang('Credit'),
        'balance' => lang('Balance'),
        'opening_balance' => lang('Opening Balance'),
        'closing_balance' => lang('Closing Balance'),
        'no_movements' => lang('There were no movements in this period.'),
        'agree' => lang('WE AGREE'),
        'disagree' => lang('WE DO NOT AGREE'),
        'our_balance' => lang('Our records show a balance of'),
        'stamp' => lang('Stamp and signature'),
        'name_date' => lang('Name, date'),
        'regards' => lang('Yours faithfully,'),
        'questions' => lang('Questions about this letter'),
        'generated_at' => lang('Generated at'),
    );
}

/**
 * Everything the template sees for one account as of one date.
 *
 * seller / account are the same blocks the invoice and the delivery note
 * print. letter carries the reference, the dates, the balance in words and
 * figures, and the reply terms. movements is the period's statement with
 * the running balance, the earliest rows folded into the opening figure when
 * there are more than ERP_RECONCILIATION_MAX_ROWS.
 *
 * While a deposit to be given back is held, letter.sums lists what is asked
 * for one by one (reconciliation_sums.php), and the sentence, the request and
 * the reply terms speak of each sum. letter.balance stays the ledger's.
 *
 * @param int   $account_id
 * @param array $options  From erp_reconciliation_options()
 * @return array|false  false when the account does not exist
 */
function erp_reconciliation_data($account_id, $options)
{
    $account_row = erp_account((int) $account_id);

    if (!is_array($account_row)) {
        return false;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/erp/reconciliation_sums.php');

    $options = erp_reconciliation_options($options);
    $account_id = (int) $account_row['id'];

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
        'email' => erp_reconciliation_sender(),
        'logo_url' => $logo['url'],
        'logo_data_uri' => $logo['data_uri'],
    );
    $seller['locality'] = erp_seller_locality($seller);
    $seller['address_lines'] = erp_template_text_rows(erp_seller_lines($seller));

    $account = array(
        'title' => (string) $account_row['title'],
        'tax_number' => (string) $account_row['tax_number'],
        'tax_office' => (string) $account_row['tax_office'],
        'address' => (string) $account_row['address'],
        'district' => (string) $account_row['district'],
        'city' => (string) $account_row['city'],
        'state' => (string) ($account_row['state'] ?? ''),
        'country' => (string) $account_row['country_code'],
        'postcode' => (string) $account_row['postcode'],
        'email' => pg_privacy_shown_address($account_row['email']),
    );
    $account['locality'] = erp_address_locality($account, $account['country']);
    $account['address_lines'] = erp_template_text_rows(erp_address_lines($account, $account['country']));

    // ----------------------------------------------------------- the balance
    $balance = erp_reconciliation_balance($account_id, $options['as_of']);
    $as_of_text = erp_document_date($options['as_of']);
    $amount_text = erp_money_out(abs($balance['base']), false);

    $show_fc = erp_fx_enabled() && ($balance['currency'] !== '') && ($balance['currency'] !== erp_base_currency());
    $amount_fc_text = $show_fc ? erp_reconciliation_fc_figure($balance['fc'], $balance['base'], $balance['currency']) : '';
    $side = ($balance['base'] > 0) ? 'debit' : (($balance['base'] < 0) ? 'credit' : 'zero');

    // The sentence tells what is owed: the balance, or while a deposit is held
    // the balance without it.
    $sums = erp_reconciliation_sums($account_id, $options['as_of'], $balance);
    $told = ($sums !== null) ? $sums['owed'] : $balance;
    $told_text = erp_money_out(abs($told['base']), false);

    if ($told['base'] > 0) {
        $sentence = lang(array('string' => 'As of {var:1}, your account in our records shows a debit balance of {var:2} in our favour.', 'vars' => array($as_of_text, $told_text)));
    } elseif ($told['base'] < 0) {
        $sentence = lang(array('string' => 'As of {var:1}, your account in our records shows a credit balance of {var:2} in your favour.', 'vars' => array($as_of_text, $told_text)));
    } else {
        $sentence = lang(array('string' => 'As of {var:1}, your account in our records shows a zero balance.', 'vars' => $as_of_text));
    }

    if ($show_fc) {
        $sentence .= ' ' . erp_reconciliation_fc_sentence($told['fc'], $told['base'], $told['currency'], $told['other']);
    }

    $held_sentence = erp_reconciliation_held_sentence($account_id, $options['as_of'], $sums);

    if ($sums !== null) {
        $sentence = erp_reconciliation_sums_sentence($sentence, $held_sentence, $balance['base'], $sums);
    } else {
        if ($held_sentence !== '') {
            $sentence .= ' ' . $held_sentence;
        }

        // Nothing is held any more, but the rates of a deposit given back in
        // another currency can still be in the balance.
        $owed = erp_credit_owed(array('id' => $account_id, 'balance' => $balance['base'], 'held_position' => erp_held_deposit_position($account_id, '', $options['as_of'])));

        if (($owed['deposit'] > 0) && ($owed['owed'] > 0)) {
            $sentence .= ' ' . lang(array('string' => 'Without the deposit, {var:1} is owed in all.', 'vars' => erp_money_out($owed['owed'], false)));
        }
    }

    // -------------------------------------------------------- the reply terms
    $reply_by = '';
    $reply_sentence = '';

    if ($options['reply_days'] > 0) {
        $reply_by = erp_document_date(erp_reconciliation_reply_by($options['as_of'], $options['reply_days'], date('Y-m-d')));
        $reply_sentence = lang(array(
            'string' => ($sums !== null)
                ? 'Please reply within {var:1} days, by {var:2}. If we receive no reply by that date, we will take each of these sums as agreed.'
                : 'Please reply within {var:1} days, by {var:2}. If we receive no reply by that date, we will take the balance as agreed.',
            'vars' => array($options['reply_days'], $reply_by),
        ));
    }

    // ---------------------------------------------------------- the movements
    $statement = erp_held_deposit_statement(erp_account_statement($account_id, $options['from'], $options['as_of']), $account_id, $options['from'], $options['as_of']);
    $rows = $statement['rows'];
    $opening = (int) $statement['opening'];
    $fold = erp_reconciliation_fold($rows, (int) ERP_RECONCILIATION_MAX_ROWS);
    $rows = $fold['rows'];
    $opening = $fold['opening'] ?? $opening;
    $folded_sentences = array();

    if ($fold['folded'] > 0) {
        $folded_sentences[] = lang(array('string' => 'The opening balance includes {var:1} earlier movement(s) in this period that are not listed.', 'vars' => $fold['folded']));
    }

    if ($fold['folded_deposits'] > 0) {
        $folded_sentences[] = lang(array('string' => 'The line of the deposits includes {var:1} earlier movement(s) in this period that are not listed.', 'vars' => $fold['folded_deposits']));
    }

    // The letter leaves the store: a reason staff typed stays in the books.
    $rows = erp_outsider_statement_rows($rows);

    $movements = array();
    $base_currency = erp_base_currency();
    $fx_enabled = erp_fx_enabled();

    foreach ($rows as $row) {
        // The total owed, between the payments and the deposits.
        if (!empty($row['heading'])) {
            $movements[] = array('heading' => true, 'date' => '', 'description' => (string) $row['description'], 'debit' => '', 'credit' => '', 'balance' => erp_money_out((int) $row['running_balance']));
            continue;
        }

        $is_debit = ((string) $row['direction'] === 'debit');
        $amount = erp_money_out((int) $row['amount_base'], false);

        // A movement made in another currency also says what it was in that
        // currency, the way the account screen does.
        $row_currency = strtoupper(trim((string) $row['currency']));
        if ($fx_enabled && ($row_currency !== '') && ($row_currency !== $base_currency)) {
            $amount .= ' (' . erp_money_out_currency((int) $row['amount'], $row_currency, false) . ')';
        }

        $movements[] = array(
            'date' => erp_document_date($row['doc_date']),
            'description' => (string) $row['description'],
            'debit' => $is_debit ? $amount : '',
            'credit' => $is_debit ? '' : $amount,
            'balance' => erp_money_out((int) $row['running_balance']),
        );
    }

    $letter = array(
        'title' => lang('ACCOUNT RECONCILIATION LETTER'),
        'reference' => erp_reconciliation_reference($account_id, $options['as_of']),
        'letter_date' => erp_document_date(date('Y-m-d')),
        'as_of' => $as_of_text,
        'from' => erp_document_date($options['from']),
        'period' => lang(array('string' => 'Movements from {var:1} to {var:2}', 'vars' => array(erp_document_date($options['from']), $as_of_text))),
        'balance' => $amount_text,
        'balance_fc' => $amount_fc_text,
        'balance_signed' => erp_money_out($balance['base']),
        'side' => $side,
        'is_debit' => ($side === 'debit'),
        'is_credit' => ($side === 'credit'),
        'is_zero' => ($side === 'zero'),
        'sentence' => $sentence,
        'reply_days' => $options['reply_days'],
        'reply_by' => $reply_by,
        'reply_sentence' => $reply_sentence,
        'opening_balance' => erp_money_out($opening),
        'closing_balance' => erp_money_out((int) $statement['closing']),
        'folded' => $fold['folded'] + $fold['folded_deposits'],
        'folded_sentence' => implode(' ', $folded_sentences),
        'has_movements' => (count($movements) > 0),
        'has_sums' => ($sums !== null),
        'sums' => ($sums !== null) ? erp_reconciliation_sum_rows($sums, $show_fc) : array(),
    );

    $label = array('account_tax_id' => erp_tax_id_label((string) ($account['country'] ?? ''))) + erp_reconciliation_labels();

    if ($sums !== null) {
        $label['intro'] = lang('Please compare each of these sums with your own records and let us know for each one whether you agree.');
        $label['opening_balance'] = lang('Opening balance, without the deposits');
    }

    return array(
        'seller' => $seller,
        'account' => $account,
        'letter' => $letter,
        'movements' => $movements,
        'label' => $label,
        'language' => defined('SOFTWARE_LANGUAGE') ? (string) SOFTWARE_LANGUAGE : 'en',
        'paper' => erp_paper_size(),
        'generated_at' => erp_document_date(date('Y-m-d H:i:s'), 'date and time'),
    );
}

/**
 * The address the letter is sent from and answered to: the store's, then the
 * site's, whichever is a usable address.
 *
 * @return string
 */
function erp_reconciliation_sender()
{
    foreach (array(
        defined('ECOMMERCE_EMAIL_ADDRESS') ? (string) ECOMMERCE_EMAIL_ADDRESS : '',
        defined('EMAIL_ADDRESS') ? (string) EMAIL_ADDRESS : '',
    ) as $address) {
        if (($address !== '') && filter_var($address, FILTER_VALIDATE_EMAIL)) {
            return $address;
        }
    }

    return '';
}

/**
 * The built-in letter template, as shipped.
 *
 * @return string
 */
function erp_reconciliation_default_template()
{
    $path = PG_FUNCTIONS_DIR . '/includes/erp/templates/reconciliation_default.html';
    $template = is_readable($path) ? file_get_contents($path) : '';

    return ($template === false) ? '' : (string) $template;
}

/**
 * The template the letters are printed from: the one saved on the ERP settings
 * screen when there is one (4.60), otherwise the built-in file.
 *
 * @return string
 */
function erp_reconciliation_template()
{
    if (function_exists('waf_table_has_column') && waf_table_has_column('config', 'erp_reconciliation_template')) {
        $saved = db_value("SELECT erp_reconciliation_template FROM config LIMIT 1");

        if (is_string($saved) && (trim($saved) !== '')) {
            return $saved;
        }
    }

    return erp_reconciliation_default_template();
}

/**
 * The letter's data in the account's language (erp_account_language()): its
 * sentences, day and figures are written while that language is held.
 *
 * @param int   $account_id
 * @param array $options
 * @return array|false  erp_reconciliation_data()
 */
function erp_reconciliation_letter_data($account_id, $options)
{
    $data = erp_reconciliation_data($account_id, $options);

    if (is_array($data)) {
        $data['language'] = (string) lang(array('info' => ''));
    }

    return $data;
}

/**
 * The letter as HTML, in the account's language.
 *
 * @param int   $account_id
 * @param array $options
 * @return string|false  false when the account does not exist
 */
function erp_reconciliation_html($account_id, $options, $template = null)
{
    return erp_outsider_lang(erp_account_language($account_id), function () use ($account_id, $options, $template) {
        $data = erp_reconciliation_letter_data($account_id, $options);

        return ($data === false) ? false : erp_template_render(($template === null) ? erp_reconciliation_template() : (string) $template, $data);
    });
}

/**
 * The letter as a PDF, through the invoice's renderer.
 *
 * @param int   $account_id
 * @param array $options
 * @return string|false  false when the account does not exist or the PDF library is missing
 */
function erp_reconciliation_pdf($account_id, $options)
{
    $html = erp_reconciliation_html($account_id, $options);

    if ($html === false) {
        return false;
    }

    return erp_invoice_pdf($html);
}

/**
 * The file name a letter is saved or attached under.
 *
 * @param int    $account_id
 * @param string $as_of  Y-m-d
 * @return string  Without extension
 */
function erp_reconciliation_file_name($account_id, $as_of)
{
    return preg_replace('/[^A-Za-z0-9._-]+/', '_', erp_reconciliation_reference($account_id, $as_of));
}

/**
 * The covering e-mail: a few lines that say what is attached and what is
 * asked, so the letter itself can be printed and stamped as it is.
 *
 * @param array $data  From erp_reconciliation_data()
 * @return string  HTML
 */
function erp_reconciliation_mail_html($data)
{
    $paragraph = 'font-size: 14px; margin: 0 0 12px 0;';
    $sender = erp_reconciliation_sender();

    $output_reply = '';
    if ((string) $data['letter']['reply_sentence'] !== '') {
        $output_reply = '
        <p style="' . $paragraph . '">' . h($data['letter']['reply_sentence']) . '</p>';
    }

    return '<!DOCTYPE html>
<html>
<head>
<meta charset="utf-8">
<title>' . h(lang('Account reconciliation')) . '</title>
</head>
<body style="font-family: Arial, Helvetica, sans-serif; color: #222222; background: #ffffff; margin: 0; padding: 20px;">
    <div style="max-width: 760px; margin: 0 auto;">
        <h2 style="font-size: 18px; margin: 0 0 16px 0;">' . h($data['seller']['title']) . ' &middot; ' . h(lang('Account reconciliation')) . '</h2>
        <p style="' . $paragraph . '">' . h(lang(array('string' => 'Dear {var:1},', 'vars' => $data['account']['title']))) . '</p>
        <p style="' . $paragraph . '">' . h(lang(array('string' => 'Attached is our account reconciliation letter, reference {var:1}.', 'vars' => $data['letter']['reference']))) . '</p>
        <p style="' . $paragraph . ' font-weight: bold;">' . h($data['letter']['sentence']) . '</p>
        <p style="' . $paragraph . '">' . h($data['label']['intro']) . '</p>'
        . $output_reply . '
        <p style="' . $paragraph . ' margin-top: 12px;">' . h(lang('If you have a question about this letter, simply reply to this e-mail.')) . '</p>
        <p style="' . $paragraph . '">' . h($data['seller']['title']) . (($sender !== '') ? '<br>' . h($sender) : '') . '</p>
    </div>
</body>
</html>';
}

/**
 * Send the letter to an address, as a PDF attached to a short covering
 * e-mail. Nothing is recorded on the account beyond the activity log: the
 * letter is a question to the counterparty, and the answer, when it comes,
 * is what matters. The mail and the letter are in the account's language.
 *
 * The letter that went is kept with a row in erp_reconciliation_log (4.65),
 * so what was sent to whom, and when, can be found again.
 *
 * @param int    $account_id
 * @param array  $options
 * @param string $to  Recipient address
 * @param int    $created_by
 * @return array ['success' => bool, 'error' => string, 'field' => string]
 *               field: the form field the error belongs to ('to' or '_error')
 */
function erp_reconciliation_send($account_id, $options, $to, $created_by = 0)
{
    $to = pg_email_address_pasted(trim((string) $to));

    if (($to === '') || !filter_var($to, FILTER_VALIDATE_EMAIL)) {
        return array('success' => false, 'error' => lang('Please enter a valid e-mail address to send the letter to.'), 'field' => 'to');
    }

    $sender = erp_reconciliation_sender();

    if ($sender === '') {
        return array('success' => false, 'error' => lang('The store has no e-mail address to send from. Set one under Settings.'), 'field' => '_error');
    }

    $letter = erp_outsider_lang(erp_account_language($account_id), function () use ($account_id, $options) {
        $data = erp_reconciliation_letter_data($account_id, $options);

        return ($data === false) ? false : array(
            'to_name' => (string) $data['account']['title'],
            'html'    => erp_template_render(erp_reconciliation_template(), $data),
            'subject' => lang(array('string' => '{var:1} - account reconciliation as of {var:2}', 'vars' => array(ORGANIZATION_NAME, $data['letter']['as_of']))),
            'body'    => erp_reconciliation_mail_html($data),
        );
    });

    if ($letter === false) {
        return array('success' => false, 'error' => lang('The account could not be found.'), 'field' => '_error');
    }

    $pdf = erp_invoice_pdf($letter['html']);

    if ($pdf === false) {
        return array('success' => false, 'error' => lang('The PDF library is not installed.'), 'field' => '_error');
    }

    if (($refusal = pg_base_move_erp_refusal()) !== '') {
        return array('success' => false, 'error' => $refusal, 'field' => '_error');
    }

    $options = erp_reconciliation_options($options);

    $sent = email(array(
        'to'                 => $to,
        'to_name'            => $letter['to_name'],
        'from_name'          => ORGANIZATION_NAME,
        'from_email_address' => $sender,
        'reply_to'           => $sender,
        'subject'            => $letter['subject'],
        'format'             => 'html',
        'body'               => $letter['body'],
        'type'               => 'system',
        'attachments'        => array(
            array(
                'name' => erp_reconciliation_file_name($account_id, $options['as_of']) . '.pdf',
                'content' => $pdf,
                'type' => 'application/pdf',
            ),
        ),
    ));

    if (!$sent) {
        return array('success' => false, 'error' => pg_mail_failure_sentence(lang('The e-mail could not be sent.')), 'field' => '_error');
    }

    if (function_exists('erp_archive_reconciliation')) {
        erp_archive_reconciliation((int) $account_id, $options, $to, $pdf, (int) $created_by);
    }

    return array('success' => true, 'error' => '');
}
