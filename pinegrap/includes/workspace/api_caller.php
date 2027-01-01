<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - who calls the external API and what they may reach: the reader
 * behind the application, whom a write is written as, the checks of a channel
 * and of a message, and the activity log's line. api.php loads this file for
 * every call; the handlers' own files (ws_api_route_files()) are loaded by
 * the route that names them.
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

/** What the three reads of a message's file say of a talk with Claude (api_claude_talk_files.php). */
define('WS_API_CLAUDE_TALK_FILE_TEXT', 'A file a person sends in their own talk with Claude is read by Claude for the request it has claimed there, named with ?request=; the talk\'s other limits hold for its files too.');

/**
 * The reader behind the current application: its owner. A read by Claude's
 * own key is one for the answer it writes (ws_api_claude_reader()).
 *
 * @return array
 */
function ws_api_viewer()
{
    static $viewers = array();

    // By person: a write of Claude's is rehearsed as the one who asked
    // (ws_api_claude_asker_stop()).
    $owner = (array) (api_current_app()['owner'] ?? array());
    $key = (int) ($owner['id'] ?? 0);

    if (!isset($viewers[$key])) {
        // Records are named by the application's scopes, not by its owner's
        // rights alone (change_scopes.php).
        $viewers[$key] = ws_api_reader(ws_viewer($owner));
    }

    $viewer = $viewers[$key];

    if (!$viewer['member']) {
        api_fail(403, 'forbidden', lang('The owner of this application is not a member of the workspace.'));
    }

    return ws_api_placed($viewer);
}

/**
 * The person a call reads for, held to the place its answer is written in:
 * that of the request or the job the call names.
 *
 * @param array $viewer ws_viewer(), or the application's owner alone
 * @return array with answers_in and both where the call has them
 */
function ws_api_placed($viewer)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api_claude.php');

    // A job's read of tasks is held to what the application's owner sees too
    // (ws_assist_api_as_person()).
    $both = api_current_app()['both'] ?? null;
    $viewer = $both ? ws_viewer_with($both, $viewer) : $viewer;
    // An application whose calls name no request; the others read for theirs.
    $job = (function_exists('ws_assist_api_job') && (ws_api_asked_key() === '')) ? ws_assist_api_job() : null;

    if ($job) {
        return ws_assist_api_reader($job, $viewer, api_request_method() === 'GET');
    }

    return ws_api_claude_reader($viewer);
}

/**
 * A person as the application reads for them: their rights, and the names
 * of records by the scopes it holds.
 *
 * @param array|null $viewer
 * @return array|null
 */
function ws_api_reader($viewer)
{
    return ws_viewer_scoped($viewer, ws_change_reader_scopes());
}

/**
 * The id of the current application.
 *
 * @return int
 */
function ws_api_app_id()
{
    // A panel's request may have this file without the API's sign-in.
    $app = function_exists('api_current_app') ? api_current_app() : null;

    return (int) ($app['id'] ?? 0);
}

/**
 * Does a call made from this device row write as the person? A team devices
 * session does: the phone is the person's own, not an integration, so their
 * words carry their name the way the panel's do. An OAuth connection is a
 * device row too: its messages are its owner's with the client named
 * (ws_api_message_writer()); its other writes stay the application's.
 *
 * @param array|null $device api_devices row, null for an application key
 * @return bool
 */
function ws_api_device_writes_as_person($device)
{
    return is_array($device) && ((int) ($device['oauth_client_id'] ?? 0) <= 0);
}

/**
 * The application a message, reaction or note written now is shown under:
 * 0 when the person writes from their own device, so the rate limit, joining
 * a public channel and the read mark apply to them as in the panel.
 *
 * @return int
 */
function ws_api_writer_app_id()
{
    $device = function_exists('api_current_device') ? api_current_device() : null;

    return ws_api_device_writes_as_person($device) ? 0 : ws_api_app_id();
}

/**
 * Who a message written now is written as. Pure.
 *
 * A team devices session writes as the person; an OAuth connection too, with
 * the client it came through kept on the message (via_client_id), so it is
 * drawn with the person's name and a "via <client>" badge and the person's
 * rate limit, joining and read mark apply; a key writes as its application.
 * Before the schema step a connection writes as the application, as it did.
 *
 * @param array|null $device api_devices row, null for an application key
 * @param int        $app_id ws_api_app_id()
 * @param bool       $ready  ws_claude_sessions_ready()
 * @return array app_id (0: the person), via_client_id
 */
function ws_api_message_writer_of($device, $app_id, $ready)
{
    $client = is_array($device) ? (int) ($device['oauth_client_id'] ?? 0) : 0;

    if (ws_api_device_writes_as_person($device)) {
        return array('app_id' => 0, 'via_client_id' => 0);
    }

    if (($client > 0) && $ready) {
        return array('app_id' => 0, 'via_client_id' => $client);
    }

    return array('app_id' => (int) $app_id, 'via_client_id' => 0);
}

/**
 * ws_api_message_writer_of() for this call.
 *
 * @return array app_id, via_client_id
 */
function ws_api_message_writer()
{
    $device = function_exists('api_current_device') ? api_current_device() : null;

    return ws_api_message_writer_of($device, ws_api_app_id(), function_exists('ws_claude_sessions_ready') && ws_claude_sessions_ready());
}

/**
 * The calling application's agent among those that reach the channel, as a
 * request is made: in a discussion with no row of its own, the channel it is
 * about; paused agents never.
 *
 * @param array $channel
 * @return array|null id, kind, handle
 */
function ws_api_reaching_agent($channel)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/agent_queue.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/channel_tools.php');

    return ws_channel_tools_agent_of(ws_agent_reach_rows($channel), ws_api_app_id());
}

/**
 * Who a canvas or a poll of this call is written as in a channel:
 * ws_api_message_writer(), but a connection whose application is an agent
 * of the channel goes on as the agent.
 *
 * @param array $channel
 * @return array app_id, via_client_id
 */
function ws_api_channel_writer($channel)
{
    $writer = ws_api_message_writer();

    return (($writer['via_client_id'] > 0) && ws_api_reaching_agent($channel)) ? array('app_id' => ws_api_app_id(), 'via_client_id' => 0) : $writer;
}

/**
 * The OAuth client this call came through, when it writes as the
 * application of its connection: every client writes through that one, so
 * a message keeps whose it was (ws_message_send()).
 *
 * @param int $app_id the application the message is written as
 * @return int oauth_clients id, 0 for none
 */
function ws_api_connection_client($app_id)
{
    $device = function_exists('api_current_device') ? api_current_device() : null;

    return (is_array($device) && ((int) $app_id > 0) && ((int) $app_id === ws_api_app_id())) ? (int) ($device['oauth_client_id'] ?? 0) : 0;
}

/**
 * Whether the routes only an agent can use ('agents_only') are open to this
 * call's OAuth connection: its application is an active agent, whose own
 * channels each route then asks.
 *
 * @return bool
 */
function ws_api_connection_is_agent()
{
    $app_id = ws_api_app_id();

    return ($app_id > 0) && function_exists('ws_agents_ready') && ws_agents_ready()
        && (bool) db_value("SELECT id FROM ws_agents WHERE kind = 'app' AND status = 'active' AND app_id = '" . $app_id . "' LIMIT 1");
}

/**
 * The line the panel's own screens leave in the activity log for a write.
 *
 * @param string $what
 */
function ws_api_log($what)
{
    $app = api_current_app();

    if (function_exists('log_activity')) {
        log_activity($what . ' (' . lang('API') . ': ' . (string) ($app['name'] ?? '') . ')', (string) ($app['owner']['username'] ?? ''));
    }
}

/**
 * Runs a module function that writes its own line in the activity log in the
 * name of the signed-in person (ws_channel_create(), ws_group_save() and the
 * others) with the owner of the application as that person: the API keeps no
 * session, and the panel's line would otherwise carry no name.
 *
 * @param callable $call
 * @return mixed what $call returns
 */
function ws_api_as_owner($call)
{
    $app = api_current_app();

    if (!isset($_SESSION) || !is_array($_SESSION)) {
        $_SESSION = array();
    }

    $had = array_key_exists('sessionusername', $_SESSION);
    $old = $had ? $_SESSION['sessionusername'] : null;
    $_SESSION['sessionusername'] = (string) ($app['owner']['username'] ?? '');

    try {
        return call_user_func($call);
    } finally {
        if ($had) {
            $_SESSION['sessionusername'] = $old;
        } else {
            unset($_SESSION['sessionusername']);
        }
    }
}

function ws_api_channel_or_404($viewer, $id, $what = '')
{
    $channel = ws_channel((int) $id);

    // The room of a mailbox kept in no channel is no channel to an
    // application either: its mail is read through the mail endpoints. A
    // direct message is read by its two people only, from their own team
    // devices session in a route that opened the reads (api_direct.php),
    // never through a key or a connection. A talk with an assistant is read
    // the same way, only in a route that opened the talk's reads.
    if (!$channel || ws_channel_is_mailbox($channel) || (ws_channel_is_direct($channel) && !ws_direct_api_reach()) || (ws_channel_is_assistant_talk($channel) && !ws_talk_api_reach())
        || !ws_can_read_channel($viewer, $channel)) {
        api_fail_not_found($what ?: lang('Channel'));
    }

    // The application Claude works through reads only where Claude may be
    // asked: a private channel's words leave the site only when its people
    // allowed it.
    ws_api_claude_channel_stop($channel);

    return $channel;
}

/**
 * Stops the application Claude works through at a channel Claude may not be
 * asked in (403).
 *
 * @param array $channel
 */
function ws_api_claude_channel_stop($channel)
{
    if (ws_api_is_claude() && !ws_claude_channel_allowed($channel)) {
        api_fail(403, 'forbidden', lang('Claude may not be asked in this channel.'));
    }
}

/**
 * Where the external API hands out a message's file with the caller's own
 * token (GET /workspace/messages/{id}/file).
 *
 * @param int $message_id
 * @return string
 */
function ws_api_file_url($message_id)
{
    return URL_SCHEME . HOSTNAME_SETTING . PATH . SOFTWARE_DIRECTORY . '/integration.php/workspace/messages/' . (int) $message_id . '/file';
}

/**
 * Answers that must be the person's own - a read receipt, an approval, a
 * channel marked read - are given from a device session only: an
 * application key acts for its owner, and an integration does not read or
 * approve in their name.
 *
 * @param string|null $refusal what the refusal says, when not an answer
 */
function ws_api_person_only($refusal = null)
{
    if (!function_exists('api_current_device') || (api_current_device() === null)) {
        api_fail(403, 'forbidden', ($refusal !== null) ? $refusal : lang('Only the person, signed in on a device, can give this answer; an application cannot give it for them.'));
    }
}

/**
 * A change to the person's own words comes from their team devices session
 * only (ws_api_device_writes_as_person()): an application key writes as the
 * application, and an OAuth connection writes as itself until it is settled
 * how a connection's words are shown, so neither rewrites what the person
 * wrote. Deleting a message from the person's own view is held to the same,
 * since it cannot be undone.
 *
 * @param string|null $refusal what the refusal says, when not a change or a deletion
 */
function ws_api_own_words_only($refusal = null)
{
    $device = function_exists('api_current_device') ? api_current_device() : null;

    if (!ws_api_device_writes_as_person($device)) {
        api_fail(403, 'forbidden', ($refusal !== null) ? $refusal : lang('Only the person\'s own team devices session (POST /auth/login) can change or delete their messages; an application key or an OAuth connection cannot do it for them.'));
    }
}

/**
 * A message the owner may read, not deleted, as the edit and the deletion
 * find it: anything else is a 404, and one of an earlier version of the
 * conversation a 422.
 *
 * @param array $viewer
 * @param int   $id
 * @return array ws_messages row
 */
function ws_api_message_or_404($viewer, $id)
{
    $message = ws_message((int) $id);

    if (!$message || ((int) $message['deleted_at'] > 0) || !ws_can_read_channel($viewer, ws_channel($message['channel_id']))) {
        api_fail_not_found(lang('Message'));
    }

    // The limits of the application Claude works through.
    ws_api_channel_or_404($viewer, $message['channel_id']);

    // An earlier version of a conversation is kept as it was (eras.php).
    if (function_exists('ws_message_in_past') && ws_message_in_past($message)) {
        api_fail_validation(lang('This message is in an earlier version of the conversation, which is kept as it was.'));
    }

    return $message;
}

/**
 * Is the current application one an assistant works through? An assistant
 * does not hand tasks to assistants, nor take them back.
 *
 * @return bool
 */
function ws_api_is_assistant()
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api_claude.php');

    $app_id = ws_api_app_id();

    if ($app_id <= 0) {
        return false;
    }

    foreach (ws_assistants() as $assistant) {
        if ((int) $assistant['app_id'] === $app_id) {
            return true;
        }
    }

    return ws_api_is_claude();
}

/**
 * One forwarded copy as the API shows it: the frozen words as plain text,
 * never the raw body. The source message and channel are left out when the
 * reader cannot read that channel, and it opens only then.
 *
 * @param array       $row      ws_message_forwards row
 * @param array|null  $channel  the source channel when the reader reads it
 * @param bool        $alive    the source message is not deleted
 * @param array|null  $sender   ws_forward_sender() of the copy
 * @param string      $text     the copy's words as plain text
 * @return array
 */
function ws_api_message_forward_item($row, $channel, $alive, $sender, $text)
{
    $readable = is_array($channel);

    return array(
        'source_message_id'   => ($readable && ((int) $row['source_message_id'] > 0)) ? (int) $row['source_message_id'] : null,
        'source_channel_id'   => $readable ? (int) $channel['id'] : null,
        'source_channel_name' => $readable ? (string) $channel['name'] : null,
        'can_open'            => $readable && $alive,
        'sender'              => is_array($sender) ? array(
            // An MCP agent's answer is no person's, though kept in the asker's name.
            'user_id' => (($row['source_sender_kind'] === 'user') && empty($sender['app'])) ? (int) $row['source_sender_id'] : null,
            'name'    => (string) ($sender['name'] ?? ''),
        ) : null,
        // A guest's or a mail's words stay marked as from outside the team
        // in the copy, as on the guest's own message.
        'outside'             => ws_message_outside((string) $row['source_sender_kind'], 'in'),
        'text'                => (string) $text,
        'file_name'           => (string) $row['file_name'],
        'created_at'          => api_time($row['source_created_at']),
    );
}

// What ws_api_message_forward_item() returns.
function ws_api_message_forward_schema()
{
    return array(
        'source_message_id'   => 'integer?',
        'source_channel_id'   => 'integer?',
        'source_channel_name' => 'string?',
        'can_open'            => 'boolean',
        'sender'              => 'WorkspaceMessageSender?',
        'outside'             => 'boolean',
        'text'                => 'string',
        'file_name'           => 'string',
        'created_at'          => 'datetime?',
    );
}
