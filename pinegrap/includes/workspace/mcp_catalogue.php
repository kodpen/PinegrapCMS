<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - ready-made MCP connectors, and a server added by its address
 * alone.
 *
 * The catalogue is a list bundled with the code: the remote MCP servers of
 * well-known services that one click can add, each with its address, the way
 * it signs in, the alias it is offered under and an icon of the icon font.
 * Nothing is fetched from a registry at run time. Three ways of signing in
 * are enough for one click: none (the server answers anybody), oauth (the
 * service registers the site on its own, by a dynamic registration or a
 * client ID metadata document, and the administrator signs in once), and
 * bearer (a token the administrator makes on the service's page and pastes).
 *
 * Adding an entry: a row in ws_mcp_catalogue() with an address that answers
 * an initialize (200 without a credential, or 401 with an OAuth challenge
 * the site can register at), an icon class that exists in
 * assets/fonts/bootstrap-icons, an alias that is free of
 * ws_mcp_reserved_aliases(), and the description's Turkish text (php tools/tr_add.php).
 * tests/workspace_mcp_test.php checks the rows.
 *
 * A server outside the catalogue is added from its address: the probe asks it
 * for an initialize without a credential, reads the OAuth challenge of a 401
 * (pg_mcp_client_discover_auth()) and chooses the sign-in from the answer, so
 * the administrator types the address, then at most a token.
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
 * The ready-made connectors, by key: name, description, url, auth (none,
 * oauth or bearer), token_url (where a token is made, bearer only), icon (a
 * Bootstrap Icons class), alias (offered when it is free) and tools (what the
 * first read turns on: read_only, the tools the server marks as reading
 * only).
 *
 * @return array key => entry
 */
function ws_mcp_catalogue()
{
    return array(
        'deepwiki' => array(
            'name'        => 'DeepWiki',
            'description' => lang('Answers questions about public GitHub repositories from their code and documentation.'),
            'url'         => 'https://mcp.deepwiki.com/mcp',
            'auth'        => 'none',
            'token_url'   => '',
            'icon'        => 'bi-journal-code',
            'alias'       => 'deepwiki',
            'tools'       => 'read_only',
        ),
        'context7' => array(
            'name'        => 'Context7',
            'description' => lang('Up-to-date documentation and code examples of programming libraries.'),
            'url'         => 'https://mcp.context7.com/mcp',
            'auth'        => 'none',
            'token_url'   => '',
            'icon'        => 'bi-braces',
            'alias'       => 'context7',
            'tools'       => 'read_only',
        ),
        'mslearn' => array(
            'name'        => 'Microsoft Learn',
            'description' => lang('Searches and reads Microsoft\'s documentation and code samples.'),
            'url'         => 'https://learn.microsoft.com/api/mcp',
            'auth'        => 'none',
            'token_url'   => '',
            'icon'        => 'bi-microsoft',
            'alias'       => 'mslearn',
            'tools'       => 'read_only',
        ),
        'cloudflare_docs' => array(
            'name'        => 'Cloudflare Docs',
            'description' => lang('Searches Cloudflare\'s developer documentation.'),
            'url'         => 'https://docs.mcp.cloudflare.com/mcp',
            'auth'        => 'none',
            'token_url'   => '',
            'icon'        => 'bi-cloud',
            'alias'       => 'cloudflare',
            'tools'       => 'read_only',
        ),
        'huggingface' => array(
            'name'        => 'Hugging Face',
            'description' => lang('Searches models, datasets, Spaces and papers on Hugging Face.'),
            'url'         => 'https://huggingface.co/mcp',
            'auth'        => 'none',
            'token_url'   => '',
            'icon'        => 'bi-emoji-smile',
            'alias'       => 'huggingface',
            'tools'       => 'read_only',
        ),
        'linear' => array(
            'name'        => 'Linear',
            'description' => lang('Finds and updates issues, projects and comments in Linear.'),
            'url'         => 'https://mcp.linear.app/mcp',
            'auth'        => 'oauth',
            'token_url'   => '',
            'icon'        => 'bi-kanban',
            'alias'       => 'linear',
            'tools'       => 'read_only',
        ),
        'notion' => array(
            'name'        => 'Notion',
            'description' => lang('Searches and edits the pages and databases of a Notion workspace.'),
            'url'         => 'https://mcp.notion.com/mcp',
            'auth'        => 'oauth',
            'token_url'   => '',
            'icon'        => 'bi-journal-text',
            'alias'       => 'notion',
            'tools'       => 'read_only',
        ),
        'sentry' => array(
            'name'        => 'Sentry',
            'description' => lang('Looks into errors, issues and releases in Sentry.'),
            'url'         => 'https://mcp.sentry.dev/mcp',
            'auth'        => 'oauth',
            'token_url'   => '',
            'icon'        => 'bi-bug',
            'alias'       => 'sentry',
            'tools'       => 'read_only',
        ),
        'atlassian' => array(
            'name'        => 'Atlassian',
            'description' => lang('Jira issues and Confluence pages of an Atlassian site.'),
            'url'         => 'https://mcp.atlassian.com/v1/mcp',
            'auth'        => 'oauth',
            'token_url'   => '',
            'icon'        => 'bi-list-check',
            'alias'       => 'atlassian',
            'tools'       => 'read_only',
        ),
        'vercel' => array(
            'name'        => 'Vercel',
            'description' => lang('Projects, deployments and their logs on Vercel.'),
            'url'         => 'https://mcp.vercel.com',
            'auth'        => 'oauth',
            'token_url'   => '',
            'icon'        => 'bi-triangle-fill',
            'alias'       => 'vercel',
            'tools'       => 'read_only',
        ),
        'canva' => array(
            'name'        => 'Canva',
            'description' => lang('Finds, creates and edits designs in Canva.'),
            'url'         => 'https://mcp.canva.com/mcp',
            'auth'        => 'oauth',
            'token_url'   => '',
            'icon'        => 'bi-palette',
            'alias'       => 'canva',
            'tools'       => 'read_only',
        ),
        // GitHub's sign-in server registers no client on its own, so the
        // shared connection is a personal access token sent as Bearer.
        'github' => array(
            'name'        => 'GitHub',
            'description' => lang('Repositories, issues and pull requests on GitHub, with a personal access token.'),
            'url'         => 'https://api.githubcopilot.com/mcp/',
            'auth'        => 'bearer',
            'token_url'   => 'https://github.com/settings/personal-access-tokens/new',
            'icon'        => 'bi-github',
            'alias'       => 'github',
            'tools'       => 'read_only',
        ),
    );
}

/**
 * One ready-made connector.
 *
 * @param mixed $key
 * @return array|null
 */
function ws_mcp_catalogue_entry($key)
{
    if (!is_string($key) || ($key === '')) {
        return null;
    }

    $catalogue = ws_mcp_catalogue();

    return $catalogue[$key] ?? null;
}

/**
 * What a connector asks for, as its tile's badge says it.
 *
 * @return array auth => label
 */
function ws_mcp_catalogue_auth_labels()
{
    return array(
        'none'   => lang('No account needed'),
        'oauth'  => lang('Sign-in needed'),
        'bearer' => lang('Token needed'),
    );
}

/**
 * An address as two servers are compared by: scheme and host in lower case,
 * no default port, no trailing slash; the query counts.
 *
 * @param string $url
 * @return string
 */
function ws_mcp_url_key($url)
{
    $url = trim((string) $url);
    $parts = @parse_url($url);

    if (!is_array($parts) || !isset($parts['host']) || ($parts['host'] === '')) {
        return strtolower(rtrim($url, '/'));
    }

    $scheme = strtolower((string) ($parts['scheme'] ?? 'https'));
    $port = isset($parts['port']) ? (int) $parts['port'] : 0;

    if ((($scheme === 'https') && ($port === 443)) || (($scheme === 'http') && ($port === 80))) {
        $port = 0;
    }

    return $scheme . '://' . strtolower($parts['host']) . (($port > 0) ? ':' . $port : '')
        . rtrim((string) ($parts['path'] ?? ''), '/')
        . (isset($parts['query']) ? '?' . $parts['query'] : '');
}

/**
 * The connectors a site already has, whatever alias they were added under.
 *
 * @param array $servers rows with id, alias and url
 * @return array key => the server row
 */
function ws_mcp_catalogue_added($servers)
{
    $by_url = array();

    foreach ((array) $servers as $server) {
        $by_url[ws_mcp_url_key($server['url'] ?? '')] = $server;
    }

    $added = array();

    foreach (ws_mcp_catalogue() as $key => $entry) {
        $url = ws_mcp_url_key($entry['url']);

        if (isset($by_url[$url])) {
            $added[$key] = $by_url[$url];
        }
    }

    return $added;
}

/**
 * The ready-made connector a server's address is, compared as
 * ws_mcp_catalogue_added() compares them: ws_mcp_servers stores no key.
 *
 * @param mixed      $url
 * @param array|null $catalogue the entries to look in, ws_mcp_catalogue() when null
 * @return string the entry's key, '' when the address is none of them
 */
function ws_mcp_catalogue_entry_for_url($url, $catalogue = null)
{
    if (!is_string($url) || (trim($url) === '')) {
        return '';
    }

    $key = ws_mcp_url_key($url);

    foreach (($catalogue === null) ? ws_mcp_catalogue() : (array) $catalogue as $entry_key => $entry) {
        if (ws_mcp_url_key($entry['url'] ?? '') === $key) {
            return (string) $entry_key;
        }
    }

    return '';
}

/**
 * The one picture and icon an MCP server asked by its alias is drawn with,
 * wherever the server draws it: the letters of its alias in a colour seeded
 * by its id, and the icon of the ready-made connector it came from (the plug
 * for one added by its address). A deleted server keeps its id's colour
 * under the letters of "mcp".
 *
 * @param array|null $server    a ws_mcp_servers row (id, alias, url), null when deleted
 * @param int        $server_id the id when the row is gone
 * @param array|null $catalogue the entries to look in, ws_mcp_catalogue() when null
 * @return array avatar, icon, initials, seed, catalogue (the entry's key or '')
 */
function ws_mcp_agent_identity($server, $server_id = 0, $catalogue = null)
{
    $id = is_array($server) ? (int) ($server['id'] ?? 0) : (int) $server_id;
    $alias = is_array($server) ? trim((string) ($server['alias'] ?? '')) : '';
    $entry_key = is_array($server) ? ws_mcp_catalogue_entry_for_url($server['url'] ?? '', $catalogue) : '';
    $entries = ($catalogue === null) ? ws_mcp_catalogue() : (array) $catalogue;
    $icon = ($entry_key !== '') ? (string) ($entries[$entry_key]['icon'] ?? '') : '';

    // The icon goes into a class attribute: only a Bootstrap Icons name.
    if (!preg_match('/^bi-[a-z0-9-]+$/', $icon)) {
        $icon = 'bi-plug';
    }

    $initials = function_exists('pg_initials') ? pg_initials(($alias !== '') ? $alias : 'mcp', '') : 'M';
    $seed = 'mcp' . $id;

    return array(
        'avatar'    => function_exists('pg_initials_avatar_url')
            ? pg_initials_avatar_url($initials, 'contact', $seed)
            : ws_agent_face(array())['avatar'],
        'icon'      => $icon,
        'initials'  => $initials,
        'tone'      => function_exists('pg_avatar_tone') ? pg_avatar_tone($initials, $seed) : 0,
        'seed'      => $seed,
        'catalogue' => $entry_key,
    );
}

/**
 * The face of an MCP server: the hexagon of an agent without a picture for
 * one that answers on its own (mcp_agent.php), else the picture, letters
 * and tone of its identity (ws_mcp_agent_identity()). Pure.
 *
 * @param array $identity
 * @param bool  $agent
 * @return array avatar, and avatar_kind, or initials and tone
 */
function ws_mcp_agent_face($identity, $agent = false)
{
    if ($agent) {
        return ws_agent_face(array());
    }

    return array(
        'avatar'   => (string) ($identity['avatar'] ?? ''),
        'initials' => (string) ($identity['initials'] ?? ''),
        'tone'     => (int) ($identity['tone'] ?? 0),
    );
}

/**
 * ws_mcp_agent_identity() for a server by id, also one deleted since.
 *
 * @param int $server_id
 * @return array as ws_mcp_agent_identity()
 */
function ws_mcp_agent_identity_for_id($server_id)
{
    $server = function_exists('ws_mcp_server') ? ws_mcp_server((int) $server_id) : null;

    return ws_mcp_agent_identity($server, (int) $server_id);
}

/**
 * The alias a host suggests: the name it is registered under (linear for
 * mcp.linear.app, example for shop.example.com.tr), shaped as an alias may
 * be. A reserved or too short name gets -mcp; a host with no name, server.
 *
 * @param string $host
 * @return string
 */
function ws_mcp_alias_from_host($host)
{
    $host = strtolower(trim((string) $host, " \t\n\r\0\x0B."));

    if (($host === '') || (filter_var(trim($host, '[]'), FILTER_VALIDATE_IP) !== false)) {
        return 'server';
    }

    $labels = explode('.', $host);

    if (count($labels) > 1) {
        $top = array_pop($labels);

        // A country's second level (co.uk, com.tr) is not the name.
        if ((strlen($top) === 2) && (count($labels) > 1)
            && in_array(end($labels), array('co', 'com', 'net', 'org', 'gov', 'edu', 'ac', 'gen', 'web', 'biz', 'info', 'name', 'ltd', 'plc', 'tv', 'me'), true)) {
            array_pop($labels);
        }
    }

    $alias = preg_replace('/[^a-z0-9_-]/', '', (string) end($labels));
    $alias = rtrim(substr(ltrim((string) $alias, '0123456789_-'), 0, 32), '_-');

    if ($alias === '') {
        return 'server';
    }

    if (ws_mcp_alias_shape_problem($alias) !== '') {
        $alias = substr($alias, 0, 28) . '-mcp';
    }

    return (ws_mcp_alias_shape_problem($alias) === '') ? $alias : 'server';
}

/**
 * An alias nobody has yet: the one given, else the same with 2, 3, ... after
 * it. When none is free the one given comes back, and the save says why.
 *
 * @param string $alias
 * @return string
 */
function ws_mcp_alias_free($alias)
{
    $alias = ws_mcp_alias_clean($alias);

    if (ws_mcp_alias_problem($alias) === '') {
        return $alias;
    }

    for ($n = 2; $n <= 9; $n++) {
        $candidate = substr($alias, 0, 31) . $n;

        if (ws_mcp_alias_problem($candidate) === '') {
            return $candidate;
        }
    }

    return $alias;
}

/**
 * The sign-in an address's answer calls for: none when it answered without a
 * credential; oauth when it refused with 401 and the service registers the
 * site on its own (ws_mcp_oauth_registration()); bearer for any other
 * refusal, a token being what such a service gives; '' when no MCP server
 * answered.
 *
 * @param bool       $answered the handshake and the tool list worked
 * @param int        $status   the HTTP status of the refusal
 * @param array|null $found    pg_mcp_client_discover_auth(), on a 401
 * @param bool       $https    the site's own address is https
 * @return string none | oauth | bearer | ''
 */
function ws_mcp_probe_kind($answered, $status, $found, $https)
{
    if ($answered) {
        return 'none';
    }

    if (((int) $status !== 401) && ((int) $status !== 403)) {
        return '';
    }

    if (is_array($found) && !empty($found['ok']) && (ws_mcp_oauth_registration($found, '', (bool) $https) !== '')) {
        return 'oauth';
    }

    return 'bearer';
}

/**
 * Can an address be asked how it signs in: an https address, and the site
 * can send? Sends nothing.
 *
 * @param string $url
 * @param bool   $stand_in the network is a stand-in (the tests)
 * @return string the problem, '' when it can
 */
function ws_mcp_probe_check($url, $stand_in = false)
{
    if (!pg_mcp_client_url_is_valid(trim((string) $url))) {
        return lang('The address must be an https address, without a user name, a password or a # part.');
    }

    if (!$stand_in && !function_exists('curl_init')) {
        return lang('This server cannot make outgoing HTTPS requests (cURL is missing).');
    }

    return '';
}

/**
 * Asks an address how it signs in, without a credential: an initialize and
 * the tool list, and on a 401 the OAuth challenge and the service's sign-in
 * metadata. Nothing is registered or saved.
 *
 * @param string        $url
 * @param callable|null $fetch a stand-in for the network, (method, url, body,
 *                             headers) answering like api_http_request(); the
 *                             tests pass one
 * @param bool|null     $https the site's own address is https (null: as
 *                             URL_SCHEME says)
 * @return array ok, kind (none, oauth, bearer or ''), tools, reads (tools
 *               marked as reading only), name, alias (from the host), host,
 *               error, oauth_manual (a sign-in that needs an application of
 *               its own was found)
 */
function ws_mcp_probe($url, $fetch = null, $https = null)
{
    $url = trim((string) $url);
    $host = ws_mcp_host($url);
    $alias = ws_mcp_alias_from_host((string) parse_url($url, PHP_URL_HOST));
    $out = array('ok' => false, 'kind' => '', 'tools' => 0, 'reads' => 0, 'name' => ucfirst($alias), 'alias' => $alias, 'host' => $host, 'error' => '', 'oauth_manual' => false);
    $https = ($https === null) ? (defined('URL_SCHEME') && (URL_SCHEME === 'https://')) : (bool) $https;

    $out['error'] = ws_mcp_probe_check($url, is_callable($fetch));

    if ($out['error'] !== '') {
        return $out;
    }

    $conn = pg_mcp_client_connection($url, array(), '', '', WS_MCP_SCREEN_TIMEOUT);

    if (is_callable($fetch)) {
        $conn['transport'] = function ($to, $body, $headers, $seconds, $max_body) use ($fetch) {
            return call_user_func($fetch, 'POST', $to, $body, $headers);
        };
    }

    $open = pg_mcp_client_negotiate($conn);
    $status = (int) $open['status'];
    $error = (string) $open['error'];
    $answered = false;

    if ($open['ok']) {
        $list = pg_mcp_client_list_tools($conn);
        $status = (int) $list['status'];
        $error = (string) $list['error'];

        if ($list['ok']) {
            $answered = true;
            $out['tools'] = count($list['tools']);

            foreach ($list['tools'] as $tool) {
                if (ws_mcp_tool_can_run($tool) === 'read') {
                    $out['reads']++;
                }
            }

            $named = trim((string) ($open['server']['title'] ?? ''));
            $named = ($named !== '') ? $named : trim((string) ($open['server']['name'] ?? ''));

            if ($named !== '') {
                $out['name'] = mb_substr(preg_replace('/\s+/u', ' ', $named), 0, 100);
            }
        }
    }

    $found = null;

    if (!$answered && ($status === 401)) {
        $found = pg_mcp_client_discover_auth($url, $fetch, WS_MCP_SCREEN_TIMEOUT);
    }

    $out['kind'] = ws_mcp_probe_kind($answered, $status, $found, $https);
    $out['ok'] = ($out['kind'] !== '');
    $out['oauth_manual'] = ($out['kind'] === 'bearer') && is_array($found) && !empty($found['ok']);
    $out['error'] = $out['ok'] ? '' : (($error !== '') ? $error : pg_mcp_client_status_text($status));

    return $out;
}

/**
 * What the probe found, in a sentence for the administrator.
 *
 * @param array $probe ws_mcp_probe()
 * @return string
 */
function ws_mcp_probe_text($probe)
{
    $host = (string) ($probe['host'] ?? '');

    switch ((string) ($probe['kind'] ?? '')) {
        case 'none':
            if ((int) $probe['tools'] === 0) {
                return lang(array('string' => '{var:1} answers without an account, but lists no tools.', 'vars' => $host));
            }

            if ((int) $probe['reads'] > 0) {
                return lang(array('string' => '{var:1} answers without an account and has {var:2} tool{suffix:2}; the ones it marks as reading only ({var:3}) are turned on when it is added.', 'vars' => array($host, (int) $probe['tools'], (int) $probe['reads']), 'suffix' => array('', ((int) $probe['tools'] === 1) ? '' : 's')));
            }

            return lang(array('string' => '{var:1} answers without an account and has {var:2} tool{suffix:2}. It does not say which of them only read, so turn on the ones you trust after adding it.', 'vars' => array($host, (int) $probe['tools']), 'suffix' => array('', ((int) $probe['tools'] === 1) ? '' : 's')));

        case 'oauth':
            return lang(array('string' => '{var:1} asks for a sign-in and registers the site on its own: add it, then sign in to the service on its own page.', 'vars' => $host));

        case 'bearer':
            return !empty($probe['oauth_manual'])
                ? lang(array('string' => '{var:1} asks for a credential. Paste an access token the service gives you; or sign in with an application of your own, under More settings.', 'vars' => $host))
                : lang(array('string' => '{var:1} asks for a credential: paste an access token (API key) the service gives you.', 'vars' => $host));
    }

    return lang(array('string' => 'No MCP server answered at that address: {var:1}', 'vars' => (string) ($probe['error'] ?? '')));
}

/**
 * The colour of the probe's sentence: success, info or danger.
 *
 * @param array $probe ws_mcp_probe()
 * @return string
 */
function ws_mcp_probe_state($probe)
{
    if ((string) ($probe['kind'] ?? '') === 'none') {
        return 'success';
    }

    return in_array((string) ($probe['kind'] ?? ''), array('oauth', 'bearer'), true) ? 'info' : 'danger';
}

/**
 * The server a site already has at an address.
 *
 * @param string $url
 * @return array|null
 */
function ws_mcp_server_at($url)
{
    $key = ws_mcp_url_key($url);

    foreach (ws_mcp_servers() as $server) {
        if (ws_mcp_url_key($server['url']) === $key) {
            return $server;
        }
    }

    return null;
}

/**
 * An address checked for the settings screen and the API: the server the
 * site already has there, else what ws_mcp_probe() found, with its sentence
 * and colour.
 *
 * @param string $url
 * @return array probe (ws_mcp_probe(), or kind '' with the alias and name
 *               of the server already there), state, text, server (the one
 *               already there, or null)
 */
function ws_mcp_probe_address($url)
{
    $existing = ($url !== '') ? ws_mcp_server_at($url) : null;

    if ($existing) {
        return array(
            'probe'  => array('ok' => false, 'kind' => '', 'alias' => (string) $existing['alias'], 'name' => (string) $existing['name']),
            'state'  => 'info',
            'text'   => lang(array('string' => 'This address is already added as @{var:1}.', 'vars' => $existing['alias'])),
            'server' => $existing,
        );
    }

    $probe = ws_mcp_probe($url);

    return array('probe' => $probe, 'state' => ws_mcp_probe_state($probe), 'text' => ws_mcp_probe_text($probe), 'server' => null);
}

/* ---------------------------------------------------------------------------
   The settings screen
   --------------------------------------------------------------------------- */

/**
 * A ready-made connector added (mcp_catalogue_add), or an address asked how
 * it signs in (mcp_probe). Called by ws_mcp_settings_post() for an
 * administrator.
 *
 * A connector without an account is saved and its tools read at once; one
 * people sign in to is saved and the administrator sent to the service's
 * sign-in; one that takes a token opens the add form filled, at the token.
 *
 * @param array    $viewer
 * @param string   $action mcp_catalogue_add | mcp_probe
 * @param liveform $liveform
 * @param string   $username
 * @param array|null $input the form's fields (null: what was posted)
 * @return string the anchor to go back to
 */
function ws_mcp_catalogue_post($viewer, $action, $liveform, $username, $input = null)
{
    $post = is_array($input) ? $input : $_POST;

    if ($action === 'mcp_probe') {
        $url = trim(mb_substr(is_scalar($post['mcp_url'] ?? '') ? (string) $post['mcp_url'] : '', 0, 500));
        $found = ws_mcp_probe_address($url);
        $probe = $found['probe'];
        $state = $found['state'];
        $text = $found['text'];

        $liveform->assign_field_value('mcp_kept_for', 'probe');
        $liveform->assign_field_value('mcp_url', $url);
        $liveform->assign_field_value('mcp_auth', (string) $probe['kind']);

        // A name typed before the check stays; the server's own fills an
        // empty one.
        foreach (array('mcp_alias' => ($probe['kind'] !== '') ? ws_mcp_alias_free($probe['alias']) : '', 'mcp_name' => ($probe['kind'] !== '') ? (string) $probe['name'] : '') as $field => $own) {
            $typed = trim(is_scalar($post[$field] ?? '') ? (string) ($post[$field] ?? '') : '');
            $liveform->assign_field_value($field, ($typed !== '') ? mb_substr($typed, 0, 100) : $own);
        }

        $liveform->assign_field_value('mcp_probe_state', $state);
        $liveform->assign_field_value('mcp_probe_text', $text);

        return '#ws-mcp-custom';
    }

    $key = is_scalar($post['mcp_catalogue'] ?? '') ? (string) $post['mcp_catalogue'] : '';
    $entry = ws_mcp_catalogue_entry($key);

    if (!$entry) {
        $liveform->add_error(lang('That connector could not be found.'));
        return '#ws-mcp-catalogue';
    }

    $added = ws_mcp_catalogue_added(ws_mcp_servers());

    if (isset($added[$key])) {
        $liveform->add_notice(lang(array('string' => '{var:1} is already added as @{var:2}.', 'vars' => array(h($entry['name']), h($added[$key]['alias'])))));
        return '#ws-mcp-' . (int) $added[$key]['id'];
    }

    $input = array(
        'mcp_alias'     => ws_mcp_alias_free($entry['alias']),
        'mcp_name'      => $entry['name'],
        'mcp_url'       => $entry['url'],
        'mcp_auth'      => $entry['auth'],
        'mcp_catalogue' => $key,
    );

    // A token is the administrator's to make: the add form opens filled,
    // with the link to the page where it is made.
    if ($entry['auth'] === 'bearer') {
        ws_mcp_settings_keep($liveform, null, '', $input);
        return '#ws-mcp-new';
    }

    return ws_mcp_settings_save($viewer, null, $liveform, $username, $input);
}

/**
 * The ready-made connectors as tiles, each with its Add button, or Already
 * added with a link to the server that is it.
 *
 * @param string      $self_url
 * @param array       $servers
 * @param string|null $form the Site Settings form's id: Add is a named
 *                          button of it (ws_mcp_catalogue_add, value the key)
 * @return string
 */
function ws_mcp_settings_catalogue($self_url, $servers, $form = null)
{
    $added = ws_mcp_catalogue_added($servers);
    $labels = ws_mcp_catalogue_auth_labels();
    $badges = array(
        'none'   => 'pg-tone-teal',
        'oauth'  => 'pg-tone-blue',
        'bearer' => 'pg-tone-amber',
    );
    $hints = array(
        'none'   => lang('Adds it and reads its tools at once.'),
        'oauth'  => lang('Adds it and opens the service\'s page to sign in.'),
        'bearer' => lang('Opens the form to paste a token.'),
    );
    $tiles = '';

    foreach (ws_mcp_catalogue() as $key => $entry) {
        $server = $added[$key] ?? null;

        if ($server && ($form !== null)) {
            $action = '<span class="pg-pill pg-tone-teal text-nowrap"><i class="bi bi-check2" aria-hidden="true"></i>' . h(lang('Already added')) . '</span>';
            $alias = (string) $server['alias'];
        } elseif ($server) {
            $action = '<a class="pg-button pg-button-ghost pg-button-sm text-nowrap" href="#ws-mcp-' . (int) $server['id'] . '"><i class="bi bi-check2" aria-hidden="true"></i>' . h(lang('Already added')) . '</a>';
            $alias = (string) $server['alias'];
        } elseif ($form !== null) {
            $action = '<button type="submit" name="ws_mcp_catalogue_add" value="' . h($key) . '" form="' . h($form) . '" class="pg-button pg-button-quiet pg-button-sm text-nowrap" title="' . h($hints[$entry['auth']]) . '" aria-label="' . h(lang('Add') . ' ' . $entry['name']) . '"><i class="bi bi-plus-lg" aria-hidden="true"></i>' . h(lang('Add')) . '</button>';
            $alias = $entry['alias'];
        } else {
            $action = '
                <form method="post" action="' . h($self_url) . '" class="m-0">
                    ' . get_token_field() . '
                    <input type="hidden" name="ws_action" value="mcp_catalogue_add">
                    <input type="hidden" name="mcp_catalogue" value="' . h($key) . '">
                    <button type="submit" class="pg-button pg-button-quiet pg-button-sm text-nowrap" title="' . h($hints[$entry['auth']]) . '" aria-label="' . h(lang('Add') . ' ' . $entry['name']) . '"><i class="bi bi-plus-lg" aria-hidden="true"></i>' . h(lang('Add')) . '</button>
                </form>';
            $alias = $entry['alias'];
        }

        $tiles .= '
            <div class="sm:col-6' . (($form === null) ? ' xl:col-4' : '') . '">
                <div class="pg-card-inner p-3 h-100" id="ws-mcp-catalogue-' . h($key) . '">
                    <div class="d-flex align-items-center gap-3">
                        <i class="bi ' . h($entry['icon']) . ' fs-lg lh-1" aria-hidden="true"></i>
                        <div class="pg-list-row-title ws-grow text-truncate">' . h($entry['name']) . '</div>
                        ' . $action . '
                    </div>
                    <div class="mt-1"><span class="pg-pill ' . $badges[$entry['auth']] . '">' . h($labels[$entry['auth']]) . '</span> <span class="pg-text-meta">@' . h($alias) . '</span></div>
                    <div class="pg-text-meta mt-1">' . h($entry['description']) . '</div>
                </div>
            </div>';
    }

    return '
        <section class="mb-7" id="ws-mcp-catalogue" aria-labelledby="ws-mcp-catalogue-title">
            <h4 class="pg-group-label" id="ws-mcp-catalogue-title">' . h(lang('Ready-made connectors')) . '</h4>
            <p class="pg-text-2 fg-secondary mb-3">' . h(lang('Add one with a click. A connector without an account works at once; one you sign in to opens the service\'s page first; a token is pasted into the form.')) . '</p>
            <div class="row g-3">' . $tiles . '</div>
        </section>';
}

/**
 * "Add a custom connector": the address alone, checked first; then what the
 * check found and the short form that adds it. The whole form stays behind
 * More settings.
 *
 * @param string $self_url
 * @param array  $kept      ws_mcp_settings_kept()
 * @param string $full_form the whole add form (ws_mcp_settings_form())
 * @param string|null $form the Site Settings form's id: no form of its own,
 *                          Check the address is ws_mcp_probe (value check,
 *                          field ws_mcp[check][url]), the short form's Add
 *                          ws_mcp_save (value probe, fields ws_mcp[probe][...])
 * @return string
 */
function ws_mcp_settings_custom($self_url, $kept, $full_form, $form = null)
{
    $dialog = ($form !== null);
    $required = $dialog ? '' : ' required';
    $name = function ($field, $key) use ($form) {
        return ws_mcp_settings_name($field, $key, $form);
    };

    $probed = ($kept['for'] === 'probe');
    $values = $probed ? $kept['values'] : array();
    $kind = (string) ($values['mcp_auth'] ?? '');
    $open = ($kept['for'] === 'new');
    $result = '';

    if ($probed) {
        $state = in_array($kept['state'], array('success', 'info', 'danger'), true) ? $kept['state'] : 'info';
        $result = '<div class="alert theme-' . $state . ' small py-3 mt-3 mb-3" role="status">' . h($kept['text']) . '</div>';

        if (in_array($kind, array('none', 'oauth', 'bearer'), true)) {
            $result .= '
                ' . ($dialog ? '<div class="d-flex flex-wrap align-items-end gap-3" data-ws-mcp-form>' : '<form method="post" action="' . h($self_url) . '" class="d-flex flex-wrap align-items-end gap-3" data-ws-mcp-form>
                    ' . get_token_field() . '
                    <input type="hidden" name="ws_action" value="mcp_save">
                    <input type="hidden" name="mcp_id" value="0">') . '
                    <input type="hidden" ' . $name('url', 'probe') . ' value="' . h($values['mcp_url'] ?? '') . '">
                    <input type="hidden" ' . $name('name', 'probe') . ' value="' . h($values['mcp_name'] ?? '') . '">
                    <input type="hidden" ' . $name('auth', 'probe') . ' value="' . h($kind) . '">
                    <div>
                        <label class="pg-field-label" for="ws_mcp_probe_alias">' . h(lang('Alias')) . '</label>
                        <label class="pg-input pg-input-sm">
                            <span class="pg-text-meta" aria-hidden="true">@</span>
                            <input type="text" ' . $name('alias', 'probe') . ' id="ws_mcp_probe_alias" value="' . h($values['mcp_alias'] ?? '') . '" maxlength="32" pattern="[A-Za-z][A-Za-z0-9_\-]{1,31}"' . $required . ' autocomplete="off">
                        </label>
                    </div>
                    ' . (($kind === 'bearer') ? '
                    <div class="ws-grow">
                        <label class="pg-field-label" for="ws_mcp_probe_token">' . h(lang('Access token')) . '</label>
                        <input class="pg-input pg-input-sm" type="password" ' . $name('token', 'probe') . ' id="ws_mcp_probe_token"' . $required . ' autocomplete="new-password"' . ($dialog ? '' : ' autofocus') . '>
                    </div>' : '') . '
                    <button type="submit"' . ($dialog ? ' name="ws_mcp_save" value="probe" form="' . h($form) . '"' : '') . ' class="pg-button pg-button-fill pg-button-sm">' . h(($kind === 'oauth') ? lang('Add and sign in') : lang('Add')) . '</button>
                ' . ($dialog ? '</div>' : '</form>');
        }
    }

    return '
        <section class="mb-7" id="ws-mcp-custom" aria-labelledby="ws-mcp-custom-title">
            <h4 class="pg-group-label" id="ws-mcp-custom-title">' . h(lang('Add a custom connector')) . '</h4>
            ' . ($dialog ? '<div class="d-flex flex-wrap align-items-center gap-3">' : '<form method="post" action="' . h($self_url) . '" class="d-flex flex-wrap align-items-center gap-3">
                ' . get_token_field() . '
                <input type="hidden" name="ws_action" value="mcp_probe">') . '
                <label class="visually-hidden" for="ws_mcp_probe_url">' . h(lang('Server address')) . '</label>
                <input class="pg-input pg-input-sm w-auto flex-grow-1" type="url" ' . $name('url', 'check') . ' id="ws_mcp_probe_url" value="' . h($probed ? ($values['mcp_url'] ?? '') : '') . '" maxlength="500" placeholder="https://"' . $required . ' autocomplete="off">
                <button type="submit"' . ($dialog ? ' name="ws_mcp_probe" value="check" form="' . h($form) . '"' : '') . ' class="pg-button pg-button-' . ($probed ? 'quiet' : 'fill') . ' pg-button-sm text-nowrap"><i class="bi bi-search" aria-hidden="true"></i>' . h(lang('Check the address')) . '</button>
                <button type="button" class="pg-button pg-button-ghost pg-button-sm text-nowrap" data-bs-toggle="collapse" data-bs-target="#ws-mcp-new" aria-controls="ws-mcp-new" aria-expanded="' . ($open ? 'true' : 'false') . '"><i class="bi bi-sliders" aria-hidden="true"></i>' . h(lang('More settings')) . '</button>
            ' . ($dialog ? '</div>' : '</form>') . '
            <div class="pg-field-help">' . h(lang('Only the address is needed: it is checked first, and how the site signs in is chosen from the answer. Servers that run on a computer (npx, stdio) cannot be reached from a website.')) . '</div>
            ' . $result . '
            <div class="collapse mt-3' . ($open ? ' show' : '') . '" id="ws-mcp-new">' . $full_form . '</div>
        </section>';
}

/* ---------------------------------------------------------------------------
   A connector's page on Connections
   --------------------------------------------------------------------------- */

/**
 * "Connection details" of a ready-made connector's page on Connections
 * (connections.php?service=mcp_<key>), for the Workspace's administrator:
 * the server added from it with its state, Connect or Disconnect for a
 * sign-in, and its address and sign-in in the server's form; with none
 * added, Add (mcp_catalogue_add), or the form filled from the connector
 * after Add asked for a token or a check refused what was typed. The forms
 * post ws_action to $self_url, which carries the page's service.
 *
 * @param string     $key      the catalogue key
 * @param array|null $server   the server added from it (ws_mcp_catalogue_added())
 * @param array      $kept     ws_mcp_settings_kept()
 * @param string     $self_url the page's address
 * @return string HTML, '' for an unknown connector
 */
function ws_mcp_connection_card_html($key, $server, $kept, $self_url)
{
    $entry = ws_mcp_catalogue_entry($key);

    if (!$entry) {
        return '';
    }

    $body = '';

    if ($server) {
        $id = (int) $server['id'];
        $badge = ws_mcp_settings_state_badge(ws_mcp_server_state($server)['state']);
        $account = ($server['auth_kind'] === 'oauth') ? ws_mcp_site_account($server) : null;
        $connected = $account && ($account['status'] === 'active');
        $sign_in = '';

        if (($server['auth_kind'] === 'oauth') && !$connected) {
            $sign_in = ws_mcp_settings_button($self_url, null, 'mcp_connect', $id, 'pg-button pg-button-quiet pg-button-sm',
                '<i class="bi bi-box-arrow-in-right" aria-hidden="true"></i>' . h($account ? lang('Connect again') : lang('Connect')));
        } elseif ($account) {
            $sign_in = ws_mcp_settings_button($self_url, null, 'mcp_disconnect', $id, 'pg-button pg-button-ghost pg-button-sm',
                '<i class="bi bi-x-circle" aria-hidden="true"></i>' . h(lang('Disconnect')), '',
                lang('End the site\'s connection to this server? Its tools cannot be used until it is connected again.'));
        }

        $typed = ($kept['for'] === (string) $id) ? $kept['values'] : array();
        $body = '
            <div class="d-flex flex-wrap align-items-center gap-3 mb-4">
                <strong class="pg-list-row-title">@' . h($server['alias']) . '</strong>
                <span class="pg-text-meta ws-grow">' . h(ws_mcp_host($server['url'])) . '</span>
                <span class="pg-pill ' . h($badge[0]) . '">' . h($badge[1]) . '</span>
                ' . $sign_in . '
            </div>
            ' . (($server['last_error'] !== '') ? '<div class="alert theme-danger small py-3">' . h($server['last_error']) . '</div>' : '') . '
            ' . ws_mcp_settings_form($self_url, $server, true, $typed, $typed ? $kept['problem'] : '');
    } elseif (($kept['for'] === 'new') && ($kept['catalogue'] === $key)) {
        $body = ws_mcp_settings_form($self_url, null, true, $kept['values'], $kept['problem'], $key);
    } else {
        $labels = ws_mcp_catalogue_auth_labels();
        $body = '
            <p class="pg-text-2 mb-1">' . h(lang('Not added yet.')) . ' ' . h($labels[$entry['auth']] ?? '') . '</p>
            <p class="pg-text-meta mb-4">' . h($entry['url']) . '</p>
            <form method="post" action="' . h($self_url) . '">
                ' . get_token_field() . '
                <input type="hidden" name="ws_action" value="mcp_catalogue_add">
                <input type="hidden" name="mcp_catalogue" value="' . h($key) . '">
                <button type="submit" class="pg-button pg-button-fill pg-button-sm"><i class="bi bi-plus-lg" aria-hidden="true"></i>' . h(lang('Add')) . '</button>
            </form>';
    }

    return '
        <section class="pg-card p-5 mb-6" id="connections-details" aria-labelledby="connections-page-details">
            <h2 class="pg-title-section mb-1" id="connections-page-details">' . h(lang('Connection details')) . '</h2>
            <p class="pg-card-sub mb-4">' . h(lang(array('string' => 'The address of {var:1}\'s MCP server and how the site signs in to it. Its tools are turned on under Site Settings › Assistants and agents › MCP servers.', 'vars' => $entry['name']))) . '</p>
            ' . $body . '
        </section>' . ws_mcp_settings_script(false);
}

/**
 * Where a ready-made connector is set up on Connections: its own page
 * (registry row mcp_<key>), returning to the MCP servers card, or the
 * list's MCP connectors for ''. Pure.
 *
 * @param string $key a catalogue key, '' for the list
 * @return string a panel path
 */
function ws_mcp_connections_url($key)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/connections_screen.php');

    $key = (string) $key;

    return ($key !== '') ? pg_connections_lead_url('mcp_' . $key, 'workspace_assistants', 'pgset-ws-mcp') : 'connections.php#connections-group-mcp';
}

/**
 * The line of Site Settings' MCP servers row that leads to Connections,
 * where the ready-made connectors are added and their address and sign-in
 * kept: one sentence and the link.
 *
 * @param string $key      a catalogue key for one connector's page, '' for the list
 * @param string $sentence what is found there
 * @return string HTML
 */
function ws_mcp_connections_line_html($key, $sentence)
{
    return '
        <p class="pg-text-meta d-flex flex-wrap align-items-center gap-2 mb-4" data-ws-mcp-connections>
            <span>' . h($sentence) . '</span>
            <a class="pg-button pg-button-ghost pg-button-sm" href="' . h(ws_mcp_connections_url($key)) . '">' . h(($key !== '') ? lang('Manage in Connections') : lang('Open in Connections')) . ' <i class="bi bi-arrow-right" aria-hidden="true"></i></a>
        </p>';
}
