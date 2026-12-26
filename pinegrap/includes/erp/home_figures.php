<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * ERP - the home-currency figures of a document in a foreign currency.
 *
 * They count in the home currency's smallest unit: whole yen, hundredths of a
 * lira, a euro or a dinar. The document's total at its rate, rounded once, is
 * what everything else adds up to: the VAT is rounded for each rate, and the
 * net is what is left. A document booked with a fraction of a yen before
 * keeps hundredths to its end, so its receipts and returns still close it.
 *
 * In a home currency with decimals every function here gives erp_to_base()'s
 * figure.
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

/**
 * The smallest unit of the home currency in stored hundredths: 100 for yen,
 * 1 for a currency with decimals.
 *
 * @return int
 */
function erp_home_unit()
{
    return pg_currency_minor_step(erp_base_currency());
}

/**
 * The unit a home value is rounded to beside figures already booked: the home
 * currency's, or a hundredth while one of them has a fraction.
 *
 * @param int[] $booked  home values the new one is set against
 * @return int
 */
function erp_home_step($booked = array())
{
    return pg_money_step_kept(erp_home_unit(), $booked);
}

/**
 * An amount in the home currency at a rate, rounded once to erp_home_step().
 *
 * @param int   $amount  minor units of the document's currency
 * @param float $rate    home units per unit of it
 * @param int[] $booked
 * @return int
 */
function erp_home_value($amount, $rate, $booked = array())
{
    return erp_to_step($amount, $rate, erp_home_step($booked));
}

/**
 * The home figures of a foreign document in a home currency without decimals:
 * the total as booked, each rate's VAT, second tax and withholding rounded
 * once, the net the rest. Shown by rate, each net is rounded and the largest
 * takes what is left; within a rate the lines are shared the same way.
 *
 * @param array $document  currency, exchange_rate, grand_total, grand_total_base, withholding_total
 * @param array $lines     line_total, discount_amount, tax_rate, tax_total, tax2_rate,
 *                         tax2_amount, withholding_code, withholding_rate, withholding_amount
 * @return array|null  net, vat, tax2, withholding, and lines: the same names, each
 *                     line index => home value. null when the figures are converted one by
 *                     one: a home currency with decimals, a document in it or one booked
 *                     with a fraction
 */
function erp_home_figures($document, $lines)
{
    if ((erp_home_unit() === 1) || erp_document_in_base($document)) {
        return null;
    }

    $rate = (float) $document['exchange_rate'];
    $total = (int) ($document['grand_total'] ?? 0);
    $booked = (int) ($document['grand_total_base'] ?? 0);
    $step = erp_home_step(array($booked));

    if ($step === 1) {
        return null;
    }

    $own = array('net' => array(), 'vat' => array(), 'tax2' => array(), 'withholding' => array());
    $groups = $own;

    foreach ($lines as $index => $line) {
        $tax2 = (int) ($line['tax2_amount'] ?? 0);
        $tax_key = erp_rate_text($line['tax_rate'] ?? 0);
        $own['net'][$index] = (int) $line['line_total'] - (int) $line['discount_amount'];
        $own['vat'][$index] = (int) ($line['tax_total'] ?? 0) - $tax2;
        $own['tax2'][$index] = $tax2;
        $own['withholding'][$index] = (int) ($line['withholding_amount'] ?? 0);
        $groups['net'][$tax_key][] = $index;
        $groups['vat'][$tax_key][] = $index;
        $groups['tax2'][erp_rate_text($line['tax2_rate'] ?? 0)][] = $index;
        $groups['withholding'][($line['withholding_code'] ?? '') . '|' . erp_rate_text($line['withholding_rate'] ?? 0)][] = $index;
    }

    $figures = array('lines' => array());

    foreach (array('vat', 'tax2', 'withholding') as $name) {
        $figures[$name] = 0;
        $figures['lines'][$name] = array();

        foreach ($groups[$name] as $indexes) {
            $amounts = array_intersect_key($own[$name], array_flip($indexes));
            $value = erp_to_step(array_sum($amounts), $rate, $step);
            $figures[$name] += $value;
            $figures['lines'][$name] += erp_home_share($amounts, $value, $rate, $step);
        }
    }

    // A document from before the lines kept their withholding has it on its
    // header alone.
    $withheld = array_sum($own['withholding']);

    if (($withheld === 0) && ((int) ($document['withholding_total'] ?? 0) !== 0)) {
        $withheld = (int) $document['withholding_total'];
        $figures['withholding'] = erp_to_step($withheld, $rate, $step);
    }

    // Lines that do not come to the document's total are converted by their
    // own sum: the gap is no rounding.
    $sum = array_sum($own['net']) + array_sum($own['vat']) + array_sum($own['tax2']) - $withheld;
    $anchor = (($sum === $total) && ($booked !== 0)) ? $booked : erp_to_step($sum, $rate, $step);
    $figures['net'] = $anchor - $figures['vat'] - $figures['tax2'] + $figures['withholding'];

    $nets = array();

    foreach ($groups['net'] as $key => $indexes) {
        $nets[$key] = array_sum(array_intersect_key($own['net'], array_flip($indexes)));
    }

    $figures['lines']['net'] = array();

    foreach (erp_home_share($nets, $figures['net'], $rate, $step) as $key => $value) {
        $figures['lines']['net'] += erp_home_share(array_intersect_key($own['net'], array_flip($groups['net'][$key])), $value, $rate, $step);
    }

    return $figures;
}

/**
 * Amounts at a rate, each rounded to the step, the largest taking what is left
 * so that together they make the home value given. Pure.
 *
 * @param int[] $amounts  key => minor units of the document's currency
 * @param int   $value    their home value
 * @param float $rate
 * @param int   $step
 * @return int[]  the same keys
 */
function erp_home_share($amounts, $value, $rate, $step)
{
    $shares = array();
    $largest = null;

    foreach ($amounts as $key => $amount) {
        $shares[$key] = erp_to_step($amount, $rate, $step);

        if (($largest === null) || (abs($amount) > abs($amounts[$largest]))) {
            $largest = $key;
        }
    }

    if ($largest !== null) {
        $shares[$largest] += (int) $value - array_sum($shares);
    }

    return $shares;
}

/**
 * The home value of money that closes a part of a foreign invoice, or of a
 * return of it: at its own rate, in the unit the invoice was booked in. What
 * closes the rest at the invoice's own rate takes what is left of the
 * invoice's home total, so a rate that did not move leaves no difference.
 * Pure but for the home currency.
 *
 * @param array $invoice      exchange_rate, grand_total, grand_total_base, less its returns
 * @param int[] $allocations  what else is allocated to it, in its currency
 * @param int   $amount       in its currency
 * @param float $rate         the money's
 * @return int
 */
function erp_home_allocation($invoice, $allocations, $amount, $rate)
{
    $open = (int) $invoice['grand_total'] - array_sum(array_map('intval', $allocations));

    if (((int) $amount === $open) && erp_rate_same($rate, $invoice['exchange_rate'])) {
        return erp_remainder_base((int) $invoice['grand_total_base'], $allocations, (float) $rate);
    }

    return erp_home_value($amount, $rate, array((int) $invoice['grand_total_base']));
}

/**
 * erp_home_allocation() of an invoice as it stands, read under the caller's
 * lock on it.
 *
 * @param int   $invoice_id
 * @param int   $amount
 * @param float $rate
 * @param int   $txn_id  the ledger row whose allocation is being written, left out of the others
 * @return array  base; open: what the invoice is short of without that allocation
 */
function erp_home_allocation_read($invoice_id, $amount, $rate, $txn_id = 0)
{
    // Converted alike whatever is open.
    if (erp_home_unit() === 1) {
        return array('base' => erp_to_base($amount, $rate), 'open' => null);
    }

    $invoice_id = (int) $invoice_id;
    $invoice = db_item("SELECT exchange_rate, grand_total, grand_total_base FROM erp_invoices WHERE id = '" . $invoice_id . "' LIMIT 1");

    if (!is_array($invoice)) {
        return array('base' => erp_home_value($amount, $rate), 'open' => null);
    }

    $returned = db_item("SELECT COALESCE(SUM(grand_total), 0) AS amount, COALESCE(SUM(grand_total_base), 0) AS base FROM erp_invoices
        WHERE parent_invoice_id = '" . $invoice_id . "' AND doc_type = 'return' AND status <> 'cancelled'");
    $allocations = array_map('intval', array_column((array) db_items("SELECT s.amount FROM "
        . pg_erp_settlements_sql("e.invoice_id = '" . $invoice_id . "' AND e.account_txn_id <> '" . (int) $txn_id . "'") . " s"), 'amount'));
    $invoice['grand_total'] = (int) $invoice['grand_total'] - (int) ($returned['amount'] ?? 0);
    $invoice['grand_total_base'] = (int) $invoice['grand_total_base'] - (int) ($returned['base'] ?? 0);

    return array(
        'base' => erp_home_allocation($invoice, $allocations, $amount, $rate),
        'open' => $invoice['grand_total'] - array_sum($allocations),
    );
}

/**
 * The home value of money put on an account and on no invoice: in the unit the
 * account's movements in that currency are booked in. When it brings them to
 * zero it takes what they come to at home, where that is a unit away at most:
 * that much is rounding, not a rate. Pure but for the home currency.
 *
 * @param array  $position   the one of erp_fx_positions() the money goes to
 * @param int    $amount
 * @param float  $rate
 * @param string $direction  debit | credit
 * @return int
 */
function erp_home_on_account($position, $amount, $rate, $direction)
{
    $left = ($direction === 'debit') ? -(int) $position['base'] : (int) $position['base'];
    $closes = ((int) $position['amount'] === (($direction === 'debit') ? -(int) $amount : (int) $amount));
    $value = erp_home_value($amount, $rate, array($left));

    return ($closes && ($left > 0) && (abs($left - $value) <= erp_home_unit())) ? $left : $value;
}

/**
 * The home value of a receipt or a payment (erp_post_receipt()), read under
 * its locks: the part that closes the invoice named as its allocation is
 * booked, the rest at the rate; without an invoice erp_home_on_account().
 *
 * @param int    $invoice_id  0 for none
 * @param int    $account_id
 * @param string $currency    the money's
 * @param int    $amount
 * @param float  $rate
 * @param string $direction   the ledger row's: debit | credit
 * @param bool   $held        a deposit, or a movement that gives one back
 * @return int
 */
function erp_home_receipt_base($invoice_id, $account_id, $currency, $amount, $rate, $direction, $held = false)
{
    if ($currency === erp_base_currency()) {
        return (int) $amount;
    }

    if (erp_home_unit() === 1) {
        return erp_to_base($amount, $rate);
    }

    if ((int) $invoice_id > 0) {
        $whole = erp_home_allocation_read($invoice_id, $amount, $rate);
        $open = $whole['open'];

        if (($open === null) || ($open <= 0) || ($open >= (int) $amount)) {
            return $whole['base'];
        }

        return erp_home_allocation_read($invoice_id, $open, $rate)['base'] + erp_home_value((int) $amount - $open, $rate);
    }

    $own = strtoupper(trim((string) db_value("SELECT currency FROM erp_accounts WHERE id = '" . (int) $account_id . "' LIMIT 1")));

    $positions = erp_fx_positions($account_id, $currency, $own === erp_base_currency());

    return erp_home_on_account($held ? ($positions['held'] ?? array('amount' => 0, 'base' => 0)) : $positions['own'], $amount, $rate, $direction);
}

/**
 * The tax columns of erp_invoice_items erp_home_figures() reads, for a query
 * that already names the line's net; a column an old schema has not is 0.
 *
 * @return string  ', tax_rate, …'
 */
function erp_home_tax_columns()
{
    return ', tax_rate, tax_total, withholding_code, withholding_rate'
        . (waf_table_has_column('erp_invoice_items', 'tax2_amount') ? ', tax2_rate, tax2_amount' : ', 0 AS tax2_rate, 0 AS tax2_amount')
        . (waf_table_has_column('erp_invoice_items', 'withholding_amount') ? ', withholding_amount' : ', 0 AS withholding_amount');
}
