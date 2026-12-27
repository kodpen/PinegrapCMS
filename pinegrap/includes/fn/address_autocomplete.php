<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Address autocomplete: suggestions for an address being typed, from a
 * provider account of the site, through the site's own endpoint
 * (address_suggest.php). No provider script and no key reaches the browser,
 * so the cookie notice has nothing to hold.
 *
 * A provider is a driver under includes/geo/autocomplete/<key>.php, listed in
 * pg_addr_providers(), with pg_addr_<key>_suggest() and, when its
 * suggestions carry no address yet (Google Places), pg_addr_<key>_fill().
 * Every driver answers one address shape (pg_addr_empty()); the boxes of a
 * form are filled from it by pg_addr_boxes(), which follows the
 * labels-by-country rule: a Turkish address writes its district (İlçe) into
 * the city box.
 *
 * The account is kept in connect_apps under 'addr_<key>', like the SMS
 * accounts: the key sealed with the site's key and never drawn back into the
 * form, the Photon host among the options, the card's switch as enabled. The
 * key or host is typed on the provider's page of Connections
 * (connections.php?service=<key>); the Address Autocomplete card of Site
 * Settings › Ecommerce keeps the switch and the provider. One provider is on
 * at a time. A provider that fails or is not set up gives no
 * suggestions; what the visitor typed always stays.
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
 * How many suggestions one answer has at most.
 */
define('PG_ADDR_SUGGESTIONS', 5);

/**
 * Requests one address (subject) may make per window: typing asks once per
 * pause, a pick once more.
 */
define('PG_ADDR_RATE_LIMIT', 60);
define('PG_ADDR_RATE_WINDOW', 60);

/**
 * The public Photon instance.
 */
define('PG_ADDR_PHOTON_HOST', 'https://photon.komoot.io');

/**
 * The providers, in the order the settings offer them.
 *
 * @return array key => label, file (under includes/geo/autocomplete/),
 *               needs_key, key_label, help (the card's line, HTML)
 */
function pg_addr_providers()
{
    return array(
        'google_places' => array(
            'label'     => 'Google Places',
            'file'      => 'google_places.php',
            'needs_key' => true,
            'key_label' => lang('API Key'),
            'help'      => lang(array(
                'string' => 'An API key of a {var:1} project with the Places API (New) enabled. Restrict the key to that API; it is used by this server only, so it needs no website restriction.',
                'vars'   => array('<a href="https://console.cloud.google.com/google/maps-apis/" target="_blank" rel="noopener">Google Cloud</a>'))),
        ),
        'mapbox' => array(
            'label'     => 'Mapbox',
            'file'      => 'mapbox.php',
            'needs_key' => true,
            'key_label' => lang('Access Token'),
            'help'      => lang(array(
                'string' => 'An access token of your {var:1} account. A secret token with no URL restriction is best: it is used by this server only.',
                'vars'   => array('<a href="https://account.mapbox.com/access-tokens/" target="_blank" rel="noopener">Mapbox</a>'))),
        ),
        'photon' => array(
            'label'     => 'Photon (OpenStreetMap)',
            'file'      => 'photon.php',
            'needs_key' => false,
            'key_label' => '',
            'help'      => lang(array(
                'string' => 'No account is needed. The public instance {var:1} is for light use; a busy store runs its own Photon server and enters its address here.',
                'vars'   => array('<a href="' . PG_ADDR_PHOTON_HOST . '" target="_blank" rel="noopener">photon.komoot.io</a>'))),
        ),
    );
}

/**
 * @param string $provider
 * @return array|null
 */
function pg_addr_provider_definition($provider)
{
    $providers = pg_addr_providers();

    return (is_string($provider) && isset($providers[$provider])) ? $providers[$provider] : null;
}

/**
 * The connect_apps key a provider's account is kept under.
 *
 * @param string $provider
 * @return string
 */
function pg_addr_app_key($provider)
{
    return 'addr_' . $provider;
}

/**
 * A provider's account on this site.
 *
 * @param string $provider
 * @return array key ('' when none or unreadable), key_stored, host, enabled,
 *               exists (a row is stored)
 */
function pg_addr_app($provider)
{
    $app = function_exists('pg_connect_app') ? pg_connect_app(pg_addr_app_key($provider)) : null;

    if (!is_array($app)) {
        return array('key' => '', 'key_stored' => false, 'host' => '', 'enabled' => false, 'exists' => false);
    }

    return array(
        'key'        => (string) $app['client_secret'],
        'key_stored' => (bool) $app['secret_stored'],
        'host'       => (isset($app['options']['host']) && is_string($app['options']['host'])) ? $app['options']['host'] : '',
        'enabled'    => (bool) $app['enabled'],
        'exists'     => true,
    );
}

/**
 * Whether an account has what a request needs.
 *
 * @param string $provider
 * @param array  $app pg_addr_app()
 * @return bool
 */
function pg_addr_app_complete($provider, $app)
{
    $definition = pg_addr_provider_definition($provider);

    return ($definition !== null) && (!$definition['needs_key'] || ($app['key'] !== ''));
}

/**
 * The provider suggestions come from: the first switched on with a complete
 * account.
 *
 * @return string '' when autocomplete is off
 */
function pg_addr_provider()
{
    foreach (array_keys(pg_addr_providers()) as $provider) {
        $app = pg_addr_app($provider);

        if ($app['enabled'] && pg_addr_app_complete($provider, $app)) {
            return $provider;
        }
    }

    return '';
}

/**
 * Whether the forms are to offer suggestions.
 *
 * @return bool
 */
function pg_addr_ready()
{
    return pg_addr_provider() !== '';
}

/**
 * Loads a provider's driver.
 *
 * @param string $provider
 * @return bool whether its suggest function is there
 */
function pg_addr_driver($provider)
{
    $definition = pg_addr_provider_definition($provider);

    if ($definition === null) {
        return false;
    }

    $file = PG_FUNCTIONS_DIR . '/includes/geo/autocomplete/' . $definition['file'];

    if (!function_exists('pg_addr_' . $provider . '_suggest') && is_file($file)) {
        require_once($file);
    }

    return function_exists('pg_addr_' . $provider . '_suggest');
}

/**
 * The empty address every driver fills.
 *
 * neighbourhood is a Turkish address's mahalle only; elsewhere it stays
 * empty and the sub-locality is the district.
 *
 * @return array street, street_2, city, neighbourhood, district, state,
 *               state_code, postcode, country (ISO code)
 */
function pg_addr_empty()
{
    return array(
        'street'        => '',
        'street_2'      => '',
        'city'          => '',
        'neighbourhood' => '',
        'district'      => '',
        'state'         => '',
        'state_code'    => '',
        'postcode'      => '',
        'country'       => '',
    );
}

/**
 * A provider's field as a trimmed string: '' when it is missing or not a
 * scalar, so one malformed field drops a value, not the whole answer.
 *
 * @param mixed $value
 * @return string
 */
function pg_addr_string($value)
{
    return is_scalar($value) ? trim((string) $value) : '';
}

/**
 * The first non-empty value.
 *
 * @param array $values
 * @return string
 */
function pg_addr_first($values)
{
    foreach ($values as $value) {
        if ((string) $value !== '') {
            return (string) $value;
        }
    }

    return '';
}

/**
 * The street line with its house number where that country writes it:
 * before the street in the English-speaking countries and France, after it
 * elsewhere ("Moda Caddesi 12", "Hauptstraße 5").
 *
 * @param string $street
 * @param string $number
 * @param string $country ISO code
 * @return string
 */
function pg_addr_street_line($street, $number, $country)
{
    $street = trim((string) $street);
    $number = trim((string) $number);

    if (($street === '') || ($number === '')) {
        return $street;
    }

    $number_first = array('US', 'CA', 'GB', 'IE', 'AU', 'NZ', 'FR', 'LU', 'IN', 'ZA', 'SG', 'MY', 'PH');

    return in_array(strtoupper((string) $country), $number_first, true) ? $number . ' ' . $street : $street . ' ' . $number;
}

/**
 * A provider's own suggestion line with the neighbourhood after the street,
 * so two streets of one name in one İlçe can be told apart; the line is
 * kept when it already names it.
 *
 * @param string $label
 * @param array $address pg_addr_empty() shape
 * @return string
 */
function pg_addr_label_with_neighbourhood($label, $address)
{
    $address = array_merge(pg_addr_empty(), $address);
    $label = trim((string) $label);
    $name = pg_addr_neighbourhood_name($address['neighbourhood']);
    $street = trim((string) $address['street']);

    if (($name === '') || (mb_strpos(pg_addr_fold($label), pg_addr_fold($name), 0, 'UTF-8') !== false)) {
        return $label;
    }

    if (($street !== '') && (strpos($label, $street . ',') === 0)) {
        return $street . ', ' . trim((string) $address['neighbourhood']) . substr($label, strlen($street));
    }

    return pg_addr_label($address);
}

/**
 * A neighbourhood's name without the word for neighbourhood each provider
 * spells its own way ("Caferağa Mahallesi", "Caferağa Mah.", "Caferağa Mh"),
 * so "Mah." is added once.
 *
 * @param string $name
 * @return string
 */
function pg_addr_neighbourhood_name($name)
{
    return trim((string) preg_replace('/\s+(mahalles[iİı]|mah\.?|mh\.?)\s*$/iu', '', trim((string) $name)));
}

/**
 * One line naming an address, for a suggestion list.
 *
 * @param array $address pg_addr_empty() shape
 * @return string
 */
function pg_addr_label($address)
{
    $parts = array();

    $address = array_merge(pg_addr_empty(), $address);

    foreach (array('street', 'neighbourhood', 'district', 'city', 'state', 'postcode', 'country') as $key) {
        $value = trim((string) $address[$key]);

        if (($value !== '') && !in_array($value, $parts, true)) {
            $parts[] = $value;
        }
    }

    return implode(', ', $parts);
}

/**
 * A place name as two spellings of it are compared: lower case, the Turkish
 * letters and the dotted and dotless i as plain Latin ones ("İstanbul" and
 * "Istanbul" are one name).
 *
 * @param string $name
 * @return string
 */
function pg_addr_fold($name)
{
    $name = strtr(trim((string) $name), array('İ' => 'i', 'I' => 'i', 'ı' => 'i', 'Â' => 'a', 'â' => 'a', 'Î' => 'i', 'î' => 'i', 'Û' => 'u', 'û' => 'u', 'Ç' => 'c', 'ç' => 'c', 'Ğ' => 'g', 'ğ' => 'g', 'Ö' => 'o', 'ö' => 'o', 'Ş' => 's', 'ş' => 's', 'Ü' => 'u', 'ü' => 'u'));

    return mb_strtolower($name, 'UTF-8');
}

/**
 * The boxes of an address form an address fills, by the labels-by-country
 * rule (commerce/address-labels-by-country.md): a Turkish address is asked
 * as İl in the state box and İlçe in the city box, so its district goes into
 * the city box; elsewhere the city does. The state pick list is matched by
 * the form's script, by state_code or by name.
 *
 * A Turkish neighbourhood (mahalle) goes before the street in Address 1
 * ("Caferağa Mah. Moda Caddesi 12"): not when the answer has no street, the
 * street already names it or it is the İlçe's own name. A line longer
 * than Address 1 holds (pg_address_line_length()) keeps the street and the
 * neighbourhood goes into Address 2 when the answer has none.
 *
 * @param array $address pg_addr_empty() shape
 * @return array address_1, address_2, city, state, state_code, zip_code,
 *               country
 */
function pg_addr_boxes($address)
{
    $address = array_merge(pg_addr_empty(), is_array($address) ? $address : array());
    $country = strtoupper((string) $address['country']);
    $city = (string) $address['city'];

    // Turkey: a district or city that is the province (Google's locality
    // "İstanbul", a Mapbox place that is the region) is no İlçe: no
    // province has a district of its own name. The box keeps what was typed.
    if ($country === 'TR') {
        $state = pg_addr_fold($address['state']);
        $district = (string) $address['district'];

        if (($state !== '') && (pg_addr_fold($district) === $state)) {
            $district = '';
        }

        $city = ($district !== '') ? $district : ((pg_addr_fold($city) === $state) ? '' : $city);
        $address['district'] = $district;
    }

    $address_1 = (string) $address['street'];
    $address_2 = (string) $address['street_2'];
    $name = ($country === 'TR') ? pg_addr_neighbourhood_name($address['neighbourhood']) : '';

    if (($name !== '') && (trim($address_1) !== '')
        && (mb_strpos(pg_addr_fold($address_1), pg_addr_fold($name), 0, 'UTF-8') === false)
        && !in_array(pg_addr_fold($name), array(pg_addr_fold($address['district']), pg_addr_fold($city)), true)) {
        $line = $name . ' Mah. ' . trim($address_1);

        if (mb_strlen($line, 'UTF-8') <= pg_address_line_length()) {
            $address_1 = $line;
        } elseif (trim($address_2) === '') {
            $address_2 = $name . ' Mah.';
        }
    }

    return array(
        'address_1'  => $address_1,
        'address_2'  => $address_2,
        'city'       => $city,
        'state'      => (string) $address['state'],
        'state_code' => (string) $address['state_code'],
        'zip_code'   => (string) $address['postcode'],
        'country'    => $country,
    );
}

/**
 * What was typed, as a provider is asked it: one line of valid UTF-8, at
 * most 200 characters.
 *
 * @param mixed $text
 * @return string '' when it is too short to ask about (under 3 characters)
 */
function pg_addr_text($text)
{
    if (!is_string($text) || !mb_check_encoding($text, 'UTF-8')) {
        return '';
    }

    $text = trim((string) preg_replace('/[\x00-\x1F\x7F\s]+/u', ' ', $text));
    $text = mb_substr($text, 0, 200, 'UTF-8');

    return (pg_search_text_length($text) < 3) ? '' : $text;
}

/**
 * A country filter as posted: a two-letter code, '' for none.
 *
 * @param mixed $country
 * @return string upper case
 */
function pg_addr_country($country)
{
    return (is_string($country) && preg_match('/^[A-Za-z]{2}$/D', trim($country))) ? strtoupper(trim($country)) : '';
}

/**
 * A language as posted: a two-letter code, English when it is not one.
 *
 * @param mixed $lang
 * @return string lower case
 */
function pg_addr_lang($lang)
{
    return (is_string($lang) && preg_match('/^([A-Za-z]{2})([_-][A-Za-z]{2})?$/D', trim($lang), $match)) ? strtolower($match[1]) : 'en';
}

/**
 * Calls a provider and decodes its JSON answer. Short timeouts: a visitor
 * is typing and waits on it.
 *
 * @param string $method
 * @param string $url
 * @param array  $options pg_curl_run() options (headers, body)
 * @return array ok, error, refused (the provider refused the key), status,
 *               data
 */
function pg_addr_http($method, $url, $options)
{
    $answer = pg_curl_run($method, $url, $options + array('timeout' => 5, 'connect_timeout' => 3, 'cap' => 524288));

    return pg_addr_http_answer($answer);
}

/**
 * A pg_curl_run() answer as pg_addr_http() returns it.
 *
 * @param array $answer
 * @return array ok, error, refused, status, data
 */
function pg_addr_http_answer($answer)
{
    $status = (int) $answer['status'];
    $data = json_decode((string) $answer['body'], true);

    if ($answer['ok'] && is_array($data)) {
        return array('ok' => true, 'error' => '', 'refused' => false, 'status' => $status, 'data' => $data);
    }

    $error = '';

    // Google: {"error": {"message": …}}; Mapbox: {"message": …}.
    if (is_array($data)) {
        if (isset($data['error']['message']) && is_string($data['error']['message'])) {
            $error = $data['error']['message'];
        } elseif (isset($data['message']) && is_string($data['message'])) {
            $error = $data['message'];
        }
    }

    if ($error === '') {
        $error = ($status > 0) ? 'HTTP ' . $status : (((string) $answer['error'] !== '') ? (string) $answer['error'] : 'No answer.');
    }

    return array(
        'ok'      => false,
        'error'   => mb_substr($error, 0, 300, 'UTF-8'),
        'refused' => in_array($status, array(401, 403), true),
        'status'  => $status,
        'data'    => null,
    );
}

/**
 * The visitor's suggestion store in the session: the provider's session
 * token and the suggestions given, by id. Kept small: a new list replaces
 * the old one.
 *
 * @return array token, provider, items (id => address or null), asked (when
 *               the list was asked for, 0 for none)
 */
function pg_addr_session()
{
    $store = (isset($_SESSION['software']['address_suggest']) && is_array($_SESSION['software']['address_suggest']))
        ? $_SESSION['software']['address_suggest']
        : array();

    return array(
        'token'    => (isset($store['token']) && is_string($store['token'])) ? $store['token'] : '',
        'provider' => (isset($store['provider']) && is_string($store['provider'])) ? $store['provider'] : '',
        'items'    => (isset($store['items']) && is_array($store['items'])) ? $store['items'] : array(),
        'asked'    => (isset($store['asked']) && is_numeric($store['asked'])) ? (float) $store['asked'] : 0.0,
    );
}

/**
 * The suggestion store the session keeps after a request that let the session
 * go while the provider was asked. Another request of the same visitor may
 * have written a list meanwhile: the one asked for last stays. Pure.
 *
 * @param array $stored the session's store now
 * @param array $before the store this request started with
 * @param array $after  the store it ends with, empty after a pick
 * @return array empty for no store
 */
function pg_addr_store_settle($stored, $before, $after)
{
    if ($after === $before) {
        return $stored;
    }

    $asked = function ($store) {
        return (isset($store['asked']) && is_numeric($store['asked'])) ? (float) $store['asked'] : 0.0;
    };

    return ($asked($stored) > $asked($after ? $after : $before)) ? $stored : $after;
}

/**
 * Writes the suggestion store back into the session address_suggest.php let
 * go with pg_session_release() before it asked the provider.
 *
 * @param array|null $held pg_session_release()
 */
function pg_addr_session_settle($held)
{
    if (!is_array($held) || (session_status() !== PHP_SESSION_NONE) || headers_sent()) {
        return;
    }

    $read = function ($session) {
        return (isset($session['software']['address_suggest']) && is_array($session['software']['address_suggest'])) ? $session['software']['address_suggest'] : array();
    };

    $before = $read($held);
    $after = $read($_SESSION);

    if (($after === $before) || !@pg_session_install_open()) {
        return;
    }

    $kept = pg_addr_store_settle($read($_SESSION), $before, $after);

    if ($kept) {
        $_SESSION['software']['address_suggest'] = $kept;
    } else {
        unset($_SESSION['software']['address_suggest']);
    }

    session_write_close();
}

/**
 * A provider session token (a version 4 UUID, as Google asks for).
 *
 * @return string
 */
function pg_addr_session_token()
{
    $bytes = random_bytes(16);
    $bytes[6] = chr((ord($bytes[6]) & 0x0f) | 0x40);
    $bytes[8] = chr((ord($bytes[8]) & 0x3f) | 0x80);

    return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($bytes), 4));
}

/**
 * Gives each suggestion the id the browser sends back and the store the
 * session keeps: the place id where the provider fills later, a random one
 * where the address is already there.
 *
 * @param array $items a driver's items
 * @return array items (id, label) for the browser, store (id => address or
 *               null)
 */
function pg_addr_items_split($items)
{
    $public = array();
    $store = array();

    foreach (array_slice($items, 0, PG_ADDR_SUGGESTIONS) as $item) {
        $id = ($item['id'] !== '') ? (string) $item['id'] : 'a' . bin2hex(random_bytes(8));

        $public[] = array('id' => $id, 'label' => (string) $item['label']);
        $store[$id] = is_array($item['address']) ? $item['address'] : null;
    }

    return array('items' => $public, 'store' => $store);
}

/**
 * Suggestions for an address being typed, from the site's provider. The
 * suggestions are kept in the session for pg_addr_fill().
 *
 * @param string $text    raw
 * @param string $country raw
 * @param string $lang    raw
 * @param string $through a provider to ask even while it is not the one on
 *                        (its page's "Save and try"); '' for the site's
 * @return array ok, error, items (id, label)
 */
function pg_addr_suggest($text, $country, $lang, $through = '')
{
    $provider = pg_addr_provider();
    $text = pg_addr_text($text);

    if ($through !== '') {
        $provider = pg_addr_app_complete($through, pg_addr_app($through)) ? $through : '';
    }

    if (($provider === '') || ($text === '') || !pg_addr_driver($provider)) {
        return array('ok' => ($provider !== ''), 'error' => '', 'items' => array());
    }

    $asked = microtime(true);
    $session = pg_addr_session();

    if (($session['token'] === '') || ($session['provider'] !== $provider)) {
        $session['token'] = pg_addr_session_token();
    }

    $answer = call_user_func('pg_addr_' . $provider . '_suggest', $text, pg_addr_country($country), pg_addr_lang($lang), pg_addr_app($provider), $session['token']);

    if (!$answer['ok']) {
        return array('ok' => false, 'error' => $answer['error'], 'items' => array());
    }

    $split = pg_addr_items_split($answer['items']);

    $_SESSION['software']['address_suggest'] = array(
        'token'    => $session['token'],
        'provider' => $provider,
        'items'    => $split['store'],
        'asked'    => $asked,
    );

    return array('ok' => true, 'error' => '', 'items' => $split['items']);
}

/**
 * The boxes a picked suggestion fills. Only a suggestion this session was
 * given can be picked, so nobody can spend the site's provider calls on
 * places of their own choosing. A pick ends the provider session.
 *
 * @param string $id
 * @param string $lang raw
 * @return array ok, error, boxes (pg_addr_boxes()) or null
 */
function pg_addr_fill($id, $lang)
{
    $session = pg_addr_session();
    $id = is_string($id) ? $id : '';

    if (($id === '') || !array_key_exists($id, $session['items'])) {
        return array('ok' => false, 'error' => 'Unknown suggestion.', 'boxes' => null);
    }

    $address = $session['items'][$id];

    if (!is_array($address)) {
        $provider = $session['provider'];

        if (($provider !== pg_addr_provider()) || !pg_addr_driver($provider) || !function_exists('pg_addr_' . $provider . '_fill')) {
            return array('ok' => false, 'error' => 'Unknown suggestion.', 'boxes' => null);
        }

        $answer = call_user_func('pg_addr_' . $provider . '_fill', $id, pg_addr_lang($lang), pg_addr_app($provider), $session['token']);

        if (!$answer['ok']) {
            return array('ok' => false, 'error' => $answer['error'], 'boxes' => null);
        }

        $address = $answer['address'];
    }

    unset($_SESSION['software']['address_suggest']);

    return array('ok' => true, 'error' => '', 'boxes' => pg_addr_boxes($address));
}

/**
 * Whether one address has asked too often in the window. Counted per
 * address with the firewall's counters, which work with the firewall off.
 *
 * @return bool
 */
function pg_addr_throttled()
{
    if (!function_exists('waf_rate_exceeded') || !function_exists('waf_client_ip') || !function_exists('waf_ip_subject')) {
        return false;
    }

    $ip = (string) waf_client_ip();

    if (($ip === '') || (function_exists('waf_ip_is_counted') && !waf_ip_is_counted($ip))) {
        return false;
    }

    $exceeded = waf_rate_exceeded(waf_ip_subject($ip), 'addr_suggest', PG_ADDR_RATE_LIMIT, PG_ADDR_RATE_WINDOW);

    if (function_exists('waf_rate_sweep') && (mt_rand(1, 100) === 1)) {
        waf_rate_sweep();
    }

    if (!$exceeded) {
        return false;
    }

    if (function_exists('waf_log_event') && isset(db::$con) && db::$con) {
        waf_log_event('rate', 'rate-address-suggest', 'rate', 5, 'address_suggest.php', PG_ADDR_RATE_LIMIT . '/' . (int) round(PG_ADDR_RATE_WINDOW / 60) . 'min');
    }

    if (function_exists('waf_text_log')) {
        waf_text_log('DENY', $ip, array('status' => 429, 'rule' => 'rate-address-suggest'));
    }

    return true;
}


/* ---------------------------------------------------------------------------
   The form hook
   --------------------------------------------------------------------------- */

/**
 * The street box's suggestion list for every address form on the page,
 * printed once with pg_ship_to_district_script(), which each address form
 * already prints (checkout, the account's profile and address book, billing,
 * the panel's verified address form). '' while no provider is on.
 *
 * The script finds the street box of a form by its name, `<prefix>address_1`
 * (shipping_, billing_, business_, shipping_<recipient>_ or none), and the
 * other boxes by the same prefix: address_2, city, zip_code, country and
 * state, or state_id (the panel's verified form, whose pick list holds ids).
 * It asks address_suggest.php with the form's own token, so the page carries
 * nothing of the visitor's session and stays cacheable.
 *
 * A pick fills the boxes pg_addr_boxes() answers (a Turkish address: the
 * İlçe in the city box): the country first, with a change event, so the
 * labels and the state pick list follow it; then the state, matched by
 * name (either one of a state named in two scripts), then by value (state_code; never on the panel's list of state ids,
 * where a provider's code such as Mapbox's "34" for İstanbul is another
 * state's id); a state the list does not hold empties the list, so the
 * state of an address picked before is not kept; a box the answer leaves
 * empty keeps what
 * was typed, and the second address line is filled only while it is empty.
 * A value longer than its box's maxlength is cut as the box would cut it:
 * set by a script it would be posted whole and cut by the column on save,
 * unseen.
 * An address the browser fills in by itself asks for nothing: its input
 * event is trusted too, but carries no inputType (Firefox:
 * insertReplacementText), and the list would open over the filled boxes.
 * The list is an ARIA combobox: arrow keys, Enter, Escape. It is as wide as
 * the box itself, not as its padded column, and the mouse moves the same
 * mark as the arrow keys.
 *
 * @return string
 */
function pg_addr_suggest_script()
{
    static $done = false;

    if ($done || !pg_addr_ready()) {
        return '';
    }

    $done = true;

    $config = str_replace('</', '<\/', encode_json(array(
        'url'   => PATH . SOFTWARE_DIRECTORY . '/address_suggest.php',
        'label' => lang('Address suggestions'),
    )));

    return '<script>(function(){var C=' . $config . ';' . <<<'JS'
var seq=0,n=0;
function post(f,data,done){var t=f.elements.token;if(!t)return;data.token=t.value;
var b=new URLSearchParams();Object.keys(data).forEach(function(k){b.append(k,data[k]);});
fetch(C.url,{method:"POST",body:b,credentials:"same-origin",headers:{"X-Requested-With":"XMLHttpRequest"}})
.then(function(r){return r.ok?r.json():null;}).then(function(j){if(j&&j.ok)done(j);}).catch(function(){});}
function norm(s){return String(s||"").replace(/[İIı]/g,"i").normalize("NFD").replace(/[̀-ͯ]/g,"").toLowerCase().trim();}
function fire(el,type){el.dispatchEvent(new Event(type,{bubbles:true}));}
function typed(ev){return ev.isTrusted&&!!ev.inputType&&ev.inputType!=="insertReplacementText";}
function put(el,v,onlyEmpty){if(!el||!el.tagName||v===""||(onlyEmpty&&el.value!==""))return;v=String(v);if(el.maxLength>0&&v.length>el.maxLength)v=v.slice(0,el.maxLength).replace(/\s+$/,"");el.value=v;fire(el,"input");fire(el,"change");}
function named(t,m){var p=/^([^A-Za-z]+) \((.+)\)$/.exec(t);return norm(t)===m||(!!p&&(norm(p[1])===m||norm(p[2])===m));}
function pick(sel,code,name){var i,k,o,c=norm(code),m=norm(name);
for(k=0;k<2;k++)for(i=0;i<sel.options.length;i++){o=sel.options[i];if(o.value!==""&&(k?(c&&norm(o.value)===c):(m&&named(o.text,m)))){sel.value=o.value;return true;}}return false;}
function fill(f,p,b){var e=f.elements,c=e[p+"country"];
if(c&&c.tagName==="SELECT"&&b.country){var was=c.value;if(pick(c,b.country,"")&&c.value!==was)fire(c,"change");}
put(e[p+"address_1"],b.address_1);put(e[p+"address_2"],b.address_2,true);put(e[p+"city"],b.city);put(e[p+"zip_code"],b.zip_code);
var ids=!e[p+"state"],s=e[p+"state"]||e[p+"state_id"];if(s&&!s.tagName&&s.length){s=Array.prototype.filter.call(s,function(x){return !x.hidden;})[0];}
if(!s)return;if(s.tagName==="SELECT"){if(pick(s,ids?"":b.state_code,b.state))fire(s,"change");else if((b.state||b.state_code)&&s.value!==""){s.value="";fire(s,"change");}}else put(s,b.state);}
function hook(inp){if(inp.getAttribute("data-pg-addr-hooked"))return;var f=inp.form,m=/^(.*)address_1$/.exec(inp.name);if(!f||!m)return;
inp.setAttribute("data-pg-addr-hooked","1");var p=m[1],id="pg-addr-list-"+(++n),list=document.createElement("ul"),items=[],act=-1,timer=0;
list.id=id;list.setAttribute("role","listbox");list.setAttribute("aria-label",C.label);list.hidden=true;
list.style.cssText="position:absolute;z-index:1050;box-sizing:border-box;margin:2px 0 0;padding:4px 0;list-style:none;max-height:16rem;overflow:auto;background:var(--bs-body-bg,#fff);color:var(--bs-body-color,inherit);border:1px solid var(--bs-border-color,#ccc);border-radius:.375rem;box-shadow:0 .5rem 1rem rgba(0,0,0,.15)";
var wrap=inp.parentNode;if(getComputedStyle(wrap).position==="static")wrap.style.position="relative";inp.insertAdjacentElement("afterend",list);
inp.setAttribute("role","combobox");inp.setAttribute("aria-autocomplete","list");inp.setAttribute("aria-expanded","false");inp.setAttribute("aria-controls",id);
function close(){list.hidden=true;act=-1;inp.setAttribute("aria-expanded","false");inp.removeAttribute("aria-activedescendant");}
function mark(i){act=i;Array.prototype.forEach.call(list.children,function(li,k){li.setAttribute("aria-selected",k===i?"true":"false");li.style.background=k===i?"var(--bs-secondary-bg,#e9ecef)":"";});
if(i>=0){inp.setAttribute("aria-activedescendant",list.children[i].id);list.children[i].scrollIntoView({block:"nearest"});}else inp.removeAttribute("aria-activedescendant");}
function show(s){items=s;list.innerHTML="";if(!s.length){close();return;}
s.forEach(function(it,k){var li=document.createElement("li");li.id=id+"-"+k;li.setAttribute("role","option");li.textContent=it.label;li.style.cssText="padding:.375rem .75rem;cursor:pointer";
li.addEventListener("mousemove",function(){if(act!==k)mark(k);});li.addEventListener("mousedown",function(ev){ev.preventDefault();choose(k);});list.appendChild(li);});
list.style.left=inp.offsetLeft+"px";list.style.width=inp.offsetWidth+"px";list.hidden=false;inp.setAttribute("aria-expanded","true");mark(-1);}
function choose(k){var it=items[k];clearTimeout(timer);++seq;close();if(!it)return;
post(f,{action:"fill",id:it.id,lang:document.documentElement.lang||""},function(j){if(j.boxes)fill(f,p,j.boxes);});}
inp.addEventListener("input",function(ev){if(!typed(ev)){if(ev.isTrusted){clearTimeout(timer);++seq;close();}return;}clearTimeout(timer);var q=inp.value.trim();if(q.length+(q.match(/[\u0E00-\u0E7F\u3041-\u30FA\u3400-\u9FFF\uAC00-\uD7A3]/g)||[]).length<3){++seq;close();return;}
timer=setTimeout(function(){var my=++seq,c=f.elements[p+"country"],cv=(c&&c.value&&/^[A-Za-z]{2}$/.test(c.value))?c.value:"";
post(f,{action:"suggest",q:q,country:cv,lang:document.documentElement.lang||""},function(j){if(my===seq&&document.activeElement===inp)show(j.suggestions||[]);});},300);});
inp.addEventListener("keydown",function(ev){if(list.hidden||ev.isComposing||ev.keyCode===229)return;var len=list.children.length;
if(ev.key==="ArrowDown"){ev.preventDefault();mark((act+1)%len);}else if(ev.key==="ArrowUp"){ev.preventDefault();mark(act<=0?len-1:act-1);}
else if(ev.key==="Enter"&&act>=0){ev.preventDefault();choose(act);}else if(ev.key==="Escape"){close();}});
inp.addEventListener("blur",function(){setTimeout(close,150);});}
function all(){document.querySelectorAll("form input[name$=address_1]").forEach(function(i){if(i.type==="text"||i.type==="search"||!i.type)hook(i);});}
if(document.readyState==="loading")document.addEventListener("DOMContentLoaded",all);else all();
JS
        . '})();</script>';
}


/* ---------------------------------------------------------------------------
   Settings › Ecommerce › Address Autocomplete: the switch and the provider
   --------------------------------------------------------------------------- */

/**
 * Why no account can be kept now, '' when one can.
 *
 * @return string
 */
function pg_addr_settings_refusal()
{
    if (!function_exists('pg_connect_schema_ready') || !pg_connect_schema_ready()) {
        return lang('Address autocomplete needs the database upgrade of this version.');
    }

    if (!pg_connect_can_seal()) {
        return lang('Address autocomplete needs the site\'s encryption key, which is not set.');
    }

    return '';
}

/**
 * The provider the card shows: the one on, otherwise the first with a
 * stored account, otherwise the first.
 *
 * @return string
 */
function pg_addr_settings_provider()
{
    $active = pg_addr_provider();

    if ($active !== '') {
        return $active;
    }

    foreach (array_keys(pg_addr_providers()) as $provider) {
        $app = pg_addr_app($provider);

        if ($app['enabled'] || $app['key_stored'] || ($app['host'] !== '')) {
            return $provider;
        }
    }

    $providers = array_keys(pg_addr_providers());

    return $providers[0];
}

/**
 * The address of a provider's page on Connections, where its key or server
 * is kept, returning to the Address Autocomplete card.
 *
 * @param string $provider
 * @return string
 */
function pg_addr_connections_url($provider)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/connections_screen.php');

    return (defined('PATH') ? PATH : '') . (defined('SOFTWARE_DIRECTORY') ? SOFTWARE_DIRECTORY : '')
        . '/' . pg_connections_lead_url((string) $provider, 'commerce', 'pgset-address-autocomplete');
}

/**
 * One provider's connection on the card: its state and the way to its page
 * on Connections. A provider is connected when a request has what it needs
 * (Photon always: it needs no account); only then can the card's switch
 * turn it on. Pure.
 *
 * @param string $provider
 * @param array  $definition pg_addr_providers() entry
 * @param array  $app        pg_addr_app()
 * @param bool   $shown      the select names it
 * @return string HTML
 */
function pg_addr_settings_connection_html($provider, $definition, $app, $shown)
{
    $connected = pg_addr_app_complete($provider, $app);

    if (!$definition['needs_key']) {
        $line = lang('No account is needed. A server of the store\'s own is entered on its page of Connections.');
    } elseif ($connected) {
        $line = lang('The key is kept on the provider\'s page of Connections.');
    } elseif ($app['key_stored']) {
        $line = lang('The stored key cannot be read with this site\'s encryption key. Enter it again on the provider\'s page of Connections.');
    } else {
        $line = lang('This provider is not connected, so address autocomplete cannot be switched on with it. Connect it on its page of Connections.');
    }

    return '
                                        <div class="col-12" id="pgsub-addr-' . h($provider) . '-connection" data-addr-provider="' . h($provider) . '" data-addr-connected="' . ($connected ? '1' : '0') . '"' . ($shown ? '' : ' hidden') . '>
                                            <div class="d-flex flex-column align-items-start gap-2">
                                                <div class="d-flex flex-wrap align-items-center gap-3"><span class="fw-semibold">' . h(lang(array('string' => '{var:1} connection', 'vars' => $definition['label']))) . '</span>' . ($connected
                                                    ? '<span class="pg-pill pg-tone-teal">' . h(lang('Connected')) . '</span>'
                                                    : '<span class="pg-pill pg-tone-gray">' . h(lang('Not connected')) . '</span>') . '</div>
                                                <div class="form-text mt-0">' . h($line) . '</div>
                                                <a class="pg-button pg-button-quiet pg-button-sm" href="' . h(pg_addr_connections_url($provider)) . '">' . h($connected ? lang('Manage in Connections') : lang('Connect in Connections')) . '</a>
                                            </div>
                                        </div>';
}

/**
 * The card's fields: the switch, the provider and its connection. No key:
 * each provider's is kept on its page of Connections. The switch cannot be
 * turned on while the chosen provider is not connected
 * (pg_addr_settings_script()).
 *
 * @return string HTML
 */
function pg_addr_settings_fields()
{
    $shown = pg_addr_settings_provider();
    $apps = array();

    foreach (array_keys(pg_addr_providers()) as $provider) {
        $apps[$provider] = pg_addr_app($provider);
    }

    $enabled = $apps[$shown]['enabled'];
    $connected = pg_addr_app_complete($shown, $apps[$shown]);
    $options = '';

    foreach (pg_addr_providers() as $key => $definition) {
        $options .= '<option value="' . h($key) . '"' . (($key === $shown) ? ' selected="selected"' : '') . '>' . h($definition['label']) . '</option>';
    }

    $html = '
                    <div class="col-12" id="addr_enabled_cell">
                        <div class="d-flex align-items-center gap-5">
                            <input type="checkbox" class="pg-switch" name="addr_enabled" id="addr_enabled" data-pg-feedback-in="addr_enabled_cell" value="1"' . ($enabled ? ' checked="checked"' : '') . ((!$enabled && !$connected) ? ' disabled="disabled"' : '') . ' aria-describedby="addr_enabled_help"/>
                            <label class="pg-text-2" for="addr_enabled">' . lang('Suggest addresses as they are typed') . '</label>
                        </div>
                        <p class="pg-field-help pg-text-meta fg-secondary mb-0" id="addr_enabled_help">' . lang('Checkout, the address book and the panel\'s address forms list matching addresses; a pick fills the other boxes.') . '</p>
                    </div>';

    if ($enabled && !$connected) {
        $html .= '
                                        <div class="col-12"><div class="alert theme-warning mb-0 py-3">' . h(lang('Address autocomplete is switched on but gives no suggestions until the provider is connected in Connections.')) . '</div></div>';
    }

    $html .= '
                                        <div class="pg-f-md">
                                            <label for="addr_provider" class="form-label">' . lang('Provider') . '</label>
                                            <select name="addr_provider" id="addr_provider" class="form-control">' . $options . '</select>
                                        </div>';

    foreach (pg_addr_providers() as $key => $definition) {
        $html .= pg_addr_settings_connection_html($key, $definition, $apps[$key], $key === $shown);
    }

    return $html;
}

/**
 * The card's script: shows the connection of the provider the select names
 * and hides the others; the switch cannot be turned on while that provider
 * is not connected, and one that is on can always be turned off.
 *
 * @return string
 */
function pg_addr_settings_script()
{
    return '
    <script>
        (function () {
            var select = document.getElementById("addr_provider");
            var toggle = document.getElementById("addr_enabled");

            if (!select) {
                return;
            }

            function sync() {
                var connected = false;

                Array.prototype.forEach.call(document.querySelectorAll("[data-addr-provider]"), function (pane) {
                    var chosen = pane.getAttribute("data-addr-provider") === select.value;

                    pane.hidden = !chosen;

                    if (chosen) {
                        connected = pane.getAttribute("data-addr-connected") === "1";
                    }
                });

                if (toggle) {
                    toggle.disabled = !connected && !toggle.checked;
                }
            }

            select.addEventListener("change", sync);

            if (toggle) {
                toggle.addEventListener("change", sync);
            }

            sync();
        })();
    </script>';
}

/**
 * One posted value as a trimmed string.
 *
 * @param array  $post
 * @param string $name
 * @return string
 */
function pg_addr_post($post, $name)
{
    return (isset($post[$name]) && is_scalar($post[$name])) ? trim((string) $post[$name]) : '';
}

/**
 * What a post of the card asks for: the switch and the provider, from the
 * post and the stored accounts alone. No key or host is written here; each
 * is kept on its provider's page of Connections.
 *
 * Only a change is written, so a store whose autocomplete is on keeps it on
 * whatever else the Ecommerce pane saves.
 *
 * @param array  $post
 * @param array  $apps    provider key => pg_addr_app(), every provider
 * @param string $refusal pg_addr_settings_refusal()
 * @return array|null null when the post has no card; else provider, enabled,
 *                    action ('none' or 'switch'), create (the provider is
 *                    switched on with no row stored: Photon), marks
 *                    (field => sentence)
 */
function pg_addr_settings_decide($post, $apps, $refusal)
{
    if (!isset($post['addr_provider'])) {
        return null;
    }

    $provider = pg_addr_post($post, 'addr_provider');
    $definition = pg_addr_provider_definition($provider);

    if (($definition === null) || !isset($apps[$provider])) {
        return null;
    }

    $decision = array(
        'provider' => $provider,
        'enabled'  => (pg_addr_post($post, 'addr_enabled') === '1'),
        'action'   => 'none',
        'create'   => false,
        'marks'    => array(),
    );

    $others_on = false;

    foreach ($apps as $key => $app) {
        if (($key !== $provider) && !empty($app['enabled'])) {
            $others_on = true;
        }
    }

    if (!$decision['enabled']) {
        if (!empty($apps[$provider]['enabled']) || $others_on) {
            $decision['action'] = 'switch';
        }

        return $decision;
    }

    if (!empty($apps[$provider]['enabled']) && !$others_on) {
        return $decision;
    }

    if (!pg_addr_app_complete($provider, $apps[$provider])) {
        $decision['marks']['addr_enabled'] = lang(array(
            'string' => '{var:1} is not connected. Connect it in Connections, then switch address autocomplete on.',
            'vars'   => array($definition['label'])));

        return $decision;
    }

    $decision['action'] = 'switch';
    $decision['create'] = empty($apps[$provider]['exists']);

    if ($decision['create'] && ($refusal !== '')) {
        $decision['marks']['addr_enabled'] = $refusal;
    }

    return $decision;
}

/**
 * Decides the card's post and marks what it refuses. Runs before the
 * Ecommerce screen writes anything.
 *
 * @param array    $post
 * @param liveform $liveform
 * @return array|null pg_addr_settings_decide()
 */
function pg_addr_settings_check($post, $liveform)
{
    if (!isset($post['addr_provider'])) {
        return null;
    }

    $apps = array();

    foreach (array_keys(pg_addr_providers()) as $provider) {
        $apps[$provider] = pg_addr_app($provider);
    }

    $decision = pg_addr_settings_decide($post, $apps, pg_addr_settings_refusal());

    if ($decision !== null) {
        foreach ($decision['marks'] as $field => $sentence) {
            $liveform->mark_error($field, h($sentence));
        }
    }

    return $decision;
}

/**
 * Writes the card's switch: the chosen provider on, every other one off.
 * Only the switch is written; every stored key and host stays.
 *
 * @param array|null $decision pg_addr_settings_check()
 * @param int        $user_id
 * @param liveform   $liveform
 */
function pg_addr_settings_save($decision, $user_id, $liveform)
{
    if (!is_array($decision) || $decision['marks'] || ($decision['action'] !== 'switch')) {
        return;
    }

    if ($decision['create'] && !pg_connect_app_save(pg_addr_app_key($decision['provider']), '', '', array(), true, $user_id)) {
        $liveform->add_warning(h(pg_addr_settings_refusal()));
        return;
    }

    foreach (array_keys(pg_addr_providers()) as $provider) {
        $on = ($decision['enabled'] && ($provider === $decision['provider'])) ? 1 : 0;

        db("UPDATE connect_apps
            SET
                enabled = '" . $on . "',
                updated_user_id = '" . (int) $user_id . "',
                updated_timestamp = UNIX_TIMESTAMP()
            WHERE
                provider = '" . e(pg_addr_app_key($provider)) . "'
                AND enabled <> '" . $on . "'");
    }

    unset($_SESSION['software']['address_suggest']);
}

/* ---------------------------------------------------------------------------
   Connections › the provider's page: its key or server
   --------------------------------------------------------------------------- */

/**
 * The fields of a provider's page: its help line, its key (never drawn
 * back) or Photon's server, the test address, Save and Save and try.
 *
 * @param string $provider
 * @param bool   $can_keep an account can be kept (pg_addr_settings_refusal())
 * @return string HTML
 */
function pg_addr_page_fields($provider, $can_keep)
{
    $definition = pg_addr_provider_definition($provider);
    $app = pg_addr_app($provider);

    $html = '
				<p class="pg-text-meta mb-0">' . $definition['help'] . '</p>';

    if ($definition['needs_key']) {
        // "Stored" only for a key this site can still read.
        $placeholder = ($app['key'] !== '') ? ' placeholder="' . h(lang('Stored. Leave empty to keep it.')) . '"' : '';

        $html .= '
				<div>
					<label class="pg-field-label" for="addr_' . h($provider) . '_key">' . h($definition['key_label']) . '</label>
					<input type="password" class="pg-input font-monospace" id="addr_' . h($provider) . '_key" name="addr_' . h($provider) . '_key" value="" maxlength="500" autocomplete="new-password" spellcheck="false"' . $placeholder . '>
				</div>';
    } else {
        $html .= '
				<div>
					<label class="pg-field-label" for="addr_' . h($provider) . '_host">' . h(lang('Server Address')) . '</label>
					<input type="url" class="pg-input" id="addr_' . h($provider) . '_host" name="addr_' . h($provider) . '_host" value="' . h($app['host']) . '" maxlength="255" autocomplete="off" spellcheck="false" placeholder="' . h(PG_ADDR_PHOTON_HOST) . '">
				</div>';
    }

    $html .= '
				<div>
					<label class="pg-field-label" for="addr_test_text">' . h(lang('Test Address')) . '</label>
					<input type="text" class="pg-input" id="addr_test_text" name="addr_test_text" value="" maxlength="200" autocomplete="off">
					<div class="pg-field-help">' . h(lang('Part of an address, as a visitor would start typing it, for Save and try. The provider may charge the request.')) . '</div>
				</div>
				<div class="d-flex flex-wrap align-items-center gap-3">
					<button type="submit" class="pg-button pg-button-sm pg-button-fill"' . ($can_keep ? '' : ' disabled') . '>' . h(lang('Save')) . '</button>
					<button type="submit" name="submit_try" value="1" class="pg-button pg-button-sm pg-button-quiet"' . ($can_keep ? '' : ' disabled') . '>' . h(lang('Save and try')) . '</button>
				</div>';

    return $html;
}

/**
 * What a post of a provider's page asks for, from the post and the stored
 * account alone. The stored switch is kept: the page never turns
 * autocomplete on or off.
 *
 * @param string $provider
 * @param array  $post
 * @param array  $app     pg_addr_app()
 * @param string $refusal pg_addr_settings_refusal()
 * @return array|null null for no provider; else key (as typed, '' keeps the
 *                    stored one), host, changed, test (text to try with, ''
 *                    for none), marks (field => sentence)
 */
function pg_addr_page_decide($provider, $post, $app, $refusal)
{
    $definition = pg_addr_provider_definition($provider);

    if ($definition === null) {
        return null;
    }

    $key_field = 'addr_' . $provider . '_key';
    $host_field = 'addr_' . $provider . '_host';
    $try = (pg_addr_post($post, 'submit_try') === '1');

    $decision = array(
        'key'     => $definition['needs_key'] ? pg_addr_post($post, $key_field) : '',
        'host'    => $definition['needs_key'] ? '' : rtrim(pg_addr_post($post, $host_field), '/'),
        'changed' => false,
        'test'    => $try ? pg_addr_text(pg_addr_post($post, 'addr_test_text')) : '',
        'marks'   => array(),
    );

    if (($decision['host'] !== '') && !pg_addr_photon_host_valid($decision['host'])) {
        $decision['marks'][$host_field] = lang('Enter the server\'s address starting with https://.');
    }

    if ($definition['needs_key'] && ($decision['key'] === '') && ($app['key'] === '')) {
        $decision['marks'][$key_field] = $app['key_stored']
            ? lang('The stored key cannot be read with this site\'s encryption key. Enter it again.')
            : lang('Enter the key.');
    }

    if ($try && ($decision['test'] === '')) {
        $decision['marks']['addr_test_text'] = lang('Type at least three characters of an address.');
    }

    // Photon's first save keeps its row, even for the public server.
    $decision['changed'] = ($decision['key'] !== '')
        || ($decision['host'] !== $app['host'])
        || (!$definition['needs_key'] && empty($app['exists']));

    if ($decision['changed'] && ($refusal !== '')) {
        $decision['marks'][$definition['needs_key'] ? $key_field : $host_field] = $refusal;
    }

    return $decision;
}

/**
 * Whether a typed Photon host is an https address.
 *
 * @param string $host
 * @return bool
 */
function pg_addr_photon_host_valid($host)
{
    return (bool) preg_match('#^https://[A-Za-z0-9.-]+(:[0-9]{1,5})?(/[A-Za-z0-9._~/-]*)?$#D', (string) $host);
}

/**
 * Writes what pg_addr_page_decide() decided, with the stored switch, then
 * asks this provider for the test address, even while another one is on.
 *
 * @param string   $provider
 * @param array    $decision
 * @param array    $app      pg_addr_app() before the save
 * @param int      $user_id
 * @param liveform $liveform
 * @return bool whether something was written
 */
function pg_addr_page_save($provider, $decision, $app, $user_id, $liveform)
{
    if ($decision['marks']) {
        return false;
    }

    $written = false;

    if ($decision['changed']) {
        $options = ($decision['host'] !== '') ? array('host' => $decision['host']) : array();

        if (!pg_connect_app_save(pg_addr_app_key($provider), '', $decision['key'], $options, $app['enabled'], $user_id)) {
            $liveform->add_error(h(pg_addr_settings_refusal()));
            return false;
        }

        $written = true;
    }

    if ($decision['test'] === '') {
        return $written;
    }

    $result = pg_addr_suggest($decision['test'], '', defined('SOFTWARE_LANGUAGE') ? (string) SOFTWARE_LANGUAGE : 'en', $provider);

    if (!$result['ok']) {
        $liveform->add_warning(lang(array('string' => 'The provider did not answer the test: {var:1}', 'vars' => array(h($result['error'] !== '' ? $result['error'] : lang('not set up'))))));
    } elseif (!$result['items']) {
        $liveform->add_notice(lang('The provider answered the test with no suggestions. Try more of the address.'));
    } else {
        $labels = array();

        foreach ($result['items'] as $item) {
            $labels[] = h($item['label']);
        }

        $liveform->add_notice(lang(array('string' => 'Suggestions for the test address: {var:1}', 'vars' => array(implode(' · ', $labels)))));
    }

    unset($_SESSION['software']['address_suggest']);

    return $written;
}

/**
 * Removes a provider's account, its key or server and its switch: while it
 * was on, the forms give no suggestions until a provider is switched on
 * again.
 *
 * @param string $provider
 */
function pg_addr_account_forget($provider)
{
    if ((pg_addr_provider_definition($provider) !== null) && function_exists('pg_connect_app_remove')) {
        pg_connect_app_remove(pg_addr_app_key($provider));
    }

    unset($_SESSION['software']['address_suggest']);
}
