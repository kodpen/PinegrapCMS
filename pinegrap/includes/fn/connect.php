<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Connected accounts: the site as an OAuth client.
 *
 * An operator (or a person, for their own work) connects an outside account -
 * Google, Microsoft, ... - once, in the browser. The tokens are kept here,
 * encrypted with the site's key, and renewed here; a feature that calls the
 * provider asks pg_connect_access_token() or pg_connect_api() and never sees
 * a refresh token. The reverse direction - outside applications connecting to
 * this site - is includes/oauth/.
 *
 * Two kinds of definition, one file each, read from a folder:
 *
 *   includes/connect/providers/<key>.php  where to send the person, where to
 *                                         trade the code, how the provider
 *                                         names itself and its quirks;
 *   includes/connect/purposes/<key>.php   what a feature needs from an
 *                                         account: the scopes per provider
 *                                         and who may own the connection.
 *
 * Adding a provider or a purpose is adding a file: nothing here changes and
 * no column is added. A provider marked 'accounts' => false only signs people
 * in (the sign-in screens): Connected accounts does not list it and no
 * account can be connected through it.
 *
 * A provider can also be built at run time, from a row of the feature that
 * owns it, when its endpoints are not known in advance: an MCP server's are
 * found by discovery, one set per server. The feature registers a builder for
 * a key prefix (pg_connect_provider_builders()); such a provider is not listed
 * on Connected accounts and is connected from the feature's own screen. Its
 * application may be a public client (options.public: no secret, as with a
 * client ID metadata document or a dynamic registration), it may name no
 * account ('identity' => false), it may hand out no refresh token
 * ('refresh_optional' => true), and it may need parameters on every token
 * request ('token_params', e.g. the RFC 8707 resource).
 *
 * Every provider is the site's own application (registered by the operator
 * in the provider's console, credentials in connect_apps), so the consent
 * screen shows the site's name. The redirect address registered there is
 * pg_connect_redirect_uri(), one address for every provider and purpose.
 *
 * Tables (2026.4.10, 10.72): connect_apps (one row per provider) and
 * connect_accounts (one row per connected account; provider 'service' rows
 * hold tokens a server-to-server integration fetched for itself).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}


/* ---------------------------------------------------------------------------
   Definitions
   --------------------------------------------------------------------------- */

/**
 * Every definition of one kind, read from its folder, by key.
 *
 * The key is the file name. A file that does not return an array, or whose
 * name is not lower-case letters, digits and underscores, is skipped.
 *
 * @param string $kind 'providers' or 'purposes'
 * @return array<string,array>
 */
function pg_connect_definitions($kind)
{
    static $cache = array();

    if (!in_array($kind, array('providers', 'purposes'), true)) {
        return array();
    }

    if (isset($cache[$kind])) {
        return $cache[$kind];
    }

    $definitions = array();

    $files = glob(PG_FUNCTIONS_DIR . '/includes/connect/' . $kind . '/*.php');

    if (is_array($files)) {
        sort($files);

        foreach ($files as $file) {
            $key = basename($file, '.php');

            if (!preg_match('/^[a-z0-9_]{1,40}$/', $key)) {
                continue;
            }

            $definition = include($file);

            if (is_array($definition)) {
                $definition['key'] = $key;
                $definitions[$key] = $definition;
            }
        }
    }

    $cache[$kind] = $definitions;

    return $definitions;
}

function pg_connect_providers()
{
    return pg_connect_definitions('providers');
}

function pg_connect_provider($key)
{
    $providers = pg_connect_providers();

    return isset($providers[$key]) ? $providers[$key] : pg_connect_built_provider($key);
}

/**
 * The builders of the providers made at run time, by key prefix. A feature
 * registers one when it loads; the builder takes the whole key ('mcp_7') and
 * answers a definition in the shape of a provider file, or null.
 *
 * @param string        $prefix   lower-case letters and digits ending in _
 * @param callable|null $builder  null only reads the list
 * @return array prefix => builder
 */
function pg_connect_provider_builders($prefix = '', $builder = null)
{
    static $builders = array();

    if (($builder !== null) && is_callable($builder) && preg_match('/^[a-z][a-z0-9]{0,15}_$/', (string) $prefix)) {
        $builders[$prefix] = $builder;
    }

    return $builders;
}

/**
 * A provider made at run time, or null when no builder knows the key. A file
 * of the same name always wins (pg_connect_provider()).
 *
 * @param string $key
 * @return array|null
 */
function pg_connect_built_provider($key)
{
    $key = (string) $key;

    if (!preg_match('/^[a-z0-9_]{1,40}$/', $key)) {
        return null;
    }

    foreach (pg_connect_provider_builders() as $prefix => $builder) {
        if (strpos($key, $prefix) !== 0) {
            continue;
        }

        $definition = call_user_func($builder, $key);

        if (!is_array($definition)) {
            return null;
        }

        $definition['key'] = $key;
        $definition['built'] = true;

        return $definition;
    }

    return null;
}

function pg_connect_purposes()
{
    return pg_connect_definitions('purposes');
}

function pg_connect_purpose($key)
{
    $purposes = pg_connect_purposes();

    return isset($purposes[$key]) ? $purposes[$key] : null;
}

/**
 * Whether a purpose can be served by a provider, and by whom. A purpose for
 * providers made at run time names their key prefix ('provider_prefix') rather
 * than each provider; their scopes are the provider's own identity_scopes.
 *
 * @param array  $purpose
 * @param string $provider_key
 * @param string $owner 'site' or 'person'
 * @return bool
 */
function pg_connect_purpose_allows($purpose, $provider_key, $owner)
{
    if (!is_array($purpose) || !isset($purpose['scopes']) || !is_array($purpose['scopes'])) {
        return false;
    }

    $prefix = isset($purpose['provider_prefix']) ? (string) $purpose['provider_prefix'] : '';
    $prefixed = ($prefix !== '') && (strpos((string) $provider_key, $prefix) === 0);

    if (!$prefixed && !array_key_exists($provider_key, $purpose['scopes'])) {
        return false;
    }

    $allowed = isset($purpose['owner']) ? (string) $purpose['owner'] : 'any';

    return ($allowed === 'any') || ($allowed === $owner);
}


/* ---------------------------------------------------------------------------
   Pure helpers (tests/connect_test.php)
   --------------------------------------------------------------------------- */

function pg_connect_base64url($binary)
{
    return rtrim(strtr(base64_encode($binary), '+/', '-_'), '=');
}

/**
 * A PKCE verifier and its S256 challenge (RFC 7636).
 *
 * @param string|null $verifier given by a test; a fresh one otherwise
 * @return array array('verifier' => string, 'challenge' => string)
 */
function pg_connect_pkce($verifier = null)
{
    if ($verifier === null) {
        $verifier = pg_connect_base64url(random_bytes(48));
    }

    return array(
        'verifier'  => $verifier,
        'challenge' => pg_connect_base64url(hash('sha256', $verifier, true)),
    );
}

/**
 * A scope string or list as a list, with duplicates and empties removed and
 * the order kept.
 *
 * @param string|array $scopes
 * @return array
 */
function pg_connect_scope_list($scopes)
{
    if (!is_array($scopes)) {
        $scopes = preg_split('/\s+/', trim((string) $scopes));
    }

    $list = array();

    foreach ($scopes as $scope) {
        $scope = trim((string) $scope);

        if (($scope !== '') && !in_array($scope, $list, true)) {
            $list[] = $scope;
        }
    }

    return $list;
}

/**
 * The scopes to ask for when a purpose is connected: the provider's identity
 * scopes (who the account is, and lasting access) and the purpose's own.
 *
 * @param array $provider
 * @param array $purpose
 * @return array
 */
function pg_connect_request_scopes($provider, $purpose)
{
    $scopes = isset($provider['identity_scopes']) ? $provider['identity_scopes'] : array();

    if (is_array($purpose) && isset($purpose['scopes'][$provider['key']]) && is_array($purpose['scopes'][$provider['key']])) {
        $scopes = array_merge($scopes, $purpose['scopes'][$provider['key']]);
    }

    return pg_connect_scope_list($scopes);
}

/**
 * The scopes an access token is fetched for.
 *
 * Most providers hand out one access token for everything the account
 * allowed. Microsoft hands out one per resource (Graph, Outlook, ...), so a
 * feature names the scopes it is about to use and the token for them is
 * fetched and cached separately; with none named, the provider's defaults.
 *
 * @param array $provider
 * @param array $scopes
 * @return array
 */
function pg_connect_token_scopes($provider, $scopes)
{
    if (empty($provider['token_per_scope'])) {
        return array();
    }

    $scopes = pg_connect_scope_list($scopes);

    if (!$scopes) {
        $scopes = isset($provider['default_scopes']) ? pg_connect_scope_list($provider['default_scopes']) : array();
    }

    return $scopes;
}

/**
 * Where an access token is cached inside a connection's sealed data.
 *
 * @param array $provider
 * @param array $scopes what pg_connect_token_scopes() returned
 * @return string
 */
function pg_connect_access_key($provider, $scopes)
{
    if (empty($provider['token_per_scope']) || !$scopes) {
        return 'default';
    }

    $scopes = pg_connect_scope_list($scopes);
    sort($scopes);

    return substr(sha1(implode(' ', $scopes)), 0, 16);
}

/**
 * The pattern of a directory (tenant) name: common, organizations,
 * consumers, a domain or a directory ID.
 *
 * @return string
 */
function pg_connect_tenant_pattern()
{
    return '/^[A-Za-z0-9][A-Za-z0-9.-]{0,99}$/';
}

/**
 * Whether an application option's value fits the option's 'pattern', when
 * the provider file gives one.
 *
 * @param array  $option one entry of a provider's 'options'
 * @param string $value
 * @return bool
 */
function pg_connect_option_valid($option, $value)
{
    return !isset($option['pattern']) || (bool) preg_match($option['pattern'], (string) $value);
}

/**
 * Whether every option of a stored application fits its provider file.
 *
 * @param string $provider_key
 * @param array  $options
 * @return bool
 */
function pg_connect_app_options_valid($provider_key, $options)
{
    $providers = pg_connect_providers();

    if (!isset($providers[$provider_key]['options']) || !is_array($providers[$provider_key]['options'])) {
        return true;
    }

    foreach ($providers[$provider_key]['options'] as $option_key => $option) {
        if (isset($options[$option_key]) && ((string) $options[$option_key] !== '') && !pg_connect_option_valid($option, $options[$option_key])) {
            return false;
        }
    }

    return true;
}

/**
 * An endpoint of a provider, with {tenant} filled in from the application's
 * options (Microsoft). An empty tenant is the provider's default; one that is
 * not a word, a GUID or a domain gives '' rather than the default, so a typo
 * never opens a directory-only application to every account
 * (pg_connect_app_ready() is false for it too).
 *
 * @param array  $provider
 * @param array  $app      what pg_connect_app() returned
 * @param string $name     'authorize_url', 'token_url', ...
 * @return string '' when the provider has no such endpoint
 */
function pg_connect_endpoint($provider, $app, $name)
{
    $url = isset($provider[$name]) ? (string) $provider[$name] : '';

    if (($url === '') || (strpos($url, '{tenant}') === false)) {
        return $url;
    }

    $tenant = (is_array($app) && isset($app['options']['tenant'])) ? trim((string) $app['options']['tenant']) : '';

    if ($tenant === '') {
        $tenant = isset($provider['default_tenant']) ? (string) $provider['default_tenant'] : 'common';
    } elseif (!pg_connect_option_valid(array('pattern' => pg_connect_tenant_pattern()), $tenant)) {
        return '';
    }

    return str_replace('{tenant}', rawurlencode($tenant), $url);
}

/**
 * Where a connection's token is ended. A provider that names the application
 * in the path (GitHub: /applications/{client_id}/token) gets its client ID put
 * in.
 *
 * @param array $provider
 * @param array $app
 * @return string
 */
function pg_connect_revoke_url($provider, $app)
{
    $url = pg_connect_endpoint($provider, $app, 'revoke_url');
    $client_id = (is_array($app) && isset($app['client_id'])) ? (string) $app['client_id'] : '';

    if (strpos($url, '{client_id}') === false) {
        return $url;
    }

    return ($client_id === '') ? '' : str_replace('{client_id}', rawurlencode($client_id), $url);
}

/**
 * The address the person is sent to on the provider.
 *
 * @param array $provider
 * @param array $app
 * @param array $request redirect_uri, scopes, state, challenge, nonce, login_hint
 * @return string
 */
function pg_connect_authorize_url($provider, $app, $request)
{
    // A provider whose authorize page takes parameters of its own, not
    // OAuth's (TikTok Shop: its service ID and the state), builds it itself;
    // '' while the application lacks what the page needs.
    if (!empty($provider['authorize_builder']) && is_string($provider['authorize_builder']) && function_exists($provider['authorize_builder'])) {
        return (string) call_user_func($provider['authorize_builder'], $provider, $app, $request);
    }

    $params = array(
        'response_type'         => 'code',
        'client_id'             => (string) $app['client_id'],
        'redirect_uri'          => (string) $request['redirect_uri'],
        'scope'                 => implode(' ', pg_connect_scope_list($request['scopes'])),
        'state'                 => (string) $request['state'],
        'code_challenge'        => (string) $request['challenge'],
        'code_challenge_method' => 'S256',
    );

    // A server that asks for no scope (an MCP server that says none) gets no
    // empty scope parameter, which some refuse.
    if ($params['scope'] === '') {
        unset($params['scope']);
    }

    if (isset($request['nonce']) && ((string) $request['nonce'] !== '')) {
        $params['nonce'] = (string) $request['nonce'];
    }

    if (isset($request['login_hint']) && ((string) $request['login_hint'] !== '')) {
        $params['login_hint'] = (string) $request['login_hint'];
    }

    if (isset($provider['authorize_params']) && is_array($provider['authorize_params'])) {
        foreach ($provider['authorize_params'] as $name => $value) {
            if (!isset($params[$name])) {
                $params[$name] = (string) $value;
            }
        }
    }

    $url = pg_connect_endpoint($provider, $app, 'authorize_url');

    return $url . ((strpos($url, '?') === false) ? '?' : '&') . http_build_query($params, '', '&', PHP_QUERY_RFC3986);
}

/**
 * A token endpoint answer, in the shape the rest of this file reads.
 *
 * @param array $data        the decoded JSON
 * @param int   $now
 * @param int   $default_ttl seconds, when the answer gives no expires_in (a
 *                           provider whose tokens do not end says so with its
 *                           'default_ttl')
 * @param string $delimiter  what separates the granted scopes besides white
 *                           space (GitHub: a comma; 'scope_delimiter')
 * @return array
 */
function pg_connect_token_response($data, $now, $default_ttl = 3600, $delimiter = '')
{
    $granted = isset($data['scope']) ? (string) $data['scope'] : '';

    if ($delimiter !== '') {
        $granted = str_replace($delimiter, ' ', $granted);
    }

    $expires_in = isset($data['expires_in']) ? (int) $data['expires_in'] : 0;

    if ($expires_in <= 0) {
        $expires_in = max(60, (int) $default_ttl);
    }

    return array(
        'access_token'  => isset($data['access_token']) ? (string) $data['access_token'] : '',
        'refresh_token' => isset($data['refresh_token']) ? (string) $data['refresh_token'] : '',
        'expires_at'    => (int) $now + $expires_in,
        'scopes'        => pg_connect_scope_list($granted),
        'id_token'      => isset($data['id_token']) ? (string) $data['id_token'] : '',
    );
}

/**
 * The activity log line of a redirect refused for its issuer (RFC 9207):
 * the provider and the clipped iss value it named, or "(none)". Pure.
 *
 * @param array  $provider
 * @param string $issuer
 *
 * @return string
 */
function pg_connect_issuer_refused_note($provider, $issuer)
{
    $issuer = pg_connect_clip((string) $issuer);

    return lang(array(
        'string' => 'connecting a {var:1} account failed: the redirect named another issuer ({var:2})',
        'vars'   => array(isset($provider['label']) ? (string) $provider['label'] : '', ($issuer !== '') ? $issuer : '(none)')));
}


/**
 * Whether a provider's own name for itself is the one expected: the iss of an
 * id_token, or the iss parameter of the redirect (RFC 9207).
 *
 * @param array  $provider
 * @param string $issuer
 * @return bool
 */
function pg_connect_issuer_matches($provider, $issuer)
{
    $issuer = (string) $issuer;

    if ($issuer === '') {
        return false;
    }

    if (isset($provider['issuers']) && is_array($provider['issuers']) && in_array($issuer, $provider['issuers'], true)) {
        return true;
    }

    return isset($provider['issuer_pattern']) && (preg_match($provider['issuer_pattern'], $issuer) === 1);
}

/**
 * What is wrong with an id_token's claims, or '' when nothing is.
 *
 * The token itself comes straight from the provider's token endpoint over a
 * verified TLS connection, in answer to a request that carried the client
 * secret, so its signature is not checked (OpenID Connect Core 3.1.3.7); the
 * claims still have to name this provider, this application and this
 * request.
 *
 * @param array  $provider
 * @param array  $claims
 * @param string $client_id
 * @param string $nonce the one sent with the request
 * @param int    $now
 * @return string
 */
function pg_connect_claims_problem($provider, $claims, $client_id, $nonce, $now)
{
    if (!is_array($claims)) {
        return lang('The identity token could not be read.');
    }

    if (!pg_connect_issuer_matches($provider, isset($claims['iss']) ? $claims['iss'] : '')) {
        return lang('The identity token was issued by someone else.');
    }

    $audience = isset($claims['aud']) ? $claims['aud'] : '';
    $audiences = is_array($audience) ? $audience : array($audience);

    if (!in_array((string) $client_id, array_map('strval', $audiences), true)) {
        return lang('The identity token was issued to another application.');
    }

    if (isset($claims['exp']) && ((int) $claims['exp'] < ((int) $now - 300))) {
        return lang('The identity token has expired.');
    }

    if (((string) $nonce !== '') && (!isset($claims['nonce']) || !hash_equals((string) $nonce, (string) $claims['nonce']))) {
        return lang('The identity token does not belong to this request.');
    }

    if (!isset($claims['sub']) || ((string) $claims['sub'] === '')) {
        return lang('The identity token does not name the account.');
    }

    return '';
}

/**
 * Who the account is, from id_token claims or a userinfo answer.
 *
 * A provider that is not an OpenID provider names its own fields
 * ('identity_fields' in its file): GitHub's /user answers a numeric id and a
 * login, not sub and email.
 *
 * @param array $claims
 * @param array $fields optional 'id' => field, 'label' => fields in order
 * @return array array('id' => string, 'label' => string)
 */
function pg_connect_identity($claims, $fields = array())
{
    $id_field = isset($fields['id']) ? (string) $fields['id'] : 'sub';
    $label_fields = (isset($fields['label']) && is_array($fields['label'])) ? $fields['label'] : array('email', 'preferred_username', 'name');

    $label = '';

    foreach ($label_fields as $field) {
        if (isset($claims[$field]) && is_scalar($claims[$field]) && (trim((string) $claims[$field]) !== '')) {
            $label = trim((string) $claims[$field]);
            break;
        }
    }

    return array(
        'id'    => (isset($claims[$id_field]) && is_scalar($claims[$id_field])) ? (string) $claims[$id_field] : '',
        'label' => function_exists('mb_substr') ? mb_substr($label, 0, 255) : substr($label, 0, 255),
    );
}

/**
 * The screen a finished connection returns to: a script in the software
 * directory, with an optional query and fragment. Anything else is the
 * Connected accounts screen, so the address cannot leave the panel.
 *
 * @param string $return
 * @return string
 */
function pg_connect_return_path($return)
{
    $return = is_string($return) ? $return : '';

    if (preg_match('/^[a-z0-9_]{1,60}\.php(\?[A-Za-z0-9_=&%.\-]{0,200})?(#[A-Za-z0-9_\-]{0,60})?$/', $return)) {
        return $return;
    }

    return 'connections.php';
}

/**
 * Whether a connection may be renewed by a new connection attempt: same
 * provider and the requesting owner's own row (user 0 for the site's, the
 * person's id for a personal one). Anything else would put another account's
 * name into the provider's sign-in screen (login_hint) and its purposes into
 * the new permission.
 *
 * @param array|null $existing what pg_connect_account() returned
 * @param string     $provider_key
 * @param string     $owner   'site' or 'person'
 * @param int        $user_id the signed-in person
 * @return bool
 */
function pg_connect_renewal_allowed($existing, $provider_key, $owner, $user_id)
{
    if (!is_array($existing) || !isset($existing['provider'], $existing['user_id'])) {
        return false;
    }

    $owner_id = ($owner === 'person') ? (int) $user_id : 0;

    return ((string) $existing['provider'] === (string) $provider_key) && ((int) $existing['user_id'] === $owner_id);
}

/**
 * The access token cached under a key, or '' when there is none or it ends
 * within the margin.
 *
 * @param array  $secret the connection's unsealed data
 * @param string $key
 * @param int    $now
 * @param int    $margin seconds
 * @return string
 */
function pg_connect_cached_access($secret, $key, $now, $margin = 120)
{
    if (!isset($secret['access'][$key]) || !is_array($secret['access'][$key])) {
        return '';
    }

    $entry = $secret['access'][$key];

    if (!isset($entry['token'], $entry['expires']) || ((int) $entry['expires'] <= (int) $now + $margin)) {
        return '';
    }

    return (string) $entry['token'];
}

/**
 * The sealed data with one access token stored and the expired ones dropped.
 *
 * @param array  $secret
 * @param string $key
 * @param string $token
 * @param int    $expires
 * @param int    $now
 * @return array
 */
function pg_connect_store_access($secret, $key, $token, $expires, $now)
{
    $access = (isset($secret['access']) && is_array($secret['access'])) ? $secret['access'] : array();

    foreach ($access as $name => $entry) {
        if (!is_array($entry) || !isset($entry['expires']) || ((int) $entry['expires'] <= (int) $now)) {
            unset($access[$name]);
        }
    }

    $access[$key] = array('token' => (string) $token, 'expires' => (int) $expires);

    $secret['access'] = $access;

    return $secret;
}

/**
 * An error text cut to what fits the last_error column, on one line.
 *
 * @param string $text
 * @return string
 */
function pg_connect_clip($text)
{
    $text = trim(preg_replace('/\s+/', ' ', strip_tags((string) $text)));

    return function_exists('mb_substr') ? mb_substr($text, 0, 250) : substr($text, 0, 250);
}


/* ---------------------------------------------------------------------------
   Sealing
   --------------------------------------------------------------------------- */

/**
 * Whether the tables are there: code can arrive before the database upgrade
 * (10.72) has run, and every feature asking about connections then hears
 * "none" instead of failing on a missing table.
 *
 * @return bool
 */
function pg_connect_schema_ready()
{
    return pg_schema_has('connect_accounts') && pg_schema_has('connect_apps');
}

/**
 * Whether tokens can be kept: the site has an encryption key.
 *
 * @param string|null $key a key to ask about instead of ENCRYPTION_KEY
 * @return bool
 */
function pg_connect_can_seal($key = null)
{
    if ($key !== null) {
        return ((string) $key !== '') && function_exists('openssl_encrypt');
    }

    return defined('ENCRYPTION_KEY') && ((string) ENCRYPTION_KEY !== '') && function_exists('openssl_encrypt');
}

/**
 * Data encrypted with the site's key, as "<ciphertext>:<iv>".
 *
 * @param array       $data
 * @param string|null $key the key to seal with; null is ENCRYPTION_KEY
 * @return string '' when the site has no key
 */
function pg_connect_seal($data, $key = null)
{
    if (!pg_connect_can_seal($key)) {
        return '';
    }

    $json = json_encode($data);

    if ($json === false) {
        return '';
    }

    $sealed = encrypt_string_with_iv($json, $key);

    return $sealed[0] . ':' . $sealed[1];
}

/**
 * @param string      $stored
 * @param string|null $key the key to open with; null is ENCRYPTION_KEY
 * @return array
 */
function pg_connect_unseal($stored, $key = null)
{
    $stored = (string) $stored;

    if (($stored === '') || !pg_connect_can_seal($key)) {
        return array();
    }

    $parts = explode(':', $stored, 2);

    if (count($parts) !== 2) {
        return array();
    }

    $data = json_decode(decode_ssl_keys($parts[0], $parts[1], $key), true);

    return is_array($data) ? $data : array();
}


/* ---------------------------------------------------------------------------
   Applications (connect_apps)
   --------------------------------------------------------------------------- */

/**
 * The address to register in every provider's console.
 *
 * @return string
 */
function pg_connect_redirect_uri()
{
    return URL_SCHEME . HOSTNAME_SETTING . PATH . SOFTWARE_DIRECTORY . '/connect.php';
}

/**
 * The redirect_uri a provider's authorization and token requests carry: the
 * one return address, or for a provider that names its registered address
 * by a name of its own (eBay's RuName, 'redirect_option') that option of
 * its application; '' while the option is not entered. The provider still
 * sends the browser back to connect.php, which is the address entered
 * behind that name in its console. Pure.
 *
 * @param array $provider a provider definition
 * @param mixed $app      pg_connect_app()
 * @return string
 */
function pg_connect_provider_redirect($provider, $app)
{
    if (empty($provider['redirect_option'])) {
        return pg_connect_redirect_uri();
    }

    $name = (string) $provider['redirect_option'];

    return (is_array($app) && isset($app['options'][$name])) ? trim((string) $app['options'][$name]) : '';
}

/**
 * The address of the site's client ID metadata document
 * (draft-ietf-oauth-client-id-metadata-document): an authorization server
 * that reads those takes this address as the site's client_id and reads the
 * site's name and redirect address from it, so nothing is registered there.
 * Served by connect_client.php.
 *
 * @return string
 */
function pg_connect_client_metadata_url()
{
    return URL_SCHEME . HOSTNAME_SETTING . PATH . SOFTWARE_DIRECTORY . '/connect_client.php';
}

/**
 * A provider's application on this site, or null when none is set up.
 *
 * Google falls back to the "Sign in with Google" application of the security
 * settings, so a site that has one does not enter it twice.
 *
 * @param string     $provider_key
 * @param array|null $read its row of connect_apps (client_id, secret,
 *                         options, enabled) when the caller read several at
 *                         once, an empty array for none; null reads it here
 * @return array|null client_id, client_secret, options, enabled, source
 */
function pg_connect_app($provider_key, $read = null)
{
    $row = ($read !== null) ? ($read ?: null) : (!pg_connect_schema_ready() ? null : db_item(
        "SELECT client_id, secret, options, enabled
        FROM connect_apps
        WHERE provider = '" . e($provider_key) . "'"));

    if (is_array($row)) {
        $secret = pg_connect_unseal($row['secret']);
        $options = json_decode((string) $row['options'], true);

        return array(
            'client_id'     => (string) $row['client_id'],
            'client_secret' => isset($secret['client_secret']) ? (string) $secret['client_secret'] : '',
            'secret_stored' => ((string) $row['secret'] !== ''),
            'options'       => is_array($options) ? $options : array(),
            'options_valid' => pg_connect_app_options_valid($provider_key, is_array($options) ? $options : array()),
            'enabled'       => ((int) $row['enabled'] === 1),
            'source'        => 'connect',
        );
    }

    return ($provider_key === 'google') ? pg_signin_google_app() : null;
}

/**
 * Whether connections can be started and renewed through a provider.
 *
 * @param array|null $app
 * @return bool
 */
function pg_connect_app_ready($app)
{
    return is_array($app) && $app['enabled'] && ($app['client_id'] !== '')
        && (!isset($app['options_valid']) || $app['options_valid'])
        && (($app['client_secret'] !== '') || pg_connect_app_public($app));
}

/**
 * Whether an application is a public client: it has no secret and proves
 * itself with PKCE alone (a client ID metadata document, or a dynamic
 * registration with token_endpoint_auth_method none).
 *
 * @param array|null $app
 * @return bool
 */
function pg_connect_app_public($app)
{
    return is_array($app) && !empty($app['options']['public']);
}

/**
 * How long a provider's access token lasts when its answer does not say.
 *
 * @param array $provider
 * @return int seconds
 */
function pg_connect_default_ttl($provider)
{
    return isset($provider['default_ttl']) ? max(60, (int) $provider['default_ttl']) : 3600;
}

/**
 * What a provider's token answer separates its granted scopes with, besides
 * white space: '' for the standard (RFC 6749 3.3), ',' for GitHub.
 *
 * @param array $provider
 * @return string
 */
function pg_connect_scope_delimiter($provider)
{
    return isset($provider['scope_delimiter']) ? (string) $provider['scope_delimiter'] : '';
}

/**
 * Saves a provider's application. A secret of null or '' keeps the stored one.
 *
 * @param string      $provider_key
 * @param string      $client_id
 * @param string|null $client_secret
 * @param array       $options non-secret settings (Microsoft: tenant)
 * @param bool        $enabled
 * @param int         $user_id
 * @return bool false when the site has no encryption key
 */
function pg_connect_app_save($provider_key, $client_id, $client_secret, $options, $enabled, $user_id)
{
    if (!pg_connect_can_seal()) {
        return false;
    }

    $existing = db_item("SELECT secret FROM connect_apps WHERE provider = '" . e($provider_key) . "'");

    $secret = is_array($existing) ? pg_connect_unseal($existing['secret']) : array();

    if (($client_secret !== null) && ((string) $client_secret !== '')) {
        $secret['client_secret'] = (string) $client_secret;
    } elseif (!is_array($existing)) {
        // Google's first row saved from the form that showed the Sign in with
        // Google application: the same client ID keeps that application's
        // secret, or the row would hide a working fallback behind an empty one.
        $fallback = ($provider_key === 'google') ? pg_signin_google_app() : null;

        if (is_array($fallback) && ($fallback['client_secret'] !== '') && (trim((string) $client_id) === $fallback['client_id'])) {
            $secret['client_secret'] = $fallback['client_secret'];
        }
    }

    $sealed = $secret ? pg_connect_seal($secret) : '';

    $columns = "client_id = '" . e(trim((string) $client_id)) . "',
        secret = '" . e($sealed) . "',
        options = '" . e(json_encode(is_array($options) ? $options : array())) . "',
        enabled = '" . ($enabled ? 1 : 0) . "',
        updated_user_id = '" . (int) $user_id . "',
        updated_timestamp = UNIX_TIMESTAMP()";

    if (is_array($existing)) {
        db("UPDATE connect_apps SET " . $columns . " WHERE provider = '" . e($provider_key) . "'");
    } else {
        db("INSERT INTO connect_apps SET provider = '" . e($provider_key) . "', " . $columns);
    }

    return true;
}

/**
 * Removes a provider's own application, so Google falls back to the Sign in
 * with Google application again. Connected accounts stay.
 *
 * @param string $provider_key
 * @return void
 */
function pg_connect_app_remove($provider_key)
{
    db("DELETE FROM connect_apps WHERE provider = '" . e($provider_key) . "'");
}

/* ---------------------------------------------------------------------------
   Connections (connect_accounts)
   --------------------------------------------------------------------------- */

/**
 * A connection row as the screens read it: no sealed data.
 *
 * @param array $row
 * @return array
 */
function pg_connect_account_public($row)
{
    return array(
        'id'                  => (int) $row['id'],
        'provider'            => (string) $row['provider'],
        'user_id'             => (int) $row['user_id'],
        'external_id'         => (string) $row['external_id'],
        'label'               => (string) $row['label'],
        'purposes'            => pg_connect_scope_list(str_replace(',', ' ', (string) $row['purposes'])),
        'scopes'              => pg_connect_scope_list((string) $row['scopes']),
        'status'              => (string) $row['status'],
        'last_error'          => (string) $row['last_error'],
        'created_user_id'     => (int) $row['created_user_id'],
        'created_timestamp'   => (int) $row['created_timestamp'],
        'refreshed_timestamp' => (int) $row['refreshed_timestamp'],
        'last_used_timestamp' => (int) $row['last_used_timestamp'],
    );
}

/**
 * Connected accounts, newest first. Service tokens are not listed.
 *
 * @param array $filter optional 'provider', 'user_id' (0 for the site's own),
 *                      'purpose'
 * @return array
 */
function pg_connect_accounts($filter = array())
{
    if (!pg_connect_schema_ready()) {
        return array();
    }

    $where = array("provider <> 'service'");

    if (isset($filter['provider'])) {
        $where[] = "provider = '" . e($filter['provider']) . "'";
    }

    if (isset($filter['user_id'])) {
        $where[] = "user_id = '" . (int) $filter['user_id'] . "'";
    }

    if (isset($filter['purpose'])) {
        $where[] = "FIND_IN_SET('" . e($filter['purpose']) . "', purposes) > 0";
    }

    $rows = db_items(
        "SELECT id, provider, user_id, external_id, label, purposes, scopes, status, last_error,
            created_user_id, created_timestamp, refreshed_timestamp, last_used_timestamp
        FROM connect_accounts
        WHERE " . implode(' AND ', $where) . "
        ORDER BY id DESC");

    $accounts = array();

    foreach ($rows as $row) {
        $accounts[] = pg_connect_account_public($row);
    }

    return $accounts;
}

/**
 * One connected account, or null.
 *
 * @param int $id
 * @return array|null
 */
function pg_connect_account($id)
{
    if (!pg_connect_schema_ready()) {
        return null;
    }

    $row = db_item(
        "SELECT id, provider, user_id, external_id, label, purposes, scopes, status, last_error,
            created_user_id, created_timestamp, refreshed_timestamp, last_used_timestamp
        FROM connect_accounts
        WHERE id = '" . (int) $id . "' AND provider <> 'service'");

    return is_array($row) ? pg_connect_account_public($row) : null;
}

/**
 * Marks a connection as needing to be connected again, says so in the log
 * and tells who has to act (includes/fn/connect_stopped.php). Only the call
 * that finds the stop does: a connection already marked, or one being ended
 * (pg_connect_ending()), tells nobody.
 *
 * @param array  $row
 * @param string $reason
 */
function pg_connect_mark_reauth($row, $reason)
{
    $marked = db(
        "UPDATE connect_accounts
        SET status = 'reauth', last_error = '" . e(pg_connect_clip($reason)) . "'
        WHERE id = '" . (int) $row['id'] . "' AND status <> 'reauth'");

    if (!$marked || (mysqli_affected_rows(db::$con) < 1) || pg_connect_ending($row['id'])) {
        return;
    }

    if (function_exists('log_activity')) {
        log_activity(pg_log_lang(array(
            'string' => 'the connected account {var:1} ({var:2}) stopped working and has to be connected again: {var:3}',
            'vars'   => array((string) $row['label'], (string) $row['provider'], pg_connect_clip($reason)))), '');
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/connect_stopped.php');

    pg_connect_stopped_tell($row);
}

/**
 * Whether a connection is being ended by this request. Ending one calls the
 * provider with its token, and a permission withdrawn earlier is found out
 * only then; nobody is asked to connect again what is being removed.
 *
 * @param int  $id
 * @param bool $start marks it as being ended
 * @return bool
 */
function pg_connect_ending($id, $start = false)
{
    static $ending = array();

    if ($start) {
        $ending[(int) $id] = true;
    }

    return isset($ending[(int) $id]);
}

/**
 * Whether ending a connection tells the provider. A provider whose
 * revocation ends the account's whole permission for the application
 * ('revoke_ends_grant': Google) is not told while another connection holds
 * the same account, which would stop working with it. A provider that names
 * no account (identity false: one connection per owner under a fixed id)
 * has a sign-in of its own for each, so it is always told.
 *
 * @param array|null $provider
 * @param int        $sharing other connections of the same provider and account
 * @return bool
 */
function pg_connect_revoke_allowed($provider, $sharing)
{
    if (!is_array($provider)) {
        return false;
    }

    if (empty($provider['revoke_ends_grant']) || (isset($provider['identity']) && ($provider['identity'] === false))) {
        return true;
    }

    return (int) $sharing === 0;
}

/**
 * Ends a connection: the provider is told when it can be (best effort), then
 * the row is deleted.
 *
 * @param int $id
 * @return array|null the connection that was ended, with hooks_kept: the
 *                    GitHub repositories whose webhook could not be deleted
 */
function pg_connect_disconnect($id)
{
    $row = db_item("SELECT * FROM connect_accounts WHERE id = '" . (int) $id . "' AND provider <> 'service'");

    if (!is_array($row)) {
        return null;
    }

    pg_connect_ending($row['id'], true);

    // The webhooks this account added to repositories go first, while its
    // token still works (includes/workspace/github_links.php). The
    // repositories whose hook GitHub kept are given back, since nothing
    // tracks them once the links are gone.
    $hooks_kept = array();

    if ($row['provider'] === 'github') {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/github_links.php');
        $hooks_kept = ws_github_links_account_removed((int) $row['id']);
    }

    $provider = pg_connect_provider($row['provider']);
    $app = pg_connect_app($row['provider']);
    $secret = pg_connect_unseal($row['secret']);

    $token = isset($secret['refresh_token']) ? (string) $secret['refresh_token'] : '';

    // A connection without a refresh token (a provider whose tokens do not
    // end) is ended with its access token (RFC 7009).
    if (($token === '') && is_array($provider) && !empty($provider['refresh_optional'])) {
        $token = pg_connect_cached_access($secret, 'default', time(), 0);
    }

    // Another row holding the same account (the site's and a person's own)
    // keeps its permission where revoking one token ends them all.
    $sharing = (int) db_value(
        "SELECT COUNT(*) FROM connect_accounts
        WHERE
            provider = '" . e($row['provider']) . "'
            AND external_id = '" . e($row['external_id']) . "'
            AND id <> '" . (int) $row['id'] . "'");

    if (is_array($provider) && ($token !== '') && (pg_connect_revoke_url($provider, $app) !== '')
        && pg_connect_revoke_allowed($provider, $sharing)) {
        require_once(PG_FUNCTIONS_DIR . '/includes/api/outbound/http.php');

        if (isset($provider['revoke_auth']) && ($provider['revoke_auth'] === 'bearer')) {
            // Dropbox: the call is made with an access token and ends it
            // together with the refresh token it came from. An RPC endpoint
            // that takes no arguments wants a JSON null, not an empty form.
            $access = pg_connect_access_token($row['id']);

            if ($access['ok']) {
                api_http_request('POST', pg_connect_revoke_url($provider, $app), array(
                    'body'    => 'null',
                    'headers' => array('Authorization: Bearer ' . $access['token'], 'Content-Type: application/json'),
                    'timeout' => 10,
                    'agent'   => 'connect',
                ));
            }
        } elseif (isset($provider['revoke_auth']) && ($provider['revoke_auth'] === 'basic_json')) {
            // GitHub: the application names itself with its own id and
            // secret, and the token to end goes in a JSON body.
            if (is_array($app) && ($app['client_secret'] !== '')) {
                api_http_request(isset($provider['revoke_method']) ? (string) $provider['revoke_method'] : 'POST', pg_connect_revoke_url($provider, $app), array(
                    'body'    => json_encode(array('access_token' => $token)),
                    'headers' => array(
                        'Authorization: Basic ' . base64_encode($app['client_id'] . ':' . $app['client_secret']),
                        'Content-Type: application/json',
                        'Accept: application/json',
                    ),
                    'timeout' => 10,
                    'agent'   => 'connect',
                ));
            }
        } else {
            $params = array('token' => $token);
            $headers = array('Content-Type: application/x-www-form-urlencoded');

            // A provider whose revocation endpoint wants the client to say
            // who it is (RFC 7009 2.1) gets what its token endpoint gets.
            if (!empty($provider['revoke_client_auth']) && is_array($app)) {
                $params['client_id'] = $app['client_id'];

                if (!pg_connect_app_public($app) && ($app['client_secret'] !== '')) {
                    if (isset($provider['client_auth']) && ($provider['client_auth'] === 'basic')) {
                        $headers[] = 'Authorization: Basic ' . base64_encode(rawurlencode($app['client_id']) . ':' . rawurlencode($app['client_secret']));
                        unset($params['client_id']);
                    } else {
                        $params['client_secret'] = $app['client_secret'];
                    }
                }
            }

            api_http_request('POST', pg_connect_revoke_url($provider, $app), array(
                'body'    => http_build_query($params, '', '&'),
                'headers' => $headers,
                'timeout' => 10,
                'agent'   => 'connect',
            ));
        }
    }

    db("DELETE FROM connect_accounts WHERE id = '" . (int) $row['id'] . "'");

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/connect_stopped.php');
    pg_connect_stopped_clear($row['id']);

    return pg_connect_account_public($row) + array('hooks_kept' => $hooks_kept);
}


/**
 * Ends every connection a person owns (user_id = theirs), each the way
 * pg_connect_disconnect() ends one: the provider is told where it can be,
 * then the row goes. Called when the account is deleted: MySQL 5.7 hands the
 * highest user id out again after a restart, and a new account would
 * otherwise sign in to the old owner's Drive, calendar or notes.
 *
 * @param int $user_id
 * @return int how many connections were ended
 */
function pg_connect_forget_user($user_id)
{
    $user_id = (int) $user_id;

    if (($user_id <= 0) || !pg_connect_schema_ready()) {
        return 0;
    }

    $ended = 0;

    foreach (pg_connect_accounts(array('user_id' => $user_id)) as $account) {
        if (pg_connect_disconnect($account['id']) !== null) {
            $ended++;
        }
    }

    return $ended;
}


/* ---------------------------------------------------------------------------
   Tokens
   --------------------------------------------------------------------------- */

/**
 * The header lines a provider wants on every request of an application,
 * its token requests included ('app_headers': the name of a function given
 * the application, Etsy's x-api-key). Pure but for that function.
 *
 * @param array      $provider
 * @param array|null $app
 * @return array
 */
function pg_connect_app_headers($provider, $app)
{
    if (empty($provider['app_headers']) || !is_string($provider['app_headers']) || !function_exists($provider['app_headers'])) {
        return array();
    }

    $headers = call_user_func($provider['app_headers'], $app);

    return is_array($headers) ? array_values($headers) : array();
}

/**
 * A request to a provider's token endpoint.
 *
 * @param array $provider
 * @param array $app
 * @param array $params grant_type and the rest; client authentication is added
 * @return array ok, data, error_code, error; from a provider's own
 *               'token_request' also 'refused' => true when the provider
 *               itself said no, as opposed to a service that is busy
 */
function pg_connect_token_request($provider, $app, $params)
{
    // A provider whose token address is not OAuth's (TikTok Shop: a GET with
    // the application in the query, the answer inside {code, data}) makes
    // the request itself and answers in this function's shape, the data
    // under the standard names.
    if (!empty($provider['token_request']) && is_string($provider['token_request']) && function_exists($provider['token_request'])) {
        return call_user_func($provider['token_request'], $provider, $app, $params);
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/api/outbound/http.php');

    $headers = array('Content-Type: application/x-www-form-urlencoded', 'Accept: application/json');

    // What the provider wants on every token request, the code's and the
    // renewal's alike (RFC 8707: the resource the token is for).
    if (isset($provider['token_params']) && is_array($provider['token_params'])) {
        foreach ($provider['token_params'] as $name => $value) {
            if (!isset($params[$name])) {
                $params[$name] = (string) $value;
            }
        }
    }

    $headers = array_merge($headers, pg_connect_app_headers($provider, $app));

    $params['client_id'] = $app['client_id'];

    // A public client sends its id and the PKCE verifier, nothing more; so
    // does a provider whose token endpoint takes no secret ('client_auth'
    // 'none', Etsy), whose secret goes only in its 'app_headers'.
    if (!pg_connect_app_public($app) && !(isset($provider['client_auth']) && ($provider['client_auth'] === 'none'))) {
        if (isset($provider['client_auth']) && ($provider['client_auth'] === 'basic')) {
            $headers[] = 'Authorization: Basic ' . base64_encode(rawurlencode($app['client_id']) . ':' . rawurlencode($app['client_secret']));
        } else {
            $params['client_secret'] = $app['client_secret'];
        }
    }

    $result = api_http_request('POST', pg_connect_endpoint($provider, $app, 'token_url'), array(
        'body'     => http_build_query($params, '', '&'),
        'headers'  => $headers,
        'timeout'  => 20,
        'max_body' => 65536,
        'agent'    => 'connect',
    ));

    $data = json_decode((string) $result['body'], true);

    if ($result['ok'] && is_array($data) && !empty($data['access_token'])) {
        return array('ok' => true, 'data' => $data, 'error_code' => '', 'error' => '');
    }

    $code = (is_array($data) && isset($data['error']) && is_string($data['error'])) ? $data['error'] : '';

    $description = (is_array($data) && isset($data['error_description']) && is_string($data['error_description']))
        ? $data['error_description']
        : (($result['error'] !== '') ? $result['error'] : ('HTTP ' . (int) $result['status']));

    return array(
        'ok'         => false,
        'data'       => array(),
        'error_code' => $code,
        'error'      => pg_connect_clip((($code !== '') ? $code . ': ' : '') . $description),
    );
}

/**
 * A valid access token for a connection, renewed when it is about to end.
 *
 * Renewal runs under a named database lock and reads the row again inside it:
 * Microsoft and Dropbox replace the refresh token on every use, so two
 * requests renewing at once would leave one of them holding a token the
 * provider already retired - and the connection broken.
 *
 * @param int   $connection_id
 * @param array $scopes Microsoft: the scopes the token is for; others ignore it
 * @param bool  $force renew even when the cached token is still valid
 * @return array ok, token, error
 */
function pg_connect_access_token($connection_id, $scopes = array(), $force = false)
{
    $fail = function ($error) {
        return array('ok' => false, 'token' => '', 'error' => $error);
    };

    if (!pg_connect_schema_ready()) {
        return $fail(lang('The connected account was not found.'));
    }

    $read = function () use ($connection_id) {
        return db_item("SELECT * FROM connect_accounts WHERE id = '" . (int) $connection_id . "' AND provider <> 'service'");
    };

    $row = $read();

    if (!is_array($row)) {
        return $fail(lang('The connected account was not found.'));
    }

    $provider = pg_connect_provider($row['provider']);

    if (!is_array($provider)) {
        return $fail(lang('The provider of this connection is not known to this version.'));
    }

    if ($row['status'] !== 'active') {
        return $fail(($row['last_error'] !== '') ? $row['last_error'] : lang('The account has to be connected again.'));
    }

    $scopes = pg_connect_token_scopes($provider, $scopes);
    $key = pg_connect_access_key($provider, $scopes);
    $now = time();

    $secret = pg_connect_unseal($row['secret']);
    $seen = pg_connect_cached_access($secret, $key, $now);

    if (!$force && ($seen !== '')) {
        pg_connect_touch($row);

        return array('ok' => true, 'token' => $seen, 'error' => '');
    }

    $lock = 'pg_connect_' . (int) $row['id'];
    $locked = ((int) db_value("SELECT GET_LOCK('" . e($lock) . "', 15)") === 1);

    // Another request may have renewed it while this one waited.
    $row = $read();
    $secret = is_array($row) ? pg_connect_unseal($row['secret']) : array();
    $cached = pg_connect_cached_access($secret, $key, $now);
    $step = pg_connect_renew_step($locked, $cached, $seen, $force);

    if (!is_array($row)) {
        $result = $fail(lang('The connected account was not found.'));
    } elseif ($step === 'cached') {
        pg_connect_touch($row);

        $result = array('ok' => true, 'token' => $cached, 'error' => '');
    } elseif ($step === 'busy') {
        // The request holding the lock is still waiting on the provider; the
        // connection stays as it is and the next call tries again.
        $result = $fail(lang('The account is being renewed by another request. Please try again in a moment.'));
    } else {
        // What it says is kept on the account and read by staff, also when a
        // visitor's request that sends mail is the one that asks.
        $result = pg_staff_lang(function () use ($row, $provider, $secret, $scopes, $key) {
            return pg_connect_refresh($row, $provider, $secret, $scopes, $key);
        });
    }

    if ($locked) {
        db("SELECT RELEASE_LOCK('" . e($lock) . "')");
    }

    return $result;
}

/**
 * What a request that waited for a connection's renewal lock does next:
 * 'cached' takes the token found after the wait (stored by the request that
 * held the lock, or, when forced, one other than the refused token),
 * 'refresh' renews it, and 'busy' gives up for now. A renewal without the
 * lock could send a refresh token the holder is about to have replaced: a
 * provider that rotates them (Microsoft, an MCP server) then refuses it as
 * invalid_grant and the connection would be marked to be connected again.
 *
 * @param bool   $locked whether GET_LOCK was had within its wait
 * @param string $cached the token cached after the wait, or ''
 * @param string $seen   the token cached before it, or ''
 * @param bool   $force  the caller wants a token other than the cached one
 * @return string 'cached', 'refresh' or 'busy'
 */
function pg_connect_renew_step($locked, $cached, $seen, $force)
{
    if (((string) $cached !== '') && (!$force || ((string) $cached !== (string) $seen))) {
        return 'cached';
    }

    return $locked ? 'refresh' : 'busy';
}

/**
 * Renews a connection's access token with its refresh token. Called under
 * the lock pg_connect_access_token() holds.
 *
 * @return array ok, token, error
 */
function pg_connect_refresh($row, $provider, $secret, $scopes, $key)
{
    $refresh_token = isset($secret['refresh_token']) ? (string) $secret['refresh_token'] : '';

    if ($refresh_token === '') {
        // A provider whose tokens do not end (GitHub) gets here only when its
        // token was refused: the permission was withdrawn.
        pg_connect_mark_reauth($row, !empty($provider['refresh_optional'])
            ? lang('The provider no longer accepts the permission.')
            : lang('The provider gave no lasting permission.'));

        return array('ok' => false, 'token' => '', 'error' => lang('The account has to be connected again.'));
    }

    $app = pg_connect_app($row['provider']);

    if (!pg_connect_app_ready($app)) {
        $error = lang('The application for this provider is not set up on Connected accounts.');

        db("UPDATE connect_accounts SET last_error = '" . e($error) . "' WHERE id = '" . (int) $row['id'] . "'");

        return array('ok' => false, 'token' => '', 'error' => $error);
    }

    $params = array('grant_type' => 'refresh_token', 'refresh_token' => $refresh_token);

    if ($scopes) {
        $params['scope'] = implode(' ', pg_connect_scope_list(array_merge($scopes, array('offline_access'))));
    }

    $response = pg_connect_token_request($provider, $app, $params);

    if (!$response['ok']) {
        // invalid_grant is the provider saying the permission itself is gone:
        // withdrawn by the person, expired, or the password changed. Anything
        // else (a timeout, a 500) is a bad moment and the next call retries.
        if (pg_connect_grant_lost($response)) {
            pg_connect_mark_reauth($row, $response['error']);
        } else {
            $kept = pg_connect_kept_error($response, pg_connect_cached_access($secret, $key, time(), 0) === '', (string) ($row['last_error'] ?? ''));

            db("UPDATE connect_accounts SET last_error = '" . e($kept) . "' WHERE id = '" . (int) $row['id'] . "'");
        }

        return array('ok' => false, 'token' => '', 'error' => $response['error']);
    }

    $now = time();
    $parsed = pg_connect_token_response($response['data'], $now, pg_connect_default_ttl($provider), pg_connect_scope_delimiter($provider));

    $secret = pg_connect_store_access($secret, $key, $parsed['access_token'], $parsed['expires_at'], $now);

    if ($parsed['refresh_token'] !== '') {
        $secret['refresh_token'] = $parsed['refresh_token'];
    }

    db(
        "UPDATE connect_accounts
        SET
            secret = '" . e(pg_connect_seal($secret)) . "',
            last_error = '',
            refreshed_timestamp = '" . $now . "',
            last_used_timestamp = '" . $now . "'
        WHERE id = '" . (int) $row['id'] . "'");

    return array('ok' => true, 'token' => $parsed['access_token'], 'error' => '');
}

/**
 * Whether a refused renewal means the account's permission is gone.
 * Microsoft answers invalid_grant also when nobody consented to the one
 * resource a token was asked for (AADSTS65001, e.g. SharePoint for the
 * OneDrive picker): the account still works for everything else, so it
 * stays connected and the caller shows the error.
 *
 * @param array $response error_code, error (pg_connect_token_request())
 * @return bool
 */
function pg_connect_grant_lost($response)
{
    if ((string) ($response['error_code'] ?? '') !== 'invalid_grant') {
        return false;
    }

    return strpos((string) ($response['error'] ?? ''), 'AADSTS65001') === false;
}

/**
 * Whether a connection's stored error says the provider refused the site's
 * application itself (a wrong client secret, a client not allowed the
 * grant) rather than the account. The row stays active, since connecting
 * the account again cannot fix it; the screen shows it as the
 * application's fault. Reads the code pg_connect_token_request() puts in
 * front of the error ("invalid_client: …"). Pure.
 *
 * @param string $last_error connect_accounts.last_error
 *
 * @return bool
 */
function pg_connect_app_rejected($last_error)
{
    $code = strtok(trim((string) $last_error), ':');

    return in_array($code, array('invalid_client', 'unauthorized_client'), true);
}

/**
 * What a failed renewal that leaves the row active writes to last_error.
 * A provider's own refusal ('refused', pg_connect_token_request()) once the
 * access token's time is over gets the mark pg_connect_renewal_refused()
 * reads; a mark already there stays through a busy service or a timeout,
 * which say nothing about the permission. Pure.
 *
 * @param array  $response   refused, error (pg_connect_token_request())
 * @param bool   $token_over no access token is good any more
 * @param string $last_error the row's error so far
 *
 * @return string
 */
function pg_connect_kept_error($response, $token_over, $last_error)
{
    $error = (string) $response['error'];

    if (!empty($response['refused'])) {
        return $token_over ? pg_connect_clip('renewal_refused: ' . $error) : $error;
    }

    return pg_connect_renewal_refused($last_error) ? $last_error : $error;
}

/**
 * Whether a connection's stored error says the provider refused to renew it
 * and no access token is left. The row stays active, so the next call tries
 * again and a good renewal clears the error. Pure.
 *
 * @param string $last_error connect_accounts.last_error
 *
 * @return bool
 */
function pg_connect_renewal_refused($last_error)
{
    return strpos((string) $last_error, 'renewal_refused: ') === 0;
}

/**
 * A connection's stored error as it is shown: the provider's own words,
 * without the mark of pg_connect_kept_error(). Pure.
 *
 * @param string $last_error connect_accounts.last_error
 *
 * @return string
 */
function pg_connect_error_text($last_error)
{
    return pg_connect_renewal_refused($last_error) ? substr((string) $last_error, strlen('renewal_refused: ')) : (string) $last_error;
}

/**
 * Notes that a connection was used, at most once a minute.
 *
 * @param array $row
 */
function pg_connect_touch($row)
{
    if ((int) $row['last_used_timestamp'] < (time() - 60)) {
        db("UPDATE connect_accounts SET last_used_timestamp = UNIX_TIMESTAMP() WHERE id = '" . (int) $row['id'] . "'");
    }
}

/**
 * A call to a provider's API with a connection's access token. A 401 renews
 * the token once and repeats the call.
 *
 * @param int    $connection_id
 * @param string $method
 * @param string $url     https only (api_http_request())
 * @param array  $options api_http_request() options; max_body defaults to 1 MB
 * @param array  $scopes  Microsoft: the scopes the call needs
 * @return array ok, status, body, data (decoded JSON or null), error
 */
function pg_connect_api($connection_id, $method, $url, $options = array(), $scopes = array())
{
    require_once(PG_FUNCTIONS_DIR . '/includes/api/outbound/http.php');

    if (!isset($options['max_body'])) {
        $options['max_body'] = 1048576;
    }

    if (!isset($options['agent'])) {
        $options['agent'] = 'connect';
    }

    $headers = isset($options['headers']) ? $options['headers'] : array();

    $result = array('ok' => false, 'status' => 0, 'body' => '', 'data' => null, 'error' => '');

    for ($attempt = 0; $attempt < 2; $attempt++) {
        $token = pg_connect_access_token($connection_id, $scopes, $attempt > 0);

        if (!$token['ok']) {
            $result['error'] = $token['error'];

            return $result;
        }

        $options['headers'] = array_merge($headers, array('Authorization: Bearer ' . $token['token']));

        $result = api_http_request($method, $url, $options);

        if ((int) $result['status'] !== 401) {
            break;
        }
    }

    $result['data'] = json_decode((string) $result['body'], true);

    return $result;
}


/**
 * Whether a connection still works, for the Check button of Connected
 * accounts. A provider whose tokens renew is asked for a fresh token; one
 * whose token does not end (GitHub) has nothing to renew, so its check_url is
 * called with the token instead, and a refusal there marks the account to be
 * connected again (pg_connect_api()).
 *
 * @param array $account pg_connect_account()
 * @return array ok, error
 */
function pg_connect_check($account)
{
    $provider = pg_connect_provider($account['provider']);

    if (is_array($provider) && !empty($provider['check_url'])) {
        $result = pg_connect_api($account['id'], 'GET', (string) $provider['check_url'], array('headers' => array('Accept: application/json')));

        if ($result['ok']) {
            return array('ok' => true, 'error' => '');
        }

        return array('ok' => false, 'error' => ($result['error'] !== '') ? $result['error'] : ('HTTP ' . (int) $result['status']));
    }

    $token = pg_connect_access_token($account['id'], array(), true);

    return array('ok' => $token['ok'], 'error' => $token['error']);
}


/* ---------------------------------------------------------------------------
   Connecting
   --------------------------------------------------------------------------- */

/**
 * Begins connecting an account: the address to send the browser to.
 *
 * The state, the PKCE verifier and the nonce stay in the person's session;
 * the callback (connect.php) must come back in the same session.
 *
 * @param string $provider_key
 * @param string $purpose_key
 * @param string $owner         'site' or 'person'
 * @param array  $user          the signed-in person
 * @param string $return        the screen to come back to
 * @param int    $connection_id an existing connection to renew, or 0
 * @return array ok, url, error
 */
function pg_connect_start($provider_key, $purpose_key, $owner, $user, $return, $connection_id = 0)
{
    $fail = function ($error) {
        return array('ok' => false, 'url' => '', 'error' => $error);
    };

    if (!pg_connect_can_seal()) {
        return $fail(lang('This site has no encryption key, so it cannot keep the permissions of a connected account.'));
    }

    $provider = pg_connect_provider($provider_key);
    $purpose = pg_connect_purpose($purpose_key);

    // A sign-in-only provider (accounts => false) has nothing to connect.
    if (!is_array($provider) || (isset($provider['accounts']) && ($provider['accounts'] === false))
        || !pg_connect_purpose_allows($purpose, $provider_key, $owner)) {
        return $fail(lang('This kind of connection is not available.'));
    }

    // A provider connected from a pasted refresh token has no consent page
    // to send the browser to.
    if (pg_connect_pasted($provider)) {
        return $fail(lang(array(
            'string' => 'Paste a refresh token in the {var:1} panel of the Connections list and press Connect.',
            'vars'   => $provider['label'])));
    }

    $app = pg_connect_app($provider_key);

    if (!pg_connect_app_ready($app) || (pg_connect_provider_redirect($provider, $app) === '')) {
        return $fail(lang(array(
            'string' => 'The {var:1} application is not set up yet. Enter it on Connected accounts first.',
            'vars'   => $provider['label'])));
    }

    $login_hint = '';
    $purpose_keys = array($purpose_key);
    $scopes = pg_connect_request_scopes($provider, $purpose);

    // Connecting an account again asks for everything it already serves, so
    // a renewed permission is not narrower than the one it replaces.
    if ($connection_id > 0) {
        $existing = pg_connect_account($connection_id);

        if (pg_connect_renewal_allowed($existing, $provider_key, $owner, (int) $user['id'])) {
            // A provider that names no account has no account to hint at.
            $login_hint = (isset($provider['identity']) && ($provider['identity'] === false)) ? '' : $existing['label'];

            foreach ($existing['purposes'] as $existing_purpose_key) {
                $existing_purpose = pg_connect_purpose($existing_purpose_key);

                if (pg_connect_purpose_allows($existing_purpose, $provider_key, $owner)) {
                    $purpose_keys[] = $existing_purpose_key;
                    $scopes = array_merge($scopes, pg_connect_request_scopes($provider, $existing_purpose));
                }
            }
        }
    }

    $state = bin2hex(random_bytes(16));
    $pkce = pg_connect_pkce();

    // A provider that does not carry the nonce into its identity token says
    // so ('nonce' => false); none is sent and none is expected back. The
    // token still comes straight from its token endpoint, in answer to a
    // request that carried the PKCE verifier and the client secret.
    $nonce = (isset($provider['nonce']) && ($provider['nonce'] === false)) ? '' : bin2hex(random_bytes(16));

    $pending = (isset($_SESSION['software']['connect']) && is_array($_SESSION['software']['connect']))
        ? $_SESSION['software']['connect']
        : array();

    // A handful at most: a person who opens several tabs gets each of them
    // back, and abandoned attempts do not pile up in the session.
    while (count($pending) >= 5) {
        array_shift($pending);
    }

    $pending[$state] = array(
        'provider' => $provider_key,
        'purpose'  => $purpose_key,
        'purposes' => pg_connect_scope_list($purpose_keys),
        'owner'    => $owner,
        'user_id'  => (int) $user['id'],
        'return'   => pg_connect_return_path($return),
        'verifier' => $pkce['verifier'],
        'nonce'    => $nonce,
        'started'  => time(),
    );

    $url = pg_connect_authorize_url($provider, $app, array(
        'redirect_uri' => pg_connect_provider_redirect($provider, $app),
        'scopes'       => pg_connect_scope_list($scopes),
        'state'        => $state,
        'challenge'    => $pkce['challenge'],
        'nonce'        => $nonce,
        'login_hint'   => $login_hint,
    ));

    if ($url === '') {
        return $fail(lang(array(
            'string' => 'The {var:1} application is not set up yet. Enter it on Connected accounts first.',
            'vars'   => $provider['label'])));
    }

    $_SESSION['software']['connect'] = $pending;

    return array('ok' => true, 'url' => $url, 'error' => '');
}

/**
 * The parameters of the return address a provider names to be kept
 * ('return_params': name => pattern), such as QuickBooks' realmId, the one
 * place its company is named. A value missing or not matching its pattern
 * is left out. Pure.
 *
 * @param array $provider
 * @param array $query the callback's query parameters
 * @return array name => value
 */
function pg_connect_return_params($provider, $query)
{
    $kept = array();
    $names = (is_array($provider) && isset($provider['return_params']) && is_array($provider['return_params'])) ? $provider['return_params'] : array();

    foreach ($names as $name => $pattern) {
        $value = (is_array($query) && isset($query[$name]) && is_string($query[$name])) ? $query[$name] : '';

        if (($value !== '') && (strlen($value) <= 200) && is_string($pattern) && (preg_match($pattern, $value) === 1)) {
            $kept[(string) $name] = $value;
        }
    }

    return $kept;
}

/**
 * Keeps a connection that was just made: the row of the provider, owner and
 * account is updated or added, its purposes and scopes merged with what it
 * already served, the refresh token and the first access token sealed.
 * Shared by the provider's redirect (pg_connect_finish()) and a pasted
 * refresh token (pg_connect_paste()).
 *
 * @param array  $provider
 * @param array  $purpose  the purpose connected now
 * @param array  $purposes every purpose the connection serves after this
 * @param int    $owner_id 0 for the site, else the person's id
 * @param int    $user_id  the person connecting
 * @param array  $identity id, label (pg_connect_identity())
 * @param array  $tokens   pg_connect_token_response()
 * @param int    $now
 * @return array ok, error, connection_id
 */
function pg_connect_save_account($provider, $purpose, $purposes, $owner_id, $user_id, $identity, $tokens, $now)
{
    $owner_id = (int) $owner_id;

    $existing = db_item(
        "SELECT * FROM connect_accounts
        WHERE
            provider = '" . e($provider['key']) . "'
            AND user_id = '" . $owner_id . "'
            AND external_id = '" . e($identity['id']) . "'");

    $secret = is_array($existing) ? pg_connect_unseal($existing['secret']) : array();

    if ($tokens['refresh_token'] !== '') {
        $secret['refresh_token'] = $tokens['refresh_token'];
    }

    // Without a refresh token the connection lasts as long as its access
    // token; a provider that may hand out none says so, and the account is
    // connected again when the token stops working.
    if ((!isset($secret['refresh_token']) || ($secret['refresh_token'] === '')) && empty($provider['refresh_optional'])) {
        return array('ok' => false, 'connection_id' => 0, 'error' => lang(array(
            'string' => '{var:1} gave no lasting permission, so the account could not be kept connected. Remove this site from the account\'s connected apps and try again.',
            'vars'   => $provider['label'])));
    }

    // A provider that issues one token per resource answers the code with a
    // token for whichever resource it picked; the first call fetches the one
    // it needs instead of trusting a cache entry that may name the wrong one.
    if (empty($provider['token_per_scope'])) {
        $secret = pg_connect_store_access($secret, 'default', $tokens['access_token'], $tokens['expires_at'], $now);
    }

    // What the account now allows. A provider with one token per resource
    // lists only that token's resource in its answer, though the person
    // agreed to everything asked for on one screen, so the request counts.
    $requested = pg_connect_request_scopes($provider, $purpose);

    if (!$tokens['scopes']) {
        $granted = $requested;
    } elseif (!empty($provider['token_per_scope'])) {
        $granted = pg_connect_scope_list(array_merge($requested, $tokens['scopes']));
    } else {
        $granted = $tokens['scopes'];
    }

    $scopes = $granted;

    if (is_array($existing)) {
        $purposes = pg_connect_scope_list(array_merge(pg_connect_scope_list(str_replace(',', ' ', (string) $existing['purposes'])), $purposes));
        $scopes = pg_connect_scope_list(array_merge(pg_connect_scope_list((string) $existing['scopes']), $granted));
    }

    $columns = "label = '" . e($identity['label']) . "',
        purposes = '" . e(implode(',', $purposes)) . "',
        scopes = '" . e(implode(' ', $scopes)) . "',
        secret = '" . e(pg_connect_seal($secret)) . "',
        status = 'active',
        last_error = '',
        refreshed_timestamp = '" . $now . "'";

    if (is_array($existing)) {
        db("UPDATE connect_accounts SET " . $columns . " WHERE id = '" . (int) $existing['id'] . "'");

        $connection_id = (int) $existing['id'];

        require_once(PG_FUNCTIONS_DIR . '/includes/fn/connect_stopped.php');
        pg_connect_stopped_clear($connection_id);
    } else {
        db(
            "INSERT INTO connect_accounts SET
                provider = '" . e($provider['key']) . "',
                user_id = '" . $owner_id . "',
                external_id = '" . e($identity['id']) . "',
                created_user_id = '" . (int) $user_id . "',
                created_timestamp = '" . $now . "',
                " . $columns);

        $connection_id = (int) mysqli_insert_id(db::$con);
    }

    return array('ok' => true, 'error' => '', 'connection_id' => (int) $connection_id);
}

/**
 * A failed connection's error as the person reads it: when Google refused
 * the site's application (pg_google_cloud_client_refused()), the sentence
 * naming the place on Connections to correct it, Google's own words after
 * it; any other error as it is. Plain text: the message is shown escaped.
 *
 * @param array  $provider
 * @param array  $app   pg_connect_app() of the provider
 * @param string $code  the error code (the redirect's error, the token
 *                      request's error_code)
 * @param string $error the error text
 * @return string
 */
function pg_connect_refused_text($provider, $app, $code, $error)
{
    if (($provider['key'] !== 'google') || !function_exists('pg_google_cloud_client_refused')) {
        return $error;
    }

    $refused = pg_google_cloud_client_refused($error, isset($app['source']) ? $app['source'] : 'connect', $code);

    return ($refused === null) ? $error : $refused['text'] . ' ' . lang(array('string' => 'Details: {var:1}', 'vars' => $error));
}

/**
 * Finishes connecting an account, from the provider's redirect.
 *
 * @param array $query the callback's query parameters
 * @param array $user  the signed-in person
 * @return array ok, error, return, connection_id, label, params (the
 *               return's parameters the provider keeps,
 *               pg_connect_return_params())
 */
function pg_connect_finish($query, $user)
{
    $state = (isset($query['state']) && is_string($query['state'])) ? $query['state'] : '';

    $pending = null;

    if (($state !== '') && isset($_SESSION['software']['connect'][$state])) {
        $pending = $_SESSION['software']['connect'][$state];
        unset($_SESSION['software']['connect'][$state]);
    }

    $fail = function ($error, $return = 'connections.php') {
        return array('ok' => false, 'error' => $error, 'return' => $return, 'connection_id' => 0, 'label' => '', 'params' => array());
    };

    if (!is_array($pending) || ((int) $pending['user_id'] !== (int) $user['id'])) {
        return $fail(lang('The connection could not be verified. Please start it again.'));
    }

    $return = $pending['return'];

    if ((int) $pending['started'] < (time() - 900)) {
        return $fail(lang('The connection took too long. Please start it again.'), $return);
    }

    $provider = pg_connect_provider($pending['provider']);
    $purpose = pg_connect_purpose($pending['purpose']);
    $app = pg_connect_app($pending['provider']);

    if (!is_array($provider) || !is_array($purpose) || !pg_connect_app_ready($app)) {
        return $fail(lang('This kind of connection is not available.'), $return);
    }

    if (isset($query['error'])) {
        $error = is_string($query['error']) ? $query['error'] : '';

        // TikTok Shop names a refusal auth_denied.
        return $fail(in_array($error, array('access_denied', 'auth_denied'), true)
            ? lang('The permission was not given, so nothing was connected.')
            : lang(array('string' => '{var:1} did not connect the account: {var:2}', 'vars' => array(
                $provider['label'],
                pg_connect_refused_text($provider, $app, $error,
                    pg_connect_clip($error . ((isset($query['error_description']) && is_string($query['error_description'])) ? ' - ' . $query['error_description'] : ''))))))
            , $return);
    }

    // RFC 9207: when the provider names itself on the redirect, it has to be
    // the provider this attempt was sent to. One redirect address serves
    // every provider, so this is what tells them apart.
    // A provider that said it always names itself (authorization server
    // metadata: authorization_response_iss_parameter_supported) has to.
    if ((isset($query['iss']) || !empty($provider['iss_required']))
        && !pg_connect_issuer_matches($provider, (isset($query['iss']) && is_string($query['iss'])) ? $query['iss'] : '')) {
        // Logged, as a failed token request is: a provider that starts
        // naming itself shows up here instead of failing without a trace.
        if (function_exists('log_activity')) {
            log_activity(pg_connect_issuer_refused_note($provider, (isset($query['iss']) && is_string($query['iss'])) ? $query['iss'] : ''), '');
        }

        return $fail(lang('The connection could not be verified. Please start it again.'), $return);
    }

    $code = (isset($query['code']) && is_string($query['code'])) ? $query['code'] : '';

    if ($code === '') {
        return $fail(lang('The connection could not be verified. Please start it again.'), $return);
    }

    $response = pg_connect_token_request($provider, $app, array(
        'grant_type'    => 'authorization_code',
        'code'          => $code,
        'redirect_uri'  => pg_connect_provider_redirect($provider, $app),
        'code_verifier' => $pending['verifier'],
    ));

    if (!$response['ok']) {
        if (function_exists('log_activity')) {
            log_activity(lang(array(
                'string' => 'connecting a {var:1} account failed ({var:2})',
                'vars'   => array($provider['label'], $response['error']))), '');
        }

        return $fail(lang(array(
            'string' => '{var:1} did not connect the account: {var:2}',
            'vars'   => array($provider['label'], pg_connect_refused_text($provider, $app, $response['error_code'], $response['error'])))), $return);
    }

    $now = time();
    $tokens = pg_connect_token_response($response['data'], $now, pg_connect_default_ttl($provider), pg_connect_scope_delimiter($provider));

    // A provider that names no account (an MCP server) has one connection
    // per owner, under a fixed id.
    $anonymous = isset($provider['identity']) && ($provider['identity'] === false);

    $claims = (!$anonymous && ($tokens['id_token'] !== '')) ? pg_google_jwt_payload($tokens['id_token']) : null;

    if ($anonymous) {
        $claims = array('sub' => 'account', 'name' => isset($provider['account_label']) ? (string) $provider['account_label'] : (string) $provider['label']);
    } elseif (is_array($claims)) {
        $problem = pg_connect_claims_problem($provider, $claims, $app['client_id'], $pending['nonce'], $now);

        if ($problem !== '') {
            return $fail(lang(array(
                'string' => '{var:1} did not connect the account: {var:2}',
                'vars'   => array($provider['label'], $problem))), $return);
        }
    } elseif (pg_connect_endpoint($provider, $app, 'userinfo_url') !== '') {
        require_once(PG_FUNCTIONS_DIR . '/includes/api/outbound/http.php');
        $info = api_http_request('GET', pg_connect_endpoint($provider, $app, 'userinfo_url'), array(
            'headers'  => array('Authorization: Bearer ' . $tokens['access_token'], 'Accept: application/json'),
            'timeout'  => 15,
            'max_body' => 65536,
            'agent'    => 'connect',
        ));

        $claims = $info['ok'] ? json_decode((string) $info['body'], true) : null;
    }

    $identity = pg_connect_identity(
        is_array($claims) ? $claims : array(),
        (isset($provider['identity_fields']) && is_array($provider['identity_fields'])) ? $provider['identity_fields'] : array());

    if ($identity['id'] === '') {
        return $fail(lang(array(
            'string' => '{var:1} did not say which account was connected. Please try again.',
            'vars'   => $provider['label'])), $return);
    }

    $saved = pg_connect_save_account($provider, $purpose,
        (isset($pending['purposes']) && is_array($pending['purposes'])) ? $pending['purposes'] : array($purpose['key']),
        ($pending['owner'] === 'person') ? (int) $user['id'] : 0, (int) $user['id'], $identity, $tokens, $now);

    if (!$saved['ok']) {
        return $fail($saved['error'], $return);
    }

    $connection_id = $saved['connection_id'];

    if (function_exists('log_activity')) {
        log_activity(lang(array(
            'string' => 'connected the {var:1} account {var:2} ({var:3})',
            'vars'   => array($provider['label'], $identity['label'], $purpose['label']))), $_SESSION['sessionusername'] ?? '');
    }

    return array('ok' => true, 'error' => '', 'return' => $return, 'connection_id' => $connection_id, 'label' => $identity['label'],
        'params' => pg_connect_return_params($provider, $query));
}

/**
 * Whether a provider's accounts are connected from a refresh token the
 * person pastes ('connect_by' => 'refresh_token'): a private application
 * the account's own owner authorized in the provider's console (Amazon),
 * with no consent page and no return address. Pure.
 *
 * @param array|null $provider
 * @return bool
 */
function pg_connect_pasted($provider)
{
    return is_array($provider) && isset($provider['connect_by']) && ($provider['connect_by'] === 'refresh_token');
}

/**
 * A pasted refresh token, trimmed, or '' when it cannot be one: empty,
 * longer than 2,048 characters, or holding a space or a character outside
 * printable ASCII. Pure.
 *
 * @param mixed $token
 * @return string
 */
function pg_connect_pasted_token($token)
{
    $token = is_string($token) ? trim($token) : '';

    if (($token === '') || (strlen($token) > 2048) || !preg_match('/^[\x21-\x7E]+$/D', $token)) {
        return '';
    }

    return $token;
}

/**
 * Connects an account from a refresh token the person pasted. The token is
 * tried at once on the provider's token endpoint; the account it names is
 * the provider's 'paste_identity' function's answer for the access token
 * it gave (Amazon: the region whose API accepts it), else one account per
 * owner. Pasting a token for an account already connected replaces its
 * token, so the same form connects it again.
 *
 * @param string $provider_key
 * @param string $purpose_key
 * @param string $owner         'site' or 'person'
 * @param array  $user          the signed-in person
 * @param string $refresh_token as pasted
 * @return array ok, error, connection_id, label
 */
function pg_connect_paste($provider_key, $purpose_key, $owner, $user, $refresh_token)
{
    $fail = function ($error) {
        return array('ok' => false, 'error' => $error, 'connection_id' => 0, 'label' => '');
    };

    if (!pg_connect_can_seal()) {
        return $fail(lang('This site has no encryption key, so it cannot keep the permissions of a connected account.'));
    }

    $provider = pg_connect_provider($provider_key);
    $purpose = pg_connect_purpose($purpose_key);

    if (!pg_connect_pasted($provider) || !pg_connect_purpose_allows($purpose, $provider_key, $owner)) {
        return $fail(lang('This kind of connection is not available.'));
    }

    $app = pg_connect_app($provider_key);

    if (!pg_connect_app_ready($app)) {
        return $fail(lang(array(
            'string' => 'The {var:1} application is not set up yet. Enter it on Connected accounts first.',
            'vars'   => $provider['label'])));
    }

    $refresh_token = pg_connect_pasted_token($refresh_token);

    if ($refresh_token === '') {
        return $fail(lang('Paste the whole refresh token, with no spaces.'));
    }

    $response = pg_connect_token_request($provider, $app, array('grant_type' => 'refresh_token', 'refresh_token' => $refresh_token));

    if (!$response['ok']) {
        if (function_exists('log_activity')) {
            log_activity(lang(array(
                'string' => 'connecting a {var:1} account failed ({var:2})',
                'vars'   => array($provider['label'], $response['error']))), '');
        }

        return $fail(lang(array(
            'string' => '{var:1} did not connect the account: {var:2}',
            'vars'   => array($provider['label'], $response['error']))));
    }

    $now = time();
    $tokens = pg_connect_token_response($response['data'], $now, pg_connect_default_ttl($provider), pg_connect_scope_delimiter($provider));

    // The endpoint answers a renewal without a new refresh token, or with the
    // same one: the pasted token is what lasts.
    if ($tokens['refresh_token'] === '') {
        $tokens['refresh_token'] = $refresh_token;
    }

    $identity = array('id' => 'account', 'label' => isset($provider['account_label']) ? (string) $provider['account_label'] : (string) $provider['label']);

    if (!empty($provider['paste_identity']) && is_string($provider['paste_identity']) && function_exists($provider['paste_identity'])) {
        $named = call_user_func($provider['paste_identity'], $tokens['access_token']);

        if (!is_array($named) || empty($named['ok'])) {
            return $fail(lang(array(
                'string' => '{var:1} did not connect the account: {var:2}',
                'vars'   => array($provider['label'], pg_connect_clip(is_array($named) && isset($named['error']) ? (string) $named['error'] : '')))));
        }

        $identity = array('id' => (string) $named['id'], 'label' => (string) $named['label']);
    }

    $saved = pg_connect_save_account($provider, $purpose, array($purpose['key']), ($owner === 'person') ? (int) $user['id'] : 0, (int) $user['id'], $identity, $tokens, $now);

    if (!$saved['ok']) {
        return $fail($saved['error']);
    }

    if (function_exists('log_activity')) {
        log_activity(lang(array(
            'string' => 'connected the {var:1} account {var:2} ({var:3})',
            'vars'   => array($provider['label'], $identity['label'], $purpose['label']))), $_SESSION['sessionusername'] ?? '');
    }

    return array('ok' => true, 'error' => '', 'connection_id' => $saved['connection_id'], 'label' => $identity['label']);
}

/**
 * A message for the screen a connection returns to, with the account it
 * connected. A copy waits for pg_connect_last_take(): a screen another card
 * shares (E-mail's two tabs) may have shown the message already.
 *
 * @param string $kind          'notice' or 'error'
 * @param string $text
 * @param int    $connection_id the account connected, 0 for none
 * @param array  $params        the return's parameters the provider keeps
 *                              (pg_connect_finish()'s params)
 */
function pg_connect_flash($kind, $text, $connection_id = 0, $params = array())
{
    $_SESSION['software']['connect_flash'] = array('kind' => ($kind === 'error') ? 'error' : 'notice', 'text' => (string) $text, 'connection_id' => (int) $connection_id,
        'params' => is_array($params) ? $params : array());
    $_SESSION['software']['connect_last'] = $_SESSION['software']['connect_flash'];
}

/**
 * How the last connection ended, once, whoever showed its message: Add a
 * mailbox goes on with the account it connected.
 *
 * @return array|null kind, text, connection_id
 */
function pg_connect_last_take()
{
    $last = $_SESSION['software']['connect_last'] ?? null;
    unset($_SESSION['software']['connect_last']);

    return is_array($last) ? $last : null;
}

/**
 * The message pg_connect_flash() left, once.
 *
 * @return array|null kind, text, connection_id
 */
function pg_connect_flash_take()
{
    if (!isset($_SESSION['software']['connect_flash']) || !is_array($_SESSION['software']['connect_flash'])) {
        return null;
    }

    $flash = $_SESSION['software']['connect_flash'];
    unset($_SESSION['software']['connect_flash']);

    return $flash;
}

/**
 * Hidden fields of the form that starts a connection (POST to connect.php).
 * The form is the caller's, outside any other form.
 *
 * @param string $provider_key
 * @param string $purpose_key
 * @param string $return
 * @param string $owner 'site' or 'person'
 * @param int    $connection_id an existing connection to renew, or 0
 * @return string
 */
function pg_connect_start_fields($provider_key, $purpose_key, $return, $owner = 'site', $connection_id = 0)
{
    return get_token_field()
        . '<input type="hidden" name="provider" value="' . h($provider_key) . '">'
        . '<input type="hidden" name="purpose" value="' . h($purpose_key) . '">'
        . '<input type="hidden" name="owner" value="' . h(($owner === 'person') ? 'person' : 'site') . '">'
        . '<input type="hidden" name="return" value="' . h(pg_connect_return_path($return)) . '">'
        . '<input type="hidden" name="connection_id" value="' . (int) $connection_id . '">';
}


/* ---------------------------------------------------------------------------
   Service tokens
   --------------------------------------------------------------------------- */

/**
 * Tokens a server-to-server integration fetched for itself (a password or
 * client_credentials grant), kept sealed in connect_accounts under provider
 * 'service' rather than in a file of its own.
 *
 * @param string $key the integration's name for it, e.g. 'parasut'
 * @return array the data put there, or array()
 */
function pg_connect_service_get($key)
{
    if (!pg_connect_schema_ready()) {
        return array();
    }

    $stored = db_value(
        "SELECT secret FROM connect_accounts
        WHERE provider = 'service' AND user_id = '0' AND external_id = '" . e($key) . "'");

    return ($stored === null) ? array() : pg_connect_unseal($stored);
}

/**
 * @param string $key
 * @param string $label what the screens may show about it
 * @param array  $data
 * @return bool false when the site has no encryption key or the tables are
 *              not there yet
 */
function pg_connect_service_put($key, $label, $data)
{
    $sealed = pg_connect_schema_ready() ? pg_connect_seal($data) : '';

    if ($sealed === '') {
        return false;
    }

    $columns = "label = '" . e(pg_connect_clip($label)) . "',
        secret = '" . e($sealed) . "',
        status = 'active',
        refreshed_timestamp = UNIX_TIMESTAMP(),
        last_used_timestamp = UNIX_TIMESTAMP()";

    $id = db_value(
        "SELECT id FROM connect_accounts
        WHERE provider = 'service' AND user_id = '0' AND external_id = '" . e($key) . "'");

    if ($id !== null) {
        db("UPDATE connect_accounts SET " . $columns . " WHERE id = '" . (int) $id . "'");
    } else {
        db(
            "INSERT INTO connect_accounts SET
                provider = 'service',
                user_id = '0',
                external_id = '" . e($key) . "',
                created_timestamp = UNIX_TIMESTAMP(),
                " . $columns);
    }

    return true;
}

/**
 * @param string $key
 */
function pg_connect_service_delete($key)
{
    if (!pg_connect_schema_ready()) {
        return;
    }

    db("DELETE FROM connect_accounts WHERE provider = 'service' AND user_id = '0' AND external_id = '" . e($key) . "'");
}
