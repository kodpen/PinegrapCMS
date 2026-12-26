<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A 3D draft under the words of a picture with layers: the ground of a file
 * POST /files/drawings makes (includes/api/resources/file_drawings_3d.php)
 * and of the Studio's draw_picture (designer_ai_picture.php), and the two
 * tools the Studio's request draws the draft with. The draft lies beneath the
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
