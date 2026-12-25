<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The shipping carriers' REST APIs, signed in with OAuth 2.0.
 *
 * UPS retired its XML access key, FedEx its SOAP web services and USPS its
 * Web Tools user ID; all three now take an access token fetched with a
 * client_credentials grant from an application the site owner creates in the
 * carrier's developer portal.
 *
 * The application's client ID and secret are kept in connect_apps under
 * 'shipping_<carrier>' (the secret sealed with the site's key and never
 * drawn back into a form), with the environment - production or the
 * carrier's test system - among its options. No provider file exists for
 * these keys, so the Connected accounts screen does not list them: they are
 * typed on the carrier's page of Connections, and the environment is chosen
 * on the Shipping card of the e-commerce settings. The access token
 * is kept among the service tokens (pg_connect_service_get()) until shortly
 * before it expires, so a checkout does not fetch one per rate request.
 *
 * Request builders and response readers are plain functions of their
 * arguments, so the tests check them without a carrier account; shipping.php
 * gathers the site's data and calls them.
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
 * What differs between the carriers: where the token comes from, how the
 * client credentials are sent for it, and where the operator registers the
 * application.
 *
 * @return array carrier => label, hosts (production, test), token_path,
 *               token_auth ('basic' or 'form'), portal, products
 */
function pg_carrier_api_definitions()
{
    return array(
        'ups' => array(
            'label'      => 'UPS',
            'hosts'      => array(
                'production' => 'https://onlinetools.ups.com',
                // Customer Integration Environment.
                'test'       => 'https://wwwcie.ups.com',
            ),
            'token_path' => '/security/v1/oauth/token',
            'token_auth' => 'basic',
            'portal'     => 'https://developer.ups.com/',
            'products'   => 'Rating',
        ),
        'fedex' => array(
            'label'      => 'FedEx',
            'hosts'      => array(
                'production' => 'https://apis.fedex.com',
                'test'       => 'https://apis-sandbox.fedex.com',
            ),
            'token_path' => '/oauth/token',
            'token_auth' => 'form',
            'portal'     => 'https://developer.fedex.com/',
            'products'   => 'Rates and Transit Times',
        ),
        'usps' => array(
            'label'      => 'USPS',
            'hosts'      => array(
                'production' => 'https://apis.usps.com',
                // Testing Environment for Mailers.
                'test'       => 'https://apis-tem.usps.com',
            ),
            'token_path' => '/oauth2/v3/token',
            'token_auth' => 'form',
            'portal'     => 'https://developers.usps.com/',
            'products'   => 'Domestic Prices, Service Standards, Addresses',
        ),
    );
}

/**
 * What the carrier's portal calls the two halves of the credentials, so the
 * operator finds them under the same names.
 *
 * @param string $carrier
 * @return array id, secret
 */
function pg_carrier_api_labels($carrier)
{
    if ($carrier === 'fedex') {
        return array('id' => lang('API Key'), 'secret' => lang('Secret Key'));
    }

    if ($carrier === 'usps') {
        return array('id' => lang('Consumer Key'), 'secret' => lang('Consumer Secret'));
    }

    return array('id' => lang('Client ID'), 'secret' => lang('Client Secret'));
}

/**
 * @param string $carrier
 * @return array|null
 */
function pg_carrier_api_definition($carrier)
{
    $definitions = pg_carrier_api_definitions();

    return isset($definitions[$carrier]) ? $definitions[$carrier] : null;
}

/**
 * The connect_apps key a carrier's application is kept under. Prefixed, so a
 * provider file added later for a carrier's own sign-in does not share it.
 *
 * @param string $carrier
 * @return string
 */
function pg_carrier_api_key($carrier)
{
    return 'shipping_' . $carrier;
}

/**
 * The carrier's application on this site.
 *
 * @param string $carrier
 * @return array client_id, client_secret, secret_stored, environment
 */
function pg_carrier_api_app($carrier)
{
    $app = pg_connect_app(pg_carrier_api_key($carrier));

    if (!is_array($app)) {
        return array(
            'client_id'     => '',
            'client_secret' => '',
            'secret_stored' => false,
            'environment'   => 'production',
        );
    }

    return array(
        'client_id'     => $app['client_id'],
        'client_secret' => $app['client_secret'],
        'secret_stored' => $app['secret_stored'],
        'environment'   => (isset($app['options']['environment']) && ($app['options']['environment'] === 'test')) ? 'test' : 'production',
    );
}

/**
 * Whether a token can be asked for: both halves of the credentials are there
 * and the secret could be read with this site's key.
 *
 * @param string $carrier
 * @return bool
 */
function pg_carrier_api_ready($carrier)
{
    $app = pg_carrier_api_app($carrier);

    return ($app['client_id'] !== '') && ($app['client_secret'] !== '');
}

/**
 * The Shipping card's switch that puts a carrier's API to use: UPS's and
 * FedEx's real-time rates, and Verify US Addresses for USPS (whose rates
 * the shipping methods ask for besides). Its config constant is the column
 * in capitals. Pure.
 *
 * @param string $carrier
 * @return string config column, '' for no carrier
 */
function pg_carrier_api_switch($carrier)
{
    $switches = array('ups' => 'ups', 'fedex' => 'fedex', 'usps' => 'ecommerce_address_verification');

    return isset($switches[$carrier]) ? $switches[$carrier] : '';
}

/**
 * Whether the card's switch of a carrier is on.
 *
 * @param string $carrier
 * @return bool
 */
function pg_carrier_api_switched_on($carrier)
{
    $constant = strtoupper(pg_carrier_api_switch($carrier));

    return ($constant !== '') && defined($constant) && (bool) constant($constant);
}

/**
 * The registry's state of a carrier: its keys stored and, for UPS and
 * FedEx, its real-time rates switched on. USPS is connected with its keys
 * alone, since the shipping methods ask it for rates.
 *
 * @param string $carrier
 * @return bool
 */
function pg_carrier_api_connected($carrier)
{
    return pg_carrier_api_ready($carrier) && (($carrier === 'usps') || pg_carrier_api_switched_on($carrier));
}

/**
 * What a save of a carrier's page of Connections asks for: the client ID
 * and a newly typed secret (an empty box keeps the stored one), with the
 * marks of what is refused. Both are required while the card's switch is
 * on. Pure.
 *
 * @param string $carrier
 * @param array  $post   the page's form
 * @param array  $app    pg_carrier_api_app()
 * @param bool   $active the card's switch is on
 * @return array client_id, client_secret, changed, marks (input => sentence)
 */
function pg_carrier_api_keys_decide($carrier, $post, $app, $active)
{
    $labels = pg_carrier_api_labels($carrier);
    $id_input = $carrier . '_client_id';
    $secret_input = $carrier . '_client_secret';
    $client_id = (isset($post[$id_input]) && is_string($post[$id_input])) ? trim($post[$id_input]) : '';
    $client_secret = (isset($post[$secret_input]) && is_string($post[$secret_input])) ? trim($post[$secret_input]) : '';
    $marks = array();

    if (mb_strlen($client_id) > 255) {
        $marks[$id_input] = lang(array('string' => '{var:1} is too long.', 'vars' => array(h($labels['id']))));
    } elseif ($active && ($client_id === '')) {
        $marks[$id_input] = lang(array('string' => '{var:1} is required.', 'vars' => array(h($labels['id']))));
    }

    if (mb_strlen($client_secret) > 255) {
        $marks[$secret_input] = lang(array('string' => '{var:1} is too long.', 'vars' => array(h($labels['secret']))));
    } elseif ($active && ($client_secret === '') && empty($app['secret_stored'])) {
        $marks[$secret_input] = lang(array('string' => '{var:1} is required.', 'vars' => array(h($labels['secret']))));
    }

    return array(
        'client_id'     => $client_id,
        'client_secret' => $client_secret,
        'changed'       => ($client_id !== (string) $app['client_id']) || ($client_secret !== ''),
        'marks'         => $marks,
    );
}

/**
 * The mark on the Shipping card when a carrier's switch is newly turned on
 * while its keys are missing on its page of Connections. A switch already
 * on is never refused, so a running store keeps saving. Pure.
 *
 * @param string $carrier
 * @param bool   $on     the post turns it on
 * @param bool   $was_on it was on before
 * @param bool   $ready  pg_carrier_api_ready()
 * @return string '' or the message
 */
function pg_carrier_api_choice_refusal($carrier, $on, $was_on, $ready)
{
    $definition = pg_carrier_api_definition($carrier);

    if (($definition === null) || !$on || $was_on || $ready) {
        return '';
    }

    return lang(array('string' => 'Set up the {var:1} keys on its page of Connections first.', 'vars' => array(h($definition['label']))));
}

/**
 * Removes a carrier's client ID and secret (Disconnect on its page of
 * Connections) and its cached token; the environment stays.
 *
 * @param string $carrier
 * @param int    $user_id
 * @return bool false when nothing is kept for it here
 */
function pg_carrier_api_forget($carrier, $user_id)
{
    if (!pg_connect_schema_ready() || (pg_carrier_api_definition($carrier) === null)) {
        return false;
    }

    db("UPDATE connect_apps SET
        client_id = '',
        secret = '',
        updated_user_id = '" . (int) $user_id . "',
        updated_timestamp = UNIX_TIMESTAMP()
        WHERE provider = '" . e(pg_carrier_api_key($carrier)) . "'");

    pg_connect_service_delete(pg_carrier_api_key($carrier));

    return true;
}

/**
 * Saves the carrier's application. An empty secret keeps the stored one, so a
 * save of the settings screen, which never draws the secret back, does not
 * clear it. The cached token goes with any change: it was issued to the
 * credentials of before.
 *
 * @param string $carrier
 * @param string $client_id
 * @param string $client_secret
 * @param string $environment 'production' or 'test'
 * @param int    $user_id
 * @return bool false when the credentials cannot be kept here (no encryption
 *              key, or the database upgrade has not run)
 */
function pg_carrier_api_save($carrier, $client_id, $client_secret, $environment, $user_id)
{
    if (!pg_connect_schema_ready() || (pg_carrier_api_definition($carrier) === null)) {
        return false;
    }

    $before = pg_carrier_api_app($carrier);

    $saved = pg_connect_app_save(
        pg_carrier_api_key($carrier),
        $client_id,
        $client_secret,
        array('environment' => ($environment === 'test') ? 'test' : 'production'),
        true,
        $user_id);

    if ($saved && (pg_carrier_api_app($carrier) !== $before)) {
        pg_connect_service_delete(pg_carrier_api_key($carrier));
    }

    return $saved;
}

/**
 * The address a carrier's API is reached at in the chosen environment.
 *
 * @param array  $definition
 * @param string $environment
 * @return string
 */
function pg_carrier_api_host($definition, $environment)
{
    return ($environment === 'test') ? $definition['hosts']['test'] : $definition['hosts']['production'];
}

/**
 * The token request for a carrier's application.
 *
 * @param array $definition
 * @param array $app pg_carrier_api_app()
 * @return array url, headers, body
 */
function pg_carrier_api_token_request($definition, $app)
{
    $headers = array(
        'Accept: application/json',
        'Content-Type: application/x-www-form-urlencoded',
    );

    $fields = array('grant_type' => 'client_credentials');

    if ($definition['token_auth'] === 'basic') {
        $headers[] = 'Authorization: Basic ' . base64_encode($app['client_id'] . ':' . $app['client_secret']);
    } else {
        $fields['client_id'] = $app['client_id'];
        $fields['client_secret'] = $app['client_secret'];
    }

    return array(
        'url'     => pg_carrier_api_host($definition, $app['environment']) . $definition['token_path'],
        'headers' => $headers,
        'body'    => http_build_query($fields, '', '&'),
    );
}

/**
 * Reads a token response.
 *
 * @param array|null $data the decoded body
 * @param int        $now
 * @return array|null token, expires; null when the body holds no token
 */
function pg_carrier_api_token_parse($data, $now)
{
    if (!is_array($data) || empty($data['access_token']) || !is_string($data['access_token'])) {
        return null;
    }

    // UPS sends the lifetime as a string; an absent or odd one is taken as
    // short rather than long.
    $lifetime = isset($data['expires_in']) ? (int) $data['expires_in'] : 0;

    return array(
        'token'   => $data['access_token'],
        'expires' => $now + max(60, $lifetime),
    );
}

/**
 * Which credentials a cached token was fetched with, so one kept from
 * before a change of application or environment is not offered.
 *
 * @param array $app
 * @return string
 */
function pg_carrier_api_fingerprint($app)
{
    return hash('sha256', $app['environment'] . '|' . $app['client_id'] . '|' . $app['client_secret']);
}

/**
 * A cached token that still has two minutes to run, or ''.
 *
 * @param array  $cache       what pg_connect_service_get() returned
 * @param string $fingerprint
 * @param int    $now
 * @param string $refused     a token the API has just refused, never offered
 *                            back
 * @return string
 */
function pg_carrier_api_cached_token($cache, $fingerprint, $now, $refused = '')
{
    if (!is_array($cache) || empty($cache['token']) || !isset($cache['fingerprint'], $cache['expires'])) {
        return '';
    }

    if (!hash_equals((string) $cache['fingerprint'], $fingerprint) || ((int) $cache['expires'] <= $now + 120)) {
        return '';
    }

    if (($refused !== '') && hash_equals($refused, (string) $cache['token'])) {
        return '';
    }

    return (string) $cache['token'];
}

/**
 * An access token for the carrier's API.
 *
 * @param string $carrier
 * @param bool   $force   fetch a new one even if a cached one looks valid
 *                        (the API has just refused it, or the operator tests
 *                        the credentials)
 * @param string $refused the token the API refused: a different one another
 *                        request has cached since is taken instead
 * @return array token ('' on failure), error
 */
function pg_carrier_api_token($carrier, $force = false, $refused = '')
{
    $definition = pg_carrier_api_definition($carrier);

    if ($definition === null) {
        return array('token' => '', 'error' => 'Unknown carrier.');
    }

    $app = pg_carrier_api_app($carrier);

    if (($app['client_id'] === '') || ($app['client_secret'] === '')) {
        return array('token' => '', 'error' => lang(array('string' => 'No {var:1} client ID and client secret are set.', 'vars' => array($definition['label']))));
    }

    $key = pg_carrier_api_key($carrier);
    $fingerprint = pg_carrier_api_fingerprint($app);

    if (!$force) {
        $token = pg_carrier_api_cached_token(pg_connect_service_get($key), $fingerprint, time());

        if ($token !== '') {
            return array('token' => $token, 'error' => '');
        }
    }

    // Two checkouts at once would both fetch a token, and the carrier may
    // count the second as a reason to revoke the first.
    $lock = 'pinegrap_carrier_token_' . $carrier;
    $have_lock = (db_value("SELECT GET_LOCK('" . e($lock) . "', 10)") == '1');

    // A request refused at the same moment as this one may have fetched the
    // new token while this one waited for the lock.
    if ($have_lock && (!$force || ($refused !== ''))) {
        $token = pg_carrier_api_cached_token(pg_connect_service_get($key), $fingerprint, time(), $refused);

        if ($token !== '') {
            db_value("SELECT RELEASE_LOCK('" . e($lock) . "')");
            return array('token' => $token, 'error' => '');
        }
    }

    $request = pg_carrier_api_token_request($definition, $app);
    $response = pg_carrier_api_http('POST', $request['url'], $request['headers'], $request['body']);
    $parsed = ($response['error'] === '') ? pg_carrier_api_token_parse($response['data'], time()) : null;

    if ($parsed !== null) {
        // Without an encryption key nothing can be kept; this request still
        // has its token.
        pg_connect_service_put($key, $definition['label'], array(
            'token'       => $parsed['token'],
            'expires'     => $parsed['expires'],
            'fingerprint' => $fingerprint,
        ));
    }

    if ($have_lock) {
        db_value("SELECT RELEASE_LOCK('" . e($lock) . "')");
    }

    if ($parsed === null) {
        $error = ($response['error'] !== '') ? $response['error'] : pg_carrier_api_error_text($response['data'], $response['status']);

        return array('token' => '', 'error' => $error);
    }

    return array('token' => $parsed['token'], 'error' => '');
}

/**
 * A package's measures as the carriers take them: the longest side is the
 * length, the shortest the height. A product's sides are typed in any order,
 * and USPS's machinable limits and the girth both depend on which side is
 * the length. Pure.
 *
 * @param array $package length, width, height, weight
 * @return array the package with length >= width >= height (floats)
 */
function pg_carrier_api_package_dimensions($package)
{
    $sides = array((float) $package['length'], (float) $package['width'], (float) $package['height']);
    rsort($sides);

    $package['length'] = $sides[0];
    $package['width'] = $sides[1];
    $package['height'] = $sides[2];

    return $package;
}

/**
 * One HTTP request to a carrier.
 *
 * Certificate checks follow pg_curl_tls(), so a host without a usable CA
 * store can reach the carriers the way it reaches the update server.
 *
 * @param string $method
 * @param string $url
 * @param array  $headers "Name: value" lines
 * @param string $body
 * @return array status, body, data (decoded JSON or null), error (a network
 *               problem; '' when the carrier answered, whatever it said)
 */
function pg_carrier_api_http($method, $url, $headers, $body = '')
{
    if (!function_exists('curl_init')) {
        return array('status' => 0, 'body' => '', 'data' => null, 'error' => 'cURL is not installed.');
    }

    $options = array(
        'headers'         => $headers,
        'timeout'         => 10,
        'connect_timeout' => 10,
        'forbid_reuse'    => true,
        // FedEx may compress its answers; curl inflates whatever it offered.
        'encoding'        => true,
    );

    if ($body !== '') {
        $options['body'] = $body;
    }

    $answer = pg_curl_run($method, $url, $options);

    if ($answer['errno']) {
        return array(
            'status' => 0,
            'body'   => '',
            'data'   => null,
            'error'  => 'cURL error ' . $answer['errno'] . ': ' . $answer['error'] . '.' . pg_curl_tls_hint($answer['errno']),
        );
    }

    $status = $answer['status'];
    $response = $answer['body'];

    // A gzip body sent without saying so.
    if ((strncmp($response, "\x1f\x8b", 2) === 0) && function_exists('gzdecode')) {
        $inflated = @gzdecode($response);

        if ($inflated !== false) {
            $response = $inflated;
        }
    }

    $data = json_decode($response, true);

    return array(
        'status' => $status,
        'body'   => $response,
        'data'   => is_array($data) ? $data : null,
        'error'  => '',
    );
}

/**
 * The headers of a call to a carrier's API. A request without a body says
 * nothing about a content type: some gateways refuse a GET that names one.
 *
 * @param string $token
 * @param bool   $has_body
 * @param array  $headers extra "Name: value" lines
 * @return array
 */
function pg_carrier_api_request_headers($token, $has_body, $headers = array())
{
    $lines = array('Accept: application/json');

    if ($has_body) {
        $lines[] = 'Content-Type: application/json';
    }

    $lines[] = 'Authorization: Bearer ' . $token;

    return array_merge($lines, $headers);
}

/**
 * Why a carrier could not be used earlier in this request: no access token,
 * or a call that got no answer. Checkout asks for every shipping method and
 * recipient in turn, and each would wait the full time limit for a carrier
 * that is down.
 *
 * @param string $carrier
 * @param string $error   remembered when given
 * @return string '' while nothing went wrong
 */
function pg_carrier_api_down($carrier, $error = '')
{
    static $down = array();

    if (((string) $error !== '') && !isset($down[(string) $carrier])) {
        $down[(string) $carrier] = (string) $error;
    }

    return isset($down[(string) $carrier]) ? $down[(string) $carrier] : '';
}

/**
 * A JSON call to a carrier's API with its access token. A token the API
 * refuses is fetched again once: the carrier may revoke one before the time
 * it gave. A carrier that could not be used earlier in the request is not
 * asked again (pg_carrier_api_down()).
 *
 * @param string     $carrier
 * @param string     $method
 * @param string     $path    from the host, e.g. /api/rating/v2409/Shop,
 *                            with its query string for a GET
 * @param array|null $payload sent as JSON; null sends no body
 * @param array      $headers extra "Name: value" lines
 * @return array status, body, data, error ('' only for a 2xx answer)
 */
function pg_carrier_api_call($carrier, $method, $path, $payload, $headers = array())
{
    $definition = pg_carrier_api_definition($carrier);
    $app = pg_carrier_api_app($carrier);
    $json = ($payload === null) ? '' : json_encode($payload);

    $result = array('status' => 0, 'body' => '', 'data' => null, 'error' => '');
    $refused = '';
    $down = pg_carrier_api_down($carrier);

    if ($down !== '') {
        $result['error'] = $down;
        return $result;
    }

    foreach (array(false, true) as $force) {
        $token = pg_carrier_api_token($carrier, $force, $refused);

        if ($token['token'] === '') {
            $result['error'] = $token['error'];
            pg_carrier_api_down($carrier, $token['error']);
            return $result;
        }

        $result = pg_carrier_api_http(
            $method,
            pg_carrier_api_host($definition, $app['environment']) . $path,
            pg_carrier_api_request_headers($token['token'], ($json !== ''), $headers),
            $json);

        if ($result['status'] !== 401) {
            break;
        }

        $refused = $token['token'];
    }

    // An error here is the network's; a refusal is about this one request.
    if ($result['error'] !== '') {
        pg_carrier_api_down($carrier, $result['error']);
    }

    if (($result['error'] === '') && (($result['status'] < 200) || ($result['status'] > 299))) {
        $result['error'] = pg_carrier_api_error_text($result['data'], $result['status']);
    }

    return $result;
}

/**
 * The carrier's own words for a refused request, as one line.
 *
 * UPS:   {"response": {"errors": [{"code", "message"}]}}
 * FedEx: {"errors": [{"code", "message"}]}
 * USPS:  {"error": {"code", "message", "errors": [{"code", "title", "detail"}]}}
 * OAuth: {"error": "invalid_client", "error_description": "..."}
 *
 * @param array|null $data
 * @param int        $status
 * @return string
 */
function pg_carrier_api_error_text($data, $status)
{
    $errors = array();

    if (is_array($data)) {
        if (isset($data['response']['errors']) && is_array($data['response']['errors'])) {
            $errors = $data['response']['errors'];
        } elseif (isset($data['errors']) && is_array($data['errors'])) {
            $errors = $data['errors'];
        } elseif (isset($data['error']) && is_array($data['error'])) {
            $errors = array($data['error']);

            // USPS names what it refused under the error, e.g. the field.
            if (isset($data['error']['errors']) && is_array($data['error']['errors'])) {
                foreach ($data['error']['errors'] as $detail) {
                    if (!is_array($detail)) {
                        continue;
                    }

                    $errors[] = array(
                        'code'    => isset($detail['code']) ? $detail['code'] : '',
                        'message' => isset($detail['detail']) ? $detail['detail'] : (isset($detail['title']) ? $detail['title'] : ''),
                    );
                }
            }
        } elseif (isset($data['error']) && is_string($data['error'])) {
            $errors = array(array(
                'code'    => $data['error'],
                'message' => isset($data['error_description']) ? $data['error_description'] : '',
            ));
        }
    }

    $lines = array();

    foreach ($errors as $error) {
        if (!is_array($error)) {
            continue;
        }

        $code = isset($error['code']) && is_scalar($error['code']) ? trim((string) $error['code']) : '';
        $message = isset($error['message']) && is_scalar($error['message']) ? trim((string) $error['message']) : '';

        $line = trim($code . (($code !== '') && ($message !== '') ? ': ' : '') . $message);

        if ($line !== '') {
            $lines[] = $line;
        }
    }

    if (!$lines) {
        return 'HTTP ' . (int) $status;
    }

    return implode('; ', array_unique($lines));
}

/**
 * What a carrier still needs to know about the place parcels are sent from,
 * '' when nothing. Pure.
 *
 * USPS and UPS are asked here for parcels inside the United States alone
 * (pg_usps_rate_request(), pg_ups_rate_request()), so their origin is a ZIP
 * code whatever the country. FedEx takes the organization's own country: the
 * postal code where the country has them, else the town.
 *
 * @param string $carrier usps, ups or fedex
 * @param array  $address address_1, address_2, city, state, zip_code
 * @param bool   $zip_used whether the organization's country uses postal codes
 * @return string address (nobody typed one), zip_code (USPS, UPS),
 *                postal_code or city (FedEx), ''
 */
function pg_carrier_origin_missing($carrier, $address, $zip_used)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/organization_address.php');

    $zip_code = trim((string) ($address['zip_code'] ?? ''));

    if (!pg_organization_address_given($address)) {
        return 'address';
    }

    // The sample address an older site started with. A postal code the owner
    // typed over the sample's is an origin, whatever street stands beside it.
    if ((pg_organization_address_state($address) === 'sample') && in_array($zip_code, array_column(pg_organization_address_samples(), 'zip_code'), true)) {
        return 'address';
    }

    if ($zip_code !== '') {
        return '';
    }

    if ($carrier !== 'fedex') {
        return 'zip_code';
    }

    if ($zip_used) {
        return 'postal_code';
    }

    return (trim((string) ($address['city'] ?? '')) === '') ? 'city' : '';
}

/**
 * The organization's country as FedEx takes it, two letters. The setting is
 * free text (a code or a name); one that names no country is the United
 * States, the only origin the request once knew.
 *
 * @return string
 */
function pg_carrier_origin_country()
{
    $country = defined('ORGANIZATION_COUNTRY') ? trim((string) ORGANIZATION_COUNTRY) : '';

    if ($country === '') {
        return 'US';
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/sales_map.php');

    $code = (string) pg_sales_map_country_code($country);

    return preg_match('/^[A-Z]{2}$/D', $code) ? $code : 'US';
}

/**
 * The place parcels are sent from, as the site's settings hold it: the
 * organization's address. A stock location has a name and one free text, no
 * parts a carrier reads, and a shipping method has no origin of its own.
 *
 * @param string $carrier usps, ups or fedex
 * @return array address_1, address_2, city, state, zip_code, country,
 *               missing (pg_carrier_origin_missing())
 */
function pg_carrier_origin($carrier)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/organization_address.php');

    $origin = pg_organization_address();

    if (!is_array($origin)) {
        $origin = array('address_1' => '', 'address_2' => '', 'city' => '', 'state' => '', 'zip_code' => '');
    }

    $origin['country'] = 'US';
    $zip_used = true;

    if ($carrier === 'fedex') {
        $origin['country'] = pg_carrier_origin_country();
        $zip_used = ($origin['country'] === 'US')
            || ((int) db_value("SELECT zip_code_required FROM countries WHERE code = '" . e($origin['country']) . "' ORDER BY id LIMIT 1") === 1);
    }

    $origin['missing'] = pg_carrier_origin_missing($carrier, $origin, $zip_used);

    return $origin;
}

/**
 * What the owner reads about a carrier that is not asked.
 *
 * @param string $carrier usps, ups or fedex
 * @param string $missing pg_carrier_origin_missing()
 * @return string plain text, '' when nothing is missing
 */
function pg_carrier_origin_line($carrier, $missing)
{
    $vars = array(pg_carrier_api_definition($carrier)['label']);

    switch ($missing) {
        case 'address':
            return lang(array('string' => '{var:1} is not asked for rates or delivery dates, because the organization\'s address is not filled in. A carrier has to know where a parcel is sent from.', 'vars' => $vars));

        case 'zip_code':
            return lang(array('string' => '{var:1} is not asked for rates or delivery dates, because the organization\'s address has no ZIP code. This site asks it only about parcels sent within the United States.', 'vars' => $vars));

        case 'postal_code':
            return lang(array('string' => '{var:1} is not asked for rates or delivery dates, because the organization\'s address has no postal code.', 'vars' => $vars));

        case 'city':
            return lang(array('string' => '{var:1} is not asked for rates or delivery dates, because the organization\'s address has neither a postal code nor a city.', 'vars' => $vars));
    }

    return '';
}

/** What the Site Log already holds of why a carrier gives no rate. */
function pg_carrier_origin_state_path()
{
    return PG_FUNCTIONS_DIR . '/data/temp/carrier_origin.json';
}

/**
 * Writes why a carrier gives no rate to the Site Log once, not at every
 * checkout: again only when the reason changed or was gone in between.
 *
 * @param string   $key   the question: a carrier for its origin,
 *                        "<carrier>_currency_<code>" for rates in a currency
 * @param string   $state the reason, '' for none
 * @param callable $line  gives the line, in the reader's language
 */
function pg_carrier_tell_once($key, $state, $line)
{
    $path = pg_carrier_origin_state_path();
    $told = is_file($path) ? json_decode((string) @file_get_contents($path), true) : null;
    $told = is_array($told) ? $told : array();

    if ((isset($told[$key]) ? $told[$key] : '') === $state) {
        return;
    }

    $told[$key] = $state;
    @file_put_contents($path, json_encode($told), LOCK_EX);

    if ($state !== '') {
        log_activity(pg_staff_lang($line));
    }
}

/**
 * The place parcels are sent from, for a request to the carrier, or null when
 * the carrier cannot be asked. The Site Log says why once, not at every
 * checkout: again only after the address was given in between, or when
 * something else is missing.
 *
 * @param string $carrier usps, ups or fedex
 * @return array|null pg_carrier_origin()
 */
function pg_carrier_origin_ask($carrier)
{
    $origin = pg_carrier_origin($carrier);

    pg_carrier_tell_once($carrier, $origin['missing'], function () use ($carrier, $origin) {
        return pg_carrier_origin_line($carrier, $origin['missing']);
    });

    return ($origin['missing'] === '') ? $origin : null;
}

/**
 * The notice where the owner sets a carrier up (the Shipping card and the
 * carrier's page of Connections): it is connected and still not asked.
 *
 * @param string $carrier usps, ups or fedex
 * @param string $class   classes beside the alert's own
 * @return string HTML, '' when there is nothing to say
 */
function pg_carrier_origin_notice($carrier, $class = 'mb-0')
{
    if (!pg_carrier_api_connected($carrier)) {
        return '';
    }

    $line = pg_carrier_origin_line($carrier, pg_carrier_origin($carrier)['missing']);

    if ($line === '') {
        return '';
    }

    return '<div class="alert theme-warning ' . h($class) . '"><div>' . h($line)
        . ' <a href="' . h(pg_settings_link('general', 'pgset-organization')) . '">' . h(lang('Fill in the organization\'s address')) . '</a></div></div>';
}

/**
 * The currency the built-in rates of a carrier are in: USPS and UPS are asked
 * for parcels inside the United States (pg_usps_rate_request(),
 * pg_ups_rate_request()) and price them in US dollars; USPS's answer names no
 * currency. FedEx is asked for dates alone. Pure.
 *
 * @param string $carrier usps, ups or fedex
 * @return string '' for a carrier that gives no rate
 */
function pg_carrier_rate_currency($carrier)
{
    return in_array($carrier, array('usps', 'ups'), true) ? 'USD' : '';
}

/**
 * The shop's currency, the one the rate cache and the shipping charges are in.
 *
 * @return string three letters
 */
function pg_carrier_shop_currency()
{
    return defined('BASE_CURRENCY_CODE') ? strtoupper(trim((string) BASE_CURRENCY_CODE)) : 'USD';
}

/**
 * What the owner reads about rates in another currency than the shop's.
 *
 * @param string $carrier  usps or ups
 * @param string $currency the currency of its rates
 * @return string plain text
 */
function pg_carrier_currency_line($carrier, $currency)
{
    return lang(array(
        'string' => '{var:1} gives its rates in {var:2}, and the shop\'s currency is {var:3}. A rate in another currency is not shown, so the shipping methods with its rates are left out at checkout.',
        'vars'   => array(pg_carrier_api_definition($carrier)['label'], $currency, pg_carrier_shop_currency())));
}

/**
 * Whether a rate in this currency is refused because the shop's is another
 * one. A refusal goes to the Site Log once (pg_carrier_tell_once()).
 *
 * @param string $carrier  usps or ups
 * @param string $currency
 * @return bool
 */
function pg_carrier_currency_refused($carrier, $currency)
{
    $currency = (string) $currency;

    if ($currency === '') {
        return false;
    }

    $shop = pg_carrier_shop_currency();
    $refused = ($currency !== $shop);

    pg_carrier_tell_once($carrier . '_currency_' . $currency, $refused ? $shop : '', function () use ($carrier, $currency) {
        return pg_carrier_currency_line($carrier, $currency);
    });

    return $refused;
}

/**
 * Where the built-in rates of the carriers are for, on the carrier's page of
 * Connections and beside the Service field of a shipping method: the United
 * States. A shop elsewhere is led to the label services that quote; one in
 * the United States with another currency is told that no rate is shown.
 *
 * @param string[] $carriers usps, ups, fedex; those without a rate are skipped
 * @param string   $class    classes of the line and the alert
 * @return string HTML, '' when none of them gives a rate
 */
function pg_carrier_rate_place_html(array $carriers, $class)
{
    $carriers = array_values(array_filter($carriers, 'pg_carrier_rate_currency'));

    if (!$carriers) {
        return '';
    }

    $names = array();

    foreach ($carriers as $carrier) {
        $names[] = pg_carrier_api_definition($carrier)['label'];
    }

    $html = '<p class="pg-text-meta ' . h($class) . '">' . h(lang(array(
        'string' => 'The built-in rates ({var:1}) are for parcels sent from the United States, in US dollars.',
        'vars'   => array(implode(', ', $names))))) . '</p>';

    if (pg_carrier_origin_country() !== 'US') {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/connections_screen.php');

        $url = (defined('PATH') ? PATH : '') . (defined('SOFTWARE_DIRECTORY') ? SOFTWARE_DIRECTORY : '')
            . '/' . pg_connections_screen_list_url('', '', 'shipping');

        return $html . '<div class="alert theme-info small py-3 ' . h($class) . '"><div>'
            . h(lang('Your organization is in another country: your rates, UPS\'s included, come through the label services that give prices (Shippo, Sendcloud and the local ones).'))
            . ' <a href="' . h($url) . '">' . h(lang('See the label services')) . '</a></div></div>';
    }

    foreach ($carriers as $carrier) {
        if (pg_carrier_rate_currency($carrier) !== pg_carrier_shop_currency()) {
            $html .= '<div class="alert theme-warning small py-3 ' . h($class) . '"><div>' . h(pg_carrier_currency_line($carrier, pg_carrier_rate_currency($carrier))) . '</div></div>';
        }
    }

    return $html;
}

/**
 * A carrier on the Shipping settings card: its connection (the client ID
 * and secret are typed on its page of Connections), why rates stopped when
 * only the retired credentials are on file, and the environment.
 *
 * @param string $carrier
 * @param bool   $legacy_set the carrier's retired credentials are still on
 *                           file, so the operator is told why rates stopped
 * @return string
 */
function pg_carrier_api_settings_fields($carrier, $legacy_set)
{
    $definition = pg_carrier_api_definition($carrier);
    $app = pg_carrier_api_app($carrier);
    $ready = pg_carrier_api_ready($carrier);
    $name = $carrier . '_';
    $html = '';

    if ($legacy_set && !$ready) {
        $html .= '
            <div class="col-12"><div class="alert theme-warning mb-0">' . lang(array(
                'string' => '{var:1} retired the sign-in with the old credentials. Real-time {var:1} information stays off until the new credentials are entered on its page of Connections. The old values are kept but no longer used.',
                'vars'   => array(h($definition['label'])))) . '</div></div>';
    }

    $notice = pg_carrier_origin_notice($carrier);

    if ($notice !== '') {
        $html .= '
            <div class="col-12">' . $notice . '</div>';
    }

    $html .= pg_payment_connection_block_html('pgsub-carrier-' . $carrier . '-connection', $definition['label'], $ready, $ready
        ? lang('The keys are kept on its page of Connections.')
        : lang('The keys are missing, so real-time information from this carrier is off. Enter them on its page of Connections.'),
        pg_payment_gateway_connections_url($carrier, 'pgset-shipping')) . '
            <div class="pg-f-md">
                <label for="' . h($name) . 'environment" class="form-label">' . lang('Environment') . '</label>
                <select name="' . h($name) . 'environment" id="' . h($name) . 'environment" class="form-control">
                    <option value="production"' . (($app['environment'] === 'production') ? ' selected="selected"' : '') . '>' . lang('Production') . '</option>
                    <option value="test"' . (($app['environment'] === 'test') ? ' selected="selected"' : '') . '>' . lang('Test environment') . '</option>
                </select>
            </div>';

    return $html;
}

/**
 * The test button of a carrier's application fields.
 *
 * @param string $carrier
 * @return string
 */
function pg_carrier_api_test_button($carrier)
{
    return '
            <div class="col-12">
                <button type="submit" name="carrier_api_test" value="' . h($carrier) . '" class="pg-button pg-button-quiet pg-button-sm"><i class="bi bi-plug" aria-hidden="true"></i>' . lang('Save and test the connection') . '</button>
            </div>';
}

/**
 * Saves the environment of the carriers whose fields were on the posted
 * form, keeping the client ID and secret typed on their pages of
 * Connections, and runs the connection test that was asked for.
 *
 * @param array    $post     $_POST
 * @param int      $user_id
 * @param liveform $liveform
 */
function pg_carrier_api_settings_save($post, $user_id, $liveform)
{
    foreach (array_keys(pg_carrier_api_definitions()) as $carrier) {
        // A pane without this carrier's fields says nothing about them.
        if (!isset($post[$carrier . '_environment'])) {
            continue;
        }

        $environment = ($post[$carrier . '_environment'] === 'test') ? 'test' : 'production';
        $before = pg_carrier_api_app($carrier);

        // Unchanged, or no row for a carrier never set up (production is
        // what a missing row reads as).
        if ($environment === $before['environment']) {
            continue;
        }

        if (!pg_carrier_api_save($carrier, $before['client_id'], '', $environment, $user_id)) {
            $liveform->add_notice(lang(array(
                'string' => 'The {var:1} credentials were not saved: {var:2}',
                'vars'   => array(
                    pg_carrier_api_definition($carrier)['label'],
                    !pg_connect_schema_ready()
                        ? lang('The database has not been upgraded yet. Run the software update first.')
                        : lang('This site has no encryption key, so it cannot keep the client secret of a carrier.')))));
        }
    }

    $test = isset($post['carrier_api_test']) ? (string) $post['carrier_api_test'] : '';
    $definition = pg_carrier_api_definition($test);

    if ($definition === null) {
        return;
    }

    $token = pg_carrier_api_token($test, true);

    if ($token['token'] !== '') {
        $liveform->add_notice(lang(array('string' => '{var:1} accepted the credentials.', 'vars' => array($definition['label']))));
    } else {
        $liveform->add_notice(lang(array('string' => '{var:1} refused the connection: {var:2}', 'vars' => array($definition['label'], h($token['error'])))));
    }
}


/* ---------------------------------------------------------------------------
   UPS
   --------------------------------------------------------------------------- */

/**
 * The service codes UPS's Rating API answers with, for the domestic services
 * the shipping methods can be set to.
 *
 * @return array code => service
 */
function pg_ups_services()
{
    return array(
        '01' => 'ups_next_day_air',
        '14' => 'ups_next_day_air_early',
        '13' => 'ups_next_day_air_saver',
        '02' => 'ups_2nd_day_air',
        '59' => 'ups_2nd_day_air_am',
        '12' => 'ups_3_day_select',
        '03' => 'ups_ground',
    );
}

/**
 * A measure as UPS takes it: a string of six characters at most, rounded to
 * two decimals when it is longer.
 *
 * @param mixed $value
 * @return string
 */
function pg_ups_measure($value)
{
    // Drops trailing zeros ("12.000" becomes 12).
    $value = (float) $value + 0;

    if (strlen((string) $value) > 6) {
        $value = round($value, 2);
    }

    return (string) $value;
}

/**
 * The Rating API body for one package, asking for every service (Shop) so the
 * other services' rates are cached from the same answer.
 *
 * One package per request: with several, UPS gives a negotiated total for the
 * shipment only, and the cache keeps a rate per package.
 *
 * @param array  $shipper name, address_1, city, state (two letters), zip_code
 * @param array  $ship_to state, zip_code
 * @param array  $package length, width, height (inches), weight (pounds)
 * @param string $account UPS account number; asks for negotiated rates
 * @return array
 */
function pg_ups_rate_request($shipper, $ship_to, $package, $account)
{
    $package = pg_carrier_api_package_dimensions($package);

    $shipper_address = array();

    if ($shipper['address_1'] !== '') {
        $shipper_address['AddressLine'] = array(mb_substr($shipper['address_1'], 0, 35));
    }

    if ($shipper['city'] !== '') {
        $shipper_address['City'] = mb_substr($shipper['city'], 0, 30);
    }

    if ($shipper['state'] !== '') {
        $shipper_address['StateProvinceCode'] = $shipper['state'];
    }

    // UPS takes nine characters at most, so a ZIP+4 with its hyphen is
    // refused; the five digits rate the same.
    $shipper_address['PostalCode'] = pg_usps_zip($shipper['zip_code']);
    $shipper_address['CountryCode'] = 'US';

    $shipper_block = array();

    if ($shipper['name'] !== '') {
        $shipper_block['Name'] = mb_substr($shipper['name'], 0, 35);
    }

    if ($account !== '') {
        $shipper_block['ShipperNumber'] = $account;
    }

    $shipper_block['Address'] = $shipper_address;

    $ship_to_address = array('PostalCode' => $ship_to['zip_code']);

    if ($ship_to['state'] !== '') {
        $ship_to_address['StateProvinceCode'] = $ship_to['state'];
    }

    $ship_to_address['CountryCode'] = 'US';

    $package_block = array(
        // Customer-supplied package.
        'PackagingType' => array('Code' => '02'),
    );

    // An item without dimensions is rated by weight alone; UPS refuses a
    // dimension of zero.
    if (($package['length'] > 0) && ($package['width'] > 0) && ($package['height'] > 0)) {
        $package_block['Dimensions'] = array(
            'UnitOfMeasurement' => array('Code' => 'IN'),
            'Length'            => pg_ups_measure($package['length']),
            'Width'             => pg_ups_measure($package['width']),
            'Height'            => pg_ups_measure($package['height']),
        );
    }

    $package_block['PackageWeight'] = array(
        'UnitOfMeasurement' => array('Code' => 'LBS'),
        'Weight'            => pg_ups_measure($package['weight']),
    );

    $shipment = array(
        'Shipper' => $shipper_block,
        'ShipTo'  => array('Address' => $ship_to_address),
    );

    if ($account !== '') {
        $shipment['ShipmentRatingOptions'] = array('NegotiatedRatesIndicator' => 'Y');
    }

    $shipment['Package'] = array($package_block);

    return array(
        'RateRequest' => array(
            'Request'  => array(
                'RequestOption'        => 'Shop',
                'TransactionReference' => array('CustomerContext' => 'Pinegrap rate'),
            ),
            'Shipment' => $shipment,
        ),
    );
}

/**
 * The rates in a Rating API answer.
 *
 * @param array|null $data
 * @param bool       $negotiated an account number was sent, so a negotiated
 *                               rate is preferred where UPS gives one
 * @param string     $currency   the shop's; a charge in another one is left
 *                               out. One that names none is in US dollars, as
 *                               the request is for the United States
 * @param string     $other      set to the currency of a charge left out
 * @return array service => rate in cents, for the services UPS rated that the
 *               shipping methods can be set to
 */
function pg_ups_rate_parse($data, $negotiated, $currency = 'USD', &$other = '')
{
    $rates = array();
    $other = '';

    if (!is_array($data) || !isset($data['RateResponse']['RatedShipment']) || !is_array($data['RateResponse']['RatedShipment'])) {
        return $rates;
    }

    $shipments = $data['RateResponse']['RatedShipment'];

    // Versions before v2409 sent a lone service as an object.
    if (isset($shipments['Service'])) {
        $shipments = array($shipments);
    }

    $services = pg_ups_services();

    foreach ($shipments as $shipment) {
        if (!is_array($shipment) || !isset($shipment['Service']['Code'])) {
            continue;
        }

        $code = (string) $shipment['Service']['Code'];

        if (!isset($services[$code])) {
            continue;
        }

        $value = '';
        $charge = array();

        if ($negotiated && isset($shipment['NegotiatedRateCharges']['TotalCharge']['MonetaryValue'])) {
            $charge = $shipment['NegotiatedRateCharges']['TotalCharge'];
            $value = (string) $charge['MonetaryValue'];
        }

        if (($value === '') && isset($shipment['TotalCharges']['MonetaryValue'])) {
            $charge = $shipment['TotalCharges'];
            $value = (string) $charge['MonetaryValue'];
        }

        if (($value === '') || !is_numeric($value)) {
            continue;
        }

        $charged = strtoupper(trim((string) ($charge['CurrencyCode'] ?? '')));
        $charged = ($charged !== '') ? $charged : pg_carrier_rate_currency('ups');

        if ($charged !== $currency) {
            $other = $charged;
            continue;
        }

        $rates[$services[$code]] = (int) round(((float) $value) * 100);
    }

    return $rates;
}


/* ---------------------------------------------------------------------------
   FedEx
   --------------------------------------------------------------------------- */

/**
 * The service types FedEx's Rate API answers with, for the domestic services
 * the shipping methods can be set to. SmartPost is not among them: FedEx gives
 * no transit time for it that depends on the address.
 *
 * @return array type => service
 */
function pg_fedex_services()
{
    return array(
        'FIRST_OVERNIGHT'     => 'fedex_first_overnight',
        'PRIORITY_OVERNIGHT'  => 'fedex_priority_overnight',
        'STANDARD_OVERNIGHT'  => 'fedex_standard_overnight',
        'FEDEX_2_DAY_AM'      => 'fedex_2_day_am',
        'FEDEX_2_DAY'         => 'fedex_2_day',
        'FEDEX_EXPRESS_SAVER' => 'fedex_express_saver',
        'FEDEX_GROUND'        => 'fedex_ground',
    );
}

/**
 * A transit time as FedEx words it ("FOUR_DAYS") in days.
 *
 * @param string $words
 * @return int 0 when it is not one FedEx uses
 */
function pg_fedex_transit_days($words)
{
    $numbers = array(
        'ONE', 'TWO', 'THREE', 'FOUR', 'FIVE', 'SIX', 'SEVEN', 'EIGHT', 'NINE', 'TEN',
        'ELEVEN', 'TWELVE', 'THIRTEEN', 'FOURTEEN', 'FIFTEEN', 'SIXTEEN', 'SEVENTEEN',
        'EIGHTEEN', 'NINETEEN', 'TWENTY',
    );

    $words = strtoupper(trim((string) $words));

    foreach ($numbers as $index => $number) {
        if (($words === $number . '_DAY') || ($words === $number . '_DAYS')) {
            return $index + 1;
        }
    }

    return 0;
}

/**
 * The Rate API body asking every service for its transit time, for one
 * package of the given weight shipped on the given day.
 *
 * @param array  $shipper zip_code, country (two letters, US when left out),
 *                         city (sent where there is no postal code)
 * @param array  $recipient zip_code, country (two letters)
 * @param string $ship_date Y-m-d
 * @param float  $weight pounds
 * @param string $account FedEx account number
 * @return array
 */
function pg_fedex_rate_request($shipper, $recipient, $ship_date, $weight, $account)
{
    $country = strtoupper((string) $recipient['country']);

    if ($country === 'USA') {
        $country = 'US';
    }

    $origin = array();

    // A country without postal codes is known by its town (Hong Kong, the
    // Emirates).
    if (trim((string) $shipper['zip_code']) !== '') {
        $origin['postalCode'] = (string) $shipper['zip_code'];
    } elseif (trim((string) ($shipper['city'] ?? '')) !== '') {
        $origin['city'] = trim((string) $shipper['city']);
    }

    $origin['countryCode'] = (string) ($shipper['country'] ?? 'US');

    return array(
        'accountNumber'                => array('value' => (string) $account),
        'rateRequestControlParameters' => array('returnTransitTimes' => true),
        'requestedShipment'            => array(
            'shipper'                   => array('address' => $origin),
            'recipient'                 => array('address' => array(
                'postalCode'  => (string) $recipient['zip_code'],
                'countryCode' => $country,
            )),
            'shipDateStamp'             => (string) $ship_date,
            'pickupType'                => 'DROPOFF_AT_FEDEX_LOCATION',
            'rateRequestType'           => array('ACCOUNT'),
            'requestedPackageLineItems' => array(
                array('weight' => array(
                    'units' => 'LB',
                    // A product without a weight would be refused; the weight
                    // hardly moves the transit time. A weight under 0.005 lb
                    // would round to 0, refused the same way.
                    'value' => ($weight > 0) ? max(0.01, round((float) $weight, 2)) : 1,
                )),
            ),
        ),
    );
}

/**
 * The delivery dates and transit times in a Rate API answer.
 *
 * @param array|null $data
 * @return array service => date (Y-m-d, '' when FedEx gave none),
 *               transit_days (0 when FedEx gave none)
 */
function pg_fedex_delivery_parse($data)
{
    $result = array();

    if (!is_array($data) || !isset($data['output']['rateReplyDetails']) || !is_array($data['output']['rateReplyDetails'])) {
        return $result;
    }

    $services = pg_fedex_services();

    foreach ($data['output']['rateReplyDetails'] as $detail) {
        if (!is_array($detail) || !isset($detail['serviceType']) || !isset($services[(string) $detail['serviceType']])) {
            continue;
        }

        $date = '';

        foreach (array(
            isset($detail['commit']['dateDetail']['dayFormat']) ? $detail['commit']['dateDetail']['dayFormat'] : '',
            isset($detail['operationalDetail']['deliveryDate']) ? $detail['operationalDetail']['deliveryDate'] : '',
            isset($detail['operationalDetail']['commitDate']) ? $detail['operationalDetail']['commitDate'] : '',
        ) as $candidate) {
            if (is_string($candidate) && preg_match('/^(\d{4}-\d{2}-\d{2})/', $candidate, $match)) {
                $date = $match[1];
                break;
            }
        }

        $transit = 0;

        if (isset($detail['commit']['transitDays']['minimumTransitTime'])) {
            $transit = pg_fedex_transit_days($detail['commit']['transitDays']['minimumTransitTime']);
        }

        if (!$transit && isset($detail['operationalDetail']['transitTime'])) {
            $transit = pg_fedex_transit_days($detail['operationalDetail']['transitTime']);
        }

        $result[$services[(string) $detail['serviceType']]] = array(
            'date'         => $date,
            'transit_days' => $transit,
        );
    }

    return $result;
}


/* ---------------------------------------------------------------------------
   USPS
   --------------------------------------------------------------------------- */

/**
 * The mail classes USPS's Domestic Prices and Service Standards APIs name,
 * for the services the shipping methods can be set to. Retail Ground, which
 * the usps_ground service was named after, became USPS Ground Advantage.
 *
 * @return array mail class => service
 */
function pg_usps_services()
{
    return array(
        'PRIORITY_MAIL_EXPRESS' => 'usps_express',
        'PRIORITY_MAIL'         => 'usps_priority',
        'USPS_GROUND_ADVANTAGE' => 'usps_ground',
    );
}

/**
 * @param string $service e.g. usps_priority
 * @return string the mail class, '' for a service USPS is not asked about
 */
function pg_usps_mail_class($service)
{
    $mail_class = array_search((string) $service, pg_usps_services(), true);

    return ($mail_class === false) ? '' : $mail_class;
}

/**
 * A ZIP code as USPS's APIs take it: the five digits, without the +4.
 *
 * @param string $zip_code
 * @return string
 */
function pg_usps_zip($zip_code)
{
    return mb_substr(trim((string) $zip_code), 0, 5);
}

/**
 * Whether USPS sorts the package by machine: within 6-34 x 3-17 x 0.25-17
 * inches and 6 ounces to 35 pounds. Ground Advantage is priced higher for
 * the others.
 *
 * @param array $package length, width, height (inches), weight (pounds)
 * @return bool
 */
function pg_usps_machinable($package)
{
    $package = pg_carrier_api_package_dimensions($package);

    return ($package['length'] >= 6) && ($package['length'] <= 34)
        && ($package['width'] >= 3) && ($package['width'] <= 17)
        && ($package['height'] >= 0.25) && ($package['height'] <= 17)
        && ($package['weight'] >= 0.375) && ($package['weight'] <= 35);
}

/**
 * The Domestic Prices body for one package at retail prices, asking for every
 * given mail class so the other services' rates are cached from the same
 * answer.
 *
 * @param string $origin_zip
 * @param string $destination_zip
 * @param array  $package      length, width, height (inches), weight (pounds)
 * @param array  $mail_classes
 * @param string $mailing_date Y-m-d; prices change on set dates
 * @return array
 */
function pg_usps_rate_request($origin_zip, $destination_zip, $package, $mail_classes, $mailing_date)
{
    $package = pg_carrier_api_package_dimensions($package);

    return array(
        'originZIPCode'      => pg_usps_zip($origin_zip),
        'destinationZIPCode' => pg_usps_zip($destination_zip),
        'weight'             => round((float) $package['weight'], 2),
        'length'             => round((float) $package['length'], 2),
        'width'              => round((float) $package['width'], 2),
        'height'             => round((float) $package['height'], 2),
        'mailClasses'        => array_values($mail_classes),
        'priceType'          => 'RETAIL',
        'mailingDate'        => (string) $mailing_date,
        'itemValue'          => 0,
    );
}

/**
 * How well a price option fits a parcel in the shop's own box.
 *
 * Flat Rate and Cubic prices need USPS's boxes or a commercial account, and
 * destination entry prices (DDU, DSCF, SCF, NDC) a drop at a USPS facility,
 * so none of them is what the customer is charged for.
 *
 * @param array $rate one entry of rateOptions[].rates
 * @return int 2 single-piece or dimensional price, 1 a price that names no
 *             rate indicator and does not read as one of those, 0 none
 */
function pg_usps_rate_fit($rate)
{
    $facility = isset($rate['destinationEntryFacilityType']) ? strtoupper(trim((string) $rate['destinationEntryFacilityType'])) : '';

    if (($facility !== '') && ($facility !== 'NONE')) {
        return 0;
    }

    $text = '';

    foreach (array('description', 'productName') as $field) {
        if (isset($rate[$field]) && is_scalar($rate[$field])) {
            $text .= ' ' . strtoupper((string) $rate[$field]);
        }
    }

    if ((strpos($text, 'FLAT RATE') !== false) || (strpos($text, 'CUBIC') !== false) || preg_match('/\b(DDU|DSCF|SCF|NDC)\b/', $text)) {
        return 0;
    }

    $indicator = isset($rate['rateIndicator']) ? strtoupper(trim((string) $rate['rateIndicator'])) : '';

    if ($indicator === '') {
        return 1;
    }

    // Single-piece, and the dimensional prices of large rectangular and
    // nonrectangular parcels.
    return in_array($indicator, array('SP', 'PA', 'DR', 'DN'), true) ? 2 : 0;
}

/**
 * The rates in a Domestic Prices answer.
 *
 * USPS answers with an option per price that could apply. Per service the
 * best-fitting options are kept, then those of the package's processing
 * category, and of what remains the highest price is taken, so a checkout
 * is not charged less than the post office will ask.
 *
 * @param array|null $data
 * @param bool       $machinable pg_usps_machinable()
 * @return array service => rate in cents
 */
function pg_usps_rate_parse($data, $machinable)
{
    $rates = array();

    if (!is_array($data) || !isset($data['rateOptions']) || !is_array($data['rateOptions'])) {
        return $rates;
    }

    $services = pg_usps_services();
    $candidates = array();

    foreach ($data['rateOptions'] as $option) {
        if (!is_array($option) || !isset($option['rates'][0]) || !is_array($option['rates'][0])) {
            continue;
        }

        $rate = $option['rates'][0];
        $mail_class = isset($rate['mailClass']) ? (string) $rate['mailClass'] : '';

        if (!isset($services[$mail_class])) {
            continue;
        }

        $fit = pg_usps_rate_fit($rate);

        if (!$fit) {
            continue;
        }

        $price = 0.0;

        foreach (array(
            isset($option['totalPrice']) ? $option['totalPrice'] : null,
            isset($option['totalBasePrice']) ? $option['totalBasePrice'] : null,
            isset($rate['price']) ? $rate['price'] : null,
        ) as $value) {
            if (is_numeric($value) && ((float) $value > 0)) {
                $price = (float) $value;
                break;
            }
        }

        if ($price <= 0) {
            continue;
        }

        $candidates[$services[$mail_class]][] = array(
            'fit'      => $fit,
            'category' => isset($rate['processingCategory']) ? strtoupper((string) $rate['processingCategory']) : '',
            'cents'    => (int) round($price * 100),
        );
    }

    $categories = $machinable ? array('MACHINABLE') : array('NONSTANDARD', 'NON_MACHINABLE', 'NONMACHINABLE');

    foreach ($candidates as $service => $options) {
        $best_fit = max(array_column($options, 'fit'));

        $options = array_filter($options, function ($option) use ($best_fit) {
            return $option['fit'] === $best_fit;
        });

        $of_category = array_filter($options, function ($option) use ($categories) {
            return in_array($option['category'], $categories, true);
        });

        if ($of_category) {
            $options = $of_category;
        }

        $rates[$service] = max(array_column($options, 'cents'));
    }

    return $rates;
}

/**
 * The Service Standards request for one mail class: when a parcel accepted on
 * the given day is delivered to a street address.
 *
 * @param string $origin_zip
 * @param string $destination_zip
 * @param string $ship_date  Y-m-d
 * @param string $mail_class
 * @return string path and query
 */
function pg_usps_delivery_path($origin_zip, $destination_zip, $ship_date, $mail_class)
{
    return '/service-standards/v3/estimates?' . http_build_query(array(
        'originZIPCode'      => pg_usps_zip($origin_zip),
        'destinationZIPCode' => pg_usps_zip($destination_zip),
        'acceptanceDate'     => (string) $ship_date,
        'mailClass'          => (string) $mail_class,
        'destinationType'    => 'STREET',
    ), '', '&', PHP_QUERY_RFC3986);
}

/**
 * The delivery date in a Service Standards answer.
 *
 * @param array|null $data       a list of estimates, or a lone estimate
 * @param string     $mail_class the class asked for
 * @return string Y-m-d, '' when USPS gave none
 */
function pg_usps_delivery_parse($data, $mail_class)
{
    if (!is_array($data)) {
        return '';
    }

    $estimates = isset($data[0]) ? $data : array($data);

    foreach ($estimates as $estimate) {
        if (!is_array($estimate)) {
            continue;
        }

        if (isset($estimate['mailClass']) && ((string) $estimate['mailClass'] !== (string) $mail_class)) {
            continue;
        }

        foreach (array(
            isset($estimate['delivery']['scheduledDeliveryDateTime']) ? $estimate['delivery']['scheduledDeliveryDateTime'] : '',
            isset($estimate['scheduledDeliveryDateTime']) ? $estimate['scheduledDeliveryDateTime'] : '',
        ) as $candidate) {
            if (is_string($candidate) && preg_match('/^(\d{4}-\d{2}-\d{2})/', $candidate, $match)) {
                return $match[1];
            }
        }
    }

    return '';
}

/**
 * The Addresses request for one address.
 *
 * @param array $address address_1, address_2, city, state (two letters),
 *                       zip_code
 * @return string path and query
 */
function pg_usps_address_path($address)
{
    $query = array('streetAddress' => trim((string) $address['address_1']));

    if (trim((string) $address['address_2']) !== '') {
        $query['secondaryAddress'] = trim((string) $address['address_2']);
    }

    if (trim((string) $address['city']) !== '') {
        $query['city'] = trim((string) $address['city']);
    }

    $query['state'] = strtoupper(trim((string) $address['state']));

    if (pg_usps_zip($address['zip_code']) !== '') {
        $query['ZIPCode'] = pg_usps_zip($address['zip_code']);
    }

    return '/addresses/v3/address?' . http_build_query($query, '', '&', PHP_QUERY_RFC3986);
}

/**
 * What an Addresses answer says about the address.
 *
 * @param int        $status
 * @param array|null $data
 * @return array result: 'verified'; 'secondary' (found, but an apartment,
 *               suite or box number is missing or unknown); 'not_found';
 *               'city', 'state' or 'zip_code' (that field is wrong); 'error'
 *               (USPS gave no usable answer),
 *               address: address_1, address_2, city, state, zip_code as USPS
 *               standardized them, for 'verified' and 'secondary' only
 */
function pg_usps_address_parse($status, $data)
{
    $status = (int) $status;

    if (($status >= 200) && ($status <= 299)) {
        // A blank answer must not blank the customer's address.
        if (!is_array($data) || empty($data['address']['streetAddress'])) {
            return array('result' => 'error', 'address' => null);
        }

        $found = $data['address'];
        $zip_code = isset($found['ZIPCode']) ? (string) $found['ZIPCode'] : '';

        if (!empty($found['ZIPPlus4'])) {
            $zip_code .= '-' . $found['ZIPPlus4'];
        }

        $address = array(
            'address_1' => (string) $found['streetAddress'],
            'address_2' => isset($found['secondaryAddress']) ? (string) $found['secondaryAddress'] : '',
            'city'      => isset($found['city']) ? (string) $found['city'] : '',
            'state'     => isset($found['state']) ? (string) $found['state'] : '',
            'zip_code'  => $zip_code,
        );

        $dpv = isset($data['additionalInfo']['DPVConfirmation']) ? strtoupper(trim((string) $data['additionalInfo']['DPVConfirmation'])) : '';

        // 32: the building was found, the unit was not. 22: several
        // addresses matched.
        $codes = array();

        if (isset($data['corrections']) && is_array($data['corrections'])) {
            foreach ($data['corrections'] as $correction) {
                if (is_array($correction) && isset($correction['code'])) {
                    $codes[] = (string) $correction['code'];
                }
            }
        }

        if (($dpv === 'D') || ($dpv === 'S') || in_array('32', $codes, true)) {
            return array('result' => 'secondary', 'address' => $address);
        }

        if (($dpv === 'N') || in_array('22', $codes, true)) {
            return array('result' => 'not_found', 'address' => null);
        }

        return array('result' => 'verified', 'address' => $address);
    }

    // A network problem or a refused token: nothing is known about the
    // address itself.
    if (($status === 0) || ($status === 401) || ($status === 403) || ($status >= 500)) {
        return array('result' => 'error', 'address' => null);
    }

    $text = strtolower(pg_carrier_api_error_text($data, $status));

    if ((strpos($text, 'address not found') !== false) || (strpos($text, 'multiple') !== false)) {
        return array('result' => 'not_found', 'address' => null);
    }

    if (strpos($text, 'invalid city') !== false) {
        return array('result' => 'city', 'address' => null);
    }

    if (strpos($text, 'invalid state') !== false) {
        return array('result' => 'state', 'address' => null);
    }

    if (strpos($text, 'invalid zip') !== false) {
        return array('result' => 'zip_code', 'address' => null);
    }

    if ($status === 404) {
        return array('result' => 'not_found', 'address' => null);
    }

    return array('result' => 'error', 'address' => null);
}
