<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace: a reply a person writes in a channel under their own question
 * while the assistant works on it. It goes into the running request as a
 * line of a talk does (assistant_talk_added.php, which keeps it, tells it
 * and asks it afterwards when it came too late). Here is what only a
 * channel needs: which request a reply belongs to, who may still be read
 * there, and the mark and the short answer the channel's readers see.
 *
 * Only the one who asked adds to their request. Another member's, a guest's
 * and an application's reply, and a reply that tags another assistant, stay
 * what they are.
 *
 * Loaded by its callers alone (messages.php, actions.php,
 * assistant_talk_added.php).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assistant_talk_added.php');

/** How many replies deep a line may stand under the question it adds to. */
define('WS_CHANNEL_ADDED_DEEP', 5);

/**
 * The assistants and agents a line names, as requests carry them (claude,
 * ai, mcp, agent:<id>, model:<id>); everyone for @everyone.
 *
 * @param array  $channel
 * @param string $body the line, its tokens normalised
 * @return string[]
 */
function ws_channel_added_named($channel, $body)
{
    return array_keys(array_filter(array(
        'claude'   => ws_claude_asked($body),
        'ai'       => ws_ai_asked($body),
        'mcp'      => ws_mcp_ask_server($body) !== null,
        'everyone' => ws_message_everyone($body),
    ) + array_fill_keys(ws_thread_agents_named(ws_agent_reach_rows($channel), $body), true)));
}

/**
 * Whether a line may go to an assistant's request: it names nobody, or that
 * assistant alone. Pure.
 *
 * @param string[] $named ws_channel_added_named()
 * @param string   $agent the request's
 * @return bool
 */
function ws_channel_added_is_for($named, $agent)
{
    return !array_diff($named, array((string) $agent));
}

/**
 * Whether one of a person's messages stands under another of theirs in the
 * same channel. Pure.
 *
 * @param array|null $up   the message above
 * @param array      $line
 * @return bool
 */
function ws_channel_added_same($up, $line)
{
    return ws_message_by_person($up) && ((int) $up['sender_id'] === (int) $line['sender_id']) && ((int) $up['channel_id'] === (int) $line['channel_id']);
}

/**
 * The requests of some questions, and those their late replies were asked
 * as, on down the row: each late one is asked of the same assistant for the
 * same person, and may leave late ones of its own.
 *
 * @param int[] $questions message ids
 * @param int   $newest    no reply after this one is looked for: one asked by it has none
 * @param int   $settle    the person whose own late replies left by a cut process are asked first, 0 for nobody
 * @return array[] request id => id, message_id, requested_by, status, agent, entries (ws_talk_added_of()), held (every reply the row to it holds)
 */
function ws_channel_added_requests($questions, $newest, $settle = 0)
{
    $out = array();
    $from = array();

    while ($questions) {
        $rows = (array) db_items("SELECT id, message_id, requested_by, status, agent FROM ws_ai_requests
            WHERE message_id IN (" . implode(',', array_map('intval', $questions)) . ") AND agent <> 'mcp' ORDER BY id");
        $late = array();

        foreach ($rows as $row) {
            $id = (int) $row['id'];
            $whose = $row['agent'] . '/' . (int) $row['requested_by'];

            if (isset($out[$id]) || ($from && !isset($from[(int) $row['message_id']][$whose]))) {
                continue;
            }

            if (((int) $row['requested_by'] === (int) $settle) && in_array((string) $row['status'], array('answered', 'failed'), true)) {
                ws_talk_added_settle($id);
            }

            $entries = ws_talk_added_of(ws_talk_work_file($id));
            $held = array_keys($entries + array_flip($from[(int) $row['message_id']][$whose] ?? array()));
            $out[$id] = $row + array('entries' => $entries, 'held' => $held);

            foreach ($entries as $line => $entry) {
                if ($entry['late'] && ($line < (int) $newest)) {
                    $late[$line][$whose] = $held;
                }
            }
        }

        $from = $late;
        $questions = array_keys($late);
    }

    return $out;
}

/**
 * The requests a reply adds to: those an assistant holds now for the
 * question it stands under, or for a reply that question asked late. Between
 * the reply and the question stand only replies held already.
 *
 * @param array $line ws_message()
 * @return array[] ws_ai_requests, the nearest question's first
 */
function ws_channel_added_open($line)
{
    // Claimed: until then the brief reads the channel's latest messages.
    $open = array_column((array) db_items("SELECT * FROM ws_ai_requests
        WHERE channel_id = '" . (int) $line['channel_id'] . "' AND requested_by = '" . (int) $line['sender_id'] . "'
            AND status IN ('sent', 'running') AND claimed_at > 0 AND agent <> 'mcp' ORDER BY id"), null, 'id');

    if (!$open) {
        return array();
    }

    ws_ai_cards_load();
    $open = array_filter($open, function ($row) {
        return (ws_ai_made_window($row) === 'channel') && !ws_approval_agent_request_of($row);
    });

    $between = array();
    $found = array();
    $up = $line;

    for ($deep = 0; (count($found) < count($open)) && ($deep < WS_CHANNEL_ADDED_DEEP); $deep++) {
        $up = ((int) $up['parent_id'] > 0) ? ws_message((int) $up['parent_id']) : null;

        if (!ws_channel_added_same($up, $line)) {
            break;
        }

        foreach (array_intersect_key(ws_channel_added_requests(array((int) $up['id']), (int) $line['id']), $open) as $id => $row) {
            if (!array_diff($between, $row['held'])) {
                $found += array($id => $open[$id]);
            }
        }

        $between[] = (int) $up['id'];
    }

    return array_values($found);
}

/**
 * Takes a reply just written into the work of the assistants it adds to.
 *
 * @param array    $viewer     its writer
 * @param array    $channel    no talk with an assistant
 * @param int      $message_id
 * @param string   $body       its tokens normalised
 * @param string[] $skip       assistants the same save asked already, or holds
 * @return string[] the request values that took it: they are not asked again
 */
function ws_channel_added_join($viewer, $channel, $message_id, $body, $skip = array())
{
    $line = ws_message((int) $message_id);

    if (!ws_message_by_person($line) || ((int) $line['parent_id'] <= 0) || ((int) $line['sender_id'] !== (int) ($viewer['id'] ?? 0))) {
        return array();
    }

    $rows = ws_channel_added_open($line);
    $named = $rows ? ws_channel_added_named($channel, $body) : array();
    $joined = array();

    foreach ($rows as $row) {
        $agent = (string) $row['agent'];

        if (!in_array($agent, $skip, true) && !in_array($agent, $joined, true) && ws_channel_added_is_for($named, $agent)
            && ws_channel_added_reads($viewer, $channel, $agent) && (ws_talk_added_join_row($viewer, $channel, $message_id, $row) > 0)) {
            $joined[] = $agent;
        }
    }

    return $joined;
}

/**
 * The assistants a reply still waits for: an edit that names one of them
 * asks it nothing more, it reads the line as it stands.
 *
 * @param int $message_id
 * @return string[] request values
 */
function ws_channel_added_waits($message_id)
{
    $line = ws_message((int) $message_id);

    if (!ws_message_by_person($line) || ((int) $line['parent_id'] <= 0)) {
        return array();
    }

    return array_column(array_filter(ws_channel_added_open($line), function ($row) use ($line) {
        $entry = ws_talk_added_of(ws_talk_work_file((int) $row['id']))[(int) $line['id']] ?? null;

        return $entry && (ws_talk_added_mark($entry, (string) $row['status']) === 'waiting');
    }), 'agent');
}

/**
 * Whether the asker's lines in a channel are still given to an assistant:
 * the asker reads the channel, and it may be asked there.
 *
 * @param array  $asker   ws_ai_viewer()
 * @param array  $channel
 * @param string $agent   the request's
 * @return bool
 */
function ws_channel_added_reads($asker, $channel, $agent)
{
    if (empty($asker['member']) || !ws_can_read_channel($asker, $channel)) {
        return false;
    }

    if (($agent === 'claude') || ($agent === 'ai')) {
        return ws_user_may_use_assistants((int) $asker['id']) && (($agent === 'ai') ? ws_ai_channel_allowed($channel) : ws_claude_channel_allowed($channel));
    }

    return in_array($agent, array_map('ws_agent_request_value', ws_agent_reach_rows($channel)), true);
}

/**
 * Of the entries a step reads, those whose line names another assistant
 * since it was edited: that one was asked by the edit.
 *
 * @param array  $channel
 * @param int[]  $ids
 * @param string $agent the request's
 * @return int[]
 */
function ws_channel_added_elsewhere($channel, $ids, $agent)
{
    return array_values(array_filter($ids, function ($id) use ($channel, $agent) {
        $line = ws_message($id);

        return is_array($line) && !ws_channel_added_is_for(ws_channel_added_named($channel, ws_tokens_normalise((string) $line['body'])), $agent);
    }));
}

/**
 * Asks one late line as an ordinary question of the assistant whose request
 * it was written to.
 *
 * @param array $asker
 * @param array $channel
 * @param array $line    ws_message()
 * @param array $row     the request that ended
 * @return string asked | refused (nothing was asked) | none (not to ask)
 */
function ws_channel_added_ask($asker, $channel, $line, $row)
{
    $agent = (string) $row['agent'];
    $id = (int) $line['id'];
    $body = ws_tokens_normalise(trim((string) $line['body']));

    if (((int) db_value("SELECT COUNT(*) FROM ws_ai_requests WHERE message_id = '" . $id . "' AND agent = '" . e($agent) . "'") > 0)
        || !ws_channel_added_is_for(ws_channel_added_named($channel, $body), $agent)) {
        return 'none';
    }

    if ($agent === 'claude') {
        $asked = ws_claude_after_send($asker, $channel, $id, $body, true);
    } elseif ($agent === 'ai') {
        $asked = ws_ai_after_send($asker, $channel, $id, $body, true);
    } else {
        $asked = (bool) ws_agent_after_send($asker, $channel, $id, $body, $agent);
    }

    return $asked ? 'asked' : 'refused';
}

/**
 * What stands under the replies of a page of a channel's messages. The mark
 * and the words are every reader's; whose reply it is asks for the words.
 *
 * @param array   $viewer
 * @param array[] $rows ws_messages
 * @return array message id => mark (waiting | taken), to (the question whose work has it), short; due (1: the writer's window asks for the short answer)
 */
function ws_channel_added_map($viewer, $rows)
{
    $known = array();
    $next = array();

    foreach ($rows as $row) {
        $known[(int) $row['id']] = $row;

        if (((int) $row['parent_id'] > 0) && ((int) $row['deleted_at'] === 0) && ws_message_by_person($row)) {
            $next[(int) $row['id']] = (int) $row['parent_id'];
        }
    }

    // A talk draws its own (ws_talk_added_marks()).
    if (!$next || ws_channel_is_assistant_talk(ws_channel((int) reset($rows)['channel_id']))) {
        return array();
    }

    $above = array();

    for ($deep = 0; $next && ($deep < WS_CHANNEL_ADDED_DEEP); $deep++) {
        $missing = array_diff(array_unique($next), array_keys($known));

        foreach ($missing ? (array) db_items("SELECT id, parent_id, channel_id, sender_kind, sender_id, via_client_id FROM ws_messages WHERE id IN (" . implode(',', $missing) . ")") : array() as $row) {
            $known[(int) $row['id']] = $row;
        }

        foreach ($next as $id => $parent) {
            unset($next[$id]);

            if (ws_channel_added_same($known[$parent] ?? null, $known[$id])) {
                $above[$parent][] = $id;
                $next += ((int) $known[$parent]['parent_id'] > 0) ? array($id => (int) $known[$parent]['parent_id']) : array();
            }
        }
    }

    $out = array();

    $under = array_values(array_unique(array_merge(array(), ...array_values($above))));

    // A process cut between the end of the work and the asking of its late
    // lines: the writer's own screen asks them.
    foreach ($under ? ws_channel_added_requests(array_keys($above), max($under), defined('PG_API_ENTRY') ? 0 : (int) $viewer['id']) : array() as $row) {
        $own = ((int) $row['requested_by'] === (int) $viewer['id']);
        $entries = $row['entries'];
        $due = ($own && ws_channel_added_speaks((string) $row['agent']) && in_array((string) $row['status'], array('queued', 'sent', 'running'), true)) ? ws_talk_added_short_due($entries) : array();

        foreach (array_intersect($under, array_keys($entries)) as $id) {
            $mark = ((int) $known[$id]['sender_id'] === (int) $row['requested_by']) ? ws_talk_added_mark($entries[$id], (string) $row['status']) : '';

            if ($mark === '') {
                continue;
            }

            $was = $out[$id] ?? array('mark' => $mark, 'to' => (int) $row['message_id'], 'short' => '', 'due' => 0);
            $out[$id] = array(
                // Waiting while one of several assistants has not taken it.
                'mark'  => (($was['mark'] === 'waiting') || ($mark === 'waiting')) ? 'waiting' : 'taken',
                'short' => ($was['short'] !== '') ? $was['short'] : $entries[$id]['said'],
                'due'   => ($was['due'] || in_array($id, $due, true)) ? 1 : 0,
            ) + $was;
        }
    }

    return $out;
}

/**
 * Whether the site can ask the assistant's model for a short answer: Claude
 * and an application work outside it. Pure.
 *
 * @param string $agent the request's
 * @return bool
 */
function ws_channel_added_speaks($agent)
{
    return ($agent === 'ai') || (strpos($agent, 'model:') === 0);
}

/**
 * The short answer under a reply of the viewer's own (assistant_talk_short.php).
 *
 * @param array $viewer
 * @param int   $message_id
 * @return string|null '' for the mark alone, null when it is no reply of theirs
 */
function ws_channel_added_short($viewer, $message_id)
{
    $line = ws_message((int) $message_id);
    $channel = ws_message_by_person($line) ? ws_channel((int) $line['channel_id']) : null;

    if (!is_array($channel) || ((int) $line['deleted_at'] > 0) || ((int) $line['sender_id'] !== (int) $viewer['id'])
        || ws_channel_is_assistant_talk($channel) || !ws_can_read_channel($viewer, $channel)) {
        return null;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assistant_talk_short.php');

    return ws_talk_short($viewer, $channel, (int) $line['id']);
}
