<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace: a person's talk with an assistant. Each person has one talk
 * with each assistant (Pinegrap AI, Claude, a model assistant), kept as a ws_channels row of
 * kind "assistant" whose one member is the person and whose assistant
 * column names the assistant; its lines are ws_messages rows. It has no
 * name, topic, owner, department or contact, and it is never archived,
 * renamed, shared or deleted from a screen.
 *
 * Only its person reads it, while they may use the assistants and the
 * assistant is switched on; it is never opened for inspection and no
 * application reads it (the gates live in access.php, which the panel frame
 * loads without the module). It takes messages only: every action that
 * takes a channel is classed in ws_assistant_talk_action_classes(). No
 * list, picker, search of channels, webhook, flow or agent meets one
 * (tests/workspace_mail_room_hidden_test.php).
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
 * The name an assistant is shown by: a model assistant's own, also once it
 * can be asked no more, so its old talk and answers keep saying whose they
 * are.
 *
 * @param string $assistant ai | claude | model:<id>
 * @return string '' for a tag that is not an assistant's
 */
function ws_talk_assistant_name($assistant)
{
    switch ((string) $assistant) {
        case 'ai':
            return lang('Pinegrap AI');
        case 'claude':
            return lang('Claude');
    }

    $id = ws_talk_model_id($assistant);

    if ($id === 0) {
        return '';
    }

    static $kept = array();

    $row = ws_talk_model_rows()[(string) $assistant] ?? ($kept[$id] ?? null);

    if ($row === null) {
        $found = pg_schema_has('ws_agents', 'door_secret_sealed')
            ? db_item("SELECT name, handle FROM ws_agents WHERE id = '" . $id . "' AND kind = 'model'") : null;
        $row = $kept[$id] = is_array($found) ? $found : array('name' => '', 'handle' => '');
    }

    if ((string) $row['name'] !== '') {
        return (string) $row['name'];
    }

    return ((string) $row['handle'] !== '') ? '@' . $row['handle'] : lang('Removed assistant');
}

/**
 * The application an assistant reads and writes through, also outside the
 * step that answers its request (a piece a screen finished later).
 *
 * @param string $assistant ws_ai_requests.agent
 * @return array|null ws_claude_app()
 */
function ws_talk_assistant_app($assistant)
{
    $id = ws_talk_model_id($assistant);

    if ($id > 0) {
        $agent = ws_model_agent_row($id);

        return ($agent && ((int) $agent['app_id'] > 0)) ? ws_claude_app((int) $agent['app_id']) : null;
    }

    if ((string) $assistant === 'claude') {
        return ws_claude_app();
    }

    return function_exists('ws_ai_app') ? ws_ai_app() : null;
}

/**
 * The model assistants a person can ask in a note, for the screen: named as
 * a tag of their application. Empty for a person who may use no assistant.
 *
 * @param array $viewer ws_viewer()
 * @return array[] key, token, name, handle, face (ws_agent_face())
 */
function ws_talk_models_boot($viewer)
{
    $rows = ws_talk_model_rows();

    if (!$rows || empty($viewer['member']) || !ws_user_may_use_assistants((int) $viewer['id'])) {
        return array();
    }

    $out = array();

    foreach ($rows as $key => $row) {
        $out[] = array(
            'key'    => $key,
            'token'  => '<@app:' . (int) $row['app_id'] . '>',
            'name'   => (string) $row['name'],
            'handle' => '@' . $row['handle'],
            'face'   => ws_agent_face($row),
        );
    }

    return $out;
}

/**
 * Why this person may not open a talk with this assistant: '' when they
 * may. Pure but for lang().
 *
 * @param bool   $ready     ws_talk_ready()
 * @param string $assistant the tag asked for
 * @param bool   $team      the person is of the team
 * @param bool   $may_use   ws_user_may_use_assistants()
 * @param bool   $on        ws_talk_assistant_on()
 * @param string $closed    ws_talk_closed_reason(): what a model assistant
 *                          that is not on says instead
 * @return string
 */
function ws_talk_open_refusal($ready, $assistant, $team, $may_use, $on, $closed = '')
{
    if (!$ready || !ws_talk_assistant_known($assistant)) {
        return lang('This assistant is not available.');
    }

    if (!$team || !$may_use) {
        return lang('You may not use the assistants.');
    }

    if (!$on) {
        return ((string) $closed !== '') ? (string) $closed : lang('This assistant is not switched on.');
    }

    return '';
}

/**
 * The talks of one person with one assistant, oldest first. One, but for a
 * moment after two were made at once.
 *
 * @param int    $user_id
 * @param string $assistant ai | claude | model:<id>
 * @return int[]
 */
function ws_talk_ids($user_id, $assistant)
{
    $user_id = (int) $user_id;

    if (($user_id <= 0) || !ws_talk_assistant_known($assistant) || !ws_talk_ready()) {
        return array();
    }

    return array_map('intval', (array) db_values("SELECT c.id FROM ws_channels c
        INNER JOIN ws_channel_members m ON m.channel_id = c.id AND m.user_id = '" . $user_id . "'
        WHERE c.kind = 'assistant' AND c.assistant = '" . e((string) $assistant) . "' AND c.created_by = '" . $user_id . "'
        ORDER BY c.id"));
}

/**
 * The viewer's talk with one assistant: found, or made. Its one member is
 * the person, with notify "all". Two rows made at once are settled by
 * keeping the lower id and deleting the other, still empty.
 *
 * @param array  $viewer    ws_viewer()
 * @param string $assistant ai | claude | model:<id> (the tags of ws_ai_requests.agent)
 * @return array ok, error, channel_id
 */
function ws_talk_open($viewer, $assistant)
{
    $assistant = (string) $assistant;
    $me = (int) ($viewer['id'] ?? 0);
    $ready = ws_talk_ready() && ($me > 0);
    $known = $ready && ws_talk_assistant_known($assistant);
    $on = $known && ws_talk_assistant_on($assistant);

    $refused = ws_talk_open_refusal($ready, $assistant, !empty($viewer['member']),
        $ready && ws_user_may_use_assistants($me), $on, ($known && !$on) ? ws_talk_closed_reason($assistant) : '');

    if ($refused !== '') {
        return array('ok' => false, 'error' => $refused, 'channel_id' => 0);
    }

    $found = ws_talk_ids($me, $assistant);

    if ($found) {
        return array('ok' => true, 'error' => '', 'channel_id' => $found[0]);
    }

    $now = time();

    db("INSERT INTO ws_channels (name, kind, topic, owner_user_id, contact_id, department_id, created_by, created_at, last_message_at, assistant)
        VALUES ('', 'assistant', '', 0, 0, 0, '" . $me . "', '" . $now . "', '" . $now . "', '" . e($assistant) . "')");

    $channel_id = (int) mysqli_insert_id(db::$con);

    if ($channel_id <= 0) {
        return array('ok' => false, 'error' => lang('The talk with the assistant could not be started.'), 'channel_id' => 0);
    }

    db("INSERT IGNORE INTO ws_channel_members (channel_id, user_id, role, last_read_id, notify, joined_at)
        VALUES ('" . $channel_id . "', '" . $me . "', 'member', 0, 'all', '" . $now . "')");

    ws_channel_membership_forget();

    $keep = ws_talk_ids($me, $assistant)[0] ?? $channel_id;

    if ($keep !== $channel_id) {
        db("DELETE FROM ws_channels WHERE id = '" . $channel_id . "' AND kind = 'assistant' AND last_message_id = 0");

        if (mysqli_affected_rows(db::$con) > 0) {
            db("DELETE FROM ws_channel_members WHERE channel_id = '" . $channel_id . "'");
            ws_channel_membership_forget();
        } else {
            $keep = $channel_id;
        }
    }

    return array('ok' => true, 'error' => '', 'channel_id' => $keep);
}

/**
 * What a talk with an assistant does with every action of
 * ws_handle_action() that takes a channel: the direct message's classes
 * (ws_direct_action_classes()), but a call and forwarding into the talk,
 * which a talk refuses too. "message" answers; "item" and "manage" are
 * refused, and so is an action not classed (ws_assistant_talk_refusal()).
 * Pure.
 *
 * @return array action => message | item | manage
 */
function ws_assistant_talk_action_classes()
{
    return array_merge(ws_direct_action_classes(), array(
        'ws_forward'    => 'item',
        'ws_call_start' => 'item',
        'ws_call_join'  => 'item',
        'ws_call_sync'  => 'item',
        // Its own: Compress, New conversation and the limit
        // (assistant_talk_told.php).
        'ws_talk_compress' => 'message',
        'ws_talk_new'      => 'message',
        'ws_talk_limit'    => 'message',
        // A channel's choice whether the assistant may remember the talk
        // (assistant_talk_channel.php) has no place in the talk itself.
        'ws_talk_memory_choose' => 'item',
        'ws_talk_memory_list'   => 'item',
    ));
}

/**
 * The class of one action on a talk with an assistant, '' when it is not
 * classed. Pure.
 *
 * @param string $action
 * @return string message | item | manage | ''
 */
function ws_assistant_talk_action_class($action)
{
    return (string) (ws_assistant_talk_action_classes()[(string) $action] ?? '');
}

/**
 * Why an action may not touch this channel: '' for any channel but a talk
 * with an assistant, and for an action classed as a message. Pure but for
 * lang().
 *
 * @param array|null $channel
 * @param string     $action
 * @return string
 */
function ws_assistant_talk_refusal($channel, $action)
{
    if (!ws_channel_is_assistant_talk($channel) || (ws_assistant_talk_action_class($action) === 'message')) {
        return '';
    }

    return lang('A talk with an assistant takes messages only.');
}

/**
 * Why an action that makes an item, manages a channel, calls or forwards is
 * refused before it starts: the channel it names (channel_id), or the
 * channel of the message it names (message_id), is a talk with an
 * assistant. '' otherwise; a message action reads nothing, and an action
 * not classed is refused where it resolves its channel
 * (ws_action_channel()).
 *
 * @param string $action
 * @param array  $request
 * @return string
 */
function ws_assistant_talk_request_refusal($action, $request)
{
    if (!in_array(ws_assistant_talk_action_class($action), array('item', 'manage'), true) || !ws_talk_ready()) {
        return '';
    }

    $channel_id = (int) ($request['channel_id'] ?? 0);

    if (($channel_id <= 0) && ((int) ($request['message_id'] ?? 0) > 0)) {
        $channel_id = (int) db_value("SELECT channel_id FROM ws_messages WHERE id = '" . (int) $request['message_id'] . "'");
    }

    return ($channel_id > 0) ? ws_assistant_talk_refusal(ws_channel($channel_id), $action) : '';
}

/**
 * The commands "/" offers in a talk with an assistant, each with the action
 * it runs: only what ws_assistant_talk_action_classes() classes as a
 * message ('' for one that reads nothing, as /help). Pure.
 *
 * @return array command key => action
 */
function ws_assistant_talk_commands()
{
    return array(
        'search' => 'ws_search',
        'help'   => '',
    );
}
