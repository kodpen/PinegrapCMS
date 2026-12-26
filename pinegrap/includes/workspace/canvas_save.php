<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - a canvas saved into Files: its drawn picture written as a new
 * file of a folder, in a format the server writes. It is a change of the
 * file kind (create, with the canvas's message as canvas), so an agent's
 * save takes the one proposal route: a tier 1 agent's waits on a card for a
 * person, a tier 2 agent's is applied at once and named in the channel by
 * its decision.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/canvas_board.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/canvas_draw.php');

/**
 * The formats a canvas is saved in, the image editor's export formats on
 * this server: JPEG and PNG always, WebP and AVIF where a library writes
 * them; and pptx, a slide per scene, where ZipArchive is.
 *
 * @return string[]
 */
function ws_canvas_save_formats()
{
    $formats = function_exists('pg_image_editor_export_formats') ? pg_image_editor_export_formats() : array('jpeg', 'png');

    return class_exists('ZipArchive') ? array_merge($formats, array('pptx')) : $formats;
}

/**
 * The file name a save asks for: the given one, else the canvas's own, with
 * no folder part, at most 120 letters, its extension the format's (jpg for
 * jpeg) in place of a picture's or a .pptx's one. Made unique when written.
 * Pure.
 *
 * @param mixed  $name   as sent
 * @param string $canvas the canvas file's name
 * @param string $format
 * @return string
 */
function ws_canvas_save_name($name, $canvas, $format)
{
    $name = is_string($name) ? trim(preg_replace('/[\\\\\/\x00-\x1f]+/', ' ', $name)) : '';
    $name = ($name !== '') ? $name : trim((string) $canvas);
    $name = ($name !== '') ? $name : 'Canvas';
    // Only a picture's or a presentation's extension goes: a dot inside the
    // name ("Sales 2026.12", "Report v1.2") is part of it.
    $base = preg_replace('/(?<=.)\.(png|jpe?g|webp|avif|gif|svg|bmp|tiff?|pptx)$/i', '', $name);
    $extension = ($format === 'jpeg') ? 'jpg' : (string) $format;

    return rtrim(mb_substr($base, 0, 120 - strlen($extension) - 1)) . '.' . $extension;
}

/**
 * The change a save of a canvas is: a new file, from the canvas of a
 * message, into a folder. Pure.
 *
 * @param int    $message_id
 * @param int    $folder_id
 * @param string $name   ws_canvas_save_name()
 * @param string $format
 * @param string $reason
 * @return array for ws_changes_input()
 */
function ws_canvas_save_change($message_id, $folder_id, $name, $format, $reason = '')
{
    return array(
        'type'   => 'file',
        'action' => 'create',
        'fields' => array('canvas' => (int) $message_id, 'folder_id' => (int) $folder_id, 'name' => (string) $name, 'format' => (string) $format),
        'reason' => (string) $reason,
    );
}

/**
 * Why a canvas cannot be saved, from what was found about it, or ''. Pure.
 *
 * @param array $found canvas (the message carries a canvas the person may
 *                     read), pending (its picture is not drawn yet), folder
 *                     (the folder is there), edit (the person may add files
 *                     to it), binned (it is in the recycle bin), format (one
 *                     this server writes), slides (a .pptx of several
 *                     scenes the server cannot draw)
 * @return string
 */
function ws_canvas_save_refusal($found)
{
    if (empty($found['canvas'])) {
        return lang('canvas is the id of a message that carries a canvas.');
    }

    if (!empty($found['pending'])) {
        return lang('The canvas has no picture to save yet: a member of the channel opens it and the picture is drawn.');
    }

    if (empty($found['folder'])) {
        return lang('There is no folder with that id.');
    }

    if (!empty($found['binned'])) {
        return lang('That folder is in the recycle bin.');
    }

    if (empty($found['edit'])) {
        return lang('The person this is saved for may not add files to that folder.');
    }

    if (empty($found['format'])) {
        return lang(array('string' => 'format is one of {var:1}.', 'vars' => implode(', ', ws_canvas_save_formats())));
    }

    if (!empty($found['slides'])) {
        return lang('This server cannot draw the canvas\'s other scenes: a member saves it as a presentation in the Artifact Canvas, or it is saved as a picture of the open scene.');
    }

    return '';
}

/**
 * The checks of a canvas save for the person it is made for: asked when it
 * is proposed and again when it is applied.
 *
 * @param array $viewer
 * @param array $values canvas, folder_id, name, format, description
 * @return string why not, or ''
 */
function ws_canvas_save_check($viewer, $values)
{
    $message = ws_canvas_save_message($viewer, (int) ($values['canvas'] ?? 0));
    $state = $message ? ws_canvas_message_state((int) $message['file_id']) : null;
    $folder_id = (int) ($values['folder_id'] ?? 0);
    $folder = ($folder_id > 0) ? db_value("SELECT folder_id FROM folder WHERE folder_id = '" . $folder_id . "'") : null;
    $there = ($folder !== null) && ($folder !== false);
    $format = (string) ($values['format'] ?? '');
    $doc = ($message && ($format === 'pptx')) ? ws_canvas_open_doc((int) $message['file_id']) : null;

    return ws_canvas_save_refusal(array(
        'canvas'  => $message && ws_canvas_open_doc((int) $message['file_id']),
        'pending' => $state && !empty($state['pending']),
        'folder'  => $there,
        'binned'  => $there && function_exists('ws_change_recycle_ready') && ws_change_recycle_ready() && pg_recycle_is_inside($folder_id),
        'edit'    => $there && pg_folder_edit_access($folder_id, $viewer['id'], $viewer['role']),
        'format'  => in_array($format, ws_canvas_save_formats(), true),
        'slides'  => $doc && (ws_canvas_board_scene_count(json_decode(json_encode($doc), true)) > 1) && !ws_canvas_save_draws(),
    ));
}

/**
 * The message a save names, when the person may read its channel and it
 * carries a file; null otherwise, the same for a message out of reach.
 *
 * @param array $viewer
 * @param int   $message_id
 * @return array|null ws_messages row
 */
function ws_canvas_save_message($viewer, $message_id)
{
    $message = ($message_id > 0) ? ws_message($message_id) : null;

    if (!$message || ((int) $message['file_id'] <= 0) || !empty($message['deleted_at'])) {
        return null;
    }

    $channel = ws_channel((int) $message['channel_id']);

    return ($channel && ws_can_read_channel($viewer, $channel)) ? $message : null;
}

/**
 * The document a canvas's saved file keeps: the canvas's own, without the
 * marks of the agent's version (picture, by), which belong to the channel.
 * null when the file is no canvas any more. The full sizes its 3D drawings
 * still wait for are taken where they are ready.
 *
 * @param int $file_id the canvas's file
 * @param int $user_id who saves it
 * @return object|null decoded as objects
 */
function ws_canvas_save_doc($file_id, $user_id)
{
    $doc = ws_canvas_open_doc((int) $file_id);

    if (!is_object($doc)) {
        return null;
    }

    unset($doc->picture, $doc->by);
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/drawing_3d_layer.php');

    if (pg_drawing_3d_wanted($doc)) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/canvas_draw.php');
        ws_canvas_drawings_settle($doc, (int) db_value("SELECT folder FROM files WHERE id = '" . (int) $file_id . "'"), (int) $user_id);
    }

    return $doc;
}

/**
 * Whether a file saved from a canvas opens with its layers: read back from
 * the file's newest version, so a flat copy and a document that could not
 * be kept both say no.
 *
 * @param int $file_id the saved file
 * @return bool
 */
function ws_canvas_save_layers_kept($file_id)
{
    return ((int) $file_id > 0) && is_object(ws_canvas_open_doc((int) $file_id));
}

/**
 * Writes the save: the canvas's drawn picture as a new file of the folder.
 * A PNG keeps the canvas's document as its version, as a person's save into
 * Files does: it opens in the Artifact Canvas with its layers and its words
 * enter the site's translation. Another picture format is a flat copy.
 *
 * @param array $viewer
 * @param array $values canvas, folder_id, name, format, description
 * @return array ok, error, id
 */
function ws_canvas_save_write($viewer, $values)
{
    $message = ws_canvas_save_message($viewer, (int) ($values['canvas'] ?? 0));
    $source = $message ? pg_file_local_copy((int) $message['file_id']) : '';

    if ($source === '') {
        return array('ok' => false, 'error' => lang('The canvas has no picture to save yet.'), 'id' => 0);
    }

    if (!function_exists('pg_image_editor_canvas_export')) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/image_editor.php');
    }

    $format = (string) ($values['format'] ?? '');
    $name = ws_canvas_save_name($values['name'] ?? '', (string) $message['file_name'], $format);
    $saved = ($format === 'pptx')
        ? ws_canvas_save_pptx($message, $source, $name, (int) ($values['folder_id'] ?? 0), (int) $viewer['id'])
        : pg_image_editor_canvas_export($source, $name, (int) ($values['folder_id'] ?? 0), $format, (int) $viewer['id']);

    if (!$saved['ok']) {
        return array('ok' => false, 'error' => $saved['error'], 'id' => 0);
    }

    $doc = ($format === 'png') ? ws_canvas_save_doc((int) $message['file_id'], (int) $viewer['id']) : null;

    if ($doc) {
        pg_image_editor_canvas_keep((int) $saved['id'], $doc, (int) $viewer['id'], 'new', true);
    }

    if (isset($values['description']) && ((string) $values['description'] !== '')) {
        db("UPDATE files SET description = '" . e((string) $values['description']) . "' WHERE id = '" . (int) $saved['id'] . "' LIMIT 1");
    }

    ws_change_log(lang(array('string' => 'File ({var:1}) was saved from a canvas in the Workspace.', 'vars' => $saved['name'])));

    return array('ok' => true, 'error' => '', 'id' => (int) $saved['id']);
}

/**
 * Whether this server draws a canvas's scenes itself (its Imagick draws
 * shapes; a scene with anything else still fails when it is drawn).
 *
 * @return bool
 */
function ws_canvas_save_draws()
{
    if (!function_exists('pg_image_draw_can')) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/image_draw.php');
    }

    return !empty(pg_image_draw_can()['shapes']);
}

/**
 * The slides of a canvas in playing order: each scene's name (Scene n when
 * it has none), whether it is the open one, and its document with that
 * scene open (ws_canvas_board_scene_open()), the marks of the agent's
 * version left out. A canvas of one scene is one slide. Pure.
 *
 * @param array $doc decoded as arrays
 * @return array[] name, open, doc
 */
function ws_canvas_save_slides($doc)
{
    unset($doc['picture'], $doc['by']);

    if (ws_canvas_board_scene_count($doc) < 2) {
        return array(array('name' => str_replace('{n}', '1', lang('Scene {n}')), 'open' => true, 'doc' => $doc));
    }

    $slides = array();

    foreach (array_values($doc['scenes']) as $i => $scene) {
        $id = (string) ($scene['id'] ?? '');
        $open = ($id === ($doc['scene'] ?? null));
        $name = (isset($scene['name']) && is_string($scene['name'])) ? trim($scene['name']) : '';

        $slides[] = array(
            'name' => mb_substr(($name !== '') ? $name : str_replace('{n}', (string) ($i + 1), lang('Scene {n}')), 0, 200),
            'open' => $open,
            'doc'  => $open ? $doc : ws_canvas_board_scene_open($doc, $id),
        );
    }

    return $slides;
}

/**
 * A picture's bytes as a JPEG on white at the given path, as the editor
 * sends each slide (drawSlides()): GD where it is, else Imagick.
 *
 * @param string $png
 * @param string $path
 * @return bool
 */
function ws_canvas_save_jpeg($png, $path)
{
    if (function_exists('imagecreatefromstring') && function_exists('imagejpeg')) {
        $picture = @imagecreatefromstring($png);

        if ($picture) {
            $w = imagesx($picture);
            $h = imagesy($picture);
            $white = imagecreatetruecolor($w, $h);
            imagefill($white, 0, 0, imagecolorallocate($white, 255, 255, 255));
            imagecopy($white, $picture, 0, 0, 0, 0, $w, $h);

            return @imagejpeg($white, $path, 90) && is_file($path);
        }
    }

    if (!class_exists('Imagick')) {
        return false;
    }

    try {
        $picture = new Imagick();
        $picture->readImageBlob($png);
        $picture->setImageBackgroundColor('white');
        $picture = $picture->mergeImageLayers(Imagick::LAYERMETHOD_FLATTEN);
        $picture->setImageFormat('jpeg');
        $picture->setImageCompressionQuality(90);

        return (bool) $picture->writeImage('jpeg:' . $path);
    } catch (Throwable $error) {
        return false;
    }
}

/**
 * Writes a canvas as a new .pptx of a folder, a slide per scene, each one
 * picture (pg_pptx_write_slides(), the Artifact Canvas's own writer): the
 * open scene from the canvas's drawn picture, the others drawn by the
 * server. Its document is kept as the file's version, so the Artifact
 * Canvas opens the .pptx as the canvas.
 *
 * @param array  $message ws_messages row
 * @param string $source  the drawn picture's local path
 * @param string $name
 * @param int    $folder_id
 * @param int    $user_id
 * @return array ok, error, id, name
 */
function ws_canvas_save_pptx($message, $source, $name, $folder_id, $user_id)
{
    $fail = function ($error) {
        return array('ok' => false, 'error' => $error, 'id' => 0, 'name' => '');
    };

    $object = ws_canvas_save_doc((int) $message['file_id'], $user_id);
    $doc = $object ? json_decode(json_encode($object), true) : null;
    $board = is_array($doc) ? (array) ($doc['artboard'] ?? array()) : array();

    if (!$doc || !class_exists('ZipArchive')) {
        return $fail(lang('The canvas has no picture to save yet.'));
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/office_pptx_write.php');

    $folder = (int) db_value("SELECT folder FROM files WHERE id = '" . (int) $message['file_id'] . "'");
    $channel_id = (int) $message['channel_id'];
    $stem = PG_FUNCTIONS_DIR . '/data/ws_canvas_pptx_' . bin2hex(random_bytes(8));
    $slides = array();
    $error = '';

    pg_time_limit(120);

    foreach (ws_canvas_save_slides($doc) as $index => $slide) {
        $png = $slide['open'] ? (string) @file_get_contents($source) : '';

        if (!$slide['open'] && ws_canvas_save_draws()) {
            $png = pg_image_draw_document($slide['doc'], function ($src) use ($channel_id, $folder) {
                return ws_canvas_draw_picture_path($src, $channel_id, $folder);
            });
        }

        $path = $stem . '-' . ($index + 1) . '.jpeg';

        if (($png === '') || !ws_canvas_save_jpeg($png, $path)) {
            $error = lang(array('string' => 'The server could not draw scene {var:1} ({var:2}); a member saves the canvas as a presentation in the Artifact Canvas.', 'vars' => array($index + 1, $slide['name'])));
            break;
        }

        $slides[] = array('name' => $slide['name'], 'jpeg' => $path);
    }

    $file = $stem . '.pptx';
    $written = ($error === '') && pg_pptx_write_slides($file, (int) ($board['width'] ?? 0), (int) ($board['height'] ?? 0), $slides, preg_replace('/\.pptx$/i', '', $name));
    $data = $written ? (string) @file_get_contents($file) : '';

    foreach ($slides as $slide) {
        @unlink($slide['jpeg']);
    }

    @unlink($file);

    if ($error !== '') {
        return $fail($error);
    }

    $saved = pg_image_editor_canvas_file_add($data, $name, $folder_id, 'pptx', $user_id);

    if ($saved['ok']) {
        pg_image_editor_canvas_keep((int) $saved['id'], $object, $user_id, 'new', true);
    }

    return $saved;
}
