<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Page Design Studio - the work's list of a request to the Assistant.
 *
 * Every tool call of a request from the editor adds one line to its list:
 * what was done, where, and how it came out. The list is shown in the
 * Assistant tab while the request runs and stays after it. A stopped or
 * refused request also keeps its transcript (what the model said and
 * called), so "Go on" can hand both to a new request that reads the page
 * again; "Start again" asks the same words afresh. A new request is told
 * what the last requests of its page did.
 *
 * The list and the transcript live in one private file a request under
 * data/design_ai/ (data/ is closed to the web): no table or column holds
 * them. The transcript is dropped once the request is answered; the list
 * stays.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2026 Erdal Güral. All rights reserved.
 * @license     Proprietary, see license-editors.txt
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

/** The most lines one request's list keeps; older ones are folded. */
define('PG_DESIGN_AI_WORK_LINES', 60);

/** The most entries a kept transcript holds, newest kept. */
define('PG_DESIGN_AI_WORK_TALK', 40);

/** The most characters of one transcript entry. */
define('PG_DESIGN_AI_WORK_TALK_CUT', 600);

/** How many of the newest turns of a page's conversation are told in full. */
define('PG_DESIGN_AI_TALK_FULL', 6);

/** The most older turns told in one line each, before the full ones. */
define('PG_DESIGN_AI_TALK_LINES', 20);

/** The most characters of the conversation's data block. */
define('PG_DESIGN_AI_TALK_MAX', 12000);

/** The most characters of the person's words in a full turn. */
define('PG_DESIGN_AI_TALK_WORDS', 1500);

/** The most characters of the assistant's reply in a full turn. */
define('PG_DESIGN_AI_TALK_REPLY', 2000);

/** The most "New conversation" marks a page keeps. */
define('PG_DESIGN_AI_TALK_MARKS', 20);

/** The name of the conversation's data block; Context counts it apart. */
define('PG_DESIGN_AI_TALK_BLOCK', 'conversation');

/**
 * The folder of the work files.
 *
 * @return string
 */
function pg_design_ai_work_dir()
{
    return PG_FUNCTIONS_DIR . '/data/design_ai';
}

/**
 * A request's work file.
 *
 * @param int $id
 * @return string
 */
function pg_design_ai_work_path($id)
{
    return pg_design_ai_work_dir() . '/request-' . (int) $id . '.json';
}

/**
 * A request's work: lines, transcript (null when none is kept), continues
 * (the request it takes up), before (the list and transcript it took up),
 * continued_by (the request that took it up), attachments (the files and
 * folders it carries, pg_design_ai_attach_resolve()).
 *
 * @param int $id
 * @return array
 */
function pg_design_ai_work_read($id)
{
    $work = array('lines' => array(), 'transcript' => null, 'continues' => 0, 'before' => null, 'continued_by' => 0, 'attachments' => array(), 'fix' => null);
    $path = pg_design_ai_work_path($id);

    if (((int) $id <= 0) || !is_file($path)) {
        return $work;
    }

    $data = json_decode((string) @file_get_contents($path), true);

    return is_array($data) ? array_merge($work, $data) : $work;
}

/**
 * Writes a request's work.
 *
 * @param int   $id
 * @param array $work
 * @return bool
 */
function pg_design_ai_work_write($id, $work)
{
    if ((int) $id <= 0) {
        return false;
    }

    $dir = pg_design_ai_work_dir();

    if (!is_dir($dir) && !@mkdir($dir, 0755, true) && !is_dir($dir)) {
        return false;
    }

    $flags = JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | (defined('JSON_INVALID_UTF8_SUBSTITUTE') ? JSON_INVALID_UTF8_SUBSTITUTE : 0); // phpcs:ignore PHPCompatibility.Constants.NewConstants.json_invalid_utf8_substituteFound -- guarded by defined()

    return @file_put_contents(pg_design_ai_work_path($id), (string) json_encode($work, $flags), LOCK_EX) !== false;
}

/**
 * Changes a request's work under one read and one write.
 *
 * @param int      $id
 * @param callable $change gets the work, returns it changed
 * @return array the work as written
 */
function pg_design_ai_work_change($id, $change)
{
    $work = $change(pg_design_ai_work_read($id));
    pg_design_ai_work_write($id, $work);

    return $work;
}

/**
 * A list with one more line; past the limit the oldest go.
 *
 * @param array $lines
 * @param array $line
 * @param int   $max
 * @return array
 */
function pg_design_ai_work_append($lines, $line, $max = PG_DESIGN_AI_WORK_LINES)
{
    $lines = array_values((array) $lines);
    $lines[] = $line;

    return (count($lines) > $max) ? array_slice($lines, -$max) : $lines;
}

/**
 * The line a tool call leaves, before its words are chosen: kind, tool,
 * where (a page's or component's name), n (a count), q (searched words), ok.
 *
 * @param string $name   the tool
 * @param array  $args   what it was called with
 * @param mixed  $result what the model was told
 * @param string $where  the place's name
 * @return array|null null for a call that leaves no line
 */
function pg_design_ai_work_line_of($name, $args, $result, $where = '')
{
    $result = is_array($result) ? $result : array();
    $ok = !isset($result['error']);
    $line = array('kind' => 'change', 'tool' => (string) $name, 'where' => (string) $where, 'n' => 0, 'q' => '', 'ok' => $ok, 'at' => time());

    switch ($name) {
        case 'read_page':
            $line['kind'] = (trim((string) ($args['node'] ?? '')) !== '') ? 'read_node' : 'read';
            break;

        case 'list_pages':
            $line['kind'] = 'list';
            $line['where'] = '';
            $line['n'] = isset($result['pages']) && is_array($result['pages']) ? count($result['pages']) : 0;
            break;

        case 'find_text':
            $line['kind'] = 'find';
            $line['where'] = '';
            $line['q'] = mb_substr(trim(preg_replace('/\s+/u', ' ', (string) ($args['words'] ?? ''))), 0, 60);
            $line['n'] = isset($result['places']) && is_array($result['places']) ? count($result['places']) : 0;
            break;

        case 'find_components':
            $line['kind'] = 'parts';
            $line['where'] = '';
            $line['q'] = mb_substr(trim(preg_replace('/\s+/u', ' ', (string) ($args['words'] ?? ''))), 0, 60);

            foreach (array('blocks', 'components', 'library') as $key) {
                $line['n'] += (isset($result[$key]) && is_array($result[$key])) ? count($result[$key]) : 0;
            }

            break;

        case 'read_recipe':
            $line['kind'] = 'recipe';
            $line['where'] = '';
            $line['q'] = isset($result['recipe']) ? (string) $result['recipe'] : mb_substr(trim((string) ($args['name'] ?? '')), 0, 60);
            break;

        case 'draw_picture':
            $line['kind'] = 'picture';
            $line['q'] = isset($result['picture']['width']) ? (int) $result['picture']['width'] . ' × ' . (int) $result['picture']['height'] : '';
            break;

        // A line's own line is written when the person answers
        // (pg_design_ai_work_console()).
        case 'console_run':
            return null;

        case 'console_read':
            $line['kind'] = 'console';
            $line['where'] = '';
            $line['n'] = (int) ($result['errors'] ?? 0);
            break;

        default:
            if (!in_array($name, pg_design_ai_tool_names(), true)) {
                return null;
            }
    }

    return $line;
}

/**
 * The name of the place a tool call is about: a shared component's, else
 * the page's (the one the person stands on when none is named).
 *
 * @param array $row
 * @param array $args
 * @return string
 */
function pg_design_ai_work_where($row, $args)
{
    $component_id = (int) ($args['component_id'] ?? 0);

    if (($component_id > 0) && pg_design_ai_is_site_request($row)) {
        $target = pg_design_ai_component_target($component_id);

        return $target ? (string) $target['page_name'] : '';
    }

    $page_id = (int) ($args['page_id'] ?? 0);
    $page_id = (pg_design_ai_is_site_request($row) && ($page_id > 0)) ? $page_id : (int) $row['page_id'];
    $page = pg_design_ai_page($page_id);

    return $page ? (string) $page['page_name'] : '';
}

/**
 * Adds the line of a tool call to a request's list.
 *
 * @param array  $row
 * @param string $name
 * @param array  $args
 * @param mixed  $result
 */
function pg_design_ai_work_tool($row, $name, $args, $result)
{
    if (!pg_design_ai_is_design_request($row)) {
        return;
    }

    $args = is_array($args) ? $args : array();
    $where = in_array($name, pg_design_ai_site_tool_names(), true) ? '' : pg_design_ai_work_where($row, $args);
    $line = pg_design_ai_work_line_of($name, $args, $result, $where);

    if ($line) {
        pg_design_ai_work_change((int) $row['id'], function ($work) use ($line) {
            $work['lines'] = pg_design_ai_work_append($work['lines'], $line);

            return $work;
        });
    }
}

/**
 * Adds the line of a proposal kept for a request, from either assistant.
 *
 * @param array  $request
 * @param string $where
 * @param int    $count the proposal's operations
 */
function pg_design_ai_work_proposed($request, $where, $count)
{
    if (!is_array($request) || !pg_design_ai_is_design_request($request)) {
        return;
    }

    $line = array('kind' => 'proposed', 'tool' => '', 'where' => (string) $where, 'n' => (int) $count, 'q' => '', 'ok' => true, 'at' => time());

    pg_design_ai_work_change((int) $request['id'], function ($work) use ($line) {
        $work['lines'] = pg_design_ai_work_append($work['lines'], $line);

        return $work;
    });
}

/**
 * A model conversation as it is kept: the assistant's words and the calls
 * it made, and what each tool answered, cut short. The system prompt and
 * the first message (the page, read again on "Go on") are left out.
 *
 * @param array $messages the conversation (ai_state messages)
 * @return array of [who, text]
 */
function pg_design_ai_work_transcript($messages)
{
    $out = array();
    $flags = JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE;
    $cut = function ($text) {
        $text = trim(preg_replace('/\s+/u', ' ', (string) $text));

        return (mb_strlen($text) > PG_DESIGN_AI_WORK_TALK_CUT) ? mb_substr($text, 0, PG_DESIGN_AI_WORK_TALK_CUT) . '…' : $text;
    };

    foreach (array_slice(array_values((array) $messages), 2) as $message) {
        $role = (string) ($message['role'] ?? '');

        if ($role === 'assistant') {
            $text = (string) ($message['content'] ?? '');

            foreach ((array) ($message['tool_calls'] ?? array()) as $call) {
                $text .= ' ' . (string) ($call['function']['name'] ?? '') . '(' . (string) ($call['function']['arguments'] ?? '') . ')';
            }

            if (trim($text) !== '') {
                $out[] = array('assistant', $cut($text));
            }
        } elseif ($role === 'tool') {
            $out[] = array('tool', $cut(is_string($message['content'] ?? null) ? $message['content'] : json_encode($message['content'] ?? '', $flags)));
        } elseif ($role === 'user') {
            $out[] = array('site', $cut(is_string($message['content'] ?? null) ? $message['content'] : ''));
        }
    }

    return array_slice($out, -PG_DESIGN_AI_WORK_TALK);
}

/**
 * Keeps a request's transcript when it stops or is refused before an
 * answer; Pinegrap AI's conversation is on the request (ai_state), Claude's
 * is in its own cloud and leaves the list alone.
 *
 * @param array $row the request as it was before it closed
 */
function pg_design_ai_work_halted($row)
{
    if (!is_array($row) || !pg_design_ai_is_design_request($row)) {
        return;
    }

    $state = json_decode((string) ($row['ai_state'] ?? ''), true);
    $talk = (is_array($state) && !empty($state['messages'])) ? pg_design_ai_work_transcript($state['messages']) : array();

    pg_design_ai_work_change((int) $row['id'], function ($work) use ($talk) {
        $work['transcript'] = $talk;

        return $work;
    });
}

/**
 * Drops what an answered request no longer needs: the transcripts.
 *
 * @param int $id
 */
function pg_design_ai_work_answered($id)
{
    if (!is_file(pg_design_ai_work_path($id))) {
        return;
    }

    pg_design_ai_work_change($id, function ($work) {
        $work['transcript'] = null;

        if (is_array($work['before'])) {
            $work['before']['transcript'] = null;
        }

        return $work;
    });
}

/**
 * Whether "Go on" or "Start again" can take up a request: one from the
 * editor that stopped or was refused, asked by this person, not taken up
 * yet.
 *
 * @param array $row
 * @param int   $user_id
 * @param array $work pg_design_ai_work_read()
 * @return bool
 */
function pg_design_ai_work_resumable($row, $user_id, $work)
{
    return is_array($row) && pg_design_ai_is_design_request($row)
        && in_array((string) $row['status'], array('cancelled', 'failed'), true)
        && ((int) $row['requested_by'] === (int) $user_id)
        && ((int) $work['continued_by'] === 0);
}

/**
 * Ties a new request to the one it takes up. "Go on" carries the list and
 * the transcript over; "Start again" carries nothing. Either way the old
 * request's transcript is dropped and it cannot be taken up twice.
 *
 * @param int    $new_id
 * @param int    $old_id
 * @param string $mode go_on | again
 */
function pg_design_ai_work_take_up($new_id, $old_id, $mode)
{
    $old = pg_design_ai_work_read($old_id);

    if ($mode === 'go_on') {
        $before = array('lines' => $old['lines'], 'transcript' => $old['transcript']);

        pg_design_ai_work_change($new_id, function ($work) use ($old_id, $before) {
            $work['continues'] = (int) $old_id;
            $work['before'] = $before;

            return $work;
        });
    }

    pg_design_ai_work_change($old_id, function ($work) use ($new_id) {
        $work['transcript'] = null;
        $work['continued_by'] = (int) $new_id;

        return $work;
    });
}

/**
 * Checks a "Go on" or "Start again" before the new request is made.
 *
 * @param array  $user
 * @param int    $old_id
 * @param string $mode
 * @param int    $page_id the page the new request is asked on
 * @return array ok, error, row
 */
function pg_design_ai_work_take_up_check($user, $old_id, $mode, $page_id)
{
    $fail = function ($error) {
        return array('ok' => false, 'error' => $error, 'row' => null);
    };

    if (!in_array($mode, array('go_on', 'again'), true)) {
        return $fail(lang('Sorry, we could not accept your request.'));
    }

    $row = pg_design_ai_request($old_id);

    if (!$row || !pg_design_ai_work_resumable($row, (int) $user['id'], pg_design_ai_work_read($old_id))) {
        return $fail(lang('This request cannot be taken up again.'));
    }

    if (!pg_design_ai_is_site_request($row) && ((int) $row['page_id'] !== (int) $page_id)) {
        return $fail(lang('This request cannot be taken up again.'));
    }

    return array('ok' => true, 'error' => '', 'row' => $row);
}

/**
 * A line in plain English for the model: what was done, where, how.
 *
 * @param array $line
 * @return string
 */
function pg_design_ai_work_line_text($line)
{
    $what = array(
        'read'     => 'read the page',
        'read_node' => 'read an element',
        'list'     => 'listed the pages',
        'find'     => 'searched for "' . (string) ($line['q'] ?? '') . '"',
        'proposed' => 'proposed ' . (int) ($line['n'] ?? 0) . ' changes',
        'console'  => 'read the Console (' . (int) ($line['n'] ?? 0) . ' errors)',
        'recipe'   => 'read the recipe ' . (string) ($line['q'] ?? ''),
        'console_run' => 'ran "' . (string) ($line['q'] ?? '') . '" in the Console (' . (int) ($line['n'] ?? 0) . ' errors)',
    );
    $kind = (string) ($line['kind'] ?? '');
    $text = isset($what[$kind]) ? $what[$kind] : 'called ' . (string) ($line['tool'] ?? '');

    if ((string) ($line['where'] ?? '') !== '') {
        $text .= ' on "' . $line['where'] . '"';
    }

    return '- ' . $text . (empty($line['ok']) ? ' (refused)' : '');
}

/**
 * The file of a page's "New conversation" marks, beside the work files.
 *
 * @param int $page_id
 * @return string
 */
function pg_design_ai_talk_path($page_id)
{
    return pg_design_ai_work_dir() . '/page-' . (int) $page_id . '.json';
}

/**
 * A page's "New conversation" marks, oldest first: after (the newest
 * request id when it was pressed: that request and the ones before it are
 * no longer told), at, by.
 *
 * @param int $page_id
 * @return array[]
 */
function pg_design_ai_talk_marks($page_id)
{
    $path = pg_design_ai_talk_path($page_id);

    if (((int) $page_id <= 0) || !is_file($path)) {
        return array();
    }

    $data = json_decode((string) @file_get_contents($path), true);
    $out = array();

    foreach ((is_array($data) && isset($data['marks'])) ? (array) $data['marks'] : array() as $mark) {
        if (is_array($mark) && ((int) ($mark['after'] ?? 0) > 0)) {
            $out[] = array('after' => (int) $mark['after'], 'at' => (int) ($mark['at'] ?? 0), 'by' => (int) ($mark['by'] ?? 0));
        }
    }

    return $out;
}

/**
 * The request id the conversation starts after: the newest mark's. Pure.
 *
 * @param array[] $marks pg_design_ai_talk_marks()
 * @return int 0 when the page has no mark
 */
function pg_design_ai_talk_after($marks)
{
    $after = 0;

    foreach ((array) $marks as $mark) {
        $after = max($after, (int) ($mark['after'] ?? 0));
    }

    return $after;
}

/**
 * Marks with one more; past the limit the oldest go. Pure.
 *
 * @param array[] $marks
 * @param array   $mark after, at, by
 * @return array[]
 */
function pg_design_ai_talk_add_mark($marks, $mark)
{
    $marks = array_values((array) $marks);

    // Pressed twice with no request between: one mark.
    if ($marks && ((int) $marks[count($marks) - 1]['after'] >= (int) $mark['after'])) {
        return $marks;
    }

    $marks[] = array('after' => (int) $mark['after'], 'at' => (int) $mark['at'], 'by' => (int) $mark['by']);

    return array_slice($marks, -PG_DESIGN_AI_TALK_MARKS);
}

/**
 * "New conversation" on the Context row: the page's next request is told
 * nothing from before now. Anyone who may ask on the page may press it.
 *
 * @param array $user
 * @param int   $page_id
 * @return array ok, error, marks
 */
function pg_design_ai_talk_mark($user, $page_id)
{
    $fail = function ($error) {
        return array('ok' => false, 'error' => $error, 'marks' => array());
    };

    if (!pg_design_ai_user_may($user)) {
        return $fail(lang('Only designers can ask an assistant to change a page.'));
    }

    if (((int) $page_id <= 0) || !pg_design_ai_page($page_id)) {
        return $fail(lang('The page was not found.'));
    }

    $newest = db_item("SELECT MAX(id) AS id FROM ws_ai_requests");
    $after = is_array($newest) ? (int) $newest['id'] : 0;
    $marks = pg_design_ai_talk_marks($page_id);

    if ($after <= 0) {
        return array('ok' => true, 'error' => '', 'marks' => $marks);
    }

    $marks = pg_design_ai_talk_add_mark($marks, array('after' => $after, 'at' => time(), 'by' => (int) $user['id']));
    $dir = pg_design_ai_work_dir();

    if ((!is_dir($dir) && !@mkdir($dir, 0755, true) && !is_dir($dir))
        || (@file_put_contents(pg_design_ai_talk_path($page_id), (string) json_encode(array('marks' => $marks)), LOCK_EX) === false)) {
        return $fail(lang('The new conversation could not be started.'));
    }

    return array('ok' => true, 'error' => '', 'marks' => $marks);
}

/**
 * Does an earlier request belong to a new request's conversation? The same
 * set as the tab (pg_design_ai_requests_for_page()): asked from the editor
 * on the page, or for the whole site by the same person; older than the new
 * request and newer than the page's last mark. Pure.
 *
 * @param array $old   ws_ai_requests row
 * @param array $row   the new request
 * @param int   $after pg_design_ai_talk_after()
 * @return bool
 */
function pg_design_ai_talk_belongs($old, $row, $after)
{
    if (!pg_design_ai_is_design_request($old)) {
        return false;
    }

    $id = (int) $old['id'];

    if (($id >= (int) $row['id']) || ($id <= (int) $after)) {
        return false;
    }

    return ((int) $old['page_id'] === (int) $row['page_id'])
        || (pg_design_ai_is_site_request($old) && ((int) $old['requested_by'] === (int) $row['requested_by']));
}

/**
 * The SQL condition of a new request's conversation, the twin of
 * pg_design_ai_talk_belongs(). Pure.
 *
 * @param array $row
 * @param int   $after
 * @return string
 */
function pg_design_ai_talk_where($row, $after)
{
    return "(page_id = '" . (int) $row['page_id'] . "' OR (node_id = '" . e(PG_DESIGN_AI_SITE) . "' AND requested_by = '" . (int) $row['requested_by'] . "'))"
        . " AND message_id = 0 AND note_id = 0 AND id < '" . (int) $row['id'] . "' AND id > '" . (int) $after . "'";
}

/**
 * The turns of a new request's conversation, oldest first: the newest
 * PG_DESIGN_AI_TALK_FULL + PG_DESIGN_AI_TALK_LINES requests of it, whatever
 * they did. The request a "Go on" takes up is told on its own.
 *
 * @param array $row
 * @param int   $skip the request taken up (0: none)
 * @return array[] pg_design_ai_talk_turn()
 */
function pg_design_ai_talk_turns($row, $skip = 0)
{
    $after = pg_design_ai_talk_after(pg_design_ai_talk_marks((int) $row['page_id']));
    $turns = array();

    foreach ((array) db_items("SELECT id, page_id, node_id, message_id, note_id, requested_by, status, note_text, note_reply, error, created_at
        FROM ws_ai_requests WHERE " . pg_design_ai_talk_where($row, $after) . "
        ORDER BY id DESC LIMIT " . (PG_DESIGN_AI_TALK_FULL + PG_DESIGN_AI_TALK_LINES + 1)) as $old) {
        if (((int) $old['id'] === (int) $skip) || !pg_design_ai_talk_belongs($old, $row, $after)) {
            continue;
        }

        $proposals = (array) db_items("SELECT summary, status, steps FROM design_proposals WHERE request_id = '" . (int) $old['id'] . "' AND " . PG_DESIGN_AI_ROWS . " ORDER BY id");
        $turns[] = pg_design_ai_talk_turn($old, $proposals, pg_design_ai_work_read((int) $old['id'])['lines']);
    }

    return array_reverse(array_slice($turns, 0, PG_DESIGN_AI_TALK_FULL + PG_DESIGN_AI_TALK_LINES));
}

/**
 * One turn of the conversation. Pure.
 *
 * @param array   $old       ws_ai_requests row
 * @param array[] $proposals design_proposals rows (summary, status, steps)
 * @param array[] $lines     the work's list
 * @return array id, status, at, site, words, reply, proposals (summary,
 *               status, lines), work (text lines)
 */
function pg_design_ai_talk_turn($old, $proposals, $lines)
{
    $out = array();

    foreach ((array) $proposals as $proposal) {
        $steps = json_decode((string) ($proposal['steps'] ?? ''), true);

        $out[] = array(
            'summary' => (string) ($proposal['summary'] ?? ''),
            'status'  => (string) ($proposal['status'] ?? ''),
            'lines'   => (is_array($steps) && isset($steps['lines'])) ? array_values(array_map('strval', (array) $steps['lines'])) : array(),
        );
    }

    $reply = trim((string) ($old['note_reply'] ?? ''));

    if (($reply === '') && ((string) ($old['error'] ?? '') !== '')) {
        $reply = 'Not done: ' . (string) $old['error'];
    }

    return array(
        'id'        => (int) $old['id'],
        'status'    => (string) $old['status'],
        'at'        => (int) $old['created_at'],
        'site'      => pg_design_ai_is_site_request($old),
        'words'     => trim((string) $old['note_text']),
        'reply'     => $reply,
        'proposals' => $out,
        'work'      => array_map('pg_design_ai_work_line_text', array_slice((array) $lines, -8)),
    );
}

/**
 * A text cut to a length, an ellipsis where it was cut. Pure.
 *
 * @param string $text
 * @param int    $max
 * @return string
 */
function pg_design_ai_talk_cut($text, $max)
{
    $text = (string) $text;

    return (mb_strlen($text) > $max) ? rtrim(mb_substr($text, 0, max(1, $max - 1))) . '…' : $text;
}

/**
 * A turn told in full. Pure.
 *
 * @param array $turn pg_design_ai_talk_turn()
 * @return string
 */
function pg_design_ai_talk_full($turn)
{
    $text = 'Turn (' . $turn['status'] . ', ' . date('Y-m-d H:i', (int) $turn['at']) . ($turn['site'] ? ', the whole site' : '') . ")\n"
        . 'Person: ' . pg_design_ai_talk_cut($turn['words'], PG_DESIGN_AI_TALK_WORDS) . "\n"
        . 'Assistant: ' . (($turn['reply'] !== '') ? pg_design_ai_talk_cut($turn['reply'], PG_DESIGN_AI_TALK_REPLY) : '(no reply)');

    foreach (array_slice((array) $turn['proposals'], 0, 6) as $proposal) {
        $text .= "\n" . 'Proposed (' . $proposal['status'] . '): ' . pg_design_ai_talk_cut($proposal['summary'], 200);

        foreach (array_slice($proposal['lines'], 0, 6) as $line) {
            $text .= "\n  - " . pg_design_ai_talk_cut($line, 160);
        }
    }

    if (!$turn['proposals'] && $turn['work']) {
        $text .= "\n" . 'Work:' . "\n" . implode("\n", $turn['work']);
    }

    return $text;
}

/**
 * A turn told in one line: the words shortened and what was done. Pure.
 *
 * @param array $turn
 * @return string
 */
function pg_design_ai_talk_line($turn)
{
    $done = array();

    foreach ((array) $turn['proposals'] as $proposal) {
        $done[] = 'proposed "' . pg_design_ai_talk_cut($proposal['summary'], 60) . '" (' . $proposal['status'] . ')';
    }

    if (!$done) {
        $done[] = ($turn['reply'] !== '') ? 'answered "' . pg_design_ai_talk_cut(preg_replace('/\s+/u', ' ', $turn['reply']), 100) . '"' : 'no reply';
    }

    return '- ' . date('Y-m-d H:i', (int) $turn['at']) . ' (' . $turn['status'] . '): "' . pg_design_ai_talk_cut(preg_replace('/\s+/u', ' ', $turn['words']), 120) . '" -> '
        . implode('; ', array_slice($done, 0, 3));
}

/**
 * The conversation's text: older turns one line each (at most
 * PG_DESIGN_AI_TALK_LINES), then the newest PG_DESIGN_AI_TALK_FULL in full.
 * Over PG_DESIGN_AI_TALK_MAX characters the oldest full turn becomes a line,
 * until it fits. Pure.
 *
 * @param array[] $turns oldest first
 * @param int     $max
 * @return string '' when there is no turn
 */
function pg_design_ai_talk_text($turns, $max = PG_DESIGN_AI_TALK_MAX)
{
    $turns = array_values((array) $turns);

    if (!$turns) {
        return '';
    }

    $split = max(0, count($turns) - PG_DESIGN_AI_TALK_FULL);

    do {
        $lines = array_slice(array_map('pg_design_ai_talk_line', array_slice($turns, 0, $split)), -PG_DESIGN_AI_TALK_LINES);
        $full = array_map('pg_design_ai_talk_full', array_slice($turns, $split));
        $text = ($lines ? "Older turns:\n" . implode("\n", $lines) . ($full ? "\n\n" : '') : '') . implode("\n\n", $full);
        $split++;
    } while ((mb_strlen($text) > $max) && ($split <= count($turns)));

    return pg_design_ai_talk_cut($text, $max);
}

/**
 * What a new request is told beside its own brief: the page's conversation
 * since its last "New conversation" (pg_design_ai_talk_text()), and for
 * "Go on" the stopped request's list and transcript. Each inside a data
 * block: a page's names and a person's words are data.
 *
 * @param array $row the new request
 * @return string[] lines, none when there is nothing to tell
 */
function pg_design_ai_work_brief($row)
{
    if (!is_array($row) || !pg_design_ai_is_design_request($row) || !function_exists('pg_ai_data_block')) {
        return array();
    }

    $parts = array();
    $work = pg_design_ai_work_read((int) $row['id']);
    $talk = pg_design_ai_talk_text(pg_design_ai_talk_turns($row, (int) $work['continues']));

    if ($talk !== '') {
        $parts[] = 'The conversation on this page so far, oldest first: the newest turns in full (the person\'s words, your reply, what was proposed), older ones in one line each. Read it as what was said before this request; it starts at the last "New conversation".';
        $parts[] = pg_ai_data_block(PG_DESIGN_AI_TALK_BLOCK, $talk);
        $parts[] = '';
    }

    if (is_array($work['before'])) {
        $parts[] = 'This request was stopped before it was done and is now taken up again. The page below was read again just now. What was done before the stop:';
        $parts[] = pg_ai_data_block('work before the stop', implode("\n", array_map('pg_design_ai_work_line_text', (array) $work['before']['lines'])));

        if (!empty($work['before']['transcript'])) {
            $parts[] = 'What was said and called before the stop:';
            $parts[] = pg_ai_data_block('transcript before the stop', implode("\n", array_map(function ($entry) {
                return $entry[0] . ': ' . $entry[1];
            }, (array) $work['before']['transcript'])));
        }

        $parts[] = 'Changes made with the page tools before the stop were not kept: make again those still needed, then go on from where it stopped.';
        $parts[] = '';
    }

    if (function_exists('pg_design_ai_attach_brief')) {
        $parts = array_merge($parts, pg_design_ai_attach_brief((array) $work['attachments']));
    }

    // "Fix what is found": the findings, and the size it is asked for.
    if (function_exists('pg_design_ai_fix_brief')) {
        $parts = array_merge($parts, pg_design_ai_fix_brief(isset($work['fix']) && is_array($work['fix']) ? $work['fix'] : null));
    }

    return $parts;
}

/**
 * A list as the editor shows it: icon state (done, refused, proposed),
 * what, where and the result in the person's language.
 *
 * @param array $lines
 * @return array[]
 */
function pg_design_ai_work_present($lines)
{
    $tools = array(
        'page_set'     => lang('Changed an element'),
        'page_replace' => lang('Rewrote an element'),
        'page_insert'  => lang('Added an element'),
        'page_remove'  => lang('Removed an element'),
        'page_css'     => lang('Wrote the page\'s CSS'),
        'page_rewrite' => lang('Rewrote the page'),
        'page_details'   => lang('Wrote the page\'s details'),
        'design_details' => lang('Wrote the design\'s details'),
        'replace_text_many' => lang('Replaced words'),
        'place_component'   => lang('Placed a component'),
    );
    $out = array();

    foreach ((array) $lines as $line) {
        $kind = (string) ($line['kind'] ?? '');
        $n = (int) ($line['n'] ?? 0);
        $result = '';
        $refused = lang('Not done');

        switch ($kind) {
            case 'read':
                $what = lang('Read the page');
                break;

            case 'read_node':
                $what = lang('Read an element');
                break;

            case 'list':
                $what = lang('Listed the pages');
                $result = lang(array('string' => '{var:1} pages', 'vars' => $n));
                break;

            case 'find':
                $what = lang(array('string' => 'Searched for “{var:1}”', 'vars' => (string) ($line['q'] ?? '')));
                $result = lang(array('string' => '{var:1} places', 'vars' => $n));
                break;

            case 'parts':
                $what = ((string) ($line['q'] ?? '') === '') ? lang('Looked for ready parts') : lang(array('string' => 'Looked for ready parts: “{var:1}”', 'vars' => (string) $line['q']));
                $result = lang(array('string' => '{var:1} found', 'vars' => $n));
                break;

            case 'console':
                $what = lang('Read the Console');
                $result = ($n === 0) ? lang('No errors') : (($n === 1) ? lang('1 error') : lang(array('string' => '{var:1} errors', 'vars' => $n)));
                break;

            case 'console_run':
                $how = (string) ($line['how'] ?? '');
                $what = lang(array('string' => 'Ran a line in the Console: {var:1}', 'vars' => (string) ($line['q'] ?? '')));
                $result = ($n === 0) ? lang('No errors') : (($n === 1) ? lang('1 error') : lang(array('string' => '{var:1} errors', 'vars' => $n)));

                if ($how !== 'ran') {
                    $what = lang(array('string' => 'Asked to run a line in the Console: {var:1}', 'vars' => (string) ($line['q'] ?? '')));
                    $refused = ($how === 'no') ? lang('Not allowed') : (($how === 'timeout') ? lang('No answer') : $refused);
                }

                break;

            case 'recipe':
                $what = lang(array('string' => 'Read the recipe “{var:1}”', 'vars' => function_exists('pg_design_ai_recipe_title') ? pg_design_ai_recipe_title((string) ($line['q'] ?? '')) : (string) ($line['q'] ?? '')));
                break;

            case 'picture':
                $what = lang('Drew a picture');
                $result = (string) ($line['q'] ?? '');
                break;

            case 'proposed':
                $what = ($n === 1) ? lang('Proposed 1 change') : lang(array('string' => 'Proposed {var:1} changes', 'vars' => $n));
                break;

            default:
                $tool = (string) ($line['tool'] ?? '');
                $what = isset($tools[$tool]) ? $tools[$tool] : lang('Changed the page');
        }

        $ok = !empty($line['ok']);

        $out[] = array(
            'state'  => $ok ? (($kind === 'proposed') ? 'proposed' : 'done') : 'refused',
            'what'   => $what,
            'where'  => (string) ($line['where'] ?? ''),
            'result' => $ok ? $result : $refused,
            'at'     => (int) ($line['at'] ?? 0),
        );
    }

    return $out;
}

/**
 * What the editor's card of a request adds from its work: the list,
 * whether it can be taken up, and which request took it up or it takes up.
 *
 * @param array $row
 * @param int   $viewer_id
 * @return array work, resumable, continued_by, continues, mine (asked by
 *               the viewer: the box's Stop is theirs), context
 *               (pg_design_ai_context_view()), compressible
 */
function pg_design_ai_work_for_card($row, $viewer_id)
{
    $work = pg_design_ai_work_read((int) $row['id']);

    return array(
        'work'         => pg_design_ai_work_present($work['lines']),
        'resumable'    => pg_design_ai_work_resumable($row, $viewer_id, $work),
        'continued_by' => (int) $work['continued_by'],
        'continues'    => (int) $work['continues'],
        'mine'         => ((int) $viewer_id > 0) && ((int) $row['requested_by'] === (int) $viewer_id),
        'context'      => pg_design_ai_context_view($work['context'] ?? null),
        'attachments'  => function_exists('pg_design_ai_attach_present') ? pg_design_ai_attach_present((array) $work['attachments']) : array(),
        // Compress reaches Pinegrap AI's conversation while it runs, or the
        // transcript a stopped request keeps for "Go on".
        'compressible' => ((string) $row['agent'] === 'ai') && ((int) $row['requested_by'] === (int) $viewer_id)
            && (in_array((string) $row['status'], array('queued', 'sent', 'running'), true) || !empty($work['transcript'])),
    );
}
