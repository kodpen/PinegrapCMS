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
 * application in the query, never a form post.
 *
 * @param array $provider
 * @param array $app
 * @param array $params grant_type and the rest (pg_connect_token_request())
 * @return array ok, data, error_code, error
 */
function pg_tiktok_shop_token_request($provider, $app, $params)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/api/outbound/http.php');

    $url = pg_tiktok_shop_token_url($app, $params);

    if ($url === '') {
        return array('ok' => false, 'data' => array(), 'error_code' => '', 'error' => 'TikTok Shop: unsupported grant');
    }

    $result = api_http_request('GET', $url, array(
        'headers'  => array('Accept: application/json'),
        'timeout'  => 20,
        'max_body' => 65536,
        'agent'    => 'connect',
    ));

    if (!$result['ok'] && ((string) $result['body'] === '')) {
        return array('ok' => false, 'data' => array(), 'error_code' => '',
            'error' => pg_connect_clip(($result['error'] !== '') ? $result['error'] : ('HTTP ' . (int) $result['status'])));
    }

    return pg_tiktok_shop_token_answer(json_decode((string) $result['body'], true), time());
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
            lang('Create a custom app under App & Service, choose its markets and seller type, turn on Enable API with the Shop Authorized Information and Logistics Basic scopes, and enter the redirect address below. A custom app made as a connector, or one that reaches 25 sellers, is reviewed by TikTok: about 5 working days for the registration and 7 to 10 days for the development.'),
            lang('Copy the app key as the Client ID, the app secret as the client secret and the service ID here, save, then press Connect and authorize as the shop\'s seller.'),
            lang('TikTok Shop sells in Brazil, France, Germany, Indonesia, Ireland, Italy, Japan, Malaysia, Mexico, the Philippines, Singapore, Spain, Thailand, the United Kingdom, the United States and Vietnam. Turkey is not one; a partner registered in one country is told to choose only its local market.'),
            lang('Try the app on a development shop of Partner Center first: it needs no KYC.'),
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
