<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace: the pieces an assistant makes in a person's talk that are
 * drawn in the background, a picture the server could not draw, a video or
 * the loop of a 3D drawing (made at the drawing service, "address"): by the server where the host can, else by an open panel tab of
 * that person, which draws it off screen with the Artifact Canvas's own
 * renderer and posts it once.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

/** How long a piece waits to be drawn before its request ends, seconds. */
if (!defined('WS_TALK_PIECE_WAIT')) {
    define('WS_TALK_PIECE_WAIT', 86400);
}

/** How long a tab's hold on the piece it draws lasts without a word, seconds. */
if (!defined('WS_TALK_PIECE_HOLD')) {
    define('WS_TALK_PIECE_HOLD', 30);
}

/** The longest edge of a video the talk makes, pixels. */
if (!defined('WS_TALK_VIDEO_EDGE')) {
    define('WS_TALK_VIDEO_EDGE', 1280);
}

/** The frames a second of a video the talk makes, when its length allows. */
if (!defined('WS_TALK_VIDEO_FPS')) {
    define('WS_TALK_VIDEO_FPS', 30);
}

/** The fewest frames a second a video is made with. */
if (!defined('WS_TALK_VIDEO_FPS_MIN')) {
    define('WS_TALK_VIDEO_FPS_MIN', 12);
}

/**
 * The limits a video keeps on both ways, the server's own: its frames and
 * its frames times pixels (pg_image_draw_limits()), the encode's time and
 * the file's size (pg_ffmpeg_limits()). Pure.
 *
 * @return array frames, footage, seconds, bytes
 */
function ws_talk_video_limits()
{
    return array('frames' => 450, 'footage' => 200000000, 'seconds' => 60, 'bytes' => 256 * 1024 * 1024);
}

/**
 * The frames a video of $ms milliseconds is made with: 30 a second, fewer
 * for a longer one so it stays within the limit, never under 12. Pure.
 *
 * @param float $ms the timeline's length
 * @return array error ('' | still | long), fps, count
 */
function ws_talk_video_frames($ms)
{
    $ms = (float) $ms;
    $limits = ws_talk_video_limits();

    if ($ms <= 0) {
        return array('error' => 'still', 'fps' => 0, 'count' => 0);
    }

    $fps = (int) min(WS_TALK_VIDEO_FPS, floor($limits['frames'] * 1000 / $ms));

    if ($fps < WS_TALK_VIDEO_FPS_MIN) {
        return array('error' => 'long', 'fps' => 0, 'count' => 0);
    }

    return array('error' => '', 'fps' => $fps, 'count' => max(1, (int) round($ms * $fps / 1000)));
}

/**
 * How long a canvas's video lasts, 0 for one that shows nothing: a canvas
 * where nothing moves and no sound is heard, as the editor's Save animation
 * asks it. A sound the server cannot tell of may be heard. Pure.
 *
 * @param array $doc the canvas document, arrays
 * @return float ms
 */
function ws_talk_video_total($doc)
{
    $total = pg_picture_motion_total($doc);

    return (pg_picture_motion_moves($doc) || (pg_picture_tr_mix_plan($doc, $total) !== array())) ? $total : 0.0;
}

/**
 * The save a video is made with, as the Artifact Canvas's Save animation
 * keeps one (edge, fps, loop, dither, sound): the board's longest edge up
 * to 1280 pixels, smaller where its frames would pass the server's bound of
 * frames times pixels (pg_image_draw_limits()'s footage), which the tab
 * keeps too. Pure.
 *
 * @param array $doc   the canvas document, arrays
 * @param int   $fps
 * @param int   $count the frames
 * @return array|null null for a document with no board
 */
function ws_talk_video_save($doc, $fps, $count)
{
    $board = (is_array($doc) && is_array($doc['artboard'] ?? null)) ? $doc['artboard'] : array();
    $width = (float) ($board['width'] ?? 0);
    $height = (float) ($board['height'] ?? 0);

    if (($width <= 0) || ($height <= 0)) {
        return null;
    }

    $long = max($width, $height);
    $fit = sqrt(ws_talk_video_limits()['footage'] / max(1, (int) $count) / ($width * $height));
    $edge = (int) floor($long * min(1, $fit, WS_TALK_VIDEO_EDGE / $long));

    return array('edge' => max(16, $edge - ($edge & 1)), 'fps' => (int) $fps, 'loop' => 0, 'dither' => true, 'sound' => true);
}

/**
 * Which way a piece is drawn: by the server when it can draw it whole,
 * else by an open panel tab of the person who asked. Pure.
 *
 * @param array $can kind (picture | video), shapes (the server draws every
 *                   part), encoder (ffmpeg makes the format), fits (the
 *                   frames are within the server's bound), sound (every
 *                   sound is read on this disk)
 * @return string server | tab
 */
function ws_talk_piece_way($can)
{
    if (((string) ($can['kind'] ?? '') !== 'video') || empty($can['shapes'])) {
        return 'tab';
    }

    return (!empty($can['encoder']) && !empty($can['fits']) && !empty($can['sound'])) ? 'server' : 'tab';
}

/**
 * Whether a piece still waits after its day: a waiting piece made more
 * than WS_TALK_PIECE_WAIT seconds ago is ended. Pure.
 *
 * @param array $piece
 * @param int   $now
 * @return bool
 */
function ws_talk_piece_expired($piece, $now)
{
    return ((string) ($piece['state'] ?? '') === 'waiting') && ((int) ($piece['made'] ?? 0) + WS_TALK_PIECE_WAIT < (int) $now);
}

/**
 * Whether a tab holds a piece now: it said how far it got less than
 * WS_TALK_PIECE_HOLD seconds ago. A tab closed mid-drawing stops saying
 * it, so another takes the piece. Pure.
 *
 * @param array $piece
 * @param int   $now
 * @return bool
 */
function ws_talk_piece_held($piece, $now)
{
    return ((int) ($piece['tab_at'] ?? 0) > 0) && ((int) $piece['tab_at'] + WS_TALK_PIECE_HOLD >= (int) $now);
}

/**
 * The pieces a tab of the person may take: their own list only, the
 * talk's, waiting, left to a tab, not past their day and held by no other
 * tab. $drawing (the piece this tab draws) is offered again to it. Pure.
 *
 * @param array[] $pieces     the person's list (ws_talk_pieces_read())
 * @param int     $channel_id the talk
 * @param int     $now
 * @param string  $drawing    the piece this tab says it draws, '' for none
 * @return array[] id, kind
 */
function ws_talk_pieces_offered($pieces, $channel_id, $now, $drawing = '')
{
    $out = array();

    foreach ((array) $pieces as $piece) {
        $id = (string) ($piece['id'] ?? '');

        if (((int) ($piece['channel'] ?? 0) !== (int) $channel_id) || ((string) ($piece['state'] ?? '') !== 'waiting')
            || ((string) ($piece['way'] ?? '') !== 'tab') || ws_talk_piece_expired($piece, $now)
            || (ws_talk_piece_held($piece, $now) && ($id !== (string) $drawing))) {
            continue;
        }

        $out[] = array('id' => $id, 'kind' => (string) $piece['kind']);
    }

    return $out;
}

/**
 * The work list's lines of the talk's waiting pieces: who draws each and
 * how far, or that it waits for an open panel tab. Pure but for lang().
 *
 * @param array[] $pieces     the person's list
 * @param int     $channel_id the talk
 * @param int     $now
 * @param string  $drawing    the piece the asking tab draws, '' for none
 * @return array[] text, ok, run, wait, note: the work list's rows
 */
function ws_talk_piece_rows($pieces, $channel_id, $now, $drawing = '')
{
    $out = array();

    foreach ((array) $pieces as $piece) {
        if (((int) ($piece['channel'] ?? 0) !== (int) $channel_id) || ((string) ($piece['state'] ?? '') !== 'waiting') || ws_talk_piece_expired($piece, $now)) {
            continue;
        }

        // The loop of a 3D drawing, made at the drawing service.
        if ((string) $piece['way'] === 'address') {
            require_once(PG_FUNCTIONS_DIR . '/includes/workspace/canvas_ai_loop3d.php');
            $out[] = ws_canvas_loop3d_row($piece);
            continue;
        }

        $video = ((string) $piece['kind'] === 'video');
        $frames = $video ? ' · ' . lang(array('string' => '{var:1} / {var:2} frame{suffix:2}', 'vars' => array((int) ($piece['done'] ?? 0), (int) ($piece['count'] ?? 0)), 'suffix' => array('', ((int) ($piece['count'] ?? 0) === 1) ? '' : 's'))) : '';
        $mine = ((string) $drawing !== '') && ((string) $piece['id'] === (string) $drawing);

        if ((string) $piece['way'] === 'server') {
            $out[] = array('text' => lang('The server is drawing') . $frames, 'ok' => true, 'run' => true, 'wait' => false, 'note' => '');
        } elseif ($mine || ws_talk_piece_held($piece, $now)) {
            $out[] = array('text' => ($mine ? lang('This tab is drawing') : lang('Another panel tab is drawing')) . $frames, 'ok' => true, 'run' => true, 'wait' => false,
                'note' => $mine ? lang('It goes on while the tab stays open.') : '');
        } else {
            $out[] = array('text' => lang('Waiting for an open panel tab'), 'ok' => true, 'run' => false, 'wait' => true, 'note' => '');
        }
    }

    return $out;
}

/* ---------------------------------------------------------------------------
   The person's list
   --------------------------------------------------------------------------- */

/**
 * Where a person's pieces are listed: one file of theirs, so a tab reads
 * only its own person's and nothing waits on another person's browser.
 *
 * @param int $user_id
 * @return string
 */
function ws_talk_pieces_path($user_id)
{
    return ((int) $user_id > 0) ? PG_FUNCTIONS_DIR . '/data/assistant_talk/pieces-' . (int) $user_id . '.json' : '';
}

/**
 * Where a piece's document is kept while it waits, as it was when it was
 * asked for: a change of the canvas meanwhile does not change the video.
 *
 * @param string $id
 * @return string
 */
function ws_talk_piece_doc_path($id)
{
    return PG_FUNCTIONS_DIR . '/data/assistant_talk/piece-' . preg_replace('/[^a-f0-9]/', '', (string) $id) . '.json';
}

/**
 * Keeps a piece's document; its folder is made with the first one.
 *
 * @param string $id
 * @param string $json
 * @return bool
 */
function ws_talk_piece_doc_put($id, $json)
{
    $path = ws_talk_piece_doc_path($id);

    pg_picture_load();

    return (is_dir(dirname($path)) || @mkdir(dirname($path), 0755, true) || is_dir(dirname($path))) && pg_image_editor_put($path, $json);
}

/**
 * The folder a video's frames are painted into by the server.
 *
 * @param string $id
 * @return string
 */
function ws_talk_piece_frames_dir($id)
{
    return PG_FUNCTIONS_DIR . '/data/temp/talk_frames/' . preg_replace('/[^a-f0-9]/', '', (string) $id);
}

/**
 * A person's pieces; an empty list when there is none. Reads no table.
 *
 * @param int $user_id
 * @return array[]
 */
function ws_talk_pieces_read($user_id)
{
    $path = ws_talk_pieces_path($user_id);
    $data = (($path !== '') && is_file($path)) ? json_decode((string) @file_get_contents($path), true) : null;

    return is_array($data) ? array_values(array_filter($data, 'is_array')) : array();
}

/**
 * Changes a person's pieces through $change (list in, list out) under one
 * lock; the file goes when the list is empty.
 *
 * @param int      $user_id
 * @param callable $change
 * @return array[] the list written
 */
function ws_talk_pieces_change($user_id, $change)
{
    $path = ws_talk_pieces_path($user_id);
    $dir = ($path !== '') ? dirname($path) : '';

    if (($path === '') || (!is_dir($dir) && !@mkdir($dir, 0755, true) && !is_dir($dir))) {
        return array();
    }

    $handle = @fopen($path, 'c+');

    if (!$handle) {
        return array();
    }

    flock($handle, LOCK_EX);
    $data = json_decode((string) stream_get_contents($handle), true);
    $list = array_values((array) $change(is_array($data) ? $data : array()));
    ftruncate($handle, 0);
    rewind($handle);
    fwrite($handle, (string) json_encode($list, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
    fflush($handle);
    flock($handle, LOCK_UN);
    fclose($handle);

    if (!$list) {
        @unlink($path);
    }

    return $list;
}

/**
 * One piece changed by $change (piece in, piece out; null drops it).
 *
 * @param int      $user_id
 * @param string   $id
 * @param callable $change
 * @return array|null the piece as written, null when it is not there
 */
function ws_talk_piece_change($user_id, $id, $change)
{
    $found = null;

    ws_talk_pieces_change($user_id, function ($list) use ($id, $change, &$found) {
        $out = array();

        foreach ($list as $piece) {
            if ((string) ($piece['id'] ?? '') === (string) $id) {
                $piece = $change($piece);
                $found = $piece;
            }

            if (is_array($piece)) {
                $out[] = $piece;
            }
        }

        return $out;
    });

    return $found;
}

/**
 * A new piece on the person's list, waiting.
 *
 * @param int   $user_id
 * @param array $piece kind, channel, request and the kind's own members;
 *                     id when its document was kept under one already
 * @return array the piece with its id, made, state, done, tab_at
 */
function ws_talk_piece_add($user_id, $piece)
{
    $piece += array('id' => bin2hex(random_bytes(8)), 'made' => time(), 'state' => 'waiting', 'done' => 0, 'tab_at' => 0);

    ws_talk_pieces_change($user_id, function ($list) use ($piece) {
        $list[] = $piece;

        return $list;
    });

    return $piece;
}

/**
 * A piece leaves the list: its request's work list says how it ended, its
 * document and frames go.
 *
 * @param int    $user_id
 * @param array  $piece
 * @param string $tool  the work list's row: piece_drawn, piece_ended, piece_refused, piece_shut or piece_failed
 * @param array  $extra what the request's work file keeps of it (videos)
 * @param string $said  a sentence kept for the run's cards on a task, in place
 *                      of the work list's row
 */
function ws_talk_piece_close($user_id, $piece, $tool, $extra = array(), $said = '')
{
    ws_ai_cards_load();
    ws_talk_piece_change($user_id, (string) $piece['id'], function () {
        return null;
    });

    ws_talk_work_file_change((int) $piece['request'], function ($file) use ($piece, $tool, $extra, $said) {
        // A picture drawn by a tab already has its row ("Drew a picture").
        if ($said !== '') {
            $file['refused'] = array_slice(array_merge((array) ($file['refused'] ?? array()), array($said)), -WS_TALK_PICTURES);
        } elseif (($tool !== 'piece_drawn') || ($piece['kind'] !== 'picture')) {
            $file['lines'] = ws_talk_work_append((array) ($file['lines'] ?? array()), array('tool' => $tool . '_' . $piece['kind'], 'ok' => ($tool === 'piece_drawn'), 'report' => '', 'at' => time()));
        }

        if ($piece['kind'] === 'picture') {
            foreach ((array) ($file['pictures'] ?? array()) as $i => $picture) {
                if ((int) ($picture['file_id'] ?? 0) === (int) $piece['file_id']) {
                    $file['pictures'][$i]['pending'] = false;

                    if ($tool !== 'piece_drawn') {
                        $file['pictures'][$i]['failed'] = $tool . '_picture';
                    }
                }
            }
        }

        if ($extra) {
            $file['videos'] = array_slice(array_merge((array) ($file['videos'] ?? array()), array($extra)), -WS_TALK_PICTURES);
        }

        return $file;
    });

    @unlink(ws_talk_piece_doc_path($piece['id']));

    if (is_dir(ws_talk_piece_frames_dir($piece['id']))) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/picture_server_frames.php');
        pg_picture_tr_frames_clear(ws_talk_piece_frames_dir($piece['id']));
    }

    // A channel's readers see the card as it is now.
    ws_ai_made_touch($piece);
}

/**
 * The pieces past their day are ended: "Not drawn: no panel tab was open."
 * on their request's work list.
 *
 * @param int $user_id
 * @param int $now
 */
function ws_talk_pieces_sweep($user_id, $now)
{
    foreach (ws_talk_pieces_read($user_id) as $piece) {
        if (ws_talk_piece_expired($piece, $now)) {
            ws_talk_piece_close($user_id, $piece, 'piece_ended');
        }
    }
}

/* ---------------------------------------------------------------------------
   A picture left to a tab
   --------------------------------------------------------------------------- */

/**
 * A talk's picture the server could not draw (ws_talk_picture_draw()) goes
 * on the person's list for a tab of theirs.
 *
 * @param int   $user_id
 * @param array $row     the request
 * @param int   $file_id the picture's file
 */
function ws_talk_piece_picture($user_id, $row, $file_id)
{
    pg_picture_load();

    $newest = pg_file_versions_newest((int) $file_id);

    if (!$newest) {
        return;
    }

    ws_talk_piece_add((int) $user_id, array('kind' => 'picture', 'channel' => (int) $row['channel_id'], 'task' => (int) ($row['task_id'] ?? 0), 'request' => (int) $row['id'],
        'file_id' => (int) $file_id, 'version' => (int) $newest['version_no'], 'way' => 'tab', 'count' => 1));
}

/* ---------------------------------------------------------------------------
   A video of a canvas
   --------------------------------------------------------------------------- */

/**
 * Pinegrap AI's make_video in a talk, in the chat API's function format.
 *
 * @param callable $tool ws_ai_tools()'s maker
 * @return array
 */
function ws_talk_video_tool($tool)
{
    $limits = ws_talk_video_limits();

    return $tool('make_video', 'Make an MP4 or WebM video of a canvas the person may open: every scene played once with its animation, transitions and sounds, as the Artifact Canvas saves a video. It is drawn in the background, by the server where it can, else by an open panel tab of the person; the work list shows how far it is. At most ' . $limits['frames'] . ' frames: up to 15 seconds at 30 frames a second, longer ones with fewer frames, never over ' . floor($limits['frames'] / WS_TALK_VIDEO_FPS_MIN) . ' seconds. Answer in one short sentence that the video is being drawn.', array(
        'file'   => array('type' => 'integer', 'description' => 'The canvas\'s file id: file in the answer of draw_canvas, read_canvas or edit_canvas, never a message\'s number.'),
        'format' => array('type' => 'string', 'enum' => array('mp4', 'webm'), 'description' => 'mp4 when left out.'),
        'name'   => array('type' => 'string', 'description' => 'The video\'s file name, without its extension.'),
    ), array('file'));
}

/**
 * Starts a video of a canvas for a request of a talk: the canvas as it is
 * now is kept with the piece, and the way it is drawn is chosen.
 *
 * @param array $asker ws_ai_viewer() of the person who asked
 * @param array $row   the request
 * @param array $args  file, format, name
 * @return array error, or ok: way, frames, seconds
 */
function ws_talk_video_make($asker, $row, $args)
{
    ws_ai_cards_load();
    $channel = ((int) ($row['channel_id'] ?? 0) > 0) ? ws_channel((int) $row['channel_id']) : null;
    $window = ws_ai_made_window($row, $channel);

    if ($window === '') {
        return array('error' => 'A video is made here only in a channel, on a task or in the person\'s talk with you. Nothing was made.');
    }

    if ($window === 'task') {
        $refused = ws_ai_task_add_refusal($asker, $row, ws_ai_task_pieces_waiting((int) $asker['id'], (int) $row['task_id']));

        if ($refused !== '') {
            return array('error' => ws_ai_task_refused($refused));
        }
    }

    // In a channel, whoever may post there may add a file there.
    if (($window === 'channel') && !ws_can_post_channel($asker, $channel)) {
        return array('error' => ws_ai_made_refused(lang('You cannot post in that channel.')));
    }

    $user = function_exists('pg_load_user_row') ? pg_load_user_row((int) $asker['id']) : null;
    $file = db_item("SELECT id, name, folder FROM files WHERE id = '" . (int) ($args['file'] ?? 0) . "'");
    $person = array('signed_in' => true, 'id' => (int) $asker['id'], 'role' => (int) ($user['role'] ?? 3), 'member' => false, 'guest' => false);

    if (!is_array($user) || !$file || pg_folder_binned((int) $file['folder']) || !pg_folder_view_access((int) $file['folder'], $person)
        || pg_file_refused((int) $file['id'], $asker) || !ws_ai_made_from_open($asker, $row, (int) $file['id'])) {
        return array('error' => 'file is not a canvas the person may open. A message\'s number is no file: read_canvas tells the file of the canvas in a message. Nothing was made.');
    }

    if (($window === 'talk') && ws_talk_picture_refusal((int) $user['role'], ((int) $user['role'] !== 3) || no_acl_check((int) $user['id'])) !== '') {
        return array('error' => lang('You may not add files, so no video was made.') . ' Tell the person so in your answer.');
    }

    ws_talk_picture_load();
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/picture_motion.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/picture_server_frames.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/ffmpeg.php');

    $opened = ws_canvas_open_doc((int) $file['id']);
    $doc = $opened ? json_decode((string) json_encode($opened), true) : null;

    if (!is_array($doc) || empty($doc['artboard'])) {
        return array('error' => 'file is not a canvas, or it was changed outside the Artifact Canvas. Nothing was made.');
    }

    $frames = ws_talk_video_frames(ws_talk_video_total($doc));

    if ($frames['error'] === 'still') {
        return array('error' => 'The canvas does not move: it has one scene, no animation, no clip and no sound, so a video of it shows nothing. Nothing was made.');
    }

    if ($frames['error'] === 'long') {
        return array('error' => 'The canvas plays longer than a video made here may last (' . floor(ws_talk_video_limits()['frames'] / WS_TALK_VIDEO_FPS_MIN) . ' seconds). Nothing was made.');
    }

    $format = in_array($args['format'] ?? '', array('mp4', 'webm'), true) ? (string) $args['format'] : 'mp4';
    $save = ws_talk_video_save($doc, $frames['fps'], $frames['count']);
    $set = $save ? pg_picture_tr_frames_set($doc, $save, $format) : null;

    if (!$set) {
        return array('error' => 'The canvas has no board to draw. Nothing was made.');
    }

    $way = ws_talk_piece_way(ws_talk_video_can($doc, $set, (int) $file['folder']));
    $name = trim((string) ($args['name'] ?? ''));
    $name = ($name !== '') ? mb_substr($name, 0, 80) : pathinfo((string) $file['name'], PATHINFO_FILENAME);
    $piece = array('kind' => 'video', 'channel' => (int) ($channel['id'] ?? 0), 'task' => (int) ($row['task_id'] ?? 0), 'request' => (int) $row['id'], 'source' => (int) $file['id'],
        'folder' => (int) $file['folder'], 'format' => $format, 'name' => $name, 'save' => $save, 'w' => (int) $set['w'], 'h' => (int) $set['h'],
        'count' => (int) $set['count'], 'ms' => (int) $set['ms'], 'way' => $way, 'window' => $window);
    $id = bin2hex(random_bytes(8));

    if (!ws_talk_piece_doc_put($id, (string) json_encode($opened))) {
        return array('error' => 'The video could not be started.');
    }

    $made = ws_talk_piece_add((int) $asker['id'], array('id' => $id) + $piece);

    return array('ok' => true, 'way' => $made['way'], 'frames' => $made['count'], 'seconds' => round($made['ms'] / 1000, 1),
        'note' => (($way === 'server') ? 'The server draws it; it comes under your answer when it is done.' : 'An open panel tab of the person draws it; it comes under your answer when it is done.')
            . (($window === 'channel') ? ws_ai_made_told($channel) : '') . (($window === 'task') ? ' It is attached to this task then: say so.' : ''));
}

/**
 * What the server can do for a video: draw its every part, encode its
 * format, paint its frames within its bound, read its sounds.
 *
 * @param array $doc    the document, arrays
 * @param array $set    pg_picture_tr_frames_set()
 * @param int   $folder the canvas's folder, where its sounds are
 * @return array ws_talk_piece_way()'s $can
 */
function ws_talk_video_can($doc, $set, $folder)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/image_draw.php');
    $can = pg_image_draw_can();
    $shapes = !empty($can['shapes']) && (pg_image_draw_film($doc, $can, microtime(true) + 5)['error'] === '');
    $ffmpeg = $shapes ? pg_ffmpeg_can() : array();

    return array(
        'kind'    => 'video',
        'shapes'  => $shapes,
        'encoder' => !empty($ffmpeg[$set['format']]),
        'fits'    => pg_image_draw_frames_fit($set['count'], $set['w'], $set['h']),
        'sound'   => empty($set['sound']) || !$shapes || (pg_picture_tr_frames_mix($doc, $set['ms'], $folder) !== null),
    );
}

/**
 * The server draws the frames of a person's videos left to it while the
 * budget lasts, a run at a time, and joins them with ffmpeg once every
 * frame is in. One run per piece at a time: another finds its folder
 * locked and goes on. A video it cannot finish is left to a tab.
 *
 * @param int   $user_id
 * @param float $until the time the budget ends
 */
function ws_talk_pieces_server_run($user_id, $until)
{
    foreach (ws_talk_pieces_read($user_id) as $piece) {
        if ((microtime(true) >= $until) || ($piece['state'] !== 'waiting') || ($piece['way'] !== 'server') || ($piece['kind'] !== 'video')) {
            continue;
        }

        $dir = ws_talk_piece_frames_dir($piece['id']);

        if (!is_dir($dir) && !@mkdir($dir, 0755, true)) {
            continue;
        }

        $lock = @fopen($dir . '/.lock', 'c');

        if (!$lock || !flock($lock, LOCK_EX | LOCK_NB)) {
            continue;
        }

        $why = ws_talk_piece_server_step($user_id, $piece, $dir, $until);

        flock($lock, LOCK_UN);
        fclose($lock);

        // Left to a tab, which draws it from its first frame.
        if ($why !== '') {
            pg_picture_tr_frames_clear($dir);
            ws_talk_piece_change($user_id, $piece['id'], function ($p) {
                return array('way' => 'tab', 'done' => 0) + $p;
            });
        }
    }
}

/**
 * One run of a video on the server: the frames the budget holds, or once
 * all are in, the file made and kept.
 *
 * @return string '' when it went on or was kept, else why it is left to a tab
 */
function ws_talk_piece_server_step($user_id, $piece, $dir, $until)
{
    ws_talk_picture_load();
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/picture_motion.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/picture_server_frames.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/ffmpeg.php');

    $doc = json_decode((string) @file_get_contents(ws_talk_piece_doc_path($piece['id'])), true);
    $set = is_array($doc) ? pg_picture_tr_frames_set($doc, $piece['save'], $piece['format']) : null;

    if (!$set || ((int) $set['count'] !== (int) $piece['count'])) {
        return 'doc';
    }

    $done = (int) $piece['done'];

    if ($done >= $set['count']) {
        $ffmpeg = pg_ffmpeg_can();
        $mix = $set['sound'] ? pg_picture_tr_frames_mix($doc, $set['ms'], (int) $piece['folder']) : array();
        $path = PG_FUNCTIONS_DIR . '/data/temp/talk-video-' . $piece['id'] . '.' . $piece['format'];

        if (empty($ffmpeg[$set['format']]) || ($mix === null) || (pg_ffmpeg_video($ffmpeg['binary'], $set, $dir, $mix, $path) !== '')) {
            @unlink($path);

            return 'ffmpeg';
        }

        $kept = ws_talk_piece_video_keep($user_id, $piece, $path);
        @unlink($path);

        return $kept ? '' : 'keep';
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/image_draw.php');
    $can = pg_image_draw_can();
    $film = pg_image_draw_film($doc, $can, $until);

    if ($film['error'] !== '') {
        return 'paint';
    }

    $painted = pg_image_draw_guarded(function () use ($film, $set, $dir, &$done, $until) {
        $tiles = array();

        try {
            while (($done < $set['count']) && (microtime(true) < $until)) {
                $image = pg_image_draw_film_frame($film, $done * 1000 / $set['fps'], $set['w'], $set['h'], $tiles, $until + 10);
                $kept = pg_picture_tr_frames_png($dir, $done, $image);
                $image->clear();

                if (!$kept) {
                    return false;
                }

                $done++;
            }
        } finally {
            pg_image_draw_film_release($tiles);
        }

        return true;
    });

    ws_talk_piece_change($user_id, $piece['id'], function ($p) use ($done) {
        return array('done' => $done) + $p;
    });

    return ($painted === true) ? '' : 'paint';
}

/**
 * A finished video kept in the talk's folder, the piece closed with
 * "Drew a video" and the request's work file naming it.
 *
 * @param int    $user_id
 * @param array  $piece
 * @param string $path the video's file
 * @return bool
 */
function ws_talk_piece_video_keep($user_id, $piece, $path)
{
    ws_ai_cards_load();
    $task = ((int) ($piece['task'] ?? 0) > 0);
    $refused = $task ? ws_ai_task_piece_refusal($user_id, $piece) : '';

    if ($refused !== '') {
        ws_ai_task_piece_refuse($user_id, $piece, $refused);

        return true;
    }

    // Asked for in a note, and stopped or no longer allowed meanwhile.
    if (ws_ai_note_piece_refusal($user_id, $piece) !== '') {
        ws_talk_piece_close($user_id, $piece, 'piece_refused');

        return true;
    }

    // The channel was closed, the asker left it or the answer was deleted
    // meanwhile: the piece ends here, and no tab is left to draw it again.
    if (!$task && !ws_ai_made_may_keep($user_id, $piece)) {
        ws_talk_piece_close($user_id, $piece, 'piece_shut');

        return true;
    }

    $channel = ws_channel((int) $piece['channel']);
    $size = (int) @filesize($path);
    $bytes = (($size > 0) && ($size <= ws_talk_video_limits()['bytes'])) ? (string) @file_get_contents($path) : '';

    if ((!$task && !is_array($channel)) || ($bytes === '') || (pg_image_editor_animation_type($bytes) !== $piece['format'])) {
        return false;
    }

    // Refused by the task's own checks, it ended with its sentence: nothing
    // is left to a tab to draw again.
    if ($task) {
        ws_ai_task_video_keep($user_id, $piece, $bytes);

        return true;
    }

    $stored = ws_store_file_bytes($channel, $piece['name'] . '.' . $piece['format'], $piece['format'], $bytes, (int) $user_id);

    if (!$stored['ok']) {
        return false;
    }

    ws_talk_piece_close($user_id, $piece, 'piece_drawn', array('file_id' => (int) $stored['file_id'], 'width' => (int) $piece['w'],
        'height' => (int) $piece['h'], 'ms' => (int) $piece['ms'], 'size' => $size, 'format' => $piece['format'], 'source' => (int) $piece['source']));

    return true;
}

/* ---------------------------------------------------------------------------
   A tab of the person
   --------------------------------------------------------------------------- */

/**
 * The pieces asked since the talk's last New conversation: only they are
 * told of in its work list. One asked before it is still drawn, for the
 * conversation it was asked in.
 *
 * @param array[] $pieces
 * @param int     $channel_id the talk; 0 for a task's, which are all told of
 * @return array[]
 */
function ws_talk_pieces_since($pieces, $channel_id)
{
    $floor = ((int) $channel_id > 0) ? ws_channel_floor((int) $channel_id) : 0;

    if (($floor <= 0) || !$pieces) {
        return $pieces;
    }

    $since = array_map('intval', (array) db_values("SELECT id FROM ws_ai_requests WHERE (message_id > '" . $floor . "' OR (note_id > 0 AND reply_message_id > '" . $floor . "')) AND id IN ("
        . implode(',', array_map('intval', array_column($pieces, 'request'))) . ")"));

    return array_filter($pieces, function ($piece) use ($since) {
        return in_array((int) $piece['request'], $since, true);
    });
}

/**
 * What the talk's poll (assistant_talk_sync) says of the person's pieces:
 * the asking tab's word on the piece it draws (how far, or that it failed)
 * kept first, the pieces past their day ended, the server's videos carried
 * on for a few seconds, then the work list's lines (ws_talk_pieces_since())
 * and the pieces this tab may take. Reads no table until a piece of the talk
 * waits; with no piece of the person it reads one missing file.
 *
 * @param int   $user_id
 * @param int   $channel_id the talk; 0 for a task's
 * @param mixed $drawing    the tab's word: piece, done, failed (a message)
 * @param int   $task_id    the task the pieces were asked on
 * @return array waiting (any piece of the talk waits), rows, offered
 */
function ws_talk_pieces_sync($user_id, $channel_id, $drawing, $task_id = 0)
{
    $none = array('waiting' => false, 'rows' => array(), 'offered' => array());

    if (!is_file(ws_talk_pieces_path($user_id))) {
        return $none;
    }

    $now = time();
    $mine = (is_array($drawing) && is_string($drawing['piece'] ?? null)) ? $drawing['piece'] : '';

    if ($mine !== '') {
        $failed = is_string($drawing['failed'] ?? null) ? trim($drawing['failed']) : '';
        $piece = ws_talk_piece_change($user_id, $mine, function ($p) use ($now, $drawing, $failed) {
            return (($p['way'] === 'tab') && ($p['state'] === 'waiting') && ($failed === ''))
                ? array('tab_at' => $now, 'done' => min((int) $p['count'], max(0, (int) ($drawing['done'] ?? 0)))) + $p : $p;
        });

        if ($piece && ($failed !== '') && ($piece['way'] === 'tab')) {
            ws_talk_piece_close($user_id, $piece, 'piece_failed');
            $mine = '';
        }
    }

    ws_talk_pieces_sweep($user_id, $now);

    $pieces = ws_talk_pieces_read($user_id);
    $talk = array_filter($pieces, function ($p) use ($channel_id, $task_id) {
        return ((int) $p['channel'] === (int) $channel_id) && ((int) ($p['task'] ?? 0) === (int) $task_id);
    });

    if (!$talk) {
        return $none;
    }

    return array(
        'waiting' => true,
        'rows'    => ws_talk_piece_rows(ws_talk_pieces_since($talk, $channel_id), $channel_id, $now, $mine),
        'offered' => ws_talk_pieces_offered($talk, $channel_id, $now, $mine),
    );
}

/**
 * The server's part of the poll: after the answer is written, a few
 * seconds of the person's videos left to the server, with the session let
 * go so their other screens do not wait.
 *
 * @param int $user_id
 */
function ws_talk_pieces_poll_run($user_id)
{
    $ways = array_column(array_filter(ws_talk_pieces_read($user_id), function ($p) {
        return ($p['state'] === 'waiting') && in_array($p['way'], array('server', 'address'), true);
    }), 'way');

    if (!$ways) {
        return;
    }

    if (session_status() === PHP_SESSION_ACTIVE) {
        session_write_close();
    }

    if (function_exists('ignore_user_abort')) {
        pg_ignore_user_abort(true);
    }

    pg_time_limit(120);
    ws_talk_pieces_address_run($user_id, $ways);
    ws_talk_pieces_server_run($user_id, microtime(true) + 6);
}

/**
 * Asks after a person's pieces made at another address: the loops of 3D
 * drawings (canvas_ai_loop3d.php).
 *
 * @param int      $user_id
 * @param string[] $ways the ways of the person's pieces
 */
function ws_talk_pieces_address_run($user_id, $ways)
{
    if (in_array('address', $ways, true)) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/canvas_ai_design3d.php');
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/canvas_ai_loop3d.php');
        ws_canvas_loop3d_run($user_id);
    }
}

/**
 * The hourly job: every person's pieces past their day ended, and their
 * videos left to the server carried on while the budget lasts.
 *
 * @param int $budget seconds
 */
function ws_talk_pieces_job($budget = 120)
{
    $until = microtime(true) + $budget;

    foreach ((array) glob(PG_FUNCTIONS_DIR . '/data/assistant_talk/pieces-*.json') as $path) {
        $user_id = (int) preg_replace('/\D/', '', basename((string) $path));

        if ($user_id > 0) {
            ws_talk_pieces_sweep($user_id, time());
            ws_talk_pieces_address_run($user_id, array_column(ws_talk_pieces_read($user_id), 'way'));
            ws_talk_pieces_server_run($user_id, $until);
        }
    }
}

/**
 * One of the person's own pieces, waiting and left to a tab, for the tab
 * that takes it: held for that tab, with what it draws. A picture: its
 * file, the version to draw and its document; a video: its document as it
 * was asked for and the save it is made with.
 *
 * @param int    $user_id
 * @param string $id
 * @return array|null id, kind, doc, editor (the Artifact Canvas's
 *                    configuration, for a screen that printed no loader),
 *                    and file_id, version or set, name, count
 */
function ws_talk_piece_open($user_id, $id)
{
    $now = time();
    $piece = ws_talk_piece_change($user_id, (string) $id, function ($p) use ($now) {
        return (($p['state'] === 'waiting') && ($p['way'] === 'tab') && !ws_talk_piece_expired($p, $now)) ? array('tab_at' => $now) + $p : $p;
    });

    if (!$piece || ($piece['way'] !== 'tab') || ((int) $piece['tab_at'] !== $now)) {
        return null;
    }

    pg_picture_load();

    // A task's picture is no file until it is drawn: its document waits.
    if (($piece['kind'] === 'picture') && ((int) $piece['file_id'] === 0)) {
        $doc = json_decode((string) @file_get_contents(ws_talk_piece_doc_path($piece['id'])));

        if (!is_object($doc)) {
            ws_talk_piece_close($user_id, $piece, 'piece_failed');

            return null;
        }

        return array('id' => $piece['id'], 'kind' => 'picture', 'file_id' => 0, 'version' => 0, 'doc' => $doc, 'editor' => pg_image_editor_config());
    }

    if ($piece['kind'] === 'picture') {
        $newest = pg_file_versions_newest((int) $piece['file_id']);
        $doc = $newest ? json_decode((string) $newest['doc_json']) : null;

        if (!$newest || ((int) $newest['version_no'] !== (int) $piece['version']) || !is_object($doc)) {
            // Drawn meanwhile (opened in the Artifact Canvas and saved).
            ws_talk_piece_close($user_id, $piece, 'piece_drawn');

            return null;
        }

        return array('id' => $piece['id'], 'kind' => 'picture', 'file_id' => (int) $piece['file_id'], 'version' => (int) $piece['version'], 'doc' => $doc,
            'editor' => pg_image_editor_config());
    }

    $doc = json_decode((string) @file_get_contents(ws_talk_piece_doc_path($piece['id'])));

    if (!is_object($doc)) {
        ws_talk_piece_close($user_id, $piece, 'piece_failed');

        return null;
    }

    return array('id' => $piece['id'], 'kind' => 'video', 'file_id' => (int) $piece['source'], 'doc' => $doc, 'name' => $piece['name'],
        'count' => (int) $piece['count'], 'set' => array('format' => $piece['format']) + $piece['save'], 'editor' => pg_image_editor_config());
}

/**
 * Whether a piece is the picture of a canvas that is kept already, blank
 * until it is drawn. Pure.
 *
 * @param array $piece
 * @return bool
 */
function ws_talk_piece_of_canvas($piece)
{
    return ((string) ($piece['kind'] ?? '') === 'picture') && ((int) ($piece['file_id'] ?? 0) > 0);
}

/**
 * A picture a tab drew, taken as the Studio takes one
 * (pg_design_ai_picture_take()): the file's newest version still the one
 * asked for, still pending.
 *
 * @param array  $user    validate_user()
 * @param string $id      the piece
 * @param string $picture the PNG as a data address
 * @return array ok, error
 */
function ws_talk_piece_picture_take($user, $id, $picture)
{
    ws_ai_cards_load();
    $piece = null;

    foreach (ws_talk_pieces_read((int) $user['id']) as $p) {
        if (($p['id'] === (string) $id) && ($p['kind'] === 'picture') && ($p['state'] === 'waiting')) {
            $piece = $p;
        }
    }

    if (!$piece || !ws_talk_picture_load()) {
        return array('ok' => false, 'error' => lang('Invalid request.'));
    }

    $task = ((int) ($piece['task'] ?? 0) > 0);

    if ($task) {
        $refused = ws_ai_task_piece_refusal((int) $user['id'], $piece);

        if ($refused !== '') {
            ws_ai_task_piece_refuse((int) $user['id'], $piece, $refused);

            return array('ok' => false, 'error' => $refused);
        }

        if ((int) $piece['file_id'] === 0) {
            return ws_ai_task_picture_take((int) $user['id'], $piece, $picture);
        }
    }

    $refused = $task ? '' : ws_ai_note_piece_refusal((int) $user['id'], $piece);

    if ($refused !== '') {
        ws_talk_piece_close((int) $user['id'], $piece, 'piece_refused');

        return array('ok' => false, 'error' => $refused);
    }

    $channel = ws_channel((int) $piece['channel']);

    if (!$task && !ws_ai_made_may_keep((int) $user['id'], $piece)) {
        ws_talk_piece_close((int) $user['id'], $piece, 'piece_shut');

        return array('ok' => false, 'error' => lang('You cannot post in that channel.'));
    }

    // A member who only reads the channel's folder, or their own talk's, may
    // finish the picture they asked for there.
    $taken = pg_design_ai_picture_take($user, (int) $piece['file_id'], (int) $piece['version'], $picture, $task || is_array($channel));

    if ($taken['ok']) {
        ws_talk_piece_close((int) $user['id'], $piece, 'piece_drawn');
    }

    return $taken;
}

/**
 * Action talk_piece of the Artifact Canvas's address: a video a tab made
 * with the save's own renderer, sent as action animation sends a file, kept
 * in the talk's folder. Only the person's own piece, waiting and left to a
 * tab, in its format and within the size a video keeps.
 *
 *   { piece, upload? } + bytes -> { status, file_id }
 *
 * @param array $request
 * @param array $user validate_user()
 * @return array array(payload, HTTP status)
 */
function ws_talk_piece_upload_answer($request, $user)
{
    list($refusal, $bytes, $size, $upload) = pg_image_editor_upload_take($request, $user, 'animation');

    if ($refusal) {
        return $refusal;
    }

    $piece = null;

    foreach (ws_talk_pieces_read((int) $user['id']) as $p) {
        if (($p['id'] === (string) ($request['piece'] ?? '')) && ($p['kind'] === 'video') && ($p['state'] === 'waiting') && ($p['way'] === 'tab')) {
            $piece = $p;
        }
    }

    $path = PG_FUNCTIONS_DIR . '/data/temp/talk-video-' . ($piece ? $piece['id'] : 'x') . '-' . mt_rand() . '.tmp';
    $why = '';

    if (!$piece) {
        $why = lang('Invalid request.');
    } elseif ($size > ws_talk_video_limits()['bytes']) {
        $why = lang(array('string' => 'The file is larger than this server accepts ({var:1}).', 'vars' => convert_bytes_to_string(ws_talk_video_limits()['bytes'])));
    } elseif (pg_image_editor_animation_type($bytes) !== $piece['format']) {
        $why = lang('Invalid request.');
    } elseif (!pg_image_editor_upload_put($path, $bytes, $upload) || !ws_talk_piece_video_keep((int) $user['id'], $piece, $path)) {
        $why = lang('The file could not be saved.');
    }

    @unlink($path);

    if ($why !== '') {
        if ($upload !== '') {
            pg_image_editor_upload_drop($upload);
        }

        return pg_image_editor_refusal($why);
    }

    return array(array('status' => 'success'), 200);
}
