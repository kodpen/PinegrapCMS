<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - meetings on the plan: the video call of a plan item, its
 * meeting note, and the decisions and actions brought from that note into a
 * channel.
 *
 * A plan item carries the address of its call (ws_events.meeting_url): a
 * Jitsi room the form makes up, or a Google Meet, Teams or Zoom link pasted
 * in. The site never talks to those services; the address is only opened in
 * a new tab, from the item's Join button, the calendar and the board. A timed
 * item with a link tells its people WS_MEETING_REMIND_MINUTES before it
 * starts (reminders.php).
 *
 * The meeting note is an ordinary note (notes.php) written from a template:
 * a line tagging the item, its time and link, then four titled blocks -
 * attendees (a checklist, ticked for who came), agenda, decisions and action
 * items (tables). It belongs to whoever opened it and is shared like any
 * other note; it is found again by the item's tag in its body. From a note
 * with those blocks the decisions and the actions can be brought into a
 * channel: each decision as a decision message (kept on the Decisions tab),
 * each action as a task read the way /task reads one (people with @, a day,
 * ~estimate, !priority) - shown first, written only on confirmation. A row
 * that became a task gets the task's tag in the note, so it is not brought
 * twice; a decision already in that channel word for word is left out.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

/** The most decisions and actions one bringing over writes (the channel's rate limit is 20 a minute). */
define('WS_MEETING_TRANSFER_MAX', 15);

/**
 * A meeting link as it is kept: a web address of up to 500 characters, '' for
 * none, or false when it is not one. Whatever service it is - a Jitsi room,
 * Google Meet, Teams, Zoom - it is only ever opened in a new tab.
 *
 * @param mixed $value
 * @return string|false
 */
function ws_meeting_url_clean($value)
{
    $url = trim((string) $value);

    if ($url === '') {
        return '';
    }

    if ((mb_strlen($url) > 500) || !preg_match('#^https?://[^\s<>"]+$#i', $url) || (filter_var($url, FILTER_VALIDATE_URL) === false)) {
        return false;
    }

    return $url;
}

/**
 * Writes a plan item's meeting link and arms its notice:
 * WS_MEETING_REMIND_MINUTES before a timed item with a link starts. A changed
 * time arms it again; an all-day item, or one without a link, has none.
 *
 * The lines an earlier notice wrote go when the item is armed again: they say
 * "Starting soon" of a time that is no longer the meeting's, and while one is
 * unread ws_notify() would fold the next notice into it. An item saved after
 * its notice went, at the same time, tells the people it did not reach yet.
 *
 * @param int        $event_id
 * @param array|null $current   the row before the save, null for a new item
 * @param string     $url
 * @param int        $starts_at 0 for an all-day item
 */
function ws_meeting_link_set($event_id, $current, $url, $starts_at)
{
    $remind_at = (($url !== '') && ((int) $starts_at > 0)) ? max(1, (int) $starts_at - WS_MEETING_REMIND_MINUTES * 60) : 0;
    $rearm = !is_array($current) || ((int) $current['remind_at'] !== $remind_at);

    db("UPDATE ws_events SET meeting_url = '" . e($url) . "', remind_at = '" . $remind_at . "'"
        . ($rearm ? ", reminded_at = 0" : '') . "
        WHERE id = '" . (int) $event_id . "'");

    if (!is_array($current) || ((int) $current['reminded_at'] === 0)) {
        return;
    }

    if ($rearm) {
        ws_inbox_delete("kind = 'meeting_soon' AND event_id = '" . (int) $event_id . "'");
    } else {
        ws_meeting_notice_people($event_id);
    }
}

/**
 * Brings the notice of a meeting already announced in line with its people:
 * somebody added since is told while it is not over, the line of somebody
 * taken off goes. A notice that reached nobody (the meeting was over when
 * the job came to it) starts nothing.
 *
 * @param int $event_id
 */
function ws_meeting_notice_people($event_id)
{
    $told = array_map('intval', (array) db_values("SELECT user_id FROM ws_inbox WHERE kind = 'meeting_soon' AND event_id = '" . (int) $event_id . "'"));
    $event = empty($told) ? null : db_item("SELECT * FROM ws_events WHERE id = '" . (int) $event_id . "'");

    if (!is_array($event)) {
        return;
    }

    $people = ws_event_people_ids($event);
    $gone = array_values(array_unique(array_diff($told, $people)));

    if (!empty($gone)) {
        ws_inbox_delete("kind = 'meeting_soon' AND event_id = '" . (int) $event_id . "' AND user_id IN (" . implode(',', $gone) . ")");
    }

    if (((string) $event['meeting_url'] === '') || ((int) $event['ends_at'] <= time())) {
        return;
    }

    foreach (array_diff($people, $told) as $user_id) {
        ws_notify($user_id, 'meeting_soon', array('event_id' => (int) $event_id, 'actor_id' => 0));
    }
}

/**
 * The people a plan item is about who are still on the team: those named,
 * the department's or everybody's.
 *
 * @param array $event ws_events row
 * @return int[]
 */
function ws_event_people_ids($event)
{
    if ($event['scope'] === 'company') {
        return ws_team_ids();
    }

    $ids = array();
    $named = ($event['scope'] === 'department')
        ? db_values("SELECT user_id FROM ws_department_members WHERE department_id = '" . (int) $event['department_id'] . "'")
        : db_values("SELECT user_id FROM ws_event_people WHERE event_id = '" . (int) $event['id'] . "'");

    foreach ((array) $named as $user_id) {
        if (ws_is_team_member($user_id)) {
            $ids[(int) $user_id] = (int) $user_id;
        }
    }

    return array_values($ids);
}

/* ---------------------------------------------------------------------------
   The meeting note
   --------------------------------------------------------------------------- */

/**
 * The titles of the blocks a meeting note is read by, in the screen's
 * language and in English (a note written before the language changed).
 *
 * @param string $which decisions | actions
 * @return string[] lower case
 */
function ws_meeting_block_titles($which)
{
    $key = ($which === 'decisions') ? 'Decisions' : 'Action items';

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/commands.php');

    return array_values(array_unique(array(ws_lower(lang($key)), ws_lower($key))));
}

/**
 * The body of a new meeting note for a plan item.
 *
 * @param array $event ws_events row
 * @return string
 */
function ws_meeting_note_body($event)
{
    $all_day = ((int) $event['all_day'] === 1);
    $when = pg_short_time_text((int) $event['starts_at'], 'date') . ($all_day ? '' : ' ' . pg_short_time_text((int) $event['starts_at'], 'time') . '–' . pg_short_time_text((int) $event['ends_at'], 'time'));
    $lines = array('<#plan:' . (int) $event['id'] . '> · ' . $when);

    if ((string) ($event['meeting_url'] ?? '') !== '') {
        $lines[] = lang('Join') . ': ' . $event['meeting_url'];
    }

    // Who was asked, ticked for who came. A whole department is its tag; the
    // whole company is nobody by name.
    $attendees = array();

    if ($event['scope'] === 'department') {
        $attendees[] = '- [ ] <@dept:' . (int) $event['department_id'] . '>';
    } elseif ($event['scope'] === 'people') {
        foreach ((array) db_values("SELECT user_id FROM ws_event_people WHERE event_id = '" . (int) $event['id'] . "' ORDER BY user_id") as $user_id) {
            $attendees[] = '- [ ] <@user:' . (int) $user_id . '>';
        }
    }

    if (!empty($attendees)) {
        $lines[] = '';
        $lines[] = '::: ' . lang('Attendees');
        $lines = array_merge($lines, $attendees);
    }

    $lines[] = '';
    $lines[] = ws_template_note_table(lang('Agenda'), array(lang('Topic'), lang('Note')));
    $lines[] = '';
    $lines[] = ws_template_note_table(lang('Decisions'), array(lang('Decision')));
    $lines[] = '';
    $lines[] = ws_template_note_table(lang('Action items'), array(lang('Action item'), lang('Who'), lang('Due')));

    return implode("\n", $lines);
}

/**
 * The meeting note of a plan item for this person: the newest note they can
 * read that tags the item - their own first - or a new one written from the
 * template.
 *
 * @param array $viewer
 * @param int   $event_id
 * @return array ok, error, note_id, created
 */
function ws_meeting_note_open($viewer, $event_id)
{
    $fail = function ($error) {
        return array('ok' => false, 'error' => $error, 'note_id' => 0, 'created' => false);
    };

    if (!$viewer['member'] || !function_exists('ws_notes_ready') || !ws_notes_ready()) {
        return $fail(lang('Access denied.'));
    }

    $event = db_item("SELECT * FROM ws_events WHERE id = '" . (int) $event_id . "'");

    if (!is_array($event)) {
        return $fail(lang('Invalid request.'));
    }

    $tag = '<#plan:' . (int) $event['id'] . '>';
    $found = 0;

    foreach ((array) db_items("SELECT * FROM ws_notes WHERE body LIKE '%" . e(escape_like($tag)) . "%' ORDER BY (user_id = '" . (int) $viewer['id'] . "') DESC, updated_at DESC LIMIT 20") as $note) {
        if (ws_note_access($viewer, $note) !== '') {
            $found = (int) $note['id'];
            break;
        }
    }

    if ($found > 0) {
        return array('ok' => true, 'error' => '', 'note_id' => $found, 'created' => false);
    }

    $saved = ws_note_save($viewer, array(
        'title' => mb_substr($event['title'] . ' · ' . pg_short_time_text((int) $event['starts_at'], 'date'), 0, 200),
        'body'  => ws_meeting_note_body($event),
    ));

    return $saved['ok']
        ? array('ok' => true, 'error' => '', 'note_id' => (int) $saved['note_id'], 'created' => true)
        : $fail($saved['error']);
}

/**
 * The rows of a titled block of a note: a table's rows under its header, or a
 * checklist's items, with the line each sits on.
 *
 * @param string[] $lines
 * @param string[] $titles lower case
 * @return array[] line, cells (a checklist item is one cell)
 */
function ws_meeting_block_rows($lines, $titles)
{
    $count = count($lines);

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/commands.php');

    for ($i = 0; $i < $count; $i++) {
        $title = ws_block_title_line($lines[$i]);

        if (($title === null) || !in_array(ws_lower($title), $titles, true) || !ws_block_starts($lines, $i + 1)) {
            continue;
        }

        $rows = array();

        if (preg_match('/^\s*\|.*\|\s*$/', $lines[$i + 1])) {
            for ($j = $i + 3; ($j < $count) && preg_match('/^\s*\|.*\|\s*$/', $lines[$j]); $j++) {
                $rows[] = array('line' => $j, 'cells' => ws_table_cells($lines[$j]), 'table' => true);
            }
        } else {
            for ($j = $i + 1; ($j < $count) && preg_match('/^\s*[-*]\s\[( |x|X)\]\s+(.+)$/u', $lines[$j], $match); $j++) {
                $rows[] = array('line' => $j, 'cells' => array(trim($match[2])), 'table' => false);
            }
        }

        return $rows;
    }

    return array();
}

/**
 * Reads a meeting note: its decisions and its action items, each as it would
 * be brought into a channel, and whether it already was.
 *
 * @param array      $viewer
 * @param array      $note
 * @param array|null $channel the channel it would go to (for decisions already there)
 * @return array decisions (index, text, plain, done), actions (index, line,
 *               parsed task, title, people, due, error, done)
 */
function ws_meeting_note_read($viewer, $note, $channel)
{
    $lines = preg_split('/\r\n|\r|\n/', (string) $note['body']);
    $out = array('decisions' => array(), 'actions' => array());
    $team = ws_team_members();

    foreach (ws_meeting_block_rows($lines, ws_meeting_block_titles('decisions')) as $index => $row) {
        $text = trim(implode(' — ', array_filter($row['cells'], 'strlen')));

        if ($text === '') {
            continue;
        }

        // Compared as ws_message_send() stores it: a hand-typed @name is kept
        // as its person's tag, so the raw text would never match and the
        // decision would be brought again.
        $done = is_array($channel) && (bool) db_value("SELECT id FROM ws_messages
            WHERE channel_id = '" . (int) $channel['id'] . "' AND kind = 'decision' AND deleted_at = 0
                AND body = '" . e(ws_mentions_typed_channel(ws_tokens_normalise($text), $channel)) . "'
            LIMIT 1");

        $out['decisions'][] = array('index' => $index, 'text' => $text, 'plain' => ws_plain_text($viewer, $text), 'done' => $done);
    }

    foreach (ws_meeting_block_rows($lines, ws_meeting_block_titles('actions')) as $index => $row) {
        $text = trim(implode(' ', array_filter($row['cells'], 'strlen')));

        if ($text === '') {
            continue;
        }

        $parsed = ws_meeting_action_task($viewer, $text, $channel, $team);

        // Brought over already: the row carries its task's tag.
        $done = (bool) preg_match('/<#task:[0-9]{1,10}>/', $text);
        $parsed['refs'] = array_values(array_filter($parsed['refs'], function ($ref) {
            return strpos($ref, '<#task:') !== 0;
        }));

        if (empty($parsed['assignees']) && ($parsed['department_id'] === 0)) {
            $parsed['assignees'] = array((int) $viewer['id']);
        }

        // Checked here as ws_task_create() will check it, so a row that
        // cannot become a task is shown as such before anything is written.
        $error = '';

        if (!ws_can_assign_to($viewer, $parsed['assignees'])) {
            $error = lang('You may only give tasks to yourself or to the people in the departments you lead.');
        } else {
            $check = ws_task_validate($viewer, ws_meeting_task_data($parsed, $channel));

            $error = $check['ok'] ? ws_task_handover_refusal($viewer, $parsed, $parsed['assignees']) : $check['error'];
        }

        $out['actions'][] = array(
            'index'  => $index,
            'line'   => $row['line'],
            'table'  => $row['table'],
            'cells'  => $row['cells'],
            'task'   => $parsed,
            'title'  => $parsed['title'],
            'people' => array_values(ws_people($parsed['assignees'])),
            'due'    => $parsed['due_date'] ? ws_task_due_label(array('due_date' => $parsed['due_date'], 'due_time' => $parsed['due_time'], 'status' => 'todo'), ws_task_reader_today(), true) : lang('No due date'),
            'error'  => $error,
            'done'   => $done,
        );
    }

    return $out;
}

/**
 * An action item read as /task reads its line: a username typed after @ is
 * its person, a #name a label offered on the channel's tasks.
 *
 * @param array      $viewer
 * @param string     $text
 * @param array|null $channel
 * @param array[]    $team    ws_team_members()
 * @return array ws_command_parse_task() with label_ids and labels
 */
function ws_meeting_action_task($viewer, $text, $channel, $team)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/commands.php');

    return ws_command_task_labels($viewer, $channel, ws_command_typed_assignees(ws_command_parse_task($text, ws_task_reader_today()), $team));
}

/**
 * The task an action item would become, as ws_task_create() takes it.
 *
 * @param array      $parsed  ws_command_parse_task()
 * @param array|null $channel
 * @return array
 */
function ws_meeting_task_data($parsed, $channel)
{
    $data = array(
        'title'            => $parsed['title'],
        'priority'         => $parsed['priority'],
        'start_date'       => $parsed['start_date'],
        'due_date'         => $parsed['due_date'],
        'estimate_minutes' => $parsed['estimate_minutes'],
        'department_id'    => $parsed['department_id'],
        'channel_id'       => is_array($channel) ? (int) $channel['id'] : 0,
        'assignees'        => $parsed['assignees'],
        'refs'             => $parsed['refs'],
    );

    // Checked and written by ws_task_reminder_validate() when the site has
    // the column.
    if ($parsed['due_time'] !== null) {
        $data['due_time'] = $parsed['due_time'];
    }

    return $data;
}

/**
 * What the meeting note screen shows before bringing it over: the read
 * note without the parts only the server uses.
 *
 * @param array $read ws_meeting_note_read()
 * @return array
 */
function ws_meeting_note_preview($read)
{
    return array(
        'decisions' => array_map(function ($row) {
            return array('index' => $row['index'], 'text' => $row['plain'], 'done' => $row['done']);
        }, $read['decisions']),
        'actions'   => array_map(function ($row) {
            return array('index' => $row['index'], 'title' => $row['title'], 'people' => $row['people'], 'due' => $row['due'], 'error' => $row['error'], 'done' => $row['done']);
        }, $read['actions']),
        'max'       => WS_MEETING_TRANSFER_MAX,
        'seen'      => ws_meeting_rows_mark($read),
    );
}

/**
 * A mark of the rows a meeting note offers, by their words and their order:
 * the list on the screen names its rows by number, so a row written, moved
 * or taken out meanwhile is noticed. The tag a row gets once it became a
 * task is not among the words. Pure.
 *
 * @param array $read ws_meeting_note_read()
 * @return string
 */
function ws_meeting_rows_mark($read)
{
    $rows = array();

    foreach ($read['decisions'] as $row) {
        $rows[] = array('d', (int) $row['index'], (string) $row['text']);
    }

    foreach ($read['actions'] as $row) {
        $rows[] = array('a', (int) $row['index'], trim(preg_replace('/\s*<#task:[0-9]{1,10}>/', '', implode(' ', $row['cells']))));
    }

    return md5((string) json_encode($rows, JSON_PARTIAL_OUTPUT_ON_ERROR));
}

/**
 * ws_meeting_note_transfer() for one press at a time: two people bringing
 * the same note over take turns, and the second one finds the rows the first
 * one brought marked as done.
 *
 * @param array  $viewer
 * @param int    $note_id
 * @param array  $channel
 * @param int[]  $decisions
 * @param int[]  $actions
 * @param string $seen      ws_meeting_rows_mark() of the list on the screen,
 *                          '' where the caller has none
 * @return array ws_meeting_note_transfer()'s answer
 */
function ws_meeting_note_bring($viewer, $note_id, $channel, $decisions, $actions, $seen = '')
{
    $refused = function ($error) {
        return array('ok' => false, 'error' => $error, 'decisions' => 0, 'tasks' => 0, 'failed' => array());
    };

    // GET_LOCK names belong to the whole database server, hence the database.
    $lock = "CONCAT('pg_ws_meeting_', MD5(CONCAT(DATABASE(), ':', '" . (int) $note_id . "')))";

    if ((int) db_value("SELECT GET_LOCK(" . $lock . ", 20)") !== 1) {
        return $refused(lang('Somebody else is bringing this note over right now. Try again in a moment.'));
    }

    try {
        $note = ws_note_for($viewer, (int) $note_id, 'edit');

        if (!$note) {
            return $refused(lang('That note could not be found.'));
        }

        if (((string) $seen !== '') && ((string) $seen !== ws_meeting_rows_mark(ws_meeting_note_read($viewer, $note, $channel)))) {
            return $refused(lang('The note was changed meanwhile. Look at the list again.')) + array('changed' => true);
        }

        return ws_meeting_note_transfer($viewer, $note, $channel, $decisions, $actions);
    } finally {
        db_value("SELECT RELEASE_LOCK(" . $lock . ")");
    }
}

/**
 * Brings the chosen decisions and actions of a meeting note into a channel,
 * and tags each row that became a task with it in the note.
 *
 * @param array $viewer
 * @param array $note      ws_note_for(..., 'edit')
 * @param array $channel
 * @param int[] $decisions indexes from ws_meeting_note_read()
 * @param int[] $actions   indexes from ws_meeting_note_read()
 * @return array ok, error, decisions (written), tasks (written), failed (texts not written, with why)
 */
function ws_meeting_note_transfer($viewer, $note, $channel, $decisions, $actions)
{
    $out = array('ok' => true, 'error' => '', 'decisions' => 0, 'tasks' => 0, 'failed' => array());

    if (!ws_can_post_channel($viewer, $channel)) {
        return array('ok' => false, 'error' => lang('You cannot post in that channel.')) + $out;
    }

    $decisions = array_map('intval', (array) $decisions);
    $actions = array_map('intval', (array) $actions);

    if ((count($decisions) + count($actions)) > WS_MEETING_TRANSFER_MAX) {
        return array('ok' => false, 'error' => lang(array('string' => 'Bring at most {var:1} at a time.', 'vars' => WS_MEETING_TRANSFER_MAX))) + $out;
    }

    $read = ws_meeting_note_read($viewer, $note, $channel);
    $lines = preg_split('/\r\n|\r|\n/', (string) $note['body']);
    $marks = array();

    foreach ($read['decisions'] as $row) {
        if (!in_array($row['index'], $decisions, true) || $row['done']) {
            continue;
        }

        $sent = ws_message_send($viewer, $channel, $row['text'], array('kind' => 'decision'));

        if ($sent['ok']) {
            ws_message_ask_noted($viewer, $channel, $sent['message_id'], $row['text']);
            $out['decisions']++;
        } else {
            $out['failed'][] = $row['plain'] . ': ' . $sent['error'];
        }
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/commands.php');

    foreach ($read['actions'] as $row) {
        if (!in_array($row['index'], $actions, true) || $row['done']) {
            continue;
        }

        if ($row['error'] !== '') {
            $out['failed'][] = $row['title'] . ': ' . $row['error'];
            continue;
        }

        $created = ws_task_create($viewer, ws_meeting_task_data($row['task'], $channel));

        if (!$created['ok']) {
            $out['failed'][] = $row['title'] . ': ' . $created['error'];
            continue;
        }

        // Before the card is posted, so that it shows the labels.
        ws_command_task_labels_write($viewer, (int) $created['task_id'], $row['task']);

        $sent = ws_message_send($viewer, $channel, '', array('kind' => 'task', 'task_id' => $created['task_id']));

        if ($sent['ok']) {
            db("UPDATE ws_tasks SET source_message_id = '" . (int) $sent['message_id'] . "' WHERE id = '" . (int) $created['task_id'] . "'");
        }

        // The row says which task it became.
        $tag = '<#task:' . (int) $created['task_id'] . '>';

        if ($row['table']) {
            $cells = $row['cells'];
            $cells[0] = trim($cells[0] . ' ' . $tag);
            $now = '| ' . implode(' | ', array_map(function ($cell) {
                return str_replace('|', '\\|', $cell);
            }, $cells)) . ' |';
        } else {
            $now = rtrim($lines[$row['line']]) . ' ' . $tag;
        }

        $marks[] = array('line' => (int) $row['line'], 'was' => $lines[$row['line']], 'now' => $now);
        $out['tasks']++;
    }

    ws_meeting_note_mark($viewer, (int) $note['id'], $marks);

    return $out;
}

/**
 * Writes the tags of the tasks made into the note's rows. The note is read
 * again here: writing the tasks takes a while, and words somebody saved
 * meanwhile stay. A save landing in between is a conflict; the tags are then
 * laid on the note as it became.
 *
 * @param array   $viewer
 * @param int     $note_id
 * @param array[] $marks   line, was (the row as it was read), now (with its tag)
 */
function ws_meeting_note_mark($viewer, $note_id, $marks)
{
    for ($try = 0; !empty($marks) && ($try < 3); $try++) {
        $note = ws_note_for($viewer, $note_id, 'edit');

        if (!$note) {
            return;
        }

        $body = ws_meeting_lines_marked((string) $note['body'], $marks);

        if ($body === (string) $note['body']) {
            return;
        }

        $saved = ws_note_save($viewer, array('note_id' => (int) $note_id, 'body' => $body, 'revision' => (int) ($note['revision'] ?? 0)));

        if (empty($saved['conflict'])) {
            return;
        }
    }
}

/**
 * A note's text with the marked rows put in: each on its line, or where the
 * same row stands now; a row changed meanwhile is left as it is. Pure.
 *
 * @param string  $body
 * @param array[] $marks line, was, now
 * @return string
 */
function ws_meeting_lines_marked($body, $marks)
{
    $lines = preg_split('/\r\n|\r|\n/', (string) $body);

    foreach ((array) $marks as $mark) {
        $at = (($lines[$mark['line']] ?? null) === $mark['was']) ? $mark['line'] : array_search($mark['was'], $lines, true);

        if ($at !== false) {
            $lines[$at] = $mark['now'];
        }
    }

    return implode("\n", $lines);
}

/**
 * The texts the meeting parts of the screens show.
 *
 * @return array key => text
 */
function ws_meetings_js_strings()
{
    return array(
        'meeting_link'            => lang('Meeting link'),
        'meeting_link_help'       => lang('Google Meet, Teams, Zoom or any web address. Its people are told ten minutes before it starts.'),
        'meeting_jitsi'           => lang('Make a Jitsi room'),
        'meeting_join'            => lang('Join'),
        'meeting_note'            => lang('Meeting note'),
        'meeting_note_help'       => lang('Opens the meeting note: attendees, agenda, decisions and action items.'),
        'meeting_transfer'        => lang('Bring to a channel'),
        'meeting_transfer_title'  => lang('Decisions and action items'),
        'meeting_transfer_again'  => lang('Try again'),
        'meeting_transfer_help'   => lang('Decisions are written in the channel and kept on its Decisions tab. Action items become tasks: people with @, a day such as friday or 26.10, ~2h, !urgent.'),
        'meeting_transfer_none'   => lang('There is nothing under Decisions or Action items yet.'),
        'meeting_transfer_done'   => lang('Already in the channel'),
        'meeting_transfer_task'   => lang('Already a task'),
        'meeting_transfer_go'     => lang('Bring over'),
        'meeting_transfer_result' => ws_js_template('{var:1} decision(s) and {var:2} task(s) brought to the channel.', 2),
        'meeting_transfer_failed' => lang('Some could not be brought over:'),
        'meeting_channel'         => lang('Channel'),
        'meeting_decisions'       => lang('Decisions'),
        'meeting_actions'         => lang('Action items'),
    );
}
