<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Cash rounding: an amount no coin pays is rounded to the smallest coin when
 * it is paid in cash. The rule belongs to the currency the cash is paid in,
 * wherever the shop is; only the euro goes by the shop's country, as each
 * country decided for itself. This file holds the one list of the rules and
 * what is asked of it; the counter sale, the ERP's receipts and the screens
 * call it. The entry a difference leaves is in includes/erp/cash_rounding.php.
 *
 * Loaded by the modules that ask it, not by functions.php.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_currency.php');

/**
 * The rules, one line a currency (a country for the euro): the step in stored
 * hundredths, and the way of a payment: 'near' (the nearest, the middle goes
 * up), 'near_down' (the nearest, the middle goes down) or 'down'. A refund
 * goes the other way where the way favours the buyer, so nobody is given less
 * than they are owed (pg_cash_rounding_apply()). A currency is added only
 * with the official page it was read on and the day. Pure.
 *
 * @return array  code => [step, way], EUR => country => [step, way]
 */
function pg_cash_rounding_rules()
{
    return array(
        // seco.admin.ch/de/faq-pbv, 2026-12-24: the total is rounded down; rounding up would make the shown price misleading. Of a refund it says nothing.
        'CHF' => array(5, 'down'),
        // budget.canada.ca/2012/themes/rounding-arrondissement-eng.html, 2026-12-24
        'CAD' => array(5, 'near'),
        // consumerprotection.wa.gov.au/rounding, 2026-12-24
        'AUD' => array(5, 'near'),
        // consumerprotection.govt.nz "Cash and EFTPOS", 2026-12-24: the nearest 10c. A 5 is the shop's own policy
        // (taxtechnical.ird.govt.nz, removal of 5 cent coins): down here, in the buyer's favour.
        'NZD' => array(10, 'near_down'),
        // retsinformation.dk BEK 928 of 19/09/2008, 2026-12-24: the nearest; the middle is not named
        'DKK' => array(50, 'near'),
        // riksdagen.se SFS 1970:1029, 2026-12-24: 1-49 down, 50-99 up
        'SEK' => array(100, 'near'),
        // norges-bank.no, regulation on the withdrawal of the 50-ore coin, 2026-12-24: 1-49 down, 50-99 up
        'NOK' => array(100, 'near'),
        // mf.gov.cz "Zaokrouhlovani pri platbe kartou" (Act 634/1992, section 3), 2026-12-24: the nearest coin, 1 koruna; the middle is not named
        'CZK' => array(100, 'near'),
        // njt.jog.gov.hu Act III of 2008, 2026-12-24: 2.50 up to 5
        'HUF' => array(500, 'near'),
        // boi.org.il, cancellation of the 5 agorot coin, 2026-12-24: 1-4 down, 5-9 up
        'ILS' => array(10, 'near'),
        'EUR' => array(
            // news.economie.fgov.be/232412, 2026-12-24
            'BE' => array(5, 'near'),
            // eestipank.ee, FAQ about the rounding rule, 2026-12-24: refunds too
            'EE' => array(5, 'near'),
            // finlex.fi 890/2000, 2026-12-24
            'FI' => array(5, 'near'),
            // centralbank.ie/consumer-hub/rounding, 2026-12-24
            'IE' => array(5, 'near'),
            // agenziaentrate.gov.it, consulenza giuridica 3/2022 (DL 50/2017, art. 13-quater), 2026-12-24
            'IT' => array(5, 'near'),
            // vmi.lt, letter on the rounding law XIV-2515, 2026-12-24
            'LT' => array(5, 'near'),
            // rijksoverheid.nl, "Mogen winkeliers betalingen afronden", 2026-12-24
            'NL' => array(5, 'near'),
            // nbs.sk, "Fakty k zaokruhlovaniu", 2026-12-24
            'SK' => array(5, 'near'),
        ),
    );
}

/**
 * The rule of a currency, or null when its cash is paid to the unit. Pure.
 *
 * @param string $currency
 * @param string $country  the shop's, two letters; asked for the euro alone
 * @return array|null  step, way
 */
function pg_cash_rounding_rule($currency, $country = '')
{
    $rules = pg_cash_rounding_rules();
    $currency = pg_order_currency_code($currency);
    $rule = ($currency === 'EUR')
        ? ($rules['EUR'][strtoupper(trim((string) $country))] ?? null)
        : ($rules[$currency] ?? null);

    return ($rule === null) ? null : array('step' => $rule[0], 'way' => $rule[1]);
}

/**
 * An amount as cash pays it. One that would come to nothing stays as it is:
 * a payment of 0 is none. Pure. The till's script has the same for a payment
 * (cashOf()).
 *
 * @param int        $minor
 * @param array|null $rule    pg_cash_rounding_rule()
 * @param bool       $refund  money given back: 'down' goes up, a middle too
 * @return int
 */
function pg_cash_rounding_apply($minor, $rule, $refund = false)
{
    $minor = (int) $minor;

    if (($rule === null) || ($minor <= 0)) {
        return $minor;
    }

    $step = (int) $rule['step'];
    $over = $minor % $step;
    $goes_down = ($rule['way'] === 'down')
        ? !$refund
        : ((2 * $over < $step) || ((2 * $over === $step) && ($rule['way'] === 'near_down') && !$refund));
    $rounded = $minor - $over + (($goes_down || ($over === 0)) ? 0 : $step);

    return ($rounded > 0) ? $rounded : $minor;
}

/**
 * Whether the shop rounds: yes, until it is switched off ('off' in the
 * cash_rounding row of config_text).
 *
 * @return bool
 */
function pg_cash_rounding_on()
{
    return pg_config_text('cash_rounding') !== 'off';
}

/**
 * The rule this shop follows for a currency, null for none or switched off.
 *
 * @param string $currency
 * @return array|null
 */
function pg_cash_rounding_here($currency)
{
    $country = (pg_order_currency_code($currency) === 'EUR') ? pg_erp_store_country() : '';
    $rule = pg_cash_rounding_rule($currency, $country);

    return (($rule !== null) && pg_cash_rounding_on()) ? $rule : null;
}

/**
 * What is taken or given in cash for an amount, in this shop.
 *
 * @param int         $minor
 * @param string|null $currency  null for the shop's own, which every counter
 *                               sale is in
 * @param bool        $refund    money given back
 * @return int
 */
function pg_cash_rounding($minor, $currency = null, $refund = false)
{
    if ($currency === null) {
        $currency = defined('BASE_CURRENCY_CODE') ? BASE_CURRENCY_CODE : '';
    }

    return pg_cash_rounding_apply($minor, pg_cash_rounding_here($currency), $refund);
}

/**
 * The shop's currencies that have a rule: its own, and those the ERP takes
 * money in. Empty: the setting is not shown.
 *
 * @return string[]
 */
function pg_cash_rounding_currencies()
{
    $codes = array(defined('BASE_CURRENCY_CODE') ? BASE_CURRENCY_CODE : '');

    if (function_exists('erp_fx_enabled') && erp_fx_enabled()) {
        $codes = array_merge($codes, erp_fx_currencies());
    }

    return array_values(array_unique(array_filter($codes, function ($code) {
        return pg_cash_rounding_rule($code, pg_erp_store_country()) !== null;
    })));
}

/**
 * Save the switch; a change is logged.
 *
 * @param bool $on
 * @return void
 */
function pg_cash_rounding_save($on)
{
    if ((bool) $on === pg_cash_rounding_on()) {
        return;
    }

    if (pg_config_text_save('cash_rounding', $on ? '' : 'off')) {
        log_activity($on ? lang('cash payments are rounded to the smallest coin again') : lang('cash payments are no longer rounded to the smallest coin'), (string) ($_SESSION['sessionusername'] ?? ''));
    }
}

/**
 * What the rounding of each receipt or payment came to: the amount it stands
 * for less the cash that moved, so above 0 when less cash changed hands. One
 * taken back counts as none.
 *
 * @param int[] $cash_ids  erp_cash_transactions.id
 * @return array  cash id => ['amount' => int, 'amount_base' => int], those with a difference
 */
function pg_cash_rounding_of($cash_ids)
{
    $cash_ids = array_values(array_unique(array_filter(array_map('intval', (array) $cash_ids))));
    $found = array();

    if (empty($cash_ids)) {
        return $found;
    }

    foreach ((array) db_items("SELECT t.doc_id,
            SUM(IF((t.direction = 'credit') = (c.direction = 'in'), t.amount, -t.amount)) AS amount,
            SUM(IF((t.direction = 'credit') = (c.direction = 'in'), t.amount_base, -t.amount_base)) AS amount_base
        FROM erp_account_transactions t
        INNER JOIN erp_cash_transactions c ON c.id = t.doc_id
        WHERE t.doc_type = 'cash_rounding' AND t.doc_id IN (" . implode(',', $cash_ids) . ")
        GROUP BY t.doc_id") as $row) {
        if ((int) $row['amount'] !== 0) {
            $found[(int) $row['doc_id']] = array('amount' => (int) $row['amount'], 'amount_base' => (int) $row['amount_base']);
        }
    }

    return $found;
}

/**
 * The cash an order's invoice was paid with and its rounding, for the printed
 * order. Null when nothing was rounded, and for an invoice of several orders:
 * the cash was one sum for all of them.
 *
 * @param int $order_id
 * @return array|null  cash (what was handed over), rounding (cash less what it stands for)
 */
function pg_cash_rounding_order($order_id)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/erp_settled.php');

    if (!defined('ERP_ENABLED') || !ERP_ENABLED || !pg_schema_has('orders', 'erp_invoice_id')) {
        return null;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/erp/invoice_orders.php');

    if (erp_order_shared_invoice($order_id) !== null) {
        return null;
    }

    $receipts = array_column((array) db_items("SELECT DISTINCT c.id, c.amount FROM orders o
        INNER JOIN " . pg_erp_settlements_sql("e.invoice_id IN (SELECT own.erp_invoice_id FROM orders own WHERE own.id = '" . (int) $order_id . "' AND own.erp_invoice_id > 0)") . " s ON s.invoice_id = o.erp_invoice_id
        INNER JOIN erp_account_transactions t ON t.id = s.account_txn_id AND t.doc_type = 'collection'
        INNER JOIN erp_cash_transactions c ON c.id = t.doc_id AND c.payment_method = 'cash'
        WHERE o.id = '" . (int) $order_id . "' AND o.erp_invoice_id > 0"), 'amount', 'id');
    $rounded = pg_cash_rounding_of(array_keys($receipts));

    return empty($rounded) ? null : array(
        'cash' => array_sum(array_map('intval', $receipts)),
        'rounding' => -array_sum(array_column($rounded, 'amount')),
    );
}

/**
 * The switch of the Sales card, drawn where the shop takes a currency that
 * has a rule. The hidden field tells a save that it was drawn.
 *
 * @return string HTML
 */
function pg_cash_rounding_setting()
{
    $rules = array();

    foreach (pg_cash_rounding_currencies() as $code) {
        $rule = pg_cash_rounding_rule($code, pg_erp_store_country());
        $rules[] = $code . ' ' . pg_format_number($rule['step'] / 100, 2);
    }

    return empty($rules) ? '' : '<input type="hidden" name="cash_rounding_shown" value="1" />'
        . pg_accounting_settings_switch('cash_rounding', pg_cash_rounding_on(), lang('Round cash payments to the smallest coin'),
            lang(array('string' => 'A total no coin pays is rounded when it is paid in cash ({var:1}); the order and its invoice keep their amount, and Profit and loss shows the difference as Cash rounding. Cards and transfers stay exact.', 'vars' => implode(', ', $rules))));
}
