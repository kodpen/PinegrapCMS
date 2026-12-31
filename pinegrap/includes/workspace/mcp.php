<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - other services' MCP servers, each under an alias.
 *
 * An administrator adds an MCP server - a code host's, a documentation
 * site's, another Pinegrap site's - under an alias of its own (@github,
 * @docs). The site speaks to it as a client (includes/mcp/client.php), with
 * one connection for the whole site: the credential the administrator
 * entered. The server's tools are listed on the settings screen. The first
 * read turns on the ones the server marks as reading only; every other tool
 * is off until the administrator turns it on.
 *
 * Because the connection is shared, whoever writes to the alias acts with the
 * administrator's account on the other service. So on a shared connection a
 * tool that may change something there is never turned on: only a tool the
 * server says reads only, or one that the administrator declares reads only
 * when the server says nothing either way. A tool the server marks as
 * destructive stays off. Tools that write are for servers people sign in to
 * themselves, below.
 *
 * The credential is kept encrypted with the site's key and is never shown
 * again; the screen offers an empty field that keeps it when left empty.
 *
 * A server that signs in with OAuth (auth_kind 'oauth') has no credential
 * here: the site is a client of the service's authorization server, found by
 * discovery when the server is saved (pg_mcp_client_discover_auth()), and an
 * administrator connects the site's account with the card's Connect button.
 * The tokens are a connected account (includes/fn/connect.php) under the
 * provider key mcp_<server id>, which ws_mcp_connect_provider() builds from
 * what discovery found; every request carries the account's access token,
 * renewed there.
 *
 * On such a server each person may also connect an account of their own
 * (owner 'person'). A tool that reads is called with the asker's own account
 * when they have one, else with the site's. A tool that writes can be turned
 * on there too, as one that asks first ('approve'): calling it runs nothing,
 * the call waits under the answer as a proposal (mcp_ask.php) and runs only
 * when the person who asked applies it, with their own account and never
 * with the site's, so nobody acts on the other service in somebody else's
 * name.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/mcp/client.php');

/**
 * The most servers a site may add.
 */
define('WS_MCP_MAX_SERVERS', 20);

/**
 * How long one request to a server may take on the settings screen, in
 * seconds.
 */
define('WS_MCP_SCREEN_TIMEOUT', 20);

/**
 * How long an access token is taken to last when the service's answer does
 * not say (a GitHub token does not end), in seconds. The server's 401 says
 * when it stopped working.
 */
define('WS_MCP_TOKEN_TTL', 157680000);

// The sign-in of a server that uses OAuth is a connected account whose
// provider is built from the server (includes/fn/connect.php).
if (function_exists('pg_connect_provider_builders')) {
    pg_connect_provider_builders('mcp_', 'ws_mcp_connect_provider');
}

/**
 * Has the schema step that brought MCP servers in (2026.4.10, 10.82) run?
 *
 * @return bool
 */
function ws_mcp_ready()
{
    static $ready = null;

    if ($ready === null) {
        $ready = function_exists('waf_table_has_column')
            && waf_table_has_column('ws_mcp_servers', 'tool_rules')
            && waf_table_has_column('ws_mcp_calls', 'status')
            && waf_table_has_column('ws_ai_requests', 'mcp_server_id');
    }

    return $ready;
}

/**
 * The ways a server can be told who the site is.
 *
 * @return array kind => label
 */
function ws_mcp_auth_kinds()
{
    return array(
        'none'   => lang('No credential'),
        'bearer' => lang('Access token (Bearer)'),
        'header' => lang('A header of the service\'s own'),
        'basic'  => lang('User name and password'),
        'oauth'  => lang('Sign in to the service (OAuth)'),
    );
}

/**
 * Aliases nobody's server may take: the assistants' own and the words that
 * mean everybody.
 *
 * @return string[]
 */
function ws_mcp_reserved_aliases()
{
    return array('ai', 'claude', 'pinegrap', 'mcp', 'all', 'everyone', 'here', 'channel', 'herkes', 'kanal', 'burada', 'hepsi', 'system', 'admin');
}

/**
 * An alias as it is kept: lower case, without the @ it is written with.
 *
 * @param string $alias
 * @return string
 */
function ws_mcp_alias_clean($alias)
{
    return strtolower(ltrim(trim((string) $alias), '@'));
}

/**
 * What is wrong with an alias, by its shape alone: '' when nothing is. It
 * starts with a letter, holds letters, digits, - and _, and is 2 to 32
 * characters long, so it reads the same in every language and in an
 * address.
 *
 * @param string $alias as ws_mcp_alias_clean() keeps it
 * @return string
 */
function ws_mcp_alias_shape_problem($alias)
{
    if (!preg_match('/^[a-z][a-z0-9_-]{1,31}$/', (string) $alias)) {
        return lang('An alias starts with a letter and holds 2 to 32 letters, digits, - or _ (no spaces, no accented letters).');
    }

    if (in_array($alias, ws_mcp_reserved_aliases(), true)) {
        return lang('That alias is kept for the Workspace itself. Choose another.');
    }

    return '';
}

/**
 * What is wrong with an alias, its shape and whether it is free: '' when
 * nothing is. A person's user name is not free either, or "@ali" would mean
 * two things.
 *
 * @param string $alias
 * @param int    $server_id the server it is for (0 for a new one)
 * @return string
 */
function ws_mcp_alias_problem($alias, $server_id = 0)
{
    $problem = ws_mcp_alias_shape_problem($alias);

    if ($problem !== '') {
        return $problem;
    }

    if ((int) db_value("SELECT COUNT(*) FROM ws_mcp_servers WHERE alias = '" . e($alias) . "' AND id <> '" . (int) $server_id . "'") > 0) {
        return lang('Another MCP server already has that alias.');
    }

    if (function_exists('ws_agent_handles') && in_array($alias, ws_agent_handles(), true)) {
        return lang('Another agent already has that handle. Choose another.');
    }

    if ((int) db_value("SELECT COUNT(*) FROM user WHERE LOWER(user_username) = '" . e($alias) . "'") > 0) {
        return lang('Somebody\'s user name is the same as that alias. Choose another, so that @ means one thing.');
    }

    return '';
}

/**
 * What is wrong with a header name for a credential: '' when nothing is.
 * The headers the transport sets itself cannot be replaced by one.
 *
 * @param string $name
 * @return string
 */
function ws_mcp_header_name_problem($name)
{
    if (!preg_match('/^[A-Za-z0-9][A-Za-z0-9-]{0,63}$/', (string) $name)) {
        return lang('A header name holds only letters, digits and -.');
    }

    $lower = strtolower($name);

    if (in_array($lower, array('host', 'content-type', 'content-length', 'accept', 'connection', 'transfer-encoding', 'cookie', 'user-agent'), true)
        || (strpos($lower, 'mcp-') === 0)) {
        return lang('That header is set by the connection itself and cannot carry the credential.');
    }

    return '';
}

/**
 * A credential as it is stored: JSON encrypted with the site's key.
 *
 * @param array $credential
 * @return string "<ciphertext>:<iv>", '' for none
 */
function ws_mcp_secret_encode($credential)
{
    if (empty($credential)) {
        return '';
    }

    list($cipher, $iv) = encrypt_string_with_iv((string) json_encode($credential, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));

    return $cipher . ':' . $iv;
}

/**
 * A stored credential, read back.
 *
 * @param string $stored
 * @return array empty when there is none or it cannot be read (the site's
 *               key changed)
 */
function ws_mcp_secret_decode($stored)
{
    $stored = (string) $stored;

    if (($stored === '') || (strpos($stored, ':') === false)) {
        return array();
    }

    list($cipher, $iv) = explode(':', $stored, 2);

    $values = json_decode(decode_ssl_keys($cipher, $iv), true);

    return is_array($values) ? $values : array();
}

/**
 * The headers that carry a server's credential.
 *
 * @param string $kind   ws_mcp_servers.auth_kind
 * @param array  $secret ws_mcp_secret_decode()
 * @return string[]
 */
function ws_mcp_auth_headers($kind, $secret)
{
    switch ($kind) {
        case 'bearer':
            return (($secret['token'] ?? '') !== '') ? array('Authorization: Bearer ' . $secret['token']) : array();

        case 'header':
            return ((($secret['name'] ?? '') !== '') && (($secret['value'] ?? '') !== '')) ? array($secret['name'] . ': ' . $secret['value']) : array();

        case 'basic':
            return (($secret['user'] ?? '') !== '') ? array('Authorization: Basic ' . base64_encode($secret['user'] . ':' . ($secret['password'] ?? ''))) : array();
    }

    return array();
}

/**
 * Every server, by id, the turned-off ones included.
 *
 * @param bool $fresh read them again
 * @return array[]
 */
function ws_mcp_servers($fresh = false)
{
    static $servers = null;

    if (!ws_mcp_ready()) {
        return array();
    }

    if (($servers === null) || $fresh) {
        $servers = array();

        foreach ((array) db_items("SELECT * FROM ws_mcp_servers ORDER BY alias") as $row) {
            $servers[(int) $row['id']] = $row;
        }
    }

    return $servers;
}

/**
 * One server.
 *
 * @param int $id
 * @return array|null
 */
function ws_mcp_server($id)
{
    $servers = ws_mcp_servers();

    return $servers[(int) $id] ?? null;
}

/**
 * A server's tools, as the client keeps them (pg_mcp_client_tool_normalise()).
 *
 * @param array $server
 * @return array[] by name
 */
function ws_mcp_tools($server)
{
    $tools = array();

    foreach ((array) json_decode((string) ($server['tools'] ?? ''), true) as $tool) {
        if (is_array($tool) && isset($tool['name'])) {
            $tools[(string) $tool['name']] = $tool;
        }
    }

    return $tools;
}

/**
 * The administrator's word on each tool, by name: auto (the server says it
 * reads only), auto_declared (the administrator says it reads only), approve
 * (each call waits for the approval of the person who asked).
 *
 * @param array $server
 * @return array name => rule
 */
function ws_mcp_tool_rules($server)
{
    $rules = array();

    foreach ((array) json_decode((string) ($server['tool_rules'] ?? ''), true) as $name => $rule) {
        if (in_array($rule, array('auto', 'auto_declared', 'approve'), true)) {
            $rules[(string) $name] = $rule;
        }
    }

    return $rules;
}

/**
 * Can a server's tools that write be turned on, each call approved by the
 * person who asked? Only where people sign in with their own accounts: the
 * call runs with the account of the one who approves it.
 *
 * @param array $server
 * @return bool
 */
function ws_mcp_can_approve($server)
{
    return ((string) ($server['auth_kind'] ?? '') === 'oauth');
}

/**
 * How a tool may be turned on with one connection for the whole site:
 * 'read' when the server says it reads only, 'declare' when the server says
 * nothing and the administrator may declare it, '' when it may not be turned
 * on at all (the server says it writes, or that it destroys).
 *
 * @param array $tool
 * @return string
 */
function ws_mcp_tool_can_run($tool)
{
    $hints = (isset($tool['hints']) && is_array($tool['hints'])) ? $tool['hints'] : array();

    if (($hints['readOnlyHint'] ?? null) === true) {
        return 'read';
    }

    // The other hints mean something only for a tool that writes: a server
    // that gives one of them, or says readOnlyHint false, says the tool
    // writes. Only a tool with none of them is the administrator's to judge.
    foreach (array('readOnlyHint', 'destructiveHint', 'idempotentHint') as $hint) {
        if (array_key_exists($hint, $hints)) {
            return '';
        }
    }

    return 'declare';
}

/**
 * The tools that are turned on and may still run: a rule for a tool the
 * server no longer lists, or now marks as writing, counts for nothing. A tool
 * whose calls wait for approval carries 'approve' => true; that rule counts
 * only while the server signs in with OAuth.
 *
 * @param array $server
 * @return array[] by name
 */
function ws_mcp_tools_on($server)
{
    $tools = ws_mcp_tools($server);
    $on = array();

    foreach (ws_mcp_tool_rules($server) as $name => $rule) {
        if (!isset($tools[$name])) {
            continue;
        }

        if ($rule === 'approve') {
            if (ws_mcp_can_approve($server)) {
                $on[$name] = $tools[$name] + array('approve' => true);
            }

            continue;
        }

        $can = ws_mcp_tool_can_run($tools[$name]);

        if (($can === 'read') || (($can === 'declare') && ($rule === 'auto_declared'))) {
            $on[$name] = $tools[$name];
        }
    }

    return $on;
}

/**
 * The rule a tool gets from the settings form: what the switch or the list
 * asked for, as far as the tool and the server allow it.
 *
 * @param array  $server
 * @param array  $tool
 * @param string $wanted 1 (the switch), auto_declared or approve (the list)
 * @return string the rule, '' for off
 */
function ws_mcp_tool_rule_for($server, $tool, $wanted)
{
    $wanted = (string) $wanted;

    if (($wanted === '') || ($wanted === '0')) {
        return '';
    }

    $can = ws_mcp_tool_can_run($tool);

    if ($can === 'read') {
        return 'auto';
    }

    if (!ws_mcp_can_approve($server)) {
        return ($can === 'declare') ? 'auto_declared' : '';
    }

    // On a server people sign in to: a tool that writes asks first, and one
    // the server says nothing about is what the administrator chose.
    if ($can === 'declare') {
        return ($wanted === 'approve') ? 'approve' : 'auto_declared';
    }

    return 'approve';
}

/**
 * Is the next read of a server's tools its first one: no tool known yet and
 * no rule? Only then may the read turn tools on (ws_mcp_rules_after_read()).
 * A server whose tools were read before keeps what the administrator made
 * of them, even when every tool is off.
 *
 * @param array $server
 * @return bool
 */
function ws_mcp_first_read($server)
{
    return empty(ws_mcp_tools($server)) && empty(ws_mcp_tool_rules($server));
}

/**
 * The rules a server's tools have once they were read: the rules of the
 * tools it still lists. On the first read every tool the server marks as
 * reading only is turned on, so the alias can be asked at once; a tool it
 * says nothing about, or one that writes, stays off for the administrator.
 *
 * @param array   $rules ws_mcp_tool_rules() before the read
 * @param array[] $tools the tools as the client read them
 * @param bool    $first ws_mcp_first_read() before the read
 * @return array name => rule
 */
function ws_mcp_rules_after_read($rules, $tools, $first)
{
    $listed = array();

    foreach ((array) $tools as $tool) {
        if (is_array($tool) && isset($tool['name'])) {
            $listed[(string) $tool['name']] = $tool;
        }
    }

    $out = array();

    foreach ((array) $rules as $name => $rule) {
        if (isset($listed[(string) $name])) {
            $out[(string) $name] = $rule;
        }
    }

    if ($first) {
        foreach ($listed as $name => $tool) {
            if (ws_mcp_tool_can_run($tool) === 'read') {
                $out[$name] = 'auto';
            }
        }
    }

    return $out;
}

/**
 * The rules from the tools form with every tool the server says nothing
 * about turned on as one that reads only (the warned "Declare the "Not said"
 * ones read-only" button). One already on keeps its rule, so a tool set to
 * ask first still asks; a tool that writes is left as it was.
 *
 * @param array   $server
 * @param array[] $tools ws_mcp_tools()
 * @param array   $rules name => rule, from the form
 * @return array name => rule
 */
function ws_mcp_rules_declare_all($server, $tools, $rules)
{
    foreach ((array) $tools as $name => $tool) {
        $name = (string) $name;

        if (!isset($rules[$name]) && (ws_mcp_tool_can_run($tool) === 'declare')) {
            $rule = ws_mcp_tool_rule_for($server, $tool, 'auto_declared');

            if ($rule !== '') {
                $rules[$name] = $rule;
            }
        }
    }

    return $rules;
}

/**
 * The connection to a server, as the client takes it. On a server that signs
 * in with OAuth it carries the account it was opened with (account_id, and
 * person when that is somebody's own), so a 401 renews that account's token.
 *
 * @param array $server
 * @param int   $timeout     seconds one request may take
 * @param int   $user_id     whose own account comes first (0 for the site's)
 * @param bool  $person_only only that person's own account will do
 * @return array
 */
function ws_mcp_connection($server, $timeout = WS_MCP_SCREEN_TIMEOUT, $user_id = 0, $person_only = false)
{
    $oauth = ((string) $server['auth_kind'] === 'oauth');
    $account = $oauth ? ws_mcp_oauth_account($server, $user_id, $person_only) : null;
    $person = $account && ((int) $account['user_id'] > 0);

    // A person's own account starts a conversation of its own: the session
    // the server's row keeps was opened with the site's token.
    $conn = pg_mcp_client_connection(
        (string) $server['url'],
        $oauth
            ? ws_mcp_account_headers($account)
            : ws_mcp_auth_headers((string) $server['auth_kind'], ws_mcp_secret_decode($server['secret'] ?? '')),
        $person ? '' : (string) $server['protocol'],
        $person ? '' : (string) $server['session_id'],
        $timeout
    );

    $conn['account_id'] = $account ? (int) $account['id'] : 0;
    $conn['person'] = $person;

    return $conn;
}

/* ---------------------------------------------------------------------------
   Signing in with OAuth
   --------------------------------------------------------------------------- */

/**
 * The connected-accounts key of a server's sign-in (includes/fn/connect.php).
 *
 * @param array $server
 * @return string mcp_<server id>
 */
function ws_mcp_connect_key($server)
{
    return 'mcp_' . (int) $server['id'];
}

/**
 * The provider of a server that signs in with OAuth, for
 * includes/fn/connect.php: built from the server's row and from what its
 * discovery found, kept with its application (connect_apps.options).
 *
 * @param string $key mcp_<server id>
 * @return array|null
 */
function ws_mcp_connect_provider($key)
{
    if (!preg_match('/^mcp_([1-9][0-9]{0,9})$/', (string) $key, $match)) {
        return null;
    }

    $server = ws_mcp_server((int) $match[1]);

    if (!$server || ($server['auth_kind'] !== 'oauth')) {
        return null;
    }

    $app = pg_connect_app($key);

    return ws_mcp_connect_definition($server, is_array($app) ? $app['options'] : array());
}

/**
 * A provider definition from a server and what its discovery found.
 *
 * The service names no account, may hand out no refresh token and may give
 * tokens that do not end; every authorization and token request names the
 * server as the resource the token is for (RFC 8707), so a token for this
 * server is not good for another.
 *
 * @param array $server
 * @param array $options connect_apps.options: authorize_url, token_url,
 *                       revoke_url, issuer, iss_param, resource, scopes,
 *                       client_auth
 * @return array|null null when discovery has not found the endpoints
 */
function ws_mcp_connect_definition($server, $options)
{
    if (empty($options['authorize_url']) || empty($options['token_url'])) {
        return null;
    }

    $resource = (string) ($options['resource'] ?? '');
    $params = ($resource !== '') ? array('resource' => $resource) : array();
    $issuer = (string) ($options['issuer'] ?? '');

    return array(
        'label'              => '@' . $server['alias'],
        'account_label'      => '@' . $server['alias'],
        'authorize_url'      => (string) $options['authorize_url'],
        'token_url'          => (string) $options['token_url'],
        'revoke_url'         => (string) ($options['revoke_url'] ?? ''),
        'issuers'            => ($issuer !== '') ? array($issuer) : array(),
        'iss_required'       => !empty($options['iss_param']),
        'identity'           => false,
        'identity_scopes'    => pg_connect_scope_list(isset($options['scopes']) && is_array($options['scopes']) ? $options['scopes'] : array()),
        'refresh_optional'   => true,
        'default_ttl'        => WS_MCP_TOKEN_TTL,
        'nonce'              => false,
        'authorize_params'   => $params,
        'token_params'       => $params,
        'client_auth'        => (($options['client_auth'] ?? '') === 'basic') ? 'basic' : 'post',
        'revoke_client_auth' => true,
    );
}

/**
 * How the site becomes a client of a server's authorization server: the
 * administrator's own application when a client ID was entered, else the
 * site's client ID metadata document when the server reads those (and the
 * site is on https, so the server can fetch it), else a dynamic registration.
 *
 * @param array  $found     pg_mcp_client_discover_auth()
 * @param string $client_id entered by the administrator, '' for none
 * @param bool   $https     the site's own address is https
 * @return string manual | cimd | dcr | '' when there is no way
 */
function ws_mcp_oauth_registration($found, $client_id, $https)
{
    if (trim((string) $client_id) !== '') {
        return 'manual';
    }

    if (!empty($found['cimd']) && $https) {
        return 'cimd';
    }

    return ((string) ($found['registration_url'] ?? '') !== '') ? 'dcr' : '';
}

/**
 * Finds out how to sign in to a server and makes the site a client there
 * (ws_mcp_oauth_registration()). What was found is kept with the application
 * (connect_apps, provider mcp_<id>). A different client than before ends the
 * connections made with the old one.
 *
 * @param array       $server
 * @param string      $client_id     entered by the administrator, '' for none
 * @param string|null $client_secret entered, null keeps the stored one
 * @param int         $user_id
 * @return array ok, error
 */
function ws_mcp_oauth_setup($server, $client_id, $client_secret, $user_id)
{
    $fail = function ($error) {
        return array('ok' => false, 'error' => $error);
    };

    if (!pg_connect_schema_ready()) {
        return $fail(lang('The database has not been upgraded yet.'));
    }

    if (!pg_connect_can_seal()) {
        return $fail(lang('This site has no encryption key, so it cannot keep the permissions of a connected account.'));
    }

    $found = pg_mcp_client_discover_auth((string) $server['url'], null, WS_MCP_SCREEN_TIMEOUT);

    if (!$found['ok']) {
        return $fail($found['error']);
    }

    $key = ws_mcp_connect_key($server);
    $app = pg_connect_app($key);
    $client_id = trim((string) $client_id);
    $mode = ws_mcp_oauth_registration($found, $client_id, (URL_SCHEME === 'https://'));
    $secret = '';
    $auth = in_array('client_secret_post', $found['auth_methods'], true) ? 'post' : 'basic';

    switch ($mode) {
        case 'manual':
            $kept = is_array($app) && ($app['client_id'] === $client_id) && (($app['options']['registered'] ?? '') === 'manual');
            $secret = (($client_secret !== null) && ((string) $client_secret !== '')) ? (string) $client_secret : ($kept ? $app['client_secret'] : '');
            break;

        case 'cimd':
            $client_id = pg_connect_client_metadata_url();
            break;

        case 'dcr':
            // A registration this server already made is kept: registering
            // again on every save would leave clients behind there.
            if (is_array($app) && (($app['options']['registered'] ?? '') === 'dcr') && (($app['options']['token_url'] ?? '') === $found['token_url'])) {
                $client_id = $app['client_id'];
                $secret = $app['client_secret'];
                $auth = (($app['options']['client_auth'] ?? '') === 'basic') ? 'basic' : 'post';
                break;
            }

            $registered = pg_mcp_client_register(
                $found['registration_url'],
                pg_mcp_client_client_metadata(pg_connect_redirect_uri(), URL_SCHEME . HOSTNAME_SETTING . PATH),
                $found['scopes']
            );

            if (!$registered['ok']) {
                return $fail($registered['error']);
            }

            $client_id = $registered['client_id'];
            $secret = $registered['client_secret'];
            $auth = ($registered['auth_method'] === 'client_secret_post') ? 'post' : 'basic';
            break;

        default:
            return $fail(lang(array(
                'string' => 'The service does not register the site on its own. Register an application in its developer settings with the redirect address {var:1}, then enter its client ID here.',
                'vars'   => pg_connect_redirect_uri())));
    }

    if (strlen($client_id) > 255) {
        return $fail(lang('The client ID is too long.'));
    }

    // A new client cannot renew what the old one was given.
    if (is_array($app) && ($app['client_id'] !== $client_id)) {
        ws_mcp_oauth_forget($server);
    }

    $saved = pg_connect_app_save($key, $client_id, ($secret !== '') ? $secret : null, array(
        'public'        => ($secret === ''),
        'registered'    => $mode,
        'authorize_url' => $found['authorize_url'],
        'token_url'     => $found['token_url'],
        'revoke_url'    => $found['revoke_url'],
        'issuer'        => $found['issuer'],
        'iss_param'     => $found['iss_param'],
        'resource'      => $found['resource'],
        'scopes'        => $found['scopes'],
        'client_auth'   => $auth,
    ), true, (int) $user_id);

    return $saved ? array('ok' => true, 'error' => '') : $fail(lang('This site has no encryption key, so it cannot keep the permissions of a connected account.'));
}

/**
 * Ends a server's sign-in: its connections (the service is told where it can
 * be) and its application. Called while the row still says oauth, so the
 * provider can still be built for the revocation.
 *
 * @param array $server
 */
function ws_mcp_oauth_forget($server)
{
    if (!pg_connect_schema_ready()) {
        return;
    }

    $key = ws_mcp_connect_key($server);

    foreach (pg_connect_accounts(array('provider' => $key)) as $account) {
        pg_connect_disconnect($account['id']);
    }

    db("DELETE FROM connect_apps WHERE provider = '" . e($key) . "'");
}

/**
 * The connected accounts of a server, the newest first.
 *
 * @param array    $server
 * @param int|null $user_id 0 for the site's, null for everyone's
 * @return array[] pg_connect_accounts()
 */
function ws_mcp_accounts($server, $user_id = null)
{
    if ((($server['auth_kind'] ?? '') !== 'oauth') || !pg_connect_schema_ready()) {
        return array();
    }

    $key = ws_mcp_connect_key($server);
    $ahead = ws_mcp_accounts_ahead(false);

    if ($ahead === null) {
        return pg_connect_accounts(array('provider' => $key) + (($user_id === null) ? array() : array('user_id' => (int) $user_id)));
    }

    return array_values(array_filter($ahead[$key] ?? array(), function ($account) use ($user_id) {
        return ($user_id === null) || ((int) $account['user_id'] === (int) $user_id);
    }));
}

/**
 * Reads every server's accounts at once for a screen that lists the servers,
 * so it asks no question a server. What the request changes afterwards is
 * not seen: only a draw calls it.
 *
 * @param bool $read false only gives what was read
 * @return array[]|null provider key => accounts, null when nothing was read
 */
function ws_mcp_accounts_ahead($read = true)
{
    static $accounts = null;

    if ($read) {
        $accounts = array();

        foreach (pg_connect_accounts() as $account) {
            $accounts[(string) $account['provider']][] = $account;
        }
    }

    return $accounts;
}

/**
 * An OAuth server's application, for the settings form. The first server
 * asked for reads those of all the servers.
 *
 * @param array $server
 * @return array|null pg_connect_app()
 */
function ws_mcp_app_ahead($server)
{
    static $rows = null;

    if ($rows === null) {
        $rows = pg_connect_schema_ready()
            ? array_column((array) db_items("SELECT provider, client_id, secret, options, enabled FROM connect_apps WHERE provider LIKE 'mcp\\_%'"), null, 'provider')
            : array();
    }

    $key = ws_mcp_connect_key($server);

    return pg_connect_app($key, $rows[$key] ?? array());
}

/**
 * The site's connection to a server that signs in with OAuth.
 *
 * @param array $server
 * @return array|null pg_connect_account_public(), null when there is none
 */
function ws_mcp_site_account($server)
{
    $accounts = ws_mcp_accounts($server, 0);

    return $accounts ? $accounts[0] : null;
}

/**
 * A person's own connection to a server that signs in with OAuth.
 *
 * @param array $server
 * @param int   $user_id
 * @return array|null pg_connect_account_public(), null when there is none
 */
function ws_mcp_person_account($server, $user_id)
{
    if ((int) $user_id <= 0) {
        return null;
    }

    $accounts = ws_mcp_accounts($server, (int) $user_id);

    return $accounts ? $accounts[0] : null;
}

/**
 * The account a request to a server that signs in with OAuth goes with: the
 * person's own when it works, else the site's (never the site's for a call
 * only the person's own account may make).
 *
 * @param array $server
 * @param int   $user_id     0 for the site's account only
 * @param bool  $person_only
 * @return array|null an active account, null when there is none
 */
function ws_mcp_oauth_account($server, $user_id = 0, $person_only = false)
{
    $mine = ws_mcp_person_account($server, $user_id);

    if ($mine && ($mine['status'] === 'active')) {
        return $mine;
    }

    if ($person_only) {
        return null;
    }

    $site = ws_mcp_site_account($server);

    return ($site && ($site['status'] === 'active')) ? $site : null;
}

/**
 * The Authorization header of a connected account: its access token.
 *
 * @param array|null $account
 * @param bool       $force renew the token even when it looks valid
 * @return string[] empty when no token could be had
 */
function ws_mcp_account_headers($account, $force = false)
{
    if (!$account || ($account['status'] !== 'active')) {
        return array();
    }

    $token = pg_connect_access_token($account['id'], array(), $force);

    return $token['ok'] ? array('Authorization: Bearer ' . $token['token']) : array();
}

/**
 * The Authorization header of a server that signs in with OAuth
 * (ws_mcp_oauth_account()).
 *
 * @param array $server
 * @param bool  $force       renew the token even when it looks valid
 * @param int   $user_id     whose own account comes first (0 for the site's)
 * @param bool  $person_only
 * @return string[] empty when nobody is connected or no token could be had
 */
function ws_mcp_oauth_headers($server, $force = false, $user_id = 0, $person_only = false)
{
    return ws_mcp_account_headers(ws_mcp_oauth_account($server, $user_id, $person_only), $force);
}

/**
 * After a 401 from a server that signs in with OAuth: the token of the
 * account the connection was opened with is renewed once and the connection
 * carries the new one. A service that gave no refresh token marks the
 * connection to be connected again (pg_connect_refresh()).
 *
 * @param array $conn   the connection, changed in place
 * @param array $server
 * @param int   $status the HTTP status the request ended with
 * @return bool whether to send the request again
 */
function ws_mcp_reauthorize(&$conn, $server, $status)
{
    if (((int) $status !== 401) || ((string) $server['auth_kind'] !== 'oauth') || empty($conn['account_id'])) {
        return false;
    }

    $token = pg_connect_access_token((int) $conn['account_id'], array(), true);

    if (!$token['ok']) {
        return false;
    }

    $conn['headers'] = array('Authorization: Bearer ' . $token['token']);

    return true;
}

/**
 * What a failed request says: for a server that signs in with OAuth and
 * refused the token, that the account has to be connected again - the site's
 * by an administrator, a person's own by that person.
 *
 * @param array  $server
 * @param int    $status
 * @param string $error
 * @param bool   $person the request went with a person's own account
 * @return string
 */
function ws_mcp_error_text($server, $status, $error, $person = false)
{
    if (((string) ($server['auth_kind'] ?? '') === 'oauth') && ((int) $status === 401)) {
        return $person
            ? lang(array('string' => 'Your own connection to @{var:1} ended. Connect your account again.', 'vars' => $server['alias']))
            : lang(array('string' => '@{var:1} is not connected, or its connection ended. An administrator connects it again under Site Settings › Assistants and agents › MCP servers.', 'vars' => $server['alias']));
    }

    return (string) $error;
}

/**
 * The address that offers a person to connect their own account to a server,
 * from a channel: the channel opens and asks first (assets/js/workspace.js).
 *
 * @param array $server
 * @param int   $channel_id
 * @return string
 */
function ws_mcp_connect_link($server, $channel_id)
{
    return URL_SCHEME . HOSTNAME_SETTING . PATH . SOFTWARE_DIRECTORY . '/workspace.php?channel=' . (int) $channel_id . '&mcp_connect=' . (int) $server['id'];
}

/**
 * Sends a person to the service to connect their own account. The sign-in
 * must be set up already: setting it up registers the site with the service,
 * which is an administrator's to do.
 *
 * @param array  $viewer
 * @param array  $server
 * @param string $return the screen to come back to (pg_connect_return_path())
 * @return array ok, url, error
 */
function ws_mcp_person_connect_start($viewer, $server, $return)
{
    $fail = function ($error) {
        return array('ok' => false, 'url' => '', 'error' => $error);
    };

    if (($server['auth_kind'] !== 'oauth') || ($server['status'] !== 'active')) {
        return $fail(lang('This kind of connection is not available.'));
    }

    if (!pg_connect_schema_ready()) {
        return $fail(lang('The database has not been upgraded yet.'));
    }

    $key = ws_mcp_connect_key($server);

    if (!pg_connect_app_ready(pg_connect_app($key)) || !ws_mcp_connect_provider($key)) {
        return $fail(lang(array('string' => 'The sign-in to @{var:1} is not set up yet. An administrator saves the server again under Site Settings › Assistants and agents › MCP servers.', 'vars' => $server['alias'])));
    }

    $mine = ws_mcp_person_account($server, (int) $viewer['id']);

    return pg_connect_start($key, 'mcp', 'person', $viewer, $return, $mine ? (int) $mine['id'] : 0);
}

/**
 * Keeps what a connection learnt (the version, the session) and the last
 * error, when they changed.
 *
 * @param array  $server
 * @param array  $conn
 * @param string $error '' after a request that went through
 */
function ws_mcp_remember($server, $conn, $error)
{
    // What a person's own account met is not the server's state: the row
    // keeps the site's conversation, and the card its errors.
    if (!empty($conn['person'])) {
        return;
    }

    $error = mb_substr((string) $error, 0, 250);

    if (($conn['protocol'] === (string) $server['protocol']) && ($conn['session'] === (string) $server['session_id']) && ($error === (string) $server['last_error'])) {
        return;
    }

    db("UPDATE ws_mcp_servers SET
            protocol = '" . e(mb_substr($conn['protocol'], 0, 20)) . "',
            session_id = '" . e($conn['session']) . "',
            last_error = '" . e($error) . "'
        WHERE id = '" . (int) $server['id'] . "'");

    ws_mcp_servers(true);
}

/**
 * The conversation a server's row keeps after its tools were read. A read
 * with a person's own account opened a conversation of its own, which is not
 * the site's: the row keeps the site's as it was, never that person's version
 * without its session (the site's next call would skip the handshake and go
 * out with no session). Pure.
 *
 * @param array $server the row before the read
 * @param array $conn   the connection the read went with (protocol,
 *                      session, person)
 * @return array protocol, session_id
 */
function ws_mcp_read_conversation($server, $conn)
{
    if (!empty($conn['person'])) {
        return array('protocol' => (string) ($server['protocol'] ?? ''), 'session_id' => (string) ($server['session_id'] ?? ''));
    }

    return array('protocol' => mb_substr((string) $conn['protocol'], 0, 20), 'session_id' => (string) $conn['session']);
}

/**
 * Asks a server for its tools again and keeps the list, with the name it
 * gives itself and its instructions. Rules for tools it no longer lists are
 * dropped. On the first read the tools the server marks as reading only are
 * turned on (ws_mcp_rules_after_read()). On a server that signs in with OAuth
 * the asker's own account is used when they have one, else the site's.
 *
 * @param array $server
 * @param int   $user_id who asks (0: the site's account only)
 * @return array ok, error, count, turned_on (tools the first read turned on)
 */
function ws_mcp_refresh_tools($server, $user_id = 0)
{
    $problem = ws_mcp_refresh_check($server, $user_id);

    if ($problem !== '') {
        return array('ok' => false, 'error' => $problem, 'count' => 0, 'turned_on' => 0);
    }

    $conn = ws_mcp_connection($server, WS_MCP_SCREEN_TIMEOUT, $user_id);

    if (((string) $server['auth_kind'] === 'oauth') && empty($conn['headers'])) {
        return array('ok' => false, 'error' => lang(array('string' => 'Connect @{var:1} first: the site signs in to the service before its tools can be read.', 'vars' => $server['alias'])), 'count' => 0, 'turned_on' => 0);
    }

    $conn['protocol'] = '';
    $conn['session'] = '';

    $open = pg_mcp_client_negotiate($conn);

    if (!$open['ok'] && ws_mcp_reauthorize($conn, $server, $open['status'])) {
        $open = pg_mcp_client_negotiate($conn);
    }

    if (!$open['ok']) {
        $error = ws_mcp_error_text($server, $open['status'], $open['error'], $conn['person']);
        ws_mcp_remember($server, $conn, $error);

        return array('ok' => false, 'error' => $error, 'count' => 0, 'turned_on' => 0);
    }

    $list = pg_mcp_client_list_tools($conn);

    if (!$list['ok'] && ws_mcp_reauthorize($conn, $server, $list['status'])) {
        $list = pg_mcp_client_list_tools($conn);
    }

    if (!$list['ok']) {
        $error = ws_mcp_error_text($server, $list['status'], $list['error'], $conn['person']);
        ws_mcp_remember($server, $conn, $error);

        return array('ok' => false, 'error' => $error, 'count' => 0, 'turned_on' => 0);
    }

    $tools = array();

    foreach ($list['tools'] as $tool) {
        $tools[] = $tool;
    }

    $first = ws_mcp_first_read($server);
    $rules = ws_mcp_rules_after_read(ws_mcp_tool_rules($server), $tools, $first);
    $turned_on = $first ? count($rules) : 0;

    $info = trim(mb_substr(trim((string) ($open['server']['title'] ?? ($open['server']['name'] ?? ''))) . ' ' . trim((string) ($open['server']['version'] ?? '')), 0, 200));

    $kept = ws_mcp_read_conversation($server, $conn);

    db("UPDATE ws_mcp_servers SET
            protocol = '" . e($kept['protocol']) . "',
            session_id = '" . e($kept['session_id']) . "',
            server_info = '" . e($info) . "',
            instructions = '" . e(mb_substr((string) $open['instructions'], 0, 4000)) . "',
            tools = '" . e((string) json_encode($tools, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)) . "',
            tools_at = '" . time() . "',
            tools_ttl = '" . (int) $list['ttl'] . "',
            tool_rules = '" . e((string) json_encode((object) $rules)) . "',
            last_error = ''
        WHERE id = '" . (int) $server['id'] . "'");

    ws_mcp_servers(true);

    if ($turned_on > 0) {
        log_activity(lang(array('string' => 'the tools of the MCP server @{var:1} that read only were turned on', 'vars' => $server['alias'])), (string) ($_SESSION['sessionusername'] ?? ''));
    }

    return array('ok' => true, 'error' => '', 'count' => count($tools), 'turned_on' => $turned_on);
}

/**
 * The host of a server's address, for a line on a screen.
 *
 * @param string $url
 * @return string
 */
function ws_mcp_host($url)
{
    $host = (string) parse_url((string) $url, PHP_URL_HOST);

    return ($host !== '') ? $host : (string) $url;
}

/* ---------------------------------------------------------------------------
   Checks and writes the settings screen and the API share
   --------------------------------------------------------------------------- */

/**
 * The pill a server's state wears in the MCP servers list: a server not
 * connected yet is gray (nothing failed), one waiting on the person amber,
 * one that failed rose, a ready one teal.
 *
 * @param string $state ws_mcp_server_state()'s state
 * @return array tone class, label
 */
function ws_mcp_settings_state_badge($state)
{
    $badges = array(
        'off'           => array('pg-tone-gray', lang('Off')),
        'connect_again' => array('pg-tone-rose', lang('Connect again')),
        'not_connected' => array('pg-tone-gray', lang('Not connected')),
        'unreachable'   => array('pg-tone-rose', lang('Cannot be reached')),
        'no_tool_on'    => array('pg-tone-amber', lang('No tool on')),
        'ready'         => array('pg-tone-teal', lang('Ready')),
    );

    return $badges[$state] ?? $badges['not_connected'];
}

/**
 * Where a server stands, for the badge on the card and the API: the state,
 * why it is not ready, and the checklist of what it needs.
 *
 * @param array $server
 * @return array state (off, connect_again, not_connected, unreachable,
 *               no_tool_on, ready), reason ('' when ready), checklist (key,
 *               done, text)
 */
function ws_mcp_server_state($server)
{
    $oauth = ((string) $server['auth_kind'] === 'oauth');
    $account = $oauth ? ws_mcp_site_account($server) : null;
    $connected = $account && ($account['status'] === 'active');
    $active = ((string) $server['status'] === 'active');
    $error = (string) $server['last_error'];
    $tools = ws_mcp_tools($server);
    $on = ws_mcp_tools_on($server);

    $checklist = array(array('key' => 'turned_on', 'done' => $active, 'text' => lang('The server is turned on.')));

    if ($oauth) {
        $checklist[] = array('key' => 'connected', 'done' => $connected, 'text' => lang('The site is connected to the service.'));
    }

    $checklist[] = array('key' => 'tools_read', 'done' => ((int) $server['tools_at'] > 0) && ($error === ''), 'text' => lang('Its tools were read.'));
    $checklist[] = array('key' => 'tool_on', 'done' => !empty($on), 'text' => lang('At least one tool is on.'));

    if (!$active) {
        $state = 'off';
        $reason = lang(array('string' => '@{var:1} is turned off. Nothing is sent to it until it is turned on again.', 'vars' => $server['alias']));
    } elseif ($oauth && $account && !$connected) {
        $state = 'connect_again';
        $reason = lang('The site\'s connection to the service ended: connect it again under Site Settings › Assistants and agents › MCP servers.');
    } elseif ($oauth && !$account) {
        $state = 'not_connected';
        $reason = lang('The site is not connected to the service yet: connect it under Site Settings › Assistants and agents › MCP servers.');
    } elseif ($error !== '') {
        $state = 'unreachable';
        $reason = $error;
    } elseif (empty($on)) {
        $state = 'no_tool_on';
        $reason = empty($tools) ? lang('Its tools have not been read yet: ask the server for them again.') : lang('No tool is on yet: turn on the ones that may be used.');
    } else {
        $state = 'ready';
        $reason = '';
    }

    return array('state' => $state, 'reason' => $reason, 'checklist' => $checklist);
}

/**
 * May a server's stored credential stand for a field left empty? Only while
 * the kind of sign-in and the server's host and port stay the same: a token
 * made for one service is never sent to another address's server. Pure.
 *
 * @param array|null $server the server changed, null for a new one
 * @param string     $kind   the kind of sign-in posted
 * @param string     $url    the address posted
 * @return bool
 */
function ws_mcp_credential_kept($server, $kind, $url)
{
    if (!$server || ((string) $server['auth_kind'] !== (string) $kind)) {
        return false;
    }

    $origin = function ($address) {
        $parts = parse_url(trim((string) $address));

        return is_array($parts) ? strtolower((string) ($parts['host'] ?? '')) . ':' . (int) ($parts['port'] ?? 443) : '';
    };

    $before = $origin($server['url'] ?? '');

    return ($before !== ':443') && ($before === $origin($url));
}

/**
 * The checks a server meets before it is added or changed, and what is
 * written once it passes them. A credential left empty keeps the stored one
 * while the sign-in kind stays the same.
 *
 * @param array|null $server the server changed, null for a new one
 * @param array      $post   mcp_alias, mcp_name, mcp_url, mcp_auth and the
 *                           credential's fields (mcp_token, mcp_header_name,
 *                           mcp_header_value, mcp_user, mcp_password,
 *                           mcp_client_id, mcp_client_secret)
 * @return array problem ('' when it passes), full (the site has as many
 *               servers as it may), alias, name, url, kind, secret,
 *               client_id, client_secret
 */
function ws_mcp_save_check($server, $post)
{
    $text = function ($field) use ($post) {
        return is_scalar($post[$field] ?? '') ? (string) ($post[$field] ?? '') : '';
    };

    $alias = ws_mcp_alias_clean($text('mcp_alias'));
    $kind = array_key_exists('mcp_auth', $post) ? $text('mcp_auth') : 'none';
    $out = array(
        'problem'       => '',
        'full'          => false,
        'alias'         => $alias,
        'name'          => trim(mb_substr(preg_replace('/\s+/u', ' ', $text('mcp_name')), 0, 100)),
        'url'           => trim($text('mcp_url')),
        'kind'          => $kind,
        'secret'        => array(),
        'client_id'     => '',
        'client_secret' => '',
    );

    if (!$server && (count(ws_mcp_servers()) >= WS_MCP_MAX_SERVERS)) {
        $out['problem'] = lang(array('string' => 'A site can have at most {var:1} MCP servers.', 'vars' => WS_MCP_MAX_SERVERS));
        $out['full'] = true;
        return $out;
    }

    $problem = ws_mcp_alias_problem($alias, $server ? (int) $server['id'] : 0);

    if ($problem === '' && !pg_mcp_client_url_is_valid($out['url'])) {
        $problem = lang('The address must be an https address, without a user name, a password or a # part.');
    }

    if ($problem === '' && !isset(ws_mcp_auth_kinds()[$kind])) {
        $problem = lang('Choose how the site signs in to the server.');
    }

    // The credential: what was typed, or what is kept when the field was
    // left empty and neither the kind nor the host changed.
    $kept = ws_mcp_credential_kept($server, $kind, $out['url']) ? ws_mcp_secret_decode($server['secret'] ?? '') : array();
    $secret = array();

    if ($problem === '') {
        switch ($kind) {
            case 'bearer':
                $token = trim($text('mcp_token'));
                $secret = array('token' => ($token !== '') ? $token : (string) ($kept['token'] ?? ''));

                if ($secret['token'] === '') {
                    $problem = lang('Enter the access token.');
                }
                break;

            case 'header':
                $header = trim($text('mcp_header_name'));
                $value = trim($text('mcp_header_value'));
                $secret = array('name' => $header, 'value' => ($value !== '') ? $value : (string) ($kept['value'] ?? ''));
                $problem = ws_mcp_header_name_problem($header);

                if (($problem === '') && ($secret['value'] === '')) {
                    $problem = lang('Enter the value of the header.');
                }
                break;

            case 'basic':
                $user = trim($text('mcp_user'));
                $password = $text('mcp_password');
                $secret = array('user' => $user, 'password' => ($password !== '') ? $password : (string) ($kept['password'] ?? ''));

                if (($user === '') || (strpos($user, ':') !== false)) {
                    $problem = lang('Enter the user name (without a colon).');
                }
                break;

            // Nothing is kept on the row: the application goes to connect_apps
            // once the server is saved (ws_mcp_oauth_setup()).
            case 'oauth':
                $out['client_id'] = trim($text('mcp_client_id'));
                $out['client_secret'] = trim($text('mcp_client_secret'));

                if (preg_match('/[\r\n]/', $out['client_id'] . $out['client_secret'])) {
                    $problem = lang('A credential cannot hold a line break.');
                } elseif ((strlen($out['client_id']) > 255) || (strlen($out['client_secret']) > 1000)) {
                    $problem = lang('The client ID is too long.');
                } elseif (!function_exists('pg_connect_schema_ready') || !pg_connect_schema_ready()) {
                    $problem = lang('The database has not been upgraded yet.');
                }
                break;
        }
    }

    if (preg_match('/[\r\n]/', implode('', array_map('strval', $secret)))) {
        $problem = lang('A credential cannot hold a line break.');
    }

    $out['problem'] = $problem;
    $out['secret'] = $secret;

    return $out;
}

/**
 * Writes a server that passed ws_mcp_save_check(): the credential sealed
 * with the site's key, a sign-in made for another address ended, the
 * activity line in the signed-in person's name.
 *
 * @param array      $viewer
 * @param array|null $server
 * @param array      $check  ws_mcp_save_check()
 * @return array id, changed (new, or its address or credential changed: its
 *               tools are to be read again)
 */
function ws_mcp_save($viewer, $server, $check)
{
    $alias = $check['alias'];
    $url = $check['url'];
    $kind = $check['kind'];
    $username = (string) ($_SESSION['sessionusername'] ?? '');
    $now = time();
    $stored = ws_mcp_secret_encode($check['secret']);
    $changed = !$server || ($server['url'] !== $url) || ($server['auth_kind'] !== $kind) || ($stored !== '' && ws_mcp_secret_decode($server['secret'] ?? '') !== $check['secret']);

    // A sign-in made for another address, or no longer wanted, ends first,
    // while the row still says how to tell the service.
    if ($server && ($server['auth_kind'] === 'oauth') && (($kind !== 'oauth') || ($server['url'] !== $url))) {
        ws_mcp_oauth_forget($server);
    }

    if (!$server) {
        db("INSERT INTO ws_mcp_servers (alias, name, url, auth_kind, secret, status, tool_rules, created_by, created_at, updated_at)
            VALUES ('" . e($alias) . "', '" . e($check['name']) . "', '" . e($url) . "', '" . e($kind) . "', '" . e($stored) . "', 'active', '{}',
                '" . (int) $viewer['id'] . "', '" . $now . "', '" . $now . "')");

        $id = (int) mysqli_insert_id(db::$con);
        log_activity(lang(array('string' => 'the MCP server @{var:1} was added', 'vars' => $alias)), $username);
    } else {
        $id = (int) $server['id'];

        // A new address or credential is a new conversation: what the old one
        // agreed on is forgotten.
        db("UPDATE ws_mcp_servers SET
                alias = '" . e($alias) . "',
                name = '" . e($check['name']) . "',
                url = '" . e($url) . "',
                auth_kind = '" . e($kind) . "',
                secret = '" . e($stored) . "',
                " . ($changed ? "protocol = '', session_id = ''," : '') . "
                updated_at = '" . $now . "'
            WHERE id = '" . $id . "'");

        log_activity(lang(array('string' => 'the MCP server @{var:1} was changed', 'vars' => $alias)), $username);
    }

    ws_mcp_servers(true);

    return array('id' => $id, 'changed' => $changed);
}

/**
 * The rules a server's tools get from what is asked for each: the tools
 * form (every tool, a missing one off) or the API (the named ones; the
 * others keep their rule). A tool the server does not list is unknown; one
 * asked on that the server cannot have on is refused.
 *
 * @param array $server
 * @param array $wanted      name => 1, auto_declared, approve, or '' / 0 for off
 * @param bool  $declare_all also every tool the server says nothing about,
 *                           declared to read only (the warned button)
 * @param array $rules       the rules the asked ones go on top of
 * @return array rules, unknown (names), refused (names)
 */
function ws_mcp_tools_check($server, $wanted, $declare_all, $rules = array())
{
    $tools = ws_mcp_tools($server);
    $out = array('rules' => (array) $rules, 'unknown' => array(), 'refused' => array());

    foreach ((array) $wanted as $name => $on) {
        $name = (string) $name;

        if (!isset($tools[$name]) || !is_scalar($on)) {
            $out['unknown'][] = $name;
            continue;
        }

        $rule = ws_mcp_tool_rule_for($server, $tools[$name], (string) $on);

        // Approval asked where nobody can approve a call: the tool the
        // server says nothing about would be declared to read only and run
        // unasked, the opposite of what was asked.
        if (((string) $on === 'approve') && ($rule === 'auto_declared')) {
            $rule = '';
        }

        if ($rule !== '') {
            $out['rules'][$name] = $rule;
            continue;
        }

        unset($out['rules'][$name]);

        if (((string) $on !== '') && ((string) $on !== '0')) {
            $out['refused'][] = $name;
        }
    }

    if ($declare_all) {
        $out['rules'] = ws_mcp_rules_declare_all($server, $tools, $out['rules']);
    }

    return $out;
}

/**
 * Keeps a server's tool rules (ws_mcp_tools_check()), with the activity
 * line in the signed-in person's name.
 *
 * @param array $server
 * @param array $rules  name => rule
 */
function ws_mcp_tools_save($server, $rules)
{
    db("UPDATE ws_mcp_servers SET tool_rules = '" . e((string) json_encode((object) $rules)) . "', updated_at = '" . time() . "' WHERE id = '" . (int) $server['id'] . "'");
    ws_mcp_servers(true);

    log_activity(lang(array('string' => 'the tools of the MCP server @{var:1} were changed', 'vars' => $server['alias'])), (string) ($_SESSION['sessionusername'] ?? ''));
}

/**
 * Can a server be asked for its tools: the site can send, and a server
 * people sign in to has an account to ask with (the site's or the
 * asker's)? Sends nothing.
 *
 * @param array $server
 * @param int   $user_id who asks (0: the site's account only)
 * @return string the problem, '' when it can
 */
function ws_mcp_refresh_check($server, $user_id = 0)
{
    if (!function_exists('curl_init')) {
        return lang('This server cannot make outgoing HTTPS requests (cURL is missing).');
    }

    if (((string) $server['auth_kind'] === 'oauth') && !ws_mcp_site_account($server) && !(($user_id > 0) && ws_mcp_person_account($server, $user_id))) {
        return lang(array('string' => 'Connect @{var:1} first: the site signs in to the service before its tools can be read.', 'vars' => $server['alias']));
    }

    return '';
}

/* ---------------------------------------------------------------------------
   The settings screen
   --------------------------------------------------------------------------- */

/**
 * Where the MCP servers' settings send the browser: the panel file a
 * service's sign-in comes back to, the anchor it lands on ('' for the
 * server's own #ws-mcp-<id>), and whether a sign-in leaves the page at once
 * (the Workspace Settings screen) or is held for the caller (hold: the Site
 * Settings dialog answers in JSON, so its save module hands the address on).
 *
 * @param array $change return, anchor, hold, go (the address held)
 * @return array the place as it is now
 */
function ws_mcp_settings_place($change = array())
{
    static $place = array('return' => 'settings_workspace_assistants.php', 'anchor' => '#pgset-ws-mcp', 'hold' => false, 'go' => '');

    foreach ((array) $change as $key => $value) {
        if (array_key_exists($key, $place)) {
            $place[$key] = $value;
        }
    }

    return $place;
}

/**
 * The address a service's sign-in comes back to for a server. A return
 * that has a query already (a connector's page on Connections,
 * connections.php?service=mcp_<key>) keeps it.
 *
 * @param int $server_id
 * @return string a panel path with ?mcp_connected= and an anchor
 */
function ws_mcp_settings_return_url($server_id)
{
    $place = ws_mcp_settings_place();

    return $place['return'] . ((strpos($place['return'], '?') === false) ? '?' : '&') . 'mcp_connected=' . (int) $server_id
        . (($place['anchor'] !== '') ? $place['anchor'] : '#ws-mcp-' . (int) $server_id);
}

/**
 * Sends the browser to a service's sign-in: at once, or held for the caller
 * (ws_mcp_settings_place()).
 *
 * @param string $url
 */
function ws_mcp_settings_go($url)
{
    if (ws_mcp_settings_place()['hold']) {
        ws_mcp_settings_place(array('go' => (string) $url));
        return;
    }

    header('Location: ' . $url);
    exit();
}

/**
 * The name (and, in the Site Settings dialog, the form attribute) of a field
 * of the MCP servers' forms: mcp_<field> on the Workspace Settings screen,
 * ws_mcp[<key>][<field>] in the dialog, whose drawers sit outside the
 * settings form. A field with brackets (tool[<name>]) keeps them after its
 * own pair. Pure.
 *
 * @param string      $field alias, url, tool[<tool name>], ...
 * @param string      $key   the server's id, 0 for a new one, probe or check
 * @param string|null $form  the settings form's id, null on the old screen
 * @return string name="..." [form="..."]
 */
function ws_mcp_settings_name($field, $key, $form = null)
{
    $field = (string) $field;

    if ($form === null) {
        return 'name="' . h('mcp_' . $field) . '"';
    }

    $at = strpos($field, '[');
    $name = 'ws_mcp[' . $key . '][' . (($at === false) ? $field . ']' : substr($field, 0, $at) . ']' . substr($field, $at));

    return 'name="' . h($name) . '" form="' . h($form) . '"';
}

/**
 * One form of the dialog's MCP servers card, under the names the Workspace
 * Settings screen posts (mcp_alias, mcp_tool, ...), with its mcp_id. Pure.
 *
 * @param array  $post $_POST
 * @param string $key  the server's id, 0 for a new one, probe or check
 * @return array
 */
function ws_mcp_settings_dialog_input($post, $key)
{
    $key = (string) $key;
    $fields = (isset($post['ws_mcp'][$key]) && is_array($post['ws_mcp'][$key])) ? $post['ws_mcp'][$key] : array();
    $input = array();

    foreach ($fields as $field => $value) {
        $input['mcp_' . $field] = $value;
    }

    $input['mcp_id'] = ctype_digit($key) ? (int) $key : 0;

    return $input;
}

/**
 * The MCP servers card button that asked for a Site Settings save, as the
 * action the Workspace Settings screen posts and that form's fields. Pure.
 *
 * Buttons ws_mcp_<button>, value the server's id (0 for a new one; probe for
 * the short form after a check, check for Check the address), a ready-made
 * connector's key for ws_mcp_catalogue_add.
 *
 * @param array $post $_POST
 * @return array|null action, input; null when none was pressed
 */
function ws_mcp_settings_pressed($post)
{
    $buttons = array(
        'save'          => 'mcp_save',
        'tools'         => 'mcp_tools',
        'declare_all'   => 'mcp_tools',
        'refresh'       => 'mcp_refresh',
        'toggle'        => 'mcp_toggle',
        'delete'        => 'mcp_delete',
        'connect'       => 'mcp_connect',
        'disconnect'    => 'mcp_disconnect',
        'connect_me'    => 'mcp_connect_me',
        'disconnect_me' => 'mcp_disconnect_me',
        'catalogue_add' => 'mcp_catalogue_add',
        'probe'         => 'mcp_probe',
    );

    foreach ($buttons as $button => $action) {
        $value = $post['ws_mcp_' . $button] ?? null;

        if (($value === null) || !is_scalar($value)) {
            continue;
        }

        $value = trim((string) $value);

        if ($button === 'catalogue_add') {
            return array('action' => $action, 'input' => array('mcp_catalogue' => $value, 'mcp_id' => 0));
        }

        $key = in_array($value, array('probe', 'check'), true) ? $value : (string) max(0, (int) $value);
        // The Add window checks the address of the form it stands in.
        if (($key === 'check') && !isset($post['ws_mcp']['check'])) {
            $key = '0';
        }

        $input = ws_mcp_settings_dialog_input($post, $key);

        if ($button === 'declare_all') {
            $input['mcp_declare_all'] = '1';
        }

        return array('action' => $action, 'input' => $input);
    }

    return null;
}

if (!class_exists('ws_mcp_settings_relay')) {

    /**
     * What the MCP servers' forms hand the screen, for a Site Settings save:
     * a refusal is a warning (the pane is stored by then), a notice goes on,
     * and what a refused form or an address check keeps (assign_field_value())
     * is collected for the pane drawn next, which reads it back through
     * get_field_value() (ws_mcp_settings_kept()).
     */
    class ws_mcp_settings_relay
    {
        /** @var array field => text */
        public $kept = array();

        /** @var object|null the settings liveform */
        private $liveform;

        /**
         * @param object|null $liveform
         * @param array       $kept
         */
        public function __construct($liveform = null, $kept = array())
        {
            $this->liveform = $liveform;
            $this->kept = is_array($kept) ? $kept : array();
        }

        public function add_error($sentence)
        {
            if ($this->liveform) {
                $this->liveform->add_warning($sentence);
            }
        }

        public function add_notice($sentence)
        {
            if ($this->liveform) {
                $this->liveform->add_notice($sentence);
            }
        }

        public function assign_field_value($field, $value)
        {
            $this->kept[(string) $field] = (string) $value;
        }

        public function get_field_value($field)
        {
            return $this->kept[(string) $field] ?? '';
        }
    }
}

/**
 * A form on the settings screen: a server added, changed, asked for its tools
 * again, turned off or on, removed, its tools turned on and off, the site's
 * sign-in to it connected or ended, a ready-made connector added or an
 * address checked (mcp_catalogue.php), or the viewer's own account connected
 * or ended (anybody who may open the screen).
 *
 * @param array    $viewer
 * @param string   $action mcp_save | mcp_refresh | mcp_toggle | mcp_delete |
 *                         mcp_tools | mcp_connect | mcp_disconnect |
 *                         mcp_catalogue_add | mcp_probe |
 *                         mcp_connect_me | mcp_disconnect_me
 * @param liveform $liveform or a ws_mcp_settings_relay (Site Settings)
 * @param array|null $input the forms' fields under their mcp_ names (null:
 *                          what was posted; ws_mcp_settings_pressed())
 * @return string the anchor to go back to
 */
function ws_mcp_settings_post($viewer, $action, $liveform, $input = null)
{
    $post = is_array($input) ? $input : $_POST;

    if (!ws_mcp_ready()) {
        $liveform->add_error(lang('The database has not been upgraded yet.'));
        return '#ws-mcp';
    }

    // A person's own account is theirs to connect and end.
    if (($action === 'mcp_connect_me') || ($action === 'mcp_disconnect_me')) {
        $server = ws_mcp_server(is_scalar($post['mcp_id'] ?? 0) ? (int) ($post['mcp_id'] ?? 0) : 0);

        if (!$server || ($server['auth_kind'] !== 'oauth')) {
            $liveform->add_error(lang('That MCP server could not be found.'));
            return '#ws-mcp';
        }

        $anchor = '#ws-mcp-' . (int) $server['id'];

        if ($action === 'mcp_connect_me') {
            $start = ws_mcp_person_connect_start($viewer, $server, ws_mcp_settings_return_url((int) $server['id']));

            if (!$start['ok']) {
                $liveform->add_error($start['error']);
                return $anchor;
            }

            ws_mcp_settings_go($start['url']);
            return $anchor;
        }

        if (ws_mcp_person_disconnect($viewer, $server)) {
            $liveform->add_notice(lang(array('string' => 'Your own account is disconnected from @{var:1}.', 'vars' => $server['alias'])));
        }

        return $anchor;
    }

    if ((int) $viewer['role'] !== 0) {
        $liveform->add_error(lang('Only an administrator can add MCP servers.'));
        return '#ws-mcp';
    }

    $username = (string) ($_SESSION['sessionusername'] ?? '');
    $id = is_scalar($post['mcp_id'] ?? 0) ? (int) ($post['mcp_id'] ?? 0) : 0;
    $server = ($id > 0) ? ws_mcp_server($id) : null;

    if (($id > 0) && !$server) {
        $liveform->add_error(lang('That MCP server could not be found.'));
        return '#ws-mcp';
    }

    $anchor = $server ? '#ws-mcp-' . (int) $server['id'] : '#ws-mcp';

    if (function_exists('set_time_limit')) {
        pg_time_limit(WS_MCP_SCREEN_TIMEOUT * (PG_MCP_CLIENT_MAX_PAGES + 3));
    }

    switch ($action) {
        case 'mcp_save':
            return ws_mcp_settings_save($viewer, $server, $liveform, $username, $post);

        case 'mcp_catalogue_add':
        case 'mcp_probe':
            return ws_mcp_catalogue_post($viewer, $action, $liveform, $username, $post);

        case 'mcp_refresh':
            if (!$server) {
                break;
            }

            $refresh = ws_mcp_refresh_tools($server, (int) $viewer['id']);

            if ($refresh['ok']) {
                $liveform->add_notice(($refresh['turned_on'] > 0)
                    ? lang(array('string' => '@{var:1} answered with {var:2} tool{suffix:2}; the ones the server marks as reading only ({var:3}) are turned on.', 'vars' => array($server['alias'], $refresh['count'], $refresh['turned_on']), 'suffix' => array('', ((int) $refresh['count'] === 1) ? '' : 's')))
                    : lang(array('string' => '@{var:1} answered with {var:2} tool{suffix:2}.', 'vars' => array($server['alias'], $refresh['count']), 'suffix' => array('', ((int) $refresh['count'] === 1) ? '' : 's'))));
            } else {
                $liveform->add_error(lang(array('string' => '@{var:1} could not be reached: {var:2}', 'vars' => array($server['alias'], h($refresh['error'])))));
            }

            return $anchor;

        case 'mcp_toggle':
            if (!$server) {
                break;
            }

            $status = ($server['status'] === 'active') ? 'disabled' : 'active';

            db("UPDATE ws_mcp_servers SET status = '" . $status . "', updated_at = '" . time() . "' WHERE id = '" . (int) $server['id'] . "'");
            ws_mcp_servers(true);

            log_activity(lang(array('string' => ($status === 'active') ? 'the MCP server @{var:1} was turned on' : 'the MCP server @{var:1} was turned off', 'vars' => $server['alias'])), $username);
            $liveform->add_notice(($status === 'active')
                ? lang(array('string' => '@{var:1} can be asked again.', 'vars' => $server['alias']))
                : lang(array('string' => '@{var:1} is turned off. Nothing is sent to it until it is turned on again.', 'vars' => $server['alias'])));

            return $anchor;

        case 'mcp_delete':
            if (!$server) {
                break;
            }

            ws_mcp_oauth_forget($server);
            db("DELETE FROM ws_mcp_servers WHERE id = '" . (int) $server['id'] . "'");
            require_once(PG_FUNCTIONS_DIR . '/includes/workspace/standing_leave.php');
            ws_standing_forget('mcp:' . (int) $server['id']);
            ws_mcp_servers(true);

            // The tasks handed to its alias are with nobody now
            // (delegation.php); what it proposed on them stays to be decided.
            if (function_exists('ws_delegation_ready') && ws_delegation_ready()) {
                db("UPDATE ws_tasks SET delegate = '', delegated_by = 0, delegated_at = 0, updated_at = '" . time() . "'
                    WHERE delegate = 'mcp:" . (int) $server['id'] . "'");
            }

            log_activity(lang(array('string' => 'the MCP server @{var:1} was removed', 'vars' => $server['alias'])), $username);
            $liveform->add_notice(lang(array('string' => '@{var:1} was removed, with its credential.', 'vars' => $server['alias'])));

            return '#ws-mcp';

        case 'mcp_tools':
            if (!$server) {
                break;
            }

            $wanted = (isset($post['mcp_tool']) && is_array($post['mcp_tool'])) ? $post['mcp_tool'] : array();

            // The warned button: every tool the server says nothing about
            // is declared to read only, on top of what the form says.
            $rules = ws_mcp_tools_check($server, $wanted, ($post['mcp_declare_all'] ?? '') === '1')['rules'];

            ws_mcp_tools_save($server, $rules);
            $liveform->add_notice(((count($rules) === 1) ? lang(array('string' => '1 tool of @{var:1} can be used.', 'vars' => $server['alias'])) : lang(array('string' => '{var:1} tools of @{var:2} can be used.', 'vars' => array(count($rules), $server['alias'])))));

            // The tool that takes the messages of a server that is an agent
            // itself (mcp_agent.php), by the rules just saved.
            if (function_exists('ws_mcp_agent_settings_save')) {
                ws_mcp_agent_settings_save($server, $rules, $liveform, $post, $viewer);
            }

            return $anchor;

        case 'mcp_connect':
            if (!$server || ($server['auth_kind'] !== 'oauth')) {
                break;
            }

            ws_mcp_settings_connect($viewer, $server, $liveform);

            return $anchor;

        case 'mcp_disconnect':
            $account = $server ? ws_mcp_site_account($server) : null;

            if (!$account) {
                break;
            }

            pg_connect_disconnect($account['id']);

            log_activity(lang(array('string' => 'the site\'s connection to the MCP server @{var:1} was ended', 'vars' => $server['alias'])), $username);
            $liveform->add_notice(lang(array('string' => '@{var:1} is disconnected. Nothing is sent to it until it is connected again.', 'vars' => $server['alias'])));

            return $anchor;
    }

    return $anchor;
}

/**
 * A server added or changed. A new server, or one whose address or
 * credential changed, is asked for its tools at once; a new one people sign
 * in to sends the administrator to the service's sign-in at once.
 *
 * @param array      $viewer
 * @param array|null $server
 * @param liveform   $liveform
 * @param string     $username
 * @param array|null $input    the form's fields (null: what was posted)
 * @return string the anchor to go back to
 */
function ws_mcp_settings_save($viewer, $server, $liveform, $username, $input = null)
{
    $post = is_array($input) ? $input : $_POST;
    $anchor = $server ? '#ws-mcp-' . (int) $server['id'] : '#ws-mcp';
    $check = ws_mcp_save_check($server, $post);

    if ($check['problem'] !== '') {
        // The server count is no fault of the form: it is not kept.
        if (empty($check['full'])) {
            ws_mcp_settings_keep($liveform, $server, $check['problem'], $post);
        }

        $liveform->add_error($check['problem']);
        return $anchor;
    }

    $alias = $check['alias'];
    $kind = $check['kind'];
    $oauth_client_id = $check['client_id'];
    $oauth_client_secret = $check['client_secret'];
    $written = ws_mcp_save($viewer, $server, $check);
    $id = $written['id'];
    $changed = $written['changed'];
    $saved = ws_mcp_server($id);

    if (!$saved) {
        $liveform->add_error(lang('The MCP server could not be saved.'));
        return '#ws-mcp';
    }

    if ($kind === 'oauth') {
        $app = pg_connect_app(ws_mcp_connect_key($saved));
        $manual = (is_array($app) && (($app['options']['registered'] ?? '') === 'manual')) ? $app['client_id'] : '';

        if ($changed || !pg_connect_app_ready($app) || ($oauth_client_id !== $manual) || ($oauth_client_secret !== '')) {
            $setup = ws_mcp_oauth_setup($saved, $oauth_client_id, ($oauth_client_secret !== '') ? $oauth_client_secret : null, (int) $viewer['id']);

            if (!$setup['ok']) {
                $liveform->add_error(lang(array('string' => '@{var:1} was saved, but the sign-in to it could not be set up: {var:2}', 'vars' => array($alias, h($setup['error'])))));
                return '#ws-mcp-' . $id;
            }
        }

        if (!ws_mcp_oauth_headers($saved, false, (int) $viewer['id'])) {
            // A new server goes on to the service's sign-in, as Add and
            // connect says; the site's tools are read when it comes back
            // (ws_mcp_settings_returned()). The page is left there.
            if (!$server) {
                $liveform->add_notice(lang(array('string' => '@{var:1} was saved.', 'vars' => $alias)));
                ws_mcp_settings_connect($viewer, $saved, $liveform);
                return '#ws-mcp-' . $id;
            }

            $liveform->add_notice(lang(array('string' => '@{var:1} was saved. Connect the site to it with the Connect button; its tools are read once it is connected.', 'vars' => $alias)));
            return '#ws-mcp-' . $id;
        }
    }

    if (!$changed) {
        $liveform->add_notice(lang(array('string' => '@{var:1} was saved.', 'vars' => $alias)));
        return '#ws-mcp-' . $id;
    }

    $refresh = ws_mcp_refresh_tools($saved, (int) $viewer['id']);

    if ($refresh['ok']) {
        $liveform->add_notice(($refresh['turned_on'] > 0)
            ? lang(array('string' => '@{var:1} was saved and answered with {var:2} tool{suffix:2}; the ones the server marks as reading only ({var:3}) are turned on.', 'vars' => array($alias, $refresh['count'], $refresh['turned_on']), 'suffix' => array('', ((int) $refresh['count'] === 1) ? '' : 's')))
            : lang(array('string' => '@{var:1} was saved and answered with {var:2} tool{suffix:2}. Turn on the ones that may be used.', 'vars' => array($alias, $refresh['count']), 'suffix' => array('', ((int) $refresh['count'] === 1) ? '' : 's'))));
    } else {
        $liveform->add_error(lang(array('string' => '@{var:1} was saved but could not be reached: {var:2}', 'vars' => array($alias, h($refresh['error'])))));
    }

    return '#ws-mcp-' . $id;
}

/**
 * The fields of a server's form that come back after a check refused it:
 * none that holds a secret. A token, password, header value or client secret
 * never goes into the session; it is typed again.
 *
 * @return string[]
 */
function ws_mcp_settings_keep_fields()
{
    return array('mcp_alias', 'mcp_name', 'mcp_url', 'mcp_auth', 'mcp_header_name', 'mcp_user', 'mcp_client_id');
}

/**
 * What a server's form posted, for the fields it keeps: trimmed text, at
 * most 500 characters, '' for a field posted as a list.
 *
 * @param array $post
 * @return array field => text
 */
function ws_mcp_settings_keep_values($post)
{
    $out = array();

    foreach (ws_mcp_settings_keep_fields() as $field) {
        $value = $post[$field] ?? '';
        $out[$field] = is_scalar($value) ? mb_substr(trim((string) $value), 0, 500) : '';
    }

    return $out;
}

/**
 * Keeps what was typed in a server's form, and why it was refused, for the
 * screen the request goes back to (the liveform's session, emptied by
 * remove_form() once that screen is drawn).
 *
 * The ready-made connector the form was filled from is kept too, for the link
 * to the page where its token is made.
 *
 * @param liveform   $liveform
 * @param array|null $server  the server the form was for, null for a new one
 * @param string     $problem '' when the form only opens filled
 * @param array|null $input   the form's fields (null: what was posted)
 */
function ws_mcp_settings_keep($liveform, $server, $problem, $input = null)
{
    $post = is_array($input) ? $input : $_POST;

    foreach (ws_mcp_settings_keep_values($post) as $field => $value) {
        $liveform->assign_field_value($field, $value);
    }

    $catalogue = (function_exists('ws_mcp_catalogue_entry') && ws_mcp_catalogue_entry($post['mcp_catalogue'] ?? '')) ? (string) $post['mcp_catalogue'] : '';

    $liveform->assign_field_value('mcp_kept_problem', (string) $problem);
    $liveform->assign_field_value('mcp_kept_catalogue', $catalogue);
    $liveform->assign_field_value('mcp_kept_for', $server ? (string) (int) $server['id'] : 'new');
}

/**
 * What ws_mcp_settings_keep() kept, for the card, or what the check of an
 * address found (ws_mcp_catalogue_post(), for 'probe').
 *
 * @param liveform|null $liveform
 * @return array for ('new', 'probe', a server's id, '' when nothing was
 *               kept), values, problem, catalogue (the connector the form
 *               was filled from), state and text (what the check found)
 */
function ws_mcp_settings_kept($liveform)
{
    $kept = array('for' => '', 'values' => array(), 'problem' => '', 'catalogue' => '', 'state' => '', 'text' => '');

    if (!$liveform || ((string) $liveform->get_field_value('mcp_kept_for') === '')) {
        return $kept;
    }

    $kept['for'] = (string) $liveform->get_field_value('mcp_kept_for');
    $kept['problem'] = (string) $liveform->get_field_value('mcp_kept_problem');
    $kept['catalogue'] = (string) $liveform->get_field_value('mcp_kept_catalogue');
    $kept['state'] = (string) $liveform->get_field_value('mcp_probe_state');
    $kept['text'] = (string) $liveform->get_field_value('mcp_probe_text');

    foreach (ws_mcp_settings_keep_fields() as $field) {
        $kept['values'][$field] = (string) $liveform->get_field_value($field);
    }

    return $kept;
}

/**
 * Sends the administrator to the service to connect the site's account: the
 * sign-in is set up again first when it is not ready (the service could not
 * be reached when the server was saved). Leaves the page when it can; a
 * problem is left on the form.
 *
 * @param array    $viewer
 * @param array    $server
 * @param liveform $liveform
 */
function ws_mcp_settings_connect($viewer, $server, $liveform)
{
    $key = ws_mcp_connect_key($server);
    $app = pg_connect_app($key);

    if (!pg_connect_app_ready($app) || !ws_mcp_connect_provider($key)) {
        $manual = (is_array($app) && (($app['options']['registered'] ?? '') === 'manual')) ? $app['client_id'] : '';
        $setup = ws_mcp_oauth_setup($server, $manual, null, (int) $viewer['id']);

        if (!$setup['ok']) {
            $liveform->add_error(lang(array('string' => 'The sign-in to @{var:1} could not be set up: {var:2}', 'vars' => array($server['alias'], h($setup['error'])))));
            return;
        }
    }

    $account = ws_mcp_site_account($server);
    $start = pg_connect_start($key, 'mcp', 'site', $viewer, ws_mcp_settings_return_url((int) $server['id']),
        $account ? (int) $account['id'] : 0);

    if (!$start['ok']) {
        $liveform->add_error($start['error']);
        return;
    }

    ws_mcp_settings_go($start['url']);
}

/**
 * Ends a person's own connection to a server (the service is told where it
 * can be).
 *
 * @param array $viewer
 * @param array $server
 * @return bool whether there was one
 */
function ws_mcp_person_disconnect($viewer, $server)
{
    $mine = ws_mcp_person_account($server, (int) $viewer['id']);

    if (!$mine) {
        return false;
    }

    pg_connect_disconnect($mine['id']);

    log_activity(lang(array('string' => 'ended their own connection to the MCP server @{var:1}', 'vars' => $server['alias'])), (string) ($_SESSION['sessionusername'] ?? ''));

    // The cards of the calls that waited for this account are drawn again.
    if (function_exists('ws_message_touch') && function_exists('ws_changes_ready') && ws_changes_ready()) {
        foreach ((array) db_values("SELECT DISTINCT c.message_id FROM ws_ai_changes c
            INNER JOIN ws_mcp_calls m ON m.id = c.record_id
            WHERE c.record_type = 'mcp_call' AND c.status = 'pending' AND c.requested_by = '" . (int) $viewer['id'] . "'
                AND m.server_id = '" . (int) $server['id'] . "'") as $message_id) {
            ws_message_touch((int) $message_id);
        }
    }

    return true;
}

/**
 * Back on the settings screen from the service (connect.php): its message,
 * and the server's tools read at once when an administrator is now connected.
 *
 * @param array    $viewer
 * @param liveform $liveform
 */
function ws_mcp_settings_returned($viewer, $liveform)
{
    $id = (int) ($_GET['mcp_connected'] ?? 0);
    $flash = ($id > 0) ? pg_connect_flash_take() : null;

    if (!$flash) {
        return;
    }

    if ($flash['kind'] === 'error') {
        $liveform->add_error(h($flash['text']));
        return;
    }

    $liveform->add_notice(h($flash['text']));

    $server = ws_mcp_server($id);

    if (!$server || ((int) $viewer['role'] !== 0) || ($server['auth_kind'] !== 'oauth')) {
        return;
    }

    $refresh = ws_mcp_refresh_tools($server, (int) $viewer['id']);

    if ($refresh['ok']) {
        $liveform->add_notice(($refresh['turned_on'] > 0)
            ? lang(array('string' => '@{var:1} answered with {var:2} tool{suffix:2}; the ones the server marks as reading only ({var:3}) are turned on.', 'vars' => array($server['alias'], $refresh['count'], $refresh['turned_on']), 'suffix' => array('', ((int) $refresh['count'] === 1) ? '' : 's')))
            : lang(array('string' => '@{var:1} answered with {var:2} tool{suffix:2}. Turn on the ones that may be used.', 'vars' => array($server['alias'], $refresh['count']), 'suffix' => array('', ((int) $refresh['count'] === 1) ? '' : 's'))));
    } else {
        $liveform->add_error(lang(array('string' => '@{var:1} could not be reached: {var:2}', 'vars' => array($server['alias'], h($refresh['error'])))));
    }
}

/**
 * The form a server is added or changed with. After a check refused it, it
 * comes back with what was typed (ws_mcp_settings_kept()), the secrets
 * excepted, and the reason above the fields. Filled from a ready-made
 * connector that takes a token, it opens at the token, with the link to the
 * page where one is made.
 *
 * @param string     $self_url
 * @param array|null $server
 * @param bool       $admin
 * @param array      $typed     field => text kept from the refused post
 * @param string     $problem   why it was refused
 * @param string     $catalogue the ready-made connector it was filled from
 * @param string|null $form     the Site Settings form's id: no form of its
 *                              own, fields ws_mcp[<id>][...], a named Save
 *                              (ws_mcp_save); null on Workspace Settings
 * @return string
 */
function ws_mcp_settings_form($self_url, $server, $admin, $typed = array(), $problem = '', $catalogue = '', $form = null, $at = '', $found = '')
{
    // The Add window's: one form, cut into its steps.
    $steps = ($at !== '');
    $cut = function ($step, $before = '') use ($steps, $at) {
        return !$steps ? '' : '</div></div><div data-ws-step="' . $step . '"' . (($step === $at) ? '' : ' class="d-none"') . '>' . $before . '<div class="row g-3">';
    };
    $needs = function ($field) use ($steps) {
        return $steps ? ' data-ws-needs="' . $field . '"' : '';
    };
    $entry = (!$server && function_exists('ws_mcp_catalogue_entry')) ? ws_mcp_catalogue_entry($catalogue) : null;
    $id = $server ? (int) $server['id'] : 0;
    $prefix = 'ws_mcp_' . ($id ?: 'new') . '_';
    $key = (string) $id;
    // The dialog checks on the server: a required field in a drawer would
    // stop the pane's own Save.
    $required = ($form === null) ? ' required' : '';
    $name = function ($field) use ($key, $form) {
        return ws_mcp_settings_name($field, $key, $form);
    };
    // The kind the stored credential is for: only that one is kept when its
    // field is left empty (ws_mcp_settings_save()).
    $stored_kind = $server ? (string) $server['auth_kind'] : '';
    $kind = isset(ws_mcp_auth_kinds()[$typed['mcp_auth'] ?? '']) ? (string) $typed['mcp_auth'] : ($server ? $stored_kind : 'none');
    $secret = $server ? ws_mcp_secret_decode($server['secret'] ?? '') : array();
    $disabled = $admin ? '' : ' disabled';
    $kept = $server ? ' placeholder="' . h(lang('Kept: leave empty to keep it')) . '"' : '';
    $app = ($server && ($stored_kind === 'oauth') && function_exists('pg_connect_app')) ? ws_mcp_app_ahead($server) : null;
    $manual = is_array($app) && (($app['options']['registered'] ?? '') === 'manual');

    $values = $typed + array(
        'mcp_alias'       => $server ? (string) $server['alias'] : '',
        'mcp_name'        => $server ? (string) $server['name'] : '',
        'mcp_url'         => $server ? (string) $server['url'] : '',
        'mcp_header_name' => (string) ($secret['name'] ?? ''),
        'mcp_user'        => (string) ($secret['user'] ?? ''),
        'mcp_client_id'   => $manual ? (string) $app['client_id'] : '',
    );

    $options = '';

    foreach (ws_mcp_auth_kinds() as $key => $label) {
        $options .= '<option value="' . h($key) . '"' . (($key === $kind) ? ' selected' : '') . '>' . h($label) . '</option>';
    }

    $open = ($form === null)
        ? '<form method="post" action="' . h($self_url) . '" class="ws-dept-form" data-ws-mcp-form>
            ' . get_token_field() . '
            <input type="hidden" name="ws_action" value="mcp_save">
            <input type="hidden" name="mcp_id" value="' . $id . '">'
        : ($steps ? '<div data-ws-mcp-form>' : '<div class="ws-dept-form" data-ws-mcp-form>');
    $button = ($form === null)
        ? '<button type="submit"'
        : '<button type="submit" name="ws_mcp_save" value="' . $id . '" form="' . h($form) . '"';

    return '
        ' . $open . '
            ' . ($entry ? '<input type="hidden" ' . $name('catalogue') . ' value="' . h($catalogue) . '">' : '') . '
            ' . (($problem !== '') ? '<div class="alert theme-danger small py-3" role="alert">' . h($problem) . '</div>' : '') . '
            ' . ($steps ? '<div data-ws-step="who"' . (($at === 'who') ? '' : ' class="d-none"') . '>' : '') . '<div class="row g-3">
                <div class="sm:col-4">
                    <label class="pg-field-label" for="' . $prefix . 'alias">' . h(lang('Alias')) . '</label>
                    <label class="pg-input pg-input-sm' . ($admin ? '' : ' bg-2') . '">
                        <span class="pg-text-meta" aria-hidden="true">@</span>
                        <input type="text" ' . $name('alias') . ' id="' . $prefix . 'alias" value="' . h($values['mcp_alias']) . '" maxlength="32"' . $needs('handle') . ' pattern="[A-Za-z][A-Za-z0-9_\-]{1,31}"' . $required . ' autocomplete="off"' . $disabled . '>
                    </label>
                </div>
                <div class="sm:col-8">
                    <label class="pg-field-label" for="' . $prefix . 'name">' . h(lang('Name')) . '</label>
                    <input class="pg-input pg-input-sm" type="text" ' . $name('name') . ' id="' . $prefix . 'name" value="' . h($values['mcp_name']) . '" maxlength="100" placeholder="' . h(lang('GitHub, the documentation, …')) . '"' . $disabled . '>
                </div>
                ' . $cut('connection', $found) . '
                <div class="col-12">
                    <label class="pg-field-label" for="' . $prefix . 'url">' . h(lang('Server address')) . '</label>
                    <input class="pg-input pg-input-sm" type="url" ' . $name('url') . ' id="' . $prefix . 'url" value="' . h($values['mcp_url']) . '" maxlength="500" placeholder="https://"' . $required . $needs('url') . ' autocomplete="off"' . $disabled . '>
                    <div class="pg-field-help">' . h(lang('The address of the service\'s remote MCP server (Streamable HTTP), as its documentation gives it. Servers that run on a computer (npx, stdio) cannot be reached from a website.')) . '</div>
                    ' . ($steps ? '<button type="submit" name="ws_mcp_probe" value="check" form="' . h($form) . '" class="pg-button pg-button-quiet pg-button-sm mt-3"><i class="bi bi-search" aria-hidden="true"></i>' . h(lang('Check the address')) . '</button>' : '') . '
                </div>
                <div class="sm:col-5">
                    <label class="pg-field-label" for="' . $prefix . 'auth">' . h(lang('How the site signs in')) . '</label>
                    <select class="pg-input pg-input-sm" ' . $name('auth') . ' id="' . $prefix . 'auth" data-ws-mcp-auth' . $disabled . '>' . $options . '</select>
                </div>
                <div class="sm:col-7' . (($kind === 'bearer') ? '' : ' d-none') . '" data-ws-mcp-auth-for="bearer">
                    <label class="pg-field-label" for="' . $prefix . 'token">' . h(lang('Access token')) . '</label>
                    <input class="pg-input pg-input-sm" type="password" ' . $name('token') . ' id="' . $prefix . 'token" autocomplete="new-password"' . (($stored_kind === 'bearer') ? $kept : '') . (($form === null) && $entry && ($entry['token_url'] !== '') && ($kind === 'bearer') ? ' autofocus' : '') . $disabled . '>
                    ' . (($entry && ($entry['token_url'] !== '')) ? '<div class="pg-field-help">' . h(lang(array('string' => 'Make a token on {var:1} and paste it here. A read-only one is enough for the tools that read.', 'vars' => $entry['name']))) . ' <a href="' . h($entry['token_url']) . '" target="_blank" rel="noopener noreferrer">' . h(lang('Open the token page')) . ' <i class="bi bi-box-arrow-up-right" aria-hidden="true"></i></a></div>' : '') . '
                </div>
                <div class="sm:col-7' . (($kind === 'header') ? '' : ' d-none') . '" data-ws-mcp-auth-for="header">
                    <div class="row g-3">
                        <div class="col-5">
                            <label class="pg-field-label" for="' . $prefix . 'header_name">' . h(lang('Header')) . '</label>
                            <input class="pg-input pg-input-sm" type="text" ' . $name('header_name') . ' id="' . $prefix . 'header_name" value="' . h($values['mcp_header_name']) . '" maxlength="64" placeholder="X-API-Key" autocomplete="off"' . $disabled . '>
                        </div>
                        <div class="col-7">
                            <label class="pg-field-label" for="' . $prefix . 'header_value">' . h(lang('Value')) . '</label>
                            <input class="pg-input pg-input-sm" type="password" ' . $name('header_value') . ' id="' . $prefix . 'header_value" autocomplete="new-password"' . (($stored_kind === 'header') ? $kept : '') . $disabled . '>
                        </div>
                    </div>
                </div>
                <div class="sm:col-7' . (($kind === 'basic') ? '' : ' d-none') . '" data-ws-mcp-auth-for="basic">
                    <div class="row g-3">
                        <div class="col-6">
                            <label class="pg-field-label" for="' . $prefix . 'user">' . h(lang('User name')) . '</label>
                            <input class="pg-input pg-input-sm" type="text" ' . $name('user') . ' id="' . $prefix . 'user" value="' . h($values['mcp_user']) . '" autocomplete="off"' . $disabled . '>
                        </div>
                        <div class="col-6">
                            <label class="pg-field-label" for="' . $prefix . 'password">' . h(lang('Password')) . '</label>
                            <input class="pg-input pg-input-sm" type="password" ' . $name('password') . ' id="' . $prefix . 'password" autocomplete="new-password"' . (($stored_kind === 'basic') ? $kept : '') . $disabled . '>
                        </div>
                    </div>
                </div>
                <div class="sm:col-7' . (($kind === 'oauth') ? '' : ' d-none') . '" data-ws-mcp-auth-for="oauth">
                    <div class="row g-3">
                        <div class="col-6">
                            <label class="pg-field-label" for="' . $prefix . 'client_id">' . h(lang('Client ID (if the service needs one)')) . '</label>
                            <input class="pg-input pg-input-sm" type="text" ' . $name('client_id') . ' id="' . $prefix . 'client_id" value="' . h($values['mcp_client_id']) . '" maxlength="255" autocomplete="off"' . $disabled . '>
                        </div>
                        <div class="col-6">
                            <label class="pg-field-label" for="' . $prefix . 'client_secret">' . h(lang('Client secret')) . '</label>
                            <input class="pg-input pg-input-sm" type="password" ' . $name('client_secret') . ' id="' . $prefix . 'client_secret" autocomplete="new-password"' . (($manual && $app['secret_stored']) ? $kept : '') . $disabled . '>
                        </div>
                    </div>
                    <div class="pg-field-help">' . h(lang(array('string' => 'Most services register the site on their own when it connects. A service that wants an application of its own: register one in its developer settings with the redirect address {var:1} and enter its client ID here, and its secret if it gave one.', 'vars' => function_exists('pg_connect_redirect_uri') ? pg_connect_redirect_uri() : ''))) . '</div>
                </div>
                <div class="col-12">
                    <div class="pg-field-help">' . h(lang('The credential is kept encrypted with the site\'s key and is never shown again. Everybody who may ask the alias works with this one account on the other service, so give it the least it needs, read-only where the service offers that.')) . '</div>
                </div>
            </div>' . ($steps ? '</div>' : '') . '
            ' . (($admin && !$steps) ? $button . ' class="pg-button pg-button-quiet pg-button-sm mt-5">' . h($server ? lang('Save') : lang('Add and connect')) . '</button>' : '') . '
        ' . (($form === null) ? '</form>' : '</div>');
}

/**
 * A server's tools, each with its switch.
 *
 * @param string      $self_url
 * @param array       $server
 * @param bool        $admin
 * @param string|null $form the Site Settings form's id: no form of its own,
 *                          fields ws_mcp[<id>][tool][<name>], named Save
 *                          (ws_mcp_tools) and declare (ws_mcp_declare_all)
 * @return string
 */
function ws_mcp_settings_tools($self_url, $server, $admin, $form = null)
{
    $tools = ws_mcp_tools($server);

    if (empty($tools)) {
        // Only an administrator gets the refresh button.
        if ((int) $server['tools_at'] > 0) {
            $empty = lang('The server lists no tools.');
        } else {
            $empty = $admin
                ? lang('The tools have not been read yet. Ask the server for them with the Ask the server for its tools again button.')
                : lang('The tools have not been read yet. An administrator can ask the server for them.');
        }

        return '<div class="ws-empty py-5"><i class="bi bi-tools" aria-hidden="true"></i>' . h($empty) . '</div>';
    }

    $rules = ws_mcp_tool_rules($server);
    $on = ws_mcp_tools_on($server);
    $approve = ws_mcp_can_approve($server);
    $rows = '';
    $reads = 0;
    $unsaid_off = 0;

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/commands.php');

    foreach ($tools as $name => $tool) {
        $can = ws_mcp_tool_can_run($tool);
        $field = 'ws_mcp_' . (int) $server['id'] . '_tool_' . substr(md5($name), 0, 10);
        $value = '1';
        $choice = false;

        if ($can === 'read') {
            $reads++;
        } elseif (($can === 'declare') && !isset($on[$name])) {
            $unsaid_off++;
        }

        if ($can === 'read') {
            $badge = '<span class="pg-pill pg-tone-teal">' . h(lang('Reads only')) . '</span>';
            $hint = '';
        } elseif ($can === 'declare') {
            $badge = '<span class="pg-pill pg-tone-amber">' . h(lang('Not said')) . '</span>';
            $hint = $approve
                ? lang('The server does not say whether this tool changes anything. Choose "Reads only" only if you know it does; otherwise each call waits for the approval of the person who asked.')
                : lang('The server does not say whether this tool changes anything. Turn it on only if you know it only reads.');
            $choice = $approve;
        } else {
            $badge = '<span class="pg-pill pg-tone-rose">' . h((($tool['hints']['destructiveHint'] ?? null) === true) ? lang('Can delete') : lang('Writes')) . '</span>';
            $hint = $approve
                ? lang('It changes things on the other service. Each call waits for the approval of the person who asked and runs with their own account.')
                : lang('It changes things on the other service. With one connection for everybody it stays off.');
            $value = 'approve';
        }

        $description = (string) $tool['description'];

        // A tool the server says nothing about, on a server people sign in
        // to: off, reads only, or asks first.
        if ($choice) {
            $current = isset($on[$name]) ? (string) ($rules[$name] ?? '') : '';
            $control = '
                <select class="pg-input pg-input-sm w-auto mt-1" ' . ws_mcp_settings_name('tool[' . $name . ']', (string) (int) $server['id'], $form) . ' id="' . $field . '" aria-label="' . h($name) . '"' . ($admin ? '' : ' disabled') . '>
                    <option value="">' . h(lang('Off')) . '</option>
                    <option value="auto_declared"' . (($current === 'auto_declared') ? ' selected' : '') . '>' . h(lang('Reads only')) . '</option>
                    <option value="approve"' . (($current === 'approve') ? ' selected' : '') . '>' . h(lang('Ask before each call')) . '</option>
                </select>';
        } else {
            $control = '
                <div class="mt-1">
                    <input class="pg-switch" type="checkbox" ' . ws_mcp_settings_name('tool[' . $name . ']', (string) (int) $server['id'], $form) . ' value="' . $value . '" id="' . $field . '"'
                        . (isset($on[$name]) ? ' checked' : '') . (((($can === '') && !$approve) || !$admin) ? ' disabled' : '') . '>
                </div>';
        }

        $rows .= '
            <li class="ws-dept-row align-items-start" data-ws-mcp-tool="' . h(ws_fold($name . ' ' . $tool['title'] . ' ' . $description)) . '"' . (($can === 'read') ? ' data-ws-mcp-reads' : '') . '>
                ' . $control . '
                <label class="ws-grow" for="' . $field . '">
                    <span class="pg-text-2"><code>' . h($name) . '</code></span>
                    ' . (($tool['title'] !== '') ? '<span class="pg-text-meta">· ' . h($tool['title']) . '</span>' : '') . '
                    ' . $badge . '
                    ' . (!empty($on[$name]['approve']) ? '<span class="pg-pill pg-tone-blue">' . h(lang('Asks first')) . '</span>' : '') . '
                    ' . (($description !== '') ? '<span class="d-block pg-text-meta">' . h(mb_strimwidth($description, 0, 240, '…')) . '</span>' : '') . '
                    ' . (($hint !== '') ? '<span class="d-block pg-text-meta fst-italic">' . h($hint) . '</span>' : '') . '
                </label>
            </li>';
    }

    // Declaring every tool the server says nothing about saves the form at
    // once, after a warning: whoever asks the alias runs them.
    $declare_warning = $approve
        ? lang(array('string' => 'Turn on every tool the server says nothing about as one that reads only? Do it only if you know none of them changes anything: they run without asking for everybody who may ask @{var:1}, with their own account on that service or else the site\'s one account there.', 'vars' => $server['alias']))
        : lang(array('string' => 'Turn on every tool the server says nothing about as one that reads only? Do it only if you know none of them changes anything: everybody who may ask @{var:1} works with the site\'s one account on that service.', 'vars' => $server['alias']));

    // The switches and Save are an administrator's only.
    $none_on = $admin
        ? lang(array('string' => 'No tool of @{var:1} is on yet, so it is not offered after @ in the channels and cannot be asked. Turn on the ones that may be used and save.', 'vars' => $server['alias']))
        : lang(array('string' => 'No tool of @{var:1} is on yet, so it is not offered after @ in the channels and cannot be asked. An administrator can turn on the ones that may be used.', 'vars' => $server['alias']));

    $id = (int) $server['id'];
    $save = ($form === null) ? '<button type="submit"' : '<button type="submit" name="ws_mcp_tools" value="' . $id . '" form="' . h($form) . '"';
    $declare = ($form === null) ? '<button type="submit" name="mcp_declare_all" value="1"' : '<button type="submit" name="ws_mcp_declare_all" value="' . $id . '" form="' . h($form) . '"';

    return '
        ' . (($form === null) ? '<form method="post" action="' . h($self_url) . '" data-ws-mcp-box>
            ' . get_token_field() . '
            <input type="hidden" name="ws_action" value="mcp_tools">
            <input type="hidden" name="mcp_id" value="' . $id . '">' : '<div data-ws-mcp-box>') . '
            ' . (empty($on) ? '<div class="alert theme-warning small py-3 mb-3">' . h($none_on) . '</div>' : '') . '
            ' . (function_exists('ws_mcp_agent_settings_field') ? ws_mcp_agent_settings_field($server, $admin, $form) : '') . '
            <div class="d-flex align-items-center gap-3 mb-3">
                <div class="pg-field-label mb-0 ws-grow">' . h(lang(array('string' => 'Tools ({var:1} of {var:2} turned on)', 'vars' => array(count($on), count($tools)))))
                    . ((defined('WS_MCP_ASK_MAX_TOOLS') && (count($on) > WS_MCP_ASK_MAX_TOOLS)) ? '<span class="d-block fw-normal fg-emphasis-warning">' . h(lang(array('string' => 'Pinegrap AI is offered the first {var:1} of them, in alphabetical order.', 'vars' => WS_MCP_ASK_MAX_TOOLS))) . '</span>' : '') . '</div>
                ' . (($admin && ($form === null)) ? $save . ' class="pg-button pg-button-fill pg-button-sm">' . h(lang('Save')) . '</button>' : '') . '
            </div>
            <div class="d-flex flex-wrap align-items-center gap-3 mb-3">
                <input class="pg-input pg-input-sm ws-grow" type="search" placeholder="' . h(lang('Filter the tools')) . '" aria-label="' . h(lang('Filter the tools')) . '" autocomplete="pg-no-autofill" data-ws-mcp-filter>
                ' . (($admin && ($reads > 0)) ? '<button type="button" class="pg-button pg-button-ghost pg-button-sm text-nowrap" data-ws-mcp-all-read><i class="bi bi-check2-all" aria-hidden="true"></i>' . h(lang('Every tool that reads only')) . '</button>' : '') . '
                ' . (($admin && ($unsaid_off > 0)) ? $declare . ' class="pg-button pg-button-ghost pg-button-sm text-nowrap" onclick="return confirm(' . h(json_encode($declare_warning)) . ');"><i class="bi bi-shield-exclamation" aria-hidden="true"></i>' . h(lang('Declare the "Not said" ones read-only')) . '</button>' : '') . '
            </div>
            <div class="visually-hidden" role="status" data-ws-mcp-filter-status data-found="' . h(lang(array('string' => '{var:1} found', 'vars' => '{1}'))) . '" data-none="' . h(lang('Nothing found.')) . '"></div>
            <ul class="list-unstyled ws-mcp-tools mb-0">' . $rows . '</ul>
            <p class="pg-text-meta mb-0 d-none" data-ws-mcp-empty>' . h(lang('Nothing found.')) . '</p>
        ' . (($form === null) ? '</form>' : '</div>');
}

/**
 * A button of a server's line: a small form of its own on Workspace
 * Settings, a named submit button of the settings form in Site Settings
 * (ws_mcp_<action>, value the server's id; ws_mcp_settings_pressed()).
 *
 * @param string      $self_url
 * @param string|null $form    the Site Settings form's id
 * @param string      $action  mcp_refresh, mcp_toggle, ...
 * @param int         $id
 * @param string      $class
 * @param string      $inner   the button's markup
 * @param string      $title   '' for none
 * @param string      $confirm the question asked first, '' for none
 * @return string
 */
function ws_mcp_settings_button($self_url, $form, $action, $id, $class, $inner, $title = '', $confirm = '')
{
    $attrs = ' class="' . h($class) . '"' . (($title !== '') ? ' title="' . h($title) . '" aria-label="' . h($title) . '"' : '');
    $ask = ($confirm !== '') ? 'return confirm(' . h(json_encode($confirm)) . ');' : '';

    if ($form !== null) {
        return '<button type="submit" name="ws_' . h($action) . '" value="' . (int) $id . '" form="' . h($form) . '"' . $attrs . (($ask !== '') ? ' onclick="' . $ask . '"' : '') . '>' . $inner . '</button>';
    }

    return '
                <form method="post" action="' . h($self_url) . '" class="d-inline"' . (($ask !== '') ? ' onsubmit="' . $ask . '"' : '') . '>
                    ' . get_token_field() . '
                    <input type="hidden" name="ws_action" value="' . h($action) . '">
                    <input type="hidden" name="mcp_id" value="' . (int) $id . '">
                    <button type="submit"' . $attrs . '>' . $inner . '</button>
                </form>';
}

/**
 * The card: on Workspace Settings, or in Site Settings (Assistants and
 * agents) with $form, where a server's tools and settings and Add a server
 * open in drawers (ws_settings_mcp_drawer()) and every button is a named
 * submit button of the settings form.
 *
 * @param string        $self_url
 * @param array         $viewer
 * @param object|null   $liveform the screen's, or a ws_mcp_settings_relay
 *                                holding what a refused form kept
 * @param string|null   $form     the Site Settings form's id
 * @param string|null   $all      set to every server's row for the drawer
 *                                "Show all N" opens, '' while all fit
 * @return string
 */
function ws_mcp_settings_card($self_url, $viewer, $liveform = null, $form = null, &$all = null)
{
    $all = '';

    if (!ws_mcp_ready()) {
        return '';
    }

    $admin = ((int) $viewer['role'] === 0);
    $servers = ws_mcp_servers(true);
    $list = '';
    // Site Settings: each server's row for the pane and its copy for the
    // drawer of every server, and whether it needs something.
    $rows = array();
    $copies = array();
    $asks = array();
    $agents = false;
    $kept = ws_mcp_settings_kept($admin ? $liveform : null);

    foreach ($servers as $server) {
        $id = (int) $server['id'];
        $on = ws_mcp_tools_on($server);
        $tools = ws_mcp_tools($server);
        $typed = ($kept['for'] === (string) $id) ? $kept['values'] : array();

        // Open while its tools wait to be turned on, so the administrator
        // finds them after Add and connect or Save; and with a form a check
        // refused, so what was typed is on the screen.
        $open = !empty($typed) || ($admin && ($server['status'] === 'active') && !empty($tools) && empty($on));
        $oauth = ($server['auth_kind'] === 'oauth');
        $account = $oauth ? ws_mcp_site_account($server) : null;
        $connected = $account && ($account['status'] === 'active');
        $mine = $oauth ? ws_mcp_person_account($server, (int) $viewer['id']) : null;
        $people = 0;

        foreach (ws_mcp_accounts($server) as $connection) {
            if (((int) $connection['user_id'] > 0) && ($connection['status'] === 'active')) {
                $people++;
            }
        }

        $badge = ws_mcp_settings_state_badge(ws_mcp_server_state($server)['state']);
        $state = '<span class="pg-pill ws-agset-state ' . $badge[0] . '">' . h($badge[1]) . '</span>';

        $details = array(ws_mcp_host($server['url']));

        if ($server['server_info'] !== '') {
            $details[] = $server['server_info'];
        }

        if ($connected) {
            $details[] = lang(array('string' => 'connected {var:1}', 'vars' => ws_time_label($account['refreshed_timestamp'] ?: $account['created_timestamp'])));
        }

        if ($people > 0) {
            $details[] = (((int) $people === 1) ? lang('1 person with their own account') : lang(array('string' => '{var:1} people with their own account', 'vars' => $people)));
        }

        $details[] = lang(array('string' => '{var:1} of {var:2} tool{suffix:2} on', 'vars' => array(count($on), count($tools)), 'suffix' => array('', (count($tools) === 1) ? '' : 's')));

        // A server that is an agent itself answers its alias on its own.
        // Each message of one whose tool writes waits for an approval first.
        if (function_exists('ws_mcp_agent_mode') && ws_mcp_agent_ready() && ws_mcp_agent_mode($server)) {
            $agent_asks = !empty($on[(string) $server['agent_tool']]['approve']);
            $details[] = lang(array('string' => $agent_asks ? 'answers on its own through {var:1}, each message approved first' : 'answers on its own through {var:1}', 'vars' => (string) $server['agent_tool']));
            $agents = true;

            if (function_exists('ws_mcp_agent_preamble_on') && ws_mcp_agent_preamble_on($server)) {
                $details[] = lang('told about the site before each message');
            }
        }

        // The site's sign-in: Connect while it has none or it stopped working,
        // Disconnect while it works.
        $sign_in = '';

        if ($admin && $oauth && !$connected) {
            $sign_in = ws_mcp_settings_button($self_url, $form, 'mcp_connect', $id, 'pg-button pg-button-quiet pg-button-sm',
                '<i class="bi bi-box-arrow-in-right" aria-hidden="true"></i>' . h($account ? lang('Connect again') : lang('Connect')));
        } elseif ($admin && $account) {
            $sign_in = ws_mcp_settings_button($self_url, $form, 'mcp_disconnect', $id, 'pg-button pg-button-ghost pg-button-sm',
                '<i class="bi bi-x-circle" aria-hidden="true"></i>' . h(lang('Disconnect')), '',
                lang('End the site\'s connection to this server? Its tools cannot be used until it is connected again.'));
        }

        if ((int) $server['tools_at'] > 0) {
            $details[] = lang(array('string' => 'read {var:1}', 'vars' => ws_time_label($server['tools_at'])));
        }

        // The viewer's own account: what the tools that ask first run with,
        // and what the tools that read use before the site's.
        $own = '';

        if ($oauth && ($server['status'] === 'active')) {
            $own_works = $mine && ($mine['status'] === 'active');
            $own = '
                <div class="pg-text-meta d-flex flex-wrap align-items-center gap-2 mt-1">
                    <span>' . h($own_works
                        ? lang(array('string' => 'Your own account is connected ({var:1}).', 'vars' => ws_time_label($mine['refreshed_timestamp'] ?: $mine['created_timestamp'])))
                        : ($mine ? lang('Your own connection ended.') : lang('Your own account is not connected.'))) . '</span>
                    ' . ws_mcp_settings_button($self_url, $form, $own_works ? 'mcp_disconnect_me' : 'mcp_connect_me', $id, 'pg-button pg-button-ghost pg-button-sm',
                        h($own_works ? lang('Disconnect my account') : ($mine ? lang('Connect my account again') : lang('Connect my account')))) . '
                </div>';
        }

        // By the row recipe of the agents above it: a tile, the alias and
        // name, one summary line, the state's pill, and Tools and settings
        // always at the row's end.
        $line = '
                <span class="pg-icon-tile ws-agset-face" aria-hidden="true"><i class="bi bi-plug"></i></span>
                <div class="ws-agset-main">
                    <div class="ws-agset-name"><strong class="pg-list-row-title">@' . h($server['alias']) . '</strong>' . (($server['name'] !== '') ? '<span class="pg-text-meta">' . h($server['name']) . '</span>' : '') . '</div>
                    <div class="pg-text-meta ws-agset-summary">' . h(implode(' · ', $details)) . '</div>
                    ' . (($server['last_error'] !== '') ? '<div class="pg-text-meta fg-danger">' . h($server['last_error']) . '</div>' : '') . '
                    ' . $own . '
                </div>
                ' . $state;
        $tools_button = ($form !== null)
            ? '<button type="button" class="pg-button pg-button-quiet pg-button-sm" data-bs-toggle="drawer" data-bs-target="#pgset-ws-mcp-' . $id . '" aria-controls="pgset-ws-mcp-' . $id . '"' . (!empty($typed) ? ' data-ws-mcp-reopen' : '') . '><i class="bi bi-sliders" aria-hidden="true"></i>' . h(lang('Tools and settings')) . '</button>'
            : '<button type="button" class="pg-button pg-button-quiet pg-button-sm" data-bs-toggle="collapse" data-bs-target="#ws-mcp-edit-' . $id . '" aria-controls="ws-mcp-edit-' . $id . '" aria-expanded="' . ($open ? 'true' : 'false') . '"><i class="bi bi-sliders" aria-hidden="true"></i>' . h(lang('Tools and settings')) . '</button>';
        $admin_buttons = $admin
            ? ws_mcp_settings_button($self_url, $form, 'mcp_refresh', $id, 'pg-icon-button pg-icon-button-sm', '<i class="bi bi-arrow-clockwise" aria-hidden="true"></i>', lang('Ask the server for its tools again'))
                . ws_mcp_settings_button($self_url, $form, 'mcp_toggle', $id, 'pg-icon-button pg-icon-button-sm', '<i class="bi ' . (($server['status'] === 'active') ? 'bi-pause-circle' : 'bi-play-circle') . '" aria-hidden="true"></i>', ($server['status'] === 'active') ? lang('Turn off') : lang('Turn on'))
                . ws_mcp_settings_button($self_url, $form, 'mcp_delete', $id, 'pg-icon-button pg-icon-button-sm', '<i class="bi bi-trash" aria-hidden="true"></i>', lang('Remove'), lang('Remove this MCP server and its credential?'))
            : '';
        $end = '<div class="ws-agset-edit d-flex flex-wrap align-items-center gap-1">' . $sign_in . $admin_buttons . $tools_button . '</div>';

        // Site Settings: the form and the tools open in the server's drawer.
        if ($form !== null) {
            $row = '<div class="ws-agset-row ws-mcp-row' . (($server['status'] !== 'active') ? ' opacity-75' : '') . '"';
            $inner = '>' . $line . '
                ' . $end . '
            </div>';
            $rows[$id] = '
            ' . $row . ' id="pgset-ws-mcp-row-' . $id . '"' . $inner;
            $copies[$id] = '
            ' . $row . $inner;
            // A form a check refused waits in its drawer, opened from the pane.
            $asks[$id] = ws_assistants_list_asks($badge[0]) || !empty($typed);
            continue;
        }

        $list .= '
            <div class="ws-agset-row ws-mcp-row' . (($server['status'] !== 'active') ? ' opacity-75' : '') . '" id="ws-mcp-' . $id . '">' . $line . '
                ' . $end . '
            </div>
            <div class="collapse' . ($open ? ' show' : '') . '" id="ws-mcp-edit-' . $id . '">
                <div class="row g-5 py-3">
                    <div class="lg:col-6">' . ws_mcp_settings_form($self_url, $server, $admin, $typed, $typed ? $kept['problem'] : '') . '</div>
                    <div class="lg:col-6">' . ws_mcp_settings_tools($self_url, $server, $admin) . '</div>
                </div>
            </div>';
    }

    // Five servers in the pane, the ones that need something first; every
    // server in the drawer "Show all N" opens.
    $shown = ws_assistants_list_cut($asks);

    foreach ($shown as $id) {
        $list .= $rows[$id];
    }

    if (count($shown) < count($rows)) {
        $all = '<div class="pg-card-inner ws-agset-list">' . implode('', $copies) . '</div>';
    }

    // An administrator's empty list is the catalogue below it.
    if ($list !== '') {
        $list = '<h4 class="pg-group-label">' . h(lang('Added servers')) . '</h4><div class="pg-card-inner ws-agset-list' . (($all !== '') ? '' : ' mb-5') . '">' . $list . '</div>'
            . (($all !== '') ? '<div class="mb-5">' . ws_assistants_show_all_html('ws-mcp', count($rows)) . '</div>' : '');
    } elseif (!$admin) {
        $list = '<div class="ws-empty py-5"><i class="bi bi-plug" aria-hidden="true"></i>' . h(lang('No MCP server yet.')) . '</div>';
    }

    // Pinegrap AI not connected, or connected but failing (its gateway
    // answered 5xx or could not be reached): the aliases it answers wait, and
    // its last error says why. A request it refused holds none of them.
    $ai_alert = '';
    $ai_error = '';

    if (function_exists('ws_ai_config')) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_allowance.php');
        $ai_error = ws_ai_error_now(ws_ai_config(), time());
    }

    if (function_exists('ws_ai_ready') && !ws_ai_ready()) {
        $ai_alert = '<div class="alert theme-warning small py-3">' . h($agents
            ? lang('Pinegrap AI is not connected yet, so only the aliases of servers that answer on their own can be asked. Connect it under Pinegrap AI in the list Assistants and agents.')
            : lang('Pinegrap AI is not connected yet, so the aliases cannot be asked. Connect it under Pinegrap AI in the list Assistants and agents.')) . '</div>';
    } elseif (($ai_error !== '') && (ws_ai_config()['hold_until'] > 0)) {
        $ai_alert = '<div class="alert theme-warning small py-3">'
            . h(lang('Pinegrap AI is set up, but its last call failed, so the aliases it answers wait until it answers again. Meanwhile their tools that read can be run with a form under My MCP connections.'))
            . '<div class="mt-1 fg-secondary">' . h($ai_error) . '</div></div>';
    }

    $add = $admin ? '' : '<div class="pg-field-help mb-3">' . h(lang('Only an administrator can add MCP servers.')) . '</div>';

    if ($admin && ($form === null)) {
        $add = ws_mcp_settings_add_html($self_url, $servers, $kept);
    }

    $intro = ws_assistants_help_html('ws-mcp');

    if ($form !== null) {
        return '
    <div id="pgset-ws-mcp" class="pg-set-card">
        <div class="card">
            <div class="card-header bg-reset border-0 d-flex flex-wrap align-items-center gap-3">
                <span class="pg-title-section ws-grow">' . h(lang('MCP servers')) . '</span>
                <a class="pg-button pg-button-ghost pg-button-sm" href="workspace_mcp.php" title="' . h(lang('Your own accounts in one place, and the tools that read run with a form')) . '"><i class="bi bi-person-gear" aria-hidden="true"></i>' . h(lang('My MCP connections')) . '</a>
            </div>
            <div class="card-body">
                ' . $intro . '
                ' . (function_exists('ws_mcp_connections_line_html') ? ws_mcp_connections_line_html('', lang('The ready-made connectors are added, and their address and sign-in kept, on their pages in Connections.')) : '') . '
                ' . $ai_alert . '
                ' . $list . '
                ' . $add . '
            </div>
        </div>
    </div>' . ws_mcp_settings_script(true);
    }

    return '
        <div class="card mt-7" id="ws-mcp">
            <div class="card-header d-flex align-items-center gap-3">
                <h2 class="h6 mb-0 ws-grow"><i class="bi bi-plug me-1" aria-hidden="true"></i>' . h(lang('MCP servers')) . '</h2>
                <a class="pg-button pg-button-ghost pg-button-sm" href="workspace_mcp.php" title="' . h(lang('Your own accounts in one place, and the tools that read run with a form')) . '"><i class="bi bi-person-gear" aria-hidden="true"></i>' . h(lang('My MCP connections')) . '</a>
                ' . ($admin ? '<a class="pg-button pg-button-quiet pg-button-sm" href="#ws-mcp-catalogue"><i class="bi bi-plus-lg" aria-hidden="true"></i>' . h(lang('Add a server')) . '</a>' : '') . '
            </div>
            <div class="card-body">
                ' . $intro . '
                ' . $ai_alert . '
                ' . $list . '
                ' . $add . '
            </div>
        </div>' . ws_mcp_settings_script(false);
}

/**
 * Adding a server: the ready-made connectors, then a server by its address,
 * with the whole form behind More settings. A form a check refused, or one a
 * connector that takes a token filled, opens with its values; what the check
 * of an address found fills it too, closed.
 *
 * @param string      $self_url
 * @param array[]     $servers ws_mcp_servers()
 * @param array       $kept    ws_mcp_settings_kept()
 * @return string
 */
function ws_mcp_settings_add_html($self_url, $servers, $kept)
{
    $refused = ($kept['for'] === 'new');
    $typed_new = ($refused || ($kept['for'] === 'probe')) ? $kept['values'] : array();

    $catalogue = function_exists('ws_mcp_settings_catalogue') ? ws_mcp_settings_catalogue($self_url, $servers) : '';

    return $catalogue
        . (function_exists('ws_mcp_settings_custom')
            ? ws_mcp_settings_custom($self_url, $kept, ws_mcp_settings_form($self_url, null, true, $typed_new, $refused ? $kept['problem'] : '', $refused ? $kept['catalogue'] : ''))
            : '');
}

/**
 * A Site Settings drawer of the MCP servers card: a server's (its last
 * error, its tools with the agent choice, its address and sign-in under a
 * closed Connection settings, open when a check refused what was typed) or,
 * with $server null, Add a server's.
 *
 * @param array|null $server    a ws_mcp_servers() row
 * @param array      $viewer
 * @param array      $kept      ws_mcp_settings_kept()
 * @param array[]    $servers   ws_mcp_servers(), for the catalogue
 * @param string     $form      the settings form's id
 * @param bool       $in_dialog pg_settings_drawer()'s
 * @return string HTML
 */
function ws_settings_mcp_drawer($server, $viewer, $kept, $servers, $form, $in_dialog)
{
    $admin = ((int) $viewer['role'] === 0);

    if (!$server) {
        return ws_settings_mcp_add_drawer($admin ? $kept : ws_mcp_settings_kept(null), $form, $in_dialog);
    }

    $id = (int) $server['id'];
    $typed = ($admin && ($kept['for'] === (string) $id)) ? $kept['values'] : array();
    $error = ($server['last_error'] !== '') ? '<div class="alert theme-danger small py-3">' . h($server['last_error']) . '</div>' : '';
    // A server that answers by its own name is tried as an assistant is: the
    // site asks it for its tools.
    $try = ($admin && function_exists('ws_mcp_agent_on') && ws_mcp_agent_on($server))
        ? ws_mcp_settings_button('', $form, 'mcp_refresh', $id, 'pg-button pg-button-quiet pg-button-sm', '<i class="bi bi-play" aria-hidden="true"></i>' . h(lang('Try')))
        : '';
    // The tools' Save, a named submit button of the settings form, stands
    // in the drawer's foot; the connection's Save stays in its section.
    $foot = ($admin && !empty(ws_mcp_tools($server)))
        ? '<button type="submit" name="ws_mcp_tools" value="' . $id . '" form="' . h($form) . '" class="pg-button pg-button-fill pg-button-sm">' . h(lang('Save')) . '</button>'
        : '';
    $foot .= $try;

    // A ready-made connector's address and sign-in are kept on its page on
    // Connections; a server added by its address keeps them here.
    $connector = function_exists('ws_mcp_catalogue_entry_for_url') ? ws_mcp_catalogue_entry_for_url((string) $server['url']) : '';

    if ($connector !== '') {
        return pg_settings_drawer('pgset-ws-mcp-' . $id, '@' . h($server['alias']) . (($server['name'] !== '') ? ' · ' . h($server['name']) : ''),
            $error . ws_mcp_settings_tools('', $server, $admin, $form)
            . ws_mcp_connections_line_html($connector, lang('Its address and sign-in are on its page in Connections.')), $in_dialog, $foot);
    }

    return pg_settings_drawer('pgset-ws-mcp-' . $id, '@' . h($server['alias']) . (($server['name'] !== '') ? ' · ' . h($server['name']) : ''),
        $error . ws_mcp_settings_tools('', $server, $admin, $form) . '
            <details class="ws-agset-section ws-agset-advanced"' . (!empty($typed) ? ' open' : '') . '>
                <summary class="pg-group-label">' . h(lang('Connection settings')) . '</summary>
                ' . ws_mcp_settings_form('', $server, $admin, $typed, $typed ? $kept['problem'] : '', '', $form) . '
            </details>', $in_dialog, $foot);
}

/**
 * The drawer that adds a server by its address: the three steps of the Add
 * window (assistants_add.php). A refused form, or the answer of Check the
 * address, comes back on the step it belongs to.
 *
 * @param array  $kept      ws_mcp_settings_kept()
 * @param string $form      the settings form's id
 * @param bool   $in_dialog pg_settings_drawer()'s
 * @return string HTML
 */
function ws_settings_mcp_add_drawer($kept, $form, $in_dialog)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assistants_add.php');

    $refused = ($kept['for'] === 'new');
    $probed = ($kept['for'] === 'probe');
    $typed = ($refused || $probed) ? $kept['values'] : array();
    $at = ($probed || (trim((string) ($typed['mcp_alias'] ?? '')) !== '')) ? 'connection' : 'who';
    $found = '<div class="mb-5">' . ws_mcp_connections_line_html('', lang('The ready-made connectors are added, and their address and sign-in kept, on their pages in Connections.')) . '</div>';

    if ($probed) {
        $state = in_array($kept['state'], array('success', 'info', 'danger'), true) ? $kept['state'] : 'info';
        $found .= '<div class="alert theme-' . $state . ' small py-3 mb-5" role="status">' . h($kept['text']) . '</div>';
    }

    $body = '<div data-ws-steps="' . $at . '">' . ws_assistants_add_line_html($at)
        . ws_mcp_settings_form('', null, true, $typed, $refused ? $kept['problem'] : '', $refused ? $kept['catalogue'] : '', $form, $at, $found)
        . ws_assistants_add_step_html('try', $at, '<div class="pg-card-inner p-5"><strong>' . h(lang('The site connects and asks for its tools')) . '</strong><p class="pg-text-2 fg-2 mt-2 mb-0">'
            . h(lang('The server is saved, then asked for its tools; one that signs in opens its own page first. Its tools are declared in its own window.')) . '</p></div>')
        . '</div>';
    $last = '<button type="submit" name="ws_mcp_save" value="0" form="' . h($form) . '" class="pg-button pg-button-fill pg-button-sm"><i class="bi bi-play" aria-hidden="true"></i>' . h(lang('Add and connect')) . '</button>';

    return pg_settings_drawer('pgset-ws-mcp-add', h(lang('Add a server')), $body, $in_dialog, ws_assistants_add_foot_html($at, 'who', $last, $in_dialog));
}

/**
 * The MCP servers card's script: the tools filter, Every tool that reads
 * only, the sign-in kind's fields; in Site Settings also the drawer a
 * refused form or an address check left open, pressed once as the pane
 * arrives. Delegated to the document and bound once.
 *
 * @param bool $dialog
 * @return string
 */
function ws_mcp_settings_script($dialog)
{
    return '
        <script>
        (function () {
        ' . ($dialog ? '
        // The dialog paints the pane, then its drawers; the press waits for both.
        var reopen = function () {
            var button = document.querySelector(\'#pgset-ws-mcp [data-ws-mcp-reopen], #pgset-ws-agents [data-ws-mcp-reopen]\');

            if (button) {
                button.removeAttribute(\'data-ws-mcp-reopen\');
                button.click();
            }
        };

        window.setTimeout(reopen, 0);
        ' : '') . '
        if (window.pgWsMcpSettingsBound) {
            return;
        }

        window.pgWsMcpSettingsBound = true;

        document.addEventListener(\'input\', function (event) {
            var field = event.target;

            if (!field.matches || !field.matches(\'[data-ws-mcp-filter]\')) {
                return;
            }

            // A password manager fills a box nobody is in; only typing filters.
            if (document.activeElement !== field) {
                field.value = \'\';
            }

            // Both sides folded (pgFoldTR() of backend.src.js, ws_fold() on
            // the server), so İ, I, ı and i match alike in any browser language.
            var fold = window.pgFoldTR || function (text) { return String(text).toLowerCase(); };
            var words = fold(field.value).trim();
            var form = field.closest(\'[data-ws-mcp-box]\');
            var status = form.querySelector(\'[data-ws-mcp-filter-status]\');
            var rows = form.querySelectorAll(\'[data-ws-mcp-tool]\');
            var shown = 0;

            rows.forEach(function (row) {
                var hide = words !== \'\' && fold(row.getAttribute(\'data-ws-mcp-tool\')).indexOf(words) === -1;

                row.classList.toggle(\'d-none\', hide);

                if (!hide) {
                    shown++;
                }
            });

            form.querySelector(\'[data-ws-mcp-empty]\').classList.toggle(\'d-none\', words === \'\' || rows.length === 0 || shown > 0);

            // The count is read once the typing stops, not after every key.
            clearTimeout(status.pgTimer);
            status.textContent = \'\';

            if (words === \'\' || rows.length === 0) {
                return;
            }

            status.pgTimer = setTimeout(function () {
                status.textContent = shown > 0
                    ? status.getAttribute(\'data-found\').replace(\'{1}\', shown)
                    : status.getAttribute(\'data-none\');
            }, 500);
        });

        // Enter in the filter would press the form\'s first submit button:
        // Save for an administrator, a refused post for anyone else.
        document.addEventListener(\'keydown\', function (event) {
            if (event.key === \'Enter\' && !event.isComposing && event.target.matches && event.target.matches(\'[data-ws-mcp-filter]\')) {
                event.preventDefault();
            }
        });

        document.addEventListener(\'click\', function (event) {
            var button = event.target.closest ? event.target.closest(\'[data-ws-mcp-all-read]\') : null;

            if (!button) {
                return;
            }

            button.closest(\'[data-ws-mcp-box]\').querySelectorAll(\'[data-ws-mcp-reads] input[type=checkbox]:not([disabled])\').forEach(function (box) {
                box.checked = true;
            });
        });

        document.addEventListener(\'change\', function (event) {
            var select = event.target;

            if (!select.matches || !select.matches(\'[data-ws-mcp-auth]\')) {
                return;
            }

            select.closest(\'[data-ws-mcp-form]\').querySelectorAll(\'[data-ws-mcp-auth-for]\').forEach(function (part) {
                part.classList.toggle(\'d-none\', part.getAttribute(\'data-ws-mcp-auth-for\') !== select.value);
            });
        });
        })();
        </script>';
}
