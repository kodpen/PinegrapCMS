<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - 3D drawings on a channel's canvas over the API: drawing and
 * operations of POST /workspace/channels/{id}/canvases, and the add of type
 * drawing3d, on and redraw of POST /workspace/messages/{id}/canvas. What they
 * mean and what is checked are the assistants' own (canvas_ai_design3d.php).
 *
 * A draft is named as the caller was given it: an application by the id of
 * POST /files/drawings/3d-drafts, Claude at work on a request of the channel
 * by the name its request's 3d-drafts route gave (d1).
 *
 * Loaded by a call that names a drawing, never by bootstrap.php.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/canvas_ai_design3d.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api_claude_drawing3d_answers.php');

/**
 * The drafts a call names. Pure.
 *
 * @param string $drawing    the new canvas's
 * @param array  $operations
 * @return string[]
 */
function ws_api_canvas_drawing_names($drawing, $operations)
{
    $names = array($drawing);

    foreach ((array) $operations as $op) {
        $names[] = is_array($op) ? ($op['drawing'] ?? null) : null;
        $names[] = (is_array($op) && is_array($op['on'] ?? null)) ? ($op['on']['drawing'] ?? null) : null;
    }

    return array_values(array_unique(array_filter($names, function ($name) {
        return is_string($name) && ($name !== '');
    })));
}

/**
 * Whose request's drafts names such as d1 are: the one a new canvas answers,
 * else the one open request whose answer has them all. Pure.
 *
 * @param array[]  $requests  id, message_id, drafts (string[])
 * @param string[] $names
 * @param int      $parent_id 0 for an edit
 * @return int|string its id; none or several. Without a name any of them
 *                    will do
 */
function ws_api_canvas_drawing_request(array $requests, array $names, $parent_id)
{
    $fit = array_values(array_filter($requests, function ($request) use ($names, $parent_id) {
        return (($parent_id <= 0) || ((int) $request['message_id'] === (int) $parent_id)) && !array_diff($names, $request['drafts']);
    }));

    return ($fit && (!$names || (count($fit) === 1))) ? (int) $fit[0]['id'] : ($fit ? 'several' : 'none');
}

/**
 * The requests of a channel Claude works on with its own key, with the
 * drafts of their answers.
 *
 * @param int $channel_id
 * @return array[] ws_api_canvas_drawing_request()'s
 */
function ws_api_canvas_drawing_requests($channel_id)
{
    $rows = array();

    foreach (ws_claude_running_message_ids($channel_id) as $message_id) {
        $id = (int) db_value("SELECT id FROM ws_ai_requests WHERE channel_id = '" . (int) $channel_id . "' AND message_id = '" . (int) $message_id . "' AND status = 'running' ORDER BY id DESC LIMIT 1");
        $rows[] = array('id' => $id, 'message_id' => $message_id, 'drafts' => array_map('strval', array_keys((array) (ws_talk_work_file($id)['drawings3d'] ?? array()))));
    }

    return $rows;
}

/**
 * What a call's operations know of 3D (ws_canvas_design3d_known()), or null
 * for a call that has to do with none. Ends the call with a refusal: 403
 * drawing_off, or 422 for a draft that is not the caller's.
 *
 * @param array  $channel
 * @param string $drawing    the new canvas's, '' for none
 * @param array  $operations
 * @param int    $parent_id  the message a new canvas answers
 * @return array|null drawn, placed, layout, request (Claude's, 0 for an
 *                    application)
 */
function ws_api_canvas_drawings($channel, $drawing, $operations, $parent_id = 0)
{
    if (($drawing === '') && !ws_api_canvas_edit_three_d($operations)) {
        return null;
    }

    if (!pg_drawing_3d_offered()) {
        ws_api_canvas_drawing_fail(ws_canvas_ai_drawing_shut(), 0);
    }

    $names = ws_api_canvas_drawing_names($drawing, $operations);
    $short = array_values(preg_grep('/\Ad\d{1,2}\z/', $names));
    $drawn = array();
    $request = 0;
    $placed = 0;

    if (ws_api_is_claude()) {
        $request = ws_api_canvas_drawing_request(ws_api_canvas_drawing_requests((int) $channel['id']), $short, $parent_id);

        if (!is_int($request)) {
            api_fail_validation(($request === 'several')
                ? lang('Several requests of this channel that Claude works on have a 3D draft of this name: answer one of them first.')
                : lang('No request of this channel that Claude works on has a 3D draft of this name.'), ($drawing !== '') ? 'drawing' : 'operations');
        }

        $known = ws_canvas_design3d_known($request, array(array('op' => 'redraw')));
        $drawn = $known['drawn'];
        $placed = $known['placed'];
    }

    $drafts = ws_api_canvas_drawing_drafts(array_diff($names, array_keys($drawn)), $drawing, api_current_app());

    if (isset($drafts['error'])) {
        api_fail_validation($drafts['error'], $drafts['field']);
    }

    $drawn += $drafts['drawn'];

    return array('drawn' => $drawn, 'placed' => $placed, 'layout' => ws_canvas_drawing_layout(), 'request' => $request);
}

/**
 * The drafts an application names by their ids, for the operations of a
 * canvas or of a picture made for Files.
 *
 * @param string[] $names
 * @param string   $drawing the one that is the ground
 * @param array    $app
 * @param array    $context pg_drawing_3d_call()'s
 * @return array drawn (id => ws_canvas_ai_drawings_drawn()'s); or error,
 *               field
 */
function ws_api_canvas_drawing_drafts($names, $drawing, $app, array $context = array())
{
    require_once(PG_FUNCTIONS_DIR . '/includes/api/resources/file_drawings_3d.php');

    $drawn = array();

    foreach ($names as $id) {
        $one = api_file_drawing_3d_drawn($id, $app, $context);

        if (is_string($one)) {
            return array('error' => $one, 'field' => ($id === $drawing) ? 'drawing' : 'operations');
        }

        $drawn[$id] = $one + array('as' => '');
    }

    return array('drawn' => $drawn);
}

/**
 * A text told to Claude with its request's routes, for a request of a
 * channel: a canvas there is drawn, read and changed with the channel's own.
 * Pure.
 *
 * @param string $text    ws_canvas_ai_drawing_routed()'s
 * @param int    $request
 * @return string
 */
function ws_api_canvas_drawing_in_channel($text, $request)
{
    $base = 'POST /workspace/claude/requests/' . (int) $request;

    return strtr((string) $text, array(
        $base . '/canvas (action draw)' => 'POST /workspace/channels/{id}/canvases',
        $base . '/canvas (action read)' => 'GET /workspace/messages/{id}/canvas',
        $base . '/canvas (action edit)' => 'POST /workspace/messages/{id}/canvas',
        $base . '/canvas-steps'         => 'POST /workspace/messages/{id}/canvas',
    ));
}

/**
 * A text of the assistants' tools said with the routes of a channel. Pure.
 *
 * @param string $text
 * @param int    $request Claude's request, 0 for an application
 * @return string
 */
function ws_api_canvas_drawing_said($text, $request)
{
    $text = str_replace(' Tell the person so in a plain sentence; it can be asked for again later.', ' Try again later.', (string) $text);

    if ($request > 0) {
        return ws_api_canvas_drawing_in_channel(ws_canvas_ai_drawing_routed($text, $request), $request);
    }

    // An application has no request: its own routes stand in the place of
    // Claude's.
    return strtr(ws_api_canvas_drawing_in_channel(ws_canvas_ai_drawing_routed(str_replace('the name draw_3d gave', 'the id draw_3d gave', $text), 0), 0), array(
        '/workspace/claude/requests/0/3d-guide'  => '/files/drawings/3d-guide',
        '/workspace/claude/requests/0/3d-drafts' => '/files/drawings/3d-drafts',
    ));
}

/**
 * Ends the call with a refusal of the assistants' functions.
 *
 * @param array $told error, code, field, wait
 * @param int   $request
 * @return void never returns
 */
function ws_api_canvas_drawing_fail($told, $request)
{
    $refusal = ws_api_claude_drawing_refusal($told);

    if ($refusal['wait'] > 0) {
        api_extra_headers('Retry-After', (string) $refusal['wait']);
    }

    api_fail($refusal['status'], $refusal['code'], ws_api_canvas_drawing_said($told['error'], $request), $refusal['field']);
}

/**
 * A new canvas with a drawing under its svg (ws_canvas_design3d_made()), or
 * the 422 that says what does not fit.
 *
 * @param array         $params    svg, background, layers, drawing, operations
 * @param array         $drawings  ws_api_canvas_drawings()
 * @param callable      $resolve   ws_canvas_split_resolver()'s
 * @param callable      $file      ws_canvas_write_file_resolver()'s
 * @return array doc, words
 */
function ws_api_canvas_drawing_made($params, $drawings, $resolve, $file)
{
    $made = ws_canvas_design3d_made(array_intersect_key($params, array_flip(array('svg', 'background', 'layers', 'drawing', 'operations'))), $drawings, $resolve, $file);

    if ($made['error'] !== '') {
        $at = (strncmp($made['error'], 'Operation ', 10) === 0) ? 'operations' : (((string) ($params['svg'] ?? '') !== '') ? 'svg' : 'drawing');
        api_fail_validation(ws_api_canvas_drawing_said($made['error'], $drawings['request']), $at);
    }

    return $made;
}

/**
 * The pixels of the drawings a call puts on a canvas; the call ends where
 * they cannot be had. The full size an application asks for counts in the
 * applications' share of the day.
 *
 * @param object $doc      decoded as objects; its layers are changed
 * @param array  $drawings ws_api_canvas_drawings()
 * @return array ws_canvas_design3d_pixels()'s
 */
function ws_api_canvas_drawing_pixels($doc, $drawings)
{
    $pixels = ws_canvas_design3d_pixels($doc, ($drawings['request'] > 0) ? array() : array('applications' => true));

    if ($pixels === null) {
        ws_api_canvas_drawing_fail(array('error' => ws_canvas_design3d_lost(), 'code' => 'away'), $drawings['request']);
    }

    return $pixels;
}

/**
 * Counts them among those Claude's answer places; past the last the call
 * ends.
 *
 * @param array $drawings ws_api_canvas_drawings()
 * @param int   $n        how many are placed; negative gives them back
 * @return void
 */
function ws_api_canvas_drawing_count($drawings, $n)
{
    $refused = ($drawings['request'] > 0) ? ws_canvas_design3d_placed($drawings['request'], $n) : '';

    if ($refused !== '') {
        ws_api_canvas_drawing_fail(array('error' => $refused, 'code' => 'limit'), $drawings['request']);
    }
}

/**
 * Keeps those pixels as files beside the canvas.
 *
 * @param object $doc
 * @param array  $pixels
 * @param array  $message  ws_messages row of the canvas
 * @param array  $viewer
 * @return bool
 */
function ws_api_canvas_drawing_files($doc, $pixels, $message, $viewer)
{
    return !$pixels || ws_canvas_design3d_files($doc, $pixels, (int) db_value("SELECT folder FROM files WHERE id = '" . (int) $message['file_id'] . "'"), $viewer);
}

// ── What Claude is told in a channel ─────────────────────────────────────────

/**
 * The line of a channel request's brief for Claude: that it can draw in 3D
 * and where its guide is, whose note tells the rest.
 *
 * @param array $row     the request
 * @param array $context pg_drawing_3d_call()'s
 * @return string[] none while no drawing can be made
 */
function ws_api_canvas_drawing_brief($row, array $context = array())
{
    if ((ws_assistant_window_of($row) !== 'channel') || (ws_canvas_ai_drawing_closed($context) !== '')) {
        return array();
    }

    return array(ws_canvas_ai_drawing_routed('A cover, a scene or a thing with the look of a 3D render can be drawn for a canvas of this channel: read_3d_guide first, its note tells how it is drawn and laid on the canvas.', (int) $row['id']));
}
