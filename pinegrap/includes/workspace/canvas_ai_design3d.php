<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - 3D drawings on a canvas an assistant draws or changes in a
 * talk or a channel (canvas_ai.php): draw_canvas lays a draft of draw_3d
 * under its svg, edit_canvas adds one (type drawing3d), lays a text or a
 * picture on one of its things (on) and draws a layer again (redraw). The
 * two tools, their limits and their refusals are those of the open canvas
 * (canvas_ai_drawing3d.php); there the browser reads a drawing's pixels,
 * here the site keeps them as files beside the canvas.
 *
 * While an edit is checked a drawing's layer has the address
 * "drawing3d:<draft>"; its pixels are read once every operation is accepted
 * (ws_canvas_design3d_pixels()) and kept as files once the canvas still has
 * the version they were made for (ws_canvas_design3d_files()).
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

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assistant_windows.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/canvas_files.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/canvas_ai.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/canvas_ai_drawing3d.php');

// The things of a drawing an outline names, the bytes the 3D drawings of one
// canvas may take (DRAWING3D_ROOM of pg_image_editor_drawing3d.js), and the
// seconds an edit waits for the full sizes.
if (!defined('WS_CANVAS_DESIGN3D_THINGS')) {
    define('WS_CANVAS_DESIGN3D_THINGS', 12);
}

if (!defined('WS_CANVAS_DESIGN3D_ROOM')) {
    define('WS_CANVAS_DESIGN3D_ROOM', 307200);
}

if (!defined('WS_CANVAS_DESIGN3D_WAIT')) {
    define('WS_CANVAS_DESIGN3D_WAIT', 15);
}

// ── What is told of a drawing on a canvas ────────────────────────────────────

/**
 * A drawing as an outline tells it: its things with their boxes and how many
 * places for words each has, and its sides free enough for words; never its
 * recipe. Pure.
 *
 * @param mixed $field the layer's drawing3d, or items and free alone
 * @param bool  $plain whether the drawing can be shown moving
 *                     (pg_drawing_3d_loop_plain())
 * @return array things (list of id, box, words), more (things not named),
 *               free (side => percent), loop (awaited, on the canvas, or
 *               made: finished and not shown there), places_are
 */
function ws_canvas_design3d_told($field, $plain = true)
{
    $field = json_decode((string) json_encode($field), true);
    $things = array();
    $more = 0;

    foreach (is_array($field['items'] ?? null) ? $field['items'] : array() as $id => $item) {
        $box = $item['box'] ?? null;

        if (!is_array($box) || (count(array_filter($box, 'is_numeric')) !== 4)) {
            continue;
        }

        if (count($things) >= WS_CANVAS_DESIGN3D_THINGS) {
            $more++;
            continue;
        }

        $places = is_array($item['write'] ?? null) ? count($item['write']) : 0;
        $things[] = array('id' => mb_substr((string) $id, 0, 80), 'box' => array_map(function ($n) {
            return (int) round($n);
        }, array_values($box))) + ($places ? array('words' => $places) : array());
    }

    $free = array_map('intval', array_filter(is_array($field['free'] ?? null) ? $field['free'] : array(), function ($share) {
        return is_numeric($share) && ($share >= WS_CANVAS_AI_ROOM);
    }));

    $loop = $field['loop'] ?? null;

    // Of a loop: still to come, playing on the canvas, or made and not shown
    // there. The open canvas tells the word itself.
    if (is_array($loop)) {
        $made = is_array($loop['made'] ?? null) ? $loop['made'] : array();
        $shown = $plain && (empty($made['clear']) || !empty($made['film']));
        $loop = (($loop['of'] ?? '') !== ($field['id'] ?? null)) ? null : (isset($loop['want']) ? 'awaited' : (isset($loop['made']) ? ($shown ? 'on the canvas' : 'made') : null));
    }

    return array('things' => $things) + ($more ? array('more' => $more) : array()) + ($free ? array('free' => $free) : array()) + (is_string($loop) ? array('loop' => $loop) : array())
        + array('places_are' => 'percent of the picture');
}

/**
 * The same as a part of a layer's line in the open canvas's outline. Pure.
 *
 * @param mixed $field
 * @return string
 */
function ws_canvas_design3d_line($field)
{
    $told = ws_canvas_design3d_told($field);
    $parts = array_map(function ($thing) {
        return preg_replace('/\s+/u', ' ', $thing['id']) . ' ' . implode(',', $thing['box']) . (isset($thing['words']) ? ' (words: ' . $thing['words'] . ')' : '');
    }, $told['things']);

    if (isset($told['more'])) {
        $parts[] = $told['more'] . ' more';
    }

    foreach ($told['free'] ?? array() as $side => $share) {
        $parts[] = 'free ' . $side . ' ' . $share . ' %';
    }

    if (isset($told['loop'])) {
        $parts[] = 'loop ' . $told['loop'];
    }

    return implode('; ', $parts);
}

// ── The canvas a draft is drawn for ──────────────────────────────────────────

/**
 * A drawing's recipe with what a person changed by hand and was not drawn
 * yet in it (drawing3dWanted() of pg_image_editor_drawing3dhand.js). Pure.
 *
 * @param mixed $field the layer's drawing3d as an array: scene, change
 * @return stdClass|null null without a recipe
 */
function ws_canvas_design3d_wanted($field)
{
    $scene = is_string($field['scene'] ?? null) ? json_decode($field['scene']) : null;
    $change = is_string($field['change'] ?? null) ? json_decode($field['change']) : null;

    if (!($scene instanceof stdClass) || !($change instanceof stdClass)) {
        return ($scene instanceof stdClass) ? $scene : null;
    }

    $items = (($change->items ?? null) instanceof stdClass) ? $change->items : new stdClass();
    $kept = array();

    foreach (is_array($scene->items ?? null) ? $scene->items : array() as $item) {
        $id = is_string($item->id ?? null) ? $item->id : '';
        $new = $items->{$id} ?? null;

        if (($item instanceof stdClass) && !(($id !== '') && property_exists($items, $id) && ($new === null))) {
            $kept[] = ($new instanceof stdClass) ? (object) (get_object_vars($new) + get_object_vars($item)) : $item;
        }
    }

    $wanted = (object) (get_object_vars($change) + get_object_vars($scene));
    $wanted->items = $kept;

    return $wanted;
}

/**
 * What a layer's drawing is now, for redraw to know a draft that was made
 * from it. Pure.
 *
 * @param mixed $field the layer's drawing3d as an array
 * @return string
 */
function ws_canvas_design3d_sum($field)
{
    return sha1((string) ($field['scene'] ?? '') . "\n" . (string) ($field['change'] ?? ''));
}

/**
 * A canvas as the functions of the open canvas read the one a line came from
 * (ws_talk_canvas_asked()): its open scene's layers, its board and its 3D
 * drawings. Pure.
 *
 * @param array $doc decoded as arrays
 * @return array layers (id => name), size, drawings (layer id => scene,
 *               items, free, beside, sum)
 */
function ws_canvas_design3d_asked($doc)
{
    $asked = array('layers' => array(), 'drawings' => array(), 'size' => array('x' => 0, 'y' => 0, 'w' => (int) ($doc['artboard']['width'] ?? 0), 'h' => (int) ($doc['artboard']['height'] ?? 0)));

    foreach ((array) ($doc['layers'] ?? array()) as $layer) {
        $id = (string) ($layer['id'] ?? '');
        $asked['layers'][$id] = (string) ($layer['name'] ?? '');
        $scene = ws_canvas_design3d_is($layer) ? ws_canvas_design3d_wanted($layer['drawing3d']) : null;

        if ($scene !== null) {
            // The movements chosen by hand are part of what a change starts from.
            if (!empty($layer['drawing3d']['loop']['move'])) {
                require_once(PG_FUNCTIONS_DIR . '/includes/fn/drawing_3d_loop.php');
                $scene = pg_drawing_3d_loop_scene((object) array('scene' => json_encode($scene), 'loop' => (object) array('move' => (object) $layer['drawing3d']['loop']['move'])));
            }

            $asked['drawings'][$id] = array('scene' => json_encode($scene, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), 'sum' => ws_canvas_design3d_sum($layer['drawing3d']));

            foreach (array('items', 'free', 'beside') as $part) {
                $asked['drawings'][$id][$part] = is_array($layer['drawing3d'][$part] ?? null) ? $layer['drawing3d'][$part] : array();
            }
        }
    }

    return $asked;
}

/**
 * Whether a layer is a 3D drawing, whole or cropped. Pure.
 *
 * @param mixed $layer
 * @return bool
 */
function ws_canvas_design3d_is($layer)
{
    return is_array($layer) && in_array($layer['type'] ?? '', array('image', 'frame'), true) && !empty($layer['src']) && is_string($layer['drawing3d']['scene'] ?? null);
}

/**
 * The canvas read_3d_guide and draw_3d work for, on a request of a talk or
 * a channel: the one message_id names, none for a drawing under a new one or
 * under a picture of the Studio (pg_picture_drawing_3d_tools()).
 *
 * @param array $row        the request
 * @param int   $message_id 0 for none
 * @param array $context    app: the application that writes, Pinegrap AI's
 *                          without it; design: reads the document instead
 *                          (function (row, message_id))
 * @return array ws_canvas_design3d_asked()'s, empty for a new canvas; or
 *               error, code, field
 */
function ws_canvas_design3d_place($row, $message_id, array $context)
{
    $read = $context['design'] ?? function ($row, $message_id) use ($context) {
        $asker = ((int) ($row['requested_by'] ?? 0) > 0) ? ws_ai_viewer((int) $row['requested_by']) : null;
        $window = $asker ? ws_assistant_window_of($row) : '';

        if ($window === 'studio') {
            return pg_design_ai_tools_allowed($row, $asker) ? array() : null;
        }

        if (!in_array($window, array('talk', 'canvas', 'channel'), true) || !ws_canvas_ai_offered($row, $asker, $context['app'] ?? null)) {
            return null;
        }

        return ($message_id > 0) ? ws_canvas_ai_target(ws_ai_request_channel($row, $asker), $message_id) : array();
    };
    $target = call_user_func($read, $row, (int) $message_id);

    if ($target === null) {
        return array('error' => 'A 3D drawing is made for a canvas of a talk or a channel the person who asked may write in. None can be made for this request.', 'code' => 'not_canvas');
    }

    if (isset($target['error'])) {
        return $target + array('code' => 'missing', 'field' => 'message_id');
    }

    return isset($target['doc']) ? ws_canvas_design3d_asked($target['doc']) : array();
}

/**
 * The board of a new canvas under a drawing: the recipe's size, or its
 * picture's shape where the recipe names one of the service's. Pure.
 *
 * @param mixed $result the draft's
 * @return array x, y, w, h
 */
function ws_canvas_design3d_board($result)
{
    $size = $result->scene->size ?? null;
    $given = is_array($size) && (count($size) === 2) && (count(array_filter($size, 'is_numeric')) === 2) && (min($size) >= 16) && (max($size) <= 8000);
    $size = $given ? $size : ws_canvas_ai_drawing_size(array('w' => max(1, (int) ($result->width ?? 1)), 'h' => max(1, (int) ($result->height ?? 1))));

    return array('x' => 0, 'y' => 0, 'w' => (int) round($size[0]), 'h' => (int) round($size[1]));
}

/**
 * Notes which state of a canvas's layer a draft was made from.
 *
 * @param int    $request_id
 * @param string $name d1, d2 …
 * @param string $sum  ws_canvas_design3d_sum()
 * @return void
 */
function ws_canvas_design3d_made_from($request_id, $name, $sum)
{
    ws_talk_work_file_change((int) $request_id, function ($file) use ($name, $sum) {
        if (isset($file['drawings3d'][$name])) {
            $file['drawings3d'][$name]['sum'] = $sum;
        }

        return $file;
    });
}

// ── The tools ────────────────────────────────────────────────────────────────

/**
 * A text of the open canvas's tools said for a canvas of a talk or a
 * channel. Pure.
 *
 * @param string $text
 * @return string
 */
function ws_canvas_design3d_said($text)
{
    return strtr((string) $text, array(
        'for the open canvas' => 'for a canvas',
        'change_canvas'       => 'edit_canvas',
        'type image or photo' => 'type picture or photo',
        'type text, image or photo' => 'type text, picture or photo',
        'To put a new drawing in the place of one on the canvas, remove that layer and add the new one at its place. ' => '',
    ));
}

/**
 * How a drawing gets onto a new canvas and how one is changed: told after
 * draw_3d's description. Pure.
 *
 * @return string
 */
function ws_canvas_design3d_text()
{
    return ' On a new canvas: draw_canvas with drawing, the canvas then takes the drawing\'s shape and its answer\'s board is the size to draw the svg at; what stands on a thing goes into its operations.'
        . ' To change a drawing of a canvas ("make the box green"): read_3d_guide with message_id and layer, draw_3d with message_id, from that layer and a small change, then edit_canvas with {"op":"redraw","layer":"l0","drawing":"d1"}: its place, the words on its things and what a person set by hand stay.';
}

/**
 * The tools of a request that draws canvases, with 3D: the two tools where
 * the open canvas did not bring them, message_id on both, drawing and
 * operations on draw_canvas. As they were while 3D is not offered.
 *
 * @param array[]  $tools
 * @param callable $tool ws_ai_tools()'s maker
 * @param array[]|null $drawing ws_canvas_ai_drawing_tools()'s
 * @return array[]
 */
function ws_canvas_design3d_tools($tools, $tool, $drawing = null)
{
    $drawing = $drawing ?? ws_canvas_ai_drawing_tools($tool);

    if (!$drawing) {
        return $tools;
    }

    if (!in_array('draw_3d', array_column(array_column($tools, 'function'), 'name'), true)) {
        foreach ($drawing as $one) {
            $one['function']['description'] = ws_canvas_design3d_said($one['function']['description']) . (($one['function']['name'] === 'draw_3d') ? ws_canvas_design3d_text() : '');
            $tools[] = $one;
        }
    }

    foreach ($tools as $i => $one) {
        $name = $one['function']['name'] ?? '';
        $more = array();

        if (in_array($name, ws_canvas_ai_drawing_tool_names(), true)) {
            $more['message_id'] = array('type' => 'integer', 'description' => ($name === 'draw_3d')
                ? 'The canvas message the drawing goes on or is changed in: ground then takes its board\'s shape and from may name its layer. Left out for a new canvas.'
                : 'With layer: the canvas message the layer is in.');
        } elseif ($name === 'draw_canvas') {
            $more['drawing'] = array('type' => 'string', 'description' => 'A draft of draw_3d (d1) as the ground: the canvas takes its shape. Give the svg no ground of its own, only the words and shapes over the drawing; layers is then words when left out, and svg may be left out.');
            $more['operations'] = array('type' => 'string', 'description' => 'With drawing: a JSON list of edit_canvas operations made on the new canvas at once, such as [{"op":"add","type":"text","text":"-20 %","on":{"drawing":"d1","item":"tag"}}].');
        }

        foreach ($more as $key => $about) {
            $tools[$i]['function']['parameters']['properties']->{$key} = $about;
        }
    }

    return $tools;
}

/**
 * What the brief of a request of a talk says of 3D to Claude: that it can be
 * drawn and where its guide is, whose note tells the rest.
 *
 * @param int   $request_id
 * @param array $context pg_drawing_3d_call()'s
 * @return string[] none while 3D is not offered
 */
function ws_canvas_design3d_brief($request_id, array $context = array())
{
    $told = ws_canvas_ai_drawing_brief($request_id, array(), $context);

    return (!$told || (ws_canvas_ai_drawing_closed($context) !== '')) ? $told : array(ws_canvas_ai_drawing_routed(
        'A cover, a scene or a thing with the look of a 3D render can be drawn for a design of this talk: read_3d_guide first, its note tells how it is drawn and laid on the canvas.', $request_id));
}

/**
 * How Claude draws in 3D for a design of its talk: the two tools' own
 * descriptions with the routes in place of the tools.
 *
 * @param int        $request_id
 * @param array|null $tools   ws_canvas_ai_drawing_tools()'s name => description
 * @param array      $context pg_drawing_3d_call()'s
 * @return string
 */
function ws_canvas_design3d_how($request_id, $tools = null, array $context = array())
{
    $tools = $tools ?? array_column(ws_canvas_ai_drawing_tools(function ($name, $description) {
        return array($name, $description);
    }), 1, 0);

    foreach ($tools as $name => $description) {
        $tools[$name] = ws_canvas_design3d_said($description) . (($name === 'draw_3d') ? ws_canvas_design3d_text() : '');
    }

    return implode("\n", ws_canvas_ai_drawing_brief($request_id, $tools, $context));
}

// ── Operations ───────────────────────────────────────────────────────────────

/**
 * What an edit knows of 3D: the drafts of this answer and how many it has
 * placed; null when no operation has to do with a drawing.
 *
 * @param int   $request_id
 * @param array $operations
 * @param array $context
 * @return array|null drawn (ws_canvas_ai_drawings_drawn()), placed, layout
 */
function ws_canvas_design3d_known($request_id, $operations, array $context = array())
{
    $file = ws_talk_work_file((int) $request_id);
    $called = array_filter((array) $operations, function ($op) {
        return is_array($op) && ((($op['op'] ?? '') === 'redraw') || (($op['type'] ?? '') === 'drawing3d') || array_key_exists('on', $op));
    });

    if (!$called && empty($file['drawings3d'])) {
        return null;
    }

    return array('drawn' => ws_canvas_ai_drawings_drawn($file, $context), 'placed' => (int) ($file['placed3d'] ?? 0), 'layout' => ws_canvas_drawing_layout());
}

/**
 * Counts drawings placed in an answer, under its file's lock: calls sent at
 * once are each checked before the other is counted.
 *
 * @param int $request_id
 * @param int $n negative to take back what was not kept
 * @return string '' when they were counted, else why not
 */
function ws_canvas_design3d_placed($request_id, $n)
{
    $over = false;

    $written = ($n === 0) || ws_talk_work_file_change((int) $request_id, function ($file) use ($n, &$over) {
        $placed = (int) ($file['placed3d'] ?? 0) + $n;
        $over = ($n > 0) && ($placed > WS_CANVAS_AI_DRAWINGS);

        return $over ? $file : array('placed3d' => max(0, $placed)) + $file;
    });

    return $over ? 'An answer places at most ' . WS_CANVAS_AI_DRAWINGS . ' 3D drawings. Nothing was changed.' : ($written ? '' : 'The drawing could not be kept for this answer. Nothing was changed.');
}

/**
 * How many operations put a drawing on the canvas. Pure.
 *
 * @param mixed $operations
 * @return int
 */
function ws_canvas_design3d_count($operations)
{
    return count(array_filter((array) $operations, function ($op) {
        return is_array($op) && ((($op['op'] ?? '') === 'redraw') || ((($op['op'] ?? '') === 'add') && (($op['type'] ?? '') === 'drawing3d')));
    }));
}

/**
 * The drafts of this answer that stand on a canvas, known by their recipe:
 * the full size laid in since has another id. One over the whole board comes
 * last. Pure.
 *
 * @param array $doc
 * @param array $drawn
 * @return array[] type, drawing, drawing3d, layer, cover
 */
function ws_canvas_design3d_standing($doc, $drawn)
{
    $board = (array) ($doc['artboard'] ?? array());
    $lists = array(array(), array());

    foreach ((array) ($doc['layers'] ?? array()) as $layer) {
        foreach (ws_canvas_design3d_is($layer) ? $drawn : array() as $name => $one) {
            if (($one['field']['scene'] ?? null) === $layer['drawing3d']['scene']) {
                $cover = ws_canvas_design3d_fills($layer, $board);
                $lists[$cover ? 1 : 0][] = array('type' => 'drawing3d', 'drawing' => $name, 'drawing3d' => $layer['drawing3d'], 'layer' => (string) $layer['id'], 'cover' => $cover);
            }
        }
    }

    return array_merge($lists[0], $lists[1]);
}

/**
 * Whether a layer hides the board: a picture or a filled shape as large as it
 * (fillsBoard() of pg_image_editor_drawing3d.js). Pure.
 *
 * @param array $layer
 * @param array $board width, height
 * @return bool
 */
function ws_canvas_design3d_fills($layer, $board)
{
    return empty($layer['hidden']) && empty($layer['rot']) && !in_array($layer['type'] ?? '', array('text', 'svg'), true) && (($layer['fill'] ?? '') !== 'none')
        && ($layer['x'] <= 1) && ($layer['y'] <= 1) && ($layer['x'] + $layer['w'] >= $board['width'] - 1) && ($layer['y'] + $layer['h'] >= $board['height'] - 1);
}

/**
 * One operation of an edit, its 3D part (ws_canvas_edit_apply()): an add of
 * type drawing3d and a redraw are made here; a text's or a picture's on is
 * checked and taken off, for ws_canvas_design3d_lay() once the layer is
 * there. Pure.
 *
 * @param array   $doc     decoded as arrays
 * @param mixed   $op
 * @param array[] $before  the edit's operations before this one
 * @param array   $drawings ws_canvas_design3d_known()
 * @return array|string doc, or op and on (null for none); or the refusal, a
 *                      code of ws_canvas_edit_error_text() or say:<its words>
 */
function ws_canvas_design3d_step($doc, $op, $before, $drawings)
{
    $kind = is_array($op) ? ($op['op'] ?? '') : '';
    $type = $op['type'] ?? 'svg';

    if (($kind !== 'redraw') && (($kind !== 'add') || !is_string($type))) {
        return array('op' => $op, 'on' => null);
    }

    $standing = ws_canvas_design3d_standing($doc, $drawings['drawn']);
    $asked = ws_canvas_design3d_asked($doc) + array('drawn' => $drawings['drawn']);

    if (($kind === 'redraw') || ($type === 'drawing3d')) {
        // Those placed by earlier calls and by the operations before.
        $placed = array_fill(0, $drawings['placed'] + ws_canvas_design3d_count($before), array('type' => 'drawing3d', 'drawing' => null));
        $made = ws_canvas_ai_drawing_op(array('type' => 'drawing3d', 'drawing' => is_string($op['drawing'] ?? null) ? $op['drawing'] : '') + $op, $asked, $placed);

        if (is_string($made)) {
            return 'say:' . (($kind === 'redraw') ? str_replace('type drawing3d takes', 'redraw takes layer and', $made) : $made);
        }

        return ($kind === 'redraw') ? ws_canvas_design3d_redraw($doc, $op, $drawings['drawn'][$op['drawing']]) : ws_canvas_design3d_add($doc, $made);
    }

    if (!in_array($type, array('text', 'picture', 'photo'), true) && !array_key_exists('on', $op)) {
        return array('op' => $op, 'on' => null);
    }

    // A value of the wrong kind is refused with the add itself.
    if (!array_key_exists('on', $op) && (!is_string($op['text'] ?? '') || array_filter(array_intersect_key($op, array('x' => 1, 'y' => 1, 'w' => 1, 'size' => 1)), function ($value) {
        return !is_int($value) && !is_float($value);
    }))) {
        return array('op' => $op, 'on' => null);
    }

    // The same words for both canvases; a picture is an image there.
    $made = ws_canvas_ai_drawing_op(array('type' => ($type === 'picture') ? 'image' : $type) + $op + array('text' => ''), $asked, $standing);

    if (is_string($made)) {
        return 'say:' . ws_canvas_design3d_said($made);
    }

    $on = $made['on'] ?? null;

    foreach (($on && isset($on['id'])) ? $standing : array() as $one) {
        $on['layer'] = ($one['drawing3d']['id'] === $on['id']) ? $one['layer'] : ($on['layer'] ?? '');
    }

    unset($op['on']);

    return array('op' => $op, 'on' => $on);
}

/**
 * A drawing's field on a canvas: a draft that waits for its full size. Pure.
 *
 * @param array $field pg_drawing_3d_field()'s
 * @return array decoded as arrays
 */
function ws_canvas_design3d_field($field)
{
    return array('want' => pg_drawing_3d_id(pg_drawing_3d_body('final', $field['scene']))) + (array) json_decode((string) json_encode($field), true);
}

/**
 * Whether a canvas has room for one more drawing's field, in every scene
 * together (drawing3dFits() of the editor). Pure.
 *
 * @param array  $doc
 * @param array  $field
 * @param string $but a layer of the open scene left out
 * @return bool
 */
function ws_canvas_design3d_fits($doc, $field, $but = '')
{
    $weight = function ($field) {
        return strlen((string) json_encode($field, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
    };
    $sum = $weight($field);

    foreach (array_merge(array($doc), array_values((array) ($doc['scenes'] ?? array()))) as $n => $scene) {
        foreach ((array) ($scene['layers'] ?? array()) as $layer) {
            $sum += (ws_canvas_design3d_is($layer) && (($n > 0) || ((string) $layer['id'] !== $but))) ? $weight($layer['drawing3d']) : 0;
        }
    }

    return $sum <= WS_CANVAS_DESIGN3D_ROOM;
}

/**
 * The refusal of a drawing past that room. Pure.
 *
 * @return string
 */
function ws_canvas_design3d_full()
{
    return 'say:this canvas holds as many 3D drawings as it can keep: take one away first.';
}

/**
 * An add of type drawing3d (assistAdd() of the editor): over the whole board
 * beneath what does not hide it, or a cut-out in the box asked for, its own
 * shape kept. Pure.
 *
 * @param array $doc
 * @param array $op  ws_canvas_ai_drawing_op()'s: drawing3d, natural
 * @return array|string doc, or the refusal
 */
function ws_canvas_design3d_add($doc, $op)
{
    $unknown = array_diff_key($op, array_flip(array('op', 'type', 'drawing', 'drawing3d', 'natural', 'cover', 'x', 'y', 'w', 'h', 'rot', 'name', 'lock')));

    if ($unknown) {
        return 'field:' . key($unknown);
    }

    // The place is checked on a box of its own before it is reckoned with.
    if (ws_canvas_box_apply(array(), $op) === null) {
        return 'box';
    }

    $board = array('w' => max(1, (int) ($doc['artboard']['width'] ?? 1)), 'h' => max(1, (int) ($doc['artboard']['height'] ?? 1)));
    list($nw, $nh) = $op['natural'];
    $cover = !empty($op['cover']);
    $k = $cover ? max($board['w'] / $nw, $board['h'] / $nh) : min(1, 0.4 * $board['w'] / $nw, 0.4 * $board['h'] / $nh);

    if (!$cover && (isset($op['w']) || isset($op['h']))) {
        $k = min(isset($op['w']) ? $op['w'] / $nw : INF, isset($op['h']) ? $op['h'] / $nh : INF);
    }

    $box = array('w' => $nw * $k, 'h' => $nh * $k);

    // A picture's sides are whole pixels: a ground of the board's shape is as
    // large as the board.
    foreach ($cover ? array('w', 'h') : array() as $side) {
        $box[$side] = (abs($box[$side] - $board[$side]) < 0.01 * $board[$side]) ? $board[$side] : $box[$side];
    }

    $names = (array) ($op['drawing3d']['name'] ?? array());
    $name = (string) ($names[defined('SOFTWARE_LANGUAGE') ? SOFTWARE_LANGUAGE : 'en'] ?? $names['en'] ?? reset($names));
    $layer = array_map('pg_drawing_3d_hundredth', array('x' => $op['x'] ?? ($board['w'] - $box['w']) / 2, 'y' => $op['y'] ?? ($board['h'] - $box['h']) / 2) + $box)
        + array('type' => 'image', 'src' => 'drawing3d:' . $op['drawing3d']['id'], 'rot' => $op['rot'] ?? 0, 'opacity' => 1, 'drawing3d' => ws_canvas_design3d_field($op['drawing3d']))
        + (($name !== '') ? array('fileName' => $name, 'alt' => $name) : array());
    $layer = ws_canvas_edit_named(array('id' => ws_canvas_new_layer_id($doc)) + $layer, $doc, $op);

    if (!is_array($layer) || !ws_canvas_design3d_fits($doc, $layer['drawing3d'])) {
        return is_array($layer) ? ws_canvas_design3d_full() : $layer;
    }

    $at = $cover ? 0 : count($doc['layers']);

    while ($cover && isset($doc['layers'][$at]) && ws_canvas_design3d_fills($doc['layers'][$at], $doc['artboard'])) {
        $at++;
    }

    array_splice($doc['layers'], $at, 0, array($layer));

    return array('doc' => $doc);
}

/**
 * redraw: a draft made from the layer's drawing in its place. The layer keeps
 * its box, looks and name; the words on its things follow with the
 * operation's end (ws_canvas_attach_keep()). Of a loop made of the old
 * drawing the movements stay and its clip goes; the views of a turning
 * object stay while the thing looks as it did. Pure.
 *
 * @param array $doc
 * @param array $op
 * @param array $drawn ws_canvas_ai_drawings_drawn()'s, finished
 * @return array|string doc, or the refusal
 */
function ws_canvas_design3d_redraw($doc, $op, $drawn)
{
    $unknown = array_diff_key($op, array('op' => 1, 'layer' => 1, 'drawing' => 1));
    $at = ws_canvas_layer_index($doc, $op['layer'] ?? null);
    $layer = $doc['layers'][$at] ?? array();

    if ($unknown || ($at < 0) || !empty($layer['locked'])) {
        return $unknown ? 'field:' . key($unknown) : (($at < 0) ? 'layer' : 'locked');
    }

    if (!ws_canvas_design3d_is($layer)) {
        return 'say:the layer "' . mb_substr($op['layer'], 0, 80) . '" is no 3D drawing: redraw takes one of those.';
    }

    $was = $layer['drawing3d'];

    if (($drawn['sum'] ?? '') !== ws_canvas_design3d_sum($was)) {
        return 'say:' . $op['drawing'] . ' was not made from this drawing as it is now, so what a person changed in it would be lost. Draw it with draw_3d: message_id, from "' . $layer['id'] . '" and only the change.';
    }

    $size = $drawn['field']['size'] ?? null;
    $old = $was['size'] ?? null;

    if (is_array($size) && is_array($old) && (count($old) === 2) && (min($old) > 0) && (abs($size[0] * $old[1] / ($size[1] * $old[0]) - 1) > 0.02)) {
        return 'say:' . $op['drawing'] . ' has another shape than the drawing it replaces: leave size out of the change.';
    }

    $field = ws_canvas_design3d_field($drawn['field']);

    if (is_array($was['loop'] ?? null)) {
        $field['loop'] = (array) ($field['loop'] ?? array()) + array_intersect_key($was['loop'], array('move' => 1, 'seconds' => 1));
    }

    if (is_string($was['turn']['item'] ?? null)) {
        $turn = ws_canvas_design3d_turning($was, $field);
        $field += ($turn !== null) ? array('turn' => $turn) : array();
    }

    if (!ws_canvas_design3d_fits($doc, $field, (string) $layer['id'])) {
        return ws_canvas_design3d_full();
    }

    unset($layer['fileId']);
    $doc['layers'][$at] = array('src' => 'drawing3d:' . $drawn['field']['id'], 'drawing3d' => $field) + $layer;
    $doc['layers'] = array_values(array_filter($doc['layers'], function ($one) use ($layer) {
        return ($one['loop3d'] ?? null) !== $layer['id'];
    }));

    return array('doc' => $doc);
}

/**
 * The turning object of a drawing drawn again: its views while its thing has
 * the same shape and colours, without them (the canvas asks for new ones)
 * where it looks different, none where the thing is gone. Pure.
 *
 * @param array $was
 * @param array $field
 * @return array|null
 */
function ws_canvas_design3d_turning($was, $field)
{
    $item = $was['turn']['item'];
    $look = function ($scene) use ($item) {
        foreach ((array) (json_decode((string) $scene, true)['items'] ?? array()) as $one) {
            if (($one['id'] ?? null) === $item) {
                return array_diff_key($one, array('at' => 1, 'turn' => 1, 'move' => 1));
            }
        }

        return null;
    };
    $new = $look($field['scene']);

    return ($new === null) ? null : (($new == $look($was['scene'])) ? $was['turn'] : array('item' => $item));
}

/**
 * The layer an add has just made, laid on a thing (assistOn() of the
 * editor): fitted there, a text in the ink that reads on it unless a colour
 * was asked for. Pure but for the layout.
 *
 * @param array    $doc
 * @param array    $on     layer, item, n
 * @param array    $op     the add
 * @param callable $layout ws_canvas_drawing_layout()
 * @return array|string the document, or the refusal
 */
function ws_canvas_design3d_lay($doc, $on, $op, $layout)
{
    $last = count($doc['layers']) - 1;
    $at = ws_canvas_layer_index($doc, $on['layer']);
    $place = ($at >= 0) ? pg_drawing_3d_place($doc['layers'][$at], $on['item'], $on['n']) : null;
    $layer = $doc['layers'][$last];

    if (!$place) {
        return 'say:the place for words on "' . $on['item'] . '" is cut away by the drawing\'s crop.';
    }

    $layer['att'] = $on['layer'];
    $layer['on'] = array('layer' => $on['layer'], 'item' => $on['item'], 'n' => $on['n'], 'fit' => true);

    if ($layer['type'] === 'text') {
        $layer['bg'] = array_key_exists('bg', $op) ? $layer['bg'] : '';
        $layer['align'] = array_key_exists('align', $op) ? $layer['align'] : 'center';
        $layer['color'] = (!array_key_exists('color', $op) && (preg_match('/\A#[0-9a-f]{6}\z/i', $place['ink']) === 1)) ? $place['ink'] : $layer['color'];
        $layer['on'] += array_key_exists('size', $op) ? array('size' => $op['size']) : array();
    }

    // Where this server has no letters of the face, by the estimate every
    // text of an agent stands by until a browser draws it.
    $laid = pg_drawing_3d_lay($layer, $place, function ($text) use ($layout) {
        return ($layout ? call_user_func($layout, $text) : null) ?: ws_canvas_write_text_box($text);
    });
    $doc['layers'][$last] = $layer;

    return $laid ? $doc : 'say:it could not be fitted on "' . $on['item'] . '".';
}

// ── A new canvas ─────────────────────────────────────────────────────────────

/**
 * draw_canvas with a drawing: a canvas of its shape, the drawing beneath, the
 * svg over it and the operations made on both.
 *
 * @param array         $args     draw_canvas's
 * @param array         $drawings ws_canvas_design3d_known()
 * @param callable|null $resolve  ws_canvas_edit_apply()'s
 * @param callable|null $file     ws_canvas_edit_apply()'s
 * @return array error; doc (decoded as objects), words
 */
function ws_canvas_design3d_made($args, $drawings, $resolve = null, $file = null)
{
    $fail = function ($error) {
        return array('error' => $error, 'doc' => null);
    };
    $name = is_string($args['drawing'] ?? null) ? $args['drawing'] : '';
    $svg = is_string($args['svg'] ?? null) ? trim($args['svg']) : '';
    $more = array();

    if (($args['chart'] ?? '') !== '') {
        return $fail('A drawing goes under an svg, not under a chart: leave one of them out.');
    }

    if (!in_array($args['operations'] ?? '', array('', array()), true)) {
        $more = ws_canvas_ai_operations($args['operations']);

        if ($more === null) {
            return $fail('Write operations as a JSON list of objects, each with its op.');
        }
    }

    $result = $drawings['drawn'][$name]['result'] ?? null;
    $board = ws_canvas_design3d_board($result);
    $background = (string) ($args['background'] ?? '');
    $blank = ws_canvas_from_svg('<svg xmlns="http://www.w3.org/2000/svg" width="' . $board['w'] . '" height="' . $board['h'] . '"><rect width="1" height="1"/></svg>', $background);

    if ($blank['error'] !== '') {
        return $fail(ws_canvas_from_svg_error_text($blank['error']));
    }

    $doc = json_decode((string) json_encode($blank['doc']), true);
    $doc['layers'] = array();
    $over = array();

    if ($svg !== '') {
        $mode = ws_canvas_split_mode($args['layers'] ?? 'words');
        $drawn = ($mode === null) ? array('error' => 'layers') : ws_canvas_from_svg($svg, '', ($mode === 'words') ? 'words' : ($mode === 'split'), $resolve);

        if ($drawn['error'] !== '') {
            return $fail(ws_canvas_from_svg_error_text($drawn['error']));
        }

        if (ws_canvas_design3d_hidden($svg, $drawn['doc']->artboard)) {
            return $fail(ws_canvas_design3d_hidden_text());
        }

        $over[] = array('op' => 'add', 'svg' => $svg, 'layers' => $mode) + ws_canvas_edit_scene_box($drawn['doc']->artboard->width, $drawn['doc']->artboard->height, array('width' => $board['w'], 'height' => $board['h']));
    }

    return ws_canvas_design3d_over($doc, $name, $over, $more, $drawings, $resolve, $file);
}

/**
 * A drawing beneath a document, and a caller's operations made on both: a new
 * canvas's, and those of a picture made for Files
 * (api_file_drawing_3d_laid()).
 *
 * @param array         $doc      decoded as arrays
 * @param string        $name     the draft's
 * @param array[]       $over     operations of our own before the caller's
 * @param array[]       $more     the caller's, named by their number in a
 *                                refusal
 * @param array         $drawings ws_canvas_design3d_known()
 * @param callable|null $resolve  ws_canvas_edit_apply()'s
 * @param callable|null $file     ws_canvas_edit_apply()'s
 * @return array error; doc (decoded as objects), words
 */
function ws_canvas_design3d_over($doc, $name, $over, $more, $drawings, $resolve = null, $file = null)
{
    $operations = array_merge(array(array('op' => 'add', 'type' => 'drawing3d', 'drawing' => $name, 'cover' => true)), $over);
    $edited = ws_canvas_edit_apply($doc, array_merge($operations, $more), $resolve, $file, '', null, $drawings);

    if ($edited['error'] !== '') {
        $at = $edited['index'] - count($operations);

        return array('error' => (($at >= 0) ? 'Operation ' . $at . ': ' : '') . ws_canvas_edit_error_text($edited['error']), 'doc' => null);
    }

    return array('error' => '', 'doc' => ws_canvas_edit_doc_object($edited['doc'])) + array_intersect_key($edited, array('words' => 1));
}

/**
 * The refusal of an svg that would hide the drawing. Pure.
 *
 * @return string
 */
function ws_canvas_design3d_hidden_text()
{
    return 'The svg paints its whole ground, which would hide the drawing: leave that rectangle out, or give it an opacity.';
}

/**
 * Whether an svg's first shape paints its whole ground in one solid colour.
 * Pure.
 *
 * @param string $svg
 * @param object $board width, height
 * @return bool
 */
function ws_canvas_design3d_hidden($svg, $board)
{
    if (preg_match('/<(rect|circle|ellipse|path|line|poly\w+|text|image|g|use)\b([^>]*)>/i', (string) preg_replace('~<defs\b.*?</defs>~is', '', $svg), $first) !== 1) {
        return false;
    }

    $has = function ($name) use ($first) {
        return (preg_match('/(?:^|[\s;"\'])' . $name . '\s*[=:]\s*["\']?\s*([^"\';>]+)/i', $first[2], $m) === 1) ? trim($m[1]) : '';
    };
    $wide = function ($name, $side) use ($has) {
        return ($has($name) === '100%') || ((float) $has($name) >= $side);
    };

    return (strtolower($first[1]) === 'rect') && $wide('width', $board->width) && $wide('height', $board->height) && !in_array($has('fill'), array('none', 'transparent'), true)
        && (stripos($has('fill'), 'url(') === false) && (stripos($has('fill'), 'rgba') === false) && ($has('opacity') === '') && ($has('fill-opacity') === '');
}

// ── Pixels ───────────────────────────────────────────────────────────────────

/**
 * Every layer of a document, the open scene's and the closed scenes'. Pure.
 *
 * @param object $doc decoded as objects
 * @return stdClass[]
 */
function ws_canvas_design3d_layers($doc)
{
    $layers = is_array($doc->layers ?? null) ? $doc->layers : array();

    foreach (is_array($doc->scenes ?? null) ? $doc->scenes : array() as $scene) {
        $layers = array_merge($layers, is_array($scene->layers ?? null) ? $scene->layers : array());
    }

    return $layers;
}

/**
 * The pixels of an edit's drawings: the full size where it is there in time,
 * so that no draft is kept as a file for nothing, else the draft, which
 * waits for its full size on the canvas.
 *
 * @param object $doc     decoded as objects; its layers are changed
 * @param array  $context pg_drawing_3d_call()'s
 * @param int    $seconds how long the full sizes are waited for
 * @return array|null address => bytes, type, name; null when a draft's
 *                    pixels cannot be read
 */
function ws_canvas_design3d_pixels($doc, array $context = array(), $seconds = WS_CANVAS_DESIGN3D_WAIT)
{
    $pixels = array();

    if (session_status() === PHP_SESSION_ACTIVE) {
        session_write_close();
    }

    pg_drawing_3d_settle($doc, function ($bytes, $type, $name) use (&$pixels) {
        $address = 'drawing3d:' . sha1($bytes);
        $pixels[$address] = array('bytes' => $bytes, 'type' => $type, 'name' => $name);

        return array('id' => 0, 'url' => $address);
    }, $seconds, $context);

    foreach (ws_canvas_design3d_layers($doc) as $layer) {
        $address = (string) ($layer->src ?? '');

        if ((strncmp($address, 'drawing3d:', 10) !== 0) || isset($pixels[$address])) {
            continue;
        }

        $picture = pg_drawing_3d_picture(substr($address, 10), $context, 10);

        if ($picture['result'] !== 'ok') {
            return null;
        }

        $pixels[$address] = array('bytes' => $picture['bytes'], 'type' => $picture['type'], 'name' => (string) ($layer->fileName ?? ''));
    }

    return $pixels;
}

/**
 * Those pixels kept as files beside the canvas, one a picture, and the
 * layers pointed at them.
 *
 * @param object        $doc
 * @param array         $pixels ws_canvas_design3d_pixels()
 * @param int           $folder the canvas's
 * @param array         $user   whose files they become
 * @param callable|null $keep   pg_image_editor_keep_picture()
 * @return bool false when one could not be kept
 */
function ws_canvas_design3d_files($doc, $pixels, $folder, $user, $keep = null)
{
    pg_picture_load();

    if ($keep === null) {
        ws_canvas_ai_photo_load();
        $keep = function ($pixel) use ($folder, $user) {
            return ws_canvas_ai_photo_as($user, function () use ($pixel, $folder, $user) {
                return pg_image_editor_keep_picture($pixel['bytes'], ($pixel['type'] === 'image/png') ? 'png' : 'webp', (int) $folder, $user, ws_canvas_photo_file_stem($pixel['name'], lang('3D drawing')));
            });
        };
    }

    $files = array();

    foreach (ws_canvas_design3d_layers($doc) as $layer) {
        $address = (string) ($layer->src ?? '');

        if (!isset($pixels[$address])) {
            continue;
        }

        $files[$address] = $files[$address] ?? call_user_func($keep, $pixels[$address]);

        if (!$files[$address]) {
            return false;
        }

        $layer->src = $files[$address]['url'];
        $layer->fileId = (int) $files[$address]['id'];
    }

    return true;
}

/**
 * The refusal of a drawing whose pixels could not be read or kept. Pure.
 *
 * @return string
 */
function ws_canvas_design3d_lost()
{
    return 'The drawing\'s picture could not be fetched. Nothing was changed. Tell the person so in a plain sentence; it can be asked for again later.';
}
