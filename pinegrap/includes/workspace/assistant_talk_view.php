<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace: a person's talk with an assistant as a screen draws it. The
 * lines of the talk for its person, newest last, each with the day and the
 * words of the place it was asked from; whether a request of the talk is
 * still open; stopping it. The panel's Assistant column reads the talk only
 * through these (includes/fn/assistant_panel.php), behind the talk's gates
 * (ws_can_read_channel()).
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
 * How many lines a screen shows of a talk at once: the newest, and as many
 * again each time "Show earlier" is pressed.
 */
if (!defined('WS_TALK_LINES')) {
    define('WS_TALK_LINES', 30);
}

/**
 * How many pages of rows one read of a talk goes back through while every
 * row it meets is left out (deleted, a card decision's line): past them it
 * stops and says earlier ones are left.
 */
if (!defined('WS_TALK_READ_BACK')) {
    define('WS_TALK_READ_BACK', 20);
}

/**
 * The viewer's talk with one assistant when it is there and theirs to read,
 * or null. Nothing is made: a talk is made when its first line is sent.
 *
 * @param array  $viewer    ws_viewer()
 * @param string $assistant ai | claude
 * @return array|null ws_channel() row
 */
function ws_talk_find($viewer, $assistant)
{
    $id = ws_talk_ids((int) ($viewer['id'] ?? 0), $assistant)[0] ?? 0;
    $channel = ($id > 0) ? ws_channel($id) : null;

    return (is_array($channel) && ws_channel_is_assistant_talk($channel) && ws_can_read_channel($viewer, $channel)) ? $channel : null;
}

/**
 * The words of a day line: "Today", "Yesterday", or the day as the planning
 * screens say it, with its year when that is not the year of now. Pure but
 * for lang().
 *
 * @param int $timestamp the line's time
 * @param int $now
 * @return string
 */
function ws_talk_day_label($timestamp, $now)
{
    $day = date('Y-m-d', (int) $timestamp);

    if ($day === date('Y-m-d', (int) $now)) {
        return lang('Today');
    }

    if ($day === date('Y-m-d', strtotime('-1 day', (int) $now))) {
        return lang('Yesterday');
    }

    $label = ws_day_label($day);

    // "Fri 26.09" alone would read as this year's day.
    return (substr($day, 0, 4) !== date('Y', (int) $now)) ? ws_day_label($day, true) : $label;
}

/**
 * What a line says of its file once that was deleted for good, as an
 * exported channel says it: the file's name and that it was deleted. '' for
 * a line without one. Pure.
 *
 * @param array $payload ws_message_payloads() row (file_gone)
 * @return string plain text
 */
function ws_talk_file_gone($payload)
{
    $name = (string) ($payload['file_gone']['name'] ?? '');

    if ($name === '') {
        return '';
    }

    if (function_exists('ws_voice_is_recording') && ws_voice_is_recording($name)) {
        $name = lang('Voice message');
    }

    return $name . ' — ' . lang('This file was deleted.');
}

/**
 * One line of a talk as a screen draws it, from its message payload: whose
 * it is, its markup, its day, the words of its place and where it was
 * asked (panel, studio, canvas, workspace, dashboard: a screen folds the
 * lines asked in another place than its own). A system line (a refusal
 * under the person's words) is drawn as a quiet line; a file the line
 * carries is named with its address, so a file sent with "+" shows in the
 * talk, and one deleted for good is named under the words. Pure but for
 * ws_talk_day_label().
 *
 * @param array  $payload ws_message_payloads() row
 * @param string $place   ws_talk_place_label() of its asked place, '' for none
 * @param int    $now
 * @param string     $origin  ws_talk_place_parse()'s origin, '' for none
 * @param array|null $parent  ws_talk_line_quote() of the line it replies to, null for none
 * @return array id, mine, quiet, html, time, day, day_label, place, origin, file (name, url | null),
 *               parent, reactions (ws_reactions_map()'s groups), can_react, can_edit (the
 *               person's own line the server lets them edit; never an answer or a quiet
 *               line), raw (its words as written, for the edit box), edited, edited_time,
 *               file_gone (ws_talk_file_gone(), which html holds too)
 */
function ws_talk_line($payload, $place, $now, $origin = '', $parent = null)
{
    $timestamp = (int) ($payload['timestamp'] ?? 0);
    $quiet = ((string) ($payload['kind'] ?? '') === 'system');
    $can_edit = !$quiet && !empty($payload['mine']) && !empty($payload['can_edit']);
    $gone = ws_talk_file_gone($payload);
    $said = '';

    // What a scheduled change had to say, under its line.
    if (!empty($payload['said'])) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_said_line.php');
        $said = ws_change_said_lines_html($payload['said']);
    }

    return array(
        'id'        => (int) ($payload['id'] ?? 0),
        'mine'      => !empty($payload['mine']),
        'quiet'     => $quiet,
        'html'      => (string) ($payload['html'] ?? '') . (($gone !== '') ? '<p>' . h($gone) . '</p>' : '') . $said,
        'time'      => (string) ($payload['time'] ?? ''),
        'day'       => date('Y-m-d', $timestamp),
        'day_label' => ws_talk_day_label($timestamp, $now),
        'place'     => (string) $place,
        'origin'    => (string) $origin,
        'file'      => !empty($payload['file']['name']) ? array('name' => (string) $payload['file']['name'], 'url' => (string) ($payload['file']['url'] ?? '')) : null,
        'parent'    => is_array($parent) ? $parent : null,
        'reactions' => array_values((array) ($payload['reactions'] ?? array())),
        'can_react' => !empty($payload['can_react']),
        'can_edit'  => $can_edit,
        'raw'       => $can_edit ? (string) ($payload['raw'] ?? '') : '',
        'edited'    => !empty($payload['edited']),
        'edited_time' => (string) ($payload['edited_time'] ?? ''),
        'file_gone' => $gone,
    );
}

/**
 * The line a reply answers, as its box draws it: the sender's name and an
 * excerpt of its words; a deleted one keeps neither. Pure.
 *
 * @param array  $row  the answered ws_messages row (id, deleted_at)
 * @param string $name its sender's name
 * @param string $text an excerpt of its words
 * @return array id, name, text, deleted
 */
function ws_talk_line_quote($row, $name, $text)
{
    $deleted = ((int) ($row['deleted_at'] ?? 0) > 0);

    return array(
        'id'      => (int) ($row['id'] ?? 0),
        'name'    => $deleted ? '' : (string) $name,
        'text'    => $deleted ? '' : (string) $text,
        'deleted' => $deleted,
    );
}

/**
 * The lines the replies among a talk's rows answer, read once: any line of
 * the same talk, however old. A line with no words names its file.
 *
 * @param array   $viewer ws_viewer()
 * @param array[] $rows   ws_messages rows of the talk
 * @return array answered id => ws_talk_line_quote()
 */
function ws_talk_line_quotes($viewer, $rows)
{
    $ids = array();
    $channel_id = 0;

    foreach ((array) $rows as $row) {
        if ((int) ($row['parent_id'] ?? 0) > 0) {
            $ids[(int) $row['parent_id']] = true;
            $channel_id = (int) $row['channel_id'];
        }
    }

    if (!$ids) {
        return array();
    }

    $found = (array) db_items("SELECT id, channel_id, sender_kind, sender_id, body, file_name, deleted_at, created_at FROM ws_messages
        WHERE id IN (" . implode(',', array_keys($ids)) . ") AND channel_id = '" . $channel_id . "'");
    $people = ws_people(array_map(function ($row) { return ($row['sender_kind'] === 'user') ? (int) $row['sender_id'] : 0; }, $found));
    $out = array();

    foreach ($found as $row) {
        $name = ($row['sender_kind'] === 'user')
            ? (string) ($people[(int) $row['sender_id']]['name'] ?? ws_person_name($row['sender_id']))
            : (string) (ws_app_sender((int) $row['sender_id'], (int) $row['created_at'])['name'] ?? '');
        $text = ws_plain_excerpt($viewer, (string) $row['body'], 90);

        if (($text === '') && ((string) $row['file_name'] !== '')) {
            $text = (string) $row['file_name'];
        }

        $out[(int) $row['id']] = ws_talk_line_quote($row, $name, $text);
    }

    return $out;
}

/**
 * Is a message of a talk left out of the talk a screen draws? The line a
 * decision on a proposal's card writes ("… was changed on Claude's
 * proposal.", kind decision under the answer) is: the card's own line says
 * it. It stays in the conversation, so what the assistant is told and what
 * a channel shows do not change. Pure.
 *
 * @param array $payload ws_message_payloads() row
 * @return bool
 */
function ws_talk_line_left_out($payload)
{
    return (((string) ($payload['kind'] ?? '') === 'decision') && ((int) ($payload['parent_id'] ?? 0) > 0))
        || (function_exists('ws_talk_design_line') && ws_talk_design_line($payload));
}

/**
 * The lines "New conversation" itself wrote, among a talk's rows: the first
 * of a kept conversation, and the first after the talk's floor.
 *
 * @param array[] $rows ws_messages rows (id, sender_kind)
 * @return array id => true
 */
function ws_talk_marks($rows)
{
    $ids = array();

    foreach ((array) $rows as $row) {
        if ((string) ($row['sender_kind'] ?? '') === 'system') {
            $ids[] = (int) $row['id'];
        }
    }

    if (!$ids || !ws_eras_ready()) {
        return array();
    }

    return array_fill_keys(array_map('intval', (array) db_values("SELECT m.id FROM ws_messages m
        INNER JOIN ws_channels c ON c.id = m.channel_id
        WHERE m.id IN (" . implode(',', $ids) . ") AND (EXISTS (SELECT 1 FROM ws_channel_eras e WHERE e.channel_id = m.channel_id AND e.first_message_id = m.id)
            OR (c.era_floor > 0 AND m.id = (SELECT MIN(n.id) FROM ws_messages n WHERE n.channel_id = m.channel_id AND n.id > c.era_floor)))")), true);
}

/**
 * The lines of a talk for its person, oldest first: deleted ones, lines
 * with neither words nor a file, a card decision's line
 * (ws_talk_line_left_out()) and "New conversation"'s own left out. A place's words are read once for each place;
 * an answer also carries steps, cards and links (ws_talk_extras()).
 *
 * @param array   $viewer ws_viewer()
 * @param array[] $rows   ws_messages rows of the talk
 * @param bool    $extras with each answer's steps, cards and links
 * @return array[] ws_talk_line()
 */
function ws_talk_view_lines($viewer, $rows, $extras = true)
{
    $marks = ws_talk_marks($rows);
    $rows = array_values(array_filter((array) $rows, function ($row) use ($marks) {
        return !isset($marks[(int) $row['id']]);
    }));
    $tags = array();
    $places = array();
    $now = time();
    $out = array();
    $changes = array();

    foreach ($rows as $row) {
        $tags[(int) $row['id']] = (string) ($row['asked_place'] ?? '');
    }

    // A reply's box: the line it answers, drawn or not.
    $quotes = ws_talk_line_quotes($viewer, $rows);

    foreach (ws_message_payloads($viewer, $rows) as $payload) {
        if (!empty($payload['deleted']) || ((trim((string) ($payload['html'] ?? '')) === '') && empty($payload['file']['name']) && (ws_talk_file_gone($payload) === '')) || ws_talk_line_left_out($payload)) {
            continue;
        }

        $tag = $tags[(int) $payload['id']] ?? '';

        if (($tag !== '') && !isset($places[$tag])) {
            $places[$tag] = ws_talk_place_label($tag, $viewer);
        }

        $parsed = ($tag !== '') ? ws_talk_place_parse($tag) : null;
        $parent_id = (int) ($payload['parent_id'] ?? 0);
        $out[] = ws_talk_line($payload, ($tag !== '') ? $places[$tag] : '', $now, $parsed ? $parsed['origin'] : '',
            ($parent_id > 0) ? ($quotes[$parent_id] ?? ws_talk_line_quote(array('id' => $parent_id, 'deleted_at' => 1), '', '')) : null);

        // The line of an answered question opens to its question and answer
        // (ws_agent_question_lines_map()).
        if (!empty($payload['answer_line'])) {
            $out[count($out) - 1]['answer'] = $payload['answer_line'];
        }

        if (!empty($payload['changes'])) {
            $changes[(int) $payload['id']] = $payload['changes'];
        }
    }

    // The notes a line from the Artifact Canvas was sent with
    // (assistant_talk_canvas_notes.php).
    if ($extras && function_exists('ws_talk_canvas_notes_lines')) {
        $out = ws_talk_canvas_notes_lines($out, $tags);
    }

    // An answer to a line sent with "Think deeply" says so in its foot, and
    // a model assistant's names its model
    // (assistant_talk_think.php).
    if ($extras && function_exists('ws_talk_think_marks')) {
        $out = ws_talk_think_marks($out);
    }

    // A line of the person's written while the assistant worked says whether
    // it was taken in (assistant_talk_added.php).
    if ($extras && $out) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assistant_talk_added.php');
        $out = ws_talk_added_marks($out, (int) (reset($rows)['channel_id'] ?? 0));
    }

    // Under each answer: its request's work list, its proposals' cards and
    // its link buttons (assistant_talk_cards.php).
    return ($extras && function_exists('ws_talk_extras')) ? ws_talk_extras($viewer, $rows, $changes, $out) : $out;
}

/**
 * A page of lines read back from a line: the rows before it, and if every
 * one of them is left out, the rows before those, until a line is left to
 * draw, none earlier is left, or WS_TALK_READ_BACK pages were read. A page
 * with no line would leave "Show earlier" nothing to read before, so it
 * would read the same rows again. Pure but for its callables.
 *
 * @param callable $read      before id => rows oldest first, up to WS_TALK_LINES + 1
 * @param callable $view      rows => lines (ws_talk_view_lines())
 * @param int      $before_id 0 for the newest
 * @return array lines, earlier
 */
function ws_talk_read_back($read, $view, $before_id = 0)
{
    $before_id = max(0, (int) $before_id);
    $lines = array();
    $earlier = false;

    for ($round = 0; $round < WS_TALK_READ_BACK; $round++) {
        $rows = array_values((array) $read($before_id));
        $earlier = (count($rows) > WS_TALK_LINES);

        if ($earlier) {
            $rows = array_slice($rows, 1);
        }

        $lines = $rows ? (array) $view($rows) : array();

        if ($lines || !$earlier || !$rows) {
            break;
        }

        $before_id = (int) $rows[0]['id'];
    }

    return array('lines' => $lines, 'earlier' => $earlier);
}

/**
 * A page of a talk: its newest lines, or those before a line, and whether
 * earlier ones are left.
 *
 * @param array $viewer    ws_viewer()
 * @param array $channel   the talk
 * @param int   $before_id 0 for the newest
 * @param bool  $extras    with each answer's steps, cards and links
 * @return array lines, earlier
 */
function ws_talk_page($viewer, $channel, $before_id = 0, $extras = true)
{
    $channel_id = (int) $channel['id'];

    return ws_talk_read_back(function ($before) use ($channel_id) {
        return ws_messages_page($channel_id, $before, WS_TALK_LINES + 1);
    }, function ($rows) use ($viewer, $extras) {
        return ws_talk_view_lines($viewer, $rows, $extras);
    }, $before_id);
}

/**
 * The lines of a talk written after one, oldest first.
 *
 * @param array $viewer   ws_viewer()
 * @param array $channel  the talk
 * @param int   $after_id
 * @return array[] ws_talk_line()
 */
function ws_talk_since($viewer, $channel, $after_id)
{
    return ws_talk_view_lines($viewer, ws_messages_since((int) $channel['id'], (int) $after_id));
}

/**
 * The reactions of the lines a screen holds that changed since a moment: a
 * line left with none comes with an empty list. A screen that names no
 * moment is told nothing.
 *
 * @param array $viewer  ws_viewer()
 * @param array $channel the talk
 * @param mixed $since   the moment the screen last read at
 * @param mixed $upto_id the newest line it holds
 * @return array[] id, reactions
 */
function ws_talk_reacted($viewer, $channel, $since, $upto_id)
{
    $ids = array();

    foreach (ws_messages_touched((int) $channel['id'], is_scalar($since) ? (int) $since : 0, is_scalar($upto_id) ? (int) $upto_id : 0, 0, 200) as $row) {
        $ids[] = (int) $row['id'];
    }

    $map = $ids ? ws_reactions_map($ids, $viewer) : array();

    return array_map(function ($id) use ($map) {
        return array('id' => $id, 'reactions' => $map[$id] ?? array());
    }, $ids);
}

/**
 * The open requests of a talk its person asked: queued, sent or running.
 *
 * @param array $viewer  ws_viewer()
 * @param array $channel the talk
 * @return int[] request ids
 */
function ws_talk_open_requests($viewer, $channel)
{
    return array_map('intval', (array) db_values("SELECT id FROM ws_ai_requests
        WHERE channel_id = '" . (int) $channel['id'] . "' AND requested_by = '" . (int) $viewer['id'] . "'
            AND status IN ('queued', 'sent', 'running')
        ORDER BY id"));
}

/**
 * The name of the assistant that waits while its person edits the line
 * that asked it ('' when no open request of theirs is held): the talk
 * says so where it says "Working…" (edit_hold.php).
 *
 * @param int[] $open ws_talk_open_requests()
 * @return string
 */
function ws_talk_held_name($open)
{
    $open = array_map('intval', (array) $open);

    if (!$open || !function_exists('ws_edit_hold_ready') || !ws_edit_hold_ready()) {
        return '';
    }

    $row = db_item("SELECT * FROM ws_ai_requests WHERE id IN (" . implode(',', $open) . ")
        AND status IN ('queued', 'sent', 'running') AND held_until > '" . time() . "' ORDER BY id LIMIT 1");

    return is_array($row) ? ws_edit_hold_agent_name($row) : '';
}

/**
 * Why the talk's assistant does not work on the open requests yet
 * (ws_request_waits_line() of the first), '' while nothing holds it.
 *
 * @param array $viewer ws_viewer()
 * @param int[] $open   ws_talk_open_requests()
 * @return string
 */
function ws_talk_waits_line($viewer, $open)
{
    $row = $open ? db_item("SELECT * FROM ws_ai_requests WHERE id = '" . (int) reset($open) . "'") : null;

    return is_array($row) ? ws_request_waits_line($viewer, $row) : '';
}

/**
 * Stops the open requests of a talk its person asked, with the line a
 * stopped request carries. An assistant that already took one is refused
 * when it answers.
 *
 * @param array $viewer  ws_viewer()
 * @param array $channel the talk
 * @return int how many were stopped
 */
function ws_talk_stop($viewer, $channel)
{
    $reason = lang(array('string' => 'Stopped by {var:1}.', 'vars' => ws_person_name((int) $viewer['id'])));
    $stopped = 0;

    // Questions asked before a job go with it: an answer to them wakes
    // nobody (assistant_talk_questions.php).
    if (ws_talk_questions_on()) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assistant_talk_questions.php');
        $stopped += (ws_talk_questions_withdraw((int) $channel['id'], (int) $viewer['id']) > 0) ? 1 : 0;
    }

    foreach (ws_talk_open_requests($viewer, $channel) as $id) {
        $stopped += ws_agent_request_cancel($id, $reason) ? 1 : 0;
    }

    return $stopped;
}

/**
 * The newest line of a talk for its person, or null for a talk with none
 * left to show: what the dashboard's Assistant card shows under its field.
 * Rows are read back past a deleted newest line, or the lines a run of
 * card decisions wrote, to the one before them (ws_talk_read_back()).
 *
 * @param array $viewer  ws_viewer()
 * @param array $channel the talk
 * @return array|null ws_talk_line()
 */
function ws_talk_last_line($viewer, $channel)
{
    $page = ws_talk_page($viewer, $channel, 0, false);
    $lines = $page['lines'];

    return $lines ? $lines[count($lines) - 1] : null;
}
