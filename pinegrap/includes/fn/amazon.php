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
            lang('Switch on the rule Amazon orders in Contacts › Privacy centre › Retention rules: after its dry run and your yes it anonymises the buyer data of each order 30 days after delivery, or after shipping when no delivery is recorded.'),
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
 * Whether a failed call of a batch waits for a later pass rather than being
 * a verdict on its item: pg_amazon_retry(), or no connection or no access
 * token (status -1, mp_amazon_api_call()), which says nothing of the item
 * and would otherwise refuse every one of the batch. Pure.
 *
 * @param array $result
 * @return bool
 */
function pg_amazon_waits($result)
{
    return pg_amazon_retry($result) || ((int) (isset($result['status']) ? $result['status'] : 0) === -1);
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

    // The reason usually comes in details, beside the general "Access to
    // requested resource is denied." message.
    $details = (isset($result['data']['errors'][0]['details']) && is_string($result['data']['errors'][0]['details']))
        ? $result['data']['errors'][0]['details'] : '';

    return (stripos(pg_amazon_error_text($result), 'expired') !== false) || (stripos($details, 'expired') !== false);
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
 * @param int           $max_body bytes of the answer kept
 * @return array ok, status, data (always an array), error
 */
function pg_amazon_get($access_token, $url, $http = null, $max_body = 1048576)
{
    return pg_amazon_request($access_token, 'GET', $url, null, $http, $max_body);
}

/**
 * A call to SP-API with an access token; $body, when given, goes as JSON
 * (putListingsItem). $http replaces api_http_request() in tests.
 *
 * @param string        $access_token
 * @param string        $method
 * @param string        $url
 * @param array|null    $body
 * @param callable|null $http
 * @param int           $max_body bytes of the answer kept
 * @return array ok, status, data (always an array), error
 */
function pg_amazon_request($access_token, $method, $url, $body = null, $http = null, $max_body = 1048576)
{
    if ($http === null) {
        require_once(PG_FUNCTIONS_DIR . '/includes/api/outbound/http.php');

        $http = 'api_http_request';
    }

    // A larger answer (the product types of a marketplace) is given more time.
    $options = array(
        'headers'  => array('x-amz-access-token: ' . $access_token, 'Accept: application/json'),
        'timeout'  => ($max_body > 1048576) ? 60 : 20,
        'max_body' => (int) $max_body,
        'agent'    => 'marketplace',
        // The rate limit of the operation comes back in x-amzn-RateLimit-Limit.
        'response_headers' => true,
    );

    if ($body !== null) {
        $options['headers'][] = 'Content-Type: application/json';
        $options['body'] = json_encode($body, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }

    $result = call_user_func($http, (string) $method, $url, $options);

    $data = json_decode((string) (isset($result['body']) ? $result['body'] : ''), true);

    return array(
        'ok'     => !empty($result['ok']),
        'status' => (int) (isset($result['status']) ? $result['status'] : 0),
        'data'   => is_array($data) ? $data : array(),
        'error'  => isset($result['error']) ? (string) $result['error'] : '',
        'headers' => (isset($result['headers']) && is_array($result['headers'])) ? $result['headers'] : array(),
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


/* ---------------------------------------------------------------------------
   Product types (connectors/amazon.php): Amazon's categories
   --------------------------------------------------------------------------- */

/**
 * The key a marketplace account's product types are cached under: the types
 * and their attributes change by country, so one key a marketplace,
 * "amazon:A33AVAJ2PDY3EV" (21 characters of the column's 30). An account
 * with no marketplace chosen answers '', the provider's key then. Pure.
 *
 * @param string $marketplace_id
 * @return string
 */
function pg_amazon_category_key($marketplace_id)
{
    $marketplace_id = trim((string) $marketplace_id);

    return isset(pg_amazon_marketplaces()[$marketplace_id]) ? 'amazon:' . $marketplace_id : '';
}

/**
 * Whether a text is an Amazon product type's name (SHIRT, HOME_BED_AND_BATH):
 * capitals, digits and underscores, at most 64. Pure.
 *
 * @param string $name
 * @return bool
 */
function pg_amazon_product_type_valid($name)
{
    return preg_match('/^[A-Z0-9_]{1,64}$/D', (string) $name) === 1;
}

/**
 * A searchDefinitionsProductTypes answer as the rows of the category cache:
 * each product type is a leaf with no parent, its display name the name and
 * "display name (NAME)" the path, so either finds it on the Listings view's
 * category search. Amazon's types have no tree. Pure.
 *
 * @param mixed $data
 * @return array rows of remote_id, parent_id, name, path, is_leaf
 */
function pg_amazon_product_type_rows($data)
{
    $rows = array();
    $seen = array();
    $list = (is_array($data) && isset($data['productTypes']) && is_array($data['productTypes'])) ? $data['productTypes'] : array();

    foreach ($list as $type) {
        $name = (is_array($type) && isset($type['name']) && is_scalar($type['name'])) ? trim((string) $type['name']) : '';

        if (!pg_amazon_product_type_valid($name) || isset($seen[$name])) {
            continue;
        }

        $seen[$name] = true;
        $display = (isset($type['displayName']) && is_scalar($type['displayName'])) ? trim((string) $type['displayName']) : '';
        $display = ($display === '') ? $name : $display;

        $rows[] = array(
            'remote_id' => $name,
            'parent_id' => '',
            'name'      => $display,
            'path'      => ($display === $name) ? $name : ($display . ' (' . $name . ')'),
            'is_leaf'   => 1,
        );
    }

    return $rows;
}

/**
 * The address of a product type's JSON Schema in a getDefinitionsProductType
 * answer (schema.link.resource), or '' when it is missing or not https.
 * Pure.
 *
 * @param mixed $data
 * @return string
 */
function pg_amazon_schema_url($data)
{
    $url = (is_array($data) && isset($data['schema']['link']['resource']) && is_string($data['schema']['link']['resource'])) ? trim($data['schema']['link']['resource']) : '';

    return (stripos($url, 'https://') === 0) ? $url : '';
}

/**
 * The required attributes the listing fills from the shop's own data and
 * never asks the seller: the title, the barcode and the ASIN it matches,
 * price, stock, condition, pictures and description. Pure.
 *
 * @return array attribute name => true
 */
function pg_amazon_filled_attributes()
{
    $names = array(
        'item_name', 'externally_assigned_product_identifier', 'merchant_suggested_asin',
        'supplier_declared_has_product_identifier_exemption', 'purchasable_offer', 'list_price',
        'fulfillment_availability', 'condition_type', 'product_description', 'main_product_image_locator',
        'skip_offer', 'parentage_level', 'child_parent_sku_relationship', 'variation_theme',
    );

    for ($i = 1; $i <= 8; $i++) {
        $names[] = 'other_product_image_locator_' . $i;
    }

    return array_fill_keys($names, true);
}

/**
 * One scalar shape of a schema node: 'text' (a string), 'number' (number or
 * integer), 'boolean', or '' for any other; anyOf and oneOf branches count
 * when every branch is a scalar. The enum values of the node and its
 * branches are added to $values (value => name); $open is set when a branch
 * takes any text. Pure.
 *
 * @param mixed $node
 * @param array $values
 * @param bool  $open
 * @return string
 */
function pg_amazon_value_shape($node, &$values, &$open)
{
    if (!is_array($node)) {
        return '';
    }

    foreach (array('anyOf', 'oneOf') as $key) {
        if (isset($node[$key]) && is_array($node[$key]) && $node[$key]) {
            $shape = '';

            foreach ($node[$key] as $branch) {
                $one = pg_amazon_value_shape($branch, $values, $open);

                if ($one === '') {
                    return '';
                }

                $shape = ($shape === '' || $shape === $one) ? $one : 'text';
            }

            return $shape;
        }
    }

    $type = isset($node['type']) && is_string($node['type']) ? $node['type'] : '';

    if ($type === 'boolean') {
        return 'boolean';
    }

    if (!in_array($type, array('string', 'number', 'integer'), true)) {
        return '';
    }

    if (isset($node['enum']) && is_array($node['enum']) && $node['enum']) {
        $names = (isset($node['enumNames']) && is_array($node['enumNames'])) ? array_values($node['enumNames']) : array();

        foreach (array_values($node['enum']) as $index => $value) {
            if (!is_scalar($value) || ((string) $value === '')) {
                continue;
            }

            $name = (isset($names[$index]) && is_scalar($names[$index]) && (trim((string) $names[$index]) !== '')) ? trim((string) $names[$index]) : (string) $value;
            $values[(string) $value] = $name;
        }
    } else {
        $open = true;
    }

    return ($type === 'string') ? 'text' : 'number';
}

/**
 * A product type's JSON Schema (getDefinitionsProductType's schema link,
 * requirements LISTING) as attribute rows of the category cache: its
 * required attributes, minus those the listing fills itself
 * (pg_amazon_filled_attributes()), of the shapes the pairing screen holds.
 * Each attribute is an array of objects whose "value" is text, a number, a
 * yes/no or a choice from a list; marketplace_id and language_tag beside it
 * are filled by the listing. A required attribute of another shape (a
 * value with its unit, several parts) is left out here and named by the
 * listing. Pure.
 *
 * @param mixed $schema
 * @return array rows of attribute_id, name, mandatory, is_variant, custom_allowed, sort_order, values
 */
function pg_amazon_attribute_rows($schema)
{
    $rows = array();
    $required = (is_array($schema) && isset($schema['required']) && is_array($schema['required'])) ? $schema['required'] : array();
    $properties = (is_array($schema) && isset($schema['properties']) && is_array($schema['properties'])) ? $schema['properties'] : array();
    $filled = pg_amazon_filled_attributes();
    $seen = array();

    foreach ($required as $name) {
        if (!is_string($name) || (preg_match('/^[a-z0-9_]{1,64}$/', $name) !== 1) || isset($filled[$name]) || isset($seen[$name])
            || !isset($properties[$name])) {
            continue;
        }

        $seen[$name] = true;
        $row = pg_amazon_attribute_row($name, $properties[$name]);

        if ($row !== null) {
            unset($row['shape']);
            $row['sort_order'] = count($rows);
            $rows[] = $row;
        }
    }

    return $rows;
}


/**
 * One schema property as an attribute row of the category cache, or null
 * when its items are of a shape the pairing screen does not hold: anything
 * beside "value", marketplace_id and language_tag, or a value that is not
 * text, a number, a yes/no or a choice from a list. Pure.
 *
 * @param string $name
 * @param mixed  $property
 * @return array|null
 */
function pg_amazon_attribute_row($name, $property)
{
    if (!is_array($property)) {
        return null;
    }

    $parts = (isset($property['items']['properties']) && is_array($property['items']['properties'])) ? $property['items']['properties'] : array();

    if (!isset($parts['value']) || array_diff(array_keys($parts), array('value', 'marketplace_id', 'language_tag'))) {
        return null;
    }

    $values = array();
    $open = false;
    $shape = pg_amazon_value_shape($parts['value'], $values, $open);

    if ($shape === '') {
        return null;
    }

    if ($shape === 'boolean') {
        $values = array('true' => lang('Yes'), 'false' => lang('No'));
        $open = false;
    }

    $list = array();

    foreach ($values as $id => $text) {
        $list[] = array('id' => (string) $id, 'value' => $text);
    }

    return array(
        'attribute_id'   => (string) $name,
        'name'           => pg_amazon_attribute_title($name, $property),
        'mandatory'      => 1,
        'is_variant'     => 0,
        'custom_allowed' => ($open || !$list) ? 1 : 0,
        'sort_order'     => 0,
        'values'         => $list,
        'shape'          => $shape,
    );
}

/**
 * A schema property's title in the marketplace's language, else its name.
 * Pure.
 *
 * @param string $name
 * @param mixed  $property
 * @return string
 */
function pg_amazon_attribute_title($name, $property)
{
    $title = (is_array($property) && isset($property['title']) && is_scalar($property['title'])) ? trim((string) $property['title']) : '';

    return ($title === '') ? (string) $name : $title;
}


/* ---------------------------------------------------------------------------
   Offers on catalogue products (connectors/amazon.php): searchCatalogItems,
   putListingsItem with LISTING_OFFER_ONLY, getListingsItem
   --------------------------------------------------------------------------- */

/**
 * Whether a run of digits is a GTIN (EAN-8, UPC-A, EAN-13, GTIN-14) whose
 * last digit is its check digit. Pure.
 *
 * @param string $digits
 * @return bool
 */
function pg_amazon_gtin_valid($digits)
{
    $digits = (string) $digits;

    if (preg_match('/^(\d{8}|\d{12}|\d{13}|\d{14})$/D', $digits) !== 1) {
        return false;
    }

    // Weights 3 and 1 from the right, the check digit left out.
    $sum = 0;
    $body = substr($digits, 0, -1);
    $length = strlen($body);

    for ($i = 0; $i < $length; $i++) {
        $sum += (int) $body[$length - 1 - $i] * (($i % 2 === 0) ? 3 : 1);
    }

    return ((10 - ($sum % 10)) % 10) === (int) substr($digits, -1);
}

/**
 * A barcode as the same GTIN-14 whatever its length, so a UPC Amazon names
 * matches the EAN-13 the shop printed (zeros in front). Pure.
 *
 * @param string $digits
 * @return string
 */
function pg_amazon_gtin14($digits)
{
    return str_pad((string) $digits, 14, '0', STR_PAD_LEFT);
}

/**
 * How Amazon's catalogue is searched for a barcode: array(type, value), the
 * type UPC for 12 digits, GTIN for 14, else EAN (JAN on amazon.co.jp); null
 * when it is no GTIN at all (letters, a wrong check digit). Pure.
 *
 * @param string $barcode
 * @param string $marketplace_id
 * @return array|null
 */
function pg_amazon_identifier($barcode, $marketplace_id = '')
{
    $barcode = preg_replace('/[\s-]+/', '', (string) $barcode);

    if (!pg_amazon_gtin_valid($barcode)) {
        return null;
    }

    $length = strlen($barcode);

    if ($length === 12) {
        return array('type' => 'UPC', 'value' => $barcode);
    }

    if ($length === 14) {
        return array('type' => 'GTIN', 'value' => $barcode);
    }

    return array('type' => ((string) $marketplace_id === 'A1VC38T7YXB528') ? 'JAN' : 'EAN', 'value' => $barcode);
}

/**
 * The catalogue products of a searchCatalogItems answer (includedData
 * identifiers, productTypes, summaries) by the GTIN-14 of each barcode they
 * carry in the marketplace: gtin14 => list of asin, product_type, name. Pure.
 *
 * @param mixed  $data
 * @param string $marketplace_id
 * @return array
 */
function pg_amazon_catalog_matches($data, $marketplace_id)
{
    $matches = array();
    $list = (is_array($data) && isset($data['items']) && is_array($data['items'])) ? $data['items'] : array();

    foreach ($list as $item) {
        $asin = (is_array($item) && isset($item['asin']) && is_string($item['asin'])) ? trim($item['asin']) : '';

        if (preg_match('/^[A-Z0-9]{10}$/D', $asin) !== 1) {
            continue;
        }

        $type = '';

        foreach ((isset($item['productTypes']) && is_array($item['productTypes'])) ? $item['productTypes'] : array() as $entry) {
            if (is_array($entry) && isset($entry['marketplaceId'], $entry['productType']) && ($entry['marketplaceId'] === $marketplace_id)
                && pg_amazon_product_type_valid($entry['productType'])) {
                $type = $entry['productType'];
            }
        }

        $name = '';

        foreach ((isset($item['summaries']) && is_array($item['summaries'])) ? $item['summaries'] : array() as $entry) {
            if (is_array($entry) && isset($entry['marketplaceId'], $entry['itemName']) && ($entry['marketplaceId'] === $marketplace_id) && is_string($entry['itemName'])) {
                $name = trim($entry['itemName']);
            }
        }

        foreach ((isset($item['identifiers']) && is_array($item['identifiers'])) ? $item['identifiers'] : array() as $group) {
            if (!is_array($group) || !isset($group['marketplaceId'], $group['identifiers']) || ($group['marketplaceId'] !== $marketplace_id)
                || !is_array($group['identifiers'])) {
                continue;
            }

            foreach ($group['identifiers'] as $identifier) {
                $value = (is_array($identifier) && isset($identifier['identifier']) && is_scalar($identifier['identifier'])) ? trim((string) $identifier['identifier']) : '';

                if (preg_match('/^\d{8,14}$/D', $value) !== 1) {
                    continue;
                }

                $key = pg_amazon_gtin14($value);
                $matches[$key] = isset($matches[$key]) ? $matches[$key] : array();

                if (!in_array($asin, array_column($matches[$key], 'asin'), true)) {
                    $matches[$key][] = array('asin' => $asin, 'product_type' => $type, 'name' => $name);
                }
            }
        }
    }

    return $matches;
}

/**
 * The digits a marketplace's currency is priced in: none for the yen, two
 * for the others Amazon sells in. Pure.
 *
 * @param string $currency
 * @return int
 */
function pg_amazon_currency_digits($currency)
{
    return (strtoupper((string) $currency) === 'JPY') ? 0 : 2;
}

/**
 * The rate an offer's price is multiplied by, units of the marketplace's
 * currency per unit of the shop's, from a rate of the dated table
 * (pg_currency_rate()), which holds base units per unit of the currency;
 * null when there is none. Pure.
 *
 * @param mixed $base_per_unit
 * @return float|null
 */
function pg_amazon_market_rate($base_per_unit)
{
    if (!is_numeric($base_per_unit) || ((float) $base_per_unit <= 0)) {
        return null;
    }

    return 1 / (float) $base_per_unit;
}

/**
 * An offer's price in the marketplace's currency: the shop's price (major
 * units) times the rate, rounded half away from zero to the currency's
 * digits, as a number; null when there is none to send. Pure.
 *
 * @param mixed  $price_major
 * @param mixed  $rate
 * @param string $currency
 * @return float|int|null
 */
function pg_amazon_offer_price($price_major, $rate, $currency)
{
    if (!is_numeric($price_major) || !is_numeric($rate) || ((float) $rate <= 0)) {
        return null;
    }

    // The shop's price in hundredths first, so a float like 19.989999 is
    // the 1999 it stands for before the rate is applied.
    $hundredths = round((float) $price_major * 100, 6) * (float) $rate;

    // A currency without decimals is rounded once, from the exact product:
    // rounding to the hundredth first would turn 12.495 yen into 13.
    if (pg_amazon_currency_digits($currency) === 0) {
        $whole = (int) round(round($hundredths / 100, 6));

        return ($whole > 0) ? $whole : null;
    }

    $cents = round(round($hundredths, 6));

    return ($cents > 0) ? round($cents / 100, 2) : null;
}

/**
 * The putListingsItem body of an offer on a catalogue product
 * (requirements LISTING_OFFER_ONLY): the ASIN matched, condition new, the
 * price with tax in the marketplace's currency and the quantity the seller
 * ships. The product type is the catalogue product's, else the article's
 * pairing. Pure.
 *
 * @param array     $item     mp_listing_items() row
 * @param array     $match    asin, product_type
 * @param string    $marketplace_id
 * @param string    $currency
 * @param float|int $price
 * @return array
 */
function pg_amazon_offer_body($item, $match, $marketplace_id, $currency, $price)
{
    $type = (isset($match['product_type']) && pg_amazon_product_type_valid($match['product_type']))
        ? $match['product_type'] : (string) (isset($item['category_id']) ? $item['category_id'] : '');

    return array(
        'productType'  => $type,
        'requirements' => 'LISTING_OFFER_ONLY',
        'attributes'   => array_merge(
            array('merchant_suggested_asin' => array(array('value' => (string) $match['asin'], 'marketplace_id' => $marketplace_id))),
            pg_amazon_offer_attributes($item, $marketplace_id, $currency, $price)
        ),
    );
}

/**
 * The offer's part of a listing: condition new, the price in the
 * marketplace's currency, tax included, and the quantity the seller ships.
 * Pure.
 *
 * @param array     $item
 * @param string    $marketplace_id
 * @param string    $currency
 * @param float|int $price
 * @return array
 */
function pg_amazon_offer_attributes($item, $marketplace_id, $currency, $price)
{
    return array(
        'condition_type'           => array(array('value' => 'new_new', 'marketplace_id' => $marketplace_id)),
        'purchasable_offer'        => array(array(
            'marketplace_id' => $marketplace_id,
            'currency'       => $currency,
            'our_price'      => array(array('schedule' => array(array('value_with_tax' => $price)))),
        )),
        'fulfillment_availability' => array(array(
            'fulfillment_channel_code' => 'DEFAULT',
            'quantity'                 => max(0, (int) (isset($item['quantity']) ? $item['quantity'] : 0)),
        )),
    );
}

/**
 * The messages of a listing's issues of one severity (ERROR by default),
 * each once, at most three, joined. Pure.
 *
 * @param mixed  $data an answer with "issues"
 * @param string $severity
 * @return array
 */
function pg_amazon_issue_messages($data, $severity = 'ERROR')
{
    $messages = array();

    foreach ((is_array($data) && isset($data['issues']) && is_array($data['issues'])) ? $data['issues'] : array() as $issue) {
        if (!is_array($issue) || !isset($issue['severity']) || ($issue['severity'] !== $severity)) {
            continue;
        }

        $text = (isset($issue['message']) && is_string($issue['message'])) ? trim($issue['message']) : '';
        $text = ($text === '' && isset($issue['code']) && is_scalar($issue['code'])) ? (string) $issue['code'] : $text;

        if (($text !== '') && !in_array($text, $messages, true)) {
            $messages[] = $text;
        }
    }

    return array_slice($messages, 0, 3);
}

/**
 * The verdict of a putListingsItem answer, the preview's or the
 * submission's: ok when Amazon calls it VALID or ACCEPTED with no issue of
 * severity ERROR, else its errors. Pure.
 *
 * @param mixed $data
 * @return array ok, error
 */
function pg_amazon_submission_verdict($data)
{
    $status = (is_array($data) && isset($data['status']) && is_string($data['status'])) ? $data['status'] : '';
    $errors = pg_amazon_issue_messages($data);

    if (in_array($status, array('VALID', 'ACCEPTED'), true) && !$errors) {
        return array('ok' => true, 'error' => '');
    }

    $text = $errors ? implode(' ', $errors) : (($status !== '') ? $status : 'INVALID');

    return array('ok' => false, 'error' => mb_substr('Amazon: ' . $text, 0, 500));
}

/**
 * Where a listing stands, from a getListingsItem answer (includedData
 * summaries, issues), in the shape mp_sync_listing_row_update() reads: an
 * issue of severity ERROR is rejected with its messages; a summary on the
 * marketplace with an ASIN is approved, the ASIN its id; anything else is
 * pending (Amazon still processing the submission). Pure.
 *
 * @param mixed  $data
 * @param string $marketplace_id
 * @return array
 */
function pg_amazon_listing_state($data, $marketplace_id)
{
    $errors = pg_amazon_issue_messages($data);

    if ($errors) {
        return array('state' => 'rejected', 'reasons' => $errors);
    }

    foreach ((is_array($data) && isset($data['summaries']) && is_array($data['summaries'])) ? $data['summaries'] : array() as $summary) {
        if (is_array($summary) && isset($summary['marketplaceId'], $summary['asin']) && ($summary['marketplaceId'] === $marketplace_id)
            && is_string($summary['asin']) && (preg_match('/^[A-Z0-9]{10}$/D', $summary['asin']) === 1)) {
            return array('state' => 'approved', 'content_id' => $summary['asin']);
        }
    }

    return array('state' => 'pending');
}


/* ---------------------------------------------------------------------------
   New products, absent from the catalogue (connectors/amazon.php):
   putListingsItem with requirements LISTING
   --------------------------------------------------------------------------- */

/**
 * The required attributes a new product's listing fills from the shop's own
 * data: the title, the barcode, the description, the pictures and the offer.
 * Pure.
 *
 * @return array attribute name => true
 */
function pg_amazon_new_product_filled()
{
    $names = array(
        'item_name', 'externally_assigned_product_identifier', 'product_description', 'main_product_image_locator',
        'condition_type', 'purchasable_offer', 'fulfillment_availability',
    );

    for ($i = 1; $i <= 8; $i++) {
        $names[] = 'other_product_image_locator_' . $i;
    }

    return array_fill_keys($names, true);
}

/**
 * The top-level required attributes of a product type's schema that a new
 * product cannot be sent with: neither filled from the shop's data
 * (pg_amazon_new_product_filled()) nor of a shape the pairing screen holds
 * (pg_amazon_attribute_row()), e.g. a size with its unit. Each by its title,
 * once, in the schema's order. Attributes the shop's data stands in for but
 * a new product does not send (list_price, parentage) are left to Amazon's
 * preview. Pure.
 *
 * @param mixed $schema
 * @return array name => title
 */
function pg_amazon_unheld_required($schema)
{
    $required = (is_array($schema) && isset($schema['required']) && is_array($schema['required'])) ? $schema['required'] : array();
    $properties = (is_array($schema) && isset($schema['properties']) && is_array($schema['properties'])) ? $schema['properties'] : array();
    $sent = pg_amazon_new_product_filled();
    $stood_in = pg_amazon_filled_attributes();
    $unheld = array();

    foreach ($required as $name) {
        if (!is_string($name) || (preg_match('/^[a-z0-9_]{1,64}$/', $name) !== 1) || isset($sent[$name]) || isset($unheld[$name])) {
            continue;
        }

        if (isset($stood_in[$name])) {
            continue;
        }

        if (!isset($properties[$name])) {
            $unheld[$name] = $name;
            continue;
        }

        if (pg_amazon_attribute_row($name, $properties[$name]) === null) {
            $unheld[$name] = pg_amazon_attribute_title($name, $properties[$name]);
        }
    }

    return $unheld;
}

/**
 * Plain text of a description for Amazon: tags taken out, entities read,
 * spaces folded, at most 2,000 characters. Pure.
 *
 * @param string $html
 * @return string
 */
function pg_amazon_plain_text($html)
{
    $text = preg_replace('/<(br|\/p|\/li|\/h[1-6]|\/div)\b[^>]*>/i', ' ', (string) $html);
    $text = html_entity_decode(strip_tags((string) $text), ENT_QUOTES, 'UTF-8');
    $text = trim((string) preg_replace('/\s+/u', ' ', $text));

    return mb_substr($text, 0, 2000);
}

/**
 * One attribute's entry as the schema shapes it: the value as text, a
 * number or a boolean, marketplace_id, and language_tag when the property
 * carries one. Pure.
 *
 * @param mixed  $property schema property, or null when unknown
 * @param mixed  $value
 * @param string $marketplace_id
 * @param string $locale the marketplace's language tag
 * @return array
 */
function pg_amazon_attribute_entry($property, $value, $marketplace_id, $locale)
{
    $parts = (is_array($property) && isset($property['items']['properties']) && is_array($property['items']['properties'])) ? $property['items']['properties'] : array();
    $values = array();
    $open = false;
    $shape = isset($parts['value']) ? pg_amazon_value_shape($parts['value'], $values, $open) : 'text';
    $text = trim((string) $value);

    if ($shape === 'boolean') {
        $value = in_array(strtolower($text), array('true', '1', 'yes'), true);
    } elseif (($shape === 'number') && is_numeric($text)) {
        $value = $text + 0;
    } else {
        $value = $text;
    }

    $entry = array('value' => $value, 'marketplace_id' => $marketplace_id);

    if (isset($parts['language_tag']) && ($locale !== '')) {
        $entry['language_tag'] = $locale;
    }

    return array($entry);
}

/**
 * A new product's listing (requirements LISTING) under the article's paired
 * product type: its title, barcode, description and pictures from the shop,
 * the attributes paired on the Listings view in the schema's shapes, and the
 * offer. Pure.
 *
 * @param array     $item       mp_listing_items() row: title, description, images, attributes, category_id
 * @param array     $identifier type, value (pg_amazon_identifier())
 * @param mixed     $schema     the product type's JSON Schema
 * @param string    $locale     the marketplace's language tag (the definition's locale)
 * @param string    $marketplace_id
 * @param string    $currency
 * @param float|int $price
 * @return array
 */
function pg_amazon_product_body($item, $identifier, $schema, $locale, $marketplace_id, $currency, $price)
{
    $properties = (is_array($schema) && isset($schema['properties']) && is_array($schema['properties'])) ? $schema['properties'] : array();
    $sent = pg_amazon_new_product_filled();
    $attributes = array();

    foreach ((array) (isset($item['attributes']) ? $item['attributes'] : array()) as $attribute) {
        $name = is_array($attribute) && isset($attribute['id']) ? (string) $attribute['id'] : '';

        if ((preg_match('/^[a-z0-9_]{1,64}$/', $name) !== 1) || isset($sent[$name])) {
            continue;
        }

        $value = ((string) $attribute['value_id'] !== '') ? (string) $attribute['value_id'] : (string) $attribute['custom_value'];

        if (trim($value) !== '') {
            $attributes[$name] = pg_amazon_attribute_entry(isset($properties[$name]) ? $properties[$name] : null, $value, $marketplace_id, $locale);
        }
    }

    $text = function ($value) use ($marketplace_id, $locale) {
        $entry = array('value' => $value, 'marketplace_id' => $marketplace_id);

        if ($locale !== '') {
            $entry['language_tag'] = $locale;
        }

        return array($entry);
    };

    $attributes['item_name'] = $text(mb_substr(trim((string) (isset($item['title']) ? $item['title'] : '')), 0, 200));
    $attributes['externally_assigned_product_identifier'] = array(array(
        'type'           => strtolower((string) $identifier['type']),
        'value'          => (string) $identifier['value'],
        'marketplace_id' => $marketplace_id,
    ));

    $description = pg_amazon_plain_text(isset($item['description']) ? $item['description'] : '');

    if ($description !== '') {
        $attributes['product_description'] = $text($description);
    }

    // One main picture and eight more, the site's own addresses.
    foreach (array_slice(array_values((array) (isset($item['images']) ? $item['images'] : array())), 0, 9) as $index => $url) {
        $attributes[($index === 0) ? 'main_product_image_locator' : 'other_product_image_locator_' . $index] = array(array(
            'media_location' => (string) $url,
            'marketplace_id' => $marketplace_id,
        ));
    }

    return array(
        'productType'  => (string) (isset($item['category_id']) ? $item['category_id'] : ''),
        'requirements' => 'LISTING',
        'attributes'   => array_merge($attributes, pg_amazon_offer_attributes($item, $marketplace_id, $currency, $price)),
    );
}

/**
 * The patchListingsItem body that sets a listing's quantity the seller ships
 * (fulfillment channel DEFAULT; stock Amazon holds itself is never touched)
 * and its price with tax in the marketplace's currency; null when there is
 * neither. Offer attributes alone take the product type PRODUCT, so the
 * listing's own type need not be read first. Pure.
 *
 * @param string         $marketplace_id
 * @param string         $currency
 * @param float|int|null $price    pg_amazon_offer_price(), null to leave it
 * @param int|null       $quantity null to leave it
 * @return array|null
 */
function pg_amazon_stock_price_patch($marketplace_id, $currency, $price, $quantity)
{
    $patches = array();

    if ($quantity !== null) {
        $patches[] = array('op' => 'replace', 'path' => '/attributes/fulfillment_availability', 'value' => array(array(
            'fulfillment_channel_code' => 'DEFAULT',
            'quantity'                 => max(0, (int) $quantity),
        )));
    }

    if ($price !== null) {
        $patches[] = array('op' => 'replace', 'path' => '/attributes/purchasable_offer', 'value' => array(array(
            'marketplace_id' => $marketplace_id,
            'currency'       => $currency,
            'our_price'      => array(array('schedule' => array(array('value_with_tax' => $price)))),
        )));
    }

    return $patches ? array('productType' => 'PRODUCT', 'patches' => $patches) : null;
}

/**
 * How the next call keeps to the limit an SP-API answer carries: its
 * x-amzn-RateLimit-Limit (calls a second) spaces the calls by its inverse,
 * in microseconds (a fifth of a second when the header is missing, the
 * Listings Items API's documented rate), and a limit slower than a call
 * every two seconds stops the batch for that long; a 429 stops the batch for its
 * retry-after, else a minute. Pure.
 *
 * @param array $result ok, status, headers (lower-case names)
 * @return array wait (microseconds), stop (seconds)
 */
function pg_amazon_pace($result)
{
    $headers = (isset($result['headers']) && is_array($result['headers'])) ? $result['headers'] : array();

    if (isset($result['status']) && ((int) $result['status'] === 429)) {
        $after = isset($headers['retry-after']) && is_numeric(trim((string) $headers['retry-after'])) ? (int) trim((string) $headers['retry-after']) : null;

        return array('wait' => 0, 'stop' => ($after === null) ? 60 : max(1, min(3600, $after)));
    }

    $limit = isset($headers['x-amzn-ratelimit-limit']) && is_numeric(trim((string) $headers['x-amzn-ratelimit-limit']))
        ? (float) trim((string) $headers['x-amzn-ratelimit-limit']) : 5.0;

    // A limit slower than a call every two seconds stops the batch for that
    // long rather than sleeping through the time budget.
    if ($limit < 0.5) {
        return array('wait' => 0, 'stop' => ($limit > 0) ? (int) min(3600, ceil(1 / $limit)) : 60);
    }

    return array('wait' => (int) ceil(1000000 / $limit), 'stop' => 0);
}

/**
 * Seconds between two order pulls of an account once it has caught up.
 * searchOrders refills one call every three minutes (0.0056 a second, burst
 * 20), so a pull at most every ten minutes keeps the burst for the pages
 * of a busy day. Pure.
 *
 * @return int
 */
function pg_amazon_order_gap()
{
    return 600;
}

/**
 * The window of last update one order pull asks for, or null when the
 * account is not due: from five minutes before the cursor (the importer
 * skips what it has seen) to three minutes ago (searchOrders refuses an end
 * less than two minutes old) or a day (or $span) past the cursor, whichever
 * is first. A backlog moves a day a pass; a window that needs more pages is
 * resumed by its token (pg_amazon_order_pass()). A first pull reads from a
 * week ago. Pure.
 *
 * @param int $since the cursor, 0 before the first pull
 * @param int $now
 * @param int $span  seconds past the cursor the window may reach, 0 for a day
 * @return array|null array(start, end) in unix seconds
 */
function pg_amazon_order_window($since, $now, $span = 0)
{
    $since = (int) $since;
    $now = (int) $now;
    $span = ((int) $span > 0) ? (int) $span : 86400;

    if ($since <= 0) {
        $since = $now - 604800;
    } elseif ($now - $since < pg_amazon_order_gap()) {
        return null;
    }

    $start = max(0, $since - 300);
    $end = min($now - 180, $since + $span);

    return ($end > $start) ? array($start, $end) : null;
}

/**
 * The credentials key that holds an order pull's unfinished window between
 * passes: since (the cursor it was cut from), after and before (the window
 * as sent), next_token (the page to ask next), saved (when that token came);
 * or since and span alone, the shorter reach kept after a dropped state.
 * Only the job writes it; no screen, hint, export or API answer shows it.
 *
 * @return string
 */
function pg_amazon_order_resume_key()
{
    return 'order_pull_resume';
}

/**
 * Seconds a stored page token is trusted. Amazon does not say how long a
 * token lives; an older state is dropped and its window cut again. Pure.
 *
 * @return int
 */
function pg_amazon_order_resume_age()
{
    return 43200;
}

/**
 * How far past the cursor the next window reaches after a state was
 * dropped: half the reach it had, never under fifteen minutes. The reach is
 * the kept span, else the dropped window's length less its five-minute
 * overlap, else a day. Pure.
 *
 * @param mixed $state the stored state
 * @param int   $since the cursor
 * @return int
 */
function pg_amazon_order_span_halved($state, $since)
{
    $state = is_array($state) ? $state : array();
    $reach = 86400;

    if (isset($state['span']) && ((int) $state['span'] > 0)) {
        $reach = (int) $state['span'];
    } elseif (isset($state['after'], $state['before']) && ((int) $state['before'] - (int) $state['after'] - 300 > 0)) {
        $reach = (int) $state['before'] - (int) $state['after'] - 300;
    }

    return max(900, intdiv($reach, 2));
}

/**
 * What one order pull asks: the stored window from its token while the
 * state belongs to the cursor and is younger than
 * pg_amazon_order_resume_age(), else a window cut from the cursor
 * (pg_amazon_order_window()). A state of another cursor ("Try again" moved
 * it) is ignored; a stale one halves the reach; a kept span cuts at that
 * span. Null when no window is due. Pure.
 *
 * @param mixed $state the stored state, or null
 * @param int   $since the cursor
 * @param int   $now
 * @return array|null array('start', 'end', 'token', 'span', 'resumed'); span 0 is a day
 */
function pg_amazon_order_pass($state, $since, $now)
{
    $since = (int) $since;
    $now = (int) $now;
    $state = is_array($state) ? $state : array();
    $own = isset($state['since']) && is_numeric($state['since']) && ((int) $state['since'] === $since);
    $span = ($own && isset($state['span']) && ((int) $state['span'] > 0)) ? max(900, (int) $state['span']) : 0;
    $token = ($own && isset($state['next_token']) && is_string($state['next_token'])) ? trim($state['next_token']) : '';

    if ($token !== '') {
        $after = isset($state['after']) ? (int) $state['after'] : 0;
        $before = isset($state['before']) ? (int) $state['before'] : 0;
        $saved = isset($state['saved']) ? (int) $state['saved'] : 0;

        if (($after >= 0) && ($before > $after) && ($saved <= $now) && ($now - $saved < pg_amazon_order_resume_age())) {
            return array('start' => $after, 'end' => $before, 'token' => $token, 'span' => $span, 'resumed' => true);
        }

        $span = pg_amazon_order_span_halved($state, $since);
    }

    $window = pg_amazon_order_window($since, $now, $span);

    if ($window === null) {
        return null;
    }

    return array('start' => $window[0], 'end' => $window[1], 'token' => '', 'span' => $span, 'resumed' => false);
}

/**
 * The state a pass leaves: its window and the token to ask next, or only
 * the kept span when there is no token, or null (nothing to keep). Pure.
 *
 * @param int    $since the cursor the window was cut from
 * @param int    $start
 * @param int    $end
 * @param string $token the page to ask next, '' for none
 * @param int    $span  the kept reach, 0 for a day
 * @param int    $now
 * @return array|null
 */
function pg_amazon_order_resume_state($since, $start, $end, $token, $span, $now)
{
    $state = null;

    if ((string) $token !== '') {
        $state = array('since' => (int) $since, 'after' => (int) $start, 'before' => (int) $end,
            'next_token' => (string) $token, 'saved' => (int) $now);
    } elseif ((int) $span > 0) {
        $state = array('since' => (int) $since);
    }

    if (($state !== null) && ((int) $span > 0)) {
        $state['span'] = (int) $span;
    }

    return $state;
}

/**
 * The credentials with the resume state set, or removed for null. Pure.
 *
 * @param array      $credentials
 * @param array|null $state
 * @return array
 */
function pg_amazon_credentials_resume($credentials, $state)
{
    $credentials = is_array($credentials) ? $credentials : array();
    unset($credentials[pg_amazon_order_resume_key()]);

    if ($state !== null) {
        $credentials[pg_amazon_order_resume_key()] = $state;
    }

    return $credentials;
}

/**
 * Whether SP-API refused a stored page token: 400 on a page asked by token.
 * Pure.
 *
 * @param array  $answer
 * @param string $token the token the call carried
 * @return bool
 */
function pg_amazon_order_token_refused($answer, $token)
{
    return ((string) $token !== '') && ((int) (isset($answer['status']) ? $answer['status'] : 0) === 400);
}

/**
 * A unix time as SP-API's ISO 8601 UTC form. Pure.
 *
 * @param int $time
 * @return string
 */
function pg_amazon_iso_time($time)
{
    return gmdate('Y-m-d\TH:i:s\Z', (int) $time);
}

/**
 * One page of searchOrders: the seller-shipped orders of the marketplace
 * updated inside the window, with the buyer, the address, the money and the
 * fulfilment. A next page repeats every parameter with its token, as
 * Amazon asks. Pure.
 *
 * @param string $marketplace_id
 * @param int    $start
 * @param int    $end
 * @param string $token pagination.nextToken of the page before, or ''
 * @return string
 */
function pg_amazon_orders_path($marketplace_id, $start, $end, $token = '')
{
    $query = array(
        'lastUpdatedAfter'  => pg_amazon_iso_time($start),
        'lastUpdatedBefore' => pg_amazon_iso_time($end),
        'marketplaceIds'    => (string) $marketplace_id,
        'fulfilledBy'       => 'MERCHANT',
        'includedData'      => 'BUYER,RECIPIENT,PROCEEDS,FULFILLMENT',
        'maxResultsPerPage' => 100,
    );

    if ((string) $token !== '') {
        $query['paginationToken'] = (string) $token;
    }

    return '/orders/2026-01-01/orders?' . http_build_query($query, '', '&', PHP_QUERY_RFC3986);
}

/**
 * A text field of an SP-API answer, trimmed; '' when it is not text. Pure.
 *
 * @param mixed  $row
 * @param string $key
 * @return string
 */
function pg_amazon_text($row, $key)
{
    return (is_array($row) && isset($row[$key]) && is_scalar($row[$key])) ? trim((string) $row[$key]) : '';
}

/**
 * A Money object ({amount: "12.50", currencyCode}) in minor units, rounded
 * half away from zero; a negative amount (a discount) counts as its size, 0
 * when it does not read. Pure.
 *
 * @param mixed $money
 * @return int
 */
function pg_amazon_minor($money)
{
    if (!is_array($money) || !isset($money['amount']) || !is_numeric($money['amount'])) {
        return 0;
    }

    return (int) abs(round(round((float) $money['amount'] * 100, 6)));
}

/**
 * An ISO 8601 time of an SP-API answer in unix seconds, 0 when it does not
 * read. Pure.
 *
 * @param mixed $text
 * @return int
 */
function pg_amazon_unix_time($text)
{
    $time = is_string($text) ? strtotime($text) : false;

    return ($time === false) ? 0 : (int) $time;
}

/**
 * The word an order's state is kept under (marketplace_order_map's
 * remote_status): its fulfilment status, PENDING_AVAILABILITY, PENDING,
 * UNSHIPPED, PARTIALLY_SHIPPED, SHIPPED, CANCELLED or UNFULFILLABLE. Pure.
 *
 * @param array $order
 * @return string
 */
function pg_amazon_order_status($order)
{
    $fulfillment = (isset($order['fulfillment']) && is_array($order['fulfillment'])) ? $order['fulfillment'] : array();

    return mb_substr(strtoupper(pg_amazon_text($fulfillment, 'fulfillmentStatus')), 0, 40);
}

/**
 * The delivery address of an order in the importer's shape, or an empty
 * array when Amazon gave none: without the roles for buyer data an
 * application gets the city and the country but no name and no street, too
 * little to send a parcel to. The buyer's e-mail is kept beside it. Pure.
 *
 * @param array $order
 * @return array
 */
function pg_amazon_order_address($order)
{
    $address = (isset($order['recipient']['deliveryAddress']) && is_array($order['recipient']['deliveryAddress']))
        ? $order['recipient']['deliveryAddress'] : array();

    if (pg_amazon_text($address, 'addressLine1') === '') {
        return array();
    }

    $second = trim(pg_amazon_text($address, 'addressLine2') . ' ' . pg_amazon_text($address, 'addressLine3'));

    return array(
        'name'      => pg_amazon_text($address, 'name'),
        'company'   => pg_amazon_text($address, 'companyName'),
        'address_1' => pg_amazon_text($address, 'addressLine1'),
        'address_2' => $second,
        'city'      => pg_amazon_text($address, 'city'),
        'state'     => pg_amazon_text($address, 'stateOrRegion'),
        'district'  => pg_amazon_text($address, 'districtOrCounty'),
        'zip'       => pg_amazon_text($address, 'postalCode'),
        'country'   => strtoupper(pg_amazon_text($address, 'countryCode')),
        'phone'     => pg_amazon_text($address, 'phone'),
        'email'     => isset($order['buyer']) ? pg_amazon_text($order['buyer'], 'buyerEmail') : '',
    );
}

/**
 * The money of one order item from its proceeds, in minor units: the item's
 * price for all its units (ITEM), the seller's discount on the item and on
 * its shipping (DISCOUNT, split by its detailed breakdown when Amazon gives
 * one), and its shipping (SHIPPING). Pure.
 *
 * @param array $item
 * @return array item, discount, shipping, shipping_discount
 */
function pg_amazon_item_money($item)
{
    $money = array('item' => 0, 'discount' => 0, 'shipping' => 0, 'shipping_discount' => 0);
    $breakdowns = (isset($item['proceeds']['breakdowns']) && is_array($item['proceeds']['breakdowns'])) ? $item['proceeds']['breakdowns'] : array();

    foreach ($breakdowns as $breakdown) {
        $type = strtoupper(pg_amazon_text($breakdown, 'type'));
        $subtotal = pg_amazon_minor(isset($breakdown['subtotal']) ? $breakdown['subtotal'] : null);

        if ($type === 'ITEM') {
            $money['item'] += $subtotal;
        } elseif ($type === 'SHIPPING') {
            $money['shipping'] += $subtotal;
        } elseif ($type === 'DISCOUNT') {
            $details = (isset($breakdown['detailedBreakdowns']) && is_array($breakdown['detailedBreakdowns'])) ? $breakdown['detailedBreakdowns'] : array();
            $on_shipping = 0;

            foreach ($details as $detail) {
                if (strtoupper(pg_amazon_text($detail, 'subtype')) === 'SHIPPING') {
                    $on_shipping += pg_amazon_minor(isset($detail['value']) ? $detail['value'] : null);
                }
            }

            $on_shipping = min($on_shipping, $subtotal);
            $money['shipping_discount'] += $on_shipping;
            $money['discount'] += $subtotal - $on_shipping;
        }
    }

    return $money;
}

/**
 * One Amazon order as the package mp_import_order() takes, or null: no
 * order id, not paid yet (PENDING, PENDING_AVAILABILITY) or shipped by
 * Amazon itself (its stock left the shop when it was sent to Amazon's
 * warehouse). The order is the package: it is what a shipment is confirmed
 * for.
 *
 * Amounts are in the order's currency, in minor units: a line's price is
 * its unit price as the buyer paid it (with tax where the marketplace shows
 * prices so), the seller's discount on the item is the line's
 * discount_total, and the shipping is the items' shipping less its
 * discount. The tax Amazon collects and remits itself is not the seller's
 * money and is left out, as eBay's and Etsy's are.
 *
 * An order Amazon gave no address for is imported all the same, with the
 * notice that says so on the Imported orders card; it is shipped from
 * Seller Central. Only what delivering the order needs is kept of the
 * buyer. Pure.
 *
 * @param array  $order
 * @param string $currency   the marketplace's, when the order names none
 * @param string $no_address the notice of an order without an address
 * @return array|null
 */
function pg_amazon_order_package($order, $currency, $no_address)
{
    $order_id = pg_amazon_text($order, 'orderId');
    $status = pg_amazon_order_status($order);
    $by = isset($order['fulfillment']) ? strtoupper(pg_amazon_text($order['fulfillment'], 'fulfilledBy')) : '';

    if (($order_id === '') || ($status === 'PENDING') || ($status === 'PENDING_AVAILABILITY') || ($by === 'AMAZON')) {
        return null;
    }

    $order_currency = isset($order['proceeds']['grandTotal']) ? pg_amazon_text($order['proceeds']['grandTotal'], 'currencyCode') : '';
    $lines = array();
    $shipping = 0;

    foreach ((isset($order['orderItems']) && is_array($order['orderItems'])) ? $order['orderItems'] : array() as $item) {
        if (!is_array($item)) {
            continue;
        }

        $quantity = isset($item['quantityOrdered']) ? (int) $item['quantityOrdered'] : 0;

        if ($quantity <= 0) {
            continue;
        }

        $product = (isset($item['product']) && is_array($item['product'])) ? $item['product'] : array();
        $unit = isset($product['price']['unitPrice']) ? $product['price']['unitPrice'] : null;
        $money = pg_amazon_item_money($item);
        $price = is_array($unit) ? pg_amazon_minor($unit) : (int) round($money['item'] / $quantity);

        if (($order_currency === '') && is_array($unit)) {
            $order_currency = pg_amazon_text($unit, 'currencyCode');
        }

        $fulfilled = isset($item['fulfillment']) && is_array($item['fulfillment']) ? $item['fulfillment'] : array();
        $shipped = isset($fulfilled['quantityFulfilled']) && ((int) $fulfilled['quantityFulfilled'] >= $quantity);
        $sku = pg_amazon_text($product, 'sellerSku');
        $discount_total = min($money['discount'], $price * $quantity);

        $lines[] = array(
            'remote_line_id' => pg_amazon_text($item, 'orderItemId'),
            'code'           => $sku,
            'sku'            => $sku,
            'name'           => pg_amazon_text($product, 'title'),
            'quantity'       => $quantity,
            'price'          => $price,
            'tax'            => 0,
            'discount'       => (int) round($discount_total / $quantity),
            'discount_total' => $discount_total,
            'status'         => $shipped ? 'shipped' : '',
        );

        $shipping += max(0, $money['shipping'] - $money['shipping_discount']);
    }

    if ($order_currency === '') {
        $order_currency = (string) $currency;
    }

    $address = pg_amazon_order_address($order);
    $billing = $address ? $address : array_fill_keys(array('name', 'company', 'address_1', 'address_2', 'city', 'state', 'district', 'zip', 'country', 'phone', 'email'), '');
    $buyer = (isset($order['buyer']) && is_array($order['buyer'])) ? $order['buyer'] : array();
    $name = pg_amazon_text($buyer, 'buyerName');
    $name = ($name !== '') ? $name : (isset($address['name']) ? $address['name'] : '');
    $space = ($name !== '') ? strrpos($name, ' ') : false;

    $package = array(
        'remote_order_id'   => $order_id,
        'remote_package_id' => $order_id,
        'remote_status'     => $status,
        // The update time, on the scale the pull is asked on: "Try again"
        // moves the pull cursor back to it.
        'placed_at'         => pg_amazon_unix_time(isset($order['lastUpdatedTime']) ? $order['lastUpdatedTime'] : ''),
        // When the buyer placed it: the order is dated by this.
        'ordered_at'        => pg_amazon_unix_time(isset($order['createdTime']) ? $order['createdTime'] : ''),
        'currency'          => strtoupper($order_currency),
        'customer'          => array(
            'first_name' => ($space === false) ? $name : trim(substr($name, 0, $space)),
            'last_name'  => ($space === false) ? '' : trim(substr($name, $space + 1)),
            'email'      => pg_amazon_text($buyer, 'buyerEmail'),
            'phone'      => isset($address['phone']) ? $address['phone'] : '',
            'company'    => pg_amazon_text($buyer, 'buyerCompanyName'),
        ),
        'billing'           => $billing,
        'shipping_address'  => $address,
        'shipping_cost'     => $shipping,
        'lines'             => $lines,
    );

    if (!$address && ($status !== 'CANCELLED')) {
        $package['notice'] = (string) $no_address;
    }

    return $package;
}

/**
 * The carrier a parcel is confirmed with: Amazon's code for a carrier of
 * the shop's list it knows, else Other with the carrier's name as the shop
 * has it, which Amazon then asks for. null when the parcel names none.
 * Pure.
 *
 * @param string $carrier the carrier's key in pg_shipping_carriers(), or ''
 * @param string $name    the carrier's name as the order screen shows it
 * @return array|null code, name ('' beside a known code)
 */
function pg_amazon_carrier($carrier, $name)
{
    $codes = array(
        'ups'          => 'UPS',
        'usps'         => 'USPS',
        'fedex'        => 'FedEx',
        'dhl'          => 'DHL',
        'deutschepost' => 'Deutsche Post',
        'dpd'          => 'DPD',
        'royalmail'    => 'Royal Mail',
    );

    $carrier = trim((string) $carrier);

    if (isset($codes[$carrier])) {
        return array('code' => $codes[$carrier], 'name' => '');
    }

    $name = mb_substr(trim((string) $name), 0, 50);

    return ($name === '') ? null : array('code' => 'Other', 'name' => $name);
}

/**
 * The body of a confirmShipment call: every line of the package in its
 * quantity, in one parcel under that carrier and number. null when there is
 * no number, no carrier or no line. Pure.
 *
 * @param array      $package        the imported package (mp_sync_package_from_row())
 * @param string     $marketplace_id
 * @param string     $number
 * @param array|null $carrier        pg_amazon_carrier()
 * @param int        $shipped_at     unix seconds
 * @return array|null
 */
function pg_amazon_shipment_body($package, $marketplace_id, $number, $carrier, $shipped_at)
{
    $number = trim((string) $number);

    if (($number === '') || !is_array($carrier) || ((string) $carrier['code'] === '')) {
        return null;
    }

    $items = array();

    foreach ((isset($package['lines']) && is_array($package['lines'])) ? $package['lines'] : array() as $line) {
        $id = is_array($line) ? pg_amazon_text($line, 'remote_line_id') : '';

        if ($id !== '') {
            $items[] = array('orderItemId' => $id, 'quantity' => isset($line['quantity']) ? max(1, (int) $line['quantity']) : 1);
        }
    }

    if (!$items) {
        return null;
    }

    $detail = array(
        // A number of the seller's, unique inside the order; the shop sends
        // one parcel an order.
        'packageReferenceId' => '1',
        'carrierCode'        => (string) $carrier['code'],
        'trackingNumber'     => mb_substr($number, 0, 100),
        'shipDate'           => pg_amazon_iso_time($shipped_at),
        'orderItems'         => $items,
    );

    if ((string) $carrier['name'] !== '') {
        $detail['carrierName'] = (string) $carrier['name'];
    }

    return array('marketplaceId' => (string) $marketplace_id, 'packageDetail' => $detail);
}
