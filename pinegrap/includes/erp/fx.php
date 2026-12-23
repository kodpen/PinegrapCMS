<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * ERP - foreign currency.
 *
 * The module counts in the store's base currency, whatever that is. A document
 * may be drawn in another currency: its amounts stay in that currency, and one
 * rate fixed on the document's own day converts them into the base for the
 * ledger. This file is where the module asks which currencies are allowed,
 * which rate applies on a day, and how the base-currency gap between an
 * invoice and the money that closed it is settled.
 *
 * The choice of a currency is behind the opt-in setting: with it off the
 * module offers none. A document that already is in another currency (an
 * order's invoice, or one made while the setting was on) stays in it, and the
 * money that closes it is counted in it either way.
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
 * The store's base currency code, upper case.
 *
 * @return string
 */
function erp_base_currency()
{
    return strtoupper(trim((string) (defined('BASE_CURRENCY_CODE') ? BASE_CURRENCY_CODE : 'USD')));
}

/**
 * Whether foreign-currency documents, accounts and tills are switched on.
 *
 * @return bool
 */
function erp_fx_enabled()
{
    return defined('ERP_FX_ENABLED') && ((int) ERP_FX_ENABLED === 1);
}

/**
 * Whether the base-currency difference is posted when a foreign invoice
 * closes. A setting of its own: an order's invoice is foreign with foreign
 * currencies switched off too, and its account has to end at zero.
 *
 * @return bool
 */
function erp_fx_auto_diff()
{
    return (!defined('ERP_FX_AUTO_DIFF') || ((int) ERP_FX_AUTO_DIFF === 1));
}

/**
 * The currency an invoice's or a ledger movement's figures are counted in,
 * for comparing the money of one with the other.
 *
 * With foreign currencies on, the stored code. With them off a row booked one
 * to one is in the base whatever its code says: before the feature every row
 * was written with one fixed code, whatever the store's base was. A row read
 * without its rate counts as foreign, so a missing column refuses instead of
 * settling one currency's number with another's.
 *
 * @param array     $row    currency, exchange_rate
 * @param bool|null $fx_on  null asks erp_fx_enabled()
 * @return string
 */
function erp_fx_money_currency($row, $fx_on = null)
{
    $code = strtoupper(trim((string) ($row['currency'] ?? '')));

    if (($fx_on === null) ? erp_fx_enabled() : $fx_on) {
        return $code;
    }

    $base = erp_base_currency();

    if (($code === '') || ($code === $base)) {
        return $base;
    }

    return (isset($row['exchange_rate']) && erp_rate_same($row['exchange_rate'], 1)) ? $base : $code;
}

/**
 * Whether one allocation took home money off an invoice in another currency
 * at the same figure: 95.20 USD off an invoice of 95.20 EUR.
 *
 * Receipts were recorded so with foreign currencies off. Both currencies are
 * read as they were booked then, whatever the switch says now: a row at rate 1
 * is home money under any code. The home value of the allocation is compared
 * with the figure, so money that was converted does not count. Pure.
 *
 * @param array $row  invoice_currency, invoice_rate, money_currency, money_rate,
 *                    money_type (the ledger row's doc_type), amount,
 *                    amount_base, reversal_id (the receipt's cancellation, 0
 *                    for none)
 * @return bool
 */
function erp_fx_same_figure_settlement($row)
{
    if (((int) ($row['reversal_id'] ?? 0) > 0) || !in_array((string) ($row['money_type'] ?? ''), array('collection', 'payment'), true)) {
        return false;
    }

    $base = erp_base_currency();
    $amount = (int) ($row['amount'] ?? 0);

    return ($amount > 0)
        && ($amount === (int) ($row['amount_base'] ?? 0))
        && (erp_fx_money_currency(array('currency' => $row['money_currency'] ?? '', 'exchange_rate' => $row['money_rate'] ?? null), false) === $base)
        && (erp_fx_money_currency(array('currency' => $row['invoice_currency'] ?? '', 'exchange_rate' => $row['invoice_rate'] ?? null), false) !== $base);
}

/**
 * The invoices behind the allocations that count, each once, and the date of
 * the earliest receipt among them: the period lock keeps a receipt dated on
 * or before it from being cancelled. Pure.
 *
 * @param array $rows  as erp_fx_same_figure_settlement(), with invoice_id and doc_date
 * @return array ['ids' => int[], 'first_date' => 'Y-m-d' or '']
 */
function erp_fx_same_figure_summary($rows)
{
    $ids = array();
    $first_date = '';

    foreach ((array) $rows as $row) {
        if (!erp_fx_same_figure_settlement($row)) {
            continue;
        }

        $ids[(int) $row['invoice_id']] = (int) $row['invoice_id'];
        $date = (string) $row['doc_date'];

        if (($first_date === '') || ($date < $first_date)) {
            $first_date = $date;
        }
    }

    return array('ids' => array_values($ids), 'first_date' => $first_date);
}

/**
 * The invoices closed with the same figure in the home currency. Only reads.
 *
 * The invoice list asks at every opening, so the joins keep this order: the
 * invoices in another currency first, usually few or none, then only their
 * allocations and ledger rows. Left to itself the optimizer starts from the
 * ledger and joins every row of it, about ten times slower.
 *
 * @return array  erp_fx_same_figure_summary()
 */
function erp_fx_same_figure_invoices()
{
    $base = escape(erp_base_currency());

    return erp_fx_same_figure_summary(db_items("SELECT STRAIGHT_JOIN s.invoice_id, s.amount, s.amount_base, t.doc_date,
            i.currency AS invoice_currency, i.exchange_rate AS invoice_rate,
            t.currency AS money_currency, t.exchange_rate AS money_rate, t.doc_type AS money_type,
            (SELECT c.id FROM erp_cash_transactions c
                WHERE c.doc_type = 'cancel' AND c.doc_id = t.doc_id LIMIT 1) AS reversal_id
        FROM erp_invoices i
        INNER JOIN erp_settlements s ON s.invoice_id = i.id AND s.amount = s.amount_base
        INNER JOIN erp_account_transactions t ON t.id = s.account_txn_id
        WHERE i.currency NOT IN ('" . $base . "', '')
          AND i.exchange_rate <> 1
          AND t.doc_type IN ('collection', 'payment')
          AND (t.currency IN ('" . $base . "', '') OR t.exchange_rate = 1)"));
}

/**
 * The currencies the store lists, code => name.
 *
 * @return array
 */
function erp_fx_store_currencies()
{
    static $currencies = null;

    if ($currencies === null) {
        $currencies = array();
        foreach ((array) db_items("SELECT code, name FROM currencies ORDER BY base DESC, name ASC") as $row) {
            $code = strtoupper(trim((string) $row['code']));
            if ($code !== '') {
                $currencies[$code] = (string) $row['name'];
            }
        }
    }

    return $currencies;
}

/**
 * The foreign currencies a document may be drawn in.
 *
 * The configured list less the base, and only codes the store's currency table
 * knows: a code with no row has no symbol and no rate to be fetched for it.
 * Empty while the feature is off.
 *
 * @return array  Codes, upper case
 */
function erp_fx_currencies()
{
    if (!erp_fx_enabled()) {
        return array();
    }

    $base = erp_base_currency();
    $known = erp_fx_store_currencies();
    $codes = array();

    foreach (explode(',', (string) (defined('ERP_FX_CURRENCIES') ? ERP_FX_CURRENCIES : '')) as $code) {
        $code = strtoupper(trim($code));
        if (($code !== '') && ($code !== $base) && isset($known[$code]) && !in_array($code, $codes, true)) {
            $codes[] = $code;
        }
    }

    return $codes;
}

/**
 * Whether a currency may be used on a document right now.
 *
 * @param string $code
 * @return bool
 */
function erp_fx_currency_allowed($code)
{
    $code = strtoupper(trim((string) $code));

    return ($code === erp_base_currency()) || in_array($code, erp_fx_currencies(), true);
}

/**
 * Whether a document's own figures are its base figures: drawn in the base
 * and booked one to one. When the shop's records were carried over to
 * another base, a document already drawn in it keeps the value it was booked
 * at: its stored rate is not 1 and its base figures are read at that rate.
 * On any other shop the rate of a document in the base says nothing.
 *
 * @param array     $document  currency, exchange_rate
 * @param bool|null $carried   null asks pg_base_move_erp_carried()
 * @return bool
 */
function erp_document_in_base($document, $carried = null)
{
    if (strtoupper(trim((string) ($document['currency'] ?? ''))) !== erp_base_currency()) {
        return false;
    }

    $rate = (float) ($document['exchange_rate'] ?? 1);

    if (($rate <= 0) || (erp_rate_text($rate) === erp_rate_text(1))) {
        return true;
    }

    return !(($carried === null) ? pg_base_move_erp_carried(erp_base_currency()) : $carried);
}

/**
 * Options for a currency select: the base first, then the allowed currencies.
 *
 * @return array  label => code, shaped for liveform
 */
function erp_fx_currency_options()
{
    $names = erp_fx_store_currencies();
    $base = erp_base_currency();
    $options = array();

    $options[h($base . (isset($names[$base]) ? (' - ' . pg_currency_label($names[$base])) : ''))] = $base;

    foreach (erp_fx_currencies() as $code) {
        $options[h($code . ' - ' . pg_currency_label($names[$code]))] = $code;
    }

    return $options;
}

/**
 * The rate for a currency on a date.
 *
 * The base is always 1 on any day. Otherwise the history is asked for the
 * day's rate or the last one before it.
 *
 * @param string $currency
 * @param string $date  Y-m-d
 * @return array|false  array('rate' => float, 'rate_date' => 'Y-m-d', 'source' => string), or false when no rate is recorded
 */
function erp_fx_rate_for($currency, $date)
{
    $currency = strtoupper(trim((string) $currency));

    if ($currency === erp_base_currency()) {
        return array('rate' => 1.0, 'rate_date' => (string) $date, 'source' => 'base');
    }

    if (!function_exists('pg_currency_rate')) {
        return false;
    }

    return pg_currency_rate($currency, $date, erp_base_currency());
}

/**
 * Whether a document's rate source names the recorded history (a feed),
 * not a rate somebody gave: by hand, through the API, from an e-document or
 * an order.
 *
 * @param string $source
 * @return bool
 */
function erp_fx_rate_source_recorded($source)
{
    $source = (string) $source;

    return ($source !== '') && !in_array($source, array('manual', 'api', 'document', 'order', 'base'), true);
}

/**
 * The rate a saved foreign-currency form takes.
 *
 * An empty box takes the recorded rate of the date. A typed figure is the
 * operator's, unless it is the recorded rate itself. On a document opened
 * again for editing ($kept, its stored rate and source), a figure that is
 * still the rate it took from the history is the rate box showing what is
 * stored, not one somebody typed: it follows the date, so a document moved
 * to another day takes that day's rate instead of keeping the old one as a
 * rate entered by hand.
 *
 * @param float       $typed     The box, read with erp_fx_rate_in(); 0 when empty
 * @param array|false $recorded  erp_fx_rate_for() of the currency and date
 * @param string      $date      The document's date, Y-m-d
 * @param array       $kept      The stored document's 'rate' and 'source'; empty for a new one
 * @return array  'rate' (float, 0 when missing), 'rate_date', 'source', 'missing' (bool)
 */
function erp_fx_rate_pick($typed, $recorded, $date, $kept = array())
{
    $typed = (float) $typed;
    $recorded = is_array($recorded) ? $recorded : false;

    if (($typed > 0) && ($recorded !== false) && !empty($kept)
        && erp_fx_rate_source_recorded($kept['source'] ?? '')
        && erp_rate_same($kept['rate'] ?? 0, $typed)) {
        $typed = 0.0;
    }

    if ($typed > 0) {
        if (($recorded !== false) && erp_rate_same($recorded['rate'], $typed)) {
            return array('rate' => $typed, 'rate_date' => (string) $recorded['rate_date'], 'source' => (string) $recorded['source'], 'missing' => false);
        }

        return array('rate' => $typed, 'rate_date' => (string) $date, 'source' => 'manual', 'missing' => false);
    }

    if ($recorded !== false) {
        return array('rate' => (float) $recorded['rate'], 'rate_date' => (string) $recorded['rate_date'], 'source' => (string) $recorded['source'], 'missing' => false);
    }

    return array('rate' => 0.0, 'rate_date' => (string) $date, 'source' => '', 'missing' => true);
}

/**
 * Where a document's rate came from, in words for a screen; empty for the
 * home currency or an unknown source.
 *
 * @param string $source  exchange_rate_source
 * @return string
 */
function erp_fx_rate_source_label($source)
{
    $source = strtolower(trim((string) $source));

    switch ($source) {
        case 'manual':
            return lang('Entered by hand');
        case 'api':
            return lang('Sent through the API');
        case 'document':
            return lang('From the e-document');
        case 'order':
            return lang('Rate of the order');
        case 'frankfurter':
            return 'Frankfurter (ECB)';
        case 'hexarate':
            return 'HexaRate';
        case 'base':
        case '':
            return '';
    }

    return $source;
}

/**
 * Whether a typed exchange rate is one number erp_fx_rate_in() reads as it
 * looks.
 *
 * erp_fx_rate_in() takes the last separator as the decimal one and drops
 * every other character, so 1,5,0 was read as 15, 1.2.3 as 12.3 and 12% as
 * 12. A rate is digits with at most one decimal separator (point or comma),
 * or digits grouped by threes with the other separator and a decimal part
 * (1.036,50, 1,036.50). Spaces group. No sign, exponent or percent. Empty is
 * fine: the form takes the recorded rate of the document's date.
 *
 * @param mixed $value
 * @return bool
 */
function erp_fx_rate_typed_ok($value)
{
    if (is_int($value) || is_float($value)) {
        return is_finite((float) $value) && ($value >= 0);
    }

    if (!is_string($value)) {
        return false;
    }

    $raw = preg_replace('/[\s\x{00A0}\x{202F}]+/u', '', $value);

    if (($raw === null) || ($raw === '')) {
        return true;
    }

    return (bool) preg_match('/^(?:[0-9]+(?:[.,][0-9]+)?|[0-9]{1,3}(?:\.[0-9]{3})+,[0-9]+|[0-9]{1,3}(?:,[0-9]{3})+\.[0-9]+)$/', $raw);
}

/**
 * Read a rate typed by an operator.
 *
 * Both decimal separators are accepted; anything that is not a digit or a
 * separator is dropped.
 *
 * @param string $value
 * @return float  0 when nothing usable was typed
 */
function erp_fx_rate_in($value)
{
    $raw = preg_replace('/[^0-9.,]/', '', (string) $value);

    if ($raw === '') {
        return 0.0;
    }

    // The last separator is the decimal one; the others are grouping.
    $last_dot = strrpos($raw, '.');
    $last_comma = strrpos($raw, ',');
    $position = max(($last_dot === false) ? -1 : $last_dot, ($last_comma === false) ? -1 : $last_comma);

    if ($position < 0) {
        return (float) $raw;
    }

    $whole = preg_replace('/[^0-9]/', '', substr($raw, 0, $position));
    $fraction = preg_replace('/[^0-9]/', '', substr($raw, $position + 1));

    return (float) ($whole . '.' . $fraction);
}

/**
 * A rate to read on a screen or a document: erp_fx_rate_out() with the
 * decimal separator of the panel language (erp_number_separators()). Form
 * fields keep erp_fx_rate_out(), which is what the rate readers expect back.
 *
 * @param float $rate
 * @return string
 */
function erp_fx_rate_text($rate)
{
    $separators = erp_number_separators();

    return str_replace('.', $separators['decimal'], erp_fx_rate_out($rate));
}

/**
 * A rate for the screen: as many decimals as it needs, at least four.
 *
 * @param float $rate
 * @return string
 */
function erp_fx_rate_out($rate)
{
    $text = rtrim(erp_rate_text($rate), '0');

    if ((strlen($text) - strpos($text, '.') - 1) < 4) {
        $text = number_format((float) $rate, 4, '.', '');
    }

    return $text;
}

/**
 * The exchange difference of a foreign invoice: the base value collected less
 * the base value of what the money paid for. What was collected beyond the
 * invoice less its returns is owed back at the invoice's rate; when it is
 * exactly what was returned, at the returns' own base value. Pure.
 *
 * @param int   $collected      allocated, document currency
 * @param int   $collected_base
 * @param int   $total          the invoice's total, document currency
 * @param int   $total_base
 * @param int   $returned       its returns, document currency
 * @param int   $returned_base
 * @param float $rate           the invoice's rate
 * @return int  above 0: more base value was collected
 */
function erp_fx_difference($collected, $collected_base, $total, $total_base, $returned, $returned_base, $rate)
{
    $excess = max(0, (int) $collected - ((int) $total - (int) $returned));
    $excess_base = ($excess === (int) $returned) ? (int) $returned_base : (int) erp_to_base($excess, (float) $rate);

    return (int) $collected_base - ((int) $total_base - (int) $returned_base) - $excess_base;
}

/**
 * The exchange difference an invoice carries as it stands: its allocations
 * against its total less its returns (erp_fx_difference()).
 *
 * @param int $invoice_id
 * @return int|false  false when a figure could not be read
 */
function erp_fx_invoice_difference($invoice_id)
{
    $invoice_id = (int) $invoice_id;

    $collected = db_item("SELECT COALESCE(SUM(amount), 0) AS amount, COALESCE(SUM(amount_base), 0) AS base FROM erp_settlements
        WHERE invoice_id = '" . $invoice_id . "'");

    $returned = db_item("SELECT COALESCE(SUM(grand_total), 0) AS amount, COALESCE(SUM(grand_total_base), 0) AS base FROM erp_invoices
        WHERE parent_invoice_id = '" . $invoice_id . "'
          AND doc_type = 'return'
          AND status <> 'cancelled'");

    $document = db_item("SELECT grand_total, grand_total_base, exchange_rate FROM erp_invoices WHERE id = '" . $invoice_id . "' LIMIT 1");

    if (!is_array($collected) || !is_array($returned) || !is_array($document)) {
        return false;
    }

    return erp_fx_difference((int) $collected['amount'], (int) $collected['base'], (int) $document['grand_total'],
        (int) $document['grand_total_base'], (int) $returned['amount'], (int) $returned['base'], (float) $document['exchange_rate']);
}

/**
 * Bring the exchange difference of an invoice that is still paid in line with
 * the allocations it has left.
 *
 * An invoice partly given back can lose an allocation and stay paid. The
 * difference its closing posted still counted the money that went, and stayed
 * on the account for good. It is reversed and posted again when the figure
 * changed. Without one standing, none is posted while the store keeps the
 * differences by hand (erp_fx_auto_diff()).
 *
 * Runs inside the caller's transaction.
 *
 * @param int $invoice_id
 * @param int $created_by
 * @return bool  false when a read or a posting failed
 */
function erp_fx_refresh_difference($invoice_id, $created_by = 0)
{
    $invoice_id = (int) $invoice_id;

    $invoice = db_item("SELECT id, account_id, direction, currency, full_number FROM erp_invoices WHERE id = '" . $invoice_id . "' LIMIT 1");

    if (!is_array($invoice)) {
        return false;
    }

    // Above 0 as erp_fx_difference() counts it: a debit on a sale, a credit
    // on a purchase (erp_fx_post_difference()).
    $above = ((string) $invoice['direction'] === 'sales') ? 'debit' : 'credit';

    $standing = db_item("SELECT COUNT(*) AS movements, COALESCE(SUM(IF(d.direction = '" . $above . "', d.amount_base, -d.amount_base)), 0) AS amount
        FROM erp_account_transactions d
        WHERE d.kind = 'fx_diff' AND d.doc_type = 'fx_diff' AND d.doc_id = '" . $invoice_id . "'
          AND NOT EXISTS (SELECT 1 FROM erp_account_transactions r
              WHERE r.kind = 'fx_diff' AND r.doc_type = 'cancel' AND r.doc_id = d.id)");
    $difference = erp_fx_invoice_difference($invoice_id);

    if (!is_array($standing) || ($difference === false)) {
        return false;
    }

    if (((int) $standing['movements'] === 0) && !erp_fx_auto_diff()) {
        return true;
    }

    if ((int) $standing['amount'] === $difference) {
        return true;
    }

    return erp_fx_reverse_difference($invoice_id, $created_by) && erp_fx_post_difference($invoice, $created_by);
}

/**
 * Settle the base-currency gap on a foreign invoice that has been paid off.
 *
 * The invoice put its base value on the account at the issue-date rate; each
 * receipt took its own base value off at the receipt-date rate. In the
 * document currency the account is square once the invoice is paid, but in
 * the base currency the two sides differ by whatever the rate did in between.
 * One fx_diff movement in the base currency for exactly that gap brings the
 * account's base balance back to zero, so the statement closes the way the
 * document did.
 *
 * Returns raised against the invoice are part of what it asks for, at the
 * rate they copied from it, so they are taken off the invoice side first.
 * Money beyond what the invoice then asks for goes back to the customer, so
 * its value at the invoice's rate is not part of the gap: counted in, a paid
 * invoice returned in full posted everything collected as a difference, and
 * the refund took it off the account a second time.
 *
 * Idempotent: one movement per invoice, keyed on doc_type/doc_id. Runs inside
 * the caller's transaction and never opens one.
 *
 * @param array $invoice     Invoice row (id, account_id, direction, currency, grand_total_base)
 * @param int   $created_by
 * @return bool  false only when a write failed; nothing to post is true
 */
function erp_fx_post_difference($invoice, $created_by = 0)
{
    $invoice_id = (int) ($invoice['id'] ?? 0);
    $account_id = (int) ($invoice['account_id'] ?? 0);

    if (($invoice_id <= 0) || ($account_id <= 0)) {
        return true;
    }

    // The rate is read here, as not every caller holds it.
    $booked = array(
        'currency' => $invoice['currency'] ?? '',
        'exchange_rate' => db_value("SELECT exchange_rate FROM erp_invoices WHERE id = '" . $invoice_id . "' LIMIT 1"),
    );

    if (erp_document_in_base($booked) || (!erp_fx_enabled() && (erp_fx_money_currency($booked) === erp_base_currency()))) {
        return true;
    }

    // An invoice once closed with the same number of another currency is short
    // of real money, not of a rate difference: posting the gap as one would
    // write that money off.
    if ((int) db_value("SELECT COUNT(*) FROM erp_settlements s
        JOIN erp_account_transactions t ON t.id = s.account_txn_id
        WHERE s.invoice_id = '" . $invoice_id . "'
          AND t.currency <> '" . escape(strtoupper(trim((string) $booked['currency']))) . "'") > 0) {
        return true;
    }

    // One difference per closing. A difference that was reversed when the
    // receipt behind it was cancelled does not count: the invoice is open
    // again and will need a fresh one when it closes next.
    $already = (int) db_value("SELECT COUNT(*) FROM erp_account_transactions d
        WHERE d.kind = 'fx_diff' AND d.doc_type = 'fx_diff' AND d.doc_id = '" . $invoice_id . "'
          AND NOT EXISTS (SELECT 1 FROM erp_account_transactions r
              WHERE r.kind = 'fx_diff' AND r.doc_type = 'cancel' AND r.doc_id = d.id)");

    if ($already > 0) {
        return true;
    }

    $difference = erp_fx_invoice_difference($invoice_id);

    if ($difference === false) {
        return false;
    }

    if ($difference === 0) {
        return true;
    }

    // A sale debited the account for the invoice and credited it for the
    // money: more base collected than invoiced leaves a credit that a debit
    // clears. A purchase is the mirror image.
    $is_sales = ((string) ($invoice['direction'] ?? 'sales') === 'sales');
    $direction = (($difference > 0) xor !$is_sales) ? 'debit' : 'credit';

    $posted = erp_account_post(array(
        'account_id' => $account_id,
        'doc_date' => date('Y-m-d'),
        'kind' => 'fx_diff',
        'direction' => $direction,
        'amount' => abs($difference),
        'currency' => erp_base_currency(),
        'exchange_rate' => 1,
        'exchange_rate_source' => 'base',
        'amount_base' => abs($difference),
        'doc_type' => 'fx_diff',
        'doc_id' => $invoice_id,
        'description' => lang(array(
            'string' => 'Exchange difference on {var:1}',
            'vars' => (string) ($invoice['full_number'] ?? ('#' . $invoice_id)),
        )),
        'created_by' => (int) $created_by,
    ));

    // Not every caller posts to the account itself: an allocation only pairs
    // what is there, and its balance would stay without this row.
    return ($posted !== false) && erp_account_refresh_balance($account_id);
}

/**
 * Take back the exchange difference posted when an invoice closed.
 *
 * The receipt that closed a foreign-currency invoice has been cancelled, or
 * its allocation removed, so the invoice is open again and the difference
 * booked against it says something that is no longer true. Like every other
 * correction it is reversed by an opposite movement, never deleted, and the
 * reversal points at the difference row it undoes so the closing that comes
 * next can post a fresh one.
 *
 * Runs inside the caller's transaction.
 *
 * @param int $invoice_id
 * @param int $created_by
 * @return bool  false when a posting failed
 */
function erp_fx_reverse_difference($invoice_id, $created_by = 0)
{
    $invoice_id = (int) $invoice_id;

    $differences = (array) db_items("SELECT d.* FROM erp_account_transactions d
        WHERE d.kind = 'fx_diff' AND d.doc_type = 'fx_diff' AND d.doc_id = '" . $invoice_id . "'
          AND NOT EXISTS (SELECT 1 FROM erp_account_transactions r
              WHERE r.kind = 'fx_diff' AND r.doc_type = 'cancel' AND r.doc_id = d.id)");

    foreach ($differences as $difference) {
        $posted = erp_account_post(array(
            'account_id' => (int) $difference['account_id'],
            'doc_date' => date('Y-m-d'),
            'kind' => 'fx_diff',
            'direction' => ((string) $difference['direction'] === 'debit') ? 'credit' : 'debit',
            'amount' => (int) $difference['amount'],
            'currency' => (string) $difference['currency'],
            'exchange_rate' => 1,
            'exchange_rate_source' => 'base',
            'amount_base' => (int) $difference['amount_base'],
            'doc_type' => 'cancel',
            'doc_id' => (int) $difference['id'],
            'description' => lang(array(
                'string' => '{var:1} cancelled',
                'vars' => (string) $difference['description'],
            )),
            'created_by' => (int) $created_by,
        ));

        if (($posted === false) || !erp_account_refresh_balance((int) $difference['account_id'])) {
            return false;
        }
    }

    return true;
}
