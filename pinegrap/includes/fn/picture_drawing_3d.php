<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A 3D draft under the words of a picture with layers: the ground of a file
 * POST /files/drawings makes (includes/api/resources/file_drawings_3d.php)
 * and of the Studio's draw_picture (designer_ai_picture.php), and the two
 * tools the Studio's request draws the draft with, for Pinegrap AI and, over
 * its request's routes, for Claude. The draft lies beneath the
 * texts and shapes as on a canvas (canvas_ai_design3d.php): its full size is
 * waited for and kept as a file, and the layer keeps its recipe.
 *
 * Loaded where it is needed, never by functions.php.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/canvas_edit.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/canvas_layer_write.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/canvas_svg.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/canvas_ai_design3d.php');

/**
 * A finished draft as a ground: the add operation of a canvas, over the
 * whole board, and the board of its own shape.
 *
 * @param string $name  what the draft is called in a refusal
 * @param array  $drawn ws_canvas_ai_drawings_drawn()'s
 * @return array|string op, board (width, height); or why not
 */
function pg_picture_drawing_3d_op($name, $drawn)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
    $op = ws_canvas_ai_drawing_op(array('op' => 'add', 'type' => 'drawing3d', 'drawing' => (string) $name, 'cover' => true), array('drawn' => $drawn), array());

    if (is_string($op)) {
        return $op;
    }

    $board = ws_canvas_design3d_board($drawn[$name]['result']);

    return array('op' => $op, 'board' => array($board['w'], $board['h']));
}

/**
 * Lays a draft beneath a document's layers and puts its full size there,
 * waited for as an edit of a canvas waits; not there in time, the draft
 * stands in and the Artifact Canvas fetches the full size when the file is
 * opened.
 *
 * @param mixed $doc     the document, arrays or objects
 * @param array $ground  pg_picture_drawing_3d_op()'s; op null where the draft
 *                       lies there already, with what stands on its things
 * @param int   $folder  where its picture is filed
 * @param int   $user_id whose file it becomes
 * @param array $context pg_drawing_3d_call()'s; keep: keeps the picture's
 *                       bytes (function (bytes, type, name))
 * @return array|null doc (objects), files (address => file id), full; null
 *                    when its picture could not be read or kept
 */
function pg_picture_drawing_3d_ground($doc, $ground, $folder, $user_id, array $context = array())
{
    $doc = json_decode((string) json_encode($doc), true);
    $laid = ($ground['op'] === null) ? array('doc' => $doc) : ws_canvas_design3d_add($doc, $ground['op']);

    if (!is_array($laid)) {
        return null;
    }

    $doc = ws_canvas_edit_doc_object($laid['doc']);
    $pixels = ws_canvas_design3d_pixels($doc, $context);

    if ($pixels === null) {
        return null;
    }

    $files = array();

    pg_picture_load();

    $keep = $context['keep'] ?? function ($bytes, $type, $name) use ($folder, $user_id) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/canvas_photos.php');

        return pg_image_editor_keep_picture($bytes, ($type === 'image/png') ? 'png' : 'webp', (int) $folder, array('id' => (int) $user_id), ws_canvas_photo_file_stem($name, lang('3D drawing')));
    };
    $kept = ws_canvas_design3d_files($doc, $pixels, (int) $folder, array('id' => (int) $user_id), function ($pixel) use ($keep, &$files) {
        $file = call_user_func($keep, $pixel['bytes'], $pixel['type'], $pixel['name']);

        if ($file) {
            $files[$file['url']] = (int) $file['id'];
        }

        return $file;
    });

    return $kept ? array('doc' => $doc, 'files' => $files, 'full' => !pg_drawing_3d_wanted($doc)) : null;
}

/**
 * The local copies of a ground's pictures, by address, for the writer.
 *
 * @param array|null $laid pg_picture_drawing_3d_ground()
 * @return array
 */
function pg_picture_drawing_3d_paths($laid)
{
    return array_map('pg_file_local_copy', $laid['files'] ?? array());
}

/**
 * Takes a ground's pictures away again, when the picture over them was not
 * kept.
 *
 * @param array|null $laid
 * @return void
 */
function pg_picture_drawing_3d_forget($laid)
{
    pg_picture_load();

    foreach ($laid['files'] ?? array() as $file_id) {
        pg_picture_drawing_forget($file_id, (string) db_value("SELECT name FROM files WHERE id = '" . (int) $file_id . "'"));
    }
}

/* ---------------------------------------------------------------------------
   The Studio's request
   ------------------------------------------------------------------------- */

/**
 * The tools of a request asked in the Studio with 3D: the two tools a draft
 * is made with, and drawing on draw_picture. As they were while the site can
 * make none.
 *
 * @param array[]        $tools
 * @param callable       $tool  ws_ai_tools()'s maker
 * @param string[]|mixed $names the names of the 3D tools offered
 *                              (ws_canvas_ai_drawing_tools()), read here when
 *                              left out
 * @return array[]
 */
function pg_picture_drawing_3d_tools($tools, $tool, $names = null)
{
    if (!($names ?? ws_canvas_ai_drawing_tools($tool))) {
        return $tools;
    }

    foreach ($tools as $i => $one) {
        if (($one['function']['name'] ?? '') === 'draw_picture') {
            $tools[$i]['function']['parameters']['properties']->drawing = array('type' => 'string', 'description' => 'Instead of file: a 3D draft of draw_3d (d1) under the layers.');
        }
    }

    $tools[] = $tool('read_3d_guide', 'Read how a 3D drawing is described: the guide, the list of ready things and the recipes of the two finished examples nearest to the request, in one answer. Read it once, before the first draw_3d.', array(
        'layer' => array('type' => 'string', 'description' => 'Instead of the guide, the recipe of a draft of yours (d1) with its things and their places.'),
    ), array());
    $tools[] = $tool('draw_3d', 'Draw a picture with the look of a 3D render for a picture element of the page, from a recipe: things, scenes and covers. '
        . 'How to work: read_3d_guide first; draw a draft in the shape of the element; look at it (it is shown to you with the next turn) and read its notes; mend it at most twice, with from and a small change; then call draw_picture with drawing "d1": it lies under the layers and the proposal puts it in the element. The full size is drawn by itself. '
        . 'No word, price or number is asked of a drawing: they are text layers of draw_picture. A title goes into room, the empty space beside the things in the pixels of board: give draw_picture board as its width and height then. '
        . 'What you say of free space comes from free and room, never from what you meant to draw. At most ' . WS_CANVAS_AI_DRAFTS . ' drafts and ' . WS_CANVAS_AI_DRAWINGS . ' placed drawings an answer.', array(
        'as'     => array('type' => 'string', 'enum' => array('ground', 'thing'), 'description' => 'With scene: ground for a picture that fills the element (give size in the recipe), thing for a cut-out with a see-through ground.'),
        'scene'  => array('type' => 'string', 'description' => 'The whole recipe, a JSON object as a text.'),
        'from'   => array('type' => 'string', 'description' => 'Instead of scene: the draft of yours to change (d1).'),
        'change' => array('type' => 'string', 'description' => 'With from: only what changes, a JSON object as a text, such as {"light":"warm"}. Left out, a draft that was still being drawn is asked for again.'),
    ), array());

    return $tools;
}

/**
 * A text of the canvas's 3D functions said for the Studio, whose picture is
 * made with draw_picture. Pure.
 *
 * @param string $text
 * @return string
 */
function pg_picture_drawing_3d_said($text)
{
    return strtr((string) $text, array('change_canvas' => 'draw_picture', 'edit_canvas' => 'draw_picture', 'type drawing3d takes drawing, the name' => 'drawing is the name'));
}

/**
 * The draft draw_picture names, of this request alone.
 *
 * @param array  $row     the request
 * @param string $name    d1, d2 …
 * @param array  $context pg_drawing_3d_call()'s
 * @return array|string pg_picture_drawing_3d_op()'s, or why not
 */
function pg_picture_drawing_3d_asked($row, $name, array $context = array())
{
    $ground = pg_picture_drawing_3d_op($name, ws_canvas_ai_drawings_drawn(ws_talk_work_file((int) $row['id']), $context));

    return is_string($ground) ? pg_picture_drawing_3d_said($ground) : $ground;
}

/**
 * Whether a request of the Studio still waits for its answer: the person may
 * have pressed Stop while the assistant worked. Asked of the database at
 * every call.
 *
 * @param array $row
 * @param array $context status: function (request id), a request's status now
 * @return bool
 */
function pg_picture_drawing_3d_waited($row, array $context = array())
{
    $status = $context['status'] ?? function ($id) {
        return db_value("SELECT status FROM ws_ai_requests WHERE id = '" . (int) $id . "'");
    };

    return in_array((string) call_user_func($status, (int) $row['id']), array('queued', 'sent', 'running'), true);
}

/**
 * The refusal of a call for a request that ended. Pure.
 *
 * @return array error, code
 */
function pg_picture_drawing_3d_closed()
{
    return array('error' => 'This request was stopped or has ended. Nothing was drawn.', 'code' => 'closed');
}

/**
 * One of the two tools for a request of the Studio, for either assistant. A
 * draft stands on the tab's work list from its order on: done, refused, or,
 * when the request ends while it is drawn, as that end leaves it
 * (pg_design_ai_work_present()).
 *
 * @param array  $row
 * @param array  $state   by reference
 * @param string $name
 * @param array  $args
 * @param array  $context ws_canvas_ai_drawing_answer()'s; status:
 *                        pg_picture_drawing_3d_waited()'s
 * @return array|string ws_canvas_ai_drawing_answer()'s, said for the Studio
 */
function pg_picture_drawing_3d_run($row, &$state, $name, $args, array $context = array())
{
    if ($name !== 'draw_3d') {
        return pg_picture_drawing_3d_told(ws_canvas_ai_drawing_answer($row, $state, $name, $args, $context));
    }

    if (!pg_picture_drawing_3d_waited($row, $context)) {
        return pg_picture_drawing_3d_closed();
    }

    $mark = pg_picture_drawing_3d_begun((int) $row['id'], $args);
    // A picture of a page stands still.
    $told = empty($args['turning']) ? pg_picture_drawing_3d_told(ws_canvas_ai_drawing_answer($row, $state, $name, $args, $context))
        : array('error' => 'A picture of the page does not turn: draw it without turning. Nothing was drawn.', 'code' => 'invalid', 'field' => 'turning');

    if (pg_picture_drawing_3d_waited($row, $context)) {
        pg_picture_drawing_3d_ended((int) $row['id'], $mark, $told);
    }

    return $told;
}

/**
 * What a call answers, its refusal and its note said for the Studio. Pure.
 *
 * @param array|string $told
 * @return array|string
 */
function pg_picture_drawing_3d_told($told)
{
    foreach (is_array($told) ? array('error', 'note') : array() as $key) {
        if (isset($told[$key])) {
            $told[$key] = pg_picture_drawing_3d_said($told[$key]);
        }
    }

    return $told;
}

/**
 * Puts a draft on the request's work list as it is ordered; one asked for
 * again while it was still being drawn keeps its row.
 *
 * @param int   $request_id
 * @param array $args draw_3d's
 * @return string the mark its row is found by
 */
function pg_picture_drawing_3d_begun($request_id, $args)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/designer_ai.php');

    $from = (($args['change'] ?? '') === '') && is_string($args['from'] ?? null) ? trim($args['from']) : '';
    $mark = 'o' . bin2hex(random_bytes(6));

    pg_design_ai_work_change($request_id, function ($work) use ($from, $mark, $args) {
        foreach ($work['lines'] as $i => $line) {
            if (($from !== '') && (($line['run'] ?? '') === $from)) {
                $work['lines'][$i]['run'] = $mark;

                return $work;
            }
        }

        $line = pg_design_ai_work_line_of('draw_3d', $args, null);
        $work['lines'] = pg_design_ai_work_append($work['lines'], array('ok' => false, 'run' => $mark) + $line);

        return $work;
    });

    return $mark;
}

/**
 * Ends the row of a draft: drawn or refused. One still being drawn stays
 * open under the draft's name, for the call that asks for it again.
 *
 * @param int    $request_id
 * @param string $mark pg_picture_drawing_3d_begun()'s
 * @param array  $told
 * @return void
 */
function pg_picture_drawing_3d_ended($request_id, $mark, $told)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/designer_ai.php');

    pg_design_ai_work_change($request_id, function ($work) use ($mark, $told) {
        foreach ($work['lines'] as $i => $line) {
            if (($line['run'] ?? '') !== $mark) {
                continue;
            }

            if (($told['state'] ?? '') === 'running') {
                $work['lines'][$i]['run'] = (string) $told['drawing'];
            } else {
                unset($work['lines'][$i]['run']);
                $work['lines'][$i]['ok'] = !isset($told['error']);
            }
        }

        return $work;
    });
}

/**
 * draw_picture with a 3D draft under its layers, for either assistant: one
 * of the few drawings an answer places, given back when no picture was made.
 *
 * @param array $row
 * @param array $asker   the person who asked
 * @param array $page    pg_design_ai_page()
 * @param array $tree
 * @param array $args    pg_design_ai_picture_draw()'s, with drawing
 * @param array $context pg_drawing_3d_call()'s; status:
 *                       pg_picture_drawing_3d_waited()'s; draw: in place of
 *                       pg_design_ai_picture_draw()
 * @return array pg_design_ai_picture_draw()'s; a refusal that has to do with
 *               the drawing has code and field too
 */
function pg_picture_drawing_3d_draw($row, $asker, $page, $tree, $args, array $context = array())
{
    if (!pg_picture_drawing_3d_waited($row, $context)) {
        return pg_picture_drawing_3d_closed();
    }

    $ground = pg_picture_drawing_3d_asked($row, pg_design_ai_picture_arg($args, 'drawing'), $context);

    // A draft made before the site stopped drawing is still placed.
    if (is_string($ground)) {
        return (empty(ws_talk_work_file((int) $row['id'])['drawings3d']) ? ws_canvas_ai_drawing_shut($context) : null)
            ?? array('error' => $ground, 'code' => 'missing', 'field' => 'drawing');
    }

    $refused = ws_canvas_design3d_placed((int) $row['id'], 1);

    if ($refused !== '') {
        return array('error' => $refused, 'code' => 'limit');
    }

    $drawn = call_user_func($context['draw'] ?? 'pg_design_ai_picture_draw', $asker, $page, $tree, $args, $ground);

    if (isset($drawn['error'])) {
        ws_canvas_design3d_placed((int) $row['id'], -1);

        return $drawn + (($drawn['error'] === ws_canvas_design3d_lost()) ? array('code' => 'away') : array());
    }

    return $drawn;
}

/* ---------------------------------------------------------------------------
   Claude in the Studio, over its request's routes
   ------------------------------------------------------------------------- */

/**
 * A text of the Studio's tools with the request's routes in their place.
 * Pure.
 *
 * @param string $text
 * @param int    $request_id
 * @return string
 */
function pg_picture_drawing_3d_routed($text, $request_id)
{
    return strtr(ws_canvas_ai_drawing_routed(pg_picture_drawing_3d_said($text), $request_id), array(
        'draw_picture' => 'POST /workspace/claude/requests/' . (int) $request_id . '/picture',
    ));
}

/**
 * The line of a Studio request's brief for Claude: that it can draw in 3D
 * and where its guide is, whose note tells the rest.
 *
 * @param int   $request_id
 * @param array $context pg_drawing_3d_call()'s
 * @return string[] none while no drawing can be made
 */
function pg_picture_drawing_3d_brief($request_id, array $context = array())
{
    return (ws_canvas_ai_drawing_closed($context) !== '') ? array()
        : array(pg_picture_drawing_3d_routed('A thing, a scene or a cover with the look of a 3D render can be drawn for a picture of this page: read_3d_guide first, its note tells how it is drawn and put on the page.', $request_id));
}

/**
 * How Claude draws in 3D for a page: the Studio's two tools' own
 * descriptions with the routes in place of the tools, and how the picture
 * gets onto the page.
 *
 * @param int                $request_id
 * @param string[]|null      $names pg_picture_drawing_3d_tools()'s
 * @return string '' while no drawing can be made
 */
function pg_picture_drawing_3d_how($request_id, $names = null)
{
    $told = pg_picture_drawing_3d_tools(array(), function ($name, $description) {
        return $name . ': ' . $description;
    }, $names);

    if (!$told) {
        return '';
    }

    $told[] = 'scene and change are sent as a JSON object written as a text. read_3d_guide with layer d1 gives that draft\'s recipe. draw_picture takes node, the data-pg id of the picture element, and drawing; it answers the picture\'s url: put it in that element with POST /design/pages/{id}/proposals. The page changes only when the person applies that.';

    return pg_picture_drawing_3d_routed(implode("\n", $told), $request_id);
}
