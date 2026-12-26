<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * TikTok Shop: the provider of connected accounts
 * (includes/connect/providers/tiktok_shop.php) and the signed calls and
 * parsers its marketplace connector uses
 * (includes/api/outbound/connectors/tiktok_shop.php).
 *
 * The application is the seller's own custom application in TikTok Shop's
 * Partner Center: its app key is the client ID, its app secret the client
 * secret, and its service ID an option of the application. The seller is
 * sent to TikTok's authorize page with the service ID and the state; the
 * code comes back to the redirect URL the application names, and is changed
 * for tokens with a GET to TikTok's own token address, which takes the app
 * key and secret as query parameters and answers inside {code, message,
 * data}. An access token lives 7 days, its refresh token as long as the
 * seller's authorization.
 *
 * Every API call carries the access token in the x-tts-access-token header
 * and is signed: HMAC-SHA256 with the app secret over the secret, the path,
 * the sorted query parameters as key and value, the JSON body and the secret
 * again, with a timestamp at most 5 minutes old.
 *
 * The pure parts are tested in tests/tiktok_shop_test.php.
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
 * The address every API call starts with, in every market.
 *
 * @return string
 */
function pg_tiktok_shop_api_base()
{
    return 'https://open-api.tiktokglobalshop.com';
}

/**
 * Where an authorization code is changed for tokens and a refresh token for
 * a new access token, in every market.
 *
 * @return array get, refresh
 */
function pg_tiktok_shop_token_urls()
{
    return array(
        'get'     => 'https://auth.tiktok-shops.com/api/v2/token/get',
        'refresh' => 'https://auth.tiktok-shops.com/api/v2/token/refresh',
    );
}

/**
 * The markets TikTok Shop sells in, by the region code its shops carry,
 * with each one's currency. Turkey is not one.
 *
 * @return array region => currency
 */
function pg_tiktok_shop_markets()
{
    return array(
        'BR' => 'BRL', 'DE' => 'EUR', 'ES' => 'EUR', 'FR' => 'EUR', 'GB' => 'GBP', 'ID' => 'IDR',
        'IE' => 'EUR', 'IT' => 'EUR', 'JP' => 'JPY', 'MX' => 'MXN', 'MY' => 'MYR', 'PH' => 'PHP',
        'SG' => 'SGD', 'TH' => 'THB', 'US' => 'USD', 'VN' => 'VND',
    );
}

/**
 * The seller's authorize page: the US market has its own host, the rest of
 * the world shares one; '' while the application has no service ID. Pure.
 *
 * @param array $app     pg_connect_app(): options service_id, market
 * @param array $request state, and what other providers read
 * @return string
 */
function pg_tiktok_shop_authorize_url($app, $request)
{
    $options = (is_array($app) && isset($app['options']) && is_array($app['options'])) ? $app['options'] : array();
    $service_id = isset($options['service_id']) ? trim((string) $options['service_id']) : '';

    if (!preg_match('/^[0-9]{1,30}$/', $service_id)) {
        return '';
    }

    $us = isset($options['market']) && (strtoupper(trim((string) $options['market'])) === 'US');

    return 'https://services.' . ($us ? 'us.' : '') . 'tiktokshop.com/open/authorize?'
        . http_build_query(array('service_id' => $service_id, 'state' => (string) $request['state']), '', '&', PHP_QUERY_RFC3986);
}

/**
 * The provider's authorize page, in the shape pg_connect_authorize_url()
 * hands it over ('authorize_builder').
 *
 * @param array $provider
 * @param array $app
 * @param array $request
 * @return string
 */
function pg_tiktok_shop_authorize_builder($provider, $app, $request)
{
    return pg_tiktok_shop_authorize_url($app, $request);
}

/**
 * The address of a token request: the code's or the renewal's, with the app
 * key and secret as query parameters as TikTok asks; '' for another grant.
 * Pure.
 *
 * @param array $app    client_id (app key), client_secret (app secret)
 * @param array $params grant_type and code or refresh_token, as the connect
 *                      layer gives them
 * @return string
 */
function pg_tiktok_shop_token_url($app, $params)
{
    $urls = pg_tiktok_shop_token_urls();
    $grant = isset($params['grant_type']) ? (string) $params['grant_type'] : '';

    $query = array(
        'app_key'    => (string) $app['client_id'],
        'app_secret' => (string) $app['client_secret'],
    );

    // TikTok's own grant name for a code: not the standard
    // authorization_code, which its token address refuses.
    if (($grant === 'authorization_code') && isset($params['code']) && ((string) $params['code'] !== '')) {
        $query['auth_code'] = (string) $params['code'];
        $query['grant_type'] = 'authorized_code';

        return $urls['get'] . '?' . http_build_query($query, '', '&', PHP_QUERY_RFC3986);
    }

    if (($grant === 'refresh_token') && isset($params['refresh_token']) && ((string) $params['refresh_token'] !== '')) {
        $query['refresh_token'] = (string) $params['refresh_token'];
        $query['grant_type'] = 'refresh_token';

        return $urls['refresh'] . '?' . http_build_query($query, '', '&', PHP_QUERY_RFC3986);
    }

    return '';
}

/**
 * TikTok's token answer in the shape pg_connect_token_request() answers:
 * the tokens under the standard names, the absolute expiry turned into
 * expires_in, the granted scopes joined by spaces. Pure.
 *
 * @param array|null $body the decoded JSON
 * @param int        $now
 * @return array ok, data, error_code, error
 */
function pg_tiktok_shop_token_answer($body, $now)
{
    $code = (is_array($body) && isset($body['code'])) ? (int) $body['code'] : -1;
    $data = (is_array($body) && isset($body['data']) && is_array($body['data'])) ? $body['data'] : array();
    $access = isset($data['access_token']) ? (string) $data['access_token'] : '';

    if (($code !== 0) || ($access === '')) {
        $message = (is_array($body) && isset($body['message']) && is_string($body['message']) && ($body['message'] !== ''))
            ? $body['message']
            : 'no token';

        return array(
            'ok'         => false,
            'data'       => array(),
            'error_code' => ($code > 0) ? (string) $code : '',
            'error'      => mb_substr('TikTok Shop: ' . (($code > 0) ? $code . ' ' : '') . $message, 0, 255),
        );
    }

    $expires = isset($data['access_token_expire_in']) ? (int) $data['access_token_expire_in'] : 0;
    $scopes = (isset($data['granted_scopes']) && is_array($data['granted_scopes'])) ? $data['granted_scopes'] : array();

    return array(
        'ok'         => true,
        'data'       => array(
            'access_token'  => $access,
            'refresh_token' => isset($data['refresh_token']) ? (string) $data['refresh_token'] : '',
            'expires_in'    => ($expires > (int) $now) ? ($expires - (int) $now) : 0,
            'scope'         => implode(' ', array_filter(array_map('strval', $scopes), 'strlen')),
        ),
        'error_code' => '',
        'error'      => '',
    );
}

/**
 * A token request to TikTok ('token_request' of the provider): a GET with the
 * application in the query, never a form post. An answer carrying TikTok's
 * own number is a refusal ('refused'), unless it says the service is busy
 * (pg_tiktok_shop_retry()).
 *
 * @param array         $provider
 * @param array         $app
 * @param array         $params grant_type and the rest (pg_connect_token_request())
 * @param callable|null $http   api_http_request() or a test's stand-in
 * @return array ok, data, error_code, error, refused
 */
function pg_tiktok_shop_token_request($provider, $app, $params, $http = null)
{
    $url = pg_tiktok_shop_token_url($app, $params);

    if ($url === '') {
        return array('ok' => false, 'data' => array(), 'error_code' => '', 'error' => 'TikTok Shop: unsupported grant');
    }

    if ($http === null) {
        require_once(PG_FUNCTIONS_DIR . '/includes/api/outbound/http.php');

        $http = 'api_http_request';
    }

    $result = call_user_func($http, 'GET', $url, array(
        'headers'  => array('Accept: application/json'),
        'timeout'  => 20,
        'max_body' => 65536,
        'agent'    => 'connect',
    ));

    if (!$result['ok'] && ((string) $result['body'] === '')) {
        return array('ok' => false, 'data' => array(), 'error_code' => '',
            'error' => pg_connect_clip(($result['error'] !== '') ? $result['error'] : ('HTTP ' . (int) $result['status'])));
    }

    $body = json_decode((string) $result['body'], true);
    $answer = pg_tiktok_shop_token_answer($body, time());

    $answer['refused'] = !$answer['ok'] && ($answer['error_code'] !== '')
        && !pg_tiktok_shop_retry(array('status' => $result['status'], 'data' => $body));

    return $answer;
}

/**
 * The provider definition of connected accounts. The site's own custom
 * application on TikTok Shop's Partner Center; the authorize page and the
 * token address are TikTok's own ('authorize_builder', 'token_request').
 * The seller authorizes once; its shops are read by the connector's test.
 *
 * @return array
 */
function pg_tiktok_shop_provider()
{
    return array(
        'label'             => 'TikTok Shop',
        'icon'              => 'bi-tiktok',
        'authorize_url'     => 'https://services.tiktokshop.com/open/authorize',
        'authorize_builder' => 'pg_tiktok_shop_authorize_builder',
        'token_url'         => 'https://auth.tiktok-shops.com/api/v2/token/get',
        'token_request'     => 'pg_tiktok_shop_token_request',
        'issuers'           => array(),
        'identity_scopes'   => array(),
        'identity'          => false,
        'account_label'     => 'TikTok Shop',
        'nonce'             => false,
        'authorize_params'  => array(),
        'token_per_scope'   => false,
        'default_ttl'       => 604800,
        'connect_purpose'   => 'tiktok_shop',
        'console_url'       => 'https://partner.tiktokshop.com/',
        'options'           => array(
            'service_id' => array(
                'label'   => lang('Service ID'),
                'help'    => lang('Shown beside the app key on your app\'s page under App & Service in Partner Center.'),
                'default' => '',
                'pattern' => '/^[0-9]{1,30}$/',
                'invalid' => lang('A service ID holds digits only.'),
            ),
            'market'     => array(
                'label'   => lang('Partner Center'),
                'help'    => lang('Enter US for an app made in the US Partner Center; leave it empty for one made in the global Partner Center.'),
                'default' => '',
                'pattern' => '/^(US|us)?$/',
                'invalid' => lang('Enter US or leave it empty.'),
            ),
        ),
        'redirect_help'     => lang('Enter this address as the redirect URL of your TikTok Shop app. It has to be an https address.'),
        'setup'             => array(
            lang('Register as a developer in TikTok Shop\'s Partner Center, in the region of your company\'s papers. A compliance review can take three weeks or more.'),
            lang('Create a custom app under App & Service, choose its markets and seller type, turn on Enable API with the Shop Authorized Information, Product Basic, Order Information, Fulfillment Basic and Logistics Basic scopes, and enter the redirect address below. A custom app made as a connector, or one that reaches 25 sellers, is reviewed by TikTok: about 5 working days for the registration and 7 to 10 days for the development.'),
            lang('Copy the app key as the Client ID, the app secret as the client secret and the service ID here, save, then press Connect and authorize as the shop\'s seller.'),
            lang('TikTok Shop sells in Brazil, France, Germany, Indonesia, Ireland, Italy, Japan, Malaysia, Mexico, the Philippines, Singapore, Spain, Thailand, the United Kingdom, the United States and Vietnam. Turkey is not one; a partner registered in one country is told to choose only its local market.'),
            lang('Try the app on a development shop of Partner Center first: it needs no KYC.'),
            lang('Switch on the rule TikTok Shop orders in Contacts › Privacy centre › Retention rules: after its dry run and your yes it anonymises the buyer data of each order 30 days after delivery, or after shipping when no delivery is recorded.'),
            lang('TikTok asks that buyers\' data be deleted within 30 days after the authorization ends; ending it starts nothing here, and the rule with a short period removes the orders that have a day.'),
        ),
    );
}

/* ---------------------------------------------------------------------------
   Signed calls (connectors/tiktok_shop.php)
   --------------------------------------------------------------------------- */

/**
 * The signature of a call: HMAC-SHA256 with the app secret over the secret,
 * the path, every query parameter but sign and access_token sorted by name
 * as name and value, the body unless it is multipart, and the secret again;
 * in lower-case hex. Pure.
 *
 * @param string $secret the app secret
 * @param string $path   such as /authorization/202309/shops
 * @param array  $query  name => value
 * @param string $body   the exact bytes sent, '' for none or multipart
 * @return string
 */
function pg_tiktok_shop_sign($secret, $path, $query, $body = '')
{
    $query = (array) $query;
    unset($query['sign'], $query['access_token']);
    ksort($query, SORT_STRING);

    $input = (string) $path;

    foreach ($query as $name => $value) {
        $input .= $name . $value;
    }

    $input .= (string) $body;

    return hash_hmac('sha256', $secret . $input . $secret, (string) $secret);
}

/**
 * The address of a signed call: the app key, the timestamp and the call's
 * own parameters, then their signature. Pure.
 *
 * @param string $app_key
 * @param string $secret
 * @param string $path
 * @param array  $query the call's own parameters (shop_cipher, page_size …)
 * @param string $body  as pg_tiktok_shop_sign()
 * @param int    $now
 * @return string
 */
function pg_tiktok_shop_signed_url($app_key, $secret, $path, $query, $body, $now)
{
    $query = array_merge(array_map('strval', (array) $query), array('app_key' => (string) $app_key, 'timestamp' => (string) (int) $now));
    $query['sign'] = pg_tiktok_shop_sign($secret, $path, $query, $body);

    return pg_tiktok_shop_api_base() . $path . '?' . http_build_query($query, '', '&', PHP_QUERY_RFC3986);
}

/**
 * The message of a failed call: TikTok's code and message, or the HTTP
 * status. Pure.
 *
 * @param array $result ok, status, data, error
 * @return string
 */
function pg_tiktok_shop_error_text($result)
{
    $data = (isset($result['data']) && is_array($result['data'])) ? $result['data'] : array();
    $code = isset($data['code']) ? (int) $data['code'] : 0;

    if (isset($data['message']) && is_string($data['message']) && ($data['message'] !== '') && ($code !== 0)) {
        return mb_substr('TikTok Shop: ' . $code . ' ' . $data['message'], 0, 255);
    }

    if (isset($result['error']) && ((string) $result['error'] !== '')) {
        return mb_substr((string) $result['error'], 0, 255);
    }

    return 'TikTok Shop: HTTP ' . (int) (isset($result['status']) ? $result['status'] : 0);
}

/**
 * Whether a failed call is worth trying again later: no answer, a rate
 * limit (HTTP 429 or code 36009002), a timeout (36009007), an internal
 * error (36009003) or a fault on TikTok's side. Pure.
 *
 * @param array $result
 * @return bool
 */
function pg_tiktok_shop_retry($result)
{
    $status = (int) (isset($result['status']) ? $result['status'] : 0);
    $code = (isset($result['data']) && is_array($result['data']) && isset($result['data']['code'])) ? (int) $result['data']['code'] : 0;

    return ($status === 0) || ($status === 429) || ($status >= 500) || in_array($code, array(36009002, 36009003, 36009007), true);
}

/**
 * Whether TikTok refused the access token as expired (code 105002), so it
 * is renewed and the call made once more. Pure.
 *
 * @param array $result
 * @return bool
 */
function pg_tiktok_shop_token_expired($result)
{
    return (isset($result['data']) && is_array($result['data']) && isset($result['data']['code']) && ((int) $result['data']['code'] === 105002))
        || ((int) (isset($result['status']) ? $result['status'] : 0) === 401);
}


/* ---------------------------------------------------------------------------
   The seller's choices
   --------------------------------------------------------------------------- */

/**
 * The value of a shop choice: its region and cipher, so an account holds
 * both in its sealed credentials. Pure.
 *
 * @param string $region
 * @param string $cipher
 * @return string
 */
function pg_tiktok_shop_shop_value($region, $cipher)
{
    return strtoupper((string) $region) . ':' . (string) $cipher;
}

/**
 * A shop choice's region and cipher; both '' for a value that is not one.
 * Pure.
 *
 * @param string $value
 * @return array region, cipher
 */
function pg_tiktok_shop_shop_parts($value)
{
    if (!preg_match('/^([A-Z]{2}):([A-Za-z0-9_\-]{1,96})$/', (string) $value, $match)) {
        return array('region' => '', 'cipher' => '');
    }

    return array('region' => $match[1], 'cipher' => $match[2]);
}

/**
 * The shops of Get Authorized Shops as choices, "name · region · currency",
 * the ones in a market TikTok Shop sells in. Pure.
 *
 * @param array $data the answer's data
 * @return array value => name
 */
function pg_tiktok_shop_shop_choices($data)
{
    $markets = pg_tiktok_shop_markets();
    $choices = array();
    $shops = (is_array($data) && isset($data['shops']) && is_array($data['shops'])) ? $data['shops'] : array();

    foreach ($shops as $shop) {
        if (!is_array($shop) || !isset($shop['cipher'], $shop['region'])) {
            continue;
        }

        $region = strtoupper((string) $shop['region']);
        $value = pg_tiktok_shop_shop_value($region, (string) $shop['cipher']);

        if (!isset($markets[$region]) || (pg_tiktok_shop_shop_parts($value)['cipher'] === '')) {
            continue;
        }

        $name = (isset($shop['name']) && trim((string) $shop['name']) !== '') ? trim((string) $shop['name']) : (string) $shop['cipher'];

        $choices[$value] = $name . ' · ' . $region . ' · ' . $markets[$region];
    }

    return $choices;
}

/**
 * The enabled sales warehouses of Get Warehouse List as choices, the
 * default one first; a name another warehouse shares carries its city. Pure.
 *
 * @param array $data the answer's data
 * @return array id => name
 */
function pg_tiktok_shop_warehouse_choices($data)
{
    $rows = (is_array($data) && isset($data['warehouses']) && is_array($data['warehouses'])) ? $data['warehouses'] : array();
    $kept = array();
    $names = array();

    foreach ($rows as $row) {
        if (!is_array($row) || !isset($row['id']) || ((string) $row['id'] === '')
            || (isset($row['effect_status']) && ($row['effect_status'] !== 'ENABLED'))
            || (isset($row['type']) && ($row['type'] !== 'SALES_WAREHOUSE'))) {
            continue;
        }

        $name = (isset($row['name']) && trim((string) $row['name']) !== '') ? trim((string) $row['name']) : (string) $row['id'];
        $names[$name] = isset($names[$name]) ? $names[$name] + 1 : 1;
        $kept[] = array('row' => $row, 'name' => $name, 'default' => !empty($row['is_default']), 'order' => count($kept));
    }

    // The default warehouse first, the rest in TikTok's order (usort is not
    // stable before PHP 8, so the order is compared too).
    usort($kept, function ($a, $b) {
        return ($a['default'] !== $b['default']) ? ((int) $b['default'] - (int) $a['default']) : ($a['order'] - $b['order']);
    });

    $choices = array();

    foreach ($kept as $item) {
        $name = $item['name'];
        $city = (isset($item['row']['address']['city']) && is_string($item['row']['address']['city'])) ? trim($item['row']['address']['city']) : '';

        if (($names[$name] > 1) && ($city !== '')) {
            $name .= ' · ' . $city;
        }

        $choices[(string) $item['row']['id']] = $name;
    }

    return $choices;
}


/* ---------------------------------------------------------------------------
   Categories and their attributes (connectors/tiktok_shop.php)
   --------------------------------------------------------------------------- */

/**
 * The key a shop's categories and their attributes are cached under:
 * "tiktok:GB", one tree a market, as categories and attributes change by
 * market. '' for a region TikTok Shop does not sell in. Pure.
 *
 * @param string $region
 * @return string
 */
function pg_tiktok_shop_category_key($region)
{
    $region = strtoupper((string) $region);

    return isset(pg_tiktok_shop_markets()[$region]) ? 'tiktok:' . $region : '';
}

/**
 * The category tree a market's shops are asked with: US, European and
 * South-East Asian shops must pass v2 (the 7-level tree), the others (BR,
 * MX, JP) the 3-level v1, TikTok's default. A category id belongs to one
 * tree, so the attributes are asked with the same version. Pure.
 *
 * @param string $region
 * @return string
 */
function pg_tiktok_shop_category_version($region)
{
    return in_array(strtoupper((string) $region), array('BR', 'JP', 'MX'), true) ? 'v1' : 'v2';
}

/**
 * A Get Categories answer as the rows of the category cache. TikTok answers
 * a flat list; each row's path is made from its parents (a root's parent is
 * "0"). A leaf the shop may not list in (permission statuses INVITE_ONLY,
 * NON_MAIN_CATEGORY or PROHIBITED, anything but AVAILABLE) is left out, so
 * only a category a product can be created in is offered. An id that is not
 * a number is left out with the categories under it. Pure.
 *
 * @param mixed $data the answer's data
 * @return array remote_id, parent_id, name, path, is_leaf
 */
function pg_tiktok_shop_category_rows($data)
{
    $list = (is_array($data) && isset($data['categories']) && is_array($data['categories'])) ? $data['categories'] : array();
    $nodes = array();

    foreach ($list as $category) {
        $id = (is_array($category) && isset($category['id']) && is_scalar($category['id'])) ? trim((string) $category['id']) : '';

        if ((preg_match('/^[0-9]{1,20}$/', $id) !== 1) || isset($nodes[$id])) {
            continue;
        }

        $parent = (isset($category['parent_id']) && is_scalar($category['parent_id'])) ? trim((string) $category['parent_id']) : '';
        $statuses = (isset($category['permission_statuses']) && is_array($category['permission_statuses'])) ? $category['permission_statuses'] : array();

        $nodes[$id] = array(
            'parent'    => (($parent === '0') || ($parent === $id)) ? '' : $parent,
            'name'      => (isset($category['local_name']) && is_scalar($category['local_name'])) ? trim((string) $category['local_name']) : '',
            'leaf'      => !empty($category['is_leaf']),
            'available' => !$statuses || (array_values(array_unique($statuses)) === array('AVAILABLE')),
        );
    }

    $rows = array();

    foreach ($nodes as $id => $node) {
        // Walk up to the root; a missing parent or a loop leaves the branch
        // out. The tree is seven levels at most, so the walk is short.
        $names = array();
        $step = (string) $id;
        $seen = array();

        while ($step !== '') {
            if (!isset($nodes[$step]) || isset($seen[$step]) || (count($seen) >= 16)) {
                $names = array();
                break;
            }

            $seen[$step] = true;
            array_unshift($names, $nodes[$step]['name']);
            $step = $nodes[$step]['parent'];
        }

        if (!$names || ($node['leaf'] && !$node['available'])) {
            continue;
        }

        $rows[] = array(
            'remote_id' => (string) $id,
            'parent_id' => $node['parent'],
            'name'      => $node['name'],
            'path'      => implode(' > ', $names),
            'is_leaf'   => $node['leaf'] ? 1 : 0,
        );
    }

    return $rows;
}

/**
 * A Get Category Attributes answer as the attribute rows of the category
 * cache. A product attribute is mandatory when TikTok says it always is
 * (its field is spelt is_requried; is_required is read too); one required
 * only on another attribute's value (requirement_conditions) is optional
 * here. A sales attribute (colour, size) is a variant attribute, answered
 * by each product's own option. Customizable, or with no values to choose
 * from, the attribute takes the shop's own text. Measurement templates are
 * not read. Pure.
 *
 * @param mixed $data the answer's data
 * @return array attribute_id, name, mandatory, is_variant, custom_allowed, sort_order, values
 */
function pg_tiktok_shop_attribute_rows($data)
{
    $list = (is_array($data) && isset($data['attributes']) && is_array($data['attributes'])) ? $data['attributes'] : array();
    $rows = array();
    $seen = array();

    foreach ($list as $attribute) {
        $id = (is_array($attribute) && isset($attribute['id']) && is_scalar($attribute['id'])) ? trim((string) $attribute['id']) : '';

        if ((preg_match('/^[0-9]{1,20}$/', $id) !== 1) || isset($seen[$id])) {
            continue;
        }

        $seen[$id] = true;
        $sales = isset($attribute['type']) && ($attribute['type'] === 'SALES_PROPERTY');
        $name = (isset($attribute['name']) && is_scalar($attribute['name'])) ? trim((string) $attribute['name']) : '';
        $values = array();
        $known = array();

        foreach ((isset($attribute['values']) && is_array($attribute['values'])) ? $attribute['values'] : array() as $value) {
            $value_id = (is_array($value) && isset($value['id']) && is_scalar($value['id'])) ? trim((string) $value['id']) : '';
            $text = (is_array($value) && isset($value['name']) && is_scalar($value['name'])) ? trim((string) $value['name']) : '';

            if (($value_id === '') || ($text === '') || isset($known[$value_id])) {
                continue;
            }

            $known[$value_id] = true;
            $values[] = array('id' => $value_id, 'value' => $text);
        }

        $rows[] = array(
            'attribute_id'   => $id,
            'name'           => ($name === '') ? $id : $name,
            'mandatory'      => (!$sales && (!empty($attribute['is_requried']) || !empty($attribute['is_required']))) ? 1 : 0,
            'is_variant'     => $sales ? 1 : 0,
            'custom_allowed' => (!$values || !empty($attribute['is_customizable'])) ? 1 : 0,
            'sort_order'     => count($rows),
            'values'         => $values,
        );
    }

    return $rows;
}


/* ---------------------------------------------------------------------------
   Listings (connectors/tiktok_shop.php, create_listings and listing_status)
   --------------------------------------------------------------------------- */

/**
 * The rate a base price is multiplied by to be in the shop's currency, from
 * the one pg_currency_rate() keeps: base units per one unit of the
 * currency, so the price needs it turned round. Null for a missing or not
 * positive rate. Pure.
 *
 * @param mixed $stored
 * @return float|null
 */
function pg_tiktok_shop_market_rate($stored)
{
    if (!is_numeric($stored) || ((float) $stored <= 0)) {
        return null;
    }

    return 1 / (float) $stored;
}

/**
 * The decimals a price carries in a TikTok Shop currency: none for the yen,
 * the rupiah and the dong, two for the rest. Pure.
 *
 * @param string $currency
 * @return int
 */
function pg_tiktok_shop_currency_decimals($currency)
{
    return in_array(strtoupper((string) $currency), array('IDR', 'JPY', 'VND'), true) ? 0 : 2;
}

/**
 * A price in the shop's currency as TikTok takes it ("12.34", or "1850" in a
 * currency without decimals), or '' for no price. The base price goes
 * through its minor unit first, so 19.99 is 1999 before the rate; the
 * result is rounded, never cut. Pure.
 *
 * @param mixed  $price_major the base price, tax included
 * @param mixed  $rate        pg_tiktok_shop_market_rate()
 * @param string $currency
 * @return string
 */
function pg_tiktok_shop_price($price_major, $rate, $currency)
{
    if (!is_numeric($price_major) || !is_numeric($rate) || ((float) $rate <= 0)) {
        return '';
    }

    $decimals = pg_tiktok_shop_currency_decimals($currency);
    $cents = round(round((float) $price_major * 100, 6));
    $units = round($cents * (float) $rate * pow(10, $decimals) / 100);

    if ($units <= 0) {
        return '';
    }

    return number_format($units / pow(10, $decimals), $decimals, '.', '');
}

/**
 * A package weight from the pounds the product screen keeps, in kilograms to
 * three places as TikTok takes them in every market ("0.5"), or '' for no
 * weight. A weight that rounds to nothing is sent as one gram. Pure.
 *
 * @param mixed $pounds
 * @return string
 */
function pg_tiktok_shop_weight_kg($pounds)
{
    if (!is_numeric($pounds) || ((float) $pounds <= 0)) {
        return '';
    }

    $grams = max(1, round((float) $pounds * 453.59237));

    return rtrim(rtrim(number_format($grams / 1000, 3, '.', ''), '0'), '.');
}

/**
 * Whether the shop's market is one of the EU's, whose seller SKUs follow
 * their own length and characters. Pure.
 *
 * @param string $region
 * @return bool
 */
function pg_tiktok_shop_region_eu($region)
{
    return in_array(strtoupper((string) $region), array('DE', 'ES', 'FR', 'IE', 'IT'), true);
}

/**
 * Why TikTok would refuse a product's code as its seller SKU, or '': in an
 * EU market 6 to 70 letters, digits, spaces and . - _ @ # & * + / ( );
 * elsewhere 1 to 50 characters without a space. The code is never changed:
 * stock and orders are matched on it. Pure.
 *
 * @param string $code
 * @param string $region
 * @return string
 */
function pg_tiktok_shop_sku_problem($code, $region)
{
    $code = (string) $code;
    $length = mb_strlen($code);

    if (pg_tiktok_shop_region_eu($region)) {
        if (($length < 6) || ($length > 70) || (preg_match('~^[A-Za-z0-9 .\-_@#&*+/()]+$~D', $code) !== 1)) {
            return lang(array(
                'string' => 'TikTok Shop takes {var:1} as a product code only with 6 to 70 letters, digits, spaces and . - _ @ # & * + / ( ) in this market. Change the product\'s code first.',
                'vars'   => array($code),
            ));
        }

        return '';
    }

    if (($length < 1) || ($length > 50) || (preg_match('~\s~u', $code) === 1)) {
        return lang(array(
            'string' => 'TikTok Shop takes {var:1} as a product code only with 1 to 50 characters and no space. Change the product\'s code first.',
            'vars'   => array($code),
        ));
    }

    return '';
}

/**
 * Why TikTok would refuse the title in the shop's market, or '': 1 to 255
 * characters in Europe, Japan and the US, 1 to 300 in Brazil and Mexico,
 * 25 to 255 elsewhere. A title is never cut. Pure.
 *
 * @param string $title
 * @param string $region
 * @return string
 */
function pg_tiktok_shop_title_problem($title, $region)
{
    $region = strtoupper((string) $region);
    $length = mb_strlen(trim((string) $title));
    $min = in_array($region, array('DE', 'ES', 'FR', 'GB', 'IE', 'IT', 'JP', 'US', 'BR', 'MX'), true) ? 1 : 25;
    $max = in_array($region, array('BR', 'MX'), true) ? 300 : 255;

    if (($length < $min) || ($length > $max)) {
        return lang(array(
            'string' => 'TikTok Shop takes a title of {var:1} to {var:2} characters in this market; the article\'s has {var:3}.',
            'vars'   => array($min, $max, $length),
        ));
    }

    return '';
}

/**
 * The article's title: a single product's own, else the product group's.
 * Pure.
 *
 * @param array $items mp_listing_items() rows
 * @return string
 */
function pg_tiktok_shop_listing_title($items)
{
    $items = array_values((array) $items);

    if (!$items) {
        return '';
    }

    $title = (count($items) === 1) ? trim((string) $items[0]['title']) : '';

    return ($title !== '') ? $title : trim((string) (isset($items[0]['group_title']) ? $items[0]['group_title'] : $items[0]['title']));
}

/**
 * The article's description as TikTok takes it: the first product's HTML,
 * or the title in a paragraph when it has none; TikTok asks for one. Pure.
 *
 * @param array $items
 * @return string
 */
function pg_tiktok_shop_description($items)
{
    $items = array_values((array) $items);
    $html = $items ? trim((string) $items[0]['description']) : '';

    if ($html === '') {
        return '<p>' . htmlspecialchars(pg_tiktok_shop_listing_title($items), ENT_QUOTES, 'UTF-8') . '</p>';
    }

    return $html;
}

/**
 * The pictures of an article in the order they are uploaded: the first
 * product's, then each other product's not yet named, at most 9, the most
 * a product shows. TikTok Shop is sent the file itself, so a picture on
 * another site is left out while the article has one here. Pure.
 *
 * @param array  $items
 * @param string $base  the site's address, '' for every picture
 * @return array urls
 */
function pg_tiktok_shop_listing_images($items, $base = '')
{
    $urls = array();

    foreach ((array) $items as $item) {
        foreach ((isset($item['images']) && is_array($item['images'])) ? $item['images'] : array() as $url) {
            $url = (string) $url;

            if (($url !== '') && !in_array($url, $urls, true)) {
                $urls[] = $url;
            }
        }
    }

    $here = array_values(array_filter($urls, function ($url) use ($base) {
        return ($base === '') || (strpos($url, $base) === 0);
    }));

    return array_slice($here ? $here : $urls, 0, 9);
}

/**
 * A picture upload's body: the file under "data" and its use, as Upload
 * Product Image takes it. Pure.
 *
 * @param string $file_name
 * @param string $bytes
 * @param string $mime
 * @param string $boundary
 * @return array body, content_type
 */
function pg_tiktok_shop_image_multipart($file_name, $bytes, $mime, $boundary)
{
    $clean = function ($text) {
        return str_replace(array('"', "\r", "\n"), '', (string) $text);
    };

    $body = '--' . $boundary . "\r\n"
        . 'Content-Disposition: form-data; name="use_case"' . "\r\n\r\n"
        . 'MAIN_IMAGE' . "\r\n"
        . '--' . $boundary . "\r\n"
        . 'Content-Disposition: form-data; name="data"; filename="' . $clean($file_name) . '"' . "\r\n"
        . 'Content-Type: ' . $clean($mime) . "\r\n\r\n"
        . (string) $bytes . "\r\n"
        . '--' . $boundary . "--\r\n";

    return array('body' => $body, 'content_type' => 'multipart/form-data; boundary=' . $boundary);
}

/**
 * The type of a picture from its first bytes, of those TikTok takes: JPEG,
 * PNG or WebP, or ''. Pure.
 *
 * @param string $bytes
 * @return string
 */
function pg_tiktok_shop_image_type($bytes)
{
    $bytes = (string) $bytes;

    if (strncmp($bytes, "\xFF\xD8\xFF", 3) === 0) {
        return 'image/jpeg';
    }

    if (strncmp($bytes, "\x89PNG\r\n\x1A\n", 8) === 0) {
        return 'image/png';
    }

    if ((substr($bytes, 0, 4) === 'RIFF') && (substr($bytes, 8, 4) === 'WEBP')) {
        return 'image/webp';
    }

    return '';
}

/**
 * One attribute value as TikTok takes it: the value's id from the list, or
 * its text as a value of the shop's own. Pure.
 *
 * @param array  $attribute mp_listing_value(): id, value_id, custom_value
 * @param string $text_key  'name' for a product attribute, 'value_name' for
 *                          a sales attribute
 * @return array
 */
function pg_tiktok_shop_attribute_value($attribute, $text_key)
{
    $value_id = isset($attribute['value_id']) ? trim((string) $attribute['value_id']) : '';

    if ($value_id !== '') {
        return ($text_key === 'value_name') ? array('value_id' => $value_id) : array('id' => $value_id);
    }

    return array($text_key => trim((string) (isset($attribute['custom_value']) ? $attribute['custom_value'] : '')));
}

/**
 * The body of Create Product or Edit Product for one article. Pure.
 *
 * A product's sales attributes (the category's SALES_PROPERTY ones, $sales)
 * tell its SKUs apart and are sent only for two or more; the other
 * attributes are the product's, taken from the first product, as the
 * article answered them once. Every SKU is the product's code, its stock at
 * the account's warehouse (TikTok takes up to 99,999) and its price in the
 * shop's currency. $sku_ids, code => TikTok's SKU id, keeps a product's SKUs
 * on an edit.
 *
 * @param array $items    mp_listing_items() rows
 * @param array $listing  category_id, category_version, warehouse_id,
 *                        currency, weight (pg_tiktok_shop_weight_kg())
 * @param array $prices   code => pg_tiktok_shop_price()
 * @param array $uris     the uploaded pictures' uris, in order
 * @param array $sales    attribute id => true for a sales attribute
 * @param array $sku_ids  code => TikTok's SKU id
 * @return array
 */
function pg_tiktok_shop_product_body($items, $listing, $prices, $uris, $sales, $sku_ids = array())
{
    $items = array_values((array) $items);
    $several = count($items) > 1;

    $product_attributes = array();

    foreach ($items ? (array) $items[0]['attributes'] : array() as $attribute) {
        $id = (string) $attribute['id'];

        if (isset($sales[$id])) {
            continue;
        }

        $product_attributes[] = array('id' => $id, 'values' => array(pg_tiktok_shop_attribute_value($attribute, 'name')));
    }

    $skus = array();

    foreach ($items as $item) {
        $code = (string) $item['code'];

        $sku = array(
            'seller_sku' => $code,
            'inventory'  => array(array(
                'warehouse_id' => (string) $listing['warehouse_id'],
                'quantity'     => min(99999, max(0, (int) $item['quantity'])),
            )),
            'price'      => array('amount' => (string) $prices[$code], 'currency' => (string) $listing['currency']),
        );

        if (isset($sku_ids[$code]) && ((string) $sku_ids[$code] !== '')) {
            $sku = array('id' => (string) $sku_ids[$code]) + $sku;
        }

        if ($several) {
            $sku['sales_attributes'] = array();

            foreach ((array) $item['attributes'] as $attribute) {
                if (isset($sales[(string) $attribute['id']])) {
                    $sku['sales_attributes'][] = array('id' => (string) $attribute['id']) + pg_tiktok_shop_attribute_value($attribute, 'value_name');
                }
            }
        }

        $skus[] = $sku;
    }

    $images = array();

    foreach ((array) $uris as $uri) {
        $images[] = array('uri' => (string) $uri);
    }

    $body = array(
        'save_mode'        => 'LISTING',
        'title'            => pg_tiktok_shop_listing_title($items),
        'description'      => pg_tiktok_shop_description($items),
        'category_id'      => (string) $listing['category_id'],
        'category_version' => (string) $listing['category_version'],
        'main_images'      => $images,
        'package_weight'   => array('value' => (string) $listing['weight'], 'unit' => 'KILOGRAM'),
        'skus'             => $skus,
    );

    if ($product_attributes) {
        $body['product_attributes'] = $product_attributes;
    }

    return $body;
}

/**
 * Why an article's products cannot be one TikTok product with its SKUs, or
 * '': with two or more, each needs a value of the category's sales
 * attributes, the same ones on each, at most three of them. Pure.
 *
 * @param array $items
 * @param array $sales attribute id => true
 * @return string
 */
function pg_tiktok_shop_variants_problem($items, $sales)
{
    $items = array_values((array) $items);

    if (count($items) < 2) {
        return '';
    }

    $first = null;

    foreach ($items as $item) {
        $ids = array();

        foreach ((array) $item['attributes'] as $attribute) {
            if (isset($sales[(string) $attribute['id']])) {
                $ids[] = (string) $attribute['id'];
            }
        }

        sort($ids);

        if (!$ids) {
            return lang(array(
                'string' => '{var:1} has no value of the category\'s variant attributes (colour, size …), so TikTok Shop cannot tell it from the article\'s other products.',
                'vars'   => array((string) $item['code']),
            ));
        }

        if (count($ids) > 3) {
            return lang('TikTok Shop tells a product\'s variants apart by at most three attributes.');
        }

        if (($first !== null) && ($ids !== $first)) {
            return lang('TikTok Shop needs the same variant attributes on every product of the article.');
        }

        $first = $ids;
    }

    return '';
}

/**
 * The page token of the next page of a Search Products answer, or '' on its
 * last page. Pure.
 *
 * @param mixed $data the answer's data
 * @return string
 */
function pg_tiktok_shop_next_page_token($data)
{
    if (!is_array($data) || !isset($data['next_page_token']) || !is_string($data['next_page_token'])) {
        return '';
    }

    return trim($data['next_page_token']);
}

/**
 * The product a Search Products answer lists one of the codes under, with
 * its SKU ids by code, or null. Pure.
 *
 * @param mixed $data  the answer's data
 * @param array $codes
 * @return array|null product_id, sku_ids
 */
function pg_tiktok_shop_found_product($data, $codes)
{
    $codes = array_map('strval', (array) $codes);

    foreach ((is_array($data) && isset($data['products']) && is_array($data['products'])) ? $data['products'] : array() as $product) {
        $id = (is_array($product) && isset($product['id']) && is_scalar($product['id'])) ? trim((string) $product['id']) : '';

        if (($id === '') || (isset($product['status']) && ($product['status'] === 'DELETED'))) {
            continue;
        }

        $sku_ids = array();

        foreach ((isset($product['skus']) && is_array($product['skus'])) ? $product['skus'] : array() as $sku) {
            if (is_array($sku) && isset($sku['seller_sku'], $sku['id']) && in_array((string) $sku['seller_sku'], $codes, true)) {
                $sku_ids[(string) $sku['seller_sku']] = (string) $sku['id'];
            }
        }

        if ($sku_ids) {
            return array('product_id' => $id, 'sku_ids' => $sku_ids);
        }
    }

    return null;
}

/**
 * TikTok's audit refusal reasons of a Get Product answer, each as "where:
 * why", at most three. Pure.
 *
 * @param mixed $data
 * @return array
 */
function pg_tiktok_shop_audit_reasons($data)
{
    $reasons = array();

    foreach ((is_array($data) && isset($data['audit_failed_reasons']) && is_array($data['audit_failed_reasons'])) ? $data['audit_failed_reasons'] : array() as $failed) {
        if (!is_array($failed)) {
            continue;
        }

        $why = array();

        foreach (array('reasons', 'suggestions') as $field) {
            foreach ((isset($failed[$field]) && is_array($failed[$field])) ? $failed[$field] : array() as $text) {
                if (is_scalar($text) && (trim((string) $text) !== '')) {
                    $why[] = trim((string) $text);
                }
            }
        }

        if (!$why) {
            continue;
        }

        $where = (isset($failed['position']) && is_scalar($failed['position'])) ? trim((string) $failed['position']) : '';
        $reasons[] = mb_substr((($where !== '') ? $where . ': ' : '') . implode(' ', $why), 0, 300);

        if (count($reasons) >= 3) {
            break;
        }
    }

    return $reasons;
}

/**
 * Where a product stands on TikTok Shop, in the shape the listing read
 * takes (mp_sync_listing_row_update()), from its status: ACTIVATE approved
 * with the product id; FAILED, PLATFORM_DEACTIVATED and FREEZE rejected with
 * TikTok's reasons ($reasons, pg_tiktok_shop_audit_reasons()); deactivated
 * by the seller approved and locked; DRAFT, PENDING and SCHEDULED pending;
 * DELETED or anything else unknown. Pure.
 *
 * @param string $status
 * @param string $product_id
 * @param array  $reasons
 * @return array
 */
function pg_tiktok_shop_listing_state($status, $product_id, $reasons = array())
{
    $status = strtoupper((string) $status);

    if (($status === 'ACTIVATE') && ((string) $product_id !== '')) {
        return array('state' => 'approved', 'content_id' => (string) $product_id);
    }

    if (($status === 'SELLER_DEACTIVATED') && ((string) $product_id !== '')) {
        return array('state' => 'approved', 'content_id' => (string) $product_id, 'locked' => true,
            'lock_reason' => lang('deactivated in Seller Center'));
    }

    if ($status === 'FAILED') {
        return array('state' => 'rejected', 'reasons' => $reasons ? $reasons : array(lang('TikTok Shop refused the product in its audit.')));
    }

    if (in_array($status, array('PLATFORM_DEACTIVATED', 'FREEZE'), true)) {
        return array('state' => 'rejected', 'reasons' => $reasons ? $reasons : array(lang('TikTok Shop deactivated the product.')));
    }

    if (in_array($status, array('DRAFT', 'PENDING', 'SCHEDULED'), true)) {
        return array('state' => 'pending');
    }

    return array('state' => 'unknown');
}


/* ---------------------------------------------------------------------------
   Stock and price
   --------------------------------------------------------------------------- */

/**
 * The highest stock Update Inventory takes for a SKU at a warehouse. Pure.
 *
 * @return int
 */
function pg_tiktok_shop_stock_max()
{
    return 999999;
}

/**
 * Where each seller SKU of a Search Products answer is: its product's id and
 * status and its own SKU id, by code. A deleted product is left out. Pure.
 *
 * @param mixed $data the answer's data
 * @return array code => product_id, sku_id, status
 */
function pg_tiktok_shop_sku_index($data)
{
    $index = array();

    foreach ((is_array($data) && isset($data['products']) && is_array($data['products'])) ? $data['products'] : array() as $product) {
        $id = (is_array($product) && isset($product['id']) && is_scalar($product['id'])) ? trim((string) $product['id']) : '';
        $status = (isset($product['status']) && is_string($product['status'])) ? strtoupper($product['status']) : '';

        if (($id === '') || ($status === 'DELETED')) {
            continue;
        }

        foreach ((isset($product['skus']) && is_array($product['skus'])) ? $product['skus'] : array() as $sku) {
            $code = (is_array($sku) && isset($sku['seller_sku']) && is_scalar($sku['seller_sku'])) ? (string) $sku['seller_sku'] : '';
            $sku_id = (is_array($sku) && isset($sku['id']) && is_scalar($sku['id'])) ? trim((string) $sku['id']) : '';

            if (($code !== '') && ($sku_id !== '') && !isset($index[$code])) {
                $index[$code] = array('product_id' => $id, 'sku_id' => $sku_id, 'status' => $status);
            }
        }
    }

    return $index;
}

/**
 * What a product's status lets through: 'all' (stock and price) for a live
 * product, 'stock' while it is a draft, in audit, refused by it or
 * deactivated by the seller (Update Inventory takes those, Update Price only
 * a live one), '' for a product TikTok deactivated or froze. Pure.
 *
 * @param string $status
 * @return string
 */
function pg_tiktok_shop_update_scope($status)
{
    $status = strtoupper((string) $status);

    if ($status === 'ACTIVATE') {
        return 'all';
    }

    return in_array($status, array('DRAFT', 'PENDING', 'FAILED', 'SELLER_DEACTIVATED'), true) ? 'stock' : '';
}

/**
 * The body of Update Inventory for one product: each SKU's quantity at the
 * account's warehouse, held to 0..999,999. No update mode is named, so the
 * warehouse must be one the SKU already has (the one it was listed at).
 * Pure.
 *
 * @param array  $quantities SKU id => quantity
 * @param string $warehouse_id
 * @return array
 */
function pg_tiktok_shop_inventory_body($quantities, $warehouse_id)
{
    $skus = array();

    foreach ((array) $quantities as $sku_id => $quantity) {
        $skus[] = array(
            'id'        => (string) $sku_id,
            'inventory' => array(array(
                'warehouse_id' => (string) $warehouse_id,
                'quantity'     => max(0, min(pg_tiktok_shop_stock_max(), (int) $quantity))
            ))
        );
    }

    return array('skus' => $skus);
}

/**
 * The body of Update Price for one product: each SKU's price in the shop's
 * currency (pg_tiktok_shop_price()). Pure.
 *
 * @param array  $prices SKU id => amount
 * @param string $currency
 * @return array
 */
function pg_tiktok_shop_price_body($prices, $currency)
{
    $skus = array();

    foreach ((array) $prices as $sku_id => $amount) {
        $skus[] = array('id' => (string) $sku_id, 'price' => array('amount' => (string) $amount, 'currency' => (string) $currency));
    }

    return array('skus' => $skus);
}

/**
 * The SKUs an Update Inventory answer refused: it answers code 0 and lists
 * each SKU that failed under data.errors, with a warehouse's own reason
 * under extra_errors. SKU id => message. Pure.
 *
 * @param mixed $data the answer's data
 * @return array
 */
function pg_tiktok_shop_inventory_errors($data)
{
    $errors = array();

    foreach ((is_array($data) && isset($data['errors']) && is_array($data['errors'])) ? $data['errors'] : array() as $error) {
        $sku_id = (is_array($error) && isset($error['detail']['sku_id']) && is_scalar($error['detail']['sku_id'])) ? (string) $error['detail']['sku_id'] : '';

        if ($sku_id === '') {
            continue;
        }

        $first = (isset($error['detail']['extra_errors'][0]) && is_array($error['detail']['extra_errors'][0])) ? $error['detail']['extra_errors'][0] : $error;
        $code = isset($first['code']) ? (int) $first['code'] : 0;
        $message = (isset($first['message']) && is_string($first['message'])) ? $first['message'] : '';

        $errors[$sku_id] = mb_substr('TikTok Shop: ' . trim($code . ' ' . $message), 0, 255);
    }

    return $errors;
}

/**
 * How the next call keeps to TikTok's limit. TikTok publishes no fixed rate
 * and sends no rate header: an answer is either throttled (HTTP 429 or code
 * 36009002), which stops the batch for its Retry-After (seconds or an HTTP
 * date) or a minute, or not, and the next write waits a second, the low end
 * TikTok suggests for standard writes. Pure.
 *
 * @param array $result ok, status, data, headers (lower-case names)
 * @param int   $now
 * @return array wait (microseconds), stop (seconds)
 */
function pg_tiktok_shop_pace($result, $now)
{
    $status = (int) (isset($result['status']) ? $result['status'] : 0);
    $code = (isset($result['data']) && is_array($result['data']) && isset($result['data']['code'])) ? (int) $result['data']['code'] : 0;

    if (($status !== 429) && ($code !== 36009002)) {
        return array('wait' => 1000000, 'stop' => 0);
    }

    $value = (isset($result['headers']['retry-after']) && is_scalar($result['headers']['retry-after'])) ? trim((string) $result['headers']['retry-after']) : '';

    if (($value !== '') && ctype_digit($value)) {
        $after = (int) $value;
    } else {
        $date = ($value !== '') ? strtotime($value) : false;
        $after = ($date !== false) ? ($date - (int) $now) : 60;
    }

    return array('wait' => 0, 'stop' => max(1, min(3600, $after)));
}


/* ---------------------------------------------------------------------------
   Orders and shipment
   --------------------------------------------------------------------------- */

/**
 * The window of last update one order pull asks for: from five minutes
 * before the cursor (the importer skips what it has seen) to now or a week
 * past the cursor, whichever is first. A first pull reads the last week.
 * null when there is nothing to ask. Pure.
 *
 * @param int $since the cursor, 0 before the first pull
 * @param int $now
 * @return array|null array(start, end) in unix seconds
 */
function pg_tiktok_shop_order_window($since, $now)
{
    $since = (int) $since;
    $now = (int) $now;

    if ($since <= 0) {
        $since = $now - 604800;
    }

    $start = max(0, $since - 300);
    $end = min($now, $since + 604800);

    return ($end > $start) ? array($start, $end) : null;
}

/**
 * The most pages of Get Order List one pull reads, 100 orders a page. Pure.
 *
 * @return int
 */
function pg_tiktok_shop_order_pages()
{
    return 20;
}

/**
 * The query of one page of Get Order List: the shop, 100 a page, the oldest
 * change first, so a pass that stops early knows how far it read. Pure.
 *
 * @param string $cipher
 * @param string $token next_page_token of the page before, or ''
 * @return array
 */
function pg_tiktok_shop_orders_query($cipher, $token)
{
    $query = array('shop_cipher' => (string) $cipher, 'page_size' => '100', 'sort_field' => 'update_time', 'sort_order' => 'ASC');

    if ((string) $token !== '') {
        $query['page_token'] = (string) $token;
    }

    return $query;
}

/**
 * Whether an order is not the shop's to import yet: UNPAID (not paid) or
 * ON_HOLD (the buyer may still cancel, and TikTok gives no address). Paying
 * or leaving the hold changes the order, so a later pull brings it. Pure.
 *
 * @param string $status
 * @return bool
 */
function pg_tiktok_shop_order_waits($status)
{
    return in_array(strtoupper(trim((string) $status)), array('UNPAID', 'ON_HOLD'), true);
}

/**
 * A text field of a TikTok answer, trimmed; '' when it is not text. Pure.
 *
 * @param mixed  $row
 * @param string $key
 * @return string
 */
function pg_tiktok_shop_text($row, $key)
{
    return (is_array($row) && isset($row[$key]) && is_scalar($row[$key])) ? trim((string) $row[$key]) : '';
}

/**
 * An amount TikTok sends as a decimal string in the currency's own units
 * ("12.50", "5000") in hundredths, the minor units orders keep, rounded
 * half away from zero; a negative amount counts as its size, 0 when it does
 * not read. Pure.
 *
 * @param mixed $amount
 * @return int
 */
function pg_tiktok_shop_minor($amount)
{
    if (!is_scalar($amount) || !is_numeric($amount)) {
        return 0;
    }

    return (int) abs(round(round((float) $amount * 100, 6)));
}

/**
 * Where a package stands, in the words of an order's status: the order's
 * own status, but for the packages of a partly shipped order their own
 * (TO_FULFILL AWAITING_SHIPMENT, PROCESSING AWAITING_COLLECTION, FULFILLING
 * IN_TRANSIT, COMPLETED DELIVERED), and CANCELLED for a package all of
 * whose lines were cancelled. Pure.
 *
 * @param string $order_status
 * @param array  $lines the package's line items as TikTok gives them
 * @return string
 */
function pg_tiktok_shop_package_status($order_status, $lines)
{
    $order_status = strtoupper(trim((string) $order_status));
    $cancelled = (bool) $lines;
    $package_status = '';

    // The package's status is read from an item it still holds: a cancelled
    // item's own may say CANCELLED while the package goes on.
    foreach ($lines as $line) {
        if (strtoupper(pg_tiktok_shop_text($line, 'display_status')) === 'CANCELLED') {
            continue;
        }

        $cancelled = false;

        if ($package_status === '') {
            $package_status = strtoupper(pg_tiktok_shop_text($line, 'package_status'));
        }
    }

    if ($cancelled || ($order_status === 'CANCELLED')) {
        return 'CANCELLED';
    }

    $words = array(
        'TO_FULFILL' => 'AWAITING_SHIPMENT',
        'PROCESSING' => 'AWAITING_COLLECTION',
        'FULFILLING' => 'IN_TRANSIT',
        'COMPLETED'  => 'DELIVERED',
        'CANCELLED'  => 'CANCELLED',
    );

    if (($order_status === 'PARTIALLY_SHIPPING') && isset($words[$package_status])) {
        return $words[$package_status];
    }

    return mb_substr($order_status, 0, 40);
}

/**
 * Where an order stands in the shop's four words, from the status its
 * package is kept under. Pure.
 *
 * @param string $remote_status
 * @return string open, shipped, delivered or cancelled
 */
function pg_tiktok_shop_order_stage($remote_status)
{
    switch (strtoupper((string) $remote_status)) {
        case 'CANCELLED':
            return 'cancelled';

        case 'AWAITING_COLLECTION':
        case 'IN_TRANSIT':
            return 'shipped';

        case 'DELIVERED':
        case 'COMPLETED':
            return 'delivered';
    }

    return 'open';
}

/**
 * The recipient address of an order in the importer's shape, or an empty
 * array when TikTok gave no street. The administrative areas come from
 * district_info: L0 the country, L1 the state, the deepest of L2 and L3 the
 * city (the UK's post town before it), L4 the district. Pure.
 *
 * @param array $order
 * @return array
 */
function pg_tiktok_shop_order_address($order)
{
    $address = (isset($order['recipient_address']) && is_array($order['recipient_address'])) ? $order['recipient_address'] : array();
    $first = pg_tiktok_shop_text($address, 'address_line1');

    if ($first === '') {
        $first = pg_tiktok_shop_text($address, 'address_detail');
    }

    if ($first === '') {
        return array();
    }

    $levels = array();

    foreach ((isset($address['district_info']) && is_array($address['district_info'])) ? $address['district_info'] : array() as $area) {
        $level = strtoupper(pg_tiktok_shop_text($area, 'address_level'));

        if (($level !== '') && !isset($levels[$level])) {
            $levels[$level] = pg_tiktok_shop_text($area, 'address_name');
        }
    }

    $city = pg_tiktok_shop_text($address, 'post_town');

    foreach (array('L3', 'L2') as $level) {
        if (($city === '') && isset($levels[$level])) {
            $city = $levels[$level];
        }
    }

    $second = array();

    foreach (array('address_line2', 'address_line3', 'address_line4') as $key) {
        if (pg_tiktok_shop_text($address, $key) !== '') {
            $second[] = pg_tiktok_shop_text($address, $key);
        }
    }

    $name = pg_tiktok_shop_text($address, 'name');

    if ($name === '') {
        $name = trim(pg_tiktok_shop_text($address, 'first_name') . ' ' . pg_tiktok_shop_text($address, 'last_name'));
    }

    return array(
        'name'      => $name,
        'company'   => '',
        'address_1' => $first,
        'address_2' => implode(', ', $second),
        'city'      => $city,
        'state'     => isset($levels['L1']) ? $levels['L1'] : '',
        'district'  => isset($levels['L4']) ? $levels['L4'] : '',
        'zip'       => pg_tiktok_shop_text($address, 'postal_code'),
        'country'   => strtoupper(pg_tiktok_shop_text($address, 'region_code')),
        'phone'     => pg_tiktok_shop_text($address, 'phone_number'),
        'email'     => pg_tiktok_shop_text($order, 'buyer_email'),
    );
}

/**
 * The importer's lines of one package: TikTok gives one line item a unit,
 * so the items of one SKU at one price and discount become a line with
 * their count as its quantity. A cancelled item is left out while the
 * package keeps others. The price is the item's original price (with VAT
 * where the market shows prices so), the seller's discount its discount;
 * the platform's discount is TikTok's money and the sales tax TikTok
 * collects is TikTok's, both left out as eBay's are. Pure.
 *
 * @param array $items the package's line items
 * @return array
 */
function pg_tiktok_shop_package_lines($items)
{
    $kept = array();

    foreach ($items as $item) {
        if (strtoupper(pg_tiktok_shop_text($item, 'display_status')) !== 'CANCELLED') {
            $kept[] = $item;
        }
    }

    return pg_tiktok_shop_items_lines($kept ? $kept : $items);
}

/**
 * The lines of a package's items TikTok itself marks cancelled (an item's
 * display status CANCELLED), in pg_tiktok_shop_package_lines()'s shape: the
 * lines mp_import_order() may take off an imported order while the package
 * goes on. An item that is simply not in the answer is not one of them.
 * Pure.
 *
 * @param array $items the package's line items
 * @return array
 */
function pg_tiktok_shop_package_cancelled_lines($items)
{
    $cancelled = array();

    foreach ($items as $item) {
        if (strtoupper(pg_tiktok_shop_text($item, 'display_status')) === 'CANCELLED') {
            $cancelled[] = $item;
        }
    }

    return pg_tiktok_shop_items_lines($cancelled);
}

/**
 * Line items as the importer's lines: the items of one SKU at one price and
 * discount become one line with their count as its quantity. Pure.
 *
 * @param array $items
 * @return array
 */
function pg_tiktok_shop_items_lines($items)
{
    $lines = array();

    foreach ($items as $item) {
        $sku = pg_tiktok_shop_text($item, 'seller_sku');
        $price = pg_tiktok_shop_minor(isset($item['original_price']) ? $item['original_price'] : null);

        if ($price === 0) {
            $price = pg_tiktok_shop_minor(isset($item['sale_price']) ? $item['sale_price'] : null);
        }

        $discount = min($price, pg_tiktok_shop_minor(isset($item['seller_discount']) ? $item['seller_discount'] : null));
        $key = pg_tiktok_shop_text($item, 'sku_id') . '|' . $sku . '|' . $price . '|' . $discount;

        if (isset($lines[$key])) {
            $lines[$key]['quantity']++;
            $lines[$key]['discount_total'] += $discount;
            continue;
        }

        $name = pg_tiktok_shop_text($item, 'product_name');
        $variant = pg_tiktok_shop_text($item, 'sku_name');

        $lines[$key] = array(
            'remote_line_id' => pg_tiktok_shop_text($item, 'id'),
            'code'           => $sku,
            'sku'            => $sku,
            'name'           => ($variant !== '') ? trim($name . ' (' . $variant . ')') : $name,
            'quantity'       => 1,
            'price'          => $price,
            'tax'            => 0,
            'discount'       => $discount,
            'discount_total' => $discount,
            'status'         => in_array(strtoupper(pg_tiktok_shop_text($item, 'package_status')), array('PROCESSING', 'FULFILLING', 'COMPLETED'), true) ? 'shipped' : '',
        );
    }

    return array_values($lines);
}

/**
 * One order of Get Order Detail as the packages mp_import_order() takes: a
 * package each TikTok package its line items name, keyed on the package id,
 * the order's items without one under the order's id. An order still
 * UNPAID or ON_HOLD gives none; it comes back when it changes.
 *
 * Amounts are in the order's currency, in hundredths. The shipping is the
 * order's shipping fee before discounts less the seller's own shipping
 * discounts, on the order's first package not cancelled (the first of all
 * when every one is). A parcel TikTok's carrier
 * took (shipping type TIKTOK) comes with its tracking number; the shop's own
 * parcels are reported to TikTok, never read back as TikTok's. An order
 * without a street is imported with $no_address as its notice. Only what
 * delivering the order needs is kept of the buyer. Pure.
 *
 * @param array  $order
 * @param string $currency   the shop's, when the order names none
 * @param string $no_address the notice of an order without an address
 * @return array
 */
function pg_tiktok_shop_order_packages($order, $currency, $no_address)
{
    $order_id = pg_tiktok_shop_text($order, 'id');
    $status = strtoupper(pg_tiktok_shop_text($order, 'status'));

    if (($order_id === '') || ($status === '') || pg_tiktok_shop_order_waits($status)) {
        return array();
    }

    $groups = array_fill_keys(pg_tiktok_shop_order_package_ids($order), array());

    foreach ((isset($order['line_items']) && is_array($order['line_items'])) ? $order['line_items'] : array() as $item) {
        if (!is_array($item)) {
            continue;
        }

        $id = pg_tiktok_shop_text($item, 'package_id');
        $groups[($id !== '') ? $id : $order_id][] = $item;
    }

    $payment = (isset($order['payment']) && is_array($order['payment'])) ? $order['payment'] : array();
    $order_currency = strtoupper(pg_tiktok_shop_text($payment, 'currency'));
    $order_currency = ($order_currency !== '') ? $order_currency : strtoupper((string) $currency);

    $fee = isset($payment['original_shipping_fee']) ? $payment['original_shipping_fee'] : (isset($payment['shipping_fee']) ? $payment['shipping_fee'] : null);
    $shipping = max(0, pg_tiktok_shop_minor($fee)
        - pg_tiktok_shop_minor(isset($payment['shipping_fee_seller_discount']) ? $payment['shipping_fee_seller_discount'] : null)
        - pg_tiktok_shop_minor(isset($payment['shipping_fee_cofunded_discount']) ? $payment['shipping_fee_cofunded_discount'] : null));

    $address = pg_tiktok_shop_order_address($order);
    $billing = $address ? $address : array_fill_keys(array('name', 'company', 'address_1', 'address_2', 'city', 'state', 'district', 'zip', 'country', 'phone', 'email'), '');
    $recipient = (isset($order['recipient_address']) && is_array($order['recipient_address'])) ? $order['recipient_address'] : array();
    $first_name = pg_tiktok_shop_text($recipient, 'first_name');
    $last_name = pg_tiktok_shop_text($recipient, 'last_name');

    if (($first_name === '') && isset($address['name'])) {
        $first_name = $address['name'];
    }

    $by_tiktok = strtoupper(pg_tiktok_shop_text($order, 'shipping_type')) === 'TIKTOK';
    $packages = array();

    foreach ($groups as $package_id => $items) {
        $lines = pg_tiktok_shop_package_lines($items);

        if (!$lines) {
            continue;
        }

        $package_status = pg_tiktok_shop_package_status($status, $items);

        $package = array(
            'remote_order_id'   => $order_id,
            'remote_package_id' => (string) $package_id,
            'remote_status'     => $package_status,
            // The update time, on the scale the pull is asked on: "Try again"
            // moves the pull cursor back to it.
            'placed_at'         => isset($order['update_time']) ? (int) $order['update_time'] : 0,
            // When the buyer placed it: the order is dated by this.
            'ordered_at'        => isset($order['create_time']) ? (int) $order['create_time'] : 0,
            'currency'          => $order_currency,
            'customer'          => array(
                'first_name' => $first_name,
                'last_name'  => $last_name,
                'email'      => pg_tiktok_shop_text($order, 'buyer_email'),
                'phone'      => isset($address['phone']) ? $address['phone'] : '',
                'company'    => '',
            ),
            'billing'           => $billing,
            'shipping_address'  => $address,
            'shipping_cost'     => 0,
            'lines'             => $lines,
            // The items TikTok marks cancelled, for a package already
            // imported (mp_tiktok_shop_order_line_cancels()).
            'cancelled_lines'   => pg_tiktok_shop_package_cancelled_lines($items),
        );

        if ($by_tiktok) {
            foreach ($items as $item) {
                $number = pg_tiktok_shop_text($item, 'tracking_number');

                if ($number !== '') {
                    $carrier = pg_tiktok_shop_text($item, 'shipping_provider_name');
                    $package['tracking'] = array('number' => $number, 'carrier' => ($carrier !== '') ? $carrier : pg_tiktok_shop_text($order, 'shipping_provider'));
                    break;
                }
            }
        }

        if (!$address && ($package_status !== 'CANCELLED')) {
            $package['notice'] = (string) $no_address;
        }

        $packages[] = $package;
    }

    // The shipping goes on the first package that is not cancelled: no order
    // is written for a cancelled one, so on it the shipping would be lost.
    foreach ($packages as $index => $package) {
        if ($package['remote_status'] !== 'CANCELLED') {
            $packages[$index]['shipping_cost'] = $shipping;
            return $packages;
        }
    }

    if ($packages) {
        $packages[0]['shipping_cost'] = $shipping;
    }

    return $packages;
}

/**
 * The package ids an order's detail names: each of its packages, then each
 * line item's package, the order's own id for an item without one (the key
 * pg_tiktok_shop_order_packages() gives such items). Pure.
 *
 * @param array $order Get Order Detail's order
 * @return array
 */
function pg_tiktok_shop_order_package_ids($order)
{
    $order_id = pg_tiktok_shop_text($order, 'id');
    $ids = array();

    foreach ((isset($order['packages']) && is_array($order['packages'])) ? $order['packages'] : array() as $package) {
        $id = is_array($package) ? pg_tiktok_shop_text($package, 'id') : '';

        if ($id !== '') {
            $ids[$id] = true;
        }
    }

    foreach ((isset($order['line_items']) && is_array($order['line_items'])) ? $order['line_items'] : array() as $item) {
        if (!is_array($item)) {
            continue;
        }

        $id = pg_tiktok_shop_text($item, 'package_id');
        $id = ($id !== '') ? $id : $order_id;

        if ($id !== '') {
            $ids[$id] = true;
        }
    }

    return array_map('strval', array_keys($ids));
}

/**
 * The earlier packages of an order that its detail no longer names, as
 * CANCELLED packages for mp_import_order(). TikTok gives a package to items
 * imported under the order's id, and a split in Seller Center replaces a
 * package with new ones; the detail then names only the new ids and never
 * the old one again. Answered cancelled, the old package's local order is
 * cancelled and its stock given back (mp_order_cancellations_first() puts
 * it before the new packages), as Trendyol's split works.
 *
 * $earlier holds map rows (remote_order_id, remote_package_id,
 * remote_status) of this order, and of any other order that names one of
 * this order's packages. An order one of whose packages another order holds
 * was combined with it: its earlier packages are left as they are, as
 * cancelling them would leave its items in no order at all. A row already
 * CANCELLED is not answered again. An order still waiting, or whose detail
 * names no package, answers none. Pure.
 *
 * @param array $order   Get Order Detail's order
 * @param array $earlier map rows of the account
 * @return array
 */
function pg_tiktok_shop_vanished_packages($order, $earlier)
{
    $order_id = pg_tiktok_shop_text($order, 'id');
    $status = strtoupper(pg_tiktok_shop_text($order, 'status'));
    $named = array_fill_keys(pg_tiktok_shop_order_package_ids($order), true);

    if (($order_id === '') || ($status === '') || pg_tiktok_shop_order_waits($status) || !$named) {
        return array();
    }

    $gone = array();

    foreach (is_array($earlier) ? $earlier : array() as $row) {
        if (!is_array($row)) {
            continue;
        }

        $row_order = pg_tiktok_shop_text($row, 'remote_order_id');
        $row_package = pg_tiktok_shop_text($row, 'remote_package_id');

        if ($row_package === '') {
            continue;
        }

        if (isset($named[$row_package])) {
            if ($row_order !== $order_id) {
                return array();
            }

            continue;
        }

        if (($row_order === $order_id) && (strtoupper(pg_tiktok_shop_text($row, 'remote_status')) !== 'CANCELLED')) {
            $gone[$row_package] = true;
        }
    }

    $packages = array();

    foreach (array_keys($gone) as $package_id) {
        $packages[] = array(
            'remote_order_id'   => $order_id,
            'remote_package_id' => (string) $package_id,
            'remote_status'     => 'CANCELLED',
            'placed_at'         => isset($order['update_time']) ? (int) $order['update_time'] : 0,
            'ordered_at'        => isset($order['create_time']) ? (int) $order['create_time'] : 0,
            'currency'          => '',
            'customer'          => array('first_name' => '', 'last_name' => '', 'email' => '', 'phone' => '', 'company' => ''),
            'billing'           => array(),
            'shipping_address'  => array(),
            'shipping_cost'     => 0,
            'lines'             => array(),
        );
    }

    return $packages;
}

/**
 * A carrier name as it is compared with TikTok's shipping providers: lower
 * case letters and digits only, Turkish and accented letters folded. Pure.
 *
 * @param string $name
 * @return string
 */
function pg_tiktok_shop_carrier_key($name)
{
    $name = mb_strtolower(trim((string) $name), 'UTF-8');
    $name = strtr($name, array('ç' => 'c', 'ğ' => 'g', 'ı' => 'i', 'ö' => 'o', 'ş' => 's', 'ü' => 'u', 'ä' => 'a', 'é' => 'e', 'è' => 'e', 'á' => 'a', 'ó' => 'o', 'í' => 'i', 'ñ' => 'n', 'ã' => 'a', 'ê' => 'e'));

    return (string) preg_replace('/[^a-z0-9]+/', '', $name);
}

/**
 * The shipping provider of the package's delivery option a parcel's carrier
 * is: a provider whose name is one of the carrier's names, else the one
 * provider whose name starts with one ("DHL" for "DHL Parcel UK"). Answers
 * the provider's id, or '' with the providers that matched alike (none, or
 * several). Pure.
 *
 * @param array $providers Get Shipping Providers' data.shipping_providers
 * @param array $names     the carrier's names: as the order screen shows it, its list name and aliases
 * @return array id, name, several (names)
 */
function pg_tiktok_shop_provider_match($providers, $names)
{
    $keys = array();

    foreach ($names as $name) {
        $key = pg_tiktok_shop_carrier_key($name);

        if (strlen($key) >= 2) {
            $keys[$key] = true;
        }
    }

    $exact = array();
    $prefix = array();

    foreach (is_array($providers) ? $providers : array() as $provider) {
        $id = pg_tiktok_shop_text($provider, 'id');
        $name = pg_tiktok_shop_text($provider, 'name');
        $key = pg_tiktok_shop_carrier_key($name);

        if (($id === '') || ($key === '')) {
            continue;
        }

        if (isset($keys[$key])) {
            $exact[$id] = $name;
            continue;
        }

        foreach (array_keys($keys) as $wanted) {
            if (strpos($key, (string) $wanted) === 0) {
                $prefix[$id] = $name;
                break;
            }
        }
    }

    $found = $exact ? $exact : $prefix;

    if (count($found) === 1) {
        return array('id' => (string) key($found), 'name' => (string) reset($found), 'several' => array());
    }

    return array('id' => '', 'name' => '', 'several' => array_values($found));
}

/**
 * The names of the providers TikTok offers, for a refusal. Pure.
 *
 * @param array $providers
 * @return array
 */
function pg_tiktok_shop_provider_names($providers)
{
    $names = array();

    foreach (is_array($providers) ? $providers : array() as $provider) {
        $name = pg_tiktok_shop_text($provider, 'name');

        if ($name !== '') {
            $names[] = $name;
        }
    }

    return $names;
}

/**
 * The tracking number a package Get Package Detail shows past TO_FULFILL
 * was shipped with ('' when it names none), or null for a package still to
 * be shipped. Pure.
 *
 * @param mixed $data Get Package Detail's data
 * @return string|null
 */
function pg_tiktok_shop_package_shipped($data)
{
    $status = strtoupper(pg_tiktok_shop_text($data, 'package_status'));

    if (!in_array($status, array('PROCESSING', 'FULFILLING', 'COMPLETED'), true)) {
        return null;
    }

    return pg_tiktok_shop_text($data, 'tracking_number');
}

/**
 * The body of Ship Package for a parcel the seller ships itself. Pure.
 *
 * @param string $number
 * @param string $provider_id
 * @return array
 */
function pg_tiktok_shop_ship_body($number, $provider_id)
{
    return array('self_shipment' => array(
        'tracking_number'      => mb_substr(trim((string) $number), 0, 100),
        'shipping_provider_id' => (string) $provider_id,
    ));
}
