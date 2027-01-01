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

require_once(PG_FUNCTIONS_DIR . '/includes/fn/erp_settled.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/home_figures.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/fx_positions.php');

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
            AND " . pg_erp_settled_sql('e.invoice_id = s.invoice_id AND e.account_txn_id = s.account_txn_id') . " <> 0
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
 * The currencies allowed, as a save of the Accounting settings stores them:
 * the ticked ones, then the stored codes that had no box to tick (the base,
 * and a code the store does not list). Dropped, a store with only its base
 * currency lost its whole list to a save of anything else, and a currency
 * listed afterwards was not allowed. Pure.
 *
 * @param array  $ticked the posted codes
 * @param array  $listed the codes the store lists beside the base, upper case
 * @param string $stored config.erp_fx_currencies as it is
 * @return array codes, upper case
 */
function erp_fx_codes_to_store($ticked, $listed, $stored)
{
    $codes = array();

    foreach (array(array($ticked, true), array(explode(',', $stored), false)) as $source) {
        foreach ($source[0] as $code) {
            $code = is_scalar($code) ? strtoupper(trim((string) $code)) : '';

            if (preg_match('/^[A-Z]{3}$/D', $code) && (in_array($code, $listed, true) === $source[1]) && !in_array($code, $codes, true)) {
                $codes[] = $code;
            }
        }
    }

    return $codes;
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
 * The currency an account is kept in: its stored code, or the base currency
 * for an account with none, as the export and a base currency move read it.
 *
 * @param string|null $stored  erp_accounts.currency
 * @return string
 */
function erp_account_own_currency($stored)
{
    $code = strtoupper(trim((string) $stored));

    return ($code !== '') ? $code : erp_base_currency();
}

/**
 * The currency a new document, receipt or payment of an account starts in:
 * the one the account is kept in, while the ERP offers it; the home currency
 * otherwise. Started in the home one, an order to a maker kept in dollars
 * asked for 12.35 of it instead of 12.35 dollars.
 *
 * @param int $account_id  0 for none
 * @return string
 */
function erp_fx_account_currency($account_id)
{
    $stored = (erp_fx_enabled() && ((int) $account_id > 0))
        ? (string) db_value("SELECT currency FROM erp_accounts WHERE id = '" . (int) $account_id . "' LIMIT 1")
        : '';

    return erp_fx_start_currency($stored, array_values(erp_fx_currency_options()), erp_base_currency());
}

/**
 * erp_fx_account_currency() from the account's stored currency. Pure.
 *
 * @param string|null $stored   erp_accounts.currency
 * @param string[]    $offered  the codes a document can be in
 * @param string      $base
 * @return string
 */
function erp_fx_start_currency($stored, $offered, $base)
{
    $code = strtoupper(trim((string) $stored));

    return (($code !== '') && in_array($code, $offered, true)) ? $code : (string) $base;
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

    if (($rate <= 0) || ($rate === 1.0) || (erp_rate_text($rate) === erp_rate_text(1))) {
        return true;
    }

    if ($carried === null) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/base_move_erp.php');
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
 * The rate an order's money is counted at in a currency on the day it moved:
 * the recorded one, the invoice's where none is recorded for its currency.
 *
 * A document booked one to one is not read at a rate of the history: old
 * versions wrote one fixed code on every row.
 *
 * @param string $code      the currency asked about
 * @param string $date      Y-m-d
 * @param string $currency  the invoice's
 * @param float  $rate      the invoice's
 * @return float  home units per unit, 0 when not known
 */
function erp_fx_day_rate($code, $date, $currency, $rate)
{
    if (($code === erp_base_currency()) || (($code === $currency) && (((float) $rate <= 0) || erp_rate_same($rate, 1)))) {
        return 1.0;
    }

    $known = erp_fx_rate_for($code, $date);

    return is_array($known) ? (float) $known['rate'] : (($code === $currency) ? (float) $rate : 0.0);
}

/**
 * The currency an invoice's or a till movement's money is in for the refund
 * step: its code, or the home currency for a row booked one to one under a
 * code the ERP does not use (erp_fx_money_currency()).
 *
 * @param array $row  currency, exchange_rate
 * @return string
 */
function erp_order_flow_money_currency($row)
{
    $currency = erp_fx_money_currency($row);

    return erp_fx_currency_allowed($currency) ? $currency : erp_fx_money_currency($row, false);
}

/**
 * Home money in another currency: whole units of one without decimals, as
 * nobody can send a part of a yen. Pure.
 *
 * @param int    $base home minor units
 * @param float  $rate home units per unit, above 0
 * @param string $code
 * @return array amount, slack (what the rounding of a home cent hides in a
 *               currency worth less than the home one)
 */
function erp_fx_units_of_home($base, $rate, $code)
{
    $step = pg_currency_minor_step($code);
    $slack = ((float) $rate < 1) ? (int) ceil(0.5 / (float) $rate) : 0;

    return array(
        'amount' => (int) pg_round_to_step((int) round((int) $base / (float) $rate), $step),
        'slack'  => ($step > 1) ? intdiv($slack + intdiv($step, 2), $step) * $step : $slack,
    );
}

/**
 * An order's money summed in one currency: a row in it at its own amount, any
 * other at the rate of the day it moved. Pure.
 *
 * @param array    $rows           currency, amount, amount_base, doc_date
 * @param string   $code
 * @param callable $rate_of        (code, date) => home units per unit, 0 when not known
 * @param float    $received_rate  used where none is known; 0 for one to one
 * @return array amount, exact (before rounding), slack (what the rounding of
 *               a home cent hides in a small currency)
 */
function erp_fx_money_sum(array $rows, $code, $rate_of, $received_rate = 0.0)
{
    $sum = array('amount' => 0, 'exact' => 0.0, 'slack' => 0);

    foreach ($rows as $row) {
        if ((string) $row['currency'] === $code) {
            $sum['amount'] += (int) $row['amount'];
            $sum['exact'] += (int) $row['amount'];
            continue;
        }

        $rate = (float) call_user_func($rate_of, $code, (string) $row['doc_date']);
        $rate = ($rate > 0) ? $rate : (($received_rate > 0) ? $received_rate : 1.0);
        // A home cent is worth more than one unit of a small currency: what
        // its rounding hides is not owed.
        $units = erp_fx_units_of_home($row['amount_base'], $rate, $code);
        $sum['amount'] += $units['amount'];
        $sum['slack'] += $units['slack'];
        $sum['exact'] += (int) $row['amount_base'] / $rate;
    }

    return $sum;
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
        case 'store':
            return lang('Set in Currencies');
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
    $excess_base = ($excess === (int) $returned) ? (int) $returned_base : erp_home_value($excess, (float) $rate, array((int) $total_base, (int) $returned_base));

    return (int) $collected_base - ((int) $total_base - (int) $returned_base) - $excess_base;
}

/**
 * The exchange difference an invoice carries as it stands: its allocations
 * against its total less its returns (erp_fx_difference()). In a home currency
 * without decimals the parts of an invoice can come to a unit more or less
 * than the whole, so money that all came at the invoice's rate has none.
 *
 * @param int $invoice_id
 * @return int|false  false when a figure could not be read
 */
function erp_fx_invoice_difference($invoice_id)
{
    $invoice_id = (int) $invoice_id;

    $collected = db_item("SELECT " . pg_erp_settled_sql("e.invoice_id = '" . $invoice_id . "'") . " AS amount, "
        . pg_erp_settled_sql("e.invoice_id = '" . $invoice_id . "'", '', 'amount_base') . " AS base");

    $returned = db_item("SELECT COALESCE(SUM(grand_total), 0) AS amount, COALESCE(SUM(grand_total_base), 0) AS base FROM erp_invoices
        WHERE parent_invoice_id = '" . $invoice_id . "'
          AND doc_type = 'return'
          AND status <> 'cancelled'");

    $document = db_item("SELECT grand_total, grand_total_base, exchange_rate FROM erp_invoices WHERE id = '" . $invoice_id . "' LIMIT 1");

    if (!is_array($collected) || !is_array($returned) || !is_array($document)) {
        return false;
    }

    if ((erp_home_unit() > 1) && ((int) db_value("SELECT COUNT(*) FROM " . pg_erp_settlements_sql("e.invoice_id = '" . $invoice_id . "'") . " s
        JOIN erp_account_transactions t ON t.id = s.account_txn_id
        WHERE ABS(t.exchange_rate - " . erp_rate_text($document['exchange_rate']) . ") >= 0.00000001") === 0)) {
        return 0;
    }

    return erp_fx_difference((int) $collected['amount'], (int) $collected['base'], (int) $document['grand_total'],
        (int) $document['grand_total_base'], (int) $returned['amount'], (int) $returned['base'], (float) $document['exchange_rate']);
}

/* ------------------------------------------------- the day of a difference */

/**
 * The first day from a date on that the period lock leaves open. Pure with a
 * lock date given.
 *
 * @param string      $date  Y-m-d
 * @param string|null $lock  the lock date, '' for none; null asks for it
 * @return string  Y-m-d
 */
function erp_fx_open_day($date, $lock = null)
{
    if ($lock === null) {
        $lock = function_exists('erp_lock_date') ? erp_lock_date() : '';
    }

    return (((string) $lock !== '') && ((string) $date <= (string) $lock))
        ? date('Y-m-d', strtotime($lock . ' +1 day'))
        : (string) $date;
}

/**
 * The day an invoice was settled, which its exchange difference is dated: the
 * latest of its own date and the dates of the movements that closed it. One
 * made once the invoice was covered closed nothing. In a locked period it is
 * the first open day. Pure with a lock date given.
 *
 * @param string      $issue_date  the invoice's, Y-m-d
 * @param int         $total       the invoice's total, document currency
 * @param array       $moves       doc_date and amount of each allocation (receipt,
 *                                 gift card, closed remainder) and each return
 * @param string|null $lock        erp_fx_open_day()
 * @return string  Y-m-d
 */
function erp_fx_settled_day($issue_date, $total, $moves, $lock = null)
{
    $day = (string) $issue_date;
    $covered = 0;

    usort($moves, function ($a, $b) {
        return strcmp((string) $a['doc_date'], (string) $b['doc_date']);
    });

    foreach ($moves as $move) {
        if ($covered >= (int) $total) {
            break;
        }

        $covered += (int) $move['amount'];
        $day = max($day, (string) $move['doc_date']);
    }

    return erp_fx_open_day($day, $lock);
}

/**
 * The day an exchange difference is taken back: the one its movement is
 * turned round on, never before the difference itself. An allocation that is
 * only removed turns nothing round, and the difference leaves its own day.
 * In a locked period it is the first open day. Pure with a lock date given.
 *
 * @param string      $written  the difference's date, Y-m-d
 * @param string      $left     the date of the row that turns the movement round, '' for none
 * @param string|null $lock     erp_fx_open_day()
 * @return string  Y-m-d
 */
function erp_fx_taken_back_day($written, $left, $lock = null)
{
    return erp_fx_open_day(max((string) $written, (string) $left), $lock);
}

/**
 * erp_fx_settled_day() of an invoice as it stands.
 *
 * @param int $invoice_id
 * @return string|false  false when a figure could not be read
 */
function erp_fx_invoice_settled_day($invoice_id)
{
    $invoice_id = (int) $invoice_id;

    $invoice = db_item("SELECT issue_date, grand_total FROM erp_invoices WHERE id = '" . $invoice_id . "' LIMIT 1");
    // A deposit pays from the day it is set against the invoice, not from the
    // day it came in.
    $paid_on = erp_held_deposit_ready() ? "IF(t.held_deposit = 1, s.last_date, COALESCE(t.doc_date, s.doc_date))" : "COALESCE(t.doc_date, s.doc_date)";
    $moves = db_items("SELECT " . $paid_on . " AS doc_date, s.amount AS amount FROM " . pg_erp_settlements_sql("e.invoice_id = '" . $invoice_id . "'") . " s
        LEFT JOIN erp_account_transactions t ON t.id = s.account_txn_id
        UNION ALL
        SELECT r.issue_date, r.grand_total FROM erp_invoices r
        WHERE r.parent_invoice_id = '" . $invoice_id . "' AND r.doc_type = 'return' AND r.status <> 'cancelled'");

    if (!is_array($invoice) || !is_array($moves)) {
        return false;
    }

    return erp_fx_settled_day((string) $invoice['issue_date'], (int) $invoice['grand_total'], $moves);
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
 * @param int    $invoice_id
 * @param int    $created_by
 * @param string $left  erp_fx_reverse_entries()
 * @return bool  false when a read or a posting failed
 */
function erp_fx_refresh_difference($invoice_id, $created_by = 0, $left = '')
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

    return erp_fx_reverse_difference($invoice_id, $created_by, $left) && erp_fx_post_difference($invoice, $created_by, $left);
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
 * It is dated the day the invoice was settled (erp_fx_settled_day()), however
 * late the money was typed. Written in place of one a cancel took back, it is
 * not dated before that: until then the old one stood, and both would count
 * in the same month.
 *
 * Idempotent: one movement per invoice, keyed on doc_type/doc_id. A gap that
 * no closing accounts for is left to erp_fx_square_settle(). Runs inside the
 * caller's transaction and never opens one.
 *
 * @param array  $invoice     Invoice row (id, account_id, direction, currency, grand_total_base)
 * @param int    $created_by
 * @param string $not_before  Y-m-d the difference it replaces was taken back on by a cancel, '' for none
 * @return bool  false only when a write failed; nothing to post is true
 */
function erp_fx_post_difference($invoice, $created_by = 0, $not_before = '')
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
    if ((int) db_value("SELECT COUNT(*) FROM " . pg_erp_settlements_sql("e.invoice_id = '" . $invoice_id . "'") . " s
        JOIN erp_account_transactions t ON t.id = s.account_txn_id
        WHERE t.currency <> '" . escape(strtoupper(trim((string) $booked['currency']))) . "'") > 0) {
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

    // Written already, when the account came to zero before this money was
    // allocated to the invoice.
    if (erp_fx_square_covers($invoice_id, $account_id)) {
        return true;
    }

    $difference = erp_fx_invoice_difference($invoice_id);

    if ($difference === false) {
        return false;
    }

    if ($difference === 0) {
        return true;
    }

    $day = erp_fx_invoice_settled_day($invoice_id);

    if ($day === false) {
        return false;
    }

    // A sale debited the account for the invoice and credited it for the
    // money: more base collected than invoiced leaves a credit that a debit
    // clears. A purchase is the mirror image.
    $is_sales = ((string) ($invoice['direction'] ?? 'sales') === 'sales');
    $direction = (($difference > 0) xor !$is_sales) ? 'debit' : 'credit';

    $posted = erp_account_post(array(
        'account_id' => $account_id,
        'doc_date' => max($day, (string) $not_before),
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
 * @param int    $invoice_id
 * @param int    $created_by
 * @param string $left  erp_fx_reverse_entries()
 * @return bool  false when a posting failed
 */
function erp_fx_reverse_difference($invoice_id, $created_by = 0, $left = '')
{
    return erp_fx_reverse_entries('fx_diff', (int) $invoice_id, $created_by, $left);
}

/**
 * Turn round every difference that stands under one key: an invoice's
 * (fx_diff, the invoice) or a square account's (fx_square, the ledger row
 * that brought it to zero).
 *
 * Runs inside the caller's transaction.
 *
 * @param string $doc_type  fx_diff, or what an account at zero was written under (fx_positions.php)
 * @param int    $doc_id
 * @param int    $created_by
 * @param string $left      the date of the row that turns its movement round, '' when
 *                          only an allocation goes (erp_fx_taken_back_day())
 * @return bool  false when a posting failed
 */
function erp_fx_reverse_entries($doc_type, $doc_id, $created_by = 0, $left = '')
{
    $differences = (array) db_items("SELECT d.* FROM erp_account_transactions d
        WHERE d.kind = 'fx_diff' AND d.doc_type = '" . escape($doc_type) . "' AND d.doc_id = '" . (int) $doc_id . "'
          AND NOT EXISTS (SELECT 1 FROM erp_account_transactions r
              WHERE r.kind = 'fx_diff' AND r.doc_type = 'cancel' AND r.doc_id = d.id)");

    foreach ($differences as $difference) {
        $posted = erp_account_post(array(
            'account_id' => (int) $difference['account_id'],
            'doc_date' => erp_fx_taken_back_day((string) $difference['doc_date'], $left),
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

/* --------------------------------------------------------- square accounts */

/**
 * The ledger rows (t) that are movements in a foreign currency.
 *
 * On an account kept in the home currency an exchange difference is none:
 * after a base currency move the older ones carry the old base's code, which
 * is foreign now. With foreign currencies off a row at rate 1 is home money
 * whatever its code says (erp_fx_money_currency()); counted in, it would
 * write a real debt off as a rate difference.
 *
 * @param string $currency
 * @param bool   $home  the account is kept in the home currency
 * @return string  an SQL condition
 */
function erp_fx_square_rows($currency, $home)
{
    return "(t.currency = '" . escape(strtoupper(trim((string) $currency))) . "'"
        . ($home ? " AND t.kind <> 'fx_diff'" . (erp_fx_enabled() ? '' : ' AND t.exchange_rate <> 1') : '') . ')';
}

/**
 * Where an account stands on all its movements in one foreign currency: the
 * sum in it, and their home value with the exchange differences written for
 * them. Whether it is at zero is asked of erp_fx_positions(), which tells the
 * deposits held apart from the rest.
 *
 * Movements in any other currency are left out of both, and so are their
 * differences. A home currency invoice still open on the account is real
 * money, and counting it would write a debt off as a rate difference.
 *
 * @param int    $account_id
 * @param string $currency  the account's own, or a foreign one on an account
 *                          kept in the home currency
 * @param int[]  $without   ledger rows to leave out
 * @param bool   $home      the account is kept in the home currency
 * @return array amount, base, last_id (the last movement in the currency),
 *               last_date (the latest date among them)
 */
function erp_fx_square_position($account_id, $currency, array $without = array(), $home = false)
{
    $code = escape(strtoupper(trim((string) $currency)));
    $counts = erp_fx_square_rows($currency, $home);
    $without = array_filter(array_map('intval', $without));

    // A reversal belongs to the difference it turns round (d); a square
    // account's difference to the currency of the movement it is keyed on.
    $row = db_item("SELECT
            COALESCE(SUM(CASE WHEN NOT " . $counts . " THEN 0 WHEN t.direction = 'debit' THEN t.amount ELSE -t.amount END), 0) AS amount,
            COALESCE(SUM(CASE WHEN t.direction = 'debit' THEN t.amount_base ELSE -t.amount_base END), 0) AS base,
            COALESCE(MAX(CASE WHEN " . $counts . " THEN t.id END), 0) AS last_id,
            COALESCE(MAX(CASE WHEN " . $counts . " THEN t.doc_date END), '') AS last_date
        FROM erp_account_transactions t FORCE INDEX (idx_statement)
        LEFT JOIN erp_account_transactions d ON t.kind = 'fx_diff' AND t.doc_type = 'cancel' AND d.id = t.doc_id
        WHERE t.account_id = '" . (int) $account_id . "'
          AND (" . $counts . "
            OR (t.kind = 'fx_diff' AND (
                (COALESCE(d.doc_type, t.doc_type) IN ('fx_square', 'fx_square_own', 'fx_square_held')
                    AND EXISTS (SELECT 1 FROM erp_account_transactions k WHERE k.id = COALESCE(d.doc_id, t.doc_id) AND k.currency = '" . $code . "'))
                OR (COALESCE(d.doc_type, t.doc_type) = 'fx_diff'
                    AND EXISTS (SELECT 1 FROM erp_invoices i WHERE i.id = COALESCE(d.doc_id, t.doc_id) AND i.currency = '" . $code . "'))
                OR (COALESCE(d.doc_type, t.doc_type) = 'store_credit_order'
                    AND EXISTS (SELECT 1 FROM erp_account_transactions o WHERE o.doc_type = 'store_credit_order'
                        AND o.doc_id = COALESCE(d.doc_id, t.doc_id) AND o.account_id = t.account_id AND o.currency = '" . $code . "')))))"
          . (empty($without) ? '' : " AND t.id NOT IN (" . implode(', ', $without) . ")"));

    return array(
        'amount' => (int) ($row['amount'] ?? 0),
        'base' => (int) ($row['base'] ?? 0),
        'last_id' => (int) ($row['last_id'] ?? 0),
        'last_date' => (string) ($row['last_date'] ?? ''),
    );
}

/**
 * What the positions of an account that are at zero in a foreign currency
 * still carry for it in the home currency.
 *
 * @param array  $account   id, currency, balance_fc
 * @param string $currency  the foreign currency asked about on an account kept
 *                          in the home one; empty for the account's own
 * @return array 'left' => erp_fx_positions_left(); 'positions' =>
 *               erp_fx_positions(), empty when there was nothing to read
 */
function erp_fx_square_left($account, $currency = '')
{
    $own = erp_account_own_currency($account['currency'] ?? '');
    $home = ($own === erp_base_currency());
    $currency = ($currency === '') ? $own : $currency;

    $none = array('left' => array(), 'positions' => array());

    if (($currency === '') || ($currency === erp_base_currency())) {
        return $none;
    }

    // Its cached position tells it for an account's own currency alone, and
    // only while no deposit stands beside the rest.
    if (($currency === $own) && ((int) ($account['balance_fc'] ?? 0) !== 0) && !erp_held_deposit_on((int) ($account['id'] ?? 0), $currency)) {
        return $none;
    }

    $positions = erp_fx_positions((int) ($account['id'] ?? 0), $currency, $home);

    return array('left' => erp_fx_positions_left($positions), 'positions' => $positions);
}

/**
 * What the line of a square account says. Less than one unit of a home
 * currency without decimals is what money booked in fractions before whole
 * units left, no rate's doing, and an accountant would look for one.
 *
 * @param string $currency  the one that is at zero
 * @param int    $base      what is left in the home currency
 * @param string $doc_type  erp_fx_position_type()
 * @return string
 */
function erp_fx_square_text($currency, $base, $doc_type = 'fx_square')
{
    if (abs((int) $base) < erp_home_unit()) {
        $words = 'Remainder of amounts booked in fractions before whole units, the balance in {var:1} is zero';
    } elseif ($doc_type === 'fx_square_held') {
        $words = 'Exchange difference, no deposit in {var:1} is held any more';
    } elseif ($doc_type === 'fx_square_own') {
        $words = 'Exchange difference, apart from the deposits the balance in {var:1} is zero';
    } else {
        $words = 'Exchange difference, the balance in {var:1} is zero';
    }

    return lang(array('string' => $words, 'vars' => (string) $currency));
}

/**
 * Write what a square account has left as an exchange difference.
 *
 * Keyed on the movement that brought the account to zero, so it can go when
 * that movement does. Runs inside the caller's transaction.
 *
 * @param int    $account_id
 * @param string $currency    the one that is at zero
 * @param array  $position    one of erp_fx_positions()
 * @param string $date        Y-m-d
 * @param int    $created_by
 * @param string $doc_type    erp_fx_position_type()
 * @return bool
 */
function erp_fx_square_write($account_id, $currency, $position, $date, $created_by, $doc_type = 'fx_square')
{
    $posted = erp_account_post(array(
        'account_id' => (int) $account_id,
        'doc_date' => $date,
        'kind' => 'fx_diff',
        'direction' => ($position['base'] > 0) ? 'credit' : 'debit',
        'amount' => abs($position['base']),
        'currency' => erp_base_currency(),
        'exchange_rate' => 1,
        'exchange_rate_source' => 'base',
        'amount_base' => abs($position['base']),
        'doc_type' => $doc_type,
        'doc_id' => $position['last_id'],
        'description' => erp_fx_square_text($currency, $position['base'], $doc_type),
        'created_by' => (int) $created_by,
    ));

    return ($posted !== false) && erp_account_refresh_balance((int) $account_id);
}

/**
 * Whether the gap of an invoice is part of a difference written when its
 * account came to zero in the invoice's currency: the invoice, its returns
 * and the money allocated to it were all on the account by then.
 *
 * Not any more when that sum was changed afterwards: an earlier difference
 * of the account that still held the invoice, or the invoice's own, was
 * reversed.
 *
 * @param int $invoice_id
 * @param int $account_id
 * @return bool
 */
function erp_fx_square_covers($invoice_id, $account_id)
{
    $invoice_id = (int) $invoice_id;
    $account_id = (int) $account_id;

    $squares = (array) db_items("SELECT s.id, COALESCE(c.id, 0) AS reversal_id, s.doc_type
        FROM erp_account_transactions s
        LEFT JOIN erp_account_transactions c ON c.kind = 'fx_diff' AND c.doc_type = 'cancel' AND c.doc_id = s.id
        WHERE s.account_id = '" . $account_id . "' AND s.kind = 'fx_diff'
          AND ((s.doc_type IN ('fx_square', 'fx_square_own') AND EXISTS (SELECT 1 FROM erp_account_transactions k
                JOIN erp_invoices i ON i.id = '" . $invoice_id . "' AND i.currency = k.currency
                WHERE k.id = s.doc_id))
            OR (s.doc_type = 'fx_diff' AND s.doc_id = '" . $invoice_id . "'))
        ORDER BY s.id ASC");

    if (!array_intersect(array('fx_square', 'fx_square_own'), array_column($squares, 'doc_type'))) {
        return false;
    }

    $last = max(
        (int) db_value("SELECT MAX(id) FROM erp_account_transactions
            WHERE doc_type = 'invoice' AND doc_id = '" . $invoice_id . "' AND account_id = '" . $account_id . "'"),
        (int) db_value("SELECT MAX(s.account_txn_id) FROM " . pg_erp_settlements_sql("e.invoice_id = '" . $invoice_id . "'") . " s"),
        (int) db_value("SELECT MAX(t.id) FROM erp_invoices r
            JOIN erp_account_transactions t ON t.doc_type = 'return' AND t.doc_id = r.id
            WHERE r.parent_invoice_id = '" . $invoice_id . "' AND r.doc_type = 'return' AND r.status <> 'cancelled'")
    );

    if (erp_fx_square_holds($squares, $last)) {
        return true;
    }

    // The ordinary position has a deposit's part from the day the document
    // took it, not from the day the deposit came in.
    return in_array('fx_square_own', array_column($squares, 'doc_type'), true)
        && erp_fx_square_holds($squares, max($last, erp_fx_position_taken_last($invoice_id, $account_id)), 'fx_square_own');
}

/**
 * Whether a standing difference of a square account counts everything up to
 * a ledger row. Pure.
 *
 * @param array $squares  the account's fx_square rows and the invoice's own
 *                        fx_diff rows: id, reversal_id (0 while it stands), doc_type
 * @param int   $last     the last ledger row of the invoice and its money
 * @param string $type    the differences asked about, by doc_type
 * @return bool
 */
function erp_fx_square_holds($squares, $last, $type = 'fx_square')
{
    if ((int) $last <= 0) {
        return false;
    }

    foreach ($squares as $square) {
        if (((string) $square['doc_type'] !== $type) || ((int) $square['reversal_id'] > 0) || ((int) $square['id'] <= (int) $last)) {
            continue;
        }

        $holds = true;

        foreach ($squares as $earlier) {
            if (((int) $earlier['id'] < (int) $square['id']) && ((int) $earlier['reversal_id'] > (int) $square['id'])
                && (((string) $earlier['doc_type'] === 'fx_diff') || ((int) $earlier['id'] > (int) $last))) {
                $holds = false;
            }
        }

        if ($holds) {
            return true;
        }
    }

    return false;
}

/**
 * The difference that counted a movement: the first one standing after it,
 * unless the account was at zero in between, which the movement then belongs
 * to. Pure.
 *
 * @param array $moves    the account's movements in its currency by id: id,
 *                        amount (above 0 for a debit)
 * @param array $squares  ledger row the difference is keyed on, ascending
 * @param int   $row_id   the movement
 * @return int  the key, 0 for none
 */
function erp_fx_square_of($moves, $squares, $row_id)
{
    foreach ($squares as $key) {
        if ((int) $key < (int) $row_id) {
            continue;
        }

        $sum = 0;

        foreach ($moves as $move) {
            $sum += (int) $move['amount'];

            if (((int) $move['id'] >= (int) $row_id) && ($sum === 0)) {
                return ((int) $move['id'] === (int) $key) ? (int) $key : 0;
            }
        }

        return 0;
    }

    return 0;
}

/**
 * Take back the difference of a square account that counted a movement now
 * cancelled.
 *
 * A paid invoice whose gap was part of it gets its own difference: the money
 * that closed it stands. Runs inside the caller's transaction.
 *
 * @param int    $account_id
 * @param string $currency    the cancelled movement's
 * @param int    $row_id      the cancelled movement's ledger row
 * @param int    $created_by
 * @param bool   $home        the account is kept in the home currency
 * @param string $left        erp_fx_reverse_entries()
 * @return bool
 */
function erp_fx_square_withdraw($account_id, $currency, $row_id, $created_by, $home = false, $left = '')
{
    $account_id = (int) $account_id;
    $code = escape($currency);

    $squares = array_map('intval', array_column((array) db_items("SELECT DISTINCT s.doc_id FROM erp_account_transactions s
        WHERE s.account_id = '" . $account_id . "' AND s.kind = 'fx_diff' AND s.doc_type = 'fx_square' AND s.doc_id >= '" . (int) $row_id . "'
          AND EXISTS (SELECT 1 FROM erp_account_transactions k WHERE k.id = s.doc_id AND k.currency = '" . $code . "')
          AND NOT EXISTS (SELECT 1 FROM erp_account_transactions c
              WHERE c.kind = 'fx_diff' AND c.doc_type = 'cancel' AND c.doc_id = s.id)
        ORDER BY s.doc_id ASC"), 'doc_id'));

    if (empty($squares)) {
        return erp_fx_position_withdraw_row($account_id, $currency, $home, (int) $row_id, $created_by, $left);
    }

    $key = erp_fx_square_of((array) db_items("SELECT t.id, IF(t.direction = 'debit', t.amount, -t.amount) AS amount FROM erp_account_transactions t
        WHERE t.account_id = '" . $account_id . "' AND " . erp_fx_square_rows($currency, $home) . " AND t.id <= '" . $squares[0] . "'
        ORDER BY t.id ASC"), $squares, $row_id);

    return (($key === 0) || erp_fx_square_take_back($account_id, $currency, 'fx_square', $key, $created_by, $left))
        && erp_fx_position_withdraw_row($account_id, $currency, $home, (int) $row_id, $created_by, $left);
}

/**
 * Turn round what an account at zero was written, and give each paid invoice
 * whose gap was part of it a difference of its own: the money that closed it
 * stands. Runs inside the caller's transaction.
 *
 * @param int    $account_id
 * @param string $currency
 * @param string $doc_type    fx_square, fx_square_own or fx_square_held
 * @param int    $key         the ledger row it is keyed on
 * @param int    $created_by
 * @param string $left        erp_fx_reverse_entries()
 * @return bool
 */
function erp_fx_square_take_back($account_id, $currency, $doc_type, $key, $created_by, $left = '')
{
    $account_id = (int) $account_id;
    $code = escape($currency);
    $key = (int) $key;
    $invoices = array();

    foreach ((erp_fx_auto_diff() && ($doc_type !== 'fx_square_held')) ? (array) db_items("SELECT i.id, i.account_id, i.direction, i.currency, i.full_number
        FROM erp_account_transactions t
        JOIN erp_invoices i ON i.id = t.doc_id
        WHERE t.account_id = '" . $account_id . "' AND t.doc_type = 'invoice' AND t.currency = '" . $code . "' AND t.id <= '" . $key . "'
          AND i.doc_type = 'invoice' AND i.status = 'paid'
        ORDER BY t.id ASC") : array() as $invoice) {
        if (erp_fx_square_covers((int) $invoice['id'], $account_id)) {
            $invoices[] = $invoice;
        }
    }

    if (!erp_fx_reverse_entries($doc_type, $key, $created_by, $left)) {
        return false;
    }

    foreach ($invoices as $invoice) {
        if (!erp_fx_post_difference($invoice, $created_by, $left)) {
            return false;
        }
    }

    return true;
}

/**
 * The foreign currencies a posting may have brought to zero on an account.
 *
 * An account kept in a foreign currency is settled in that one alone. One in
 * the home currency has a sum for each foreign currency on it; they are asked
 * for only when the posting wrote a movement in one or an exchange
 * difference, so home currency postings cost nothing here.
 *
 * @param int    $account_id
 * @param string $own    the account's currency
 * @param array  $moves  the posting's ledger rows on it ($GLOBALS['_erp_tx_moves'])
 * @return string[]
 */
function erp_fx_square_currencies($account_id, $own, $moves)
{
    $base = erp_base_currency();

    if ($own !== $base) {
        return ($own === '') ? array() : array($own);
    }

    $foreign = false;

    foreach ($moves as $move) {
        $foreign = $foreign || ($move['currency'] !== $base) || ($move['kind'] === 'fx_diff');
    }

    return $foreign ? erp_fx_square_codes($account_id) : array();
}

/**
 * Every foreign currency an account has a movement in.
 *
 * @param int $account_id
 * @return string[]
 */
function erp_fx_square_codes($account_id)
{
    return array_map('strtoupper', array_column((array) db_items("SELECT DISTINCT currency FROM erp_account_transactions
        WHERE account_id = '" . (int) $account_id . "' AND currency NOT IN ('" . escape(erp_base_currency()) . "', '')
        ORDER BY currency ASC"), 'currency'));
}

/**
 * The last step of a posting: an account whose movements in a foreign
 * currency came to zero carries nothing for them in the home currency either.
 * That is the account's own currency, or each foreign one on an account kept
 * in the home currency.
 *
 * A closing invoice posts its own difference (erp_fx_post_difference()). This
 * writes what no document accounts for, such as money given back over a
 * return at another rate, on the date of the movement that brought the
 * account to zero, and takes it back when a movement it counted is cancelled.
 *
 * An account that holds a deposit has two such sums, each settled by itself
 * (erp_fx_positions()). One that stood at zero with a balance left before this
 * posting, and was not moved in that currency by it, is left as it is.
 *
 * Runs inside the transaction erp_tx_commit() is about to end.
 *
 * @return bool  false with the reason in erp_db_error()
 */
function erp_fx_square_settle()
{
    $taken = (array) ($GLOBALS['_erp_tx_taken'] ?? array());

    foreach ((array) $GLOBALS['_erp_tx_moves'] + array_fill_keys(array_keys($taken), array()) as $account_id => $moves) {
        $account = db_item("SELECT id, currency FROM erp_accounts WHERE id = '" . (int) $account_id . "' LIMIT 1");
        $own = erp_account_own_currency($account['currency'] ?? '');

        $mixed = erp_fx_square_mixed((int) $account_id);
        $currencies = array_filter(array_merge(array_column($taken[$account_id] ?? array(), 'currency'), array_keys($mixed)), function ($currency) use ($own) {
            return ($own === erp_base_currency()) || ($own === $currency);
        });

        foreach (array_unique(array_merge(erp_fx_square_currencies((int) $account_id, $own, $moves), $currencies)) as $currency) {
            if (!erp_fx_square_settle_currency((int) $account_id, $currency, $moves, $own === erp_base_currency(), $mixed[$currency] ?? array())) {
                return false;
            }
        }
    }

    return true;
}

/**
 * erp_fx_square_settle() for one account and one foreign currency.
 *
 * @param int    $account_id
 * @param string $currency
 * @param array  $moves  the posting's ledger rows on the account
 * @param bool   $home   the account is kept in the home currency
 * @param array  $mixed  erp_fx_square_mixed() of the currency
 * @return bool
 */
function erp_fx_square_settle_currency($account_id, $currency, $moves, $home, $mixed = array())
{
    $account_id = (int) $account_id;
    $taken = array_filter((array) ($GLOBALS['_erp_tx_taken'][$account_id] ?? array()), function ($part) use ($currency) {
        return $part['currency'] === $currency;
    });
    $created_by = (int) (($moves ? end($moves) : end($taken))['created_by'] ?? 0);
    $withdrawn = (array) ($GLOBALS['_erp_tx_withdrawn'] ?? array());
    $left_on = '';

    foreach ($moves as $move) {
        // The day the withdrawn movement was turned round on.
        if ($move['kind'] !== 'fx_diff') {
            $left_on = max($left_on, (string) $move['doc_date']);
        }

        if (($move['doc_type'] === 'cancel') && ($move['kind'] !== 'fx_diff')) {
            $withdrawn[] = ($move['reverses'] > 0) ? $move['reverses'] : (int) db_value("SELECT MIN(id) FROM erp_account_transactions
                WHERE doc_type IN ('invoice', 'return') AND doc_id = '" . $move['doc_id'] . "' AND account_id = '" . $account_id . "'");
        }
    }

    foreach (array_unique(array_filter($withdrawn)) as $row_id) {
        if (((int) db_value("SELECT account_id FROM erp_account_transactions t WHERE t.id = '" . (int) $row_id . "'
                AND " . erp_fx_square_rows($currency, $home) . " LIMIT 1") === $account_id)
            && !erp_fx_square_withdraw($account_id, $currency, (int) $row_id, $created_by, $home, $left_on)) {
            return false;
        }
    }

    if (!erp_fx_positions_released($account_id, $currency, $home, $left_on) || !erp_fx_square_unmix($account_id, $currency, $mixed, $created_by)) {
        return false;
    }

    // Read under the account's lock; what follows is a plain read.
    $account = db_item("SELECT id, currency, balance_fc FROM erp_accounts WHERE id = '" . $account_id . "' LIMIT 1 FOR UPDATE");

    if (!erp_fx_auto_diff()) {
        return true;
    }

    $found = erp_fx_square_left((array) $account, $currency);

    foreach ($found['left'] as $which => $left) {
        // Whether this posting moved the position: the last row counted is one
        // of its own, a document took a part of a deposit or gave it back, or
        // a difference that counted both positions went.
        $moved = $taken || $mixed || (isset($moves[$left['last_id']]) && ($moves[$left['last_id']]['currency'] === $currency));

        if (!$moved && !erp_fx_position_left_now($account_id, $currency, $which, $found['positions'], $home)) {
            continue;
        }

        if (!erp_fx_square_write($account_id, $currency, $left, erp_fx_open_day($left['last_date']), $created_by, erp_fx_position_type($which, $found['positions']))) {
            return false;
        }
    }

    return true;
}

/**
 * What the exchange rates left on an account for each position at zero in a
 * currency (erp_fx_positions()): in the account's own, or in each foreign one
 * on an account kept in the home currency. A difference that counted a deposit
 * still held as paid is named instead (erp_fx_square_mixed()): what the
 * positions carry is known once it is taken back.
 *
 * @param array $account  id, currency, balance_fc
 * @return array lines: currency, type (erp_fx_position_type(), 'mixed' for one
 *               to be taken back), base (home currency, above 0: the account
 *               owes it), last_date, date (the day it would be written on);
 *               open: the foreign currencies of a home currency account whose
 *               movements are not at zero
 */
function erp_fx_square_lines($account)
{
    $own = erp_account_own_currency($account['currency'] ?? '');
    $home = ($own === erp_base_currency());
    $found = array('lines' => array(), 'open' => array());

    $mixed = erp_fx_square_mixed((int) $account['id']);

    foreach ($home ? erp_fx_square_codes((int) $account['id']) : array($own) as $currency) {
        foreach ($mixed[$currency] ?? array() as $square) {
            $found['lines'][] = array(
                'currency' => $currency,
                'type' => 'mixed',
                'base' => ((string) $square['direction'] === 'debit') ? (int) $square['amount_base'] : -(int) $square['amount_base'],
                'last_date' => (string) $square['doc_date'],
                'date' => erp_fx_open_day((string) $square['doc_date']),
            );
        }

        if (!empty($mixed[$currency])) {
            continue;
        }

        $at_zero = erp_fx_square_left($account, $currency);

        foreach ($at_zero['left'] as $which => $position) {
            $found['lines'][] = array(
                'currency' => $currency,
                'type' => erp_fx_position_type($which, $at_zero['positions']),
                'base' => $position['base'],
                'last_date' => $position['last_date'],
                'date' => erp_fx_open_day($position['last_date']),
            );
        }

        if ($home && !$at_zero['left'] && array_filter(array_column(array_filter($at_zero['positions']), 'amount'))) {
            $found['open'][] = $currency;
        }
    }

    return $found;
}

/**
 * What a line says before its day. Plain text.
 *
 * @param array $line  erp_fx_square_lines()
 * @return string
 */
function erp_fx_square_line_text($line)
{
    $vars = array((string) $line['currency'], erp_money_out(abs((int) $line['base'])), ((int) $line['base'] > 0) ? lang('owes you') : lang('you owe'));

    switch ($line['type'] ?? 'fx_square') {
        case 'mixed':
            return lang(array('string' => 'An exchange difference of {var:2} was written while a deposit in {var:1} was still held and other movements in {var:1} were open, as if the two had closed each other.', 'vars' => $vars));
        case 'fx_square_held':
            return lang(array('string' => 'No deposit in {var:1} is held any more, but the exchange rates left {var:2} ({var:3}).', 'vars' => $vars));
        case 'fx_square_own':
            return lang(array('string' => 'The balance in {var:1} without the deposits is zero, but the exchange rates left {var:2} ({var:3}).', 'vars' => $vars));
    }

    return lang(array('string' => 'The balance in {var:1} is zero, but the exchange rates left {var:2} ({var:3}).', 'vars' => $vars));
}

/**
 * How a line would be written: as a gain or a loss, on which day and why
 * that one. Plain text.
 *
 * @param array $line  erp_fx_square_lines()
 * @return string
 */
function erp_fx_square_line_day($line)
{
    $date = prepare_form_data_for_output($line['date'], 'date', false);
    $loss = ((int) $line['base'] > 0);

    if (($line['type'] ?? '') === 'mixed') {
        return lang(array(
            'string' => ($line['date'] === $line['last_date'])
                ? 'It is taken back by a row of its own dated {var:1}, the day of the difference.'
                : 'It is taken back by a row of its own dated {var:1}, the first open day: the difference is in the locked period.',
            'vars' => $date,
        ));
    }

    if ($line['date'] === $line['last_date']) {
        return lang(array(
            'string' => $loss
                ? 'It is written as an exchange loss dated {var:1}, the day of the last movement in {var:2}.'
                : 'It is written as an exchange gain dated {var:1}, the day of the last movement in {var:2}.',
            'vars' => array($date, (string) $line['currency']),
        ));
    }

    return lang(array(
        'string' => $loss
            ? 'It is written as an exchange loss dated {var:1}, the first open day: the last movement in {var:2} is in the locked period.'
            : 'It is written as an exchange gain dated {var:1}, the first open day: the last movement in {var:2} is in the locked period.',
        'vars' => array($date, (string) $line['currency']),
    ));
}

/**
 * Write what the movements in a currency at zero have left on an account, on
 * request.
 *
 * On the day of the last of them, the first open day when that one is locked.
 * A difference that counted a deposit still held as paid is taken back first.
 *
 * @param int    $account_id
 * @param int    $created_by
 * @param string $currency  a foreign one on an account kept in the home
 *                          currency; empty for the account's own
 * @return array ['success' => bool, 'amount' => int written, 'taken_back' =>
 *               int (both home currency), 'error' => string]
 */
function erp_fx_square_post($account_id, $created_by = 0, $currency = '')
{
    $fail = function ($message) {
        return array('success' => false, 'amount' => 0, 'taken_back' => 0, 'error' => $message);
    };

    if (!erp_tx_begin()) {
        return $fail(erp_tx_error());
    }

    // Before the figures are read: pressed twice, the second finds nothing.
    if (!erp_lock_rows('erp_accounts', array((int) $account_id))) {
        $error = erp_db_error();
        erp_tx_rollback();
        return $fail($error);
    }

    $account = db_item("SELECT id, currency, balance_fc FROM erp_accounts WHERE id = '" . (int) $account_id . "' LIMIT 1");
    $own = is_array($account) ? erp_account_own_currency($account['currency']) : '';
    $currency = strtoupper(trim((string) $currency));
    $currency = ($currency === '') ? $own : $currency;

    // An account kept in one foreign currency is settled in that one alone.
    $asked = is_array($account) && (($currency === $own) || ($own === erp_base_currency()));
    $mixed = $asked ? (erp_fx_square_mixed((int) $account_id, $currency)[$currency] ?? array()) : array();
    $written = erp_fx_square_unmix((int) $account_id, $currency, $mixed, (int) $created_by);
    $found = $asked ? erp_fx_square_left($account, $currency) : array('left' => array(), 'positions' => array());

    if ($written && !$mixed && !$found['left']) {
        erp_tx_rollback();
        return $fail(lang('There is no exchange difference left to write on this account.'));
    }

    foreach ($found['left'] as $which => $left) {
        $written = $written && erp_fx_square_write((int) $account_id, $currency, $left, erp_fx_open_day($left['last_date']), (int) $created_by, erp_fx_position_type($which, $found['positions']));
    }

    if (!$written || !erp_tx_commit()) {
        $error = erp_db_error();
        erp_tx_rollback();
        return $fail(($error !== '') ? $error : lang('The exchange difference could not be written.'));
    }

    return array(
        'success' => true,
        'amount' => abs((int) array_sum(array_column($found['left'], 'base'))),
        'taken_back' => abs((int) array_sum(array_map(function ($square) {
            return ((string) $square['direction'] === 'debit') ? (int) $square['amount_base'] : -(int) $square['amount_base'];
        }, $mixed))),
        'error' => '',
    );
}
