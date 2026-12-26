<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - Claude's 3D drawings for the open Artifact Canvas its request
 * was asked from:
 *
 * - GET /workspace/claude/requests/{id}/3d-guide: read_3d_guide;
 * - POST /workspace/claude/requests/{id}/3d-drafts: draw_3d;
 * - GET /workspace/claude/requests/{id}/3d-drafts/{n}/picture: a draft's
 *   look, which Pinegrap AI is shown with its next turn.
 *
 * What is drawn, checked and counted is canvas_ai_drawing3d.php's, the same
 * for both assistants, loaded by the call that needs it; a draft is placed
 * with the canvas-steps route.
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
 * The three routes, gated as the canvas-photos route is
 * (ws_claude_api_routes()).
 *
 * @return array
 */
function ws_claude_drawing_api_routes()
{
    $id = array('name' => 'id', 'in' => 'path', 'type' => 'int', 'min' => 1, 'required' => true);
    $closed = ' 409 when the request is closed or not of a talk or a channel; 403 drawing_off while the site makes no 3D drawings; 429 quota_exceeded when the day\'s drafts are used up (Retry-After says when they start again); 503 when the drawing service is away.';

    return array(
        array(
            'id'          => 'workspace.claude.requests.drawing_guide',
            'method'      => 'GET',
            'path'        => '/workspace/claude/requests/{id}/3d-guide',
            'scope'       => 'workspace:read',
            'handler'     => 'ws_api_claude_drawing_guide',
            'mcp'         => false,
            'returns'     => array('request_id' => 'integer', 'text' => 'string', 'drawing' => 'string', 'scene' => 'string', 'items' => 'object', 'free' => 'object', 'beside' => 'object', 'places_are' => 'string', 'note' => 'string'),
            'summary'     => 'Read how a 3D drawing is described',
            'description' => 'For a request asked in the person\'s talk with Claude, from an open Artifact Canvas or not, or in a channel: in text the guide to 3D drawings, the list of ready things and the recipes of the two finished examples nearest to the request; in note how a drawing is made and laid on a canvas. Read it once, before the first POST /workspace/claude/requests/{id}/3d-drafts. With layer, the recipe of a drawing instead, in scene, with the places of its things (items, free, beside); text is then empty.' . $closed,
            'params'      => array(
                $id,
                array('name' => 'part', 'in' => 'query', 'type' => 'enum', 'values' => array('movement'), 'description' => 'Only the guide\'s part on movement.'),
                array('name' => 'layer', 'in' => 'query', 'type' => 'string', 'max_length' => 80, 'description' => 'A 3D drawing of the canvas by its layer\'s id or name, or a draft of this answer (d1).'),
                array('name' => 'message_id', 'in' => 'query', 'type' => 'int', 'min' => 1, 'description' => 'With layer: the message of the design of this talk, or of the canvas of this channel, the layer is in; without it the open canvas.'),
            ),
        ),

        array(
            'id'          => 'workspace.claude.requests.drawing_draft',
            'method'      => 'POST',
            'path'        => '/workspace/claude/requests/{id}/3d-drafts',
            'scope'       => 'workspace:write',
            'handler'     => 'ws_api_claude_drawing_draft',
            'mcp'         => false,
            'dry_run'     => true,
            'returns'     => array('request_id' => 'integer', 'drawing' => 'string', 'n' => 'integer', 'state' => 'string', 'size' => 'integer[]', 'items' => 'object', 'free' => 'object', 'beside' => 'object', 'places_are' => 'string', 'room' => 'object', 'board' => 'integer[]', 'notes' => 'string[]', 'picture' => 'string', 'loop' => 'string', 'note' => 'string'),
            'summary'     => 'Draw a 3D draft for a canvas of a talk or a channel',
            'description' => 'For a request asked in the person\'s talk with Claude or in a channel: draws a picture with the look of a 3D render from a recipe, as a draft, and waits up to 20 seconds for it. Send scene with as, or from with change. The answer names the draft (d1, d2 and so on), its things with their boxes and the places words fit on (items), the free share of each side (free, beside), room, the empty space beside the things in the board\'s pixels (null when no side is free enough), board, the size of a new canvas under it (empty when the canvas is there), notes on what to look at, and picture, the address of its look. state running: it is still being drawn, send from alone to ask for it again. A draft is not on the canvas until it is placed with POST /workspace/claude/requests/{id}/canvas-steps (an add of type drawing3d) on the open canvas, or with POST /workspace/claude/requests/{id}/canvas on a design of the talk, or in a channel with POST /workspace/channels/{id}/canvases (drawing) or POST /workspace/messages/{id}/canvas; the full size is drawn by itself after that. At most 6 drafts and 3 placed drawings an answer (409 limit). A recipe the drawing service refuses is 422 with its reason, to mend that place alone, and counts as no draft. 429 rate_limited past 30 orders a minute.' . $closed,
            'params'      => array(
                $id,
                array('name' => 'as', 'in' => 'body', 'type' => 'enum', 'values' => array('ground', 'thing'), 'description' => 'With scene: ground for a picture that fills the whole board (its size is the board\'s), thing for a cut-out with a see-through ground.'),
                array('name' => 'scene', 'in' => 'body', 'type' => 'string', 'max_length' => 60000, 'description' => 'The whole recipe: a JSON object written as a text, as the guide describes it.'),
                array('name' => 'from', 'in' => 'body', 'type' => 'string', 'max_length' => 80, 'description' => 'Instead of scene: the drawing to change, a draft of this answer (d1) or a 3D drawing of the canvas by its layer\'s id or name.'),
                array('name' => 'change', 'in' => 'body', 'type' => 'string', 'max_length' => 60000, 'description' => 'With from: only what changes, a JSON object written as a text. Left out, a draft that was still being drawn is asked for again.'),
                array('name' => 'message_id', 'in' => 'body', 'type' => 'int', 'min' => 1, 'description' => 'The message of the design of this talk, or of the canvas of this channel, the drawing goes on or is changed in: ground then takes the shape of its board, and from may name its layer. Left out for the open canvas and for a new design.'),
                array('name' => 'turning', 'in' => 'body', 'type' => 'bool', 'description' => 'True only when the person asked for something that turns: the first thing of a cut-out is then also drawn from all sides after it is placed, so that a page can turn it. A day has room for very few of these. Left out with from, the draft keeps its own.'),
                array('name' => 'seconds', 'in' => 'body', 'type' => 'int', 'min' => 2, 'max' => 8, 'description' => 'Only when the person asked for something that moves: the length of a short loop, without sound, made of the drawing after it is placed, in one to four minutes. A thing of the recipe needs a move (3d-guide with part movement). 422 on a canvas that is not in Files. Left out with from, the draft keeps its own.'),
            ),
        ),

        array(
            'id'          => 'workspace.claude.requests.drawing_picture',
            'method'      => 'GET',
            'path'        => '/workspace/claude/requests/{id}/3d-drafts/{n}/picture',
            'scope'       => 'workspace:read',
            'handler'     => 'ws_api_claude_drawing_picture',
            'binary'      => true,
            'mcp'         => false,
            'summary'     => 'The picture of a 3D draft',
            'description' => 'A draft of POST /workspace/claude/requests/{id}/3d-drafts as a JPEG of at most 1024 px on its long side, its own bytes rather than JSON: look at it before you place the draft. n is the number in its name (1 for d1). Only for the request that drew it, while that request is open; a draft is kept two days. 404 not_found when the answer has no such draft or its picture is gone; 409 when the request is closed or not of a talk or a channel.',
            'params'      => array(
                $id,
                array('name' => 'n', 'in' => 'path', 'type' => 'int', 'min' => 1, 'required' => true),
            ),
        ),
    );
}

/**
 * The request of a call, asked in a talk or, by Claude's own key, in a
 * channel, or its refusal: the gate of the canvas route. A person's own
 * session draws no canvas in a channel, so it has no draft there either.
 *
 * @param array  $params
 * @param string $route the route's id
 * @return array row, asker, channel
 */
function ws_api_claude_drawing_request($params, $route)
{
    $viewer = ws_api_claude_guard($route);
    $talk = ws_api_claude_talk_request($viewer, $params['id'], lang('3D drawings are made this way only for a request of a talk with an assistant or, by Claude itself, of a channel.'), array('talk', 'channel'));

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/canvas_ai_design3d.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api_canvas_drawing3d.php');

    $in_channel = !ws_channel_is_assistant_talk($talk['channel']);

    if ($in_channel && !ws_api_is_claude()) {
        api_fail(409, 'not_talk', lang('A canvas is drawn here only by an agent of the channel.'));
    }

    return $talk + array('in_channel' => $in_channel);
}

/**
 * One of the two tools run for a call: a design of the talk is read as the
 * canvas route reads it, through Claude's application in the talk's own
 * answer.
 *
 * @param array  $asked   ws_api_claude_drawing_request()
 * @param array  $state   by reference
 * @param string $name
 * @param array  $args
 * @return array|string ws_canvas_ai_drawing_answer()'s
 */
function ws_api_claude_drawing_run($asked, &$state, $name, $args)
{
    return ws_talk_answering($asked['channel'], function () use ($asked, &$state, $name, $args) {
        return ws_canvas_ai_drawing_answer($asked['row'], $state, $name, $args, array('sees' => true, 'app' => ws_claude_app()));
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

    api_fail($refusal['status'], $refusal['code'], ws_api_claude_drawing_routed($told['error'], (int) $asked['row']['id'], $asked['in_channel']), $refusal['field']);
}

/**
 * A text of the tools with the routes of a request. Pure.
 *
 * @param string $text
 * @param int    $request_id
 * @param bool   $in_channel
 * @return string
 */
function ws_api_claude_drawing_routed($text, $request_id, $in_channel = false)
{
    $text = ws_canvas_ai_drawing_routed($text, $request_id);

    return $in_channel ? ws_api_canvas_drawing_in_channel($text, $request_id) : $text;
}

/**
 * GET /workspace/claude/requests/{id}/3d-guide
 */
function ws_api_claude_drawing_guide($params)
{
    $asked = ws_api_claude_drawing_request($params, 'workspace.claude.requests.drawing_guide');
    $id = (int) $asked['row']['id'];
    $message = ws_message((int) $asked['row']['message_id']);

    // The nearest examples are chosen by the request's words, the notes
    // pinned on the canvas among them.
    $state = array('request' => ws_talk_canvas_notes_beside($asked['row'], is_array($message) ? ws_ai_heard_text($asked['asker'], $message, 4000) : ''));
    $told = ws_api_claude_drawing_run($asked, $state, 'read_3d_guide', array_intersect_key($params, array('part' => 1, 'layer' => 1, 'message_id' => 1)));

    if (is_array($told) && isset($told['error'])) {
        ws_api_claude_drawing_fail($told, $asked);
    }

    $answer = ws_api_claude_drawing_guide_answer($told, $id, $asked['in_channel']);

    // The brief of an open canvas has said it already.
    if (is_string($told) && !is_array(ws_talk_canvas_asked($id))) {
        $answer['note'] = ws_api_claude_drawing_routed(ws_canvas_design3d_how($id), $id, $asked['in_channel']);
    }

    api_ok($answer);
}

/**
 * The guide, or a drawing's recipe, as its route answers it. Pure.
 *
 * @param array|string $told ws_canvas_ai_drawing_answer()'s
 * @param int          $request_id
 * @param bool         $in_channel
 * @return array
 */
function ws_api_claude_drawing_guide_answer($told, $request_id, $in_channel = false)
{
    $drawing = is_array($told) ? $told : array();

    return array(
        'request_id' => (int) $request_id,
        'text'       => is_string($told) ? $told : '',
        'drawing'    => (string) ($drawing['drawing'] ?? ''),
        'scene'      => (string) ($drawing['scene'] ?? ''),
    ) + ws_api_claude_drawing_places($drawing) + array('note' => ws_api_claude_drawing_routed($drawing['note'] ?? '', $request_id, $in_channel));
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
 * POST /workspace/claude/requests/{id}/3d-drafts
 */
function ws_api_claude_drawing_draft($params)
{
    $asked = ws_api_claude_drawing_request($params, 'workspace.claude.requests.drawing_draft');
    $row = $asked['row'];

    if (pg_drawing_3d_offered()) {
        api_dry_run_stop('drawn', 'workspace_claude_request', array('id' => (int) $row['id']));
    }

    $state = array();
    $args = array_intersect_key($params, array('as' => 1, 'scene' => 1, 'from' => 1, 'change' => 1, 'message_id' => 1, 'turning' => 1, 'seconds' => 1));
    $told = ws_api_claude_drawing_run($asked, $state, 'draw_3d', $args);

    // Cancelled or answered while the drawing was waited for: nobody places
    // it, and its list is no longer written.
    if (!in_array(ws_api_claude_request_or_404($row['id'])['status'], array('queued', 'sent', 'running'), true)) {
        api_fail(409, 'closed', lang('This request is already closed.'));
    }

    ws_talk_work_tool($row, 'draw_3d', $args, $told);

    if (isset($told['error'])) {
        ws_api_claude_drawing_fail($told, $asked);
    }

    ws_api_log(lang('Claude drew a 3D draft'));

    api_ok(ws_api_claude_drawing_draft_answer($told, !empty($state['images_asked']), (int) $row['id'], $asked['in_channel']));
}

/**
 * A draft as its route answers it. Pure.
 *
 * @param array $told  ws_canvas_ai_drawing_answer()'s
 * @param bool  $shown whether its look can be read
 * @param int   $request_id
 * @param bool  $in_channel
 * @return array
 */
function ws_api_claude_drawing_draft_answer($told, $shown, $request_id, $in_channel = false)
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
        'note'    => $running ? ws_api_claude_drawing_routed($told['note'], $request_id, $in_channel) : ($shown ? 'Look at its picture before you place it.' : (string) $told['look']),
    );
}

/**
 * GET /workspace/claude/requests/{id}/3d-drafts/{n}/picture: sent also when
 * the site has stopped making 3D drawings since, as a draft it has can still
 * be placed.
 */
function ws_api_claude_drawing_picture($params)
{
    $asked = ws_api_claude_drawing_request($params, 'workspace.claude.requests.drawing_picture');
    $path = ws_api_claude_drawing_picture_path((int) $asked['row']['id'], (int) $params['n']);

    if ($path === '') {
        api_fail(404, 'not_found', lang('This answer has no such 3D draft, or its picture is no longer kept.'));
    }

    api_send_file($path, 'image/jpeg', 'draft-' . (int) $asked['row']['id'] . '-' . (int) $params['n'] . '.jpg', true);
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
