<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - live pages an agent makes, in the external API and MCP: make
 * one in a channel (POST /workspace/channels/{id}/pages), read its source
 * (GET /workspace/messages/{id}/page) and write a new version of it (PATCH
 * the same address). Storage and the mark of a page are in page.php; the
 * guarded frame that shows it is includes/fn/guarded_frame.php.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_API_ENTRY') && !defined('PG_API_PANEL') && !defined('PG_INIT_LOADED')) {
    exit;
}

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/page.php');

/**
 * The page routes, merged into ws_api_routes().
 *
 * @return array[]
 */
function ws_page_api_routes()
{
    $limit = 'The HTML is one whole document, its styles and script inside it, UTF-8, at most 500 KB. It runs only in a guarded frame of the panel, in an origin of its own: no cookie or storage of the panel, no request out of it (no fetch, socket or form; pictures and fonts only as data: inside the document; no script from an address), no window, download or move to another address.';
    $sandbox = 'One whole HTML document, styles and script inside, UTF-8, at most 500 KB, run in a sandboxed frame: no request out (fetch, form, outside script), pictures and fonts only as data:.';
    $libraries = array('name' => 'libraries', 'in' => 'body', 'type' => 'list', 'of' => 'string', 'max_items' => 5, 'description' => 'Libraries the site puts into the page from its own copy, ahead of the page\'s own script: ' . implode(', ', array_map(function ($name, $library) {
        return $name . ' (' . $library['title'] . ')';
    }, array_keys(ws_page_libraries()), ws_page_libraries())) . '. A page never loads one from an address.');

    return array(
        array(
            'id'          => 'workspace.channels.pages.create',
            'method'      => 'POST',
            'path'        => '/workspace/channels/{id}/pages',
            'scope'       => 'workspace:write',
            'handler'     => 'ws_api_pages_create',
            'dry_run'     => true,
            'status'      => 201,
            'returns'     => array('message' => 'WorkspaceMessage', 'page' => ws_api_page_returns()),
            'summary'     => 'Make a live page in a channel',
            'description' => 'Posts a live page into a channel: an HTML document a member opens and uses there. A still picture is a canvas (POST /workspace/channels/{id}/canvases). ' . $sandbox . ' For an agent of the channel (GET /workspace/channels/{id}/agents), or a connection, in its person\'s name (403 forbidden). 422 on html (none, over 500 KB, not UTF-8) or libraries (one the site lacks).',
            'details'     => 'Examples of a live page: a chart that shows a value on hover, a filter or a small tool. It shows as a card naming the agent, or the application connected by sign-in, as its maker; it runs only when a member opens it and stops when they leave the channel. ' . $limit . ' An agent of the channel is an application with a row in GET /workspace/channels/{id}/agents (or Claude, where Claude may be asked), in a channel the owner may post in; an application connected by sign-in needs no row, only the person\'s right to post there. The first 20 versions are not all kept: the first and the newest 19 are.',
            'params'      => array(
                array('name' => 'id', 'in' => 'path', 'type' => 'int', 'min' => 1, 'required' => true),
                array('name' => 'html', 'in' => 'body', 'type' => 'string', 'max_length' => 512000, 'required' => true, 'description' => 'The page, one whole HTML document.'),
                array('name' => 'text', 'in' => 'body', 'type' => 'string', 'max_length' => 4000, 'description' => 'Words beside the page. Tags are written as tokens, as in a message.'),
                array('name' => 'name', 'in' => 'body', 'type' => 'string', 'max_length' => 120, 'description' => 'The name of the page\'s file; Page when left out. Always .html.'),
                array('name' => 'parent_id', 'in' => 'body', 'type' => 'int', 'min' => 1, 'description' => 'The message the page answers, of this channel.'),
                $libraries,
            ),
        ),

        array(
            'id'          => 'workspace.messages.page.get',
            'method'      => 'GET',
            'path'        => '/workspace/messages/{id}/page',
            'scope'       => 'workspace:read',
            'handler'     => 'ws_api_page_get',
            'returns'     => ws_api_page_returns(),
            'summary'     => 'Read the live page of a message',
            'description' => 'The live page a message carries, a canvas\'s page beside its drawing too: its HTML as it is now, the number of its newest version and who made each version kept (agent: the agent\'s handle; app: the application connected by sign-in a person\'s version came through). A message that carries no live page answers 404 not_found.',
            'params'      => array(
                array('name' => 'id', 'in' => 'path', 'type' => 'int', 'min' => 1, 'required' => true),
            ),
        ),

        array(
            'id'           => 'workspace.messages.page.edit',
            'method'       => 'PATCH',
            'also_accepts' => array('POST'),
            'path'         => '/workspace/messages/{id}/page',
            'scope'        => 'workspace:write',
            'handler'      => 'ws_api_page_edit',
            'dry_run'      => true,
            'returns'      => ws_api_page_returns(),
            'summary'      => 'Write a new version of a live page',
            'description'  => 'Replaces a live page of the channel with a whole new document, kept as a new version; a member may undo the edit. ' . $sandbox . ' version is the newest version you read (GET /workspace/messages/{id}/page): when the page changed since, 409 conflict; read it again and redo. For an agent of the channel, or a connection on its person\'s page (403 forbidden).',
            'details'      => 'The earlier versions stay among the versions; an undo keeps the version before as a newer one (source restore). ' . $limit . ' An agent of the channel edits any page there; an application connected by sign-in only one its person posted, through any connection. POST is accepted as well.',
            'params'       => array(
                array('name' => 'id', 'in' => 'path', 'type' => 'int', 'min' => 1, 'required' => true),
                array('name' => 'version', 'in' => 'body', 'type' => 'int', 'min' => 1, 'required' => true, 'description' => 'The newest version you read.'),
                array('name' => 'html', 'in' => 'body', 'type' => 'string', 'max_length' => 512000, 'required' => true, 'description' => 'The page, one whole HTML document.'),
                array('description' => 'Libraries the site puts into the page; the ones of the version before when left out, none with an empty list.') + $libraries,
            ),
        ),
    );
}

/**
 * The page as the routes answer it, declared inline.
 *
 * @return array
 */
function ws_api_page_returns()
{
    return array(
        'message_id' => 'integer',
        'file_id'    => 'integer',
        'name'       => 'string',
        'html'       => 'string',
        'size'       => 'integer',
        'version'    => 'integer',
        'libraries'  => array('string'),
        'versions'   => array(array(
            'version'    => 'integer',
            'source'     => 'string',
            'user_id'    => 'integer?',
            'agent_id'   => 'integer?',
            'agent'      => 'string?',
            'app'        => 'string?',
            'size'       => 'integer',
            'created_at' => 'datetime?',
        )),
    );
}

/**
 * The page of a message as the API gives it, or null when it carries none.
 *
 * @param array $message ws_messages row
 * @return array|null
 */
function ws_api_page_present($message)
{
    $file_id = (int) $message['file_id'];
    $rows = ws_page_versions($file_id);
    $stored = $rows ? (string) db_value("SELECT name FROM files WHERE id = '" . $file_id . "'") : '';
    $path = ($stored !== '') ? pg_file_reader_path($stored) : '';
    $html = ($path !== '') ? @file_get_contents($path) : false;

    if (!$rows || !is_string($html)) {
        return null;
    }

    $last = end($rows);

    return array(
        'message_id' => (int) $message['id'],
        'file_id'    => $file_id,
        'name'       => (string) $message['file_name'],
        'html'       => $html,
        'size'       => strlen($html),
        'version'    => (int) $last['version_no'],
        'libraries'  => ws_page_version_libraries($last['doc_json']),
        'versions'   => ws_page_versions_read($rows, 'api_time'),
    );
}

/**
 * The libraries a call names, or the refusal.
 *
 * @param mixed $names
 * @return string[]
 */
function ws_api_page_libraries($names)
{
    $checked = ws_page_libraries_check($names);

    if ($checked['error'] !== '') {
        api_fail_validation(lang(array('string' => 'The site has no library named {var:1}. It has: {var:2}.', 'vars' => array($checked['error'], implode(', ', array_keys(ws_page_libraries()))))), 'libraries');
    }

    return $checked['names'];
}

/**
 * The HTML of a call, or the refusal.
 *
 * @param array $params
 * @return string
 */
function ws_api_page_html($params)
{
    $html = $params['html'] ?? null;
    $error = ws_page_html_error($html);

    if ($error !== '') {
        api_fail_validation(ws_page_html_error_text($error), 'html');
    }

    return $html;
}

/**
 * The refusal of a live page to a caller that is neither an agent of the
 * channel nor an application connected by sign-in.
 *
 * @return string
 */
function ws_api_page_refused_text()
{
    return lang('A live page is made here by an agent of the channel or by an application connected by sign-in. Add this application to the channel as an agent.');
}

function ws_api_pages_create($params)
{
    $viewer = ws_api_viewer();
    $channel = ws_api_channel_or_404($viewer, $params['id']);

    if (!ws_can_post_channel($viewer, $channel)) {
        api_fail(403, 'forbidden', lang('You cannot post in that channel.'));
    }

    $agent = ws_api_canvas_maker($channel, ws_api_page_refused_text());

    pg_picture_load();

    // The versions mark the file as a page: without the table there is none.
    if (!pg_file_versions_ready()) {
        api_fail(503, 'service_unavailable', lang('The database has to be updated first.'));
    }

    $html = ws_api_page_html($params);
    $libraries = ws_api_page_libraries($params['libraries'] ?? null);
    $text = (string) ($params['text'] ?? '');
    $writer = ws_api_channel_writer($channel);
    $name = ws_page_file_name($params['name'] ?? '');

    // The checks ws_message_send_file_bytes() makes but the refusal of an
    // .html upload: only this route keeps one.
    $checked = ws_message_send_check($viewer, $channel, $text, array('app_id' => $writer['app_id'], 'file_id' => PHP_INT_MAX));

    if (!$checked['ok']) {
        api_fail_validation($checked['error'], 'text');
    }

    $parent_id = (int) ($params['parent_id'] ?? 0);
    $refused = ws_message_parent_check($channel, $parent_id);

    if ($refused !== '') {
        api_fail_validation($refused, 'parent_id');
    }

    // Claude's page answers the message of the request it works on.
    ws_api_claude_write_hold($channel, $parent_id);
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api_agent_asked.php');
    ws_api_asked_page_stop($parent_id);

    api_dry_run_stop('created', 'workspace_page', array(
        'channel_id' => (int) $channel['id'],
        'name'       => $name,
        'size'       => strlen($html),
        'libraries'  => $libraries,
        'parent_id'  => ($parent_id > 0) ? $parent_id : null,
    ));

    $stored = ws_store_file_bytes($channel, $name, 'html', $html, (int) $viewer['id']);

    if (!$stored['ok']) {
        api_fail(503, 'service_unavailable', $stored['error']);
    }

    if (!ws_page_version_add($stored['file_id'], $html, $agent, (int) $viewer['id'], $libraries)) {
        ws_upload_discard($stored['file_id']);
        api_fail(503, 'service_unavailable', lang('The file could not be saved.'));
    }

    $result = ws_message_send($viewer, $channel, $text, $writer + array(
        'parent_id' => $parent_id,
        'file_id'   => $stored['file_id'],
        'file_name' => $stored['name'],
    ));

    if (!$result['ok']) {
        pg_file_versions_delete_file($stored['file_id']);
        ws_upload_discard($stored['file_id']);
        api_fail_validation($result['error'], 'text');
    }

    $row = ws_message($result['message_id']);

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api_resources.php');

    api_ok(array(
        'message' => ws_api_message_present($viewer, $row, ws_refs_resolve($viewer, ws_tokens($row['body']))),
        'page'    => ws_api_page_present($row),
    ), 201);
}

/**
 * The message as its live page is read and written: the message's own page,
 * or the page a canvas carries beside its drawing (canvas_parts.php), as the
 * frame (live_page.php) and the card take it. A page added beside a drawing
 * keeps its own file, so it is named by that file, not by the drawing.
 *
 * @param array $message ws_messages row
 * @return array the row with the page's file as its file_id
 */
function ws_api_page_message($message)
{
    $part = function_exists('ws_canvas_part_message') ? ws_canvas_part_message($message, 'page') : null;

    if (!$part) {
        return $message;
    }

    if ((int) $part['file_id'] !== (int) $message['file_id']) {
        $part['file_name'] = pg_row_own_name((string) db_value("SELECT name FROM files WHERE id = '" . (int) $part['file_id'] . "'"), (int) $part['file_id']);
    }

    return $part;
}

function ws_api_page_get($params)
{
    $viewer = ws_api_viewer();
    $message = ws_api_page_message(ws_api_message_or_404($viewer, $params['id']));
    $page = ws_api_page_present($message);

    if ($page === null) {
        api_fail_not_found(lang('Live page'));
    }

    api_ok($page);
}

function ws_api_page_edit($params)
{
    $viewer = ws_api_viewer();
    $message = ws_api_page_message(ws_api_message_or_404($viewer, $params['id']));
    $channel = ws_api_channel_or_404($viewer, $message['channel_id']);

    if (!ws_can_post_channel($viewer, $channel)) {
        api_fail(403, 'forbidden', lang('You cannot post in that channel.'));
    }

    ws_api_page_new_version($viewer, $message, $channel, $params);

    api_ok(ws_api_page_present($message));
}

/**
 * Writes the page of a message anew, as the agent of its channel or for the
 * person whose connection calls (ws_api_canvas_changer()): the version the call was made against is checked, then the document is kept
 * as the next version. The canvas's own address writes through here too
 * (api_canvases.php); the caller has checked that the person may post in
 * the channel. Never returns on a refusal.
 *
 * @param array $viewer
 * @param array $message ws_messages row carrying the page
 * @param array $channel
 * @param array $params  version, html, libraries
 */
function ws_api_page_new_version($viewer, $message, $channel, $params)
{
    $agent = ws_api_canvas_changer($viewer, $channel, $message, true);
    $rows = ws_page_versions((int) $message['file_id']);

    if (!$rows) {
        api_fail_not_found(lang('Live page'));
    }

    $last = end($rows);
    $newest = (int) $last['version_no'];

    if ((int) $params['version'] !== $newest) {
        api_fail(409, 'conflict', lang(array('string' => 'The page changed since: its newest version is {var:1}. Read it again.', 'vars' => $newest)));
    }

    $html = ws_api_page_html($params);
    // Left out, the libraries of the version before stay.
    $libraries = array_key_exists('libraries', $params) && ($params['libraries'] !== null)
        ? ws_api_page_libraries($params['libraries'])
        : ws_page_version_libraries($last['doc_json']);

    api_dry_run_stop('updated', 'workspace_page', array(
        'message_id' => (int) $message['id'],
        'version'    => $newest + 1,
        'size'       => strlen($html),
        'libraries'  => $libraries,
    ));

    if (!ws_page_write($message, $html, $agent, (int) $viewer['id'], $libraries)) {
        api_fail(503, 'service_unavailable', lang('The file could not be saved.'));
    }
}
