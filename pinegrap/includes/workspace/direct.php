<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace: direct messages. A talk between two people of the team is a
 * ws_channels row of kind "direct" whose two members are its people. It has
 * no name, topic, owner, department or contact; the pair is found through
 * ws_channel_members, whose rows also keep each side's read cursor and
 * notify choice.
 *
 * Only its two people read it, it is never opened for inspection, and it
 * takes messages only: nothing that makes an item (a task, a poll, a note,
 * a discussion, a flow) and nothing that manages a channel. Every action
 * that takes a channel is classed in ws_direct_action_classes(). No
 * application reads one: over the API only the person's own team devices
 * session reads it (api_direct.php), MCP never, and no webhook, flow or
 * agent hears of one.
 *
 * Direct messages are on while the chat is on (pg_chat_enabled()), whatever
 * the Workspace's switch; the team is ws_rights()['member']. The read and
 * write gates (ws_direct_can_read(), ws_direct_can_post()) and what they
 * ask live in access.php, which the panel frame loads without the module.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

/** The most direct messages ws_directs_for() lists. */
define('WS_DIRECTS_MAX', 200);

// The tour key in user.tours_seen that keeps the talks-only list's
// "Workspace" card closed for a person (ws_talks_card()).
define('WS_TALKS_CARD_KEY', 'chat_workspace_card.1');

/**
 * May these two accounts talk in a direct message: two different accounts,
 * both of the team? Pure.
 *
 * @param array $a ws_rights() of one side
 * @param array $b ws_rights() of the other
 * @return bool
 */
function ws_direct_can_pair($a, $b)
{
    $a_id = (int) ($a['id'] ?? 0);
    $b_id = (int) ($b['id'] ?? 0);

    return ($a_id > 0) && ($b_id > 0) && ($a_id !== $b_id) && !empty($a['member']) && !empty($b['member']);
}

/**
 * The direct messages whose members are exactly these two people, oldest
 * first. One, but for a moment after two were made at once.
 *
 * @param int $a
 * @param int $b
 * @return int[]
 */
function ws_direct_pair_ids($a, $b)
{
    return array_map('intval', (array) db_values("SELECT c.id FROM ws_channels c
        INNER JOIN ws_channel_members ma ON ma.channel_id = c.id AND ma.user_id = '" . (int) $a . "'
        INNER JOIN ws_channel_members mb ON mb.channel_id = c.id AND mb.user_id = '" . (int) $b . "'
        WHERE c.kind = 'direct'
            AND (SELECT COUNT(*) FROM ws_channel_members mc WHERE mc.channel_id = c.id) = 2
        ORDER BY c.id"));
}

/**
 * The direct message between the viewer and one person: found, or made.
 * It has no name, topic, owner, department or contact; both people are
 * members with notify "all". Two rows made at once are settled by keeping
 * the lower id and deleting the other, still empty.
 *
 * @param array $viewer  ws_viewer()
 * @param int   $user_id the other person
 * @return array ok, error, channel_id
 */
function ws_direct_open($viewer, $user_id)
{
    $user_id = (int) $user_id;

    if (!ws_direct_on()) {
        return array('ok' => false, 'error' => lang('Direct messages are not switched on.'), 'channel_id' => 0);
    }

    if (!ws_direct_can_pair($viewer, ws_rights_for_id($user_id)) || !ws_direct_reachable($user_id)) {
        return array('ok' => false, 'error' => lang('You cannot write to this person.'), 'channel_id' => 0);
    }

    $me = (int) $viewer['id'];
    $found = ws_direct_pair_ids($me, $user_id);

    if ($found) {
        return array('ok' => true, 'error' => '', 'channel_id' => $found[0]);
    }

    $now = time();

    db("INSERT INTO ws_channels (name, kind, topic, owner_user_id, contact_id, department_id, created_by, created_at, last_message_at)
        VALUES ('', 'direct', '', 0, 0, 0, '" . $me . "', '" . $now . "', '" . $now . "')");

    $channel_id = (int) mysqli_insert_id(db::$con);

    if ($channel_id <= 0) {
        return array('ok' => false, 'error' => lang('The direct message could not be started.'), 'channel_id' => 0);
    }

    foreach (array($me, $user_id) as $member) {
        db("INSERT IGNORE INTO ws_channel_members (channel_id, user_id, role, last_read_id, notify, joined_at)
            VALUES ('" . $channel_id . "', '" . $member . "', 'member', 0, 'all', '" . $now . "')");
    }

    ws_channel_membership_forget();

    $keep = ws_direct_pair_ids($me, $user_id)[0] ?? $channel_id;

    if ($keep !== $channel_id) {
        db("DELETE FROM ws_channels WHERE id = '" . $channel_id . "' AND kind = 'direct' AND last_message_id = 0");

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
 * The person's direct messages that hold a line, newest line first, each
 * with the other person's brief (name, picture, presence) and the unread
 * count.
 *
 * @param array $viewer ws_viewer()
 * @param string $after the condition of a page after a cursor (api_list_after_sql())
 * @param array|null $last by reference: the last row read when others follow it
 * @return array[] channel_id, last_message_id, last_message_at, unread, read_only, person
 */
function ws_directs_for($viewer, $after = '', &$last = null)
{
    $last = null;

    if (empty($viewer['member']) || !ws_direct_on()) {
        return array();
    }

    $me = (int) $viewer['id'];
    $rows = (array) db_items("SELECT c.id, c.last_message_id, c.last_message_at, c.archived_at, o.user_id AS other_id,
            (SELECT COUNT(*) FROM ws_messages msg
                WHERE msg.channel_id = c.id AND msg.id > m.last_read_id AND msg.deleted_at = 0
                AND msg.sender_kind <> 'system' AND NOT (msg.sender_kind = 'user' AND msg.sender_id = '" . $me . "')"
                // A group of files counts once, by its head, as in a channel.
                . ws_file_group_counted_sql('msg')
                // A message deleted for oneself is no longer there to read.
                . ws_unread_hidden_sql($me, 'msg') . ") AS unread
        FROM ws_channel_members m
        INNER JOIN ws_channels c ON c.id = m.channel_id AND c.kind = 'direct' AND c.last_message_id > 0
        INNER JOIN ws_channel_members o ON o.channel_id = c.id AND o.user_id <> '" . $me . "'
        WHERE m.user_id = '" . $me . "'" . $after . "
        ORDER BY c.last_message_at DESC, c.id DESC
        LIMIT " . (WS_DIRECTS_MAX + 1));

    if (count($rows) > WS_DIRECTS_MAX) {
        $rows = array_slice($rows, 0, WS_DIRECTS_MAX);
        $last = end($rows);
    }

    if (!$rows) {
        return array();
    }

    $people = array();
    $ids = array_values(array_unique(array_map(function ($row) {
        return (int) $row['other_id'];
    }, $rows)));

    foreach ((array) db_items(ws_people_select() . " WHERE u.user_id IN (" . implode(',', $ids) . ")") as $person) {
        $people[(int) $person['id']] = ws_person_brief($person);
    }

    $team = ws_members_among($ids);
    $disabled = ws_disabled_ids($ids);
    $out = array();

    foreach ($rows as $row) {
        $other = (int) $row['other_id'];

        if (!isset($people[$other])) {
            continue;
        }

        $out[] = array(
            'channel_id'      => (int) $row['id'],
            'last_message_id' => (int) $row['last_message_id'],
            'last_message_at' => (int) $row['last_message_at'],
            'unread'          => (int) $row['unread'],
            'read_only'       => ((int) $row['archived_at'] > 0) || empty($team[$other]) || in_array($other, $disabled, true),
            'person'          => $people[$other],
        );
    }

    return $out;
}

/** The direct messages the Workspace list shows before "Show all (n)". */
define('WS_DIRECTS_SHOWN', 20);

/**
 * A person as a direct message shows them: the brief, and under the name
 * "Online" or when they were last seen, in the chat's words
 * (pg_chat_last_seen_label()).
 *
 * @param array $row a ws_people_select() row
 * @return array ws_person_brief() with last_seen, last_seen_exact
 */
function ws_direct_person($row)
{
    $seen = (int) ($row['online_timestamp'] ?? 0);

    return ws_person_brief($row) + array(
        'last_seen'       => function_exists('pg_chat_last_seen_label') ? pg_chat_last_seen_label($seen) : '',
        'last_seen_exact' => function_exists('pg_chat_last_seen_exact') ? pg_chat_last_seen_exact($seen) : '',
    );
}

/**
 * What the channel view draws of a direct message for one of its people:
 * the other person (picture, name, presence or last seen), whether they are
 * still of the team, and whether the talk is read only.
 *
 * @param array $viewer  ws_viewer()
 * @param array $channel ws_channels row of kind direct
 * @return array|null null for any other channel
 */
function ws_direct_present($viewer, $channel)
{
    if (!ws_channel_is_direct($channel)) {
        return null;
    }

    $other = ws_direct_other_id($channel, (int) $viewer['id']);
    $row = ($other > 0) ? db_item(ws_people_select() . " WHERE u.user_id = '" . $other . "'") : null;
    $team = ($other > 0) && ws_direct_reachable($other);

    return array(
        'person'    => is_array($row) ? ws_direct_person($row) : array('id' => $other, 'name' => lang('Former user'), 'avatar' => '', 'presence' => 'offline', 'last_seen' => '', 'last_seen_exact' => ''),
        'gone'      => !$team,
        'read_only' => !ws_can_post_channel($viewer, $channel),
        'commands'  => array_keys(ws_direct_commands()),
        'command_texts' => ws_direct_command_texts(),
    );
}

/**
 * The people "New direct message" offers: the team but the reader, those
 * online first, then away, then the rest, each part in the order given
 * (by name). Pure.
 *
 * @param array[] $people ws_direct_person() rows
 * @param int     $me     the reader
 * @return array[]
 */
function ws_direct_people_order($people, $me)
{
    $rank = array('online' => 0, 'away' => 1);
    $rows = array();

    foreach (array_values((array) $people) as $index => $person) {
        if ((int) ($person['id'] ?? 0) === (int) $me) {
            continue;
        }

        $rows[] = array($rank[$person['presence'] ?? ''] ?? 2, $index, $person);
    }

    usort($rows, function ($a, $b) {
        return ($a[0] - $b[0]) ?: ($a[1] - $b[1]);
    });

    return array_map(function ($row) {
        return $row[2];
    }, $rows);
}

/**
 * The people "New direct message" offers the reader (ws_direct_people_order()).
 *
 * @param array $viewer ws_viewer()
 * @param bool $cut by reference: there are more than were returned
 * @return array[]
 */
function ws_direct_people($viewer, &$cut = false)
{
    $cut = false;

    if (empty($viewer['member']) || !ws_direct_on()) {
        return array();
    }

    $rows = (array) db_items(ws_people_select() . "
        WHERE " . ws_team_condition() . "
        ORDER BY c.first_name, c.last_name, u.user_username
        LIMIT 1001");
    $cut = (count($rows) > 1000);
    $rows = array_slice($rows, 0, 1000);

    return ws_direct_people_order(array_map('ws_direct_person', $rows), (int) $viewer['id']);
}

/**
 * Whether "New direct message" offers its second group "Other accounts":
 * staff (role 2 and above it) while the chat is on. Pure.
 *
 * @param int  $role    the reader's role
 * @param bool $chat_on pg_chat_enabled()
 * @return bool
 */
function ws_direct_others_offered($role, $chat_on)
{
    return $chat_on && ((int) $role <= 2);
}

/**
 * "Other accounts" of New direct message: the panel accounts outside the
 * team the chat lets the reader talk with (pg_chat_online_users()), as the
 * picker draws a person. Choosing one starts a chat conversation in the
 * frame (workspace.php?chat_with=N).
 *
 * @return array[]
 */
function ws_direct_others()
{
    require_once(PG_FUNCTIONS_DIR . '/chat.php');

    return array_map(function ($person) {
        return array(
            'id'          => (int) $person['id'],
            'name'        => (string) $person['name'],
            'username'    => (string) ($person['username'] ?? ''),
            'title'       => (string) ($person['role_label'] ?? ''),
            'avatar'      => $person['avatar'] ?? '',
            'avatar_kind' => $person['avatar_kind'] ?? '',
            'initials'    => $person['initials'] ?? '',
            'tone'        => (int) ($person['tone'] ?? 0),
            'presence'    => (string) ($person['presence'] ?? 'offline'),
            'last_seen'   => (string) ($person['last_seen'] ?? ''),
        );
    }, (array) pg_chat_online_users());
}

/**
 * The Workspace list's "Direct messages": the rows of ws_directs_for() as
 * the list draws them, and their unread sum, which the Workspace row's
 * count adds. Pure.
 *
 * @param array[] $directs ws_directs_for()
 * @return array rows, unread, shown (how many show before "Show all (n)")
 */
function ws_direct_side($directs)
{
    $rows = array();
    $unread = 0;

    foreach ((array) $directs as $direct) {
        $person = (array) ($direct['person'] ?? array());
        $rows[] = array(
            'id'        => (int) $direct['channel_id'],
            'unread'    => (int) $direct['unread'],
            'read_only' => !empty($direct['read_only']),
            'person'    => $person,
        );
        $unread += (int) $direct['unread'];
    }

    return array('rows' => $rows, 'unread' => $unread, 'shown' => WS_DIRECTS_SHOWN);
}

/**
 * What a direct message does with every action of ws_handle_action() that
 * takes a channel: "message" answers; "item" (it makes or reads an item: a
 * task, a poll, a note, a discussion, a flow, a summary) and "manage" (it
 * manages the channel) are refused. An action missing here is refused on a
 * direct message too (ws_direct_refusal()). Pure.
 *
 * @return array action => message | item | manage
 */
function ws_direct_action_classes()
{
    return array(
        // Messages: send, edit and delete one's own, a reply, a reaction, a
        // file and a group of files, voice, mark read and unread, the
        // notify choice, search in the talk, the sync, a call.
        'ws_channel_get'       => 'message',
        'ws_channel_open'      => 'message',
        'ws_channel_unread'    => 'message',
        'ws_messages_before'   => 'message',
        'ws_messages_after'    => 'message',
        'ws_sync'              => 'message',
        'ws_send'              => 'message',
        'ws_edit'              => 'message',
        'ws_edit_hold'         => 'message',
        'ws_delete'            => 'message',
        'ws_delete_check'      => 'message',
        'ws_react'             => 'message',
        'ws_forward'           => 'message',
        'ws_message_seen'      => 'message',
        'ws_link_preview_remove' => 'message',
        'ws_attach'            => 'message',
        'ws_library_attach'    => 'message',
        'ws_file_group_done'   => 'message',
        'ws_file_office'       => 'message',
        'ws_file_office_save'  => 'message',
        'ws_file_text'         => 'message',
        'ws_file_text_save'    => 'message',
        'ws_file_history'      => 'message',
        'ws_channel_files'     => 'message',
        'ws_saved_replies'     => 'message',
        'ws_channel_notify'    => 'message',
        'ws_search'            => 'message',
        'ws_palette'           => 'message',
        'ws_person_card'       => 'message',
        'ws_call_start'        => 'message',
        'ws_call_join'         => 'message',
        'ws_call_sync'         => 'message',

        // Items: none is made in a direct message, so none is read there.
        'ws_brief_recap'       => 'item',
        'ws_mark'              => 'item',
        'ws_thread_start'      => 'item',
        'ws_thread_leave'      => 'item',
        'ws_thread_follow'     => 'item',
        'ws_note_from_message' => 'item',
        'ws_note_share'        => 'item',
        'ws_note_group_share'  => 'item',
        'ws_note_channel_write' => 'item',
        'ws_wtable_channel_new' => 'item',
        'ws_wtable_card_post'  => 'item',
        'ws_note_channel_word' => 'item',
        'ws_note_card_word'    => 'item',
        'ws_file_office_new'   => 'item',
        'ws_file_office_copy'  => 'item',
        'ws_page_source'       => 'item',
        'ws_canvas_versions'   => 'item',
        'ws_canvas_restore'    => 'item',
        'ws_share_link_make'   => 'item',
        'ws_share_link_revoke' => 'item',
        'ws_share_links_stop_all' => 'item',
        'ws_share_link_board_make' => 'item',
        'ws_highlight_set'     => 'item',
        'ws_check'             => 'item',
        'ws_check_task'        => 'item',
        'ws_poll_create'       => 'item',
        'ws_poll_edit'         => 'item',
        'ws_poll_again'        => 'item',
        'ws_poll_close'        => 'item',
        'ws_approval_create'   => 'item',
        'ws_approval_guest_resend' => 'item',
        'ws_approval_guests_send' => 'item',
        'ws_approval_close'    => 'item',
        'ws_ack_request'       => 'item',
        'ws_ack_people'        => 'item',
        'ws_task_save'         => 'item',
        'ws_task_time_unlink'  => 'item',
        'ws_time_rates'        => 'item',
        'ws_time_rates_save'   => 'item',
        'ws_meeting_transfer'  => 'item',
        'ws_channel_customer'  => 'item',
        'ws_channel_customer_history' => 'item',
        'ws_channel_customer_followup' => 'item',
        'ws_channel_summary'   => 'item',
        'ws_conversation_timeline' => 'item',
        'ws_channel_decisions' => 'item',
        'ws_channel_notes'     => 'item',
        'ws_channel_tasks'     => 'item',
        'ws_task_bin'          => 'item',
        'ws_channel_board'     => 'item',
        'ws_command_suggest'   => 'item',
        'ws_scheduled_message_save' => 'item',
        'ws_memory_save'       => 'item',
        'ws_record_create'     => 'item',
        'ws_record_fields_save' => 'item',
        'ws_mail_new'          => 'item',
        'ws_flow_run_start'    => 'item',
        'ws_flow_quick_setup'  => 'item',
        'ws_flow_quick_check'  => 'item',

        // Managing a channel: a direct message has no settings, members,
        // pins, groups, versions, assistants or links of its own.
        'ws_channel_update'    => 'manage',
        'ws_channel_archive'   => 'manage',
        'ws_channel_audit'     => 'manage',
        'ws_channel_board_rule_set' => 'manage',
        'ws_channel_stage_add' => 'manage',
        'ws_channel_stage_change' => 'manage',
        'ws_channel_stage_move' => 'manage',
        'ws_channel_stage_delete' => 'manage',
        'ws_channel_share'     => 'manage',
        'ws_share_end'         => 'manage',
        'ws_guest_start'       => 'manage',
        'ws_guest_end'         => 'manage',
        'ws_template_apply'    => 'manage',
        'ws_template_from_channel' => 'manage',
        'ws_channel_members_add' => 'manage',
        'ws_channel_member_remove' => 'manage',
        'ws_channel_owner'     => 'manage',
        'ws_channel_join'      => 'manage',
        'ws_channel_leave'     => 'manage',
        'ws_channel_make_public' => 'manage',
        'ws_channel_make_private' => 'manage',
        'ws_pin'               => 'manage',
        'ws_pin_hide'          => 'manage',
        'ws_channel_eras'      => 'manage',
        'ws_channel_clear'     => 'manage',
        'ws_talk_compress'     => 'manage',
        'ws_talk_new'          => 'manage',
        'ws_talk_limit'        => 'manage',
        // A direct message keeps its own choice whether an assistant may
        // remember its asker's talk (assistant_talk_channel.php).
        'ws_talk_memory_choose' => 'message',
        'ws_talk_memory_list'  => 'message',
        'ws_channel_era_rename' => 'manage',
        'ws_channel_group'     => 'manage',
        'ws_channel_pin'       => 'manage',
        'ws_channel_claude'    => 'manage',
        'ws_channel_ai'        => 'manage',
        'ws_channel_voice'     => 'manage',
        'ws_mcp_disconnect_me' => 'manage',
    );
}

/**
 * The class of one action on a direct message, '' when it is not classed.
 * Pure.
 *
 * @param string $action
 * @return string message | item | manage | ''
 */
function ws_direct_action_class($action)
{
    return (string) (ws_direct_action_classes()[(string) $action] ?? '');
}

/**
 * Why an action may not touch this channel: '' for any channel but a
 * direct message, and for an action classed as a message. Pure.
 *
 * @param array|null $channel
 * @param string     $action
 * @return string
 */
function ws_direct_refusal($channel, $action)
{
    if (!ws_channel_is_direct($channel) || (ws_direct_action_class($action) === 'message')) {
        return '';
    }

    return lang('A direct message takes messages only.');
}

/**
 * Why an action that makes an item or manages a channel is refused before
 * it starts: the channel it names (channel_id), or the channel of the
 * message it names (message_id), is a direct message. '' otherwise; a
 * message action reads nothing.
 *
 * @param string $action
 * @param array  $request
 * @return string
 */
function ws_direct_request_refusal($action, $request)
{
    if (!in_array(ws_direct_action_class($action), array('item', 'manage'), true)) {
        return '';
    }

    $channel_id = (int) ($request['channel_id'] ?? 0);

    if (($channel_id <= 0) && ((int) ($request['message_id'] ?? 0) > 0)) {
        $channel_id = (int) db_value("SELECT channel_id FROM ws_messages WHERE id = '" . (int) $request['message_id'] . "'");
    }

    return ($channel_id > 0) ? ws_direct_refusal(ws_channel($channel_id), $action) : '';
}

/**
 * The panel actions that answer on a site whose Workspace is off while
 * direct messages are on (ws_direct_on()): the screen's bootstrap, the sync
 * and the tick, the list in the main menu (ws_side), New direct message's
 * people (ws_direct_people) and every action ws_direct_action_classes()
 * classes as a message but the two that reach past the talk: Forward (to a
 * channel or a note) and the workspace search box (ws_palette). Each one
 * that names a channel, a message or a call answers only for a direct
 * message (ws_talk_request_refusal()). Pure.
 *
 * @return string[]
 */
function ws_talk_actions_without_workspace()
{
    $actions = ws_talk_actions_without_channel();

    foreach (ws_direct_action_classes() as $action => $class) {
        if (($class === 'message') && !in_array($action, array('ws_forward', 'ws_palette'), true) && !in_array($action, $actions, true)) {
            $actions[] = $action;
        }
    }

    return $actions;
}

/**
 * The actions of ws_talk_actions_without_workspace() that may name no
 * channel: with the Workspace off they carry direct messages only. Pure.
 *
 * @return string[]
 */
function ws_talk_actions_without_channel()
{
    return array('ws_bootstrap', 'ws_sync', 'ws_tick', 'ws_side', 'ws_direct_people');
}

/**
 * The channel a talk action names: channel_id, else the channel of
 * message_id, else that of call_id; 0 for none.
 *
 * @param array $request
 * @return int
 */
function ws_talk_request_channel_id($request)
{
    $channel_id = (int) ($request['channel_id'] ?? 0);

    if (($channel_id <= 0) && ((int) ($request['message_id'] ?? 0) > 0)) {
        $channel_id = (int) db_value("SELECT channel_id FROM ws_messages WHERE id = '" . (int) $request['message_id'] . "'");
    }

    if (($channel_id <= 0) && ((int) ($request['call_id'] ?? 0) > 0) && function_exists('ws_call')) {
        $call = ws_call((int) $request['call_id']);
        $channel_id = $call ? (int) $call['channel_id'] : 0;
    }

    return $channel_id;
}

/**
 * Why a talk action let through with the Workspace off may not run: it
 * names no direct message. '' for one that may name none
 * (ws_talk_actions_without_channel()) while it names none, and for one
 * naming a direct message; the Workspace's sentence otherwise.
 *
 * @param string $action
 * @param array  $request
 * @return string
 */
function ws_talk_request_refusal($action, $request)
{
    $channel_id = ws_talk_request_channel_id($request);

    if (($channel_id <= 0) && in_array((string) $action, ws_talk_actions_without_channel(), true)) {
        return '';
    }

    return (($channel_id > 0) && ws_channel_is_direct(ws_channel($channel_id))) ? '' : lang('The workspace is not switched on.');
}

/**
 * Is the Workspace off while direct messages are on: the frame then holds
 * talks only (the "Chat" row, the reduced list, the card).
 *
 * @return bool
 */
function ws_talks_only()
{
    return !ws_enabled() && ws_direct_on();
}

/**
 * May an address of workspace.php open with the Workspace off: a talk
 * (?channel=N with ?message=N), ?direct=N, ?new=direct, or nothing. A view,
 * a panel, a search or any other part is the Workspace's. The kind of the
 * channel is asked apart. Pure.
 *
 * @param array $get $_GET
 * @return bool
 */
function ws_talks_address_allowed($get)
{
    foreach ((array) $get as $key => $value) {
        // chat, chat_with: a talk of the chat's (Site visitors) in the frame.
        if (in_array((string) $key, array('channel', 'message', 'direct', 'chat', 'chat_with'), true)) {
            continue;
        }

        if (((string) $key === 'new') && ((string) $value === 'direct')) {
            continue;
        }

        return false;
    }

    return true;
}

/**
 * The talk of the chat's that workspace.php was asked to open in the
 * channel view's place: ?chat=N a conversation, ?chat_with=N a talk with an
 * account outside the team. Null while the chat is off or nothing of it is
 * asked.
 *
 * @param array $get     the query
 * @param bool  $chat_on pg_chat_enabled()
 * @return array|null chat (the id, 0 with chat_with), with
 */
function ws_chat_talk_asked($get, $chat_on)
{
    if (!$chat_on) {
        return null;
    }

    $chat = (string) ($get['chat'] ?? '');
    $with = (int) ($get['chat_with'] ?? 0);

    if (((int) $chat > 0) || ($with > 0)) {
        return array('chat' => ($with > 0) ? 0 : (int) $chat, 'with' => max(0, $with));
    }

    return null;
}

/**
 * The headings of workspace.php with the Workspace off: every view the
 * script swaps to (screenHeading() in workspace.js) reads "Chat", as the
 * page and the menu's row do; the channels, Today and the scheduled lists
 * are the Workspace's. Pure.
 *
 * @param array $headings ws_channels_screen_headings()
 * @return array the same keys, each heading "Chat" with no description
 */
function ws_talks_headings($headings)
{
    $out = array();

    foreach (array_keys((array) $headings) as $key) {
        $out[$key] = array('heading' => lang('Chat'), 'description' => '');
    }

    return $out;
}

/**
 * The card at the foot of the talks-only list: the Workspace gives more.
 * Null once the person closed it (the tour key in user.tours_seen, as the
 * panel keeps a closed hint card); its button leads to the switch in Site
 * Settings only for a person who may change it.
 *
 * @param array $user validate_user()
 * @return array|null key, url ('' without the button)
 */
function ws_talks_card($user)
{
    if (!function_exists('pg_tour_seen') || pg_tour_seen(WS_TALKS_CARD_KEY, $user)) {
        return null;
    }

    $url = '';

    if (!defined('PG_SETTINGS_MENU')) {
        define('PG_SETTINGS_MENU', true);
    }

    include_once(PG_FUNCTIONS_DIR . '/includes/settings/registry.php');

    if (function_exists('pg_settings_may_open') && pg_settings_may_open('features', $user)) {
        $url = OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/' . pg_settings_return_url('features', 'pgset-features');
    }

    return array('key' => WS_TALKS_CARD_KEY, 'url' => $url);
}

/**
 * The way to the Chat switch in Site Settings (Communication › Chat) for a
 * person who may open that screen; '' for anybody else.
 *
 * @param array $user validate_user()
 * @return string
 */
function ws_direct_switch_url($user)
{
    if (!defined('PG_SETTINGS_MENU')) {
        define('PG_SETTINGS_MENU', true);
    }

    include_once(PG_FUNCTIONS_DIR . '/includes/settings/registry.php');

    if (!function_exists('pg_settings_may_open') || !pg_settings_may_open('contact', $user)) {
        return '';
    }

    return OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/' . pg_settings_return_url('contact', 'pgset-chat');
}

/**
 * The Workspace list's "Direct messages are off. Turn on Chat" row: the
 * switch's address while the Workspace is on, direct messages are off and
 * the reader may open the switch ($switch_url not ''); '' otherwise, when
 * the list draws no section for them. Pure.
 *
 * @param bool   $workspace_on ws_enabled()
 * @param bool   $direct_on    ws_direct_on()
 * @param string $switch_url   ws_direct_switch_url()
 * @return string
 */
function ws_direct_door($workspace_on, $direct_on, $switch_url)
{
    return ($workspace_on && !$direct_on) ? (string) $switch_url : '';
}

/**
 * What "New direct message" says when the team has nobody else: the text
 * and, for a person who may add users (a role above Editor), the way to
 * Create User. Null while somebody else is there; a search without a match
 * keeps "Nobody found.". Pure.
 *
 * @param int    $people   the people offered (ws_direct_people())
 * @param int    $role     the reader's role
 * @param string $add_url  the Create User screen
 * @return array|null text, add_label, add_url ('' without the link)
 */
function ws_direct_picker_empty($people, $role, $add_url)
{
    if ((int) $people > 0) {
        return null;
    }

    $may_add = ((int) $role < 3);

    return array(
        'text'      => lang('There is nobody else in the team yet.'),
        'add_label' => $may_add ? lang('Add a user') : '',
        'add_url'   => $may_add ? (string) $add_url : '',
    );
}

/**
 * The bell menu of a direct message: every message or never. The other
 * person is told of every line as if it named them
 * (ws_direct_notice_tokens()), so "Only when I am mentioned" works there as
 * every message and is not offered. Pure.
 *
 * @return string[]
 */
function ws_direct_notify_choices()
{
    return array('all', 'none');
}

/**
 * The choice the bell menu of a direct message marks: a kept "mentions"
 * is drawn as "all", the one it behaves as there. Pure.
 *
 * @param string $notify ws_channel_members.notify
 * @return string all | none
 */
function ws_direct_notify_shown($notify)
{
    return ((string) $notify === 'none') ? 'none' : 'all';
}

/**
 * The tags a line's notices are sent by: in a direct message the other
 * person is told as if the line mentioned them (once, whatever the line
 * says). Pure.
 *
 * @param array $tokens   ws_tokens() rows
 * @param int   $other_id the other person, 0 for any channel but a direct message
 * @return array
 */
function ws_direct_notice_tokens($tokens, $other_id)
{
    $tokens = (array) $tokens;
    $other_id = (int) $other_id;

    if ($other_id <= 0) {
        return $tokens;
    }

    foreach ($tokens as $token) {
        if ((($token['type'] ?? '') === 'user') && ((int) ($token['id'] ?? 0) === $other_id)) {
            return $tokens;
        }
    }

    $tokens[] = array('sigil' => '@', 'type' => 'user', 'id' => $other_id);

    return $tokens;
}

/**
 * Is a workspace event about a direct message or a talk with an assistant?
 * Such an event is kept from every webhook, flow, scheduled action and
 * outside target (pg_announce(), ws_event()): only its people hear of
 * either.
 *
 * @param string $event
 * @param array  $payload
 * @return bool
 */
function ws_direct_event_quiet($event, $payload)
{
    static $kinds = array();

    if ((strpos((string) $event, 'workspace.') !== 0) && !(function_exists('ws_events_is_own') && ws_events_is_own((string) $event))) {
        return false;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/groups.php');
    $channel_id = ws_webhook_event_channel_id((array) $payload);

    if ($channel_id <= 0) {
        return false;
    }

    if (!array_key_exists($channel_id, $kinds)) {
        $kinds[$channel_id] = (string) db_value("SELECT kind FROM ws_channels WHERE id = '" . $channel_id . "'");
    }

    return in_array($kinds[$channel_id], array('direct', 'assistant'), true);
}

/**
 * The commands "/" offers in a direct message, each with the action it
 * runs: only what ws_direct_action_classes() classes as a message ('' for
 * one that reads nothing, as /help). Pure.
 *
 * @return array command key => action
 */
function ws_direct_commands()
{
    return array(
        'search' => 'ws_search',
        'notify' => 'ws_channel_notify',
        'help'   => '',
    );
}

/**
 * The "/" list's words for the commands of a direct message, which says
 * "this conversation" where a channel's say "this channel". Pure but for
 * lang().
 *
 * @return array command key => description, example
 */
function ws_direct_command_texts()
{
    return array(
        'search' => array(
            'description' => lang('Opens the search on this conversation with the words. Nothing is posted.'),
            'example'     => lang('/search invoice March'),
        ),
        'notify' => array(
            'description' => lang('Sets your notifications of this conversation: all or never. Without a word it says the one in force.'),
            'example'     => lang('/notify never'),
        ),
        'help'   => array(
            'description' => lang('Lists the commands of this conversation and what they do.'),
            'example'     => lang('/help'),
        ),
    );
}

/**
 * The words of direct messages in the channel view (workspace.js).
 *
 * @return array key => text
 */
function ws_direct_js_strings()
{
    return array(
        'dm_title'     => lang('Direct messages'),
        'dm_new'       => lang('New direct message'),
        'dm_find'      => lang('Search a person'),
        'dm_none'      => lang('Nobody found.'),
        'dm_team'      => lang('The team'),
        'dm_others'    => lang('Other accounts'),
        'dm_last_seen' => lang('Last seen'),
        'dm_notify'    => lang('Notifications'),
        // The way back to the list on a phone with the Workspace off.
        'dm_back'      => lang('Chat'),
        'dm_start'     => ws_js_template('This is the start of your direct messages with {var:1}.', 1),
        'dm_gone'      => ws_js_template('{var:1} is no longer in the team. The talk can still be read.', 1),
    );
}
