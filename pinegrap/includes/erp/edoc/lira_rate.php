<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The lira rate a document goes to a Turkish e-document service with.
 *
 * Paraşüt and İşbaşı read a document's rate as liras for one unit of its
 * currency. A document's own rate (erp_invoices.exchange_rate) is counted in
 * the shop's home currency, which is the same figure only while the lira is
 * the home currency. Everywhere else the rate is worked out here from the
 * lira's recorded rate of the document's day, and a document without one is
 * refused: the rate is part of a legal document, so none is made up.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

/** How many days before the document's day the lira's rate may be recorded: a feed publishes none on a weekend or a holiday. */
define('ERP_EDOC_LIRA_RATE_DAYS', 7);

/**
 * The lira rate of a document, from the rates the shop has recorded.
 *
 * @param array $invoice  currency, exchange_rate, exchange_rate_date, issue_date
 * @return array  As erp_edoc_lira_rate_of()
 */
function erp_edoc_lira_rate($invoice)
{
    $currency = strtoupper(trim((string) ($invoice['currency'] ?? '')));

    if (($currency === '') || ($currency === 'TRY')) {
        return erp_edoc_lira_rate_of($invoice, 'TRY', false);
    }

    $base = erp_base_currency();

    return erp_edoc_lira_rate_of($invoice, $base, ($base === 'TRY') ? false : erp_fx_rate_for('TRY', erp_edoc_lira_rate_day($invoice)));
}

/**
 * The day a document's rate belongs to: its rate's own day, else the day it
 * was issued. Pure.
 *
 * @param array $invoice
 * @return string  Y-m-d
 */
function erp_edoc_lira_rate_day($invoice)
{
    $day = (string) ($invoice['exchange_rate_date'] ?? '');

    return (preg_match('/^\d{4}-\d{2}-\d{2}$/', $day) && ($day !== '0000-00-00')) ? $day : (string) ($invoice['issue_date'] ?? '');
}

/**
 * The lira rate of a document, worked out. A recorded rate counts home units
 * for one lira (currency_rates), so the liras for one home unit are its
 * reciprocal, and those for one unit of a third currency the document's own
 * rate divided by it. Rounded once, to the decimals every rate is kept with.
 * Pure but for lang().
 *
 * @param array       $invoice   currency, exchange_rate, exchange_rate_date, issue_date
 * @param string      $base      erp_base_currency()
 * @param array|false $recorded  the lira's rate of the day, erp_fx_rate_for()
 * @return array  rate (liras for one unit of the document's currency; 0 when
 *                a lira shop's document holds none), date (the day the rate
 *                is of, '' for a document in liras), error ('' when it can go)
 */
function erp_edoc_lira_rate_of($invoice, $base, $recorded)
{
    $currency = strtoupper(trim((string) ($invoice['currency'] ?? '')));
    $own = (float) ($invoice['exchange_rate'] ?? 0);
    $day = erp_edoc_lira_rate_day($invoice);

    if (($currency === '') || ($currency === 'TRY')) {
        return array('rate' => 1.0, 'date' => '', 'error' => '');
    }

    if ($base === 'TRY') {
        return array('rate' => $own, 'date' => $day, 'error' => '');
    }

    if (($currency !== $base) && ($own <= 0)) {
        return array('rate' => 0.0, 'date' => $day, 'error' => lang(array(
            'string' => 'The document is in {var:1} and carries no exchange rate to the home currency ({var:2}), so its rate in Turkish lira cannot be worked out and it was not sent. Cancel it and issue it again with its rate.',
            'vars' => array($currency, $base),
        )));
    }

    $known = is_array($recorded) && ((float) $recorded['rate'] > 0)
        && ((string) $recorded['rate_date'] <= $day)
        && ((string) $recorded['rate_date'] >= date('Y-m-d', strtotime($day . ' -' . ERP_EDOC_LIRA_RATE_DAYS . ' days')));
    $rate = $known ? round((($currency === $base) ? 1.0 : $own) / (float) $recorded['rate'], ERP_RATE_DECIMALS) : 0.0;

    if (!$known && is_array($recorded) && ((string) ($recorded['source'] ?? '') === 'store')) {
        return array('rate' => 0.0, 'date' => $day, 'error' => erp_edoc_lira_rate_by_hand_refusal($invoice, $base, (string) $recorded['rate_date'], date('Y-m-d')));
    }

    if ($rate <= 0) {
        return array('rate' => 0.0, 'date' => $day, 'error' => lang(array(
            'string' => 'The document was not sent: it has to carry its exchange rate in Turkish lira, and no lira rate is recorded for {var:1} or the {var:2} days before it. The Turkish lira (TRY) has to be among the shop\'s currencies (Store > Currencies). Its rate is recorded there with every exchange rate update, or on the day you enter a new one by hand, and counts for documents dated from that day on.',
            'vars' => array($day, ERP_EDOC_LIRA_RATE_DAYS),
        )));
    }

    return array('rate' => $rate, 'date' => (string) $recorded['rate_date'], 'error' => '');
}

/**
 * Why a document is held back by a lira rate the shop set by hand too long
 * before it, and what lets it go. The text is kept on the invoice and read on
 * later days, so it names days, never "today". Pure but for lang().
 *
 * A rate entered counts from its own day on, so a document of a day that has
 * passed needs a new date; an order's invoice in the currency it was charged in
 * keeps the order's rate day (erp_order_invoice_currency()), and the order
 * screen's Create Invoice has no document to issue again.
 *
 * @param array  $invoice  an erp_invoices row that passed erp_edoc_with_orders(),
 *                         or the order screen's (no id)
 * @param string $base     erp_base_currency()
 * @param string $set_on   Y-m-d, the day the rate was set
 * @param string $today    Y-m-d
 * @return string
 */
function erp_edoc_lira_rate_by_hand_refusal($invoice, $base, $set_on, $today)
{
    $day = erp_edoc_lira_rate_day($invoice);
    $reason = lang(array(
        'string' => 'Not sent: the document needs the Turkish lira rate of {var:1}, and the rate you set by hand is of {var:2}, more than {var:3} days older.',
        'vars' => array($day, $set_on, ERP_EDOC_LIRA_RATE_DAYS),
    ));

    if ($day >= $today) {
        $way = lang(array(
            'string' => 'Enter the current lira rate (TRY) in Store > Currencies on {var:1} or in the {var:2} days before it, then send the document again.',
            'vars' => array($day, ERP_EDOC_LIRA_RATE_DAYS),
        ));
    } elseif (((int) ($invoice['id'] ?? 0) > 0)
        && ((!isset($invoice['order_number']) && empty($invoice['order_facts'])) || (strtoupper(trim((string) ($invoice['currency'] ?? ''))) === $base))) {
        $way = lang('A new rate does not count for a day that has passed: enter the current lira rate (TRY) in Store > Currencies, cancel this document and issue it again, dated the day of the new rate.');
    } else {
        $way = lang('A new rate does not count for a day that has passed, so this document cannot be sent from here: issue it by hand in your accounting program.');
    }

    return $reason . ' ' . $way;
}

/**
 * Writes down which rate a document went with and the day it is of. A
 * document in liras carries none.
 *
 * @param string $document  the document's number
 * @param string $service   the service's name
 * @param string $currency
 * @param float  $rate      liras for one unit of the currency
 * @param string $date      Y-m-d
 * @return void
 */
function erp_edoc_lira_rate_log($document, $service, $currency, $rate, $date)
{
    if (((float) $rate <= 0) || ((string) $date === '') || !function_exists('log_activity')) {
        return;
    }

    log_activity(pg_log_lang(array(
        'string' => 'document ({var:1}) went to {var:2} at 1 {var:3} = {var:4} TRY, the rate of {var:5}',
        'vars' => array((string) $document, (string) $service, strtoupper(trim((string) $currency)), erp_fx_rate_out($rate), (string) $date),
    )), (string) ($_SESSION['sessionusername'] ?? ''));
}
