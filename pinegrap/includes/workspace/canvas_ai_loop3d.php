<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - a 3D drawing an assistant makes move: draw_3d with seconds
 * (canvas_ai_drawing3d.php) notes the loop on its draft, and it is made once
 * the draft is placed. On the open Artifact Canvas the canvas orders and
 * lays it itself (pg_image_editor_drawing3dloop.js). On a design of a talk
 * the server orders it as the design is kept, a piece of the talk waits for
 * it (assistant_talk_pieces.php, way "address": nobody here draws, the
 * drawing service does) and its file becomes a version of the design: a
 * video layer over the drawing, without a ground of an animated picture.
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

require_once(PG_FUNCTIONS_DIR . '/includes/fn/drawing_3d_loop.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/canvas_ai_drawing3d.php');

// How long the server leaves a finished loop to an open canvas that asked
// after it, and how often one that cannot be kept is tried.
if (!defined('WS_CANVAS_LOOP3D_WATCHED')) {
    define('WS_CANVAS_LOOP3D_WATCHED', 60);
}

if (!defined('WS_CANVAS_LOOP3D_TRIES')) {
    define('WS_CANVAS_LOOP3D_TRIES', 5);
}

// ── The draft ────────────────────────────────────────────────────────────────

/**
 * What the parameter seconds of draw_3d is for. Pure.
 *
 * @return string
 */
function ws_canvas_loop3d_about()
{
    return 'Only when the person asked for something that moves: the length of a short loop of the drawing, ' . PG_DRAWING_3D_LOOP_LEAST . ' to ' . PG_DRAWING_3D_LOOP_MOST
        . ', 4 when they named none. Read read_3d_guide with part movement first and give one or two things a move in the recipe. The loop is made after the draft is placed and takes one to four minutes; it has no sound. '
        . 'A drawing whose loop is made loses it when it is drawn again: give seconds again to keep it moving.';
}

/**
 * draw_3d with or without a loop: the draft drawn as ever, the seconds noted
 * beside it. A draft of the answer changed without seconds keeps its own.
 *
 * @param array $row
 * @param array $state   by reference
 * @param array $args
 * @param array $file    the request's work file, canvas_asked the canvas
 * @param array $context pg_drawing_3d_call()'s; files: whether the canvas
 *                       can keep a loop, asked of the request without it
 * @return array ws_canvas_ai_drawing_draw()'s with loop, what is told of it
 */
function ws_canvas_loop3d_draw($row, &$state, $args, $file, array $context)
{
    $from = is_string($args['from'] ?? null) ? trim($args['from']) : '';
    $asked = $args['seconds'] ?? null;
    $seconds = ($asked === null) ? (int) ($file['drawings3d'][$from]['seconds'] ?? 0) : $asked;

    if ($seconds === 0) {
        return ws_canvas_ai_drawing_draw($row, $state, $args, $file, $context);
    }

    if ($asked !== null) {
        $refused = ws_canvas_loop3d_refusal($asked, $args, $context['files'] ?? ws_canvas_loop3d_files($row, $file['canvas_asked']), $context);

        if ($refused !== null) {
            return $refused;
        }
    }

    $told = ws_canvas_ai_drawing_draw($row, $state, $args, $file, $context);

    if (isset($told['error'])) {
        return $told;
    }

    $draft = ws_talk_work_file((int) $row['id'])['drawings3d'][$told['drawing']] ?? array();
    $scene = pg_drawing_3d_kept((string) ($draft['id'] ?? ''), $context)->answer->result->scene ?? null;

    if (($scene !== null) && !pg_drawing_3d_loop_moves($scene)) {
        return $told + array('loop' => ws_canvas_loop3d_still_text());
    }

    ws_talk_work_file_change((int) $row['id'], function ($file) use ($told, $seconds) {
        if (isset($file['drawings3d'][$told['drawing']])) {
            $file['drawings3d'][$told['drawing']]['seconds'] = (int) $seconds;
        }

        return $file;
    });

    return $told + array('loop' => ws_canvas_loop3d_text((int) $seconds, ($scene->stage->transparent ?? null) === true, isset($file['canvas_asked']['files'])));
}

/**
 * Whether the canvas a draft is for can keep a loop: the open canvas says it
 * of itself, a design of a talk can, a channel's canvas cannot.
 *
 * @param array $row
 * @param array $asked the canvas (ws_talk_canvas_asked(), ws_canvas_design3d_asked())
 * @return bool
 */
function ws_canvas_loop3d_files($row, $asked)
{
    if (isset($asked['files'])) {
        return $asked['files'] === true;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assistant_windows.php');

    return in_array(ws_assistant_window_of($row), array('talk', 'canvas'), true);
}

/**
 * Why a loop cannot be asked for, before anything is drawn; null when it can.
 *
 * @param mixed $seconds
 * @param array $args
 * @param bool  $files   the canvas can keep one
 * @param array $context
 * @return array|null error, code, field, wait
 */
function ws_canvas_loop3d_refusal($seconds, $args, $files, array $context)
{
    $refuse = function ($error, $more = array()) {
        return $more + array('error' => $error, 'code' => 'invalid', 'field' => 'seconds');
    };

    if (!$files) {
        return $refuse('A loop cannot be made here: it is kept in Files, and this canvas has none. Draw it without seconds, as a still, and tell the person in one plain sentence that a drawing moves only on a canvas saved in the File Manager or on a design of their talk with you. Promise no loop. Nothing was drawn.');
    }

    if (!is_int($seconds) || ($seconds < PG_DRAWING_3D_LOOP_LEAST) || ($seconds > PG_DRAWING_3D_LOOP_MOST)) {
        return $refuse('seconds is a whole number from ' . PG_DRAWING_3D_LOOP_LEAST . ' to ' . PG_DRAWING_3D_LOOP_MOST . '. Nothing was drawn.');
    }

    $scene = (($args['from'] ?? '') === '') ? ws_canvas_ai_drawing_json($args['scene'] ?? '') : null;

    if (($scene !== null) && !pg_drawing_3d_loop_moves($scene)) {
        return $refuse(ws_canvas_loop3d_still_text() . ' Nothing was drawn.');
    }

    $state = pg_drawing_3d_state($context);
    $now = (int) ($context['now'] ?? time());
    $by = pg_drawing_3d_used_by($state, 'long', $now);

    if ($by !== '') {
        $until = max($state['used_until']['long'], ($state['resets_at'] > $now) ? $state['resets_at'] : 0);

        return $refuse('No loop can be made now: ' . pg_drawing_3d_used_text($by, ($until > $now) ? call_user_func($context['clock'] ?? 'pg_drawing_3d_clock', $until) : '')
            . ' Draw it without seconds, as a still, and tell the person so in one plain sentence. Nothing was drawn.', array('code' => 'used', 'wait' => max(0, $until - $now)));
    }

    return null;
}

/**
 * What is told of a recipe in which nothing moves. Pure.
 *
 * @return string
 */
function ws_canvas_loop3d_still_text()
{
    return 'Nothing in this recipe moves, so no loop can be made of it: give one or two things a move, as read_3d_guide with part movement says, and ask with seconds again.';
}

/**
 * What an assistant is told of the loop to come. Pure.
 *
 * @param int  $seconds
 * @param bool $clear without a ground
 * @param bool $open  for the open canvas
 * @return string
 */
function ws_canvas_loop3d_text($seconds, $clear, $open)
{
    return 'A loop of ' . $seconds . ' seconds is made by itself once the drawing is placed, in one to four minutes. '
        . 'It then plays on the canvas over the drawing, beneath the words, which do not move.'
        . ($clear ? ' This drawing has no ground: the loop keeps its transparency and becomes a file beside the canvas too' . ($open ? ' when the person saves it' : '') . ', for a page.' : '')
        . ' Say that it is still being made, never that it is there.';
}

/**
 * The loop a draft's layer waits for: want is a word of the canvas's own
 * until the loop is ordered. Pure but for the word.
 *
 * @param array $draft drawings3d's: id, seconds
 * @return array seconds, of, want
 */
function ws_canvas_loop3d_field($draft)
{
    return array('seconds' => (int) $draft['seconds'], 'of' => (string) $draft['id'], 'want' => 'new-' . bin2hex(random_bytes(6)));
}

// ── A design of a talk ───────────────────────────────────────────────────────

/**
 * Orders the loops the drawings just put on a design wait for, before the
 * design is kept, so that it is kept with their ids. One that cannot be had
 * leaves its drawing a still.
 *
 * @param object     $doc     decoded as objects; its layers are changed
 * @param array      $context pg_drawing_3d_call()'s
 * @param array|null $was     the design before an edit, decoded as arrays
 * @return array ids (string[]), told (what the assistant is told, '' for
 *               nothing)
 */
function ws_canvas_loop3d_order($doc, array $context = array(), $was = null)
{
    $ids = array();
    $told = array();

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/canvas_ai_design3d.php');
    foreach (ws_canvas_design3d_layers($doc) as $layer) {
        $loop = $layer->drawing3d->loop ?? null;

        if (!($loop instanceof stdClass) || !is_string($loop->want ?? null) || (strncmp($loop->want, 'new-', 4) !== 0)) {
            continue;
        }

        $scene = pg_drawing_3d_loop_scene($layer->drawing3d);
        $clear = ($scene->stage->transparent ?? null) === true;
        $why = 'a drawing that is cropped, mirrored, faded or has a filter stays a still.';

        if ($clear || pg_drawing_3d_loop_plain($layer)) {
            $read = pg_drawing_3d_order('loop', $scene, pg_drawing_3d_loop_fields($scene, $loop->seconds ?? 0), 0, $context);
            $answer = pg_drawing_3d_told(array('result' => ($read['result'] === 'done') ? 'running' : $read['result']) + $read, $context);
            $why = trim($answer['message'] . ' ' . $answer['details']);

            // Nobody there for a moment: it is asked for again.
            if (in_array($answer['state'], array('running', 'busy', 'away'), true)) {
                $loop->want = $read['id'];
                $loop->of = $layer->drawing3d->id;
                $ids[] = $read['id'];

                continue;
            }
        }

        ws_canvas_loop3d_let_go($layer);
        $told[] = 'No loop is made: ' . $why . ' The drawing stays a still; say so in one plain sentence.';
    }

    $ids = array_values(array_unique($ids));

    if (!$ids && !$told && ws_canvas_loop3d_lost($was, $doc)) {
        $told[] = 'The loop belonged to the drawing as it was and is gone: tell the person that the drawing is a still now, and offer to make it move again (draw_3d with seconds, then redraw).';
    }

    return array('ids' => $ids, 'told' => implode(' ', array_unique($told)) . ($ids ? ($told ? ' ' : '') . 'The loop is being made and appears on the design by itself: say that it is still to come.' : ''));
}

/**
 * Whether an edit drew a drawing again that had a loop or waited for one,
 * and has none now. Pure.
 *
 * @param array|null $was decoded as arrays
 * @param object     $doc decoded as objects
 * @return bool
 */
function ws_canvas_loop3d_lost($was, $doc)
{
    $had = array();

    foreach ((array) ($was['layers'] ?? array()) as $layer) {
        if (!empty($layer['drawing3d']['loop']['of'])) {
            $had[(string) $layer['id']] = true;
        }
    }

    foreach (is_array($doc->layers ?? null) ? $doc->layers : array() as $layer) {
        if (isset($had[(string) ($layer->id ?? '')], $layer->drawing3d) && empty($layer->drawing3d->loop->of)) {
            return true;
        }
    }

    return false;
}

/**
 * A drawing that no longer waits for its loop; one it has already stays.
 * Pure.
 *
 * @param stdClass $layer
 * @return void
 */
function ws_canvas_loop3d_let_go(stdClass $layer)
{
    unset($layer->drawing3d->loop->want);

    if (!isset($layer->drawing3d->loop->made)) {
        unset($layer->drawing3d->loop->of);
    }
}

/**
 * Loops of a design that was not kept.
 *
 * @param string[] $ids
 * @param array    $context
 * @return void
 */
function ws_canvas_loop3d_stop($ids, array $context = array())
{
    foreach ($ids as $id) {
        pg_drawing_3d_stop($id, $context);
    }
}

/**
 * The pieces that wait for the loops of a design just kept.
 *
 * @param array    $row     the request
 * @param array    $message the design's
 * @param int      $user_id the person who asked
 * @param string[] $ids
 * @return void
 */
function ws_canvas_loop3d_wait($row, $message, $user_id, $ids)
{
    foreach ($ids as $id) {
        ws_talk_piece_add((int) $user_id, array('kind' => 'loop', 'way' => 'address', 'channel' => (int) $message['channel_id'], 'task' => 0, 'request' => (int) $row['id'],
            'message' => (int) $message['id'], 'file_id' => (int) $message['file_id'], 'loop' => $id, 'count' => 0, 'next' => 0, 'tries' => 0));
    }
}

/**
 * A line of the work list for a loop that is waited for. Pure but for lang().
 *
 * @param array $piece
 * @return array text, ok, run, wait, note
 */
function ws_canvas_loop3d_row($piece)
{
    $counts = (int) ($piece['count'] ?? 0) > 0;

    return array(
        'text' => $counts ? strtr(lang('Making the loop: picture {n} of {of}'), array('{n}' => (string) (int) $piece['done'], '{of}' => (string) (int) $piece['count'])) : lang('The loop is waiting for its turn…'),
        'ok' => true, 'run' => $counts, 'wait' => !$counts, 'note' => lang('Takes one to four minutes.'),
    );
}

// ── Waiting for it ───────────────────────────────────────────────────────────

/**
 * Asks after the loops a person's pieces wait for, each at most every three
 * seconds, every ten after its first minute, and lays those that are done.
 *
 * @param int   $user_id
 * @param array $context pg_drawing_3d_call()'s; canvas, keep, put: in place
 *                       of ws_canvas_loop3d_canvas(), _keep() and
 *                       pg_drawing_3d_loop_put()
 * @return void
 */
function ws_canvas_loop3d_run($user_id, array $context = array())
{
    $now = (int) ($context['now'] ?? time());

    foreach (ws_talk_pieces_read($user_id) as $piece) {
        if (($piece['way'] !== 'address') || ($piece['state'] !== 'waiting') || ws_talk_piece_expired($piece, $now)) {
            continue;
        }

        // Two tabs ask at once: one of them has the piece for a minute.
        $mine = false;
        ws_talk_piece_change($user_id, (string) $piece['id'], function ($p) use ($now, &$mine) {
            $mine = (int) ($p['next'] ?? 0) <= $now;

            return $mine ? array('next' => $now + 60) + $p : $p;
        });

        if (!$mine) {
            continue;
        }

        $more = ws_canvas_loop3d_step($user_id, $piece, $context);

        if ($more !== null) {
            ws_talk_piece_change($user_id, (string) $piece['id'], function ($p) use ($more, $now, $piece) {
                $often = ($now - (int) $piece['made'] < 60) ? 3 : 10;

                return array('next' => $now + max($often, min(300, (int) ($more['wait'] ?? 0)))) + array_diff_key($more, array('wait' => 1)) + $p;
            });
        }
    }
}

/**
 * One question after a loop, and what follows from the answer.
 *
 * @param int   $user_id
 * @param array $piece
 * @param array $context
 * @return array|null what changes in a piece that goes on waiting (wait:
 *                    the seconds until it is asked again); null: it ended
 */
function ws_canvas_loop3d_step($user_id, $piece, array $context)
{
    $id = (string) $piece['loop'];
    $canvas = call_user_func($context['canvas'] ?? 'ws_canvas_loop3d_canvas', $user_id, $piece);

    // The design is gone, or its asker may no longer write there.
    if ($canvas === null) {
        pg_drawing_3d_stop($id, $context);
        ws_talk_piece_close($user_id, $piece, 'piece_stopped');

        return null;
    }

    $found = ws_canvas_loop3d_found($canvas['doc'], $id);

    if (!$found['wait']) {
        // An open canvas laid it and was saved, or the drawing changed.
        if (!$found['made']) {
            pg_drawing_3d_stop($id, $context);
        }

        ws_talk_piece_close($user_id, $piece, $found['made'] ? 'piece_drawn' : 'piece_stopped');

        return null;
    }

    $told = pg_drawing_3d_loop_told(pg_drawing_3d_read($id, 0, $context), $context);

    if (in_array($told['state'], array('running', 'busy', 'away'), true)) {
        return (is_array($told['step'] ?? null) ? array('done' => $told['step'][0], 'count' => $told['step'][1]) : array()) + array('wait' => $told['wait']);
    }

    // An open canvas that asked after it lays it itself, without a version
    // made behind the back of the person who works there.
    if (($told['state'] === 'done') && (pg_drawing_3d_loop_watched($id, false, $context) < WS_CANVAS_LOOP3D_WATCHED)) {
        return array('done' => (int) $piece['count'], 'wait' => 10);
    }

    $made = ($told['state'] === 'done') ? ws_canvas_loop3d_file($user_id, $canvas, $id, $told['loop'], $context) : false;
    $tries = (int) ($piece['tries'] ?? 0) + 1;

    if (($made === null) && ($tries < WS_CANVAS_LOOP3D_TRIES)) {
        return array('tries' => $tries, 'wait' => 30);
    }

    // The file took its time: the design as it stands now.
    $canvas = call_user_func($context['canvas'] ?? 'ws_canvas_loop3d_canvas', $user_id, $piece);

    if (($canvas === null) || !ws_canvas_loop3d_laid($canvas['doc'], $id, $made ?: null)) {
        return array('wait' => 0);
    }

    if (!call_user_func($context['keep'] ?? 'ws_canvas_loop3d_keep', $user_id, $piece, $canvas) && ($tries < WS_CANVAS_LOOP3D_TRIES)) {
        return array('tries' => $tries, 'wait' => 0);
    }

    ws_talk_piece_close($user_id, $piece, $made ? 'piece_drawn' : (($told['state'] === 'used') ? 'piece_used' : 'piece_failed'));

    return null;
}

/**
 * The drawings of a design that wait for a loop, and whether one has it.
 * Pure.
 *
 * @param object $doc
 * @param string $id
 * @return array wait (stdClass[]), made (bool)
 */
function ws_canvas_loop3d_found($doc, $id)
{
    $found = array('wait' => array(), 'made' => false);

    foreach (ws_canvas_design3d_layers($doc) as $layer) {
        if (!pg_drawing_3d_loop_stands($layer)) {
            continue;
        }

        if (($layer->drawing3d->loop->want ?? null) === $id) {
            $found['wait'][] = $layer;
        } elseif (($layer->drawing3d->loop->made->id ?? null) === $id) {
            $found['made'] = true;
        }
    }

    return $found;
}

/**
 * A finished loop on every drawing of a design that waits for it, in every
 * scene; without one they wait no longer. Pure.
 *
 * @param object     $doc  its layers are changed
 * @param string     $id
 * @param array|null $made id, clear, film, seconds, width, height, fileId, name, url
 * @return bool whether a drawing waited for it
 */
function ws_canvas_loop3d_laid($doc, $id, $made)
{
    $any = false;

    foreach (array_merge(array($doc), is_array($doc->scenes ?? null) ? $doc->scenes : array()) as $page) {
        foreach (is_array($page->layers ?? null) ? $page->layers : array() as $layer) {
            if (!pg_drawing_3d_loop_stands($layer) || (($layer->drawing3d->loop->want ?? null) !== $id)) {
                continue;
            }

            $any = true;

            if ($made === null) {
                ws_canvas_loop3d_let_go($layer);
                continue;
            }

            unset($layer->drawing3d->loop->want);
            $layer->drawing3d->loop->made = (object) $made;
            pg_drawing_3d_loop_lay($page, $layer);
        }
    }

    return $any;
}

/**
 * A finished loop as a file beside its design: an MP4, or without a ground a
 * WebP and its still, as a save of the canvas lays them.
 *
 * @param int    $user_id
 * @param array  $canvas ws_canvas_loop3d_canvas()
 * @param string $id
 * @param array  $loop   pg_drawing_3d_loop_told()'s
 * @param array  $context
 * @return array|false|null what the drawing keeps of it; false when it can
 *                          never be kept, null when it could not be now
 */
function ws_canvas_loop3d_file($user_id, $canvas, $id, $loop, array $context)
{
    pg_time_limit(120);
    $file = pg_drawing_3d_loop_file($id, 'loop', $context);

    if ($file['result'] !== 'ok') {
        return null;
    }

    if (!pg_drawing_3d_file_fits($file['bytes'], $loop['clear'] ? 'image/webp' : 'video/mp4')) {
        return false;
    }

    pg_picture_load();

    // The site's own bound, as for a loop a canvas lays.
    $most = $loop['clear'] ? 0 : (int) ($context['most'] ?? pg_image_editor_upload_max_mb());

    if (($most > 0) && (strlen($file['bytes']) > $most * 1048576)) {
        return false;
    }

    $still = $loop['clear'] ? pg_drawing_3d_loop_file($id, 'still', $context)['bytes'] : '';
    $user = array('id' => (int) $user_id);
    $put = $context['put'] ?? function ($id, $bytes, $type, $stem, $folder, $user, $still) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/canvas_ai_photos.php');

        return ws_canvas_ai_photo_as($user, function () use ($id, $bytes, $type, $stem, $folder, $user, $still) {
            return pg_drawing_3d_loop_put($id, $bytes, $type, $stem, $folder, $user, $still);
        });
    };
    $placed = call_user_func($put, $id, $file['bytes'], $loop['clear'] ? 'webp' : 'mp4', pg_file_name_stem((string) $canvas['name']), (int) $canvas['folder'], $user, $still);

    return $placed ? array('id' => $id) + ($loop['clear'] ? array('clear' => true, 'film' => true) : array())
        + array('seconds' => $loop['seconds'], 'width' => $loop['width'], 'height' => $loop['height'], 'fileId' => (int) $placed['id'], 'name' => $placed['name'], 'url' => $placed['url']) : null;
}

/**
 * The design a piece waits for, as it stands now.
 *
 * @param int   $user_id
 * @param array $piece
 * @return array|null doc (decoded as objects), version, source, message,
 *                    folder, name; null when it is gone or its asker may not
 *                    write there
 */
function ws_canvas_loop3d_canvas($user_id, $piece)
{
    ws_ai_cards_load();
    $asker = ws_ai_viewer((int) $user_id);
    $channel = ws_channel((int) $piece['channel']);
    $message = ws_message((int) $piece['message']);

    if (!$asker || !$channel || !$message || ((int) $message['deleted_at'] > 0) || ((int) $message['channel_id'] !== (int) $piece['channel'])
        || ((int) $message['file_id'] !== (int) $piece['file_id']) || !ws_talk_answer_writer($asker, $channel)) {
        return null;
    }

    $file = db_item("SELECT name, folder FROM files WHERE id = '" . (int) $piece['file_id'] . "'");
    $doc = $file ? ws_canvas_open_doc((int) $piece['file_id']) : null;

    pg_picture_load();

    $newest = $doc ? pg_file_versions_newest((int) $piece['file_id']) : null;

    return ($newest && !pg_folder_binned((int) $file['folder'])) ? array('doc' => $doc, 'version' => (int) $newest['version_no'], 'source' => (string) $newest['source'],
        'message' => $message, 'folder' => (int) $file['folder'], 'name' => (string) $file['name']) : null;
}

/**
 * A design kept with its loop, as a new version over the one it was read
 * from. Its picture stands as it is: the drawing is the loop's still.
 *
 * @param int   $user_id
 * @param array $piece
 * @param array $canvas ws_canvas_loop3d_canvas(), its document changed
 * @return bool false when another version came since
 */
function ws_canvas_loop3d_keep($user_id, $piece, $canvas)
{
    $doc = $canvas['doc'];
    $pending = ws_canvas_doc_pending($doc, $canvas['source']);

    // A mark a person's save carried along would have it drawn once more.
    if (!$pending && (($doc->picture ?? '') === 'pending')) {
        unset($doc->picture);
    }

    pg_picture_load();

    if (!pg_image_editor_canvas_keep((int) $piece['file_id'], $doc, (int) $user_id, 'agent', false, $canvas['version'])) {
        return false;
    }

    pg_file_versions_prune((int) $piece['file_id']);

    if ($pending) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/canvas_draw.php');
        ws_canvas_draw_now($canvas['message']);
        ws_talk_design_pending(array('id' => (int) $piece['request'], 'channel_id' => (int) $piece['channel']), $canvas['message'], (int) $user_id);
    }

    ws_message_touch((int) $canvas['message']['id']);

    return true;
}
