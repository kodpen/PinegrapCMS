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
    $path = ((int) $id > 0) ? pg_design_ai_work_path($id) : '';

    if (($path === '') || !is_file($path)) {
        return pg_design_ai_work_of('');
    }

    // Under the writer's lock: its file is empty for a moment.
    $handle = @fopen($path, 'r');
    $json = '';

    if ($handle) {
        flock($handle, LOCK_SH);
        $json = stream_get_contents($handle);
        flock($handle, LOCK_UN);
        fclose($handle);
    }

    return pg_design_ai_work_of($json);
}

/**
 * A work file's text read, every part there. Pure.
 *
 * @param string|false $json
 * @return array pg_design_ai_work_read()'s
 */
function pg_design_ai_work_of($json)
{
    $work = array('lines' => array(), 'transcript' => null, 'continues' => 0, 'before' => null, 'continued_by' => 0, 'attachments' => array(), 'fix' => null);
    $data = json_decode((string) $json, true);

    return is_array($data) ? array_merge($work, $data) : $work;
}

/**
 * Changes a request's work under one lock: an assistant's calls sent at
 * once, and Stop beside them, each keep what the other wrote.
 *
 * @param int      $id
 * @param callable $change gets the work, returns it changed
 * @return array the work as changed, kept where its file can be written
 */
function pg_design_ai_work_change($id, $change)
{
    $dir = pg_design_ai_work_dir();
    $handle = (((int) $id > 0) && (is_dir($dir) || @mkdir($dir, 0755, true) || is_dir($dir))) ? @fopen(pg_design_ai_work_path($id), 'c+') : false;

    if (!$handle) {
        return $change(pg_design_ai_work_read($id));
    }

    flock($handle, LOCK_EX);

    try {
        $work = $change(pg_design_ai_work_of(stream_get_contents($handle)));
        $flags = JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | (defined('JSON_INVALID_UTF8_SUBSTITUTE') ? JSON_INVALID_UTF8_SUBSTITUTE : 0); // phpcs:ignore PHPCompatibility.Constants.NewConstants.json_invalid_utf8_substituteFound -- guarded by defined()
        $json = (string) json_encode($work, $flags);
        ftruncate($handle, 0);
        rewind($handle);
        fwrite($handle, $json);
        fflush($handle);
    } finally {
        flock($handle, LOCK_UN);
        fclose($handle);
    }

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
    require_once(PG_FUNCTIONS_DIR . '/includes/designer_ai.php');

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

        case 'find_collections':
            $line['kind'] = 'collections';
            $line['where'] = '';
            $line['q'] = mb_substr(trim(preg_replace('/\s+/u', ' ', (string) ($args['words'] ?? ''))), 0, 60);
            $line['n'] = (isset($result['collections']) && is_array($result['collections'])) ? count($result['collections']) : 0;
            break;

        case 'find_photos':
            $line['kind'] = 'photos';
            $line['where'] = '';
            $line['q'] = mb_substr(trim(preg_replace('/\s+/u', ' ', is_scalar($args['q'] ?? null) ? (string) $args['q'] : '')), 0, 60);
            $line['n'] = (isset($result['photos']) && is_array($result['photos'])) ? count($result['photos']) : 0;
            break;

        // Its lines are the look's own (ai_look_rounds.php); only a call that
        // could check nothing leaves none.
        case 'check_design':
            return null;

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

        // Its answer names what was loaded; the calls that follow are listed.
        case 'load_tools':
            return null;

        default:
            // A tool of the talk (assistant_studio_records.php).
            if (!in_array($name, pg_design_ai_tool_names(), true)) {
                $line['kind'] = 'talk';
                $line['where'] = '';

                // One line, once the side read has ended.
                if ($name === 'read_aside') {
                    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_side_read.php');
                    $aside = ws_side_read_line($result);

                    return $aside ? $aside + $line : null;
                }

                if (($name === 'read_page_as_visitor') && $ok) {
                    $line['of'] = mb_substr((string) ($result['page'] ?? ''), 0, 100);
                }

                if (in_array($name, array('search_web', 'read_web_page'), true)) {
                    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_web_search.php');
                    $line['of'] = ws_ai_web_work_of($name, (array) $args, $result);
                }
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
    require_once(PG_FUNCTIONS_DIR . '/includes/designer_ai.php');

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
    require_once(PG_FUNCTIONS_DIR . '/includes/designer_ai.php');

    if (!pg_design_ai_is_design_request($row)) {
        return;
    }

    $args = is_array($args) ? $args : array();
    $where = in_array($name, pg_design_ai_site_tool_names(), true) ? '' : pg_design_ai_work_where($row, $args);
    $line = pg_design_ai_work_line_of($name, $args, $result, $where);

    $lines = $line ? array($line) : array();

    // The look the call took at what it made (ai_look_rounds.php).
    if (is_array($result) && isset($result['looked'])) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_look_rounds.php');

        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
        foreach (ws_look_lines_after((int) $row['id'], $result, time()) as $look) {
            $lines[] = array('kind' => 'talk', 'where' => '') + $look;
        }
    }

    if ($lines) {
        pg_design_ai_work_change((int) $row['id'], function ($work) use ($lines) {
            foreach ($lines as $line) {
                $work['lines'] = pg_design_ai_work_append($work['lines'], $line);
            }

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
 * is in its own cloud and leaves the list alone. The Console rows it was
 * asked with are dropped: console_read reads them only while it runs.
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
        unset($work['console']);

        return $work;
    });
}

/**
 * Drops what an answered request no longer needs: the transcripts and the
 * Console rows it was asked with.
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
        unset($work['console']);

        if (is_array($work['before'])) {
            $work['before']['transcript'] = null;
        }

        return $work;
    });
}

/**
 * Drops the Console rows a request was asked with, for a request that ends
 * without pg_design_ai_work_halted() or pg_design_ai_work_answered().
 *
 * @param int $id
 */
function pg_design_ai_work_console_drop($id)
{
    if (!is_file(pg_design_ai_work_path($id)) || !array_key_exists('console', pg_design_ai_work_read($id))) {
        return;
    }

    pg_design_ai_work_change($id, function ($work) {
        unset($work['console']);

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
 * request's transcript and Console rows are dropped (the new request is
 * asked with the Console as it is now) and it cannot be taken up twice.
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
        unset($work['console']);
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

    if ((int) $row['message_id'] > 0) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
    }

    // One of a conversation put away since: its transcript is not told in
    // the new one.
    if (((int) $row['message_id'] > 0) && ws_message_kept((int) $row['message_id'])) {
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

    // One that was still at work when its request ended.
    return '- ' . $text . (!empty($line['run']) ? ' (not finished)' : (empty($line['ok']) ? ' (refused)' : ''));
}

/**
 * What a new request is told beside its own brief: the asker's talk with
 * the assistant since its last "New conversation" (pg_design_ai_tab_told()),
 * and for "Go on" the stopped request's list and transcript. Each inside a
 * data block: a page's names and a person's words are data.
 *
 * @param array $row the new request
 * @return string[] lines, none when there is nothing to tell
 */
function pg_design_ai_work_brief($row)
{
    if (!is_array($row) || !pg_design_ai_is_design_request($row) || !function_exists('pg_ai_data_block')) {
        return array();
    }

    $work = pg_design_ai_work_read((int) $row['id']);
    $parts = pg_design_ai_tab_told($row);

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
 * A list as the editor shows it: icon state (done, left, refused, stopped,
 * proposed), what, where and the result in the person's language. A line
 * still at work (run) is the list's turning last line while the request
 * runs; once Stop ended the request it is stopped, after any other end not
 * done.
 *
 * @param array  $lines
 * @param string $status the request's
 * @return array[]
 */
function pg_design_ai_work_present($lines, $status = '')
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
        'bind_list'         => lang('Bound a list to a collection'),
        'move_to_variables' => lang('Moved values to variables'),
        'add_site_part'     => lang('Added the pages the site needs'),
        'add_folder'        => lang('Added a folder'),
        'add_form'          => lang('Added a form'),
        'add_page'          => lang('Added a page'),
        'add_capability'    => lang('Added a feature of the site'),
        'place_photo'       => lang('Placed a free photo'),
        'draw_illustration' => lang('Drew a picture'),
    );
    $out = array();

    foreach ((array) $lines as $line) {
        if (!empty($line['run']) && in_array((string) $status, array('queued', 'sent', 'running'), true)) {
            continue;
        }

        $kind = (string) ($line['kind'] ?? '');
        $n = (int) ($line['n'] ?? 0);
        $result = '';
        $stopped = !empty($line['run']) && ((string) $status === 'cancelled');
        $refused = $stopped ? lang('Stopped') : lang('Not done');
        $left = false;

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

            case 'collections':
                $what = ((string) ($line['q'] ?? '') === '') ? lang('Looked for collections') : lang(array('string' => 'Looked for collections: “{var:1}”', 'vars' => (string) $line['q']));
                $result = lang(array('string' => '{var:1} found', 'vars' => $n));
                break;

            case 'photos':
                $what = lang(array('string' => 'Looked for free photos: “{var:1}”', 'vars' => (string) ($line['q'] ?? '')));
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

            case 'talk':
                require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
                $row = ws_talk_work_rows(array($line))[0];
                $what = $row['text'];
                $result = (string) ($row['note'] ?? '');
                $left = !empty($row['warn']);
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
            'state'  => $ok ? (($kind === 'proposed') ? 'proposed' : ($left ? 'left' : 'done')) : ($stopped ? 'stopped' : 'refused'),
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
        // A model assistant's own name, kept once it is offered no more.
        'agent_label'  => ((string) $row['agent'] !== 'ai') && pg_design_ai_in_steps($row['agent']) && pg_design_ai_workspace()
            ? ws_talk_assistant_name($row['agent']) : '',
        'work'         => pg_design_ai_work_present($work['lines'], (string) $row['status']),
        'resumable'    => pg_design_ai_work_resumable($row, $viewer_id, $work),
        'continued_by' => (int) $work['continued_by'],
        'continues'    => (int) $work['continues'],
        'mine'         => ((int) $viewer_id > 0) && ((int) $row['requested_by'] === (int) $viewer_id),
        // A permission its application lacked, asked for under the answer
        // (assistant_permission_card.php).
        'permission'   => (function_exists('ws_ai_permission_card_seen') && ($viewer_id > 0) && !in_array((string) $row['status'], array('queued', 'sent', 'running'), true))
            ? ws_ai_permission_card_seen($row, ws_ai_viewer($viewer_id)) : null,
        'context'      => pg_design_ai_context_view($work['context'] ?? null),
        'attachments'  => function_exists('pg_design_ai_attach_present') ? pg_design_ai_attach_present((array) $work['attachments']) : array(),
        // Compress reaches Pinegrap AI's conversation while it runs, or the
        // transcript a stopped request keeps for "Go on".
        'compressible' => pg_design_ai_in_steps($row['agent']) && ((int) $row['requested_by'] === (int) $viewer_id)
            && (in_array((string) $row['status'], array('queued', 'sent', 'running'), true) || !empty($work['transcript'])),
    );
}
