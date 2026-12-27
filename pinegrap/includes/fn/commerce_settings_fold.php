<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Site Settings > Ecommerce as folded rows (includes/settings/fold.php): the
 * rows' order, names and icons, and each part's one line of state with its
 * pill. While the store is off every pill reads Off and no row asks for
 * attention; the line still says the part's own state. The
 * pg_commerce_fold_<part>() lines are pure but for lang();
 * includes/settings/commerce.php reads the facts they take.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

// The largest number the low-stock box takes.
if (!defined('PG_LOW_STOCK_THRESHOLD_MAX')) {
    define('PG_LOW_STOCK_THRESHOLD_MAX', 1000000);
}

/**
 * The rows' keys in reading order: a shop's set-up first, its programmes
 * after. A key is its card's id without pgset-.
 *
 * @return string[]
 */
function pg_commerce_fold_order()
{
    return array('store', 'payments', 'shipping', 'address-autocomplete', 'stock-locations', 'giftcards', 'rewards', 'reference-price', 'proofs', 'withdrawal', 'affiliate', 'referral', 'feeds');
}

/**
 * A row's name, icon and tone.
 *
 * @param string $key one of pg_commerce_fold_order()
 * @return array name, icon, tone
 */
function pg_commerce_fold_face($key)
{
    switch ($key) {
        case 'store':
            return array('name' => lang('Store'), 'icon' => 'bi-shop', 'tone' => 'pg-tone-shop');
        case 'payments':
            return array('name' => lang('Payment methods'), 'icon' => 'bi-credit-card', 'tone' => 'pg-tone-blue');
        case 'shipping':
            return array('name' => lang('Shipping'), 'icon' => 'bi-truck', 'tone' => 'pg-tone-amber');
        case 'address-autocomplete':
            return array('name' => lang('Address autocomplete'), 'icon' => 'bi-geo-alt', 'tone' => 'pg-tone-teal');
        case 'stock-locations':
            return array('name' => lang('Stock locations'), 'icon' => 'bi-boxes', 'tone' => 'pg-tone-amber');
        case 'giftcards':
            return array('name' => lang('Gift cards'), 'icon' => 'bi-gift', 'tone' => 'pg-tone-violet');
        case 'rewards':
            return array('name' => lang('Rewards'), 'icon' => 'bi-award', 'tone' => 'pg-tone-violet');
        case 'reference-price':
            return array('name' => lang('Reference price'), 'icon' => 'bi-tag', 'tone' => 'pg-tone-blue');
        case 'proofs':
            return array('name' => lang('Proofs'), 'icon' => 'bi-check2-square', 'tone' => 'pg-tone-amber');
        case 'withdrawal':
            return array('name' => lang('Withdrawal online'), 'icon' => 'bi-arrow-return-left', 'tone' => 'pg-tone-shop');
        case 'affiliate':
            return array('name' => lang('Affiliate programme'), 'icon' => 'bi-people', 'tone' => 'pg-tone-shop');
        case 'referral':
            return array('name' => lang('Referral programme'), 'icon' => 'bi-person-plus', 'tone' => 'pg-tone-shop');
        default:
            return array('name' => lang('Product feeds'), 'icon' => 'bi-rss', 'tone' => 'pg-tone-teal');
    }
}

/**
 * The On or Off pill of a part: Off whenever the store is off.
 *
 * @param bool $store_on Enable Commerce
 * @param bool $on       the part's own switch
 * @return array words, tone class
 */
function pg_commerce_fold_pill($store_on, $on)
{
    return ($store_on && $on) ? array(lang('On'), 'pg-tone-teal') : array(lang('Off'), 'pg-tone-gray');
}

/**
 * A row's line, pill and attention; attention only while the store is on.
 *
 * @param bool       $store_on
 * @param string     $line
 * @param array|null $pill      the pill while the store is on
 * @param bool       $attention
 * @return array line, pill, attention
 */
function pg_commerce_fold_state($store_on, $line, $pill, $attention = false)
{
    return array(
        'line'      => (string) $line,
        'pill'      => $store_on ? $pill : pg_commerce_fold_pill(false, false),
        'attention' => $store_on && $attention,
    );
}

/**
 * Store's line: the next order number and whether tax-exempt orders are
 * allowed; or, with Tax on and no tax zone to take a rate from, that no tax
 * is charged (pg_order_line_tax_rate() charges none without a zone's rate, a
 * product's own rate included).
 *
 * @param bool $store_on
 * @param int  $next_order_number
 * @param bool $tax_exempt Tax and Allow tax-exempt are both on
 * @param bool $tax_set    Tax is off, or something gives an address its rate
 * @return array line, pill, attention
 */
function pg_commerce_fold_store($store_on, $next_order_number, $tax_exempt, $tax_set = true)
{
    if ($store_on && !$tax_set) {
        return pg_commerce_fold_state($store_on, lang('Tax is on, but no tax zone covers a country: no tax is charged'), array(lang('No tax zone'), 'pg-tone-amber'), true);
    }

    $line = lang(array('string' => 'Next order number {var:1}', 'vars' => array((int) $next_order_number)));

    if ($tax_exempt) {
        $line .= ' · ' . lang('tax-exempt orders allowed');
    }

    return pg_commerce_fold_state($store_on, $line, pg_commerce_fold_pill(true, true));
}

/**
 * Payment methods' line: the methods that are on by name, or what is
 * missing.
 *
 * @param bool     $store_on
 * @param string[] $methods     the names of the methods switched on
 * @param string   $unconnected the first method on whose keys are not all on
 *                              Connections (pg_commerce_fold_unconnected()), '' for none
 * @return array line, pill, attention
 */
function pg_commerce_fold_payments($store_on, $methods, $unconnected)
{
    $unconnected = trim((string) $unconnected);
    $methods = array_values(array_filter(array_map('trim', (array) $methods), 'strlen'));

    if ($unconnected !== '') {
        return pg_commerce_fold_state($store_on, lang(array('string' => 'Connect {var:1} in Connections', 'vars' => array($unconnected))), array(lang('Not connected'), 'pg-tone-amber'), true);
    }

    if (!$methods) {
        return pg_commerce_fold_state($store_on, lang('No payment method is on'), array(lang('None'), 'pg-tone-amber'), true);
    }

    return pg_commerce_fold_state($store_on, implode(', ', $methods), pg_commerce_fold_pill(true, true));
}

/**
 * The first payment method (or carrier, label service) switched on whose
 * keys are not all on its page of Connections, for
 * pg_commerce_fold_payments() and pg_commerce_fold_shipping(). Pure.
 *
 * @param array $methods list of array(name, connected), in the checkout's
 *                       order
 * @return string its name, '' when every method is connected
 */
function pg_commerce_fold_unconnected($methods)
{
    foreach ((array) $methods as $method) {
        if (is_array($method) && empty($method[1])) {
            return (string) $method[0];
        }
    }

    return '';
}

/**
 * The query that finds one tax zone that covers a country; with none no
 * address is taxed by a zone.
 *
 * @return string
 */
function pg_tax_zone_covers_sql()
{
    return "SELECT 1 FROM tax_zones INNER JOIN tax_zones_countries_xref ON tax_zones_countries_xref.tax_zone_id = tax_zones.id LIMIT 1";
}

/**
 * The condition of a shipping method that serves its zones: switched on, not
 * past its end time and not Protected, as the checkout asks for a shopper. A
 * start time ahead, business addresses only or some weekdays still serve: the
 * checkout opens those by itself, and the shop has set the zone up.
 *
 * @param string $now       SQL of the present time
 * @param bool   $protected the Protected methods instead, which the checkout
 *                          offers to staff alone
 *                          (get_protected_shipping_method_filter())
 * @return string SQL condition on shipping_methods
 */
function pg_shipping_method_serves_where($now = 'NOW()', $protected = false)
{
    return "shipping_methods.status = 'enabled' AND shipping_methods.end_time >= " . $now
        . ' AND shipping_methods.protected ' . ($protected ? '<>' : '=') . " '0'";
}

/**
 * The query that finds one shipping method that serves
 * (pg_shipping_method_serves_where()) a zone with a country; with none the
 * checkout refuses every shopper's order that ships.
 *
 * @param string $now       SQL of the present time
 * @param bool   $protected pg_shipping_method_serves_where()
 * @return string
 */
function pg_shipping_method_reaches_sql($now = 'NOW()', $protected = false)
{
    return "SELECT 1 FROM shipping_methods
        INNER JOIN shipping_methods_zones_xref ON shipping_methods_zones_xref.shipping_method_id = shipping_methods.id
        INNER JOIN zones_countries_xref ON zones_countries_xref.zone_id = shipping_methods_zones_xref.zone_id
        WHERE " . pg_shipping_method_serves_where($now, $protected) . ' LIMIT 1';
}

/**
 * Whether a Protected method is why no method reaches a country: one would,
 * were it not Protected. Asked once pg_shipping_method_reaches_sql() finds
 * none.
 *
 * @return bool
 */
function pg_shipping_method_protected_reaches()
{
    return (bool) db_value(pg_shipping_method_reaches_sql('NOW()', true));
}

/**
 * Why a shop with a Protected method reads that it has none.
 *
 * @return string not escaped
 */
function pg_shipping_method_protected_text()
{
    return lang('A Protected method counts as none: only staff can choose it.');
}

/**
 * Shipping's line: one or several recipients an order, then the carriers
 * connected by name.
 *
 * @param bool     $store_on
 * @param bool     $shipping_on the Shipping switch
 * @param bool     $multi       multi-recipient
 * @param string[] $carriers    the names of the carriers connected
 * @param string   $unconnected the first carrier or label service switched on
 *                              whose keys are not on Connections
 *                              (pg_commerce_fold_unconnected()), '' for none
 * @param bool     $method_set  a shipping method on reaches a country
 *                              (pg_shipping_method_reaches_sql())
 * @param bool     $method_protected with none, a Protected method is why
 *                              (pg_shipping_method_protected_reaches())
 * @return array line, pill, attention
 */
function pg_commerce_fold_shipping($store_on, $shipping_on, $multi, $carriers, $unconnected = '', $method_set = true, $method_protected = false)
{
    if (!$shipping_on) {
        return pg_commerce_fold_state($store_on, lang('Off'), pg_commerce_fold_pill(true, false));
    }

    $unconnected = trim((string) $unconnected);

    if ($unconnected !== '') {
        return pg_commerce_fold_state($store_on, lang(array('string' => 'Connect {var:1} in Connections', 'vars' => array($unconnected))), array(lang('Not connected'), 'pg-tone-amber'), true);
    }

    if ($store_on && !$method_set) {
        return pg_commerce_fold_state($store_on, lang('No shipping method reaches a country yet') . ($method_protected ? '. ' . pg_shipping_method_protected_text() : ''), array(lang('None'), 'pg-tone-amber'), true);
    }

    $line = $multi ? lang('Several recipients an order') : lang('One recipient an order');
    $carriers = array_values(array_filter(array_map('trim', (array) $carriers), 'strlen'));

    if ($carriers) {
        $line .= ' · ' . implode(', ', $carriers);
    }

    return pg_commerce_fold_state($store_on, $line, pg_commerce_fold_pill(true, true));
}

/**
 * Address autocomplete's line: the provider that suggests, or Off.
 *
 * @param bool   $store_on
 * @param string $provider    the provider's name, '' while autocomplete is off
 * @param string $unconnected the provider switched on whose key is not on
 *                            Connections, '' for none: it gives no suggestions
 * @return array line, pill, attention
 */
function pg_commerce_fold_address($store_on, $provider, $unconnected = '')
{
    $provider = trim((string) $provider);
    $unconnected = trim((string) $unconnected);

    if (($provider === '') && ($unconnected !== '')) {
        return pg_commerce_fold_state($store_on, lang(array('string' => 'Connect {var:1} in Connections', 'vars' => array($unconnected))), array(lang('Not connected'), 'pg-tone-amber'), true);
    }

    return pg_commerce_fold_state($store_on, ($provider !== '') ? $provider : lang('Off'), pg_commerce_fold_pill(true, $provider !== ''));
}

/**
 * Stock locations' line: how many locations, how many of them off or closed
 * to sale.
 *
 * @param bool $store_on
 * @param bool $ready the locations' tables are there
 * @param int  $total
 * @param int  $off    the locations turned off
 * @param int  $closed the locations closed to sale
 * @return array line, pill, attention
 */
function pg_commerce_fold_stock($store_on, $ready, $total, $off, $closed = 0)
{
    $total = (int) $total;
    $off = (int) $off;
    $closed = (int) $closed;

    if (!$ready || ($total <= 0)) {
        return pg_commerce_fold_state($store_on, lang('Not in use'), null);
    }

    if ($off > 0) {
        $line = lang(array('string' => '{var:1} locations, {var:2} off', 'vars' => array($total, $off)));
    } elseif ($total === 1) {
        $line = lang('1 location');
    } else {
        $line = lang(array('string' => '{var:1} locations', 'vars' => array($total)));
    }

    if ($closed > 0) {
        $line .= ', ' . lang(array('string' => '{var:1} closed to sale', 'vars' => array($closed)));
    }

    return pg_commerce_fold_state($store_on, $line, null);
}

/**
 * Gift cards' line: accepted and for how long, or Off.
 *
 * @param bool       $store_on
 * @param bool       $on   Accept gift cards
 * @param int|string $days the validity, blank or 0 for no expiry
 * @return array line, pill, attention
 */
function pg_commerce_fold_giftcards($store_on, $on, $days)
{
    if (!$on) {
        return pg_commerce_fold_state($store_on, lang('Off'), pg_commerce_fold_pill(true, false));
    }

    $days = (int) $days;
    $line = ($days > 0) ? lang(array('string' => 'Accepted, valid {var:1} days', 'vars' => array($days))) : lang('Accepted, never expire');

    return pg_commerce_fold_state($store_on, $line, pg_commerce_fold_pill(true, true));
}

/**
 * Rewards' line: the goal in points, or Off.
 *
 * @param bool       $store_on
 * @param bool       $on   the reward programme's switch
 * @param int|string $goal points to the goal
 * @return array line, pill, attention
 */
function pg_commerce_fold_rewards($store_on, $on, $goal)
{
    if (!$on) {
        return pg_commerce_fold_state($store_on, lang('Off'), pg_commerce_fold_pill(true, false));
    }

    return pg_commerce_fold_state($store_on, lang(array('string' => 'On: {var:1} points to the goal', 'vars' => array((int) $goal))), pg_commerce_fold_pill(true, true));
}

/**
 * Reference price's line: the rule chosen, in its own words.
 *
 * @param bool   $store_on
 * @param string $rule pg_price_reference_rule() value
 * @return array line, pill, attention
 */
function pg_commerce_fold_reference($store_on, $rule)
{
    switch ((string) $rule) {
        case 'lowest_10d':
            $line = lang('Lowest price of the last 10 days');
            break;
        case 'manual':
            $line = lang('Compare-at price');
            break;
        default:
            $line = lang('Lowest price of the last 30 days');
            break;
    }

    return pg_commerce_fold_state($store_on, $line, null);
}

/**
 * Affiliate programme's line: On with its default rate, or Off.
 *
 * @param bool   $store_on
 * @param bool   $on
 * @param string $rate    the default commission rate in percent, as its
 *                        decimal(5,2) column holds it ("12.50")
 * @param string $decimal the panel's decimal mark (pg_number_separators())
 * @return array line, pill, attention
 */
function pg_commerce_fold_affiliate($store_on, $on, $rate, $decimal = '.')
{
    if (!$on) {
        return pg_commerce_fold_state($store_on, lang('Off'), pg_commerce_fold_pill(true, false));
    }

    $rate = trim((string) $rate);
    $line = lang('On');

    if (is_numeric($rate) && ((float) $rate > 0)) {
        // "30.00" is said "30", "12.50" "12,5" where the panel writes a comma.
        $shown = rtrim(rtrim(number_format((float) $rate, 2, '.', ''), '0'), '.');
        $line = lang(array('string' => 'On, {var:1}% commission', 'vars' => array(str_replace('.', (string) $decimal, $shown))));
    }

    return pg_commerce_fold_state($store_on, $line, pg_commerce_fold_pill(true, true));
}

/**
 * Referral programme's line: On with the customer's reward, or Off.
 *
 * @param bool   $store_on
 * @param bool   $on
 * @param string $reward   the store credit for each friend as its box shows
 *                         it (pg_referral_settings_for_input())
 * @param string $currency the base currency's code
 * @return array line, pill, attention
 */
function pg_commerce_fold_referral($store_on, $on, $reward, $currency)
{
    if (!$on) {
        return pg_commerce_fold_state($store_on, lang('Off'), pg_commerce_fold_pill(true, false));
    }

    // The box's text, with the panel's separators ("1.250,00", "1 250,00"),
    // '' for none: any digit but zero makes it an amount above zero.
    $reward = trim((string) $reward);
    $line = preg_match('/[1-9]/', $reward)
        ? lang(array('string' => 'On, {var:1} {var:2} for each friend', 'vars' => array($reward, (string) $currency)))
        : lang('On');

    return pg_commerce_fold_state($store_on, $line, pg_commerce_fold_pill(true, true));
}

/**
 * Product feeds' line: the last build and its products, or why there is
 * none.
 *
 * @param bool $store_on
 * @param bool $ready    the feeds' column is there
 * @param int  $on       the feeds switched on
 * @param int  $built_at the last build of a feed switched on, 0 for none
 * @param int  $count    the products of that build
 * @param int    $now
 * @param string $time_code the site's clock as a date() code (pg_time_format_code())
 * @param string $date_code the site's day and month (get_date_format_code())
 * @param string $failed    the first feed switched on whose last build
 *                          failed, by name, '' for none
 * @return array line, pill, attention
 */
function pg_commerce_fold_feeds($store_on, $ready, $on, $built_at, $count, $now, $time_code = 'H:i', $date_code = 'j/n', $failed = '')
{
    $built_at = (int) $built_at;
    $failed = trim((string) $failed);

    if (!$store_on) {
        return pg_commerce_fold_state(false, lang('The store is off: no feed is built'), null);
    }

    // The file built before is still served, but the card says the build
    // failed: the row says so too, not the old file's time.
    if ($ready && ($failed !== '')) {
        return pg_commerce_fold_state(true, lang(array('string' => '{var:1}: the last build failed', 'vars' => array($failed))), array(lang('Failed'), 'pg-tone-amber'), true);
    }

    if ($ready && ((int) $on === 0)) {
        return pg_commerce_fold_state(true, lang('No feed is switched on'), pg_commerce_fold_pill(true, false));
    }

    if (!$ready || ($built_at <= 0)) {
        return pg_commerce_fold_state(true, lang('Not built yet'), pg_commerce_fold_pill(true, true));
    }

    $line = (date('Y-m-d', $built_at) === date('Y-m-d', (int) $now))
        ? lang(array('string' => 'Built today {var:1} · {var:2} products', 'vars' => array(date($time_code, $built_at), (int) $count)))
        : lang(array('string' => 'Built {var:1} · {var:2} products', 'vars' => array(date($date_code . ' ' . $time_code, $built_at), (int) $count)));

    return pg_commerce_fold_state(true, $line, pg_commerce_fold_pill(true, true));
}

/* ---------------------------------------------------------------------------
   Inside the rows: the pane's switch, choice, ticks and group heads
   --------------------------------------------------------------------------- */

/**
 * A pg-switch with its label and at most one line of help, as every switch
 * inside an Ecommerce row is drawn. Pure.
 *
 * @param string $name       the field's name and id
 * @param bool   $on         it is on
 * @param string $label      plain text
 * @param string $help       plain text, '' for none
 * @param string $attributes more attributes of the input, already escaped
 * @param string $after      HTML kept in the switch's cell after its help, '' for none
 * @return string HTML
 */
function pg_commerce_settings_switch($name, $on, $label, $help = '', $attributes = '', $after = '')
{
    return '
                    <div class="col-12" id="' . h($name) . '_cell">
                        <div class="d-flex align-items-center gap-5">
                            <input type="checkbox" class="pg-switch" value="1"' . ($on ? ' checked="checked"' : '') . ' id="' . h($name) . '" name="' . h($name) . '" data-pg-feedback-in="' . h($name) . '_cell"' . (($help !== '') ? ' aria-describedby="' . h($name) . '_help"' : '') . $attributes . '/>
                            <label class="pg-text-2" for="' . h($name) . '">' . h($label) . '</label>
                        </div>' . (($help !== '') ? '
                        <p class="pg-field-help pg-text-meta fg-secondary mb-0" id="' . h($name) . '_help">' . h($help) . '</p>' : '') . $after . '
                    </div>';
}

/**
 * A group headed by its switch: a payment method's switch drawn as the
 * group's label, its fields following it whatever its state. Pure.
 *
 * @param string $name       the field's name and id
 * @param bool   $on         it is on
 * @param string $label      plain text
 * @param string $attributes more attributes of the input, already escaped
 * @return string HTML
 */
function pg_commerce_settings_group_switch($name, $on, $label, $attributes = '')
{
    return '
                    <div class="col-12" id="' . h($name) . '_cell">
                        <div class="d-flex align-items-center gap-5">
                            <input type="checkbox" class="pg-switch" value="1"' . ($on ? ' checked="checked"' : '') . ' id="' . h($name) . '" name="' . h($name) . '" data-pg-feedback-in="' . h($name) . '_cell"' . $attributes . '/>
                            <label class="pg-group-label mb-0" for="' . h($name) . '">' . h($label) . '</label>
                        </div>
                    </div>';
}

/**
 * A group's label. Pure.
 *
 * @param string $label plain text
 * @return string HTML
 */
function pg_commerce_settings_group($label)
{
    return '
                    <div class="col-12"><h3 class="pg-group-label mb-0">' . h($label) . '</h3></div>';
}

/**
 * A choice of a few as a pg-seg under its legend, posting the radios'
 * values as the plain radios did. Pure.
 *
 * @param string $legend  plain text
 * @param string $name    the radios' name
 * @param array  $options each value, id, label (plain text), on
 * @param string $help    plain text, '' for none
 * @return string HTML, the inside of a column
 */
function pg_commerce_settings_seg($legend, $name, $options, $help = '')
{
    $items = '';

    foreach ($options as $option) {
        $items .= '
                                <label class="pg-seg-item" for="' . h($option['id']) . '"><input value="' . h($option['value']) . '" class="visually-hidden" type="radio" id="' . h($option['id']) . '" name="' . h($name) . '"' . ($option['on'] ? ' checked="checked"' : '') . '/>' . h($option['label']) . '</label>';
    }

    return '
                        <fieldset' . (($help !== '') ? ' aria-describedby="' . h($name) . '_help"' : '') . '><legend class="form-label pg-field-label">' . h($legend) . '</legend>
                            <div class="pg-seg flex-wrap">' . $items . '
                            </div>
                        </fieldset>' . (($help !== '') ? '
                        <p class="pg-field-help pg-text-meta fg-secondary mb-0" id="' . h($name) . '_help">' . h($help) . '</p>' : '');
}

/**
 * A group that only leads to settings kept on another screen: its label, one
 * line and the links, or nothing for a person who may not change them there.
 * Pure.
 *
 * @param bool   $may   whether the person may change what the links lead to
 * @param string $label plain text
 * @param string $line  plain text
 * @param array  $links address => name (plain text)
 * @return string HTML, '' when $may is false
 */
function pg_commerce_settings_lead($may, $label, $line, $links)
{
    if (!$may) {
        return '';
    }

    $names = array();

    foreach ($links as $address => $name) {
        $names[] = '<a href="' . h($address) . '" data-pg-commerce-lead>' . h($name) . '</a>';
    }

    return pg_commerce_settings_group($label) . '
                    <div class="col-12 form-text mt-0">' . h($line) . ' ' . implode(' · ', $names) . '</div>';
}

/**
 * Store's line to the closed periods and the rhythm settings, both on
 * Customers Report > Rhythm. Pure but for lang().
 *
 * @param bool   $may    the Rhythm part is there and the person may change it
 * @param string $folder the panel's address without a trailing slash
 * @return string HTML
 */
function pg_commerce_settings_rhythm_lead($may, $folder)
{
    $report = $folder . '/view_customer_report.php?part=rhythm';

    return pg_commerce_settings_lead($may, lang('Order rhythm'), lang('The days the shop is closed, and when reorder reminders are announced, are set in the Customers Report.'), array(
        $report . '#pg_closed_periods' => lang('Closed periods'),
        $report . '#pg_rhythm_settings_title' => lang('Rhythm settings'),
    ));
}

/**
 * Shipping's line to the settings drawer of the Delivery Problems screen,
 * which that screen opens for an address with "settings". Pure but for
 * lang().
 *
 * @param bool   $may    the screen has its table and the person may change it
 * @param string $folder the panel's address without a trailing slash
 * @return string HTML
 */
function pg_commerce_settings_delivery_lead($may, $folder)
{
    return pg_commerce_settings_lead($may, lang('Delivery problems'), lang('Which problems the hourly check of parcels looks for, and after how many days, is set on the Delivery problems screen.'), array(
        $folder . '/view_delivery_problems.php?settings=1' => lang('Delivery problem settings'),
    ));
}

/**
 * Switches of one kind as a wrapped list of ticks under a legend, each
 * posting 1 under its own name. Pure.
 *
 * @param string $legend plain text
 * @param array  $items  each name, label (plain text), on
 * @return string HTML
 */
function pg_commerce_settings_ticks($legend, $items)
{
    $ticks = '';

    foreach ($items as $item) {
        $ticks .= '
                                <label class="d-inline-flex align-items-center gap-2 pg-text-2" for="' . h($item['name']) . '"><input type="checkbox" class="pg-checkbox" value="1" id="' . h($item['name']) . '" name="' . h($item['name']) . '"' . ($item['on'] ? ' checked="checked"' : '') . '/>' . h($item['label']) . '</label>';
    }

    return '
                    <div class="col-12">
                        <fieldset><legend class="form-label pg-field-label">' . h($legend) . '</legend>
                            <div class="d-flex flex-wrap gap-5">' . $ticks . '
                            </div>
                        </fieldset>
                    </div>';
}


/**
 * A choice whose options each carry a line, as radio rows under their legend
 * (ui/settings-card-markup.md); the choice's own line follows. A radio's id
 * is the name and its value. Pure.
 *
 * @param string $name    the radios' name
 * @param string $legend  plain text
 * @param array  $options each value, label and line (plain text, '' for none), on
 * @param string $help    plain text, '' for none
 * @return string HTML, a full-width cell
 */
function pg_commerce_settings_choice($name, $legend, $options, $help = '')
{
    $rows = '';

    foreach ($options as $option) {
        $id = $name . '_' . $option['value'];
        $rows .= '
                            <div class="form-field">
                                <input value="' . h($option['value']) . '" class="radio" type="radio" id="' . h($id) . '" name="' . h($name) . '"' . (($option['line'] !== '') ? ' aria-describedby="' . h($id) . '_help"' : '') . ($option['on'] ? ' checked="checked"' : '') . '/>
                                <label for="' . h($id) . '">' . h($option['label']) . '</label>
                            </div>' . (($option['line'] !== '') ? '
                            <div class="form-text mb-3" id="' . h($id) . '_help">' . h($option['line']) . '</div>' : '');
    }

    return '
                    <div class="col-12">
                        <fieldset' . (($help !== '') ? ' aria-describedby="' . h($name) . '_help"' : '') . '><legend class="form-label pg-field-label">' . h($legend) . '</legend>' . $rows . '
                        </fieldset>' . (($help !== '') ? '
                        <p class="pg-field-help pg-text-meta fg-secondary mb-0" id="' . h($name) . '_help">' . h($help) . '</p>' : '') . '
                    </div>';
}
/**
 * Groups to choose as a list of ticks under a legend, each posting its id
 * into the array <name>[] as the multi-select did; above eight groups a
 * filter stands over the list (pg_commerce_settings_reveal_script()). Pure.
 *
 * @param string $name         the array's name without []
 * @param string $legend       plain text
 * @param array  $groups       id => path (plain text)
 * @param int[]  $chosen       the ids ticked
 * @param string $help         plain text, '' for none
 * @param string $filter_label plain text: the filter's name and placeholder
 * @return string HTML, a full-width cell
 */
function pg_commerce_settings_group_ticks($name, $legend, $groups, $chosen, $help, $filter_label)
{
    $list = $name . '_list';
    $ticks = '';

    foreach ($groups as $id => $path) {
        $id = (int) $id;
        // The name as written: the filter folds case and the Turkish I
        // itself (pg_commerce_settings_reveal_script()).
        $ticks .= '
                                <label class="d-flex align-items-center gap-2 pg-text-2" for="' . h($name . '_' . $id) . '" data-pg-filter-text="' . h((string) $path) . '"><input type="checkbox" class="pg-checkbox" value="' . $id . '" id="' . h($name . '_' . $id) . '" name="' . h($name) . '[]"' . (in_array($id, array_map('intval', $chosen), true) ? ' checked="checked"' : '') . '/>' . h($path) . '</label>';
    }

    return '
                    <div class="col-12">
                        <fieldset' . (($help !== '') ? ' aria-describedby="' . h($name) . '_help"' : '') . '><legend class="form-label pg-field-label">' . h($legend) . '</legend>' . ((count($groups) > 8) ? '
                            <div class="pg-f-md mb-3"><input type="search" class="form-control" data-pg-commerce-filter="' . h($list) . '" aria-label="' . h($filter_label) . '" placeholder="' . h($filter_label) . '" autocomplete="off"/></div>' : '') . '
                            <div class="pg-commerce-ticks d-flex flex-column gap-3" id="' . h($list) . '">' . $ticks . '
                            </div>
                        </fieldset>' . (($help !== '') ? '
                        <p class="pg-field-help pg-text-meta fg-secondary mb-0" id="' . h($name) . '_help">' . h($help) . '</p>' : '') . '
                    </div>';
}

/**
 * A quiet button that opens a box of fields under it, closed at first: the
 * fields of something new, drawn only when asked for. The box posts its
 * fields whether open or not. Pure.
 *
 * @param string $id    the box's id without _box
 * @param string $label plain text
 * @param string $icon  a Bootstrap icon's name without bi-
 * @param string $html  the box's fields, already escaped
 * @return string HTML
 */
function pg_commerce_settings_reveal($id, $label, $icon, $html)
{
    $box = $id . '_box';

    return '
                    <div class="col-12">
                        <button type="button" class="pg-button pg-button-quiet pg-button-sm" aria-expanded="false" aria-controls="' . h($box) . '" data-pg-commerce-reveal="' . h($box) . '"><i class="bi bi-' . h($icon) . '" aria-hidden="true"></i>' . h($label) . '</button>
                    </div>
                    <div class="col-12" id="' . h($box) . '" hidden>
                        <div class="row gy-5">' . $html . '
                        </div>
                    </div>';
}

/**
 * The box of the shop's low-stock threshold on the Store row; where
 * config.php sets it, the value unchangeable with a line saying so. A
 * disabled box is not posted, so a save leaves the stored one. Pure but for
 * lang().
 *
 * @param int  $value pg_product_stock_threshold(), 0 draws an empty box
 * @param bool $fixed pg_product_stock_threshold_fixed()
 * @return string
 */
function pg_low_stock_threshold_field($value, $fixed)
{
    $value = (int) $value;

    return '
                    <div class="pg-f-lg">
                        <label class="form-label" for="ecommerce_low_stock_threshold">' . lang('Low in stock at') . '</label>
                        <input type="number" min="0" max="' . PG_LOW_STOCK_THRESHOLD_MAX . '" step="1" class="form-control" id="ecommerce_low_stock_threshold" name="ecommerce_low_stock_threshold" value="' . (($value > 0) ? $value : '') . '" placeholder="' . h(lang('None')) . '" aria-describedby="ecommerce_low_stock_threshold_help"' . ($fixed ? ' disabled' : '') . '/>
                        <div class="form-text" id="ecommerce_low_stock_threshold_help">' . h(lang('In the panel, a product with its own minimum in the ERP is low at that minimum and any other product at this number, and shoppers are told "Last 3 left" by this number alone.'))
        . ($fixed ? ' ' . h(lang('Set in config.php (ECOMMERCE_LOW_STOCK_THRESHOLD). Change it there.')) : '') . '</div>
                    </div>';
}

/**
 * Store the threshold typed in the box; empty or 0 is none. Nothing is
 * written where config.php sets it.
 *
 * @param mixed $typed
 * @return bool false when it could not be written
 */
function pg_low_stock_threshold_save($typed)
{
    if (pg_product_stock_threshold_fixed()) {
        return true;
    }

    $value = pg_parse_whole_number($typed, PG_LOW_STOCK_THRESHOLD_MAX);

    return pg_config_text_save('ecommerce_low_stock_threshold', ($value > 0) ? (string) $value : '');
}

/**
 * The pane's script for pg_commerce_settings_reveal(): a click opens or
 * closes the box the button names; typing in the filter of
 * pg_commerce_settings_group_ticks() narrows its list; a switch with
 * data-pg-commerce-shows shows the note it names while on; one with
 * data-pg-commerce-asks asks its question when it is turned from what is
 * stored, and goes back on a no. Delegated to the document, so the pane's markup may be replaced after a save. Pure.
 *
 * @return string
 */
function pg_commerce_settings_reveal_script()
{
    return '
    <script>
        (function () {
            if (window.pgCommerceRevealBound) {
                return;
            }

            window.pgCommerceRevealBound = true;

            // The filter over a ticked list hides the ticks whose name does
            // not hold what is typed; a hidden tick keeps its state.
            document.addEventListener("input", function (event) {
                var field = event.target;
                var list = (field && field.getAttribute) ? document.getElementById(field.getAttribute("data-pg-commerce-filter") || "") : null;

                if (!list) {
                    return;
                }

                var words = field.value.trim();

                // The Turkish matcher of backend.src.js: I, İ, ı and
                // i are one letter, so "içecek" finds "İçecekler"; a plain
                // case-blind match where it is missing.
                var found = function (text) {
                    if (typeof window.pgListTurkishMatch === "function") {
                        return window.pgListTurkishMatch(words, text);
                    }

                    return text.toLowerCase().indexOf(words.toLowerCase()) !== -1;
                };

                list.querySelectorAll("[data-pg-filter-text]").forEach(function (tick) {
                    // An inline display: the d-flex of a tick would outweigh d-none.
                    tick.style.display = ((words !== "") && !found(tick.getAttribute("data-pg-filter-text"))) ? "none" : "";
                });
            });

            // A switch that names a note (data-pg-commerce-shows) shows it
            // while it is on.
            document.addEventListener("change", function (event) {
                var field = event.target;
                var note = (field && field.getAttribute) ? document.getElementById(field.getAttribute("data-pg-commerce-shows") || "") : null;

                if (note) {
                    note.hidden = !field.checked;
                }
            });

            // A switch that asks (data-pg-commerce-asks) does so when it
            // leaves the stored state, not on the way back to it.
            document.addEventListener("change", function (event) {
                var field = event.target;
                var text = (field && field.getAttribute) ? field.getAttribute("data-pg-commerce-asks") : null;

                if (!text || (field.checked === field.defaultChecked)) {
                    return;
                }

                var title = field.getAttribute("data-pg-commerce-asks-title");
                var answer = (typeof window.pgConfirm === "function")
                    ? window.pgConfirm({ title: title, message: text, confirmText: field.getAttribute("data-pg-commerce-asks-ok"), variant: "primary", look: "a", afterClose: true })
                    : Promise.resolve(window.confirm(title + "\n\n" + text));

                answer.then(function (yes) {
                    if (!yes) {
                        field.checked = field.defaultChecked;
                        field.dispatchEvent(new Event("change", { bubbles: true }));
                    }

                    field.focus();
                });
            });

            // A lead to the page this dialog stands on would only change the
            // fragment under the dialog. One more word in the query makes it
            // another address, so the page is loaded and lands on the
            // fragment; there the lead itself is the other address.
            document.addEventListener("click", function (event) {
                var lead = event.target.closest ? event.target.closest("a[data-pg-commerce-lead]") : null;

                if (!lead || event.button || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey
                    || ((lead.pathname + lead.search) !== (location.pathname + location.search))) {
                    return;
                }

                event.preventDefault();
                location.assign(lead.pathname + lead.search + (lead.search ? "&" : "?") + "from=settings" + lead.hash);
            });

            document.addEventListener("click", function (event) {
                var button = event.target.closest ? event.target.closest("[data-pg-commerce-reveal]") : null;
                var box = button ? document.getElementById(button.getAttribute("data-pg-commerce-reveal")) : null;

                if (!box) {
                    return;
                }

                box.hidden = !box.hidden;
                button.setAttribute("aria-expanded", box.hidden ? "false" : "true");

                if (!box.hidden) {
                    var first = box.querySelector("input, select, textarea");

                    if (first) {
                        first.focus();
                    }
                }
            });
        })();
    </script>';
}
