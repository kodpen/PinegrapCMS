<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - direct messages in the external API (direct.php): the
 * person's talks with one other person of the team, starting one, and whom
 * they may write to. A direct message is two people's private talk, so only
 * the person's own team devices session (POST /auth/login) reaches it: an
 * application key and an OAuth connection are refused, and no route here is
 * an MCP tool. Its lines are read through GET /workspace/channels/{id}/messages
 * and the file routes, which open the direct-message reads for that session
 * (ws_api_direct_reads_open()); every other route keeps answering 404.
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

/**
 * The direct-message routes, merged into ws_api_routes().
 *
 * @return array[]
 */
function ws_direct_api_routes()
{
    return array(
        array(
            'id'          => 'workspace.directs.list',
            'method'      => 'GET',
            'path'        => '/workspace/directs',
            'scope'       => 'workspace:read',
            'handler'     => 'ws_api_directs_list',
            'mcp'         => false,
            'returns'     => array('list' => 'WorkspaceDirect'),
            'summary'     => 'List your direct messages',
            'description' => 'The person\'s direct messages that hold a line, newest line first, at most 200: channel_id, the other person, unread (lines the other person wrote after the person\'s read mark), read_only (the talk is archived or the other person left the team) and last_message, the newest line as plain text. Read the lines with GET /workspace/channels/{channel_id}/messages. Only the person\'s own team devices session (POST /auth/login) reads direct messages; an application key or an OAuth connection is refused with 403 forbidden. An empty list while direct messages are off (the chat is switched off).',
            'params'      => array(),
        ),
        array(
            'id'          => 'workspace.directs.open',
            'method'      => 'POST',
            'path'        => '/workspace/directs',
            'scope'       => 'workspace:write',
            'handler'     => 'ws_api_directs_open',
            'dry_run'     => true,
            'mcp'         => false,
            'returns'     => 'WorkspaceDirectOpened',
            'summary'     => 'Open a direct message with a person',
            'description' => 'Finds the direct message between the person and user_id, or starts it, as New direct message does in the panel; the answer is its channel_id, the other person and read_only. A talk started this way and left without a line is not listed by GET /workspace/directs. user_id must be another person of the team (GET /workspace/directs/people), else 422 on user_id. Only the person\'s own team devices session (POST /auth/login); an application key or an OAuth connection is refused with 403 forbidden, and so is every call while direct messages are off.',
            'params'      => array(
                array('name' => 'user_id', 'in' => 'body', 'type' => 'int', 'min' => 1, 'required' => true, 'description' => 'The other person (GET /workspace/directs/people).'),
            ),
        ),
        array(
            'id'          => 'workspace.directs.people',
            'method'      => 'GET',
            'path'        => '/workspace/directs/people',
            'scope'       => 'workspace:read',
            'handler'     => 'ws_api_directs_people',
            'mcp'         => false,
            'returns'     => array('list' => 'WorkspaceDirectPerson'),
            'summary'     => 'List whom you may write to',
            'description' => 'The people of the team the person may start a direct message with, as New direct message offers them: online first, then away, then the rest, each part by name; the person is left out. last_seen is "Online" or when they were last seen, in the panel\'s words. Only the person\'s own team devices session (POST /auth/login); an application key or an OAuth connection is refused with 403 forbidden. An empty list while direct messages are off.',
            'params'      => array(),
        ),
    );
}

function ws_api_direct_schema()
{
    return array(
        'channel_id'   => 'integer',
        'person'       => 'WorkspaceDirectPerson',
        'unread'       => 'integer',
        'read_only'    => 'boolean',
        'last_message' => 'WorkspaceDirectLine?',
    );
}

function ws_api_direct_opened_schema()
{
    return array('channel_id' => 'integer', 'person' => 'WorkspaceDirectPerson', 'read_only' => 'boolean');
}

function ws_api_direct_person_schema()
{
    return array('user_id' => 'integer', 'name' => 'string', 'title' => 'string', 'presence' => 'string', 'last_seen' => 'string');
}

function ws_api_direct_line_schema()
{
    return array('id' => 'integer', 'text' => 'string', 'mine' => 'boolean', 'file_name' => 'string', 'deleted' => 'boolean', 'at' => 'datetime?');
}

/**
 * Direct messages are the person's own: their team devices session only
 * (ws_api_device_writes_as_person()). An application key writes as the
 * application and an OAuth connection is an application acting for them,
 * so neither reads or starts a private talk.
 */
function ws_api_direct_person_only()
{
    ws_api_own_words_only(lang('Only the person\'s own team devices session (POST /auth/login) reads and starts direct messages; an application key or an OAuth connection cannot do it for them.'));
}

/**
 * Opens the direct-message reads for this route (ws_direct_api_reach()):
 * for the person's own team devices session only; for any other caller the
 * route goes on refusing a direct message as before.
 */
function ws_api_direct_reads_open()
{
    $device = function_exists('api_current_device') ? api_current_device() : null;

    ws_direct_api_reach(ws_api_device_writes_as_person($device));
}

/**
 * A person as the direct-message routes show them. Pure.
 *
 * @param array $person ws_person_brief() or ws_direct_person()
 * @return array WorkspaceDirectPerson
 */
function ws_api_direct_person($person)
{
    return array(
        'user_id'   => (int) ($person['id'] ?? 0),
        'name'      => (string) ($person['name'] ?? ''),
        'title'     => (string) ($person['title'] ?? ''),
        'presence'  => (string) ($person['presence'] ?? 'offline'),
        'last_seen' => (string) ($person['last_seen'] ?? ''),
    );
}

/**
 * A direct message as GET /workspace/directs lists it. Pure.
 *
 * @param array      $entry a ws_directs_for() row
 * @param array|null $line  the talk's newest line: id, text, mine, file_name, deleted, at; null for none
 * @return array WorkspaceDirect
 */
function ws_api_direct_row($entry, $line)
{
    return array(
        'channel_id'   => (int) ($entry['channel_id'] ?? 0),
        'person'       => ws_api_direct_person((array) ($entry['person'] ?? array())),
        'unread'       => max(0, (int) ($entry['unread'] ?? 0)),
        'read_only'    => !empty($entry['read_only']),
        'last_message' => is_array($line) ? $line : null,
    );
}

/**
 * The newest line of each listed talk, as plain text, read in one query.
 *
 * @param array   $viewer
 * @param array[] $entries ws_directs_for() rows
 * @return array[] by message id
 */
function ws_api_direct_lines($viewer, $entries)
{
    $ids = array();

    foreach ($entries as $entry) {
        if ((int) $entry['last_message_id'] > 0) {
            $ids[] = (int) $entry['last_message_id'];
        }
    }

    if (!$ids) {
        return array();
    }

    $lines = array();

    foreach ((array) db_items("SELECT id, sender_kind, sender_id, body, file_name, deleted_at, created_at FROM ws_messages WHERE id IN (" . implode(',', $ids) . ")") as $row) {
        $deleted = (int) $row['deleted_at'] > 0;

        $lines[(int) $row['id']] = array(
            'id'        => (int) $row['id'],
            'text'      => $deleted ? '' : ws_plain_excerpt($viewer, (string) $row['body']),
            'mine'      => ((string) $row['sender_kind'] === 'user') && ((int) $row['sender_id'] === (int) $viewer['id']),
            'file_name' => $deleted ? '' : (string) $row['file_name'],
            'deleted'   => $deleted,
            'at'        => api_time((int) $row['created_at']),
        );
    }

    return $lines;
}

function ws_api_directs_list($params)
{
    ws_api_direct_person_only();

    $viewer = ws_api_viewer();
    $entries = ws_directs_for($viewer);
    $lines = ws_api_direct_lines($viewer, $entries);
    $out = array();

    foreach ($entries as $entry) {
        $out[] = ws_api_direct_row($entry, $lines[(int) $entry['last_message_id']] ?? null);
    }

    api_ok_list($out, WS_DIRECTS_MAX);
}

function ws_api_directs_people($params)
{
    ws_api_direct_person_only();

    api_ok_list(array_map('ws_api_direct_person', ws_direct_people(ws_api_viewer())), 1000);
}

// The checks ws_direct_open() makes are made first, so a dry run meets the
// same refusals and nothing is started.
function ws_api_directs_open($params)
{
    ws_api_direct_person_only();
    ws_api_direct_reads_open();

    $viewer = ws_api_viewer();
    $user_id = (int) ($params['user_id'] ?? 0);

    if (!ws_direct_on()) {
        api_fail(403, 'forbidden', lang('Direct messages are not switched on.'));
    }

    if (!ws_direct_can_pair($viewer, ws_rights_for_id($user_id))) {
        api_fail_validation(lang('You cannot write to this person.'), 'user_id');
    }

    $found = ws_direct_pair_ids((int) $viewer['id'], $user_id);

    api_dry_run_stop($found ? 'found' : 'created', 'workspace_direct', array('channel_id' => $found ? (int) $found[0] : 0));

    $opened = ws_direct_open($viewer, $user_id);

    if (!$opened['ok']) {
        api_fail_validation($opened['error'], 'user_id');
    }

    $channel = ws_channel((int) $opened['channel_id']);
    $present = ws_direct_present($viewer, $channel);

    api_ok(array(
        'channel_id' => (int) $opened['channel_id'],
        'person'     => ws_api_direct_person((array) ($present['person'] ?? array('id' => $user_id))),
        'read_only'  => !empty($present['read_only']),
    ));
}
