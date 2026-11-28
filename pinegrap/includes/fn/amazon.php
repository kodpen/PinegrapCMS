<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Amazon: the provider of connected accounts (includes/connect/providers/amazon.php)
 * and the parts of Amazon's Selling Partner API (SP-API) its marketplace
 * connector reads (includes/api/outbound/connectors/amazon.php).
 *
 * The application is a private one of the seller's own company, registered
 * in Seller Central's Developer Central and authorized there by the seller
 * itself: there is no consent page and no return address. The seller copies
 * the refresh token Amazon shows and pastes it on Connections › Amazon
 * (pg_connect_paste()). Login with Amazon (LWA) renews the access token, an
 * hour long, with the client id and secret in the request's body; the
 * secret has to be rotated every 180 days.
 *
 * SP-API takes the access token in the x-amz-access-token header, without
 * AWS signing, at the endpoint of a region: North America, Europe (Turkey,
 * Germany, the United Kingdom...) or the Far East. One authorization covers
 * the marketplaces of its region; a marketplace account is one country
 * (its marketplace id), and its region follows from it.
 *
 * The pure parts are tested in tests/amazon_test.php.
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
 * Login with Amazon's token endpoint, the same for every region.
 *
 * @return string
 */
function pg_amazon_token_url()
{
    return 'https://api.amazon.com/auth/o2/token';
}

/**
 * The regions of SP-API: key => endpoint and English name.
 *
 * @return array
 */
function pg_amazon_regions()
{
    return array(
        'na' => array('endpoint' => 'https://sellingpartnerapi-na.amazon.com', 'name' => 'North America'),
        'eu' => array('endpoint' => 'https://sellingpartnerapi-eu.amazon.com', 'name' => 'Europe'),
        'fe' => array('endpoint' => 'https://sellingpartnerapi-fe.amazon.com', 'name' => 'Far East'),
    );
}

/**
 * Amazon's marketplaces: marketplace id => country code, domain, currency
 * and region, as Amazon's list of marketplace ids gives them.
 *
 * @return array
 */
function pg_amazon_marketplaces()
{
    return array(
        'A2EUQ1WTGCTBG2' => array('country' => 'CA', 'domain' => 'amazon.ca',     'currency' => 'CAD', 'region' => 'na'),
        'ATVPDKIKX0DER'  => array('country' => 'US', 'domain' => 'amazon.com',    'currency' => 'USD', 'region' => 'na'),
        'A1AM78C64UM0Y8' => array('country' => 'MX', 'domain' => 'amazon.com.mx', 'currency' => 'MXN', 'region' => 'na'),
        'A2Q3Y263D00KWC' => array('country' => 'BR', 'domain' => 'amazon.com.br', 'currency' => 'BRL', 'region' => 'na'),
        'A28R8C7NBKEWEA' => array('country' => 'IE', 'domain' => 'amazon.ie',     'currency' => 'EUR', 'region' => 'eu'),
        'A1RKKUPIHCS9HS' => array('country' => 'ES', 'domain' => 'amazon.es',     'currency' => 'EUR', 'region' => 'eu'),
        'A1F83G8C2ARO7P' => array('country' => 'GB', 'domain' => 'amazon.co.uk',  'currency' => 'GBP', 'region' => 'eu'),
        'A13V1IB3VIYZZH' => array('country' => 'FR', 'domain' => 'amazon.fr',     'currency' => 'EUR', 'region' => 'eu'),
        'AMEN7PMS3EDWL'  => array('country' => 'BE', 'domain' => 'amazon.com.be', 'currency' => 'EUR', 'region' => 'eu'),
        'A1805IZSGTT6HS' => array('country' => 'NL', 'domain' => 'amazon.nl',     'currency' => 'EUR', 'region' => 'eu'),
        'A1PA6795UKMFR9' => array('country' => 'DE', 'domain' => 'amazon.de',     'currency' => 'EUR', 'region' => 'eu'),
        'APJ6JRA9NG5V4'  => array('country' => 'IT', 'domain' => 'amazon.it',     'currency' => 'EUR', 'region' => 'eu'),
        'A2NODRKZP88ZB9' => array('country' => 'SE', 'domain' => 'amazon.se',     'currency' => 'SEK', 'region' => 'eu'),
        'AE08WJ6YKNBMC'  => array('country' => 'ZA', 'domain' => 'amazon.co.za',  'currency' => 'ZAR', 'region' => 'eu'),
        'A1C3SOZRARQ6R3' => array('country' => 'PL', 'domain' => 'amazon.pl',     'currency' => 'PLN', 'region' => 'eu'),
        'ARBP9OOSHTCHU'  => array('country' => 'EG', 'domain' => 'amazon.eg',     'currency' => 'EGP', 'region' => 'eu'),
        'A33AVAJ2PDY3EV' => array('country' => 'TR', 'domain' => 'amazon.com.tr', 'currency' => 'TRY', 'region' => 'eu'),
        'A17E79C6D8DWNP' => array('country' => 'SA', 'domain' => 'amazon.sa',     'currency' => 'SAR', 'region' => 'eu'),
        'A2VIGQ35RCS4UG' => array('country' => 'AE', 'domain' => 'amazon.ae',     'currency' => 'AED', 'region' => 'eu'),
        'A21TJRUUN4KGV'  => array('country' => 'IN', 'domain' => 'amazon.in',     'currency' => 'INR', 'region' => 'eu'),
        'A19VAU5U5O7RUS' => array('country' => 'SG', 'domain' => 'amazon.sg',     'currency' => 'SGD', 'region' => 'fe'),
        'A39IBJ37TRP1C6' => array('country' => 'AU', 'domain' => 'amazon.com.au', 'currency' => 'AUD', 'region' => 'fe'),
        'A1VC38T7YXB528' => array('country' => 'JP', 'domain' => 'amazon.co.jp',  'currency' => 'JPY', 'region' => 'fe'),
    );
}

/**
 * The region of a marketplace id, or ''. Pure.
 *
 * @param string $marketplace_id
 * @return string
 */
function pg_amazon_marketplace_region($marketplace_id)
{
    $marketplaces = pg_amazon_marketplaces();
    $marketplace_id = (string) $marketplace_id;

    return isset($marketplaces[$marketplace_id]) ? $marketplaces[$marketplace_id]['region'] : '';
}

/**
 * The endpoint of a region, or ''. Pure.
 *
 * @param string $region
 * @return string
 */
function pg_amazon_endpoint($region)
{
    $regions = pg_amazon_regions();
    $region = (string) $region;

    return isset($regions[$region]) ? $regions[$region]['endpoint'] : '';
}

/**
 * The region a connection was made for, from its account id
 * (pg_amazon_paste_identity(): "region:eu"), or ''. Pure.
 *
 * @param string $external_id
 * @return string
 */
function pg_amazon_connection_region($external_id)
{
    $external_id = (string) $external_id;

    if (strpos($external_id, 'region:') !== 0) {
        return '';
    }

    $region = substr($external_id, 7);
    $regions = pg_amazon_regions();

    return isset($regions[$region]) ? $region : '';
}

/**
 * Whether a seller id (Seller Central's Merchant Token) has its shape:
 * capital letters and digits. Pure.
 *
 * @param string $seller_id
 * @return bool
 */
function pg_amazon_seller_id_valid($seller_id)
{
    return (bool) preg_match('/^[A-Z0-9]{8,20}$/D', (string) $seller_id);
}

/**
 * The provider definition of connected accounts. The site's own private
 * application: the seller pastes the refresh token it authorized itself
 * ('connect_by' => 'refresh_token'); the account is named by the region
 * whose API accepts the token ('paste_identity').
 *
 * @return array
 */
function pg_amazon_provider()
{
    return array(
        'label'            => 'Amazon',
        'icon'             => 'bi-amazon',
        'connect_by'       => 'refresh_token',
        'paste_identity'   => 'pg_amazon_paste_identity',
        'authorize_url'    => '',
        'token_url'        => pg_amazon_token_url(),
        'issuers'          => array(),
        'identity_scopes'  => array(),
        'identity'         => false,
        'account_label'    => 'Amazon',
        'nonce'            => false,
        'authorize_params' => array(),
        'token_per_scope'  => false,
        'default_ttl'      => 3600,
        'connect_purpose'  => 'amazon',
        'console_url'      => 'https://sellercentral.amazon.com/sellingpartner/developerconsole',
        'options'          => array(),
        'setup'            => array(
            lang('In Seller Central, open Apps and Services › Develop Apps and register as a private developer: an application only for your own company. Amazon reviews the developer profile, which takes one to two weeks.'),
            lang('Ask for the roles Product Listing, Pricing, Inventory and Order Tracking and Direct-to-Consumer Shipping. Buyer names and addresses come only with the roles for them, which Amazon checks further; without them orders come in without an address.'),
            lang('Add an application client of the SP-API type, then copy its LWA client identifier as the Client ID and its client secret here and save.'),
            lang('Press Authorize on the application in Developer Central and copy the refresh token Amazon shows (it begins with Atzr|), then paste it below and press Connect. Authorize once in each region you sell in: North America, Europe or the Far East.'),
            lang('Amazon asks for a new client secret every 180 days: rotate it in Developer Central before it ends and save the new one here.'),
            lang('Amazon\'s Data Protection Policy lets a buyer\'s data be kept at most 30 days after delivery and asks that a leak be reported within 24 hours.'),
        ),
    );
}

/**
 * The message of an SP-API error answer ({"errors": [{"code", "message"}]}),
 * an LWA one ({"error_description"}), or the HTTP status. Pure.
 *
 * @param array $result ok, status, data, error
 * @return string
 */
function pg_amazon_error_text($result)
{
    $data = (isset($result['data']) && is_array($result['data'])) ? $result['data'] : array();

    if (isset($data['errors'][0]) && is_array($data['errors'][0])) {
        $first = $data['errors'][0];
        $message = (isset($first['message']) && is_string($first['message'])) ? trim($first['message']) : '';
        $code = (isset($first['code']) && is_string($first['code'])) ? trim($first['code']) : '';

        if (($message !== '') || ($code !== '')) {
            return mb_substr('Amazon: ' . (($message !== '') ? $message : $code), 0, 255);
        }
    }

    if (isset($data['error_description']) && is_string($data['error_description']) && ($data['error_description'] !== '')) {
        return mb_substr('Amazon: ' . $data['error_description'], 0, 255);
    }

    if (isset($result['error']) && ((string) $result['error'] !== '')) {
        return mb_substr((string) $result['error'], 0, 255);
    }

    return 'Amazon: HTTP ' . (int) (isset($result['status']) ? $result['status'] : 0);
}

/**
 * Whether a failed call is worth trying again later: no answer, a rate
 * limit or a fault on Amazon's side. Pure.
 *
 * @param array $result
 * @return bool
 */
function pg_amazon_retry($result)
{
    $status = isset($result['status']) ? (int) $result['status'] : 0;

    return ($status === 0) || ($status === 429) || ($status >= 500);
}

/**
 * Whether SP-API refused the access token as expired, so a renewed one may
 * be tried once. SP-API answers 403 for it, not 401. Pure.
 *
 * @param array $result
 * @return bool
 */
function pg_amazon_token_expired($result)
{
    if ((int) (isset($result['status']) ? $result['status'] : 0) !== 403) {
        return false;
    }

    return stripos(pg_amazon_error_text($result), 'expired') !== false;
}

/**
 * The marketplaces a getMarketplaceParticipations answer says the seller
 * takes part in, as a select's choices: marketplace id => "domain ·
 * currency", in the order of pg_amazon_marketplaces(). A marketplace this
 * version does not know is left out: its region and currency are unknown.
 * Pure.
 *
 * @param mixed $data
 * @return array
 */
function pg_amazon_marketplace_choices($data)
{
    $taking_part = array();
    $list = (is_array($data) && isset($data['payload']) && is_array($data['payload'])) ? $data['payload'] : array();

    foreach ($list as $entry) {
        $id = (is_array($entry) && isset($entry['marketplace']['id']) && is_scalar($entry['marketplace']['id'])) ? trim((string) $entry['marketplace']['id']) : '';
        $participating = is_array($entry) && isset($entry['participation']['isParticipating']) && ($entry['participation']['isParticipating'] === true);

        if (($id !== '') && $participating) {
            $taking_part[$id] = true;
        }
    }

    $choices = array();

    foreach (pg_amazon_marketplaces() as $id => $marketplace) {
        if (isset($taking_part[$id])) {
            $choices[$id] = $marketplace['domain'] . ' · ' . $marketplace['currency'];
        }
    }

    return $choices;
}

/**
 * A GET to SP-API with an access token. $http replaces api_http_request()
 * in tests: function ($method, $url, $options) answering ok, status, body,
 * error.
 *
 * @param string        $access_token
 * @param string        $url
 * @param callable|null $http
 * @return array ok, status, data (always an array), error
 */
function pg_amazon_get($access_token, $url, $http = null)
{
    if ($http === null) {
        require_once(PG_FUNCTIONS_DIR . '/includes/api/outbound/http.php');

        $http = 'api_http_request';
    }

    $result = call_user_func($http, 'GET', $url, array(
        'headers'  => array('x-amz-access-token: ' . $access_token, 'Accept: application/json'),
        'timeout'  => 20,
        'max_body' => 1048576,
        'agent'    => 'marketplace',
    ));

    $data = json_decode((string) (isset($result['body']) ? $result['body'] : ''), true);

    return array(
        'ok'     => !empty($result['ok']),
        'status' => (int) (isset($result['status']) ? $result['status'] : 0),
        'data'   => is_array($data) ? $data : array(),
        'error'  => isset($result['error']) ? (string) $result['error'] : '',
    );
}

/**
 * Which account a pasted refresh token connects: the first region, in
 * pg_amazon_regions()' order, whose API lists the seller's marketplaces with
 * its access token. One connection a region; a token pasted again for the
 * same region replaces the one kept.
 *
 * @param string        $access_token
 * @param callable|null $http tests' stand-in for api_http_request()
 * @return array ok, id ("region:eu"), label, error
 */
function pg_amazon_paste_identity($access_token, $http = null)
{
    $last = array();

    foreach (pg_amazon_regions() as $region => $meta) {
        $result = pg_amazon_get($access_token, $meta['endpoint'] . '/sellers/v1/marketplaceParticipations', $http);

        if ($result['ok']) {
            return array('ok' => true, 'id' => 'region:' . $region, 'label' => 'Amazon · ' . $meta['name'], 'error' => '');
        }

        $last = $result;

        // No answer or Amazon's own fault says nothing about the region.
        if (pg_amazon_retry($result)) {
            return array('ok' => false, 'id' => '', 'label' => '', 'error' => pg_amazon_error_text($result));
        }
    }

    return array('ok' => false, 'id' => '', 'label' => '',
        'error' => lang('No region of Amazon\'s Selling Partner API accepted the token. Check that the application has the roles it asked for.')
            . ((pg_amazon_error_text($last) !== '') ? ' (' . pg_amazon_error_text($last) . ')' : ''));
}
