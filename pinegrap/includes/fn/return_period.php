<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * How long a buyer may send goods back, and who pays for sending them.
 *
 * There are two periods, both counted from the day the goods were delivered.
 * The legal one comes from the shop's country (pg_return_legal_countries());
 * where no such law is listed it is the shop's own figure. The other is what
 * the shop gives of itself. A buyer may ask until the later of the two days,
 * and the page markup tells search engines the same number
 * (pg_return_period_told()). pg_return_period_days_of() answers until which
 * day goods may be returned; every screen, the API and the order's legal
 * documents read it, most of them through pg_return_window().
 *
 * An order keeps the shop's own period of the day it was completed
 * (orders.return_period_days, pg_return_period_keep()), so a period made
 * shorter later does not shorten the time of who bought before.
 *
 * The settings are config_text rows written by Site Settings, E-Commerce:
 *
 *   return_period_days     the shop's own period; -1 for none. The row is
 *                          what says the settings were saved: without it the
 *                          period is 14 days and the markup tells what the
 *                          old columns of config hold.
 *   return_legal_days      the legal period where no law is listed
 *   return_shipping_legal  shop or customer: who pays within the legal period
 *   return_shipping_after  the same for the days after it
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

/**
 * The legal period where no law is listed until the shop writes its own, and
 * the period of a shop that has not saved these settings yet.
 */
define('PG_RETURN_LEGAL_DAYS_FIRST', 14);

/**
 * The countries whose law lets a buyer send back goods bought at a distance
 * without a reason: ISO code => the days; 'shop' as a second value where the
 * seller must also pay for sending them back, whatever the shop chooses; and
 * 'carrier' as a third where that holds for the carrier the seller named.
 * Elsewhere on this list the shop chooses. A country that is not here is one
 * whose law was not checked; it is added in one line, with its source.
 * Pure.
 *
 * @return array code => array(int days[, 'shop'[, 'carrier']])
 */
function pg_return_legal_countries()
{
    return array(
        // European Union: Directive 2011/83/EU, art. 9(1) and (2), 14 days
        // from the day the goods are received; the cost, art. 14(1).
        // Read 2026-12-25 on legislation.gov.uk/eudr/2011/83.
        'AT' => array(14), 'BE' => array(14), 'BG' => array(14), 'CY' => array(14), 'CZ' => array(14), 'DE' => array(14),
        'DK' => array(14), 'EE' => array(14), 'ES' => array(14), 'FI' => array(14), 'FR' => array(14), 'GR' => array(14),
        'HR' => array(14), 'HU' => array(14), 'IE' => array(14), 'IT' => array(14), 'LT' => array(14), 'LU' => array(14),
        'LV' => array(14), 'MT' => array(14), 'NL' => array(14), 'PL' => array(14), 'PT' => array(14), 'RO' => array(14),
        'SE' => array(14), 'SI' => array(14), 'SK' => array(14),
        // European Economic Area: the same directive, by Decision 181/2012 of
        // the EEA Joint Committee. Read 2026-12-25 on efta.int, 32011L0083.
        'IS' => array(14), 'LI' => array(14), 'NO' => array(14),
        // United Kingdom: Consumer Contracts (Information, Cancellation and
        // Additional Charges) Regulations 2013 (SI 2013/3134), reg. 30; the
        // cost, reg. 35. Read 2026-12-25 on legislation.gov.uk.
        'GB' => array(14),
        // Türkiye: Mesafeli Sözleşmeler Yönetmeliği, art. 9; the cost, art.
        // 12(5) as amended on 24 May 2025 (Resmî Gazete 32909), in force
        // since 1 January 2026. The regulation was read 2026-12-25 on
        // lexpera.com.tr; the amendment only as the press gives it
        // (alomaliye.com), its text in the gazette was not read.
        'TR' => array(14, 'shop', 'carrier'),
        // Brazil: Código de Defesa do Consumidor (Lei 8.078/1990), art. 49,
        // read 2026-12-25 on planalto.gov.br; the cost, STJ REsp 1.340.604/RJ
        // of 15 August 2013, read 2026-12-25 as the court's own summary on
        // stj.jus.br, not the ruling itself.
        'BR' => array(7, 'shop'),
        // South Korea: Act on the Consumer Protection in Electronic Commerce,
        // art. 17(1); the cost, art. 18(9). Read 2026-12-25 on
        // elaw.klri.re.kr.
        'KR' => array(7),
        // China: Law on the Protection of Consumer Rights and Interests, art.
        // 25; days and cost also in art. 10 and 18 of the Measures for
        // seven-day returns without a reason, read 2026-12-25 on cac.gov.cn.
        'CN' => array(7),
    );
}

/**
 * The two periods, from the settings as stored. Pure.
 *
 * @param string $own     the return_period_days row, '' when never saved
 * @param string $legal   the return_legal_days row, '' when none
 * @param string $country the shop's country, ISO code or ''
 * @return array saved (bool), country, listed (bool: its law is listed),
 *               legal (days), own (days, -1 for none), days (the longer, what
 *               a buyer has), shipping ('shop' where the law says so, or ''),
 *               carrier (bool: that law speaks of the carrier the shop names)
 */
function pg_return_period_from($own, $legal, $country)
{
    $laws = pg_return_legal_countries();
    $law = isset($laws[$country]) ? $laws[$country] : null;
    $period = array(
        'saved'    => ((string) $own !== ''),
        'country'  => (string) $country,
        'listed'   => ($law !== null),
        'legal'    => ($law !== null) ? $law[0] : (((string) $legal !== '') ? max(0, (int) $legal) : PG_RETURN_LEGAL_DAYS_FIRST),
        'own'      => ((string) $own !== '') ? max(-1, (int) $own) : -1,
        'days'     => PG_RETURN_LEGAL_DAYS_FIRST,
        'shipping' => (($law !== null) && isset($law[1])) ? $law[1] : '',
        'carrier'  => ($law !== null) && isset($law[2]),
    );

    if ($period['saved']) {
        $period['days'] = max($period['legal'], $period['own']);
    }

    return $period;
}

/**
 * The country whose law the shop's returns are under: the organization's,
 * else the one typed for Google Merchant. A country the software does not
 * know is passed over for the next one.
 *
 * @return string ISO code, '' when neither is set
 */
function pg_return_shop_country()
{
    foreach (array('ORGANIZATION_COUNTRY', 'MERCHANT_COUNTRY') as $constant) {
        $country = pg_shop_country_code(defined($constant) ? constant($constant) : '');

        if ($country !== '') {
            return $country;
        }
    }

    return '';
}

/**
 * The shop's periods as they are now.
 *
 * @return array pg_return_period_from()'s
 */
function pg_return_period()
{
    return pg_return_period_from(pg_config_text('return_period_days'), pg_config_text('return_legal_days'), pg_return_shop_country());
}

/**
 * Until which day goods delivered on a day may be returned: the longer of the
 * period as it is now and the one the order was sold under. The legal day is
 * the law's alone. Pure once the periods are given.
 *
 * @param string     $delivered Y-m-d
 * @param array|null $period    pg_return_period()'s, null to read them
 * @param int|null   $kept      the order's days (pg_return_period_kept()),
 *                              null when it kept none
 * @return array days (0: this shop takes no goods back), legal (Y-m-d, the
 *               last day of the right the law gives, '' where there is none),
 *               last (Y-m-d, the last day a buyer may ask)
 */
function pg_return_period_days_of($delivered, $period = null, $kept = null)
{
    $period = is_array($period) ? $period : pg_return_period();
    $days = max($period['days'], (int) $kept);
    // Until the settings are saved every shop goes by the one old period.
    $legal = $period['saved'] ? $period['legal'] : $period['days'];

    return array(
        'days'  => $days,
        'legal' => ($legal > 0) ? pg_return_add_days($delivered, $legal) : '',
        'last'  => pg_return_add_days($delivered, $days),
    );
}

/**
 * Whether an order can keep the period it was sold under.
 *
 * @return bool false until the column is there
 */
function pg_return_period_keep_ready()
{
    return pg_schema_has('orders', 'return_period_days');
}

/**
 * What a shorter period does to the orders already placed, for the help line
 * of the setting.
 *
 * @return string
 */
function pg_return_period_shorter_text()
{
    return pg_return_period_keep_ready()
        ? lang('If you shorten it, orders placed under the longer period keep that one.')
        : lang('A shorter period also applies to orders already placed.');
}

/**
 * Writes the shop's own period on an order that was just completed. Every
 * place that completes an order calls it. A shop without a period of its own
 * leaves the column NULL: such an order follows the settings as they are.
 *
 * @param int $order_id
 */
function pg_return_period_keep($order_id)
{
    if (((int) $order_id <= 0) || !pg_return_period_keep_ready()) {
        return;
    }

    $own = pg_return_period()['own'];

    if ($own > 0) {
        db("UPDATE orders SET return_period_days = '" . (int) $own . "' WHERE id = '" . (int) $order_id . "'");
    }
}

/**
 * The days an order keeps of the shop's own period.
 *
 * @param int $order_id
 * @return int|null null when it kept none
 */
function pg_return_period_kept($order_id)
{
    if (((int) $order_id <= 0) || !pg_return_period_keep_ready()) {
        return null;
    }

    $days = (int) db_value("SELECT return_period_days FROM orders WHERE id = '" . (int) $order_id . "'");

    return ($days > 0) ? $days : null;
}

/**
 * The days the page markup tells: the period a buyer has, or nothing while
 * the shop leaves its own period empty. Before the settings are saved, the
 * old column. Pure once the periods are given.
 *
 * @param array|null $period pg_return_period()'s, null to read them
 * @return int days, 0 for no returns, -1 to tell nothing
 */
function pg_return_period_told($period = null)
{
    $period = is_array($period) ? $period : pg_return_period();

    if (!$period['saved']) {
        return defined('MERCHANT_RETURN_DAYS') ? (int) MERCHANT_RETURN_DAYS : -1;
    }

    return ($period['own'] < 0) ? -1 : $period['days'];
}

/**
 * Who pays for sending goods back, by the settings. The law's answer comes
 * before the shop's within the legal period.
 *
 * @param array $period pg_return_period()'s
 * @return array legal, after: 'shop' or 'customer'
 */
function pg_return_shipping_payers($period)
{
    $payers = array();

    foreach (array('legal', 'after') as $part) {
        $payers[$part] = (pg_config_text('return_shipping_' . $part) === 'customer') ? 'customer' : 'shop';
    }

    if ($period['shipping'] !== '') {
        $payers['legal'] = $period['shipping'];
    }

    return $payers;
}

/**
 * The returnFees of the page markup. The markup has one answer for the whole
 * period, so returns are told as free only when the buyer never pays; the
 * days after the legal period count only when there are some.
 *
 * @return string a schema.org ReturnFeesEnumeration address
 */
function pg_return_fees_told()
{
    $period = pg_return_period();

    if (!$period['saved']) {
        return (defined('MERCHANT_RETURN_FEES') && MERCHANT_RETURN_FEES == 1)
            ? 'https://schema.org/ReturnShippingFees'
            : 'https://schema.org/FreeReturn';
    }

    return pg_return_shipping_free($period, pg_return_shipping_payers($period))
        ? 'https://schema.org/FreeReturn'
        : 'https://schema.org/ReturnFeesCustomerResponsibility';
}

/**
 * Whether no buyer ever pays for sending goods back. Pure.
 *
 * @param array $period pg_return_period()'s
 * @param array $payers pg_return_shipping_payers()'s
 * @return bool
 */
function pg_return_shipping_free($period, $payers)
{
    return (($period['legal'] <= 0) || ($payers['legal'] === 'shop'))
        && (($period['days'] <= $period['legal']) || ($payers['after'] === 'shop'));
}

/**
 * Who pays for sending back the goods of one return, by the day it was asked
 * for. A reason that is the shop's fault is always the shop's cost
 * (pg_return_reason_is_fault()). Nothing is said before the settings are
 * saved, nor when the delivery's day is unknown and the two parts differ.
 * Pure.
 *
 * @param array      $period pg_return_period()'s
 * @param array      $payers pg_return_shipping_payers()'s
 * @param array|null $window pg_return_window() of the delivery
 * @param string     $asked  Y-m-d of the request
 * @param string     $reason a code of pg_return_reasons(), '' when not given
 * @return string shop, customer or ''
 */
function pg_return_shipping_payer($period, $payers, $window, $asked, $reason)
{
    if (!$period['saved']) {
        return '';
    }

    if (pg_return_reason_is_fault($reason)) {
        return 'shop';
    }

    if ($payers['legal'] === $payers['after']) {
        return $payers['legal'];
    }

    $part = pg_return_shipping_part($window, $asked);

    return ($part !== '') ? $payers[$part] : '';
}

/**
 * Which of the two parts a request falls in. Pure.
 *
 * @param array|null $window pg_return_window() of the delivery
 * @param string     $asked  Y-m-d of the request
 * @return string legal, after, or '' when a day is unknown
 */
function pg_return_shipping_part($window, $asked)
{
    if (!is_array($window) || !isset($window['legal_deadline']) || ((string) $asked === '')) {
        return '';
    }

    return (strcmp((string) $asked, (string) $window['legal_deadline']) <= 0) ? 'legal' : 'after';
}

/**
 * Who pays for sending the goods of a return back, as every screen, mail and
 * the API ask it: pg_return_shipping_payer() with the shop's settings. A
 * return code is one the shop pays the carrier for; the goods of a counter
 * sale are not sent.
 *
 * @param array      $return an order_returns row: ship_to_id, requested_at,
 *                           reason, carrier, carrier_code
 * @param array|null $window pg_return_window() of its delivery
 * @return array payer (shop, customer or ''), carrier (the name of the one
 *               it must go with to be free, '' when any will do)
 */
function pg_return_shipping_of($return, $window)
{
    $period = pg_return_period();

    if (!$period['saved'] || ((int) $return['ship_to_id'] <= 0)) {
        return array('payer' => '', 'carrier' => '');
    }

    $asked = ((int) $return['requested_at'] > 0) ? date('Y-m-d', (int) $return['requested_at']) : '';
    $reason = (string) $return['reason'];
    $payer = (trim((string) $return['carrier_code']) !== '')
        ? 'shop'
        : pg_return_shipping_payer($period, pg_return_shipping_payers($period), $window, $asked, $reason);
    $named = $period['carrier'] && ($payer === 'shop') && !pg_return_reason_is_fault($reason)
        && (pg_return_shipping_part($window, $asked) !== 'after');

    return array('payer' => $payer, 'carrier' => $named ? pg_return_carrier_label((string) $return['carrier']) : '');
}

/**
 * The sentence the customer reads on who pays, in the language held at the
 * moment.
 *
 * @param string $payer   shop, customer or ''
 * @param string $carrier pg_return_shipping_of()'s
 * @return string plain text, '' for none
 */
function pg_return_shipping_text($payer, $carrier = '')
{
    if ($payer === 'shop') {
        return ($carrier !== '')
            ? lang(array('string' => 'You pay nothing for sending the goods back when you send them with {var:1}.', 'vars' => array($carrier)))
            : lang('You pay nothing for sending the goods back.');
    }

    return ($payer === 'customer') ? lang('You pay the cost of sending the goods back.') : '';
}

/**
 * The same before a return exists: no reason is given and no carrier named,
 * so the sentence says what those would change.
 *
 * @param string $payer   shop, customer or ''
 * @param bool   $carrier whether it is free only with the carrier the shop
 *                        will name
 * @return string plain text, '' for none
 */
function pg_return_shipping_open_text($payer, $carrier)
{
    if (($payer === 'shop') && $carrier) {
        return lang('You pay nothing for sending the goods back when you use the carrier we name in the approval.');
    }

    return pg_return_shipping_text($payer) . (($payer === 'customer') ? ' ' . pg_return_shipping_fault_text() : '');
}

/**
 * What holds beside a buyer who pays.
 *
 * @return string plain text
 */
function pg_return_shipping_fault_text()
{
    return lang('If they came damaged or faulty, or are not what you ordered, we pay.');
}

/**
 * What the return form says of a delivery whose goods would be asked back
 * today.
 *
 * @param array|null $window pg_return_window() of the delivery
 * @param string     $today  Y-m-d
 * @return string plain text, '' for none
 */
function pg_return_shipping_form_text($window, $today)
{
    $period = pg_return_period();

    return pg_return_shipping_open_text(
        pg_return_shipping_payer($period, pg_return_shipping_payers($period), $window, $today, ''),
        $period['carrier'] && (pg_return_shipping_part($window, $today) !== 'after'));
}

/**
 * Who pays, told for the whole period and no one return: what a buyer is told
 * before the order and keeps after it. For the shop's own terms, the order's
 * receipt mail and the page a withdrawal is made on. A buyer who was not told
 * before ordering does not owe the cost (Directive 2011/83/EU, art. 6(6)).
 *
 * @param array|null $period pg_return_period()'s, null to read them
 * @param array|null $payers pg_return_shipping_payers()'s, null to read them
 * @return string plain text, '' before the settings are saved and for a shop
 *                that takes nothing back
 */
function pg_return_shipping_terms($period = null, $payers = null)
{
    $period = is_array($period) ? $period : pg_return_period();

    if (!$period['saved'] || ($period['days'] <= 0)) {
        return '';
    }

    $payers = is_array($payers) ? $payers : pg_return_shipping_payers($period);
    $legal = ($period['legal'] > 0) ? $payers['legal'] : $payers['after'];
    $after = ($period['days'] > $period['legal']) ? $payers['after'] : $legal;

    if ($legal === $after) {
        return pg_return_shipping_open_text($legal, $period['carrier']);
    }

    $vars = array($period['legal']);
    $text = ($legal === 'shop')
        ? lang(array('string' => 'If you ask within {var:1} days of delivery, you pay nothing for sending the goods back; after that you pay the cost.', 'vars' => $vars))
        : lang(array('string' => 'If you ask within {var:1} days of delivery, you pay the cost of sending the goods back; after that you pay nothing.', 'vars' => $vars));

    return $text
        . ($period['carrier'] ? ' ' . lang('It is free with the carrier we name in the approval.') : '')
        . ' ' . pg_return_shipping_fault_text();
}

/**
 * The return sentence of the checkout's default order terms, in the language
 * held at the moment. It names the days a buyer has, the longer of the two
 * periods. "The right to withdraw" is said only of the days a listed law
 * gives; any other number is what the shop allows of itself. A shop that
 * takes nothing back names no number.
 *
 * @param array|null $period pg_return_period()'s, null to read them
 * @return string plain text
 */
function pg_return_terms_text($period = null)
{
    $period = is_array($period) ? $period : pg_return_period();
    $days = $period['days'];

    if ($days <= 0) {
        return lang('Digital products cannot be returned once downloaded. For physical products the rights the law gives you apply.');
    }

    $suffix = array(($days === 1) ? '' : 's');

    return ($period['listed'] && ($days === $period['legal']))
        ? lang(array('string' => 'Digital products cannot be returned once downloaded. For physical products you have the right to withdraw within {var:1} day{suffix:1} of delivery.', 'vars' => array($days), 'suffix' => $suffix))
        : lang(array('string' => 'Digital products cannot be returned once downloaded. You can return physical products within {var:1} day{suffix:1} of delivery.', 'vars' => array($days), 'suffix' => $suffix));
}

/**
 * The settings' fields as the screen shows them: what is stored, or before
 * the first save what the old columns hold.
 *
 * @return array days, legal, shipping_legal, shipping_after, each a string
 */
function pg_return_period_form_values()
{
    $period = pg_return_period();

    if ($period['saved']) {
        $payers = pg_return_shipping_payers($period);

        return array(
            'days'           => ($period['own'] >= 0) ? (string) $period['own'] : '',
            'legal'          => (string) $period['legal'],
            'shipping_legal' => $payers['legal'],
            'shipping_after' => $payers['after'],
        );
    }

    $old = pg_return_period_told($period);
    $payer = (defined('MERCHANT_RETURN_FEES') && MERCHANT_RETURN_FEES == 1) ? 'customer' : 'shop';

    return array(
        'days'           => ($old >= 0) ? (string) $old : '',
        'legal'          => (string) $period['legal'],
        'shipping_legal' => ($period['shipping'] !== '') ? $period['shipping'] : $payer,
        'shipping_after' => $payer,
    );
}

/**
 * The settings' fields, drawn in the returns group of E-Commerce.
 *
 * @return string HTML, cells of the card's row
 */
function pg_return_period_settings_html()
{
    $period = pg_return_period();
    $values = pg_return_period_form_values();
    $name = ($period['country'] !== '') ? pg_geo_country_name($period['country']) : '';
    $locked = $period['listed'] ? ' readonly="readonly"' : ' name="return_legal_days"';

    if ($period['listed']) {
        $legal_help = lang(array('string' => 'By the law of {var:1}, the country of your organization. It cannot be set lower.', 'vars' => array($name)));
    } elseif ($name !== '') {
        $legal_help = lang(array('string' => 'No legal period is listed for {var:1}: write what your law gives buyers, or 0 for none.', 'vars' => array($name)));
    } else {
        $legal_help = lang('Your organization has no country yet, so write what your law gives buyers, or 0 for none.');
    }

    $select = function ($part, $label, $help, $fixed) use ($values) {
        $id = 'return_shipping_' . $part;
        $options = array('shop' => lang('The shop pays'), 'customer' => lang('The customer pays'));
        $field = '<input type="text" class="form-control" id="' . $id . '" readonly="readonly" value="' . h($options[$values['shipping_' . $part]]) . '" aria-describedby="' . $id . '_help"/>';

        if (!$fixed) {
            $field = '<select class="form-control" id="' . $id . '" name="' . $id . '" aria-describedby="' . $id . '_help">';

            foreach ($options as $value => $text) {
                $field .= '<option value="' . $value . '"' . (($values['shipping_' . $part] === $value) ? ' selected="selected"' : '') . '>' . h($text) . '</option>';
            }

            $field .= '</select>';
        }

        return '
                    <div class="pg-f-md">
                        <label for="' . $id . '" class="form-label">' . h($label) . '</label>
                        ' . $field . '
                        <div class="form-text" id="' . $id . '_help">' . h($help) . '</div>
                    </div>';
    };

    return '
                    <input type="hidden" name="return_period_card" value="1"/>' . ($period['saved'] ? '' : '
                    <div class="col-12">
                        <div class="alert theme-warning mb-0 py-3 small">' . h(lang(array('string' => 'The return period below does not count yet: buyers have {var:1} days. Saving this screen puts it to use.', 'vars' => array($period['days'])))) . '</div>
                    </div>') . '
                    <div class="pg-f-xs">
                        <label for="return_legal_days" class="form-label">' . h(lang('Legal return period (days)')) . '</label>
                        <input type="text" inputmode="numeric" maxlength="4" class="form-control" id="return_legal_days"' . $locked . ' value="' . h($values['legal']) . '" aria-describedby="return_legal_days_help"/>
                        <div class="form-text" id="return_legal_days_help">' . h($legal_help) . '</div>
                    </div>
                    <div class="pg-f-xs">
                        <label for="return_period_days" class="form-label">' . h(lang('Your own return period (days)')) . '</label>
                        <input type="text" inputmode="numeric" maxlength="4" class="form-control" id="return_period_days" name="return_period_days" value="' . h($values['days']) . '" aria-describedby="return_period_days_help"/>
                        <div class="form-text" id="return_period_days_help">' . h(lang('Buyers can ask until the later of the two days, counted from delivery, and search engines are told the same number. Empty: the legal period alone, and search engines are told nothing.') . ' ' . pg_return_period_shorter_text()) . '</div>
                    </div>'
        . $select('legal', lang('Return shipping within the legal period'), ($period['shipping'] !== '')
            ? ($period['carrier']
                ? lang(array('string' => 'By the law of {var:1}, when the buyer uses the carrier you name in the approval.', 'vars' => array($name)))
                : lang(array('string' => 'By the law of {var:1}.', 'vars' => array($name))))
            : lang('Buyers read it in the receipt mail, the return form and the approval. If they pay, write it in your terms too: under EU and UK law a buyer not told before ordering owes nothing.'), $period['shipping'] !== '')
        . $select('after', lang('Return shipping after the legal period'), lang('For the days your own period adds. When the goods came damaged, faulty or wrong, the shop always pays.'), false);
}

/**
 * The posted settings checked and made ready to store. Pure.
 *
 * @param array $posted return_period_days, return_legal_days,
 *                      return_shipping_legal, return_shipping_after; a field
 *                      that was drawn read-only is missing
 * @return array errors (field => plain text), rows (config_text name => value)
 */
function pg_return_period_check($posted)
{
    $errors = array();
    $rows = array();
    $days = trim((string) ($posted['return_period_days'] ?? ''));

    if (($days !== '') && !preg_match('/^\d{1,4}$/D', $days)) {
        $errors['return_period_days'] = lang('Your own return period must be a whole number of days, or empty.');
    }

    $rows['return_period_days'] = ($days === '') ? '-1' : (string) (int) $days;

    if (array_key_exists('return_legal_days', $posted)) {
        $legal = trim((string) $posted['return_legal_days']);

        if (!preg_match('/^\d{1,4}$/D', $legal)) {
            $errors['return_legal_days'] = lang('The legal return period must be a whole number of days, 0 for none.');
        }

        $rows['return_legal_days'] = (string) (int) $legal;
    }

    foreach (array('return_shipping_legal', 'return_shipping_after') as $name) {
        if (array_key_exists($name, $posted)) {
            $rows[$name] = ($posted[$name] === 'customer') ? 'customer' : 'shop';
        }
    }

    return array('errors' => $errors, 'rows' => $rows);
}

/**
 * Store the settings. The old columns of config are written with them, so
 * whatever still reads those finds the same answer.
 *
 * @param array $rows pg_return_period_check()'s
 */
function pg_return_period_save($rows)
{
    foreach ($rows as $name => $value) {
        pg_config_text_save($name, $value);
    }

    if (pg_schema_has('config', 'merchant_return_days')) {
        $payer = array_intersect(array($rows['return_shipping_legal'] ?? 'shop', $rows['return_shipping_after'] ?? 'shop'), array('customer'));
        db("UPDATE config SET merchant_return_days = '" . (int) $rows['return_period_days'] . "', merchant_return_fees = '" . ($payer ? 1 : 0) . "'");
    }
}

/**
 * Whether the shop tells search engines a period its returns do not go by yet:
 * what System Status speaks of until the settings are saved.
 *
 * @return bool
 */
function pg_return_period_unsaved()
{
    $period = pg_return_period();

    return !$period['saved'] && (pg_return_period_told($period) >= 0) && pg_schema_has('config_text');
}
