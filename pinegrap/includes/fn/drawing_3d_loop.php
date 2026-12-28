<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A 3D drawing on the Artifact Canvas that moves: a loop of a few seconds,
 * ordered at the drawing address and never waited for inside a request (it
 * takes minutes): the browser asks how far it is. It plays in a video layer
 * over the drawing. One with a ground is an MP4 kept in Files at once; one
 * without is an animated WebP, which a save lays beside the canvas with its
 * first picture as a still (includes/fn/picture_loop.php) and which the
 * layer reads by the loop's id until then. The address itself is
 * asked by includes/fn/drawing_3d.php alone; the editor's side is
 * assets/js/pg_image_editor_drawing3dloop.js
 * (docs/memory/ui/image-editor-drawing-3d-loop.md).
 *
 * Not in the list of functions.php: the canvas's actions load it.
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
require_once(PG_FUNCTIONS_DIR . '/includes/fn/picture_loop.php');

/** The shortest and the longest loop a person asks for, in seconds. */
define('PG_DRAWING_3D_LOOP_LEAST', 2);
define('PG_DRAWING_3D_LOOP_MOST', 8);

/** The most pictures the address draws for one loop. */
define('PG_DRAWING_3D_LOOP_PICTURES', 144);

/**
 * The fields of a loop's order beside its recipe. Without a ground it is a
 * file for a page: smaller and with fewer pictures a second, since a WebP
 * takes many times an MP4's bytes. Pure.
 *
 * @param mixed $scene   the recipe, decoded as objects
 * @param mixed $seconds
 * @return array seconds, fps, side and, without a ground, clear
 */
function pg_drawing_3d_loop_fields($scene, $seconds)
{
    $clear = ($scene->stage->transparent ?? null) === true;
    $seconds = max(PG_DRAWING_3D_LOOP_LEAST, min(PG_DRAWING_3D_LOOP_MOST, (int) $seconds));

    return array(
        'seconds' => $seconds,
        'fps'     => min($clear ? 16 : 24, (int) floor(PG_DRAWING_3D_LOOP_PICTURES / $seconds)),
        'side'    => $clear ? 640 : 1280,
    ) + ($clear ? array('clear' => true) : array());
}

/**
 * The recipe a loop is ordered with: the drawing's, each movement chosen on
 * the canvas in it (drawing3dLoopScene() of
 * pg_image_editor_drawing3dloop.js). Pure.
 *
 * @param mixed $field the layer's drawing3d: scene, loop
 * @return stdClass|null null without a recipe
 */
function pg_drawing_3d_loop_scene($field)
{
    $scene = is_string($field->scene ?? null) ? json_decode($field->scene) : null;

    if (!($scene instanceof stdClass)) {
        return null;
    }

    $move = (($field->loop->move ?? null) instanceof stdClass) ? $field->loop->move : new stdClass();

    foreach (is_array($scene->items ?? null) ? $scene->items : array() as $item) {
        $id = is_string($item->id ?? null) ? $item->id : '';

        if (($id === '') || !property_exists($move, $id)) {
            continue;
        }

        if (!empty($move->{$id})) {
            $item->move = $move->{$id};
        } else {
            unset($item->move);
        }
    }

    return $scene;
}

/**
 * Whether anything of a recipe moves. Pure.
 *
 * @param mixed $scene decoded as objects
 * @return bool
 */
function pg_drawing_3d_loop_moves($scene)
{
    foreach (is_array($scene->items ?? null) ? $scene->items : array() as $item) {
        if (!empty($item->move)) {
            return true;
        }
    }

    return false;
}

/**
 * Whether a drawing can be shown moving on a canvas: a video layer is not
 * cropped, mirrored, faded or filtered (drawing3dLoopPlain() of the editor).
 * Pure.
 *
 * @param stdClass $layer
 * @return bool
 */
function pg_drawing_3d_loop_plain(stdClass $layer)
{
    $plain = array('id', 'type', 'name', 'locked', 'hidden', 'x', 'y', 'w', 'h', 'rot', 'src', 'fileId', 'fileName', 'alt', 'credit', 'drawing3d', 'anim', 'grp', 'gfx', 'att', 'opacity', 'shadow');

    foreach (array_diff_key(get_object_vars($layer), array_flip($plain)) as $value) {
        if (!empty($value) && !(($value instanceof stdClass) && !get_object_vars($value))) {
            return false;
        }
    }

    return (($layer->type ?? '') === 'image') && ((float) ($layer->opacity ?? 1) === 1.0);
}

/**
 * Whether a layer awaits or has a loop of what it shows now
 * (drawing3dLoopStands() of the editor). Pure.
 *
 * @param mixed $layer decoded as objects
 * @return bool
 */
function pg_drawing_3d_loop_stands($layer)
{
    $field = $layer->drawing3d ?? null;

    return ($field instanceof stdClass) && !empty($field->id) && (($field->loop->of ?? null) === $field->id) && empty($field->change);
}

/**
 * The address a finished loop's layer plays from (filmSource() of
 * pg_image_editor_drawing3dloop.js): its file, or loop3d:<id> for one
 * without a ground that is no file yet. Pure.
 *
 * @param mixed $made the drawing's loop's made
 * @return string '' for no layer: none is made, or it was made before a loop
 *                without a ground had a layer (no film)
 */
function pg_drawing_3d_loop_source($made)
{
    if (!($made instanceof stdClass) || (!empty($made->clear) && empty($made->film))) {
        return '';
    }

    return !empty($made->url) ? (string) $made->url : (!empty($made->clear) ? 'loop3d:' . $made->id : '');
}

/**
 * A finished loop laid over its drawing: the video layer the editor would
 * make of it (drawing3dLoopSync()), right above the drawing. A
 * page nothing else moves on becomes as long as the loop. Pure.
 *
 * @param stdClass $page a document or one of its scenes; changed in place
 * @param stdClass $layer the drawing among its layers, its loop's made set
 * @return bool whether a layer was laid; a cropped or faded drawing has none
 */
function pg_drawing_3d_loop_lay(stdClass $page, stdClass $layer)
{
    $made = $layer->drawing3d->loop->made ?? null;
    $page->layers = array_values(array_filter($page->layers, function ($one) use ($layer) {
        return ($one->loop3d ?? null) !== $layer->id;
    }));

    $src = pg_drawing_3d_loop_source($made);

    if (($src === '') || !pg_drawing_3d_loop_stands($layer) || !pg_drawing_3d_loop_plain($layer)) {
        return false;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/picture_motion.php');
    $ids = array_map(function ($one) {
        return (string) ($one->id ?? '');
    }, $page->layers);
    $id = $layer->id . '-loop';

    while (in_array($id, $ids, true)) {
        $id .= '2';
    }

    $length = (int) round($made->seconds * 1000);
    $box = array('x' => $layer->x, 'y' => $layer->y, 'w' => $layer->w, 'h' => $layer->h);

    if (abs($made->width / $made->height / ($layer->w / $layer->h) - 1) >= 0.02) {
        $k = min($layer->w / $made->width, $layer->h / $made->height);
        $box = array('x' => $layer->x + ($layer->w - $made->width * $k) / 2, 'y' => $layer->y + ($layer->h - $made->height * $k) / 2, 'w' => $made->width * $k, 'h' => $made->height * $k);
    }

    $motion = json_decode((string) json_encode(array('motion' => $page->motion ?? null, 'layers' => $page->layers)), true);
    $needs = !empty($motion['motion']['duration']) || pg_drawing_3d_loop_animated($motion['layers']);

    if ($length > ($needs ? pg_picture_motion_doc($motion)['duration'] : 0)) {
        $page->motion = (object) (array('duration' => $length) + (array) ($page->motion ?? array()));
    }

    $film = (object) (array(
        'id' => $id, 'type' => 'video', 'loop3d' => $layer->id, 'locked' => true, 'start' => 0, 'speed' => 1, 'volume' => 1, 'muted' => true, 'sound' => false, 'opacity' => 1,
        'src' => $src, 'fileId' => $made->fileId ?? 0, 'name' => $made->name ?? '', 'length' => $length, 'width' => $made->width, 'height' => $made->height, 'from' => 0, 'to' => $length,
    ) + $box + array('rot' => $layer->rot ?? 0) + (!empty($made->clear) ? array('picture' => true) : array()));

    // Without a ground the film stands in the drawing's place, with its
    // shadow.
    foreach (array_merge(array('anim', 'grp', 'gfx', 'att'), !empty($made->clear) ? array('shadow') : array()) as $key) {
        if (!empty($layer->{$key})) {
            $film->{$key} = json_decode((string) json_encode($layer->{$key}));
        }
    }

    array_splice($page->layers, array_search($layer, $page->layers, true) + 1, 0, array($film));

    return true;
}

/**
 * Whether a layer of a page has a movement of its own (M.hasMotion()). Pure.
 *
 * @param array[] $layers decoded as arrays
 * @return bool
 */
function pg_drawing_3d_loop_animated($layers)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/picture_motion.php');

    foreach ($layers as $layer) {
        foreach (array('in', 'loop', 'out') as $part) {
            if (!empty($layer['anim'][$part]['kind'])) {
                return true;
            }
        }

        if (pg_picture_motion_layer_keys($layer)) {
            return true;
        }

        foreach (pg_picture_motion_group_path($layer) as $group) {
            if (!empty($layer['gfx'][$group]['keys'])) {
                return true;
            }
        }
    }

    return false;
}

/**
 * Notes that an open canvas asks after a loop and will lay it itself, or
 * tells how long ago one did.
 *
 * @param string $id
 * @param bool   $note
 * @param array  $context pg_drawing_3d_call()'s
 * @return int seconds since; PHP_INT_MAX when none asked
 */
function pg_drawing_3d_loop_watched($id, $note = false, array $context = array())
{
    if (preg_match('/\A[0-9a-f]{32}\z/', (string) $id) !== 1) {
        return PHP_INT_MAX;
    }

    if ($note) {
        pg_drawing_3d_keep($id . '-watched', '1', $context);

        return 0;
    }

    $path = pg_drawing_3d_folder($context) . '/' . $id . '-watched';
    clearstatcache(true, $path);

    return is_file($path) ? max(0, time() - (int) @filemtime($path)) : PHP_INT_MAX;
}

/**
 * A finished loop's file, kept here for two days beside its answer: a save
 * may come long after the address has let it go.
 *
 * @param string $id
 * @param string $what    loop (the MP4 or, without a ground, the WebP) or
 *                        still
 * @param array  $context pg_drawing_3d_call()'s
 * @return array result (pg_drawing_3d_file()'s), bytes
 */
function pg_drawing_3d_loop_file($id, $what, array $context = array())
{
    $answer = pg_drawing_3d_kept($id, $context)->answer ?? null;
    $file = null;

    foreach (is_array($answer->result->files ?? null) ? $answer->result->files : array() as $one) {
        if (($one instanceof stdClass) && (($one->what ?? '') === $what) && in_array($one->type ?? '', array('video/mp4', 'image/webp'), true)) {
            $file = $file ?? $one;
        }
    }

    if ($file === null) {
        return array('result' => 'missing', 'bytes' => '');
    }

    $name = $id . '-' . $what;
    $path = pg_drawing_3d_folder($context) . '/' . $name;
    $bytes = is_file($path) ? (string) @file_get_contents($path) : '';

    if (($bytes !== '') && (hash('sha256', $bytes) === ($file->sha256 ?? null))) {
        return array('result' => 'ok', 'bytes' => $bytes);
    }

    $read = pg_drawing_3d_file((string) $id, $file, $context);

    if ($read['result'] === 'ok') {
        pg_drawing_3d_keep($name, $read['bytes'], $context);
    }

    return array('result' => $read['result'], 'bytes' => $read['bytes']);
}

/**
 * An answer about a loop as the canvas reads it: pg_drawing_3d_told()'s,
 * while it runs with step (the pictures drawn and all of them, null before
 * the first), once done with loop: seconds, width, height, clear. A loop is
 * done once its file is here.
 *
 * @param array $read    pg_drawing_3d_order()'s or _read()'s
 * @param array $context pg_drawing_3d_call()'s
 * @return array
 */
function pg_drawing_3d_loop_told(array $read, array $context = array())
{
    if ($read['result'] === 'running') {
        $step = $read['body']->step ?? null;
        $counts = is_array($step) && is_int($step[0] ?? null) && is_int($step[1] ?? null) && ($step[0] >= 0) && ($step[1] >= max(1, $step[0]));

        return pg_drawing_3d_told($read, $context) + array('step' => $counts ? array($step[0], $step[1]) : null);
    }

    if ($read['result'] !== 'done') {
        return pg_drawing_3d_told($read, $context);
    }

    $loop = $read['body']->result->loop ?? null;
    $file = pg_drawing_3d_loop_file($read['id'], 'loop', $context);
    $good = ($loop instanceof stdClass) && is_numeric($loop->seconds ?? null) && ($loop->seconds > 0) && is_int($loop->width ?? null) && is_int($loop->height ?? null) && (min($loop->width, $loop->height) > 0);

    if (!$good || ($file['result'] !== 'ok')) {
        return pg_drawing_3d_told(array('result' => $good ? $file['result'] : 'failed') + $read, $context);
    }

    $clear = ($loop->clear ?? null) === true;

    // Kept too while the address has it; a loop without one still counts.
    if ($clear) {
        pg_drawing_3d_loop_file($read['id'], 'still', $context);
    }

    return array('id' => $read['id'], 'state' => 'done', 'wait' => 0, 'message' => '', 'details' => '',
        'loop' => array('seconds' => (float) $loop->seconds, 'width' => $loop->width, 'height' => $loop->height, 'clear' => $clear));
}

/**
 * Files a loop became in a folder, so that a canvas opened twice before it
 * was saved, or in two windows, leaves one file.
 *
 * @param string   $id
 * @param int      $folder
 * @param int|null $file_id the file to remember; null reads
 * @param array    $context
 * @return int 0 for none
 */
function pg_drawing_3d_loop_placed($id, $folder, $file_id = null, array $context = array())
{
    $kept = pg_drawing_3d_kept($id, $context);
    $key = 'f' . (int) $folder;

    if ($kept === null) {
        return 0;
    }

    if ($file_id === null) {
        return (int) ($kept->placed->{$key} ?? 0);
    }

    $kept->placed = (($kept->placed ?? null) instanceof stdClass) ? $kept->placed : new stdClass();
    $kept->placed->{$key} = (int) $file_id;
    pg_drawing_3d_keep($id . '.json', (string) json_encode($kept, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), $context);

    return (int) $file_id;
}

/**
 * A loop as a file of the site, the one it already became in this folder
 * where it still is there. The caller has checked the folder.
 *
 * @param string $id
 * @param string $bytes
 * @param string $type   mp4 or webp
 * @param string $stem   the name's start
 * @param int    $folder
 * @param array  $user
 * @param string $still  a WebP's first picture, '' for none
 * @return array|null id, name, url; null when it could not be written
 */
function pg_drawing_3d_loop_put($id, $bytes, $type, $stem, $folder, $user, $still = '')
{
    $placed = pg_drawing_3d_loop_placed($id, $folder);
    $row = $placed ? db_item("SELECT id, name FROM files WHERE id = '" . $placed . "' AND folder = '" . (int) $folder . "'") : null;

    if ($row && is_file(FILE_DIRECTORY_PATH . '/' . $row['name'])) {
        return array('id' => (int) $row['id'], 'name' => $row['name'], 'url' => PATH . encode_url_path($row['name']));
    }

    pg_picture_load();

    $write = function ($name, $bytes, $type) use ($folder, $user) {
        if (pg_upload_name_blocked($name) || !pg_image_editor_put(FILE_DIRECTORY_PATH . '/' . $name, $bytes)) {
            return 0;
        }

        $record = pg_image_editor_record('new', $name, (int) $folder, $type, null, $user);

        return ($record[0]['status'] === 'success') ? (int) $record[0]['id'] : 0;
    };
    $name = prepare_file_name(pg_picture_loop_file_name($stem, $type));

    // Both names have to be free: the still is found by the loop's.
    do {
        $name = get_unique_name(array('name' => $name, 'type' => 'file'));
        $beside = ($still === '') ? '' : pg_picture_loop_still($name);
        $free = ($beside === '') || (get_unique_name(array('name' => $beside, 'type' => 'file')) === $beside);
        $name = $free ? $name : pg_file_unique_suffix_name($name);
    } while (!$free);

    $file_id = $write($name, $bytes, $type);

    if ($file_id === 0) {
        return null;
    }

    if ($beside !== '') {
        $write($beside, $still, 'webp');
    }

    pg_drawing_3d_loop_placed($id, $folder, $file_id);

    return array('id' => $file_id, 'name' => $name, 'url' => PATH . encode_url_path($name));
}

/**
 * The drawings of a document, in every scene, whose loop without a ground is
 * made and is no file yet. Pure.
 *
 * @param mixed $doc decoded as objects
 * @return stdClass[] each drawing's loop: made
 */
function pg_drawing_3d_loops_waiting($doc)
{
    $lists = array($doc->layers ?? null);
    $waiting = array();

    foreach (is_array($doc->scenes ?? null) ? $doc->scenes : array() as $scene) {
        $lists[] = $scene->layers ?? null;
    }

    foreach ($lists as $layers) {
        foreach (is_array($layers) ? $layers : array() as $layer) {
            $field = $layer->drawing3d ?? null;
            $loop = ($field instanceof stdClass) ? ($field->loop ?? null) : null;
            $made = ($loop instanceof stdClass) ? ($loop->made ?? null) : null;

            // One made of an older picture of the drawing is not wanted.
            if (($made instanceof stdClass) && !empty($made->clear) && empty($made->fileId) && is_string($made->id ?? null) && (preg_match('/\A[0-9a-f]{32}\z/', $made->id) === 1)
                && (($loop->of ?? null) === ($field->id ?? '')) && empty($field->change)) {
                $waiting[] = $loop;
            }
        }
    }

    return $waiting;
}

/**
 * After a canvas's save that succeeded: each loop without a ground laid
 * beside the canvas as a file, and the document told of it before it is
 * kept, so the next save lays no second one and its layer plays from the
 * file. One no longer to be had goes with its layer.
 *
 * @param array $record  pg_image_editor_record()'s answer
 * @param array $request the save's; its doc_object is changed
 * @param int   $folder
 * @param array $user
 * @param array $context pg_drawing_3d_call()'s; put (as pg_drawing_3d_loop_put())
 * @return array $record with loops: the loop's id => {id, name, url}, or
 *               false for one that is no longer to be had
 */
function pg_drawing_3d_loops_saved($record, &$request, $folder, $user, array $context = array())
{
    $waiting = ($record[0]['status'] === 'success') ? pg_drawing_3d_loops_waiting($request['doc_object'] ?? null) : array();

    if (!$waiting || (!isset($context['put']) && (!check_edit_access($folder) || pg_folder_binned($folder)))) {
        return $record;
    }

    pg_time_limit(120);
    $loops = array();

    foreach ($waiting as $loop) {
        $made = $loop->made;

        if (!array_key_exists($made->id, $loops)) {
            $file = pg_drawing_3d_loop_file($made->id, 'loop', $context);
            $still = ($file['result'] === 'ok') ? pg_drawing_3d_loop_file($made->id, 'still', $context)['bytes'] : '';
            $stem = pg_file_name_stem((string) $record[0]['name']);
            $loops[$made->id] = ($file['result'] === 'ok') ? call_user_func($context['put'] ?? 'pg_drawing_3d_loop_put', $made->id, $file['bytes'], 'webp', $stem, $folder, $user, $still) : false;
        }

        if ($loops[$made->id]) {
            $made->fileId = $loops[$made->id]['id'];
            $made->name = $loops[$made->id]['name'];
            $made->url = $loops[$made->id]['url'];
        } elseif ($loops[$made->id] === false) {
            unset($loop->made, $loop->of);
        }
    }

    pg_drawing_3d_loops_filed($request['doc_object'], $loops);

    // One that could not be written is tried again by the next save.
    $record[0]['loops'] = (object) array_filter($loops, function ($loop) {
        return $loop !== null;
    });

    return $record;
}

/**
 * The layers of the loops a save made files of, in every scene, pointed at
 * them; the layer of one no longer to be had taken away. Pure.
 *
 * @param stdClass $doc   changed in place
 * @param array    $loops the loop's id => {id, name, url}, false or null
 */
function pg_drawing_3d_loops_filed(stdClass $doc, array $loops)
{
    foreach (array_merge(array($doc), is_array($doc->scenes ?? null) ? $doc->scenes : array()) as $page) {
        if (!is_array($page->layers ?? null)) {
            continue;
        }

        $layers = array();

        foreach ($page->layers as $layer) {
            $src = !empty($layer->loop3d) ? (string) ($layer->src ?? '') : '';
            $file = (strpos($src, 'loop3d:') === 0) ? ($loops[substr($src, 7)] ?? null) : null;

            if ($file === false) {
                continue;
            }

            if ($file) {
                $layer->src = $file['url'];
                $layer->fileId = $file['id'];
                $layer->name = $file['name'];
            }

            $layers[] = $layer;
        }

        $page->layers = $layers;
    }
}

// ── The Artifact Canvas's side ───────────────────────────────────────────────

/**
 * Action drawing3d_loop: a loop ordered, answered at once.
 *
 *   { scene: JSON text, the movements in it; seconds: int }
 *     -> { status, drawing: pg_drawing_3d_loop_told()'s }
 *
 * @return array array(payload, HTTP status)
 */
function pg_image_editor_action_drawing3d_loop($request, $user)
{
    $read = array('id' => '', 'result' => 'busy', 'wait' => 60, 'body' => new stdClass(), 'fault' => '');

    if (!function_exists('waf_rate_exceeded') || !waf_rate_exceeded('drawing_3d|' . (int) $user['id'], 'drawing_3d', PG_DRAWING_3D_PER_MINUTE, 60)) {
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_write_close();
        }

        // Text, never the request's arrays: an empty {} would go out as [].
        $scene = (is_string($request['scene'] ?? null) && (strlen($request['scene']) <= PG_DRAWING_3D_SCENE_BYTES)) ? $request['scene'] : '';
        $read = pg_drawing_3d_order('loop', $scene, pg_drawing_3d_loop_fields(json_decode($scene), $request['seconds'] ?? 0));
    }

    return pg_image_editor_drawing3d_answer(pg_drawing_3d_loop_told($read));
}

/**
 * Action drawing3d_loop_read: how far a loop is.
 *
 *   { id: string } -> { status, drawing: pg_drawing_3d_loop_told()'s }
 *
 * @return array array(payload, HTTP status)
 */
function pg_image_editor_action_drawing3d_loop_read($request, $user)
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        session_write_close();
    }

    $id = is_string($request['id'] ?? null) ? $request['id'] : '';

    // The server lays a loop an assistant asked for unless a canvas does.
    if (pg_drawing_3d_kept($id) !== null) {
        pg_drawing_3d_loop_watched($id, true);
    }

    return pg_image_editor_drawing3d_answer(pg_drawing_3d_loop_told(pg_drawing_3d_read($id, 0)));
}

/**
 * Action drawing3d_loop_file: a finished loop without a ground, its bytes,
 * for the canvas whose save has not made it a file yet.
 *
 *   { id: string } -> the animated WebP
 *
 * @return array array(payload, HTTP status)
 */
function pg_image_editor_action_drawing3d_loop_file($request, $user)
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        session_write_close();
    }

    $file = is_string($request['id'] ?? null) ? pg_drawing_3d_loop_file($request['id'], 'loop') : array('result' => 'missing', 'bytes' => '');

    if (($file['result'] !== 'ok') || !pg_drawing_3d_file_fits($file['bytes'], 'image/webp')) {
        return pg_image_editor_refusal(lang('The loop is no longer kept. Make it again.'));
    }

    return array(array('data' => $file['bytes'], 'type' => 'image/webp'), 200);
}

/**
 * Action drawing3d_loop_stop: a loop nobody waits for any more. One that has
 * ended stays: another window may be about to take it.
 *
 *   { id: string } -> { status }
 *
 * @return array array(payload, HTTP status)
 */
function pg_image_editor_action_drawing3d_loop_stop($request, $user)
{
    $id = is_string($request['id'] ?? null) ? $request['id'] : '';
    $kept = pg_drawing_3d_kept($id);

    if (($kept !== null) && ($kept->kind === 'loop') && !isset($kept->answer)
        && !(function_exists('waf_rate_exceeded') && waf_rate_exceeded('drawing_3d_stop|' . (int) $user['id'], 'drawing_3d_stop', PG_DRAWING_3D_PER_MINUTE, 60))) {
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_write_close();
        }

        pg_drawing_3d_stop($id);
    }

    return array(array('status' => 'success'), 200);
}

/**
 * Action drawing3d_loop_place: a finished loop with a ground into Files,
 * beside the open file or in the folder of a canvas not saved yet, as a
 * video from this computer lands (pg_image_editor_upload_place()).
 *
 *   { id: string, file_id | folder_id, name?: string }
 *     -> { status, id, name, url }
 *
 * @return array array(payload, HTTP status)
 */
function pg_image_editor_action_drawing3d_loop_place($request, $user)
{
    $folder = (int) ($request['folder_id'] ?? 0);

    if ((int) ($request['file_id'] ?? 0) > 0) {
        list($refusal, $folder) = pg_image_editor_upload_folder((int) $request['file_id'], $user);

        if ($refusal) {
            return $refusal;
        }
    }

    if ($folder <= 0) {
        return pg_image_editor_refusal(lang('Invalid request.'));
    }

    if (!check_edit_access($folder) || pg_folder_binned($folder)) {
        return pg_image_editor_refusal(lang('Access denied'), 403);
    }

    if (session_status() === PHP_SESSION_ACTIVE) {
        session_write_close();
    }

    pg_time_limit(120);
    $id = is_string($request['id'] ?? null) ? $request['id'] : '';
    $file = pg_drawing_3d_loop_file($id, 'loop');

    if (($file['result'] !== 'ok') || !pg_drawing_3d_file_fits($file['bytes'], 'video/mp4')) {
        return pg_image_editor_refusal(lang('The drawing was not finished.'));
    }

    // The site's own bound. PHP's is one for what a browser sends.
    $most = pg_image_editor_upload_max_mb();

    if (($most > 0) && (strlen($file['bytes']) > $most * 1048576)) {
        return pg_image_editor_refusal(lang(array('string' => 'The file is larger than {var:1} MB.', 'vars' => array($most))), 413);
    }

    $stem = is_string($request['name'] ?? null) ? pg_file_name_stem(trim($request['name'])) : '';
    $placed = pg_drawing_3d_loop_put($id, $file['bytes'], 'mp4', ($stem !== '') ? $stem : lang('3D drawing'), $folder, $user);

    return $placed ? array(array('status' => 'success') + $placed, 200) : pg_image_editor_refusal(lang('Sorry, the file could not be saved.'));
}

/**
 * The fold "Movement": labels.
 *
 * @return array key => translated text
 */
function pg_image_editor_strings_drawing3dloop()
{
    return array(
        'drawing3dMove'        => lang('Movement'),
        'drawing3dMove_'       => lang('None'),
        'drawing3dMove_float'  => lang('Floating'),
        'drawing3dMove_spin'   => lang('Spin'),
        'drawing3dMove_sway'   => lang('Sway'),
        'drawing3dMove_swing'  => lang('Swing'),
        'drawing3dMove_pulse'  => lang('Pulse'),
        'drawing3dMove_hop'    => lang('Hop'),
        'drawing3dMoveWords'   => lang('Words on this thing stay where they are while it moves.'),
        'drawing3dLoopLength'  => lang('Length'),
        'drawing3dLoopUnit'    => lang('s'),
        'drawing3dLoopMake'    => lang('Make the loop'),
        'drawing3dLoopTakes'   => lang('Takes one to four minutes.'),
        'drawing3dLoopNoMove'  => lang('Choose a movement first.'),
        'drawing3dLoopNoFiles' => lang('A loop is kept in Files: save this canvas in the File Manager first.'),
        'drawing3dLoopPlain'   => lang('A drawing that is cropped, mirrored, faded or has a filter stays a still.'),
        'drawing3dLoopLater'   => lang('Wait until the drawing itself is drawn.'),
        'drawing3dLoopStop'    => lang('Stop the loop'),
        'drawing3dLoopRemove'  => lang('Remove the loop'),
        'drawing3dLoopWaits'   => lang('The loop is waiting for its turn…'),
        'drawing3dLoopRuns'    => lang('Making the loop…'),
        'drawing3dLoopStep'    => lang('Making the loop: picture {n} of {of}'),
        'drawing3dLoopTab'     => lang('Save the canvas and you may close it: the loop is taken up when it is opened again.'),
        'drawing3dLoopReady'   => lang('The loop lies on the drawing: play it in Animate.'),
        'drawing3dLoopLies'    => lang('The loop lies on the drawing: play it in Animate. Save lays it beside the canvas as a file too.'),
        'drawing3dLoopSave'    => lang('The loop is ready. Save lays it beside the canvas as a file.'),
        'drawing3dLoopFile'    => lang('The loop is in Files: {name}'),
        'drawing3dLoopOld'     => lang('The drawing has changed since its loop was made. Make it again.'),
        'drawing3dLoopLost'    => lang('The loop is no longer kept. Make it again.'),
    );
}
