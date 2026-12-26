<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace: the place a request to an assistant was asked in, read by
 * access.
 *
 * What a request shows of its place (a channel and its message, a note, a
 * task, a page, or the item a tag sat in) is read with the access the person
 * who asked has at that moment, and with the reader's when a person reads
 * the request; the access of the day it was asked counts for nothing.
 * Without it neither the place's text nor the asking line is given, as with
 * a locked note, and an open request ends with the reason a locked note
 * gives.
 *
 * Every column of ws_ai_requests that names a place is asked here through
 * the place's own access function, so nothing is decided twice
 * (tests/workspace_request_place_test.php goes through the columns). Loaded
 * by its callers, never by bootstrap.php.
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
 * A request nobody asked in the channel it names: an agent's wake, a flow's
 * job, the daily digest Pinegrap AI writes. The site made it, it carries no
 * word of the channel, and each reads what it needs by its own rights.
 * Claude's daily summary is told the channel's messages, so it is not one of
 * these. Pure.
 *
 * @param array $row ws_ai_requests
 * @return bool
 */
function ws_request_place_unasked($row)
{
    foreach (array('message_id', 'note_id', 'task_id', 'page_id') as $column) {
        if ((int) ($row[$column] ?? 0) > 0) {
            return false;
        }
    }

    return ((int) ($row['assist_job_id'] ?? 0) > 0)
        || (strpos((string) ($row['agent'] ?? ''), 'agent:') === 0)
        || ws_digest_ai_is_request($row);
}

/**
 * The rows of a table by id, in one query.
 *
 * @param string $sql the query up to its list of ids
 * @param int[]  $ids
 * @param string $and what follows the list
 * @return array id => row
 */
function ws_request_place_rows($sql, $ids, $and = '')
{
    $ids = array_values(array_unique(array_filter(array_map('intval', (array) $ids))));
    $out = array();

    foreach ($ids ? (array) db_items($sql . " IN (" . implode(',', $ids) . ")" . $and) : array() as $row) {
        $out[(int) $row['id']] = $row;
    }

    return $out;
}

/**
 * The places of a list of requests, read in sets: whether each is open to
 * the person who asked (or to $reader), and what was read of it on the way.
 * A closed place gives none of its rows. A request on its own is asked
 * about anew (ws_person_ask_again()), however long the run has been going on;
 * a list and a person's reading keep what this request has read.
 *
 * @param array[]    $rows   ws_ai_requests
 * @param array|null $reader a person who reads the requests, in place of
 *                           whoever asked each
 * @param bool       $hold   a call that only reads: the channels are held for
 *                           the rest of it (ws_channels_hold())
 * @return array request id => ok, reason ('' when open), message, note,
 *               channel (rows or null), task_channel_id, page_name, person
 *               (the reader, or whoever asked; null for somebody gone)
 */
function ws_request_places($rows, $reader = null, $hold = false)
{
    $rows = array_values(array_filter((array) $rows, 'is_array'));
    $out = array();
    $people = array();

    if (!$reader && (count($rows) === 1)) {
        ws_person_ask_again((int) ($rows[0]['requested_by'] ?? 0));
    }

    if ($reader) {
        $people[(int) $reader['id']] = $reader;
    } elseif (count($rows) === 1) {
        $people[(int) ($rows[0]['requested_by'] ?? 0)] = ws_ai_viewer((int) ($rows[0]['requested_by'] ?? 0));
    } else {
        $people = ws_ai_viewers(array_column($rows, 'requested_by'));
    }

    $messages = ws_request_place_rows("SELECT * FROM ws_messages WHERE id", array_column($rows, 'message_id'));
    $notes = ws_request_place_rows("SELECT * FROM ws_notes WHERE id", array_column($rows, 'note_id'));
    $tasks = ws_request_place_rows("SELECT * FROM ws_tasks WHERE id", array_column($rows, 'task_id'), " AND " . ws_task_live_sql());
    $pages = ws_request_place_rows("SELECT page_id AS id, page_name, page_folder FROM page WHERE page_id", ws_design_ai() ? array_column($rows, 'page_id') : array());
    $shares = $notes ? ws_note_shares_map(array_keys($notes)) : array();
    $channel_ids = array_merge(array_column($rows, 'channel_id'), array_column($messages, 'channel_id'), array_column($tasks, 'channel_id'));

    if ($hold) {
        $noted = $shares ? array_column(array_merge(...array_values($shares)), 'channel_id') : array();

        ws_channels_hold(array_merge($channel_ids, array_column($notes, 'owner_channel_id'), $noted), array_keys(array_filter($people)));
    }

    $read = array(
        'messages'  => $messages,
        'notes'     => $notes,
        'shares'    => $shares,
        'tasks'     => $tasks,
        'assignees' => $tasks ? ws_task_assignees_map(array_keys($tasks)) : array(),
        'pages'     => $pages,
        'binned'    => ($pages && function_exists('pg_recycle_bin_folder_ids')) ? array_map('intval', pg_recycle_bin_folder_ids()) : array(),
        'channels'  => ws_channels_by_ids($channel_ids),
    );

    // One membership query a person for the whole list.
    if (count($rows) > 1) {
        foreach ($people as $person) {
            if ($person) {
                ws_channels_can_read_ahead($person, $read['channels']);
            }
        }
    }

    foreach ($rows as $row) {
        $person = $people[$reader ? (int) $reader['id'] : (int) ($row['requested_by'] ?? 0)];
        $why = (!$reader && ws_request_place_unasked($row)) ? '' : ws_request_place_why($row, $person, $read, $reader !== null);
        $page = $pages[(int) ($row['page_id'] ?? 0)] ?? null;
        // A deleted message closes no channel: its row says it was deleted.
        $open = in_array($why, array('', 'message'), true);

        $out[(int) $row['id']] = array(
            'ok'        => ($why === ''),
            'reason'    => (($why === 'channel') && !$reader) ? ws_request_talk_closed($row, $read['channels'][(int) ($row['channel_id'] ?? 0)] ?? null) : ws_request_place_reason($why),
            'message'   => $open ? ($messages[(int) ($row['message_id'] ?? 0)] ?? null) : null,
            'note'      => $open ? ($notes[(int) ($row['note_id'] ?? 0)] ?? null) : null,
            'channel'   => $open ? ($read['channels'][(int) ($row['channel_id'] ?? 0)] ?? null) : null,
            'task_channel_id' => $open ? (int) ($tasks[(int) ($row['task_id'] ?? 0)]['channel_id'] ?? 0) : 0,
            'page_name' => ($open && $page) ? pg_row_own_name((string) $page['page_name'], (int) $page['id']) : '',
            'person'    => $person,
        );
    }

    return $out;
}

/**
 * The place of one request: ws_request_places() for it alone.
 *
 * @param array      $row    ws_ai_requests
 * @param array|null $reader
 * @return array
 */
function ws_request_place($row, $reader = null)
{
    return ws_request_places(array($row), $reader)[(int) $row['id']];
}

/**
 * Asked before each step of a running request (a model call, a tool round,
 * the calls of a round, its answer): whether the person who asked, the
 * place, and the assistant in it are still what they were let in as. The
 * owner of the application, through whom answers are written, is asked anew
 * with them. What closed ends the request as one refused at its start: what
 * it wrote before stays, and nothing more is read or written.
 *
 * A flow's job and the daily digest name a channel nobody asked in, so only
 * their person is asked here; their own gates ask the rest.
 *
 * A request that ended meanwhile (cancelled by its person, or closed by
 * another door), or that was taken again since, takes no further step
 * either: its status is read first, and a tool under way is never cut.
 *
 * @param array $row ws_ai_requests
 * @return bool the request ended: no further step
 */
function ws_request_step_ends($row)
{
    // A test's step has no request to read; it asks its own administrator
    // and assistant anew (model_test_run.php).
    if (ws_ai_test_site($row)) {
        return ws_model_test_step_ends($row);
    }

    if (!ws_request_still_runs($row)) {
        return true;
    }

    $app = ws_ai_app();

    if ($app) {
        ws_person_ask_again((int) $app['owner_user_id']);
    }

    $place = ws_request_place($row);
    $reason = $place['reason'];

    if (($reason === '') && !$place['person']) {
        $reason = ws_request_place_reason('person');
    }

    if (($reason === '') && !ws_request_place_unasked($row)) {
        $reason = ws_request_assistant_refusal($row, $place);
    } elseif (($reason === '') && ws_digest_ai_is_request($row)) {
        // A model assistant writes the digest only while a person can talk
        // with it.
        $reason = ws_talk_closed_reason((string) $row['agent']);
    }

    if ($reason === '') {
        return false;
    }

    ws_ai_finish_fail($row, $reason);

    return true;
}

/**
 * Whether the run that holds this row still answers it: the request is under
 * way and was not started over since (a save of the asking message puts it
 * back in the queue). Read from the table each time.
 *
 * @param array $row ws_ai_requests, as the run took it
 * @return bool
 */
function ws_request_still_runs($row)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/run_lock.php');

    // The run's lock went with a lost connection, and another run has it.
    if (!ws_run_lock_kept($row)) {
        return false;
    }

    $now = db_item("SELECT status, claimed_at FROM ws_ai_requests WHERE id = '" . (int) $row['id'] . "'");

    return is_array($now) && in_array((string) $now['status'], array('sent', 'running'), true)
        && ((int) $now['claimed_at'] === (int) ($row['claimed_at'] ?? 0));
}

/**
 * Why the assistant that runs a request may no longer be asked where it was
 * asked, as the brief says it at the start (ws_ai_briefing()): the channel,
 * or the task's channel, closed to it. A note and a page's own request name
 * no channel it has to be let into: there a model assistant is asked only
 * while a person can talk with it, and while this one may.
 *
 * @param array $row
 * @param array $place ws_request_place()
 * @return string '' while it may
 */
function ws_request_assistant_refusal($row, $place)
{
    $agent = (string) ($row['agent'] ?? '');
    $alone = function () use ($row, $agent) {
        return ((ws_talk_model_id($agent) > 0) && !ws_user_may_use_assistants((int) ($row['requested_by'] ?? 0)))
            ? ws_assistants_off_note() : ws_talk_closed_reason($agent);
    };

    if ((int) ($row['note_id'] ?? 0) > 0) {
        return $alone();
    }

    if ((int) ($row['task_id'] ?? 0) > 0) {
        $channel = ($place['task_channel_id'] > 0) ? ws_channel($place['task_channel_id']) : null;

        return ($channel && !ws_ai_loop_channel_allowed($channel)) ? ws_ai_loop_sentence('task_channel') : '';
    }

    if (((int) ($row['page_id'] ?? 0) > 0) && ws_design_ai() && pg_design_ai_is_design_request($row)) {
        return $alone();
    }

    if (!$place['channel']) {
        return '';
    }

    return ws_ai_loop_channel_allowed($place['channel']) ? '' : ws_ai_loop_sentence('channel');
}

/**
 * The sentence a request ends with when its place closed: a place that is
 * gone and one the person may no longer open read alike.
 *
 * @param string $why ws_request_place_why()
 * @return string '' while the place is open
 */
function ws_request_place_reason($why)
{
    switch ((string) $why) {
        case '':
            return '';

        case 'person':
            return lang('The person who asked is no longer a member of the workspace.');

        case 'note':
            return lang('The note could not be found.');

        case 'task':
            return lang('The task could not be found, or the person who asked may no longer see it.');

        case 'page':
            return lang('The page was not found.');

        case 'designer':
            return lang('Only designers can ask an assistant to change a page.');

        case 'channel':
            return lang('The channel could not be found.');

        case 'message':
            return lang('The message that asked was deleted.');

        case 'table':
            return lang('That table could not be found.');
    }

    return lang('Invalid request.');
}

/**
 * The sentence a request ends with when its channel closed: in the asker's
 * own talk with a model assistant that can be asked no more, why it cannot.
 *
 * @param array      $row
 * @param array|null $channel
 * @return string
 */
function ws_request_talk_closed($row, $channel)
{
    $own = ws_channel_is_assistant_talk($channel) && ((int) ($channel['created_by'] ?? 0) === (int) ($row['requested_by'] ?? 0));
    $closed = $own ? ws_talk_closed_reason((string) ($channel['assistant'] ?? '')) : '';

    return ($closed !== '') ? $closed : ws_request_place_reason('channel');
}

/**
 * What closed a request's place to a person, '' while it is open. Every
 * place the row names has to be open: a page asked about in a talk is a page
 * and a talk.
 *
 * @param array      $row
 * @param array|null $person    null for somebody gone, disabled or out of the team
 * @param array      $read      what ws_request_places() read
 * @param bool       $as_reader the person reads the request, they did not ask it
 * @return string person | note | task | page | designer | channel | message | table | item
 */
function ws_request_place_why($row, $person, $read, $as_reader)
{
    if (!$person) {
        return 'person';
    }

    $designs = ws_design_ai() && pg_design_ai_user_may($person);

    // Whoever asked is read as an ordinary member: a channel an administrator
    // opened for inspection in this browser is no channel of theirs
    // (ws_audit_open()).
    $person = $as_reader ? $person : array('role' => 3) + $person;
    $note_id = (int) ($row['note_id'] ?? 0);
    // With the Page Design Studio's assistant off, no page is read or named.
    $page_id = ws_design_ai() ? (int) ($row['page_id'] ?? 0) : 0;
    $task_id = (int) ($row['task_id'] ?? 0);
    $channel_id = (int) ($row['channel_id'] ?? 0);
    $message_id = (int) ($row['message_id'] ?? 0);

    if ($note_id > 0) {
        $note = $read['notes'][$note_id] ?? null;

        // A lock closes a note to every assistant, open or not (note_lock.php).
        if (!$note || (ws_note_access($person, $note, $read['shares'][$note_id] ?? array()) === '') || ws_note_locked_by_owner($note)) {
            return 'note';
        }
    }

    if ($task_id > 0) {
        $task = $read['tasks'][$task_id] ?? null;

        if (!$task || !ws_can_see_task($person, $task, $read['assignees'][$task_id] ?? array())) {
            return 'task';
        }
    }

    if ($page_id > 0) {
        $page = $read['pages'][$page_id] ?? null;

        if (!$page || in_array((int) $page['page_folder'], $read['binned'], true)) {
            return 'page';
        }

        if (!$designs) {
            return 'designer';
        }
    }

    if (($channel_id > 0) && !ws_request_place_channel_open($person, $read['channels'][$channel_id] ?? null, $as_reader)) {
        return 'channel';
    }

    if ($message_id > 0) {
        $message = $read['messages'][$message_id] ?? null;

        // A page's request and a flow job's hang on a line but are not asked
        // by its words, and the reader of a list is told the state either way.
        if (!$as_reader && ($page_id === 0) && ((int) ($row['assist_job_id'] ?? 0) === 0) && (!$message || ((int) $message['deleted_at'] > 0))) {
            return 'message';
        }

        if ($message && ((int) $message['channel_id'] !== $channel_id)
            && !ws_request_place_channel_open($person, $read['channels'][(int) $message['channel_id']] ?? null, $as_reader)) {
            return 'channel';
        }
    }

    // Several messages that waited name an item each, and the brief leaves
    // out one that closed; a request made for one item ends with it.
    $item = ws_item_of($row);

    return ($item && (count(ws_agent_waited_of($row)) < 2)) ? ws_request_item_why($item, $person) : '';
}

/**
 * Whether a person reads a request's channel. A talk with an assistant is
 * open to its person whoever calls: the assistant's application reads it only
 * for the request at hand.
 *
 * @param array      $person
 * @param array|null $channel
 * @param bool       $as_reader
 * @return bool
 */
function ws_request_place_channel_open($person, $channel, $as_reader)
{
    if (!$channel) {
        return false;
    }

    return (!$as_reader && ws_channel_is_assistant_talk($channel))
        ? ws_talk_asker_reads($person, $channel)
        : (bool) ws_can_read_channel($person, $channel);
}

/**
 * What closed the item a tag sat in (ws_item_ask()) to a person, '' while
 * it is open. The item names its record by the call that reads it.
 *
 * @param array $item   ws_item_of()
 * @param array $person
 * @return string
 */
function ws_request_item_why($item, $person)
{
    $kind = (string) ($item['kind'] ?? '');
    $id = preg_match('#^GET /workspace/(?:notes|tables|tasks)/(\d+)(?:/|$)#', (string) ($item['route'] ?? ''), $match) ? (int) $match[1] : 0;

    if ($kind === 'note') {
        $note = ws_note_for($person, $id, 'view');

        return ($note && !ws_note_locked_by_owner($note)) ? '' : 'note';
    }

    if ($kind === 'table') {
        return ws_wtable_for($person, $id, 'view') ? '' : 'table';
    }

    if ($kind === 'task') {
        $task = ws_task($id);

        return ($task && ws_can_see_task($person, $task)) ? '' : 'task';
    }

    // A kind no door is written for is not shown.
    return 'item';
}

/**
 * The item a request was made for as its brief tells it: null for none and
 * for one the person who asked can no longer open.
 *
 * @param array|null $item  ws_item_of()
 * @param array      $asker
 * @return array|null
 */
function ws_request_item_open($item, $asker)
{
    return ($item && (ws_request_item_why($item, $asker) === '')) ? $item : null;
}

/**
 * Ends an open request whose place closed: the reason stays on the request
 * and nothing is written where it was asked.
 *
 * @param array  $row    ws_ai_requests
 * @param string $reason ws_request_place()'s
 * @return bool this call ended it
 */
function ws_request_place_end($row, $reason)
{
    $closed = ws_ai_finish_fail($row, $reason);

    if (!$closed || ((int) ($row['message_id'] ?? 0) <= 0)) {
        return $closed;
    }

    // ws_ai_finish_fail() takes Pinegrap AI's own eye off.
    $agent = ws_agent_request_parse((string) ($row['agent'] ?? 'claude'));

    if ((string) ($row['agent'] ?? 'claude') === 'claude') {
        ws_claude_react((int) $row['message_id'], '👀', false);
    } elseif ($agent && ($agent['kind'] === 'app')) {
        ws_agent_react((int) db_value("SELECT app_id FROM ws_agents WHERE id = '" . (int) $agent['id'] . "'"), (int) $row['message_id'], '👀', false);
    }

    return $closed;
}

/**
 * Ends the open requests among these whose place closed.
 *
 * @param array[] $rows ws_ai_requests
 * @return int how many ended
 */
function ws_request_places_end_closed($rows)
{
    $places = ws_request_places($rows);
    $ended = 0;

    foreach ($rows as $row) {
        $place = $places[(int) $row['id']];
        $ended += (!$place['ok'] && ws_request_place_end($row, $place['reason'])) ? 1 : 0;
    }

    return $ended;
}

/**
 * Stops an API call on an open request whose place closed: the request ends
 * (not on a dry run) and the call answers 409 closed with the reason. An
 * ended request goes on to the caller's own checks.
 *
 * @param array $row ws_ai_requests
 */
function ws_api_request_place_stop($row)
{
    if (!in_array((string) $row['status'], array('queued', 'sent', 'running'), true)) {
        return;
    }

    $place = ws_request_place($row);

    if ($place['ok']) {
        return;
    }

    if (!api_dry_run_requested()) {
        ws_request_place_end($row, $place['reason']);
    }

    api_fail(409, 'closed', $place['reason']);
}

/**
 * Requests as a person's list of the latest ones may say them: where the
 * person may not read the place, its name and the words the request ended
 * with are left out and the state stays.
 *
 * @param array   $viewer
 * @param array[] $rows   ws_ai_requests, with channel_name
 * @return array[]
 */
function ws_requests_as_read_by($viewer, $rows)
{
    $places = ws_request_places($rows, $viewer);

    foreach ($rows as $index => $row) {
        if (!$places[(int) $row['id']]['ok']) {
            $rows[$index]['error'] = '';
            $rows[$index]['channel_name'] = null;
        }
    }

    return $rows;
}
