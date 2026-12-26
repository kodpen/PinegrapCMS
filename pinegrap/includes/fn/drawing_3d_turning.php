<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The turning object of a 3D drawing on the Artifact Canvas: one thing of a
 * cut-out drawing drawn from all sides, its views side by side in one WebP
 * (the address's kind "turn"), and the thing's 3D file. Here: how it is
 * ordered and asked after, its two files handed to the browser, and the
 * views kept as a file beside the canvas when it is saved.
 *
 * The layer's field drawing3d keeps it as turn, there only while a person
 * asked for one:
 *
 *   { item, of, id, frames, columns, side, src, fileId }
 *
 * item is the thing's id in the recipe, of what the thing looks like (its
 * part of the recipe without its turn, shortened by the editor), id the
 * drawing at the address, src and fileId the file once the canvas was saved.
 *
 * Loaded by its callers, not by functions.php: the editor's labels and
 * actions, a save that carries views, the Workspace's save. The editor's
 * side is assets/js/pg_image_editor_drawing3dturning.js.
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

// The views of one turning object.
if (!defined('PG_DRAWING_3D_TURN_VIEWS')) {
    define('PG_DRAWING_3D_TURN_VIEWS', 36);
}

// The height the camera of a recipe has when it names none, in degrees.
if (!defined('PG_DRAWING_3D_TURN_ABOVE')) {
    define('PG_DRAWING_3D_TURN_ABOVE', 4.5);
}

// The sets one save may carry.
if (!defined('PG_DRAWING_3D_TURNS')) {
    define('PG_DRAWING_3D_TURNS', 20);
}

// ── Ordering ─────────────────────────────────────────────────────────────────

/**
 * The side of one view in pixels: as large as the site's picture limit lets
 * six stand side by side, 512 at most and never below what the address
 * draws. Pure.
 *
 * @param array $settings pg_image_settings()
 * @return int
 */
function pg_drawing_3d_turning_side(array $settings)
{
    $limits = array_filter(array((int) ($settings['file_resize_trigger'] ?? 0), (int) ($settings['upload_max_dimension'] ?? 0)), function ($limit) {
        return $limit > 0;
    });

    return max(160, min(512, (int) floor(($limits ? min($limits) : 2560) / 6)));
}

/**
 * What is sent for a thing's turning object: the recipe without that thing's
 * own turn, so turning it by hand asks for nothing new, seen from the height
 * the drawing is seen from. Pure.
 *
 * @param string $scene the recipe's JSON text
 * @param string $item  the thing's id
 * @param int    $side  pg_drawing_3d_turning_side()
 * @return array|null scene and more (pg_drawing_3d_order()'s); null when the
 *                    recipe has no such thing
 */
function pg_drawing_3d_turning_order($scene, $item, $side)
{
    $recipe = json_decode((string) $scene);
    $found = false;

    foreach ((($recipe instanceof stdClass) && is_array($recipe->items ?? null) && ((string) $item !== '')) ? $recipe->items : array() as $one) {
        if (($one instanceof stdClass) && (($one->id ?? null) === $item)) {
            unset($one->turn);
            $found = true;
        }
    }

    if (!$found) {
        return null;
    }

    $height = (($recipe->camera ?? null) instanceof stdClass) ? ($recipe->camera->height ?? null) : null;

    return array('scene' => $recipe, 'more' => array(
        'only'   => $item,
        'frames' => PG_DRAWING_3D_TURN_VIEWS,
        'side'   => (int) $side,
        'height' => ((is_int($height) || is_float($height)) && ($height >= 0) && ($height <= 78)) ? $height : PG_DRAWING_3D_TURN_ABOVE,
    ));
}

/**
 * How a turning object stands, as the canvas reads it: a drawing's answer
 * (pg_drawing_3d_told()) with step (the view being drawn and how many there
 * are) while it runs, and turn (frames, columns, side) once it is there.
 *
 * @param array $read    pg_drawing_3d_order()'s or _read()'s
 * @param array $context pg_drawing_3d_call()'s
 * @return array
 */
function pg_drawing_3d_turning_told(array $read, array $context = array())
{
    if ($read['result'] === 'done') {
        $turn = $read['body']->result->turn ?? null;
        $grid = array();

        foreach (array('frames', 'columns', 'side') as $name) {
            $grid[$name] = (int) ($turn->{$name} ?? 0);
        }

        if (($grid['frames'] >= 8) && ($grid['columns'] >= 1) && ($grid['side'] >= 1)) {
            return array('id' => (string) $read['id'], 'state' => 'done', 'wait' => 0, 'message' => '', 'details' => '', 'turn' => $grid);
        }

        $read['result'] = 'failed';
    }

    $told = pg_drawing_3d_told($read, $context);
    $step = $read['body']->step ?? null;

    if (($told['state'] === 'running') && is_array($step) && isset($step[0], $step[1]) && is_int($step[0]) && is_int($step[1]) && ($step[1] > 0)) {
        $told['step'] = array(max(0, min($step[0], $step[1])), $step[1]);
    }

    return $told;
}

/**
 * One file of a finished turning object.
 *
 * @param string $id
 * @param string $what    turn (the views) or model (the 3D file)
 * @param array  $context pg_drawing_3d_call()'s
 * @return array result (pg_drawing_3d_file()'s: ok, missing …, or how far the
 *               drawing is), bytes, type
 */
function pg_drawing_3d_turning_file($id, $what, array $context = array())
{
    $kept = pg_drawing_3d_kept($id, $context);
    $files = $kept->answer->result->files ?? null;

    if (!is_array($files)) {
        $read = pg_drawing_3d_read($id, 0, $context);
        $files = $read['body']->result->files ?? null;

        if (($read['result'] !== 'done') || !is_array($files)) {
            return array('result' => ($read['result'] === 'done') ? 'failed' : $read['result'], 'bytes' => '', 'type' => '');
        }
    }

    foreach ($files as $file) {
        if (($file instanceof stdClass) && (($file->what ?? '') === $what)) {
            $read = pg_drawing_3d_file((string) $id, $file, $context);

            return array('result' => $read['result'], 'bytes' => $read['bytes'], 'type' => is_string($file->type ?? null) ? $file->type : '');
        }
    }

    return array('result' => 'failed', 'bytes' => '', 'type' => '');
}

// ── Kept beside the canvas ───────────────────────────────────────────────────

/**
 * The views a save carries, checked for their form: a list of id (the
 * drawing's), data (a WebP data: URL), frames, columns and name. Pure.
 *
 * @param mixed $value the request's turns
 * @return array[] empty when it is no such list
 */
function pg_drawing_3d_turns_list($value)
{
    $list = array();

    if (!is_array($value) || (count($value) > PG_DRAWING_3D_TURNS)) {
        return array();
    }

    foreach ($value as $one) {
        $id = $one['id'] ?? null;
        $data = $one['data'] ?? null;

        if (!is_array($one) || !is_string($id) || (preg_match('/\A[0-9a-f]{32}\z/', $id) !== 1) || !is_string($data) || (strncmp($data, 'data:image/webp;base64,', 23) !== 0)
            || (strlen($data) > PG_DRAWING_3D_FILE_BYTES * 4 / 3 + 100)) {
            return array();
        }

        $list[$id] = array('id' => $id, 'data' => $data, 'frames' => (int) ($one['frames'] ?? 0), 'columns' => (int) ($one['columns'] ?? 0), 'name' => is_string($one['name'] ?? null) ? $one['name'] : '');
    }

    return array_values($list);
}

/**
 * The bytes of a set of views, when they are a WebP of square views in that
 * many columns; '' for anything else. Pure.
 *
 * @param array $one an entry of pg_drawing_3d_turns_list()
 * @return string
 */
function pg_drawing_3d_turn_bytes(array $one)
{
    $bytes = base64_decode(substr($one['data'], 23), true);
    $size = (($bytes !== false) && pg_drawing_3d_file_fits($bytes, 'image/webp')) ? @getimagesizefromstring($bytes) : false;

    if (!$size || ($one['frames'] < 8) || ($one['frames'] > 72) || ($one['columns'] < 1) || ($one['columns'] > $one['frames'])) {
        return '';
    }

    $rows = (int) ceil($one['frames'] / $one['columns']);
    $side = (int) ($size[0] / $one['columns']);

    return (($side >= 1) && ($size[0] === $side * $one['columns']) && ($size[1] === $side * $rows)) ? $bytes : '';
}

/**
 * A set's bytes as a new file of $folder, as they came: never drawn anew or
 * made smaller, which would leave the views unlike each other.
 *
 * @param string $bytes
 * @param string $stem   the thing's name
 * @param int    $frames
 * @param int    $folder
 * @param array  $user   whose file it becomes
 * @param int    $most   the bytes a file may have, 0 for no limit
 * @return array|null id, url; null when it could not be kept
 */
function pg_drawing_3d_turn_store($bytes, $stem, $frames, $folder, $user, $most = 0)
{
    // The one rule for the name of such a file.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/turning_object.php');

    $stem = trim((string) preg_replace('~[.\s/\\\\]+~u', ' ', (string) $stem));
    $name = pg_turning_object_file_name(prepare_file_name(($stem !== '') ? $stem : lang('3D drawing')), $frames);

    if (($name === '') || (($most > 0) && (strlen($bytes) > $most))) {
        return null;
    }

    $name = get_unique_name(array('name' => $name, 'type' => 'file'));
    $path = FILE_DIRECTORY_PATH . '/' . $name;
    $temporary = $path . '.' . bin2hex(random_bytes(6)) . '.tmp';

    if (pg_upload_name_blocked($name) || file_exists($path)) {
        return null;
    }

    if ((@file_put_contents($temporary, $bytes) !== strlen($bytes)) || !@rename($temporary, $path)) {
        @unlink($temporary);
        return null;
    }

    pg_picture_load();

    $row = pg_image_editor_record('new', $name, $folder, 'webp', null, $user);

    return ($row[0]['status'] === 'success') ? array('id' => (int) $row[0]['id'], 'url' => PATH . encode_url_path($name)) : null;
}

/**
 * The views a save carries kept as files, and every drawing of the document
 * that shows one pointed at its file, in every scene.
 *
 * @param mixed    $doc   decoded as objects; changed
 * @param mixed    $turns the request's turns
 * @param callable $store ($bytes, $name, $frames) gives id and url, or null
 * @return array drawing id => {id, url}
 */
function pg_drawing_3d_turns_keep($doc, $turns, $store)
{
    $lists = array($doc->layers ?? null);
    $shown = array();
    $saved = array();

    foreach (is_array($doc->scenes ?? null) ? $doc->scenes : array() as $scene) {
        $lists[] = $scene->layers ?? null;
    }

    foreach ($lists as $layers) {
        foreach (is_array($layers) ? $layers : array() as $layer) {
            $turn = $layer->drawing3d->turn ?? null;

            if (($turn instanceof stdClass) && is_string($turn->id ?? null)) {
                $shown[$turn->id][] = $turn;
            }
        }
    }

    foreach (pg_drawing_3d_turns_list($turns) as $one) {
        $bytes = isset($shown[$one['id']]) ? pg_drawing_3d_turn_bytes($one) : '';
        $file = ($bytes !== '') ? call_user_func($store, $bytes, $one['name'], $one['frames']) : null;

        if ($file === null) {
            continue;
        }

        foreach ($shown[$one['id']] as $turn) {
            $turn->src = $file['url'];
            $turn->fileId = (int) $file['id'];
        }

        $saved[$one['id']] = $file;
    }

    return $saved;
}

/**
 * After a save into Files that succeeded: its sets of views kept beside the
 * canvas, under the same conditions as its pictures
 * (pg_image_editor_pictures_saved()).
 *
 * @param array $record  pg_image_editor_record()'s answer
 * @param array $request the save request; its doc_object is changed
 * @param int   $folder
 * @param array $user
 * @return array $record, with turns: drawing id => {id, url}
 */
function pg_drawing_3d_turns_saved($record, &$request, $folder, $user)
{
    if (($record[0]['status'] !== 'success') || !is_object($request['doc_object'] ?? null) || !check_edit_access($folder) || pg_folder_binned($folder)) {
        return $record;
    }

    $record[0]['turns'] = (object) pg_drawing_3d_turns_keep($request['doc_object'], $request['turns'], function ($bytes, $name, $frames) use ($folder, $user) {
        return pg_drawing_3d_turn_store($bytes, $name, $frames, $folder, $user);
    });

    return $record;
}

// ── The Artifact Canvas's side ───────────────────────────────────────────────

/**
 * The labels of the switch and what stands under it.
 *
 * @return array key => translated text
 */
function pg_image_editor_strings_drawing3dturning()
{
    return array(
        'drawing3dTurning'      => lang('Turning object'),
        'drawing3dTurningNote'  => lang('Drawn from all sides, so that a page can turn it. Takes about half a minute.'),
        'drawing3dTurningStep'  => lang('Turning object: view {n} of {of}'),
        'drawing3dTurningDraws' => lang('Turning object: drawing…'),
        'drawing3dTurningThere' => lang('Turning object: {n} views'),
        'drawing3dTurningFile'  => lang('Download the 3D file (GLB)'),
        'drawing3dTurningAnew'  => lang('The 3D file is no longer kept. The thing is drawn again; the download starts when it is ready.'),
    );
}

/**
 * An order of the canvas for a turning object, counted with the person's
 * other 3D orders; "busy" past the limit.
 *
 * @param array $request scene (JSON text) and item
 * @param array $user
 * @return array pg_drawing_3d_order()'s answer
 */
function pg_drawing_3d_turning_asked($request, $user)
{
    $read = array('id' => '', 'result' => 'busy', 'wait' => 60, 'body' => new stdClass(), 'fault' => '');

    if (function_exists('waf_rate_exceeded') && waf_rate_exceeded('drawing_3d|' . (int) $user['id'], 'drawing_3d', PG_DRAWING_3D_PER_MINUTE, 60)) {
        return $read;
    }

    if (session_status() === PHP_SESSION_ACTIVE) {
        session_write_close();
    }

    $scene = $request['scene'] ?? null;
    $item = $request['item'] ?? null;
    $order = (is_string($scene) && (strlen($scene) <= PG_DRAWING_3D_SCENE_BYTES) && is_string($item)) ? pg_drawing_3d_turning_order($scene, $item, pg_drawing_3d_turning_side(pg_image_settings())) : null;

    return ($order === null) ? array('result' => 'failed', 'wait' => 0) + $read : pg_drawing_3d_order('turn', $order['scene'], $order['more']);
}

/**
 * Action drawing3d_turning: a thing's turning object ordered; its id at once.
 *
 *   { scene: JSON text, item: string }
 *     -> { status, drawing: pg_drawing_3d_turning_told()'s }
 *
 * @return array array(payload, HTTP status)
 */
function pg_image_editor_action_drawing3d_turning($request, $user)
{
    return pg_image_editor_drawing3d_answer(pg_drawing_3d_turning_told(pg_drawing_3d_turning_asked($request, $user)));
}

/**
 * Action drawing3d_turning_read: how far it is, never waited for.
 *
 *   { id: string } -> { status, drawing: pg_drawing_3d_turning_told()'s }
 *
 * @return array array(payload, HTTP status)
 */
function pg_image_editor_action_drawing3d_turning_read($request, $user)
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        session_write_close();
    }

    return pg_image_editor_drawing3d_answer(pg_drawing_3d_turning_told(pg_drawing_3d_read($request['id'] ?? null)));
}

/**
 * Action drawing3d_turning_views: the finished set of views, the WebP as the
 * address drew it.
 *
 *   { id: string } -> the picture
 *
 * @return array array(payload, HTTP status)
 */
function pg_image_editor_action_drawing3d_turning_views($request, $user)
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        session_write_close();
    }

    $file = is_string($request['id'] ?? null) ? pg_drawing_3d_turning_file($request['id'], 'turn') : array('result' => 'missing', 'type' => '');

    if (($file['result'] !== 'ok') || ($file['type'] !== 'image/webp')) {
        return pg_image_editor_refusal(lang('The drawing was not finished.'));
    }

    return array(array('data' => $file['bytes'], 'type' => 'image/webp'), 200);
}

/**
 * Action drawing3d_turning_model: the thing's 3D file. The address keeps it
 * for a day; after that the thing is drawn again and the answer says how far
 * that is.
 *
 *   { id: string, scene: JSON text, item: string }
 *     -> the file, or { status, drawing: pg_drawing_3d_turning_told()'s }
 *
 * @return array array(payload, HTTP status)
 */
function pg_image_editor_action_drawing3d_turning_model($request, $user)
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        session_write_close();
    }

    $id = is_string($request['id'] ?? null) ? $request['id'] : '';
    $file = pg_drawing_3d_turning_file($id, 'model');

    if (($file['result'] === 'ok') && ($file['type'] === 'model/gltf-binary')) {
        return array(array('data' => $file['bytes'], 'type' => 'model/gltf-binary'), 200);
    }

    // Gone from the address: only the drawing as it was asked for brings the
    // same thing back.
    $read = ($file['result'] === 'missing') ? pg_drawing_3d_turning_asked($request, $user) : array('id' => $id, 'result' => $file['result'], 'wait' => 0, 'body' => new stdClass(), 'fault' => '');

    return pg_image_editor_drawing3d_answer(pg_drawing_3d_turning_told($read));
}
