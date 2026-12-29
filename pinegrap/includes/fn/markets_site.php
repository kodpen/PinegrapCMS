<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The visitor's market on the site. A site with an enabled market prices a
 * visitor by country: the country chosen in the country list (kept in the
 * session), else the country the visitor is in (pg_geo_country_code()). The
 * market holding that country gives the currency the prices are shown in
 * and the rule that rounds a converted price; a country in no market sees
 * the base currency. The currency picker is hidden on such a site.
 *
 * init.php reads the market once (pg_market_visitor()) and defines
 * VISITOR_MARKET_ID and VISITOR_MARKET_ROUNDING beside the VISITOR_CURRENCY_*
 * constants. A site with no enabled market is exactly as before.
 *
 * A link may name the country too (PG_MARKET_LINK_PARAMETER, ?pg_country=DE):
 * the choice of the country list made before the click. A product feed priced
 * in a market writes its links so.
 *
 * Loaded by markets.php.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

// The query parameter a link names a country with. A name that starts with
// pg_ is taken by no form field and no list filter of a site
// (pg_sw_url_param_name()), as "country" may be.
define('PG_MARKET_LINK_PARAMETER', 'pg_country');

/**
 * An amount in minor units rounded up by a market's rule; a negative amount
 * by its size, so a discount mirrors the price. Pure.
 *
 * none:  as it is
 * whole: up to whole units (12.34 -> 13.00)
 * end99: up to a .99 ending (12.34 -> 12.99, 13.00 -> 13.99)
 *
 * @param int    $minor
 * @param string $rule  pg_market_rounding_code()
 * @return int
 */
function pg_market_round_minor($minor, $rule)
{
    $minor = (int) $minor;
    $size = abs($minor);
    $sign = ($minor < 0) ? -1 : 1;

    if ($size === 0) {
        return 0;
    }

    switch (pg_market_rounding_code($rule)) {
        case 'whole':
            $size = (int) (ceil($size / 100) * 100);
            break;
        case 'end99':
            $size = (int) (ceil(($size + 1) / 100) * 100) - 1;
            break;
    }

    return $sign * $size;
}

/**
 * A base price in a market's currency: at the rate, rounded half away from
 * zero to minor units (never cut), then by the market's rule, then to the
 * currency's smallest unit (pg_currency_minor_step(): whole units of a
 * currency without decimals, so 107.50 JPY is 108 and a .99 ending goes up
 * to the next whole unit). Pure.
 *
 * @param int|string   $base_minor Minor units of the base currency
 * @param float|string $rate       Market units for one base unit
 * @param string       $rule
 * @param int          $step       the market currency's smallest unit in hundredths
 * @return int  Minor units of the market's currency
 */
function pg_market_price_minor($base_minor, $rate, $rule, $step = 1)
{
    $rate = is_numeric($rate) ? (float) $rate : 0.0;
    $base_minor = is_numeric($base_minor) ? (float) $base_minor : 0.0;

    if ($rate <= 0) {
        return 0;
    }

    return pg_round_to_step(pg_market_round_minor((int) round($base_minor * $rate), $rule), $step);
}

/**
 * The market among $markets that holds a country. Pure.
 *
 * @param array  $markets Rows with 'countries' (two-letter codes)
 * @param string $country
 * @return array|null
 */
function pg_market_for_country(array $markets, $country)
{
    $country = strtoupper(trim((string) $country));

    if ($country === '') {
        return null;
    }

    foreach ($markets as $market) {
        if (in_array($country, (array) $market['countries'], true)) {
            return $market;
        }
    }

    return null;
}

/**
 * The country a visitor is priced by: the one chosen in the country list
 * (the session's 'market_country'; '' is "other countries"), else the one
 * they are in. Pure.
 *
 * @param array  $ecommerce $_SESSION['ecommerce']
 * @param string $geo       pg_geo_country_code()
 * @return array 'country' (two letters or ''), 'chosen' (bool)
 */
function pg_market_visitor_country(array $ecommerce, $geo)
{
    if (array_key_exists('market_country', $ecommerce) && is_scalar($ecommerce['market_country'])) {
        $chosen = strtoupper(trim((string) $ecommerce['market_country']));

        return array('country' => (preg_match('/^[A-Z]{2}$/', $chosen) === 1) ? $chosen : '', 'chosen' => true);
    }

    $geo = strtoupper(trim((string) $geo));

    // T1 is Tor on Cloudflare: no country.
    return array('country' => ((preg_match('/^[A-Z]{2}$/', $geo) === 1) && ($geo !== 'T1')) ? $geo : '', 'chosen' => false);
}

/**
 * The country list's choices: every country of the markets given, by name.
 * A code with no country row is left out. Pure but for the sort, the one of
 * the page's language (pg_geo_label_compare()).
 *
 * @param array $markets Rows with 'countries' (codes)
 * @param array $names   code => name
 * @return array code => name
 */
function pg_market_country_choices(array $markets, array $names)
{
    $choices = array();

    foreach ($markets as $market) {
        foreach ((array) $market['countries'] as $code) {
            if (isset($names[$code])) {
                $choices[$code] = (string) $names[$code];
            }
        }
    }

    uasort($choices, 'pg_geo_label_compare');

    return $choices;
}

/**
 * The enabled markets with their country codes, read once a request.
 *
 * @return array id => id, name, currency_code, rounding, countries (codes)
 */
function pg_market_site_markets()
{
    static $markets = null;

    if ($markets !== null) {
        return $markets;
    }

    $markets = array();

    if (!function_exists('pg_markets_ready') || !pg_markets_ready()) {
        return $markets;
    }

    $rows = db_items(
        "SELECT markets.id, markets.name, markets.currency_code, markets.rounding, countries.code
        FROM markets
        LEFT JOIN market_countries ON market_countries.market_id = markets.id
        LEFT JOIN countries ON countries.id = market_countries.country_id
        WHERE markets.enabled = 1
        ORDER BY markets.sort_order, markets.id");

    foreach ((array) $rows as $row) {
        $id = (int) $row['id'];

        if (!isset($markets[$id])) {
            $markets[$id] = array(
                'id' => $id,
                'name' => (string) $row['name'],
                'currency_code' => strtoupper((string) $row['currency_code']),
                'rounding' => pg_market_rounding_code($row['rounding']),
                'countries' => array(),
            );
        }

        $code = strtoupper(trim((string) $row['code']));

        if ($code !== '') {
            $markets[$id]['countries'][] = $code;
        }
    }

    return $markets;
}

/**
 * Whether the site sells by market: an enabled market exists.
 *
 * @return bool
 */
function pg_markets_on()
{
    return (defined('ECOMMERCE') && ECOMMERCE) && (count(pg_market_site_markets()) > 0);
}

/**
 * The visitor's market, worked out once a request (init.php).
 *
 * @return array 'market' (pg_market_site_markets() row or null), 'country',
 *               'chosen' (the country came from the country list)
 */
function pg_market_visitor()
{
    static $visitor = null;

    if ($visitor !== null) {
        return $visitor;
    }

    $visitor = array('market' => null, 'country' => '', 'chosen' => false);

    if (!pg_markets_on()) {
        return $visitor;
    }

    $ecommerce = (isset($_SESSION['ecommerce']) && is_array($_SESSION['ecommerce'])) ? $_SESSION['ecommerce'] : array();
    $picked = pg_market_visitor_country($ecommerce, function_exists('pg_geo_country_code') ? pg_geo_country_code() : '');

    $visitor = array(
        'market' => pg_market_for_country(pg_market_site_markets(), $picked['country']),
        'country' => $picked['country'],
        'chosen' => $picked['chosen'],
    );

    return $visitor;
}

/**
 * Keeps the country a visitor chose for the visit, in the country list
 * (update_market.php) or by a link that names it (pg_market_link_take()),
 * and shows the incomplete order in that market's currency.
 *
 * @param string     $country Two letters, '' for "Other countries"
 * @param array|null $market  pg_market_for_country() of it
 */
function pg_market_choose($country, $market)
{
    $_SESSION['ecommerce']['market_country'] = ($market !== null) ? (string) $country : '';

    if (!empty($_SESSION['ecommerce']['order_id'])) {
        $currency_code = ($market !== null) ? $market['currency_code'] : BASE_CURRENCY_CODE;
        db_q("UPDATE orders SET currency_code = ? WHERE id = ? AND status = 'incomplete'",
            array((string) $currency_code, (string) $_SESSION['ecommerce']['order_id']));
    }
}

/**
 * The country a market's links name: the shop's own where the market holds
 * it, else the market's first by name, as the Markets screen lists them. ''
 * for a market with no country. Pure but for the sort.
 *
 * @param array  $market       Row with 'countries' (codes)
 * @param string $shop_country The shop's own country code, '' unknown
 * @param array  $names        code => name
 * @return string
 */
function pg_market_link_country(array $market, $shop_country, array $names)
{
    $shop_country = strtoupper(trim((string) $shop_country));

    if (pg_market_for_country(array($market), $shop_country) !== null) {
        return $shop_country;
    }

    foreach (pg_market_country_choices(array($market), $names) as $code => $name) {
        if (preg_match('/^[A-Z]{2}$/D', (string) $code) === 1) {
            return (string) $code;
        }
    }

    return '';
}

/**
 * pg_market_link_country() of an enabled market with the site's countries
 * read; the shop's own is the default country.
 *
 * @param int $market_id
 * @return string
 */
function pg_market_link_country_of($market_id)
{
    $markets = pg_market_site_markets();

    if (!isset($markets[(int) $market_id])) {
        return '';
    }

    $names = array();
    $shop_country = '';

    foreach ((array) db_items("SELECT name, code, default_selected FROM countries ORDER BY id") as $row) {
        $code = strtoupper(trim((string) $row['code']));
        $names[$code] = function_exists('pg_geo_country_label') ? pg_geo_country_label($row['name'], $code) : (string) $row['name'];

        if (($shop_country === '') && !empty($row['default_selected'])) {
            $shop_country = $code;
        }
    }

    return pg_market_link_country($markets[(int) $market_id], $shop_country, $names);
}

/**
 * An address that opens in a country's price. Pure.
 *
 * @param string $url     Address without a fragment
 * @param string $country Two letters; '' leaves the address as it is
 * @return string
 */
function pg_market_link_url($url, $country)
{
    if ((string) $country === '') {
        return (string) $url;
    }

    // An address that names a country already gets this one in its place, and
    // the part after # stays last.
    $parts = explode('#', (string) $url, 2);
    $address = pg_market_link_strip($parts[0]);

    return $address . ((strpos($address, '?') === false) ? '?' : '&') . PG_MARKET_LINK_PARAMETER . '=' . rawurlencode((string) $country)
        . (isset($parts[1]) ? '#' . $parts[1] : '');
}

/**
 * An address without the country a link named, every other parameter as it
 * came. Pure.
 *
 * @param string $url
 * @return string
 */
function pg_market_link_strip($url)
{
    $url = (string) $url;
    $at = strpos($url, '?');

    if ($at === false) {
        return $url;
    }

    $pairs = explode('&', substr($url, $at + 1));
    $kept = array_filter($pairs, function ($pair) {
        $name = urldecode(explode('=', $pair, 2)[0]);

        return ($pair === '') || (substr($name, 0, strcspn($name, '[')) !== PG_MARKET_LINK_PARAMETER);
    });

    if (count($kept) === count($pairs)) {
        return $url;
    }

    $query = implode('&', $kept);

    return substr($url, 0, $at) . (($query === '') ? '' : '?' . $query);
}

/**
 * The country a link's value chooses, '' for none: only what the country
 * list offers (a country of an enabled market), and never over a choice the
 * visitor made or under a cart that holds something. Pure.
 *
 * @param mixed    $value       The parameter as it came
 * @param array    $ecommerce   $_SESSION['ecommerce']
 * @param array    $markets     pg_market_site_markets()
 * @param callable $cart_filled Whether the visit's cart holds something;
 *                              asked only for a value that would count
 * @return string
 */
function pg_market_link_read($value, array $ecommerce, array $markets, callable $cart_filled)
{
    if (!is_string($value) || (preg_match('/^[A-Za-z]{2}$/D', $value) !== 1) || array_key_exists('market_country', $ecommerce)) {
        return '';
    }

    $country = strtoupper($value);

    return ((pg_market_for_country($markets, $country) === null) || $cart_filled()) ? '' : $country;
}

/**
 * Takes the country a link named out of the request, before the visitor's
 * market is worked out (init.php): a country that counts is kept as the
 * country list keeps it, and the parameter leaves $_GET and the request
 * address either way, so the links, forms and canonical address the page
 * draws are those of the plain address. REQUEST_URL keeps it: a redirect to
 * the site's main host or to a language's address carries it on.
 */
function pg_market_link_take()
{
    if (!isset($_GET[PG_MARKET_LINK_PARAMETER]) || defined('PG_NO_SESSION')) {
        return;
    }

    $value = $_GET[PG_MARKET_LINK_PARAMETER];
    unset($_GET[PG_MARKET_LINK_PARAMETER]);

    if (!isset($_POST[PG_MARKET_LINK_PARAMETER])) {
        unset($_REQUEST[PG_MARKET_LINK_PARAMETER]);
    }

    foreach (array('REQUEST_URI', 'HTTP_X_REWRITE_URL') as $name) {
        if (isset($_SERVER[$name])) {
            $_SERVER[$name] = pg_market_link_strip($_SERVER[$name]);
        }
    }

    // The page cache no longer sees the query, and keeps no page asked for
    // with one.
    if (function_exists('pg_page_cache_personal')) {
        pg_page_cache_personal('market_link');
    }

    if (!in_array($_SERVER['REQUEST_METHOD'] ?? 'GET', array('GET', 'HEAD'), true) || !pg_markets_on()) {
        return;
    }

    $ecommerce = (isset($_SESSION['ecommerce']) && is_array($_SESSION['ecommerce'])) ? $_SESSION['ecommerce'] : array();
    $country = pg_market_link_read($value, $ecommerce, pg_market_site_markets(), function () use ($ecommerce) {
        return !empty($ecommerce['order_id'])
            && (bool) db_value("SELECT 1 FROM order_items WHERE order_id = '" . e((string) $ecommerce['order_id']) . "' LIMIT 1");
    });

    if ($country !== '') {
        pg_market_choose($country, pg_market_for_country(pg_market_site_markets(), $country));
    }
}

/**
 * Whether the visitor's prices are a market's: converted and rounded by
 * its rule (init.php found its currency usable).
 *
 * @return bool
 */
function pg_market_pricing()
{
    return defined('VISITOR_MARKET_ID') && (VISITOR_MARKET_ID > 0);
}

/**
 * Notes that the page drawn shows a price for the visitor's country: on a
 * site with markets, a visitor priced by the country they are in (also one
 * in no market, who sees the base currency) gets the kept copy of that
 * country. A country is in one market at most, so every copy is right for
 * each visitor it is served to. A country chosen in the list is in the
 * session, which no cache keeps.
 */
function pg_market_cache_note()
{
    static $noted = false;

    if ($noted || !function_exists('pg_audience_cache_vary') || !pg_markets_on()) {
        return;
    }

    $noted = true;
    $visitor = pg_market_visitor();

    if (!$visitor['chosen']) {
        pg_audience_cache_vary(array('country'));
    }
}

/**
 * The smallest unit of the visitor's market currency in hundredths
 * (pg_currency_minor_step()), the shop's own for a market in the base
 * currency, as the cart counts (pg_market_cart_state_for()).
 *
 * @return int
 */
function pg_market_visitor_step()
{
    $code = pg_order_currency_code(defined('VISITOR_CURRENCY_CODE') ? VISITOR_CURRENCY_CODE : '');

    return pg_currency_minor_step(($code !== '') ? $code : (defined('BASE_CURRENCY_CODE') ? BASE_CURRENCY_CODE : ''));
}

/**
 * A base-currency price shown to the visitor (major units): in a market,
 * converted and rounded by its rule; otherwise pg_visitor_amount(). Never
 * for an amount that is read back (a typed donation): use
 * pg_visitor_amount() there.
 *
 * @param float|int|string $base_amount Major units, base currency
 * @return float
 */
function pg_visitor_price($base_amount)
{
    pg_market_cache_note();
    $display = function_exists('pg_order_display') ? pg_order_display() : null;

    if (($display === null) && pg_market_pricing()) {
        $base_minor = round((is_numeric($base_amount) ? (float) $base_amount : 0.0) * 100);

        return pg_market_price_minor($base_minor, VISITOR_CURRENCY_EXCHANGE_RATE, VISITOR_MARKET_ROUNDING, pg_market_visitor_step()) / 100;
    }

    return pg_visitor_amount($base_amount);
}

/**
 * Whether the site shows the currency picker: multi-currency on and no
 * market (on a site with markets the country list decides the currency).
 *
 * @return bool
 */
function pg_currency_choice_shown()
{
    return defined('ECOMMERCE_MULTICURRENCY') && ECOMMERCE_MULTICURRENCY && !pg_markets_on();
}

/**
 * Product rows and their reduced prices for a page's script, in the visitor's
 * currency, so a script that multiplies by pg_market_js_rate() shows each
 * price as the server does (pg_product_price_shown()). Outside a market, as
 * they are. A product whose price holds a tax the page says carries the
 * note's markup in tax_note (pg_tax_note_html()), and one without the right
 * of withdrawal that line too; one with a content carries its price per kilo,
 * litre, metre or piece in unit_price_note, as finished markup, so the script
 * works nothing out.
 *
 * @param array $products   rows with id and price (minor units, base)
 * @param array $discounted get_discounted_product_prices()
 * @return array  products, discounted
 */
function pg_market_js_products(array $products, array $discounted)
{
    pg_market_cache_note();
    pg_market_prices_read($products);
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/withdrawal_links.php');
    pg_withdrawal_exempt_products(array_column($products, 'id'));

    foreach ($products as $key => $product) {
        $tax_note = (is_array($product) && isset($product['id'])) ? pg_tax_note_html($product['id']) . pg_withdrawal_exempt_note_html($product['id']) : '';

        if ($tax_note !== '') {
            $products[$key]['tax_note'] = $tax_note;
        }

        if (is_array($product) && isset($product['id'], $product['price'])) {
            $unit_price = pg_unit_price_html($product['id'], pg_product_price_shown($product['id'], $product['price'], $discounted[$product['id']] ?? null)['price']);

            if ($unit_price !== '') {
                $products[$key]['unit_price_note'] = $unit_price;
            }
        }
    }

    if (!pg_market_pricing()) {
        return array('products' => $products, 'discounted' => $discounted);
    }

    $discounted = array();

    foreach ($products as $key => $product) {
        if (!is_array($product) || !isset($product['id'], $product['price'])) {
            continue;
        }

        $shown = pg_product_price_shown($product['id'], $product['price']);
        $products[$key]['price'] = $shown['list'];

        if ($shown['price'] < $shown['list']) {
            $discounted[$product['id']] = $shown['price'];
        }
    }

    return array('products' => $products, 'discounted' => $discounted);
}

/**
 * The rate a page's script multiplies prices by: 1 in a market, whose
 * prices pg_market_js_products() sent already converted.
 *
 * @return string
 */
function pg_market_js_rate()
{
    return pg_market_pricing() ? '1' : (string) VISITOR_CURRENCY_EXCHANGE_RATE;
}

/**
 * The country list a visitor changes their market with: the countries of
 * the enabled markets, then "Other countries" (the base currency). Posts to
 * update_market.php. Empty on a site without markets.
 *
 * @param string $send_to Same-host path to return to
 * @param string $style   'classic' (system pages) or 'cart' (the cart widget)
 * @return string HTML
 */
function pg_market_country_form($send_to, $style = 'classic')
{
    if (!pg_markets_on()) {
        return '';
    }

    $names = array();

    foreach ((array) db_items("SELECT name, code FROM countries") as $row) {
        $code = strtoupper(trim((string) $row['code']));
        $names[$code] = function_exists('pg_geo_country_label') ? pg_geo_country_label($row['name'], $code) : (string) $row['name'];
    }

    $choices = pg_market_country_choices(pg_market_site_markets(), $names);
    $visitor = pg_market_visitor();
    $current = ($visitor['market'] !== null) ? $visitor['country'] : '';
    $options = '';

    foreach ($choices as $code => $name) {
        $options .= '<option value="' . h($code) . '"' . (($code === $current) ? ' selected' : '') . '>' . h($name) . '</option>';
    }

    $options .= '<option value=""' . (($current === '') ? ' selected' : '') . '>' . h(lang('Other countries')) . '</option>';

    $action = (defined('OUTPUT_PATH') ? OUTPUT_PATH : '/') . (defined('OUTPUT_SOFTWARE_DIRECTORY') ? OUTPUT_SOFTWARE_DIRECTORY : 'software') . '/update_market.php';
    $hidden = get_token_field() . '<input type="hidden" name="send_to" value="' . h($send_to) . '">';

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/page_cache_forms.php');

    if ($style === 'cart') {
        return '<form class="pg-cart-currency pg-market-country" method="post" action="' . h($action) . '"' . pg_form_values_mark('cart') . '>' . $hidden
            . '<label class="form-label small mb-1" for="pgMarketCountry">' . h(lang('Country')) . '</label>'
            . '<select class="form-select form-select-sm" id="pgMarketCountry" name="market_country" onchange="this.form.submit()">' . $options . '</select>'
            . '<noscript><button type="submit" class="btn btn-sm btn-outline-secondary mt-1">' . h(lang('Update')) . '</button></noscript>'
            . '</form>';
    }

    return '<form action="' . h($action) . '" method="post" class="currency market_country" style="text-align: right; margin-top: 15px; margin-bottom: 15px"' . pg_form_values_mark('cart') . '>' . $hidden
        . '<label for="software_market_country">' . h(lang('Country')) . '</label> '
        . '<select name="market_country" id="software_market_country" class="software_select">' . $options . '</select> '
        . '<button type="submit" name="submit" value="Update" class="software_input_submit_small_secondary">' . h(lang('Update')) . '</button>'
        . '</form>';
}
