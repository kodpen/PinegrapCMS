<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Guest parcel lookup (track_shipment.php): a visitor without an account
 * types an order number and the order's billing e-mail and sees the order's
 * parcels - carrier, tracking number and link, status, shipped and delivered
 * dates - read from the shipment rows through pg_shipment_view(), as the
 * order screens read them. Of goods sent without a number, or still to
 * send, it says that alone. Nothing else of the order is shown: no prices,
 * items, addresses or names.
 *
 * A wrong number and a wrong address give the same answer, so the page
 * tells nobody which orders exist. Every lookup sent with the session's
 * token is counted per visitor address (waf_rate, scope 'shiplookup'):
 * PG_SHIPMENT_LOOKUP_LIMIT an hour, the eleventh refused, which keeps the
 * two fields from being guessed. Failed lookups are also counted per e-mail
 * address (scope 'shipmail'): past PG_SHIPMENT_LOOKUP_EMAIL_LIMIT in a day
 * every lookup naming that address is refused, so guesses spread over many
 * visitor addresses gain nothing.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

if (!defined('PG_SHIPMENT_LOOKUP_LIMIT')) {
    define('PG_SHIPMENT_LOOKUP_LIMIT', 10);
}

if (!defined('PG_SHIPMENT_LOOKUP_WINDOW')) {
    define('PG_SHIPMENT_LOOKUP_WINDOW', 3600);
}

if (!defined('PG_SHIPMENT_LOOKUP_EMAIL_LIMIT')) {
    define('PG_SHIPMENT_LOOKUP_EMAIL_LIMIT', 10);
}

// Must match the 'shipmail' entry of waf_rate_long_scopes(), or the sweep
// forgets the counter before its window ends.
if (!defined('PG_SHIPMENT_LOOKUP_EMAIL_WINDOW')) {
    define('PG_SHIPMENT_LOOKUP_EMAIL_WINDOW', 86400);
}

/**
 * An order number as typed, read as its digits: spaces, invisible format
 * marks (a zero-width space, a direction or byte-order mark that a number
 * copied from an e-mail or a chat brings along) and a leading # are dropped.
 * Anything else (letters, quotes, over 20 digits, zero) is ''.
 *
 * @param  mixed  $value
 * @return string
 */
function pg_shipment_lookup_order_number($value)
{
    if (!is_scalar($value)) {
        return '';
    }

    $number = ltrim((string) preg_replace('/[\s\p{Cf}]+/u', '', (string) $value), '#');

    // orders.order_number is an unsigned BIGINT: at most 20 digits.
    if (!preg_match('/^[0-9]{1,20}$/', $number)) {
        return '';
    }

    $number = ltrim($number, '0');

    return $number;
}

/**
 * An e-mail address as typed: trimmed and lower-cased; '' when it is not
 * one or is longer than orders.billing_email_address holds.
 *
 * @param  mixed  $value
 * @return string
 */
function pg_shipment_lookup_email($value)
{
    if (!is_scalar($value)) {
        return '';
    }

    $email = mb_strtolower(pg_email_one_spelling(trim((string) $value)), 'UTF-8');
    $at = strrpos($email, '@');

    if (($email === '') || (mb_strlen($email, 'UTF-8') > 100) || ($at === false) || ($at === 0) || ($at === strlen($email) - 1)) {
        return '';
    }

    return $email;
}

/**
 * Whether an order is the one the visitor asked for: placed (not still in
 * the cart) and billed to the address typed, in any capitals.
 *
 * @param  mixed  $order an orders row with status and billing_email_address
 * @param  string $email pg_shipment_lookup_email()
 * @return bool
 */
function pg_shipment_lookup_matches($order, $email)
{
    if (!is_array($order) || !isset($order['status']) || ($order['status'] === 'incomplete')) {
        return false;
    }

    $email = (string) $email;
    $billing = pg_shipment_lookup_email($order['billing_email_address'] ?? '');

    if (($email === '') || ($billing === '')) {
        return false;
    }

    return hash_equals($billing, $email);
}

/**
 * The order among those that carry the number typed whose billing address
 * matches; 0 for none.
 *
 * @param  array  $orders rows with id, status, billing_email_address
 * @param  string $email  pg_shipment_lookup_email()
 * @return int
 */
function pg_shipment_lookup_pick_order($orders, $email)
{
    foreach ((array) $orders as $order) {
        if (pg_shipment_lookup_matches($order, $email)) {
            return (int) $order['id'];
        }
    }

    return 0;
}

/**
 * The answer: each numbered parcel of the order's addresses, oldest address
 * first, holding only what the parcel line shows. A row whose address the
 * order does not list is left out.
 *
 * @param  array  $methods ship_to id => method of the order's addresses
 *                         (pg_shipment_methods())
 * @param  array  $rows    ship_to id => rows of pg_shipment_rows()
 * @param  string $default the site's default carrier (pg_shipping_default_carrier())
 * @return array  each: number, carrier_name, url, status, shipped_at, delivered_at
 */
function pg_shipment_lookup_parcels($methods, $rows, $default)
{
    $parcels = array();

    foreach ((array) $methods as $id => $method) {
        if (empty($rows[$id])) {
            continue;
        }

        foreach ((array) $rows[$id] as $row) {
            $view = pg_shipment_view($row, (string) $method, (string) $default);

            if ($view['number'] === '') {
                continue;
            }

            $parcels[] = array(
                'number'       => $view['number'],
                'carrier_name' => $view['carrier_name'],
                'url'          => $view['url'],
                'status'       => $view['status'],
                'shipped_at'   => (int) ($row['shipped_at'] ?? 0),
                'delivered_at' => (int) ($row['delivered_at'] ?? 0),
            );
        }
    }

    return $parcels;
}

/**
 * Whether a lookup count is past the hourly limit. A counter that could not
 * be written returns 0 and never refuses.
 *
 * @param  int  $hits the count waf_rate_record() returned, this lookup included
 * @return bool
 */
function pg_shipment_lookup_over_limit($hits)
{
    return ((int) $hits > PG_SHIPMENT_LOOKUP_LIMIT);
}

/**
 * Seconds until the per-address window ends, for Retry-After. The counter
 * is a fixed window that starts on a multiple of PG_SHIPMENT_LOOKUP_WINDOW
 * (waf_rate_record()), so a refusal near its end lifts in seconds.
 *
 * @param  int $now
 * @return int at least 1
 */
function pg_shipment_lookup_retry_after($now)
{
    return max(1, PG_SHIPMENT_LOOKUP_WINDOW - ((int) $now % PG_SHIPMENT_LOOKUP_WINDOW));
}

/**
 * Whether a visitor address gets a counter of its own: a public address
 * that is not one of the Trusted Proxies, nor a public proxy the firewall
 * has found Trusted Proxies does not list. Behind a proxy that is not listed
 * every visitor comes from that one address and would share one bucket, as
 * the firewall's own limits leave it uncounted (waf_ip_is_counted()).
 *
 * @param  string $ip
 * @param  bool   $infrastructure  waf_ip_is_infrastructure()
 * @param  bool   $unlisted_proxy  waf_ip_is_unlisted_proxy()
 * @return bool
 */
function pg_shipment_lookup_address_counted($ip, $infrastructure, $unlisted_proxy = false)
{
    if ($infrastructure || $unlisted_proxy) {
        return false;
    }

    return filter_var((string) $ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) !== false;
}

/**
 * Counts one lookup of the visitor's address and says whether it is refused.
 * Logged like every other limit; works with the firewall off and fails open.
 *
 * @return bool
 */
function pg_shipment_lookup_throttled()
{
    if (!function_exists('waf_rate_record') || !function_exists('waf_client_ip') || !function_exists('waf_ip_subject')) {
        return false;
    }

    $ip = (string) waf_client_ip();
    $infrastructure = function_exists('waf_ip_is_infrastructure') && waf_ip_is_infrastructure($ip);
    $unlisted_proxy = function_exists('waf_ip_is_unlisted_proxy') && waf_ip_is_unlisted_proxy($ip);

    if (!pg_shipment_lookup_address_counted($ip, $infrastructure, $unlisted_proxy)) {
        return false;
    }

    $hits = waf_rate_record(waf_ip_subject($ip), 'shiplookup', PG_SHIPMENT_LOOKUP_WINDOW);

    if (function_exists('waf_rate_sweep') && (mt_rand(1, 50) === 1)) {
        waf_rate_sweep();
    }

    if (!pg_shipment_lookup_over_limit($hits)) {
        return false;
    }

    if (function_exists('waf_log_event') && isset(db::$con) && db::$con) {
        waf_log_event('rate', 'rate-shipment-lookup', 'rate', 5, basename((string) ($_SERVER['SCRIPT_NAME'] ?? 'track_shipment.php')), PG_SHIPMENT_LOOKUP_LIMIT . '/60min');
    }

    if (function_exists('waf_text_log')) {
        waf_text_log('DENY', $ip, array('status' => 429, 'rule' => 'rate-shipment-lookup'));
    }

    return true;
}

/**
 * The rate subject of an e-mail address for the failed-lookup counter.
 *
 * @param  string $email pg_shipment_lookup_email()
 * @return string '' when there is no address to count
 */
function pg_shipment_lookup_email_subject($email)
{
    $email = (string) $email;

    return ($email === '') ? '' : 'e|' . $email;
}

/**
 * Whether an address's failed lookups have reached the daily limit, after
 * which every lookup naming it is refused.
 *
 * @param  int  $failures failed lookups counted in the window in progress
 * @return bool
 */
function pg_shipment_lookup_email_over_limit($failures)
{
    return ((int) $failures >= PG_SHIPMENT_LOOKUP_EMAIL_LIMIT);
}

/**
 * Seconds until the address's window ends, for Retry-After.
 *
 * @param  int $window_start when the counter's window started (0: unknown)
 * @param  int $now
 * @return int at least 1
 */
function pg_shipment_lookup_email_retry_after($window_start, $now)
{
    if ((int) $window_start <= 0) {
        return PG_SHIPMENT_LOOKUP_EMAIL_WINDOW;
    }

    return max(1, (int) $window_start + PG_SHIPMENT_LOOKUP_EMAIL_WINDOW - (int) $now);
}

/**
 * Whether the e-mail address's failed lookups refuse this lookup. Reads the
 * counter without counting; a failed read gives zero and never refuses.
 * Logged like the per-address limit; no offence registered.
 *
 * @param  string $email pg_shipment_lookup_email()
 * @return int    0 to go on, else the seconds for Retry-After
 */
function pg_shipment_lookup_email_locked($email)
{
    $subject = pg_shipment_lookup_email_subject($email);

    if (($subject === '') || !function_exists('waf_rate_state') || !isset(db::$con) || !db::$con) {
        return 0;
    }

    $state = waf_rate_state($subject, 'shipmail', PG_SHIPMENT_LOOKUP_EMAIL_WINDOW);

    if (!pg_shipment_lookup_email_over_limit($state['hits'])) {
        return 0;
    }

    if (function_exists('waf_log_event')) {
        waf_log_event('rate', 'rate-shipment-lookup-email', 'rate', 5, basename((string) ($_SERVER['SCRIPT_NAME'] ?? 'track_shipment.php')), PG_SHIPMENT_LOOKUP_EMAIL_LIMIT . '/24h');
    }

    if (function_exists('waf_text_log') && function_exists('waf_client_ip')) {
        waf_text_log('DENY', (string) waf_client_ip(), array('status' => 429, 'rule' => 'rate-shipment-lookup-email'));
    }

    return pg_shipment_lookup_email_retry_after($state['window_start'], time());
}

/**
 * Counts one failed lookup of the e-mail address. A success clears nothing.
 * A counter that cannot be written is left as it is.
 *
 * @param  string $email pg_shipment_lookup_email()
 * @return void
 */
function pg_shipment_lookup_email_failed($email)
{
    $subject = pg_shipment_lookup_email_subject($email);

    if (($subject === '') || !function_exists('waf_rate_record') || !isset(db::$con) || !db::$con) {
        return;
    }

    waf_rate_record($subject, 'shipmail', PG_SHIPMENT_LOOKUP_EMAIL_WINDOW);
}

/**
 * The placed order a number and an address name.
 *
 * @param  string $number pg_shipment_lookup_order_number()
 * @param  string $email  pg_shipment_lookup_email()
 * @return int    0 for none, the same for a wrong number and a wrong address
 */
function pg_shipment_lookup_order_id($number, $email)
{
    if (($number === '') || ($email === '')) {
        return 0;
    }

    $orders = db_items(
        "SELECT id, status, billing_email_address FROM orders
         WHERE order_number = '" . e($number) . "' AND status != 'incomplete'
         ORDER BY id DESC LIMIT 20");

    return pg_shipment_lookup_pick_order($orders, $email);
}

/**
 * The parcels of an order the visitor has proved.
 *
 * @param  int   $order_id
 * @return array pg_shipment_lookup_parcels()
 */
function pg_shipment_lookup($order_id)
{
    $methods = pg_shipment_methods(array_column(db_items("SELECT id FROM ship_tos WHERE order_id = '" . (int) $order_id . "' ORDER BY id ASC"), 'id'));
    $rows = array();

    foreach (array_keys($methods) as $ship_to_id) {
        $rows[$ship_to_id] = pg_shipment_rows_told($ship_to_id);
    }

    return pg_shipment_lookup_parcels($methods, $rows, pg_shipping_default_carrier());
}

/**
 * What is said beside the parcels of an order the visitor has proved.
 *
 * @param  int      $order_id
 * @return string[] pg_shipment_lookup_words()
 */
function pg_shipment_lookup_order_words($order_id)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/units_to_send.php');

    $order_id = (int) $order_id;
    $status = (string) db_value("SELECT status FROM orders WHERE id = '" . $order_id . "'");
    $numbered = array_column(db_items(
        "SELECT DISTINCT shipping_tracking_numbers.ship_to_id FROM shipping_tracking_numbers
         INNER JOIN ship_tos ON ship_tos.id = shipping_tracking_numbers.ship_to_id
         WHERE ship_tos.order_id = '" . $order_id . "' AND TRIM(shipping_tracking_numbers.number) != ''"), 'ship_to_id');

    return pg_shipment_lookup_words(pg_orders_shipping_states(array($order_id => $status))[$order_id] ?? array(), $numbered, $status);
}

/**
 * What the lookup says beside the parcel list, by the words of the Shipping
 * pill: goods that went without a tracking number, a rest that is still to
 * go, or that nothing went. It names no item, address or day. Pure.
 *
 * @param  array  $states   shipping and addresses of pg_orders_shipping_states(),
 *                          empty for an order with nothing for an address
 * @param  int[]  $numbered ship_to ids that have a parcel in the list
 * @param  string $status   orders.status
 * @return string[] sentences, not escaped
 */
function pg_shipment_lookup_words(array $states, array $numbered, $status)
{
    $shipping = (string) ($states['shipping'] ?? '');
    $untracked = array_diff(array_keys(array_intersect((array) ($states['addresses'] ?? array()), array('shipped', 'partial'))), $numbered);
    $words = array();

    if ($untracked) {
        $words[] = ($numbered || ($shipping === 'partial'))
            ? lang('Part of this order has been shipped without a tracking number.')
            : lang('This order has been shipped without a tracking number.');
    }

    // Nothing more leaves for a cancelled order.
    if (($shipping === 'partial') && ($status !== 'cancelled')) {
        $words[] = lang('The rest of this order has not been shipped yet.');
    }

    if (!$words && !$numbered) {
        $words[] = lang('No parcel has been shipped for this order yet.');
    }

    return $words;
}

/**
 * A day as the page prints it: in the site's date order, on a translated page
 * in that language's own form.
 *
 * @param  int         $timestamp
 * @param  string|null $locale    the language's date format; pg_tr_locale()'s when null
 * @return string '' for none
 */
function pg_shipment_lookup_date_text($timestamp, $locale = null)
{
    if ((int) $timestamp <= 0) {
        return '';
    }

    if ($locale === null) {
        $locale = function_exists('pg_tr_locale') ? pg_tr_locale('date') : '';
    }

    $format = (string) $locale;

    if ($format === '') {
        $format = (defined('DATE_FORMAT') && (DATE_FORMAT == 'month_day')) ? 'n/j/Y' : 'j/n/Y';
    }

    return date($format, (int) $timestamp);
}

/**
 * The parcel list: one card per parcel, the number linked to the carrier's
 * page when one is known, with the lookup's words under it.
 *
 * @param  array    $parcels pg_shipment_lookup_parcels()
 * @param  string[] $words   pg_shipment_lookup_words()
 * @return string HTML
 */
function pg_shipment_lookup_result_html($parcels, array $words = array())
{
    $note = $words ? '<p class="pg-track-note">' . implode(' ', array_map('h', $words)) . '</p>' : '';

    if (!$parcels) {
        return $note;
    }

    $html = '<ul class="pg-track-list">';

    foreach ($parcels as $parcel) {
        $number = h($parcel['number']);

        if ($parcel['url'] !== '') {
            $number = '<a href="' . h($parcel['url']) . '" target="_blank" rel="noopener noreferrer">' . $number . '</a>';
        }

        $lines = array();
        $shipped = pg_shipment_lookup_date_text($parcel['shipped_at']);
        $delivered = pg_shipment_lookup_date_text($parcel['delivered_at']);
        // "Recorded" is the panel's word for a parcel the carrier has not
        // reported on yet; to the buyer it was shipped.
        $status = (($parcel['status'] === 'created') && ($shipped !== '')) ? lang('Shipped') : pg_shipment_status_label($parcel['status']);

        if ($shipped !== '') {
            $lines[] = h(lang('Shipped')) . ': ' . h($shipped);
        }

        if ($delivered !== '') {
            $lines[] = h(lang('Delivered')) . ': ' . h($delivered);
        }

        $html .= '<li>'
            . '<div class="pg-track-head"><strong>' . h(($parcel['carrier_name'] !== '') ? $parcel['carrier_name'] : lang('Carrier unknown')) . '</strong>'
            . '<span class="pg-track-status">' . h($status) . '</span></div>'
            . '<div>' . h(lang('Tracking number')) . ': ' . $number . '</div>'
            . ($lines ? '<div class="pg-track-dates">' . implode(' · ', $lines) . '</div>' : '')
            . '</li>';
    }

    return $html . '</ul>' . $note;
}

/**
 * The way back to the site: its name (the site title, else the host) and the
 * home page's address, the visitor's language's own when there is one.
 *
 * @param  string $title         the site title
 * @param  string $host          the site's host name
 * @param  string $path          the site's base path
 * @param  string $language_path the language's base path, '' in the site's own language
 * @return array  name, url
 */
function pg_shipment_lookup_home($title, $host, $path, $language_path)
{
    return array(
        'name' => pg_jsonld_site_name($title, $host),
        'url'  => ($language_path !== '') ? $language_path : $path,
    );
}

/**
 * The whole page: a link to the home page, the form, the values the visitor typed kept in it, and
 * above it the answer or the refusal. Standalone, like the legal document
 * page, so it works whatever the site's design holds.
 *
 * @param  string $number   as typed, shown back
 * @param  string $email    as typed, shown back
 * @param  string $answer   HTML of the answer, '' before a lookup
 * @param  string $language the page's language code
 * @param  array  $home     pg_shipment_lookup_home()
 * @param  string $after    HTML under the form, '' for none
 * @return string HTML
 */
function pg_shipment_lookup_page_html($number, $email, $answer, $language, $home, $after = '')
{
    $title = lang('Track Your Shipment');

    return '<!DOCTYPE html>
<html lang="' . h((string) $language) . '"' . pg_tr_dir_attr($language) . '>
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<title>' . h($title) . '</title>
<style>
body { margin: 0; padding: 1.5rem 1rem 3rem; background: #fff; color: #212529; font: 15px/1.6 system-ui, -apple-system, "Segoe UI", Roboto, Arial, sans-serif; }
main { max-width: 36rem; margin: 0 auto; }
h1 { font-size: 1.5rem; margin: 0 0 1rem; }
.pg-track-home { display: inline-block; margin: 0 0 1rem; color: inherit; font-weight: 600; overflow-wrap: anywhere; }
label { display: block; font-weight: 600; margin: .75rem 0 .25rem; }
input[type=text], input[type=email] { box-sizing: border-box; width: 100%; padding: .5rem .75rem; font: inherit; border: 1px solid #ced4da; border-radius: .375rem; }
button { margin-top: 1rem; padding: .5rem 1.25rem; font: inherit; color: #fff; background: #0d6efd; border: 0; border-radius: .375rem; cursor: pointer; }
.pg-track-note, .pg-track-list li { padding: 1rem; border: 1px solid #dee2e6; border-radius: .375rem; margin: 0 0 1rem; }
.pg-track-error { color: #842029; background: #f8d7da; border-color: #f5c2c7; }
.pg-track-list { list-style: none; margin: 0 0 1.5rem; padding: 0; }
.pg-track-head { display: flex; justify-content: space-between; gap: 1rem; }
.pg-track-status { color: #495057; }
.pg-track-dates { color: #495057; font-size: .9rem; }
.pg-track-withdraw { margin: 1.5rem 0 0; }
</style>
</head>
<body>
<main>
<a class="pg-track-home" href="' . h($home['url']) . '">' . h($home['name']) . '</a>
<h1>' . h($title) . '</h1>
' . $answer . '
<form method="post" action="">
' . get_token_field() . '
<label for="order_number">' . h(lang('Order Number')) . '</label>
<input type="text" id="order_number" name="order_number" value="' . h($number) . '" inputmode="numeric" autocomplete="off" required maxlength="40">
<label for="email_address">' . h(lang('Billing E-mail Address')) . '</label>
<input type="email" id="email_address" name="email_address" value="' . h($email) . '" autocomplete="email" required maxlength="100">
<button type="submit">' . h(lang('Track')) . '</button>
</form>
' . $after . '
</main>
</body>
</html>';
}
