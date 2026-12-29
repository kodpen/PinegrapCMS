<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace: a person's talks with the assistants as the Workspace shows
 * them. The list's group "Assistants" below "Direct messages" (one row for
 * each assistant the person may ask, and for each old talk whose model
 * assistant can be asked no more, with its picture, name, the last line's
 * time and an unread dot), the address workspace.php?assistant=<tag>
 * that opens a talk in the conversation's place, the talk's lines read up
 * to the newest when a screen shows them, and a search hit's mark.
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
 * The assistants this person may ask, in the list's order (Pinegrap AI,
 * then Claude, then the model assistants): known, switched on with their
 * application, while the schema knows talks and "May use assistants" is theirs. Empty otherwise.
 *
 * @param array $viewer ws_viewer()
 * @return array[] key, name, avatar, avatar_kind or ai (ws_agent_face())
 */
function ws_talk_side_assistants($viewer)
{
    if (empty($viewer['member']) || !ws_talk_ready() || !ws_user_may_use_assistants((int) ($viewer['id'] ?? 0))) {
        return array();
    }

    $assistants = function_exists('ws_assistants') ? ws_assistants() : array();
    $out = array();

    foreach (ws_talk_assistants() as $key) {
        if (isset($assistants[$key]) && ws_talk_assistant_on($key)) {
            $out[] = array(
                'key'    => $key,
                'name'   => ws_talk_assistant_name($key),
            ) + ws_assistant_face($key);
        }
    }

    return $out;
}

/**
 * The person's talks with the assistants, one read for all: each talk's
 * newest line and how many lines past the person's mark are not theirs
 * (the assistant's answers). The oldest row of an assistant wins, as
 * ws_talk_ids() keeps it.
 *
 * @param array $viewer ws_viewer()
 * @return array tag => id, last_message_id, last_message_at, unread
 */
function ws_talk_side_talks($viewer)
{
    $me = (int) ($viewer['id'] ?? 0);

    if (($me <= 0) || !ws_talk_ready()) {
        return array();
    }

    $rows = (array) db_items("SELECT c.id, c.assistant, c.last_message_id, c.last_message_at,
            (SELECT COUNT(*) FROM ws_messages msg
                WHERE msg.channel_id = c.id AND msg.id > m.last_read_id AND msg.deleted_at = 0
                AND msg.sender_kind <> 'system' AND NOT (msg.sender_kind = 'user' AND msg.sender_id = '" . $me . "')"
                // A group of files counts once, by its head, as in a channel.
                . ws_file_group_counted_sql('msg') . ") AS unread
        FROM ws_channel_members m
        INNER JOIN ws_channels c ON c.id = m.channel_id AND c.kind = 'assistant' AND c.created_by = '" . $me . "'
        WHERE m.user_id = '" . $me . "'
        ORDER BY c.id");

    $out = array();

    foreach ($rows as $row) {
        $key = (string) $row['assistant'];

        if (ws_talk_assistant_known($key) && !isset($out[$key])) {
            $out[$key] = array(
                'id'              => (int) $row['id'],
                'last_message_id' => (int) $row['last_message_id'],
                'last_message_at' => (int) $row['last_message_at'],
                'unread'          => (int) $row['unread'],
            );
        }
    }

    return $out;
}

/**
 * The old talks to read: those of a model assistant that was removed,
 * switched off or whose test no longer holds, while they hold a line. They
 * take no new one (ws_talk_can_post()).
 *
 * @param array   $viewer ws_viewer()
 * @param array[] $talks  ws_talk_side_talks()
 * @return array[] key, name, avatar, avatar_kind or ai (ws_agent_face())
 */
function ws_talk_side_closed($viewer, $talks)
{
    if (empty($viewer['member']) || !ws_user_may_use_assistants((int) ($viewer['id'] ?? 0))) {
        return array();
    }

    $out = array();

    foreach ((array) $talks as $key => $talk) {
        if (($talk['last_message_id'] > 0) && (ws_talk_model_id($key) > 0) && !ws_talk_assistant_on($key)) {
            $out[] = array('key' => (string) $key, 'name' => ws_talk_assistant_name($key)) + ws_assistant_face($key);
        }
    }

    return $out;
}

/**
 * The words of a row's time: the hour today, else the day line's words
 * ("Yesterday", a day). '' for a talk with no line. Pure but for lang().
 *
 * @param int $timestamp the last line's time, 0 for none
 * @param int $now
 * @return string
 */
function ws_talk_side_time($timestamp, $now)
{
    $timestamp = (int) $timestamp;

    if ($timestamp <= 0) {
        return '';
    }

    if (date('Y-m-d', $timestamp) === date('Y-m-d', (int) $now)) {
        return pg_short_time_text($timestamp, 'time');
    }

    return ws_talk_day_label($timestamp, $now);
}

/**
 * The list's group "Assistants": one row for each assistant the person may
 * ask, whether they have talked yet or not, each with the last line's time
 * and whether an answer waits unread; null when there is none to ask, so
 * the group is not drawn. Pure but for ws_talk_side_time().
 *
 * @param array[] $assistants ws_talk_side_assistants()
 * @param array   $talks      ws_talk_side_talks()
 * @param int     $now
 * @return array|null rows (key, name, avatar, avatar_kind, channel: the talk's id, unread, time)
 */
function ws_talk_side($assistants, $talks, $now)
{
    if (!$assistants) {
        return null;
    }

    $rows = array();

    foreach ($assistants as $assistant) {
        $talk = $talks[$assistant['key']] ?? null;
        $has_line = $talk && ($talk['last_message_id'] > 0);

        $rows[] = array(
            'key'     => (string) $assistant['key'],
            'name'    => (string) $assistant['name'],
            'avatar'  => (string) $assistant['avatar'],
            'avatar_kind' => (string) ($assistant['avatar_kind'] ?? ''),
            'channel' => $talk ? (int) $talk['id'] : 0,
            'unread'  => $has_line && ($talk['unread'] > 0),
            'time'    => $has_line ? ws_talk_side_time($talk['last_message_at'], $now) : '',
        );
    }

    return array('rows' => $rows);
}

/**
 * The group for the list's payload and the channel screen's first read.
 *
 * @param array $viewer ws_viewer()
 * @return array|null ws_talk_side()
 */
function ws_talk_side_for($viewer)
{
    if (empty($viewer['member']) || !ws_talk_ready() || !ws_user_may_use_assistants((int) ($viewer['id'] ?? 0))) {
        return null;
    }

    $talks = ws_talk_side_talks($viewer);

    return ws_talk_side(array_merge(ws_talk_side_assistants($viewer), ws_talk_side_closed($viewer, $talks)), $talks, time());
}

/**
 * The assistant workspace.php?assistant=<tag> asks for, when this person
 * may ask it; '' otherwise, and the screen opens as it would without it.
 * An empty or unknown tag takes the first assistant of the list, so the top
 * bar's button needs no choice. A model assistant that is not in the list is
 * given back: the person's old talk with it opens to read, or the first
 * assistant's when there is none (pg_assistant_talk_open()). Pure.
 *
 * @param array   $query      $_GET
 * @param array[] $assistants ws_talk_side_assistants()
 * @return string
 */
function ws_talk_side_asked($query, $assistants)
{
    if (!isset($query['assistant']) || !$assistants) {
        return '';
    }

    $asked = is_string($query['assistant']) ? $query['assistant'] : '';

    foreach ($assistants as $assistant) {
        if ($assistant['key'] === $asked) {
            return $asked;
        }
    }

    return (ws_talk_model_id($asked) > 0) ? $asked : (string) $assistants[0]['key'];
}

/**
 * The person has read their talk up to its newest line: a screen that
 * shows the talk (the panel's Assistant column) read it. The unread
 * dot goes.
 *
 * @param array $viewer  ws_viewer()
 * @param array $channel the talk, read through ws_talk_find()
 */
function ws_talk_side_read($viewer, $channel)
{
    if (ws_channel_is_assistant_talk($channel) && ((int) ($channel['last_message_id'] ?? 0) > 0)) {
        ws_channel_mark_read((int) $channel['id'], (int) $viewer['id'], (int) $channel['last_message_id']);
    }
}

/**
 * A search hit of the Workspace marked with its talk's assistant, so the
 * results draw it under "Assistants" and open the talk rather than a
 * channel. Only the person reads a talk (ws_can_read_channel()), so only
 * their own lines come here. Pure.
 *
 * @param array      $hit     ws_message_payloads() row
 * @param array|null $channel its ws_channel() row
 * @return array the hit, with assistant (the tag) and assistant_name on a talk's line
 */
function ws_talk_side_search_hit($hit, $channel)
{
    if (ws_channel_is_assistant_talk($channel) && ws_talk_assistant_known((string) ($channel['assistant'] ?? ''))) {
        $hit['assistant'] = (string) $channel['assistant'];
        $hit['assistant_name'] = ws_talk_assistant_name($channel['assistant']);
    }

    return $hit;
}

/**
 * The words of the talks in the Workspace's screen (workspace.js); the talk
 * itself, in the Assistant column, brings its own from assistant_talk_open.
 *
 * @return array key => text
 */
function ws_talk_side_js_strings()
{
    return array(
        'as_title' => lang('Assistants'),
        // A record dragged into a writing box, and a row menu's way to the
        // talk with the record's tag (assets/js/workspace_ref_drag.js).
        'as_ask'   => lang('Ask the assistant'),
        'as_drop'  => lang('Drop to talk about it'),
        'as_left'  => lang('Left out: {var:1}. A box takes {var:2} records at a time.'),
    );
}
