<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace: Claude reads and fills the open form of the person's screen
 * from the talk of the panel's Assistant column, as Pinegrap AI does with
 * look_at_screen and fill_screen:
 *
 * - GET /workspace/claude/requests/{id}/screen carries, beside the text, the
 *   fields of the look that may be filled (`fields`);
 * - POST /workspace/claude/requests/{id}/answer takes `fill`, a list of
 *   {key, value}.
 *
 * Which fields and values pass is ws_ai_fill_check()'s to say and
 * ws_ai_fill_run() keeps them (ai_screen_fill.php); here stands only what a
 * call over the API adds: whose request it is (ws_claude_fill_refused()),
 * the body's shape, and what the caller is told. Refused as a whole, nothing
 * is posted. The card, "Undo" and the browser's own checks are those of any
 * fill.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_screen.php');

/**
 * Why a request may not read or fill the fields of a screen, '' when it
 * may: only an open request that was claimed, asked by its own person from
 * the panel's Assistant column (never the Workspace's talk, the Studio, the
 * canvas or a note, task or flow job), while that person's screen can be
 * reached. Pure.
 *
 * @param array      $row     ws_ai_requests
 * @param array|null $channel the request's channel
 * @param string     $place   ws_messages.asked_place of the asking line
 * @param string     $reach   ws_ai_screen_reach() of the person who asked
 * @return string not_talk | closed | not_claimed | not_panel | off | shut | ''
 */
function ws_claude_fill_refused($row, $channel, $place, $reach)
{
    $refused = ws_talk_read_refused($row, $channel);

    if ($refused !== '') {
        return ($refused === 'closed') ? 'closed' : 'not_talk';
    }

    foreach (array('note_id', 'task_id', 'assist_job_id', 'mcp_server_id') as $other) {
        if ((int) ($row[$other] ?? 0) > 0) {
            return 'not_talk';
        }
    }

    if ((string) $row['status'] !== 'running') {
        return 'not_claimed';
    }

    if (((int) ($row['page_id'] ?? 0) > 0) || ((ws_talk_place_parse($place)['origin'] ?? '') !== 'panel')) {
        return 'not_panel';
    }

    return (string) $reach;
}

/**
 * ws_claude_fill_refused() for a request as it stands now.
 *
 * @param array $row ws_ai_requests
 * @return string
 */
function ws_claude_fill_refused_now($row)
{
    $message = ws_message((int) ($row['message_id'] ?? 0));

    return ws_claude_fill_refused($row, ws_channel((int) ($row['channel_id'] ?? 0)), is_array($message) ? (string) ($message['asked_place'] ?? '') : '', ws_ai_screen_reach((int) ($row['requested_by'] ?? 0)));
}

/**
 * What the caller is told of a refused fill. Pure but for lang().
 *
 * @param string $why ws_claude_fill_refused()
 * @return string
 */
function ws_claude_fill_refusal($why)
{
    switch ($why) {
        case 'closed':
            return lang('This request is already closed.');

        case 'not_claimed':
            return lang('Claim the request first: the screen is open only to the run that claimed it.');

        case 'off':
            return lang('The screen cannot be filled: the person has not turned on "Watch my screen". Answer without fill.');

        case 'shut':
            return lang('The screen cannot be filled: the person\'s Assistant column is shut. Answer without fill.');
    }

    return lang('A screen is filled only for a request asked in the Assistant column of the panel. Answer without fill.');
}

/**
 * Why a `fill` is wrong in shape, '' when it is a list of {key, value}. An
 * item that says anything else (a screen, a person) or leaves its value out
 * is refused, never read as an empty value. Pure.
 *
 * @param mixed  $fill
 * @param string $name    the field's name in the call
 * @param string $nothing what did not happen
 * @return string
 */
function ws_claude_fill_shape($fill, $name = 'fill', $nothing = 'Nothing was posted.')
{
    $wrong = $name . ' is a list of objects with key and value and nothing else';

    if (!is_array($fill) || !$fill || (array_values($fill) !== $fill)) {
        return $wrong . '. ' . $nothing;
    }

    foreach ($fill as $index => $one) {
        if (!is_array($one) || (count($one) !== 2) || !is_string($one['key'] ?? null) || !array_key_exists('value', $one) || ($one['value'] === null)) {
            return $wrong . ': item ' . ($index + 1) . ' is not. ' . $nothing;
        }
    }

    return '';
}

/**
 * A fill checked before the answer is posted, nothing written: the shape,
 * then ws_ai_fill_check() on the request's last look and the size of the
 * whole.
 *
 * @param array $row  ws_ai_requests
 * @param mixed $fill the body's fill
 * @return array error ('' when it may be kept), told
 *               (ws_claude_fill_present())
 */
function ws_claude_fill_check($row, $fill)
{
    $error = ws_claude_fill_shape($fill);

    if ($error !== '') {
        return array('error' => $error, 'told' => ws_claude_fill_present(null));
    }

    $look = ws_ai_fill_look_of((int) ($row['id'] ?? 0));
    $checked = ws_ai_fill_check($look, $fill);

    if (($checked['error'] === '') && !ws_ai_fill_merge(null, $look, $checked['fields'])) {
        $checked['error'] = 'One answer fills at most ' . WS_AI_FILL_MOST . ' fields and ' . WS_AI_FILL_TOTAL . ' characters. Nothing was written.';
    }

    return array(
        'error' => $checked['error'],
        'told'  => ws_claude_fill_present(array('fields' => count($checked['fields']), 'not_written' => $checked['refused'], 'unsure' => $checked['unsure'])),
    );
}

/**
 * What an answer says of its fill: how many fields were taken, which were
 * not and why, and which hang on another field. Pure.
 *
 * @param array|null $told ws_ai_fill_run()'s, null for an answer without one
 * @return array
 */
function ws_claude_fill_present($told)
{
    $list = function ($reasons) {
        $out = array();

        foreach ((array) $reasons as $key => $why) {
            $out[] = array('key' => (string) $key, 'why' => (string) $why);
        }

        return $out;
    };

    return array(
        'fields'      => (int) ($told['fields'] ?? 0),
        'not_written' => $list($told['not_written'] ?? array()),
        'unsure'      => $list($told['unsure'] ?? array()),
    );
}

// What ws_claude_fill_present() returns.
function ws_claude_fill_schema()
{
    return array(
        'fields'      => 'integer',
        'not_written' => array(array('key' => 'string', 'why' => 'string')),
        'unsure'      => array(array('key' => 'string', 'why' => 'string')),
    );
}

/**
 * The `fill` of POST /workspace/claude/requests/{id}/answer, refused before
 * anything of the answer is written: 409 when the screen is not this
 * request's to fill, 422 when no field of it may be written.
 *
 * @param array $row    ws_ai_requests
 * @param array $params the route's body
 * @return array|null ws_claude_fill_present(), null for an answer without fill
 */
function ws_api_claude_fill_input($row, $params)
{
    if (!isset($params['fill']) || ($params['fill'] === array())) {
        return null;
    }

    if (!empty($params['no_answer'])) {
        api_fail_validation(lang('A request closed without an answer fills no screen.'), 'fill');
    }

    $refused = ws_claude_fill_refused_now($row);

    if ($refused !== '') {
        api_fail(409, 'screen_' . $refused, ws_claude_fill_refusal($refused), 'fill');
    }

    $checked = ws_claude_fill_check($row, $params['fill']);

    if ($checked['error'] !== '') {
        api_fail_validation($checked['error'], 'fill');
    }

    return $checked['told'];
}

/**
 * Keeps an answer's fill for its line, after the request was closed and
 * before the line is written, so the column that draws the line has the
 * values; the work list says it as it does for Pinegrap AI.
 *
 * @param array $row
 * @param mixed $fill
 * @return array ws_ai_fill_run()
 */
function ws_claude_fill_keep($row, $fill)
{
    $told = ws_ai_fill_run($row, $fill);

    if (!isset($told['error'])) {
        ws_talk_work_tool($row, 'fill_screen', array(), $told);
    }

    return $told;
}

/**
 * Takes a kept fill back when the answer it belonged to could not be
 * written: the next answer starts without it.
 *
 * @param int $request_id
 * @return void
 */
function ws_claude_fill_take_back($request_id)
{
    ws_talk_work_file_change((int) $request_id, function ($file) {
        $lines = (array) ($file['lines'] ?? array());
        $last = end($lines);

        if (is_array($last) && (($last['tool'] ?? '') === 'fill_screen')) {
            array_pop($lines);
            $file['lines'] = $lines;
        }

        unset($file['screen_fill']);

        return $file;
    });
}

/**
 * The fields a look brought, as the lines look_at_screen tells Pinegrap AI;
 * '' when none may be filled for this request.
 *
 * @param array $row ws_ai_requests
 * @return string
 */
function ws_claude_fill_fields($row)
{
    $look = (ws_claude_fill_refused_now($row) === '') ? ws_ai_fill_look_of((int) ($row['id'] ?? 0)) : null;

    return $look ? ws_ai_fill_look_text($look) : '';
}

/**
 * How a value is written, by its field's type. Pure.
 *
 * @param string[] $but types left out
 * @return string
 */
function ws_claude_fill_types_text($but = array())
{
    $kinds = array();

    foreach (array_diff_key(ws_ai_fill_types(), array_flip($but)) as $type => $words) {
        $kinds[] = $type . ': ' . $words;
    }

    return implode('; ', $kinds);
}

/**
 * The brief's parts on filling the open screen, for a request asked in the
 * panel's column: the answer's `fill`, then the fields of the last look as
 * Pinegrap AI is told them, with this road's name in place of the tool's.
 * Called only while the person's switch is on (ws_ai_screen_told()).
 *
 * @param array $row the request
 * @return string[]
 */
function ws_claude_fill_told($row)
{
    $message = ws_message((int) ($row['message_id'] ?? 0));

    if (((int) ($row['page_id'] ?? 0) > 0) || ((ws_talk_place_parse(is_array($message) ? (string) ($message['asked_place'] ?? '') : '')['origin'] ?? '') !== 'panel')) {
        return array();
    }

    $base = '/workspace/claude/requests/' . (int) ($row['id'] ?? 0);
    $parts = array('When the person asks for this screen\'s fields to be filled or changed, send fill with POST ' . $base . '/answer: a list of {key, value}, at most ' . WS_AI_FILL_MOST . ', with the keys of the fields listed here or, after a new look, of fields in the answer of GET ' . $base . '/screen. The values are written into the open form when your answer arrives; it never saves, presses a button or opens anything: say that the person checks and saves them. Fill no field they did not ask about without saying so. Send the same body to that address with ?dry_run=true first: it names the fields that would not be written and why, so your words do not claim them. A value a field refuses on the screen is told to the person on the card under your answer. Values by type: ' . ws_claude_fill_types_text() . '. A list is a JSON list; an empty value clears a field.');

    foreach (ws_ai_fill_told($row) as $index => $part) {
        $parts[] = ($index === 0) ? strtr($part, array('call fill_screen' => 'send your answer\'s fill', 'fill_screen' => 'your answer\'s fill')) : $part;
    }

    return $parts;
}
