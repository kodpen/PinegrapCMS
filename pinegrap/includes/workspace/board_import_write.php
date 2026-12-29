<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - a staged board (board_import.php) written as a new channel:
 * the person's choices checked, the board's columns laid out over the five
 * task statuses, then the channel, its columns, labels and task fields in
 * the first request and the cards as tasks in batches of a few seconds, each
 * with its labels, people, field values and comments (as task notes). The progress is kept in a
 * small write.json beside the stage after every card, so a request that
 * ends half way is taken up where it stopped and no card is written twice.
 * The last step writes the summary line into the new channel.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

/** Seconds one import request writes cards for. */
if (!defined('WS_BOARD_IMPORT_SECONDS')) {
    define('WS_BOARD_IMPORT_SECONDS', 5);
}

/**
 * The person's choices of the "Check" state, as kept: a status a list (one
 * of the list's statuses, never "Cancelled"; else the reader's guess), a
 * team member a board member (only one of $people, else nobody) and the
 * switch for archived cards. Pure.
 *
 * @param array $board    the reader's board
 * @param array $request  lists (key => status), members (key => user id), archived
 * @param int[] $people   who the importer may give tasks to
 * @param array $statuses status => label (ws_task_statuses())
 * @return array lists (key => status), members (key => user id, 0 nobody), archived (bool)
 */
function ws_board_import_choices($board, $request, $people, $statuses)
{
    $asked_lists = is_array($request['lists'] ?? null) ? $request['lists'] : array();
    $asked_members = is_array($request['members'] ?? null) ? $request['members'] : array();
    $people = array_map('intval', (array) $people);
    $lists = array();
    $members = array();

    foreach ((array) ($board['lists'] ?? array()) as $list) {
        $key = (string) $list['key'];
        $status = is_scalar($asked_lists[$key] ?? null) ? (string) $asked_lists[$key] : '';

        if (!isset($statuses[$status]) || ($status === 'cancelled')) {
            $status = isset($statuses[(string) $list['status']]) ? (string) $list['status'] : 'todo';
        }

        $lists[$key] = $status;
    }

    foreach ((array) ($board['members'] ?? array()) as $member) {
        $key = (string) $member['key'];
        $user_id = is_numeric($asked_members[$key] ?? null) ? (int) $asked_members[$key] : 0;

        $members[$key] = in_array($user_id, $people, true) ? $user_id : 0;
    }

    $archived = $request['archived'] ?? false;

    return array(
        'lists'    => $lists,
        'members'  => $members,
        'archived' => ($archived === true) || ($archived === 1) || ($archived === '1') || ($archived === 'true'),
    );
}

/**
 * The new channel's columns: the lists grouped by the status chosen for
 * each, in the statuses' order and the board's order within one; a status
 * no list was given gets one column of its own name, as a board always
 * holds one column a status (channel_stages.php). "Cancelled" is that
 * column for every board, where archived cards go when they are brought.
 * So a board fits when its lists and the statuses left without a list come
 * to WS_CHANNEL_STAGES_MAX at most. Pure.
 *
 * @param array[] $lists    the reader's lists (key, name)
 * @param array   $chosen   list key => status (ws_board_import_choices())
 * @param array   $statuses status => label (ws_task_statuses())
 * @return array ok, count, columns (name, status, tone, work_limit),
 *               places (list key => column index), first (status => column index)
 */
function ws_board_import_columns($lists, $chosen, $statuses)
{
    $columns = array();
    $places = array();
    $first = array();

    foreach ((array) $statuses as $status => $label) {
        $first[$status] = count($columns);
        $given = false;

        foreach ((array) $lists as $list) {
            $key = (string) $list['key'];

            if ((string) ($chosen[$key] ?? '') !== (string) $status) {
                continue;
            }

            $name = ws_channel_stage_clean_name($list['name']);
            $places[$key] = count($columns);
            $columns[] = array('name' => ($name !== '') ? $name : ws_channel_stage_clean_name($label), 'status' => (string) $status, 'tone' => ws_channel_stage_status_tone($status), 'work_limit' => 0);
            $given = true;
        }

        if (!$given) {
            $columns[] = array('name' => ws_channel_stage_clean_name($label), 'status' => (string) $status, 'tone' => ws_channel_stage_status_tone($status), 'work_limit' => 0);
        }
    }

    $count = count($columns);

    if ($count > WS_CHANNEL_STAGES_MAX) {
        return array('ok' => false, 'count' => $count, 'columns' => array(), 'places' => array(), 'first' => array());
    }

    return array('ok' => true, 'count' => $count, 'columns' => $columns, 'places' => $places, 'first' => $first);
}

/**
 * The places in the board's cards of those to write: every open card, and
 * the archived ones when the switch is on. Pure.
 *
 * @param array $board
 * @param bool  $archived
 * @return int[]
 */
function ws_board_import_card_order($board, $archived)
{
    $order = array();

    foreach (array_values((array) ($board['cards'] ?? array())) as $index => $card) {
        if (empty($card['archived']) || $archived) {
            $order[] = $index;
        }
    }

    return $order;
}

/**
 * What ws_task_create() is handed for one card, and the column it goes to:
 * an archived card is cancelled, any other takes its list's status; its
 * board members become the team members chosen for them. Pure.
 *
 * @param array $card       the reader's card
 * @param array $choices    ws_board_import_choices()
 * @param array $layout     ws_board_import_columns()
 * @param int   $channel_id
 * @return array data (for ws_task_create()), column (index in the layout)
 */
function ws_board_import_task_data($card, $choices, $layout, $channel_id)
{
    $list = (string) $card['list'];

    if (!empty($card['archived'])) {
        $status = 'cancelled';
        $column = (int) ($layout['first']['cancelled'] ?? 0);
    } else {
        $status = (string) ($choices['lists'][$list] ?? 'todo');
        $column = isset($layout['places'][$list]) ? (int) $layout['places'][$list] : (int) ($layout['first'][$status] ?? 0);
    }

    $assignees = array();

    foreach ((array) $card['members'] as $member_key) {
        $user_id = (int) ($choices['members'][(string) $member_key] ?? 0);

        if (($user_id > 0) && !in_array($user_id, $assignees, true)) {
            $assignees[] = $user_id;
        }
    }

    return array(
        'data'   => array(
            'title'       => (string) $card['title'],
            'description' => (string) $card['description'],
            'status'      => $status,
            'start_date'  => $card['start_date'],
            'due_date'    => $card['due_date'],
            'channel_id'  => (int) $channel_id,
            'assignees'   => $assignees,
        ),
        'column' => $column,
    );
}

/**
 * A Trello comment as a task note: its writer and date first, the words
 * under them. Pure.
 *
 * @param array  $comment author, time, text
 * @param string $when    the time as the site writes it ('' for none)
 * @return string
 */
function ws_board_import_comment_text($comment, $when)
{
    $author = trim((string) ($comment['author'] ?? ''));
    $head = array();

    if ($author !== '') {
        $head[] = '**' . str_replace('*', '', $author) . '**';
    }

    if ($when !== '') {
        $head[] = $when;
    }

    $text = trim((string) ($comment['text'] ?? ''));
    $head = empty($head) ? '' : implode(' · ', $head) . "\n\n";

    // A task note takes WS_TASK_NOTE_MAX characters and refuses a longer
    // one, while a Trello comment may be four times that: the words are cut
    // to fit rather than the comment lost.
    $max = defined('WS_TASK_NOTE_MAX') ? (int) WS_TASK_NOTE_MAX : 4000;
    $room = $max - mb_strlen($head, 'UTF-8');

    if (mb_strlen($text, 'UTF-8') > $room) {
        $text = rtrim(mb_substr($text, 0, max(0, $room - 1), 'UTF-8')) . '…';
    }

    return $head . $text;
}

/**
 * When a Trello comment was written, as the note keeps it: day, month,
 * year and time. The words stay in the note for good, so the lists'
 * relative labels ("14:22", "Yesterday 14:22") would be wrong a day later.
 * Pure.
 *
 * @param int $time
 * @return string '' for none
 */
function ws_board_import_comment_when($time)
{
    return ((int) $time > 0) ? pg_short_time_text((int) $time) : '';
}

/**
 * The progress file of a stage being written.
 *
 * @param array $stage
 * @return array|null null before the first import request
 */
function ws_board_import_progress($stage)
{
    $path = (string) ($stage['dir'] ?? '') . '/write.json';

    if (!is_file($path)) {
        return null;
    }

    $progress = json_decode((string) @file_get_contents($path), true);

    return is_array($progress) ? $progress : null;
}

/**
 * Keeps the progress file, whole or not at all.
 *
 * @param array $stage
 * @param array $progress
 * @return bool
 */
function ws_board_import_progress_save($stage, $progress)
{
    $dir = (string) ($stage['dir'] ?? '');
    $json = json_encode($progress, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

    if (($dir === '') || !is_string($json)) {
        return false;
    }

    $temp = $dir . '/write.json.' . bin2hex(random_bytes(4));

    if (@file_put_contents($temp, $json) === false) {
        ws_note_import_log_failure('writing the board import progress');
        @unlink($temp);

        return false;
    }

    $why = '';

    if (!ws_note_import_replace($temp, $dir . '/write.json', $json, $why)) {
        ws_note_import_log_failure('putting the board import progress in place', $why);
        @unlink($temp);

        return false;
    }

    return true;
}

/**
 * Makes the board's custom fields the channel's task fields, each as the
 * window "Task fields" adds one (ws_task_field_write()). A refused field
 * stops nothing else.
 *
 * @param array   $viewer
 * @param array   $channel
 * @param array[] $fields the reader's fields
 * @return array ids (the reader's key => the field's id), failed (how many)
 */
function ws_board_import_fields_make($viewer, $channel, $fields)
{
    $ids = array();
    $failed = 0;

    foreach ((array) $fields as $field) {
        $made = ws_task_field_write($viewer, $channel, 'add', null, array('name' => $field['name'], 'type' => $field['type'], 'options' => $field['options'], 'on_card' => $field['on_card']));

        // A refused insert answers without an id.
        if ($made['ok'] && ((int) $made['id'] > 0)) {
            $ids[(string) $field['key']] = (int) $made['id'];
        } else {
            $failed++;
        }
    }

    return array('ids' => $ids, 'failed' => $failed);
}

/**
 * A card's values as its task keeps them: each checked on its own against
 * the channel's fields as they are now, so one whose field was not made, or
 * was deleted since, costs the task no other value. Pure.
 *
 * @param array[] $fields the channel's fields (ws_task_fields())
 * @param array   $ids    the reader's field key => the field's id
 * @param array   $asked  the reader's field key => value
 * @return array values (field id => value), left (how many were not kept)
 */
function ws_board_import_task_values($fields, $ids, $asked)
{
    $values = array();
    $left = 0;

    foreach ((array) $asked as $key => $value) {
        $one = isset($ids[(string) $key]) ? ws_task_field_values_rules($fields, $values, array((string) $ids[(string) $key] => $value), array()) : array('ok' => false);

        if ($one['ok']) {
            $values = $one['values'];
        } else {
            $left++;
        }
    }

    return array('values' => $values, 'left' => $left);
}

/**
 * The first import request: checks the choices, makes the channel with the
 * New channel window's fields (the board's name and description where the
 * person typed none), writes its columns, the board's labels and its task
 * fields, and keeps the progress. Answers the progress, or the refusal.
 *
 * @param array $viewer
 * @param array $stage
 * @param array $request lists, members, archived, channel (the window's fields)
 * @return array ok, error, field, progress
 */
function ws_board_import_begin($viewer, $stage, $request)
{
    $fail = function ($error, $field = '') {
        return array('ok' => false, 'error' => $error, 'field' => $field, 'progress' => null);
    };

    $board = $stage['board'];
    $people = array();

    foreach (ws_board_import_people($viewer) as $person) {
        $people[] = (int) $person['id'];
    }

    $choices = ws_board_import_choices($board, $request, $people, ws_task_statuses());
    $layout = ws_board_import_columns($board['lists'], $choices['lists'], ws_task_statuses());

    if (!$layout['ok']) {
        return $fail(lang(array('string' => 'These lists make a board of {var:1} columns; a channel takes at most {var:2}, one for each status without a list included. Give more lists the same status, or archive some in Trello and export again.', 'vars' => array($layout['count'], WS_CHANNEL_STAGES_MAX))));
    }

    $fields = is_array($request['channel'] ?? null) ? $request['channel'] : array();
    $text = function ($key) use ($fields) {
        return is_scalar($fields[$key] ?? null) ? trim((string) $fields[$key]) : '';
    };

    $created = ws_channel_create($viewer, array(
        'name'          => ($text('name') !== '') ? $text('name') : (string) $board['name'],
        'kind'          => in_array($text('kind'), array('public', 'private'), true) ? $text('kind') : 'public',
        'topic'         => ($text('topic') !== '') ? $text('topic') : (string) $board['topic'],
        'department_id' => (int) $text('department_id'),
        'members'       => array_map('intval', is_array($fields['members'] ?? null) ? $fields['members'] : array()),
        'color'         => (int) $text('color'),
        'icon'          => $text('icon'),
        'group_id'      => (int) $text('group_id'),
    ));

    if (!$created['ok']) {
        return $fail($created['error'], $created['field']);
    }

    $channel = ws_channel($created['channel_id']);
    $stages = ws_template_apply_columns($viewer, $channel, $layout['columns'], true);
    $stage_ids = array();

    foreach (array_values($stages) as $index => $row) {
        $stage_ids[$index] = (int) $row['id'];
    }

    $labels = array();
    $labels_failed = 0;

    foreach ((array) $board['labels'] as $label) {
        $saved = ws_label_save($viewer, array('name' => $label['name'], 'tone' => $label['tone']), null, (int) $channel['id']);

        if ($saved['ok']) {
            $labels[(string) $label['key']] = (int) $saved['id'];
        } else {
            $labels_failed++;
        }
    }

    $fields = ws_board_import_fields_make($viewer, $channel, $board['fields'] ?? array());

    $progress = array(
        'channel_id'    => (int) $channel['id'],
        'choices'       => $choices,
        'layout'        => array('places' => $layout['places'], 'first' => $layout['first'], 'count' => $layout['count']),
        'stage_ids'     => $stage_ids,
        'labels'        => $labels,
        'labels_failed' => $labels_failed,
        'fields'        => $fields['ids'],
        'fields_failed' => $fields['failed'],
        'values_left'   => 0,
        'order'         => ws_board_import_card_order($board, $choices['archived']),
        'next'          => 0,
        'tasks'         => 0,
        'failed'        => 0,
        'comments'      => 0,
    );

    if (!ws_board_import_progress_save($stage, $progress)) {
        return $fail(ws_board_import_error_text(''));
    }

    log_activity(lang(array('string' => 'workspace channel ({var:1}) was made from a Trello board', 'vars' => (string) $channel['name'])), (string) ($_SESSION['sessionusername'] ?? ''));

    return array('ok' => true, 'error' => '', 'field' => '', 'progress' => $progress);
}

/**
 * Writes one card as a task of the new channel, as a bulk import: no event
 * is announced for it (ws_events_hush()), so no webhook, flow or channel
 * line hears the task, its labels, values or notes one card at a time.
 *
 * @param array $viewer
 * @param array $card
 * @param array $progress
 * @return array ws_board_import_card_write_quiet()
 */
function ws_board_import_card_write($viewer, $card, $progress)
{
    $held = ws_events_hush();
    ws_events_hush(true);

    try {
        return ws_board_import_card_write_quiet($viewer, $card, $progress);
    } finally {
        ws_events_hush($held);
    }
}

/**
 * Writes one card: the task by ws_task_create() as the importer, its column
 * (and, for a done card, when it was finished) written as a template's task
 * is placed, its labels, its field values, then its comments as task notes
 * that ask nobody.
 *
 * @param array $viewer
 * @param array $card
 * @param array $progress
 * @return array ok, comments (how many notes were written), values_left
 *               (how many field values were not kept)
 */
function ws_board_import_card_write_quiet($viewer, $card, $progress)
{
    $planned = ws_board_import_task_data($card, $progress['choices'], $progress['layout'], $progress['channel_id']);
    $created = ws_task_create($viewer, $planned['data']);

    if (!$created['ok']) {
        return array('ok' => false, 'comments' => 0, 'values_left' => 0);
    }

    $task_id = (int) $created['task_id'];
    $stage_id = (int) ($progress['stage_ids'][$planned['column']] ?? 0);
    $done = ($planned['data']['status'] === 'done');

    db_q("UPDATE ws_tasks SET stage_id = ?, completed_at = ?, completed_by = ? WHERE id = ?",
        array($stage_id, $done ? time() : 0, $done ? (int) $viewer['id'] : 0, $task_id));

    $label_ids = array();

    foreach ((array) $card['labels'] as $label_key) {
        if (isset($progress['labels'][(string) $label_key])) {
            $label_ids[] = (int) $progress['labels'][(string) $label_key];
        }
    }

    $task = ws_task($task_id);

    if (!empty($label_ids)) {
        ws_task_labels_write($task, $label_ids);
    }

    $kept = array('values' => array(), 'left' => 0);

    if (!empty($card['fields'])) {
        $kept = ws_board_import_task_values(ws_task_fields((int) $progress['channel_id']), $progress['fields'] ?? array(), $card['fields']);
    }

    if (!empty($kept['values'])) {
        ws_task_fields_write($task, $kept['values']);
    }

    $notes = 0;

    foreach ((array) $card['comments'] as $comment) {
        $when = ws_board_import_comment_when((int) ($comment['time'] ?? 0));
        $added = ws_task_note_add($viewer, $task, ws_board_import_comment_text($comment, $when), 0, false);

        if ($added['ok']) {
            $notes++;
        }
    }

    return array('ok' => true, 'comments' => $notes, 'values_left' => $kept['left']);
}

/**
 * Writes the next cards for as long as one request should take, keeping the
 * progress after each. A card already written is never written twice.
 *
 * @param array $viewer
 * @param array $stage
 * @param array $progress
 * @return array done, next, total, progress
 */
function ws_board_import_batch($viewer, $stage, $progress)
{
    $cards = array_values((array) $stage['board']['cards']);
    $order = (array) $progress['order'];
    $total = count($order);
    $started = microtime(true);
    $first = (int) $progress['next'];

    while ((int) $progress['next'] < $total) {
        if (((int) $progress['next'] > $first) && ((microtime(true) - $started) > WS_BOARD_IMPORT_SECONDS)) {
            break;
        }

        $card = $cards[(int) $order[(int) $progress['next']]] ?? null;

        // The place moves on before the card is written: a request that
        // ends inside it leaves at most this one card half made.
        $progress['next']++;
        ws_board_import_progress_save($stage, $progress);

        if (!is_array($card)) {
            continue;
        }

        $written = ws_board_import_card_write($viewer, $card, $progress);

        if ($written['ok']) {
            $progress['tasks']++;
            $progress['comments'] += $written['comments'];
            $progress['values_left'] = (int) ($progress['values_left'] ?? 0) + $written['values_left'];
        } else {
            $progress['failed']++;
        }

        ws_board_import_progress_save($stage, $progress);
    }

    return array('done' => ((int) $progress['next'] >= $total), 'next' => (int) $progress['next'], 'total' => $total, 'progress' => $progress);
}

/**
 * The words of the end: "84 tasks in 6 columns".
 *
 * @param array $progress
 * @return string
 */
function ws_board_import_done_text($progress)
{
    return lang(array('string' => '{var:1} task{suffix:1} in {var:2} column{suffix:2}', 'vars' => array((int) $progress['tasks'], (int) $progress['layout']['count']), 'suffix' => array(((int) $progress['tasks'] === 1) ? '' : 's', ((int) $progress['layout']['count'] === 1) ? '' : 's')));
}

/**
 * The last step: the summary line in the new channel (what came in and
 * what did not), then the stage goes.
 *
 * @param array $viewer
 * @param array $stage
 * @param array $progress
 * @return array channel_id, text, away (tasks on days their person is away),
 *               away_text, away_url (ws_tasks_away_told())
 */
function ws_board_import_finish($viewer, $stage, $progress)
{
    $parts = array(lang(array('string' => 'Brought in from the Trello board {var:1}: {var:2}, {var:3} label{suffix:3}, {var:4} comment{suffix:4}.', 'vars' => array(
        (string) $stage['board']['name'], ws_board_import_done_text($progress), count((array) $progress['labels']), (int) $progress['comments'],
    ), 'suffix' => array('', '', (count((array) $progress['labels']) === 1) ? '' : 's', ((int) $progress['comments'] === 1) ? '' : 's'))));

    if (!empty($progress['fields'])) {
        $parts[] = lang(array('string' => 'Custom fields brought in as task fields: {var:1}.', 'vars' => count($progress['fields'])));
    }

    if ((int) $progress['failed'] > 0) {
        $parts[] = lang(array('string' => 'Cards that could not be written: {var:1}.', 'vars' => (int) $progress['failed']));
    }

    if ((int) $progress['labels_failed'] > 0) {
        $parts[] = lang(array('string' => 'Labels that could not be made: {var:1}.', 'vars' => (int) $progress['labels_failed']));
    }

    if ((int) ($progress['fields_failed'] ?? 0) > 0) {
        $parts[] = lang(array('string' => 'Custom fields that could not be made: {var:1}.', 'vars' => (int) $progress['fields_failed']));
    }

    if ((int) ($progress['values_left'] ?? 0) > 0) {
        $parts[] = ws_board_import_warning_text('field_values_left', (int) $progress['values_left']);
    }

    $archived = (int) ($stage['board']['counts']['archived'] ?? 0);

    if (($archived > 0) && empty($progress['choices']['archived'])) {
        $parts[] = lang(array('string' => 'Archived cards left out: {var:1}.', 'vars' => $archived));
    }

    // Nobody was asked about people who are away: how many tasks it is.
    $away = ws_tasks_away_told($viewer, ws_channel((int) $progress['channel_id']));

    if ($away['count'] > 0) {
        $parts[] = $away['text'];
    }

    ws_message_system((int) $progress['channel_id'], implode(' ', $parts));
    ws_board_import_remove($stage['dir']);

    return array('channel_id' => (int) $progress['channel_id'], 'text' => ws_board_import_done_text($progress),
        'away' => $away['count'], 'away_text' => $away['text'], 'away_url' => $away['url']);
}

/**
 * The words of "From a Trello board" and its dialog
 * (assets/js/workspace_board_import.js).
 *
 * @return array
 */
function ws_board_import_js_strings()
{
    return array(
        'bi_row'            => lang('From a Trello board'),
        'bi_row_help'       => lang('Bring its lists, cards and labels'),
        'bi_title'          => lang('Import a Trello board'),
        'bi_drop'           => lang('Drop the board’s JSON file here'),
        'bi_choose'         => lang('or choose a file'),
        'bi_how'            => ws_js_template('In Trello: the board’s menu, “Print, export and share”, “Export as JSON”. One board a file, {var:1} MB at most.', 1),
        'bi_one_file'       => lang('Choose one board file (.json).'),
        'bi_too_large'      => lang('The file is too large for the server.'),
        'bi_reading'        => lang('Reading the board…'),
        'bi_request_failed' => lang('The request did not reach the server. Check the connection and try again.'),
        'bi_lists'          => ws_js_template('{var:1} list{suffix:1}', 1),
        'bi_cards'          => ws_js_template('{var:1} card{suffix:1}', 1),
        'bi_cards_archived' => ws_js_template('{var:1} card{suffix:1} ({var:2} archived)', 2),
        'bi_labels'         => ws_js_template('{var:1} label{suffix:1}', 1),
        'bi_fields'         => ws_js_template('{var:1} field{suffix:1}', 1),
        'bi_people'         => ws_js_template('{var:1} people', 1),
        'bi_people_one' => lang('1 person'),
        'bi_part_lists'     => lang('Lists'),
        'bi_part_people'    => lang('People'),
        'bi_card_count'     => ws_js_template('{var:1} card{suffix:1}', 1),
        'bi_more'           => ws_js_template('{var:1} more', 1),
        'bi_nobody'         => lang('Nobody'),
        'bi_archived'       => ws_js_template('Bring archived cards as cancelled ({var:1})', 1),
        'bi_warnings'       => ws_js_template('{var:1} warning{suffix:1}', 1),
        'bi_import'         => lang('Import'),
        'bi_progress'       => ws_js_template('{var:1} of {var:2} card{suffix:2}', 2),
        'bi_clashes'        => lang('Show clashes'),
        'bi_open'           => lang('Open the channel'),
    );
}
