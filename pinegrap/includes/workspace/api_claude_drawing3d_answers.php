<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - what Claude's 3D routes (api_claude_drawing3d.php) run and
 * answer: one of the two tools for the window its request was asked in, each
 * refusal's status and code, and the texts with the routes of that window in
 * place of Pinegrap AI's tools.
 *
 * Loaded by a call that draws or places a drawing, never with the routes.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

/**
 * One of the two tools run for a call: a design of the talk is read as the
 * canvas route reads it, through Claude's application in the talk's own
 * answer; for a page, as the Studio runs it for Pinegrap AI.
 *
 * @param array  $asked   ws_api_claude_drawing_request()
 * @param array  $state   by reference
 * @param string $name
 * @param array  $args
 * @return array|string ws_canvas_ai_drawing_answer()'s
 */
function ws_api_claude_drawing_run($asked, &$state, $name, $args)
{
    $context = array('sees' => true, 'app' => ws_claude_app());

    if ($asked['place'] === 'studio') {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/picture_drawing_3d.php');

        return pg_picture_drawing_3d_run($asked['row'], $state, $name, $args, $context);
    }

    return ws_talk_answering($asked['channel'], function () use ($asked, &$state, $name, $args, $context) {
        return ws_canvas_ai_drawing_answer($asked['row'], $state, $name, $args, $context);
    });
}

/**
 * How a refusal of ws_canvas_ai_drawing_answer() is told over the API. Pure.
 *
 * @param array $told error, code, field, wait
 * @return array status, code, field (null for none), wait
 */
function ws_api_claude_drawing_refusal($told)
{
    $codes = array(
        'not_canvas' => array(409, 'not_canvas'),
        'off'        => array(403, 'drawing_off'),
        'used'       => array(429, 'quota_exceeded'),
        'busy'       => array(429, 'rate_limited'),
        'away'       => array(503, 'service_unavailable'),
        'limit'      => array(409, 'limit'),
        'closed'     => array(409, 'closed'),
        'invalid'    => array(422, 'validation_failed'),
        'refused'    => array(422, 'validation_failed'),
        'missing'    => array(422, 'validation_failed'),
    );
    $is = $codes[$told['code'] ?? ''] ?? array(500, 'server_error');

    return array('status' => $is[0], 'code' => $is[1], 'field' => ($is[0] === 422) ? ($told['field'] ?? null) : null, 'wait' => max(0, (int) ($told['wait'] ?? 0)));
}

/**
 * Ends the call with a refusal of ws_canvas_ai_drawing_answer().
 *
 * @param array $told
 * @param array $asked ws_api_claude_drawing_request()
 * @return void never returns
 */
function ws_api_claude_drawing_fail($told, $asked)
{
    $refusal = ws_api_claude_drawing_refusal($told);

    if ($refusal['wait'] > 0) {
        api_extra_headers('Retry-After', (string) $refusal['wait']);
    }

    api_fail($refusal['status'], $refusal['code'], ws_api_claude_drawing_routed($told['error'], (int) $asked['row']['id'], $asked['place']), $refusal['field']);
}

/**
 * A text of the tools with the routes of a request. Pure.
 *
 * @param string $text
 * @param int    $request_id
 * @param string $place where it was asked: channel, studio, '' for a talk
 * @return string
 */
function ws_api_claude_drawing_routed($text, $request_id, $place = '')
{
    if ($place === 'studio') {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/picture_drawing_3d.php');

        return pg_picture_drawing_3d_routed($text, $request_id);
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/canvas_ai_drawing3d.php');
    $text = ws_canvas_ai_drawing_routed($text, $request_id);

    if ($place === 'channel') {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api_canvas_drawing3d.php');
    }

    return ($place === 'channel') ? ws_api_canvas_drawing_in_channel($text, $request_id) : $text;
}

/**
 * The guide, or a drawing's recipe, as its route answers it. Pure.
 *
 * @param array|string $told ws_canvas_ai_drawing_answer()'s
 * @param int          $request_id
 * @param string $place ws_api_claude_drawing_routed()'s
 * @return array
 */
function ws_api_claude_drawing_guide_answer($told, $request_id, $place = '')
{
    $drawing = is_array($told) ? $told : array();

    return array(
        'request_id' => (int) $request_id,
        'text'       => is_string($told) ? $told : '',
        'drawing'    => (string) ($drawing['drawing'] ?? ''),
        'scene'      => (string) ($drawing['scene'] ?? ''),
    ) + ws_api_claude_drawing_places($drawing) + array('note' => ws_api_claude_drawing_routed($drawing['note'] ?? '', $request_id, $place));
}

/**
 * The places of a drawing, each an object where there are none. Pure.
 *
 * @param array $told
 * @return array
 */
function ws_api_claude_drawing_places($told)
{
    return array(
        'items'      => (object) ($told['items'] ?? array()),
        'free'       => (object) ($told['free'] ?? array()),
        'beside'     => (object) ($told['beside'] ?? array()),
        'places_are' => (string) ($told['places_are'] ?? ''),
    );
}

/**
 * A draft as its route answers it. Pure.
 *
 * @param array $told  ws_canvas_ai_drawing_answer()'s
 * @param bool  $shown whether its look can be read
 * @param int   $request_id
 * @param string $place ws_api_claude_drawing_routed()'s
 * @return array
 */
function ws_api_claude_drawing_draft_answer($told, $shown, $request_id, $place = '')
{
    $n = (int) substr($told['drawing'], 1);
    $running = ($told['state'] ?? '') === 'running';

    return array(
        'request_id' => (int) $request_id,
        'drawing'    => $told['drawing'],
        'n'          => $n,
        'state'      => $running ? 'running' : 'done',
        'size'       => (array) ($told['size'] ?? array()),
    ) + ws_api_claude_drawing_places($told) + array(
        'room'    => is_array($told['room'] ?? null) ? $told['room'] : null,
        'board'   => (array) ($told['board'] ?? array()),
        'notes'   => array_values((array) ($told['notes'] ?? array())),
        'picture' => $shown ? '/workspace/claude/requests/' . (int) $request_id . '/3d-drafts/' . $n . '/picture' : '',
        'loop'    => ws_canvas_ai_drawing_routed($told['loop'] ?? '', $request_id),
        'note'    => $running ? ws_api_claude_drawing_routed($told['note'], $request_id, $place) : ($shown ? 'Look at its picture before you place it.' : (string) $told['look']),
    );
}

/**
 * The kept look of a request's own draft, asked for once more when it is
 * not here; '' for none.
 *
 * @param int   $request_id
 * @param int   $n
 * @param array $context pg_drawing_3d_call()'s
 * @return string
 */
function ws_api_claude_drawing_picture_path($request_id, $n, array $context = array())
{
    $draft = ws_talk_work_file((int) $request_id)['drawings3d']['d' . (int) $n] ?? null;

    return is_array($draft) ? ws_canvas_ai_drawing_look_kept($draft['id'], $context) : '';
}
