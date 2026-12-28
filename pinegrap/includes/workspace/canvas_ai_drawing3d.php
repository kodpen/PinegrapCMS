<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - 3D drawings for an assistant beside the open Artifact Canvas,
 * and for the canvases of a talk and a channel (canvas_ai_design3d.php).
 * read_3d_guide gives the catalogue's guide with the two finished examples
 * nearest to the request, draw_3d orders a draft and answers where its things
 * stand, where the board is free and where words fit; the draft's look goes
 * to the model with its next turn (ai_images.php). change_canvas lays a draft
 * on the canvas (an add of type drawing3d) and a text or a picture on one of
 * its things (on); the canvas orders the full size itself
 * (pg_image_editor_drawing3d.js). Claude's three routes
 * (api_claude_drawing3d.php) run the same functions.
 *
 * The drawings of an answer are named d1, d2 …; its request's work file keeps
 * each name with the drawing's id (drawings3d), the rest is read from what the
 * site keeps of a drawing (pg_drawing_3d_kept()).
 *
 * Loaded where it is needed, never by functions.php or the Workspace's
 * bootstrap.php (docs/memory/platform/request-memory-limit.md).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/drawing_3d_layer.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/drawing_3d_things.php');

// The drafts and the placed drawings of one answer.
if (!defined('WS_CANVAS_AI_DRAFTS')) {
    define('WS_CANVAS_AI_DRAFTS', 6);
}

if (!defined('WS_CANVAS_AI_DRAWINGS')) {
    define('WS_CANVAS_AI_DRAWINGS', 3);
}

// The characters of the guide with its examples, under what
// ws_ai_tool_message() leaves of read_3d_guide's answer.
if (!defined('WS_CANVAS_AI_GUIDE')) {
    define('WS_CANVAS_AI_GUIDE', 19500);
}

// The bytes the recipes a line brings from the open canvas may take together,
// and the free share of a side from which words are given a room there.
if (!defined('WS_CANVAS_AI_RECIPES')) {
    define('WS_CANVAS_AI_RECIPES', 98304);
}

if (!defined('WS_CANVAS_AI_ROOM')) {
    define('WS_CANVAS_AI_ROOM', 20);
}

// ── Whether an assistant can draw ────────────────────────────────────────────

/**
 * Why no 3D drawing can be made on this site now, for an assistant to tell;
 * '' when one can. It asks nobody. An address that is away for a moment is
 * no reason: an order is tried and its answer told.
 *
 * @param array $context pg_drawing_3d_call()'s; clock (function (time))
 * @return string
 */
function ws_canvas_ai_drawing_closed(array $context = array())
{
    $state = pg_drawing_3d_state($context);
    $now = (int) ($context['now'] ?? time());

    if (!pg_drawing_3d_offered($context)) {
        if ($context['demo'] ?? pg_demo()) {
            return 'a demonstration site makes no 3D drawings';
        }

        if (pg_drawing_3d_key($context) === '') {
            return '3D drawings come with a Pinegrap Premium licence, and this site has no licence key';
        }

        if (!pg_drawing_3d_allowed($context)) {
            return '3D drawings are switched off for this site (System tools > Connections > 3D drawings)';
        }

        return ($state['asked'] > 0)
            ? 'this site\'s licence does not include 3D drawings'
            : 'it is not known yet whether this site\'s licence includes 3D drawings (System tools > Connections > 3D drawings, Check again)';
    }

    $by = pg_drawing_3d_used_by($state, 'draft', $now);

    if ($by === '') {
        return '';
    }

    $until = max($state['used_until']['draft'], ($state['resets_at'] > $now) ? $state['resets_at'] : 0);

    return (($by === 'site') ? 'this site\'s share of today\'s 3D drawings is used up' : 'today\'s 3D drawings of the licence are used up')
        . (($until > $now) ? '; they start again at ' . call_user_func($context['clock'] ?? 'pg_drawing_3d_clock', $until) : '');
}

/**
 * The refusal of a drawing that cannot be made on this site now, for an
 * assistant's tool and for the API.
 *
 * @param array $context
 * @return array|null error, code (off or used), wait; null when one can
 */
function ws_canvas_ai_drawing_shut(array $context = array())
{
    $closed = ws_canvas_ai_drawing_closed($context);

    if ($closed === '') {
        return null;
    }

    return array('error' => 'No 3D drawing can be made now: ' . $closed . '.')
        + (pg_drawing_3d_offered($context) ? array('code' => 'used', 'wait' => ws_canvas_ai_drawing_used_wait($context)) : array('code' => 'off'));
}

/**
 * In how many seconds the day's drafts start again; 0 when it is not known.
 *
 * @param array $context
 * @return int
 */
function ws_canvas_ai_drawing_used_wait(array $context = array())
{
    $state = pg_drawing_3d_state($context);

    return max(0, max($state['used_until']['draft'], $state['resets_at']) - (int) ($context['now'] ?? time()));
}

/**
 * The canvas block's line for a request that names a 3D drawing on a site
 * that cannot make one. Pure.
 *
 * @param string $words  the request
 * @param string $closed ws_canvas_ai_drawing_closed()
 * @param bool   $rules  the site's content rules name one, the request does not
 * @return string[]
 */
function ws_canvas_ai_drawing_closed_told($words, $closed, $rules = false)
{
    return (($closed === '') || (!$rules && !ws_canvas_ai_drawing_named($words))) ? array()
        : array(($rules ? 'The site\'s content rules ask for 3D drawings. ' : '') . 'No 3D drawing can be made here now: ' . $closed . '. You have no tool for one. '
            . ($rules ? 'If you make or propose a picture, say' : 'Say') . ' so in one plain sentence, in the language of the request, and offer a flat canvas drawing in its place; never pass a flat drawing off as a 3D one.');
}

// ── The tools ────────────────────────────────────────────────────────────────

/**
 * The names of the tools. Pure.
 *
 * @return string[]
 */
function ws_canvas_ai_drawing_tool_names()
{
    return array('read_3d_guide', 'draw_3d');
}

/**
 * The two tools; none while the site makes no drawing. When and in which
 * order they are used stands here alone, so nothing of it is told where 3D is
 * not offered.
 *
 * @param callable $tool ws_ai_tools()'s maker
 * @return array[]
 */
function ws_canvas_ai_drawing_tools($tool)
{
    if (ws_canvas_ai_drawing_closed() !== '') {
        return array();
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/canvas_ai_loop3d.php');

    return array(
        $tool('read_3d_guide', 'Read how a 3D drawing is described: the guide, the list of ready things and the recipes of the two finished examples nearest to the request, in one answer. Read it once, before the first draw_3d.', array(
            'part'  => array('type' => 'string', 'enum' => array('movement'), 'description' => 'Only the guide\'s part on movement.'),
            'layer' => array('type' => 'string', 'description' => 'Instead of the guide, the recipe of a [3D drawing] layer of this canvas (its id or name) or of a draft of yours (d1), with its things and their places for words: read it before you change that drawing.'),
        ), array()),
        $tool('draw_3d', 'Draw a picture with the look of a 3D render for the open canvas, from a recipe. For things, scenes and covers; a chart, a diagram, a layout or an icon of one colour stays with the flat types of change_canvas. '
            . 'How to work: read_3d_guide first; draw a draft; look at it (it is shown to you with the next turn) and read its notes; mend it at most twice, with from and a small change; then place it with change_canvas: '
            . '{"op":"add","type":"drawing3d","drawing":"d1","cover":true} lays it over the whole board, beneath the other layers; for a cut-out x, y and w (its height follows) instead of cover. The full size is drawn by itself after that. '
            . 'A draft that is not placed is not on the canvas. To put a new drawing in the place of one on the canvas, remove that layer and add the new one at its place. '
            . 'No word, price or number is asked of a drawing: they are text layers of change_canvas. One that belongs on a thing takes on in place of x and y, {"op":"add","type":"text","text":"-20 %","on":{"drawing":"d1","item":"tag"}}, and is fitted there and turned with it; so does a picture (type image or photo). Give such a thing "blank": true in the recipe. '
            . 'For a drawing already on the canvas on takes "layer" in place of "drawing". A title goes into room, the empty space beside the things in the board\'s pixels, never over the things. '
            . 'What you say of free space comes from free, room and write in the answer, never from what you meant to draw. At most ' . WS_CANVAS_AI_DRAFTS . ' drafts and ' . WS_CANVAS_AI_DRAWINGS . ' placed drawings an answer.', array(
            'as'     => array('type' => 'string', 'enum' => array('ground', 'thing'), 'description' => 'With scene: ground for a picture that fills the whole board (its size is the board\'s: leave size out), thing for a cut-out with a see-through ground.'),
            'scene'  => array('type' => 'string', 'description' => 'The whole recipe, a JSON object as a text.'),
            'from'   => array('type' => 'string', 'description' => 'Instead of scene: the drawing to change, a draft of yours (d1) or a [3D drawing] layer of the canvas by its id or name.'),
            'change' => array('type' => 'string', 'description' => 'With from: only what changes, a JSON object as a text, such as {"light":"warm","items":{"box":{"turn":20},"star":null}}. Left out, a draft that was still being drawn is asked for again.'),
            'turning' => array('type' => 'boolean', 'description' => 'true only when the person asked for something that turns: the first thing of a cut-out is then also drawn from all sides after it is placed, so that a page can turn it. A day has room for very few of these.'),
            'seconds' => array('type' => 'integer', 'description' => ws_canvas_loop3d_about()),
        ), array()),
    );
}

/**
 * Runs one of the two tools for Pinegrap AI.
 *
 * @param array  $row     the request
 * @param array  $state   the conversation, by reference: images_asked
 * @param string $name
 * @param array  $args
 * @param array  $context pg_drawing_3d_call()'s
 * @return array|string ws_canvas_ai_drawing_answer()'s, without what is for
 *                      a route alone
 */
function ws_canvas_ai_drawing_run($row, &$state, $name, $args, array $context = array())
{
    // A request with a page is the Studio's, a note's aside.
    if (((int) ($row['page_id'] ?? 0) > 0) && ((int) ($row['note_id'] ?? 0) === 0)) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/picture_drawing_3d.php');
        $told = pg_picture_drawing_3d_run($row, $state, $name, $args, $context);

        // A draft's row is the run's own.
        if ($name !== 'draw_3d') {
            pg_design_ai_work_tool($row, $name, $args, $told);
        }
    } else {
        $told = ws_canvas_ai_drawing_answer($row, $state, $name, $args, $context);
    }

    return is_array($told) ? array_diff_key($told, array('code' => 1, 'field' => 1, 'wait' => 1)) : $told;
}

/**
 * One of the two tools for either assistant: for the open canvas a request
 * was asked from, else, or with message_id, for a canvas of its talk or
 * channel (ws_canvas_design3d_place()).
 *
 * @param array  $row     the request
 * @param array  $state   by reference: request (its words), images_asked,
 *                        tools_loaded
 * @param string $name
 * @param array  $args
 * @param array  $context pg_drawing_3d_call()'s; sees: whether the assistant
 *                        can look at a draft, ws_ai_vision() without it;
 *                        app, design: ws_canvas_design3d_place()'s
 * @return array|string what the assistant is told; the guide as it is, so
 *                      that no letter of it is spent on JSON. A refusal has
 *                      error and code: not_canvas, off, used, busy, away,
 *                      invalid, refused, missing, limit or failed; wait: in
 *                      how many seconds it can be tried again, 0 unknown
 */
function ws_canvas_ai_drawing_answer($row, &$state, $name, $args, array $context = array())
{
    $file = ws_talk_work_file((int) ($row['id'] ?? 0));

    $message_id = is_numeric($args['message_id'] ?? null) ? (int) $args['message_id'] : 0;

    if (($message_id > 0) || !is_array($file['canvas_asked'] ?? null)) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/canvas_ai_design3d.php');
        $file['canvas_asked'] = ws_canvas_design3d_place($row, $message_id, $context);

        if (isset($file['canvas_asked']['error'])) {
            return $file['canvas_asked'];
        }

        // "A cover with a cup" calls for the 3D tools alone: what lays the
        // draft on a canvas comes with it.
        $state['tools_loaded'] = array_values(array_unique(array_merge((array) ($state['tools_loaded'] ?? array()), array('canvas', 'drawing3d'))));
    }

    $shut = ws_canvas_ai_drawing_shut($context);

    if ($shut !== null) {
        return array('error' => $shut['error'] . ' Tell the person so in a plain sentence. A draft you have already can still be placed.') + $shut;
    }

    // Nothing here holds the session while the address is waited for.
    if (session_status() === PHP_SESSION_ACTIVE) {
        session_write_close();
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/canvas_ai_loop3d.php');

    return ($name === 'draw_3d')
        ? ws_canvas_loop3d_draw($row, $state, $args, $file, $context)
        : ws_canvas_ai_drawing_guide($args, $file, (string) ($state['request'] ?? ''), $context);
}

// ── Claude, over its request's routes (api_claude_drawing3d.php) ─────────────

/**
 * What names a tool of Pinegrap AI said with the request's route that does
 * the same: the tools' own words and every refusal of the functions here are
 * told to both assistants. Pure.
 *
 * @param string $text
 * @param int    $request_id
 * @return string
 */
function ws_canvas_ai_drawing_routed($text, $request_id)
{
    $base = ' /workspace/claude/requests/' . (int) $request_id;

    return strtr((string) $text, array(
        'read_3d_guide'                            => 'GET' . $base . '/3d-guide',
        'draw_3d'                                  => 'POST' . $base . '/3d-drafts',
        'change_canvas'                            => 'POST' . $base . '/canvas-steps',
        'draw_canvas'                              => 'POST' . $base . '/canvas (action draw)',
        'read_canvas'                              => 'POST' . $base . '/canvas (action read)',
        'edit_canvas'                              => 'POST' . $base . '/canvas (action edit)',
        'it is shown to you with the next turn'    => 'GET' . $base . '/3d-drafts/{n}/picture, n the number in its name',
    ));
}

/**
 * What the brief of a request asked from an open canvas says of 3D drawings:
 * the two tools' own descriptions, with the routes in place of the tools;
 * nothing while no drawing can be made (the reason is told by
 * ws_talk_canvas_no_drawing(), to both assistants).
 *
 * @param int        $request_id
 * @param array|null $tools   ws_canvas_ai_drawing_tools()'s name => description
 * @param array      $context pg_drawing_3d_call()'s
 * @return string[]
 */
function ws_canvas_ai_drawing_brief($request_id, $tools = null, array $context = array())
{
    if (!pg_drawing_3d_offered($context)) {
        return array();
    }

    if (ws_canvas_ai_drawing_closed($context) !== '') {
        return array();
    }

    $tools = $tools ?? array_column(ws_canvas_ai_drawing_tools(function ($name, $description) {
        return array($name, $description);
    }), 1, 0);
    $lines = array();

    foreach ($tools as $name => $description) {
        $lines[] = $name . ': ' . $description;
    }

    $lines[] = 'scene and change are sent as a JSON object written as a text. read_3d_guide with layer (a [3D drawing] layer\'s id or name, or d1) gives that drawing\'s recipe. turning true, only when the person asked for something that turns, has the first thing of a cut-out drawn from all sides. seconds, 2 to 8 and only when the person asked for something that moves, has a short loop made of the drawing once it is placed: read_3d_guide with part=movement says how a thing is given a move.';

    return array(ws_canvas_ai_drawing_routed(implode("\n", $lines), $request_id));
}

// ── The guide ────────────────────────────────────────────────────────────────

/**
 * The beginnings of a text's words, five letters without accents: Turkish
 * words end differently. Pure.
 *
 * @param string $text
 * @return string[]
 */
function ws_canvas_ai_drawing_stems($text)
{
    $words = preg_split('/[^a-z0-9]+/', pg_drawing_3d_fold($text), -1, PREG_SPLIT_NO_EMPTY);

    return array_values(array_unique(array_map(function ($word) {
        return substr($word, 0, 5);
    }, array_filter($words, function ($word) {
        return strlen($word) > 2;
    }))));
}

/**
 * The two finished examples nearest to a request: the most words in common
 * with what an example was asked for, in any language, and with what it
 * shows; when equal, the catalogue's order. Pure.
 *
 * @param mixed  $list  the catalogue's examples->list
 * @param string $words the request
 * @return stdClass[]
 */
function ws_canvas_ai_drawing_nearest($list, $words)
{
    $asked = ws_canvas_ai_drawing_stems($words);
    $found = array();

    foreach (is_array($list) ? array_values($list) : array() as $n => $example) {
        if (($example instanceof stdClass) && (($example->scene ?? null) instanceof stdClass)) {
            $text = implode(' ', array_filter((array) ($example->request ?? null), 'is_string')) . ' ' . (is_string($example->shows ?? null) ? $example->shows : '');
            $found[] = array(-count(array_intersect($asked, ws_canvas_ai_drawing_stems($text))), $n, $example);
        }
    }

    usort($found, function ($a, $b) {
        return array($a[0], $a[1]) <=> array($b[0], $b[1]);
    });

    return array_column(array_slice($found, 0, 2), 2);
}

/**
 * The guide as an assistant reads it in one answer: how a scene is written,
 * the things, the shapes and the nearest examples with their recipes. An
 * example that does not fit is left out, the guide itself never. Pure.
 *
 * @param stdClass $catalogue
 * @param string   $words the request
 * @param int      $most  characters
 * @return string
 */
function ws_canvas_ai_drawing_guide_text(stdClass $catalogue, $words, $most = WS_CANVAS_AI_GUIDE)
{
    $parts = array();

    foreach (array('start', 'things', 'shapes') as $part) {
        if (is_string($catalogue->guide->{$part} ?? null)) {
            $parts[] = trim($catalogue->guide->{$part});
        }
    }

    $text = implode("\n\n", $parts);

    foreach (ws_canvas_ai_drawing_nearest($catalogue->examples->list ?? null, $words) as $example) {
        $flags = JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE;
        $told = "\n\n## A finished example (how a scene is put together, never the answer itself)\nAsked for: " . (string) ($example->request->en ?? '')
            . "\n" . (is_string($example->shows ?? null) ? $example->shows : '') . "\nIts recipe: " . json_encode($example->scene, $flags);

        if (mb_strlen($text . $told) <= $most) {
            $text .= $told;
        }
    }

    return $text;
}

/**
 * read_3d_guide.
 *
 * @param array  $args
 * @param array  $file    the request's work file
 * @param string $words   the request
 * @param array  $context
 * @return array|string
 */
function ws_canvas_ai_drawing_guide($args, $file, $words, array $context)
{
    $layer = is_string($args['layer'] ?? null) ? trim($args['layer']) : '';

    if ($layer !== '') {
        $from = ws_canvas_ai_drawing_from($layer, $file, $context);

        return is_string($from) ? array('error' => $from, 'code' => 'missing', 'field' => 'layer') : array('drawing' => $layer, 'scene' => $from['scene']) + ws_canvas_ai_drawing_places($from['result'])
            + array('note' => 'Change it with draw_3d: from "' . $layer . '" and a small change.');
    }

    $catalogue = pg_drawing_3d_catalogue($context);

    if ($catalogue['result'] !== 'ok') {
        return array('error' => 'The guide to 3D drawings cannot be read for now. Tell the person that no 3D drawing can be made at the moment, and to try again later.', 'code' => 'away', 'wait' => max(0, (int) $catalogue['wait']));
    }

    $movement = $catalogue['body']->guide->movement ?? null;

    if (($args['part'] ?? '') === 'movement') {
        return is_string($movement) ? $movement : array('error' => 'The guide has no part on movement.', 'code' => 'missing', 'field' => 'part');
    }

    return ws_canvas_ai_drawing_guide_text($catalogue['body'], $words);
}

// ── The recipes of the open canvas ───────────────────────────────────────────

/**
 * The 3D drawings a line brings beside its outline, by their layer: the
 * recipe and the answer's places. One of the wrong shape, or past the room
 * for all, is left out; the layer is then told without its recipe. Pure.
 *
 * @param mixed $raw    layer id => { scene, items, free, beside }
 * @param array $layers the outline's layers
 * @return array layer id => array
 */
function ws_canvas_ai_drawings_check($raw, $layers)
{
    $drawn = array();
    $size = 0;

    foreach ($layers as $layer) {
        $one = is_array($raw) ? ($raw[$layer['id']] ?? null) : null;

        if (empty($layer['drawing3d']) || !is_array($one) || !is_string($one['scene'] ?? null) || !(json_decode($one['scene']) instanceof stdClass)) {
            continue;
        }

        $kept = array('scene' => $one['scene']);

        foreach (array('items', 'free', 'beside') as $part) {
            $kept[$part] = is_array($one[$part] ?? null) ? $one[$part] : array();
        }

        if (in_array($one['loop'] ?? null, array('awaited', 'on the canvas', 'made'), true)) {
            $kept['loop'] = $one['loop'];
        }

        $size += strlen((string) json_encode($kept));

        if ($size > WS_CANVAS_AI_RECIPES) {
            break;
        }

        $drawn[$layer['id']] = $kept;
    }

    return $drawn;
}

/**
 * The drawing a name means: a draft of this answer (d1), else a layer of the
 * open canvas by its id or name.
 *
 * @param string $name
 * @param array  $file    the request's work file
 * @param array  $context
 * @return array|string scene (its recipe's text), result (its places,
 *                      objects), as ('' for a layer), sum (what the layer's
 *                      drawing was, ws_canvas_design3d_sum(), '' without
 *                      one); or why there is none
 */
function ws_canvas_ai_drawing_from($name, $file, array $context)
{
    $draft = $file['drawings3d'][$name] ?? null;

    if (is_array($draft)) {
        $kept = pg_drawing_3d_kept($draft['id'], $context);
        $result = $kept->answer->result ?? null;

        if ($result instanceof stdClass) {
            return array('scene' => json_encode($result->scene ?? new stdClass(), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), 'result' => $result, 'as' => $draft['as'], 'sum' => (string) ($draft['sum'] ?? ''));
        }

        return $name . ' is not finished: call draw_3d with from "' . $name . '" and no change to ask for it again.';
    }

    $ids = ws_talk_canvas_layer_ids($file['canvas_asked'], $name);
    $layer = (count($ids) === 1) ? ($file['canvas_asked']['drawings'][$ids[0]] ?? null) : null;

    if (is_array($layer)) {
        return array('scene' => $layer['scene'], 'result' => json_decode((string) json_encode(array_diff_key($layer, array('scene' => 1, 'sum' => 1)))), 'as' => '', 'sum' => (string) ($layer['sum'] ?? ''));
    }

    $known = array_merge(array_keys((array) ($file['drawings3d'] ?? array())), array_map('strval', array_keys((array) ($file['canvas_asked']['drawings'] ?? array()))));

    return 'There is no 3D drawing "' . mb_substr($name, 0, 80) . '" here' . ($known ? '; there are ' . implode(', ', $known) . '.' : ' yet: draw one with scene.');
}

/**
 * What an assistant is told of a drawing's places: the things with their
 * boxes and the places words fit on, the free share of each side. Pure.
 *
 * @param mixed $result a drawing's result
 * @return array
 */
function ws_canvas_ai_drawing_places($result)
{
    $told = array();

    foreach (array('items', 'free', 'beside') as $part) {
        if (!empty((array) ($result->{$part} ?? array()))) {
            $told[$part] = $result->{$part};
        }
    }

    return $told + array('places_are' => 'percent of the picture from its top left corner');
}

// ── A draft ──────────────────────────────────────────────────────────────────

/**
 * A recipe or a change as the model wrote it: a JSON text, in a code fence or
 * not, or the object itself. Pure.
 *
 * @param mixed $value
 * @return stdClass|null
 */
function ws_canvas_ai_drawing_json($value)
{
    $text = is_array($value) ? (string) json_encode($value) : (is_string($value) ? trim((string) preg_replace('/\A\s*```[a-z]*|```\s*\z/', '', $value)) : '');
    $read = (strlen($text) <= PG_DRAWING_3D_SCENE_BYTES) ? json_decode($text) : null;

    return ($read instanceof stdClass) ? $read : null;
}

/**
 * The size of a picture that fills the board: its shape, the long side 1600,
 * no side under the 240 the address draws. Pure.
 *
 * @param array $board w, h
 * @return int[]
 */
function ws_canvas_ai_drawing_size($board)
{
    $k = 1600 / max(1, $board['w'], $board['h']);

    return array(max(240, (int) round($board['w'] * $k)), max(240, (int) round($board['h'] * $k)));
}

/**
 * A recipe made what it is drawn as: the board sets the shape of a ground,
 * whatever the recipe says; a thing stands on a see-through ground. Pure.
 *
 * @param stdClass   $scene changed in place
 * @param string     $as    ground or thing
 * @param array|null $board w, h; null when the canvas did not say
 * @return void
 */
function ws_canvas_ai_drawing_as(stdClass $scene, $as, $board)
{
    if ($as === 'thing') {
        if (!(($scene->stage ?? null) instanceof stdClass) || (($scene->stage->transparent ?? null) !== true)) {
            $scene->stage = (object) array('transparent' => true);
        }

        $scene->size = $scene->size ?? array(1200, 1200);
    } elseif ($board) {
        $scene->size = ws_canvas_ai_drawing_size($board);
    }
}

/**
 * The room for words beside a ground's things, in the board's pixels: its
 * widest empty side, without a margin; null when no side is wide enough. Pure.
 *
 * @param mixed $result
 * @param array $board x, y, w, h
 * @return array|null side, x, y, w, h, ink
 */
function ws_canvas_ai_drawing_room($result, $board)
{
    $free = array_filter((array) ($result->free ?? array()), 'is_numeric');
    $side = $result->beside->side ?? '';

    if (!is_string($side) || !isset($free[$side])) {
        arsort($free);
        $side = (string) key($free);
    }

    $share = min(100, (float) ($free[$side] ?? 0));

    if (($share < WS_CANVAS_AI_ROOM) || !in_array($side, array('left', 'right', 'top', 'bottom'), true)) {
        return null;
    }

    $level = in_array($side, array('left', 'right'), true);
    $margin = 0.05 * min($board['w'], $board['h']);
    $w = $board['w'] * ($level ? $share / 100 : 1);
    $h = $board['h'] * ($level ? 1 : $share / 100);
    $ink = $result->beside->ink ?? null;

    if (min($w, $h) <= 3 * $margin) {
        return null;
    }

    return array(
        'side' => $side,
        'x'    => (int) round($board['x'] + (($side === 'right') ? $board['w'] - $w : 0) + $margin),
        'y'    => (int) round($board['y'] + (($side === 'bottom') ? $board['h'] - $h : 0) + $margin),
        'w'    => (int) round($w - 2 * $margin),
        'h'    => (int) round($h - 2 * $margin),
    ) + (is_string($ink) ? array('ink' => $ink) : array());
}

/**
 * The refusal of a recipe or a change that is no JSON object. Pure.
 *
 * @param string $field scene or change
 * @return array error, code, field
 */
function ws_canvas_ai_drawing_unread($field)
{
    return array('error' => $field . ' is one JSON object of at most ' . PG_DRAWING_3D_SCENE_BYTES . ' bytes, written as a text: it could not be read. Nothing was drawn.', 'code' => 'invalid', 'field' => $field);
}

/**
 * A draft ordered and waited for, within its orderer's number of a minute.
 *
 * @param stdClass $scene
 * @param array    $more    change
 * @param string   $who     whose orders are counted: a person's id, or what
 *                          stands for an application
 * @param string   $field   the field a refused recipe is told of
 * @param array    $context rate: the limit's counter, waf_rate_exceeded()
 * @return array ws_canvas_ai_drawing_waited()'s; minute: true for the
 *               refusal of too many orders
 */
function ws_canvas_ai_drawing_order(stdClass $scene, array $more, $who, $field, array $context)
{
    $rate = $context['rate'] ?? 'waf_rate_exceeded';

    if (is_callable($rate) && call_user_func($rate, 'drawing_3d|' . $who, 'drawing_3d', PG_DRAWING_3D_PER_MINUTE, 60)) {
        return array('error' => 'Too many 3D drawings were asked for in a minute.', 'code' => 'busy', 'wait' => 60, 'minute' => true);
    }

    return ws_canvas_ai_drawing_waited(pg_drawing_3d_order('draft', $scene, $more, 10, $context), $field, $context);
}

/**
 * An order's answer, waited for once more while the drawing runs.
 *
 * @param array  $read    pg_drawing_3d_order()'s or _read()'s
 * @param string $field
 * @param array  $context
 * @return array told (pg_drawing_3d_told()'s, done or running), result; or
 *               error, code, wait, field
 */
function ws_canvas_ai_drawing_waited(array $read, $field, array $context)
{
    if ($read['result'] === 'running') {
        $read = pg_drawing_3d_read($read['id'], 10, $context);
    }

    $told = pg_drawing_3d_told($read, $context);

    if ($told['state'] === 'refused') {
        return array('error' => 'The recipe was refused: ' . (($told['details'] !== '') ? $told['details'] : 'it cannot be drawn') . '. Mend that place alone and send it again.', 'code' => 'refused', 'field' => $field);
    }

    if (!in_array($told['state'], array('done', 'running'), true)) {
        return array('error' => 'Not drawn: ' . $told['message'], 'code' => in_array($told['state'], array('off', 'used', 'busy', 'failed'), true) ? $told['state'] : 'away', 'wait' => $told['wait']);
    }

    return array('told' => $told, 'result' => $read['body']->result ?? null);
}

/**
 * draw_3d: the recipe checked for its form alone, ordered as a draft and
 * waited for, 10 seconds twice.
 *
 * @param array $row
 * @param array $state   by reference: images_asked
 * @param array $args
 * @param array $file    the request's work file
 * @param array $context rate: the limit's counter, waf_rate_exceeded()
 * @return array
 */
function ws_canvas_ai_drawing_draw($row, &$state, $args, $file, array $context)
{
    $asked = $file['canvas_asked'];
    $drafts = (array) ($file['drawings3d'] ?? array());
    $from = is_string($args['from'] ?? null) ? trim($args['from']) : '';
    $given = array('scene' => ($args['scene'] ?? '') !== '', 'change' => ($args['change'] ?? '') !== '');
    $as = in_array($args['as'] ?? '', array('ground', 'thing'), true) ? $args['as'] : '';
    $turning = ($args['turning'] ?? (($from !== '') ? ($drafts[$from]['turning'] ?? false) : false)) === true;
    $more = array();
    $sum = '';

    if ($given['scene'] === ($from !== '')) {
        return array('error' => 'draw_3d takes scene with as, or from with change: one of the two. Nothing was drawn.', 'code' => 'invalid', 'field' => ($from !== '') ? 'from' : 'scene');
    }

    // Asked for again: the same bytes are the same drawing.
    $again = ($from !== '') && !$given['change'] && isset($drafts[$from]);

    if ($again) {
        $as = $drafts[$from]['as'];
        $sum = (string) ($drafts[$from]['sum'] ?? '');
        $made = ws_canvas_ai_drawing_waited(pg_drawing_3d_read($drafts[$from]['id'], 10, $context), 'change', $context);
    } else {
        if (count($drafts) >= WS_CANVAS_AI_DRAFTS) {
            return ws_canvas_ai_drawing_full();
        }

        if ($from !== '') {
            $base = ws_canvas_ai_drawing_from($from, $file, $context);

            if (is_string($base)) {
                return array('error' => $base, 'code' => 'missing', 'field' => 'from');
            }

            $scene = json_decode($base['scene']);
            $sum = $base['sum'];
            $as = ($as !== '') ? $as : $base['as'];
        } else {
            $scene = ws_canvas_ai_drawing_json($args['scene']);

            if ($as === '') {
                return array('error' => 'as is ground for a picture that fills the board, or thing for a cut-out. Nothing was drawn.', 'code' => 'invalid', 'field' => 'as');
            }
        }

        $change = $given['change'] ? ws_canvas_ai_drawing_json($args['change']) : new stdClass();

        if (!($scene instanceof stdClass) || ($change === null)) {
            return ws_canvas_ai_drawing_unread(($change === null) ? 'change' : 'scene');
        }

        if ($turning && ($as === 'ground')) {
            return array('error' => 'turning is for a cut-out: as thing. Nothing was drawn.', 'code' => 'invalid', 'field' => 'turning');
        }

        if ($as !== '') {
            ws_canvas_ai_drawing_as($scene, $as, $asked['size'] ?? null);
        }

        if (($as === 'ground') && isset($asked['size'])) {
            unset($change->size);
        }

        if (get_object_vars($change)) {
            $more['change'] = $change;
        }

        // The same number a person's own orders on the canvas count under.
        $made = ws_canvas_ai_drawing_order($scene, $more, (string) (int) ($row['requested_by'] ?? 0), ($from !== '') ? 'change' : 'scene', $context);
    }

    if (isset($made['error'])) {
        $minute = !empty($made['minute']);
        unset($made['minute']);

        return ($made['code'] === 'refused') ? $made : array('error' => $made['error'] . ($minute ? ' Place what you have, or tell the person to ask again in a minute.'
            : ' Tell the person so in a plain sentence and do not try again in this answer.' . ($drafts ? ' A draft you have already can still be placed.' : ''))) + $made;
    }

    $told = $made['told'];

    $name = ws_canvas_ai_drawing_keep((int) $row['id'], $told['id'], $as, $turning);

    if ($name === null) {
        return ws_canvas_ai_drawing_full();
    }

    if ($name === '') {
        return array('error' => 'The draft was drawn but could not be kept for this answer. Tell the person that it did not work.', 'code' => 'failed');
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/canvas_ai_design3d.php');

    if ($sum !== '') {
        ws_canvas_design3d_made_from((int) $row['id'], $name, $sum);
    }

    if ($told['state'] === 'running') {
        return array('drawing' => $name, 'state' => 'running', 'note' => 'It is still being drawn. Ask for it once more with from "' . $name . '" and no change, then place it; if it is not there then, say so.');
    }

    $result = $made['result'];
    // A new canvas takes the drawing's shape (draw_canvas).
    $new = ($asked === array()) ? ws_canvas_design3d_board($result) : null;
    $board = $new ?? $asked['size'] ?? null;
    $room = (($as === 'ground') && ($board !== null)) ? ws_canvas_ai_drawing_room($result, $board) : null;
    $shown = ws_canvas_ai_drawing_look($told['id'], $result, $context);

    if ($shown) {
        $state['images_asked'][] = array('message_id' => 0, 'file_id' => 0, 'name' => $name, 'drawing3d' => $told['id']);
    }

    return array('drawing' => $name, 'size' => array((int) ($result->width ?? 0), (int) ($result->height ?? 0)))
        + ws_canvas_ai_drawing_places($result)
        + (($new !== null) ? array('board' => array($new['w'], $new['h'])) : array())
        + (($as === 'ground') ? array('room' => ($room !== null) ? $room : 'no side of the board is free enough for words') : array())
        + array(
            'notes' => is_array($result->notes ?? null) ? $result->notes : array(),
            'look'  => $shown ? 'The draft is shown to you with the next turn: look at it before you place it.'
                : 'You cannot see this draft: judge it by its places and notes, and say in the answer that you did not see it.',
        );
}

/**
 * The refusal of a draft past the answer's last. Pure.
 *
 * @return array error, code
 */
function ws_canvas_ai_drawing_full()
{
    return array('error' => 'An answer draws at most ' . WS_CANVAS_AI_DRAFTS . ' drafts and this one has drawn them. Place the best of them with change_canvas, or say what is still wrong.', 'code' => 'limit');
}

/**
 * A draft's name in the answer, d1, d2 …: its old one for a drawing that has
 * one, else the next, kept in the request's work file. Drafts asked for at
 * once are counted here, under the file's lock.
 *
 * @param int    $request_id
 * @param string $id
 * @param string $as ground, thing or '' when it is not known
 * @param bool   $turning the person asked for something that turns
 * @return string|null '' when it could not be kept, null past the last draft
 */
function ws_canvas_ai_drawing_keep($request_id, $id, $as, $turning = false)
{
    $name = '';

    $written = ws_talk_work_file_change($request_id, function ($file) use ($id, $as, $turning, &$name) {
        $drafts = (array) ($file['drawings3d'] ?? array());
        $name = (string) array_search($id, array_combine(array_keys($drafts), array_column($drafts, 'id')), true);

        if (($name === '') && (count($drafts) >= WS_CANVAS_AI_DRAFTS)) {
            $name = null;

            return $file;
        }

        $name = ($name !== '') ? $name : 'd' . (count($drafts) + 1);
        $drafts[$name] = array('id' => $id, 'as' => $as) + ($turning ? array('turning' => true) : array());
        $file['drawings3d'] = $drafts;

        return $file;
    });

    return ($written || ($name === null)) ? $name : '';
}

/**
 * Whether the model is shown a draft: it reads pictures and the draft's look
 * is here.
 *
 * @param string $id
 * @param mixed  $result
 * @param array  $context
 * @return bool
 */
function ws_canvas_ai_drawing_look($id, $result, array $context)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_images.php');

    foreach (($context['sees'] ?? ws_ai_vision()) && is_array($result->files ?? null) ? $result->files : array() as $file) {
        if (($file instanceof stdClass) && (($file->what ?? '') === 'look')) {
            return pg_drawing_3d_file($id, $file, $context)['result'] === 'ok';
        }
    }

    return false;
}

/**
 * Where a drawing's look is kept; '' for no drawing's id. Pure.
 *
 * @param string $id
 * @param array  $context
 * @return string
 */
function ws_canvas_ai_drawing_look_path($id, array $context = array())
{
    return (preg_match('/\A[0-9a-f]{32}\z/', (string) $id) === 1) ? pg_drawing_3d_folder($context) . '/' . $id . '.jpg' : '';
}

/**
 * The kept look of a drawing, asked for once more when it is not here.
 *
 * @param string $id
 * @param array  $context
 * @return string its path, '' for none
 */
function ws_canvas_ai_drawing_look_kept($id, array $context = array())
{
    if (ws_canvas_ai_drawing_look_url($id, $context) === '') {
        ws_canvas_ai_drawing_look($id, pg_drawing_3d_kept($id, $context)->answer->result ?? null, array('sees' => true) + $context);
    }

    return (ws_canvas_ai_drawing_look_url($id, $context) !== '') ? ws_canvas_ai_drawing_look_path($id, $context) : '';
}

/**
 * A kept look as a data: URL for the model's turn; '' without one.
 *
 * @param string $id
 * @param array  $context
 * @return string
 */
function ws_canvas_ai_drawing_look_url($id, array $context = array())
{
    $path = ws_canvas_ai_drawing_look_path($id, $context);
    $bytes = (($path !== '') && is_file($path)) ? (string) @file_get_contents($path) : '';

    return pg_drawing_3d_file_fits($bytes, 'image/jpeg') ? 'data:image/jpeg;base64,' . base64_encode($bytes) : '';
}

// ── On the canvas ────────────────────────────────────────────────────────────

/**
 * What change_canvas's check knows of 3D beside the outline: the answer's
 * finished drafts, each with the layer's field and its places.
 *
 * @param array $file    the request's work file
 * @param array $context
 * @return array name => as, id, field, result; field null for one that is
 *               not finished
 */
function ws_canvas_ai_drawings_drawn($file, array $context = array())
{
    $drawn = array();
    $catalogue = null;

    foreach ((array) ($file['drawings3d'] ?? array()) as $name => $draft) {
        $result = pg_drawing_3d_kept($draft['id'], $context)->answer->result ?? null;
        $catalogue = $catalogue ?? pg_drawing_3d_catalogue($context)['body'];
        $drawn[$name] = $draft + array('field' => ($result instanceof stdClass) ? pg_drawing_3d_field($draft['id'], 'draft', $result, $catalogue) : null, 'result' => $result);
        $item = (!empty($draft['turning']) && ($drawn[$name]['field'] !== null)) ? ws_canvas_ai_drawing_turning_item($result) : '';

        // The canvas orders it once the drawing stands there.
        if ($item !== '') {
            $drawn[$name]['field']['turn'] = array('item' => $item);
        }

        if (!empty($draft['seconds']) && ($drawn[$name]['field'] !== null)) {
            require_once(PG_FUNCTIONS_DIR . '/includes/workspace/canvas_ai_loop3d.php');
            $drawn[$name]['field']['loop'] = ws_canvas_loop3d_field($draft);
        }
    }

    return $drawn;
}

/**
 * The thing of a cut-out drawing that turns: its first one with a name. Pure.
 *
 * @param stdClass $result the draft's
 * @return string '' for a drawing with a ground
 */
function ws_canvas_ai_drawing_turning_item($result)
{
    if (($result->scene->stage->transparent ?? null) !== true) {
        return '';
    }

    foreach (is_array($result->scene->items ?? null) ? $result->scene->items : array() as $item) {
        if (is_string($item->id ?? null) && ($item->id !== '')) {
            return $item->id;
        }
    }

    return '';
}

/**
 * An add operation that has to do with a 3D drawing, checked: type drawing3d
 * made the step the canvas runs, a text's or a picture's on checked against
 * the drawing's places, a text at a place of its own held off the things of
 * a ground placed in this answer. Pure.
 *
 * @param array   $op     its fields' types already checked
 * @param array   $asked  ws_talk_canvas_asked(), with drawn:
 *                        ws_canvas_ai_drawings_drawn()
 * @param array[] $before the answer's operations before this one, as checked
 * @return array|string the operation, or why not
 */
function ws_canvas_ai_drawing_op($op, $asked, $before)
{
    $drawn = (array) ($asked['drawn'] ?? array());
    $placed = array_values(array_filter((array) $before, function ($one) {
        return ($one['type'] ?? '') === 'drawing3d';
    }));

    if ($op['type'] !== 'drawing3d') {
        return isset($op['on']) ? ws_canvas_ai_drawing_on($op, $asked, $placed) : ws_canvas_ai_drawing_off_things($op, $asked, $placed);
    }

    $name = $op['drawing'] ?? '';

    if (!isset($drawn[$name])) {
        return 'type drawing3d takes drawing, the name draw_3d gave' . ($drawn ? ': ' . implode(', ', array_keys($drawn)) . '.' : '; nothing has been drawn in this answer.');
    }

    if ($drawn[$name]['field'] === null) {
        return $name . ' is not finished: ask for it with draw_3d, from "' . $name . '".';
    }

    if (count($placed) >= WS_CANVAS_AI_DRAWINGS) {
        return 'an answer places at most ' . WS_CANVAS_AI_DRAWINGS . ' 3D drawings.';
    }

    if (!empty($op['cover']) && array_intersect_key($op, array('x' => 1, 'y' => 1, 'w' => 1, 'h' => 1))) {
        return 'cover fills the board: leave x, y, w and h out, or leave cover out.';
    }

    $op['drawing3d'] = $drawn[$name]['field'];
    $op['natural'] = array(max(1, (int) ($drawn[$name]['result']->width ?? 1)), max(1, (int) ($drawn[$name]['result']->height ?? 1)));

    return $op;
}

/**
 * A text or a picture laid on a thing. The drawing is one placed before in
 * this answer (by its name, or the layer's name it was given) or a 3D
 * drawing of the canvas. Pure.
 *
 * @param array   $op
 * @param array   $asked
 * @param array[] $placed the drawings placed before
 * @return array|string
 */
function ws_canvas_ai_drawing_on($op, $asked, $placed)
{
    $on = $op['on'];
    $text = function ($key) use ($on) {
        return is_string($on[$key] ?? null) ? $on[$key] : '';
    };
    $n = $on['n'] ?? 0;

    if (!in_array($op['type'], array('text', 'image', 'photo'), true)) {
        return 'on is for a text or a picture (type text, image or photo).';
    }

    if (!is_array($on) || array_diff_key($on, array('drawing' => 1, 'layer' => 1, 'item' => 1, 'n' => 1)) || (($text('drawing') === '') === ($text('layer') === '')) || ($text('item') === '') || !is_int($n) || ($n < 0)) {
        return 'on is {"drawing": "d1", "item": "the thing\'s id"}, for a drawing already on the canvas with "layer" in place of "drawing"; "n" (from 0) picks one of several places.';
    }

    if (isset($op['x']) || isset($op['y']) || isset($op['w']) || isset($op['h'])) {
        return 'on takes the place of x, y, w and h: the thing sets them.';
    }

    $name = $text('drawing');
    $ids = ($name === '') ? ws_talk_canvas_layer_ids($asked, $text('layer')) : array();
    $target = array();

    foreach ($placed as $one) {
        if (($one['drawing'] === $name) || (!$ids && ($name === '') && (($one['name'] ?? '') === $text('layer')))) {
            $target = array('id' => $one['drawing3d']['id']);
            $items = $one['drawing3d']['items'];
        }
    }

    if (!$target && ($name !== '')) {
        return $name . ' is not on the canvas: add it with type drawing3d before what is laid on it.';
    }

    if (!$target) {
        if (count($ids) !== 1 || !isset($asked['drawings'][$ids[0]])) {
            return 'the layer "' . $text('layer') . '" is no 3D drawing whose places are known.';
        }

        $target = array('layer' => $ids[0]);
        $items = $asked['drawings'][$ids[0]]['items'];
    }

    $items = json_decode((string) json_encode($items), true);
    $places = $items[$text('item')]['write'] ?? null;

    if (!is_array($places) || !isset($places[$n])) {
        $with = array_keys(array_filter((array) $items, function ($item) {
            return !empty($item['write']);
        }));

        return 'words have no place' . ((is_array($places) && $places) ? ' ' . $n : '') . ' on "' . mb_substr($text('item'), 0, 80) . '" in that drawing' . ($with ? '; they have on ' . implode(', ', $with) . '.' : '; none of its things has one: draw it with "blank": true on the thing.');
    }

    $op['on'] = $target + array('item' => $text('item'), 'n' => $n);

    return $op;
}

/**
 * A text at a place of its own, unless most of it would stand on a thing of
 * a ground this answer placed while a side of that ground is free: then the
 * free room. Its box is reckoned from its letters. Pure.
 *
 * @param array   $op
 * @param array   $asked
 * @param array[] $placed
 * @return array|string
 */
function ws_canvas_ai_drawing_off_things($op, $asked, $placed)
{
    $board = $asked['size'] ?? null;
    $under = $placed ? end($placed) : array();

    if (($op['type'] !== 'text') || !isset($op['x'], $op['y'], $op['size']) || !$board || empty($under['cover']) || ($op['size'] <= 0)) {
        return $op;
    }

    $places = json_decode((string) json_encode($under['drawing3d']));
    $room = ws_canvas_ai_drawing_room($places, $board);
    $wide = max(array_map('mb_strlen', explode("\n", $op['text']))) * $op['size'] * 0.5;
    $lines = substr_count($op['text'], "\n") + 1;

    if (isset($op['w']) && ($op['w'] > 0) && ($wide > $op['w'])) {
        $lines = (int) ceil($wide / $op['w']) * $lines;
        $wide = $op['w'];
    }

    $high = $lines * $op['size'] * 1.25;

    foreach (($room && ($wide > 0)) ? (array) ($places->items ?? array()) : array() as $id => $item) {
        $box = $item->box ?? null;

        if (!is_array($box) || (count(array_filter($box, 'is_numeric')) !== 4)) {
            continue;
        }

        $w = min($op['x'] + $wide, $board['x'] + $board['w'] * $box[2] / 100) - max($op['x'], $board['x'] + $board['w'] * $box[0] / 100);
        $h = min($op['y'] + $high, $board['y'] + $board['h'] * $box[3] / 100) - max($op['y'], $board['y'] + $board['h'] * $box[1] / 100);

        if (($w > 0) && ($h > 0) && ($w * $h > 0.5 * $wide * $high)) {
            return 'the text would stand on "' . $id . '" of ' . $under['drawing'] . '. The free room is x ' . $room['x'] . ', y ' . $room['y'] . ', w ' . $room['w'] . ', h ' . $room['h'] . '; words that belong on the thing take on.';
        }
    }

    return $op;
}

/**
 * The server's own change of a canvas's open scene: each layer on a thing of
 * a 3D drawing follows its place (pg_drawing_3d_keep_words(), as the
 * editor's M.attachKeep() does). While 3D is not offered, or where this
 * server has no letters of a text's face, it is carried.
 *
 * @param array[]       $was    the layers before
 * @param array[]       $layers the layers after
 * @param callable|null $layout a text layer => w, h or null
 * @return array[]
 */
function ws_canvas_drawing_words_keep($was, $layers, $layout = null)
{
    return pg_drawing_3d_keep_words($was, $layers, $layout ?? ws_canvas_drawing_layout());
}

/**
 * How this server lays a text out: its width and height by the server's
 * letters, null while 3D is not offered or without letters of its face.
 *
 * @return callable a text layer => w, h or null
 */
function ws_canvas_drawing_layout()
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/picture_server_draw.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/image_draw.php');

    $can = pg_drawing_3d_offered() ? pg_image_draw_can() : null;

    return function ($layer) use ($can) {
        return ($can !== null) ? pg_picture_tr_server_layout($layer, $can) : null;
    };
}
