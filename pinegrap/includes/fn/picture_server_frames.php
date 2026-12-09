<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A translated animation (GIF, APNG or WebP saved from the Artifact Canvas)
 * made again by the server in a language, with nobody in the panel: its
 * own save (size, rate, repeat) on the language's document, the frames
 * painted by includes/fn/image_draw.php and written by the own encoders of
 * includes/fn/anim_encode.php. A copy takes more than one run of the
 * scheduled job: each run paints frames inside one drawing's budget and
 * keeps the encoder between runs in a folder of data/temp per row, read
 * again with the stamp at every run. The folder is cleared once the copy is
 * kept, when the stamp changed and when it is left too long.
 *
 * Loaded by includes/fn/picture_server_draw.php, not by functions.php.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/anim_encode.php');

/**
 * How long a row's frames are kept without being finished, seconds. Pure.
 *
 * @return int
 */
function pg_picture_tr_frames_stale()
{
    return 86400;
}

/**
 * The frames an animation's copy is made of, as the editor's animJob()
 * makes them from the animation's save: the artboard brought to the
 * save's longest edge (M.animSize(), odd sides kept for a picture), one
 * play of every scene (M.sceneTotal()) at the save's rate
 * (M.animFrames()), its repeat and dithering (M.languageAnimSet()). Pure.
 *
 * @param array  $doc    the canvas document, arrays
 * @param mixed  $save   the animation's save (animation.save)
 * @param string $format the animation's file format: gif, png or webp
 * @return array|null format (the encoder's: gif, apng, webp), extension,
 *                    w, h, count, fps, loop, dither; null for a format
 *                    the server does not write or a save it cannot read
 */
function pg_picture_tr_frames_set($doc, $save, $format)
{
    $formats = array('gif' => 'gif', 'png' => 'apng', 'webp' => 'webp');
    $board = (is_array($doc) && is_array($doc['artboard'] ?? null)) ? $doc['artboard'] : array();
    $width = (isset($board['width']) && is_numeric($board['width'])) ? (float) $board['width'] : 0.0;
    $height = (isset($board['height']) && is_numeric($board['height'])) ? (float) $board['height'] : 0.0;

    if (!isset($formats[(string) $format]) || !is_array($save) || !isset($save['edge'], $save['fps']) || !is_numeric($save['edge'])
        || !is_numeric($save['fps']) || ((float) $save['edge'] < 1) || ((float) $save['fps'] < 1) || ($width <= 0) || ($height <= 0)) {
        return null;
    }

    $fps = (int) round((float) $save['fps']);
    $long = max($width, $height);
    $k = min(1, max(1, round((float) $save['edge'])) / $long);
    $loop = (isset($save['loop']) && is_numeric($save['loop'])) ? (int) round((float) $save['loop']) : 0;
    $ms = pg_picture_motion_total($doc);

    return array(
        'format'    => $formats[(string) $format],
        'extension' => (string) $format,
        'w'         => max(1, (int) round($width * $k)),
        'h'         => max(1, (int) round($height * $k)),
        'count'     => max(1, (int) round(max(0, $ms) * $fps / 1000)),
        'fps'       => $fps,
        'loop'      => max(0, $loop),
        'dither'    => !isset($save['dither']) || ($save['dither'] !== false),
    );
}

/**
 * A row's folder of frames in data/temp. Pure.
 *
 * @param int         $file_id
 * @param string      $language
 * @param string|null $root the folder of every row's, data/temp/picture_frames when null
 * @return string
 */
function pg_picture_tr_frames_dir($file_id, $language, $root = null)
{
    $root = ($root === null) ? PG_FUNCTIONS_DIR . '/data/temp/picture_frames' : (string) $root;
    $database = defined('DB_DATABASE') ? DB_DATABASE . '@' . (defined('DB_HOST') ? DB_HOST : '') : '';

    return $root . '/' . substr(md5($database), 0, 8) . '-' . (int) $file_id . '-' . preg_replace('/[^A-Za-z0-9-]/', '', (string) $language);
}

/**
 * The job kept in a row's folder: stamp, started, count, next (the frame
 * to encode next), sampled (the samples given), enc (the encoder); null
 * when there is none or it cannot be read.
 *
 * @param string $dir
 * @return array|null
 */
function pg_picture_tr_frames_read($dir)
{
    $bytes = @file_get_contents($dir . '/job.bin');
    $job = is_string($bytes) ? @unserialize($bytes, array('allowed_classes' => false)) : false;

    return (is_array($job) && isset($job['stamp'], $job['started'], $job['count'], $job['next'], $job['sampled'], $job['enc'])
        && is_string($job['stamp']) && is_array($job['enc'])) ? $job : null;
}

/**
 * The job written to a row's folder.
 *
 * @param string $dir
 * @param array  $job
 * @return bool
 */
function pg_picture_tr_frames_write($dir, $job)
{
    if (!is_dir($dir) && !@mkdir($dir, 0755, true)) {
        return false;
    }

    return pg_image_editor_put($dir . '/job.bin', serialize($job));
}

/**
 * A row's folder emptied and removed.
 *
 * @param string $dir
 */
function pg_picture_tr_frames_clear($dir)
{
    foreach ((array) glob($dir . '/*') as $file) {
        @unlink($file);
    }

    @rmdir($dir);
}

/**
 * The rows' folders left longer than pg_picture_tr_frames_stale() cleared:
 * a row drawn by a panel meanwhile, a file deleted, a language dropped.
 *
 * @param string|null $root see pg_picture_tr_frames_dir()
 * @param int|null    $now
 * @return int the folders cleared
 */
function pg_picture_tr_frames_sweep($root = null, $now = null)
{
    $root = ($root === null) ? PG_FUNCTIONS_DIR . '/data/temp/picture_frames' : (string) $root;
    $now = ($now === null) ? time() : (int) $now;
    $cleared = 0;

    foreach ((array) glob($root . '/*', GLOB_ONLYDIR) as $dir) {
        $job = is_file($dir . '/job.bin') ? $dir . '/job.bin' : $dir;

        if ((int) @filemtime($job) < $now - pg_picture_tr_frames_stale()) {
            pg_picture_tr_frames_clear($dir);
            $cleared++;
        }
    }

    return $cleared;
}

/**
 * Frames painted and given to the encoder until the budget ends: first the
 * samples (pg_anim_encode_sample_picks(), eight spread over the frames, as
 * the browser takes them), then every frame in order. A frame starts only
 * while the slowest one so far fits before $until.
 *
 * @param array    $job   pg_picture_tr_frames_read(), changed in place
 * @param callable $paint frame number => an image the encoder takes, null
 *                        when it could not be painted
 * @param float    $until
 * @param callable|null $clock => the time now in seconds
 * @return string '' (done for this run, or every frame given) | paint | encode
 */
function pg_picture_tr_frames_step(&$job, $paint, $until, $clock = null)
{
    $clock = $clock ? $clock : function () {
        return microtime(true);
    };
    $picks = pg_anim_encode_sample_picks((int) $job['count'], 8);
    $slowest = 0.0;

    while ($job['next'] < $job['count']) {
        $start = call_user_func($clock);

        if ($start + $slowest > $until) {
            break;
        }

        $sampling = $job['sampled'] < count($picks);
        $image = call_user_func($paint, $sampling ? $picks[$job['sampled']] : $job['next']);

        if ($image === null) {
            return 'paint';
        }

        if ($sampling) {
            pg_anim_encode_sample($job['enc'], $image);
            $job['sampled']++;
        } else {
            pg_anim_encode_frame($job['enc'], $image);
            $job['next']++;
        }

        if (is_object($image) && method_exists($image, 'clear')) {
            $image->clear();
        }

        if ($job['enc']['error'] !== '') {
            return 'encode';
        }

        $slowest = max($slowest, call_user_func($clock) - $start);
    }

    return '';
}

/**
 * One run of an animation's row: the frames this run's budget holds, kept
 * for the next run, or, once every frame is in, the copy written and kept
 * as a still's is (pg_picture_tr_keep(), user 0). The stamp is read at
 * every run: a save or a translation meanwhile starts the frames again, and
 * is read once more before the keep.
 *
 * @param array $row   the queue's row: file_id, language, name, folder
 * @param array $live  pg_picture_tr_live_doc(), an animation
 * @param array $can   pg_image_draw_can()
 * @param float $until the time this run's budget for the row ends
 * @return string '' when kept, frames when the frames go on next run, else
 *                why the row was left
 */
function pg_picture_tr_frames_row($row, $live, $can, $until)
{
    $file_id = (int) $row['file_id'];
    $language = (string) $row['language'];
    $dir = pg_picture_tr_frames_dir($file_id, $language);
    $texts = pg_picture_tr_language_texts($file_id, $language);
    $stamp = pg_picture_tr_stamp($file_id, $language, $live['hash'], $texts);
    $job = pg_picture_tr_frames_read($dir);
    $doc = json_decode((string) json_encode($live['doc']), true);
    $animation = pg_image_editor_animation_of((string) json_encode($live['doc']));
    $set = $animation ? pg_picture_tr_frames_set($doc, $live['save'], $animation['format']) : null;
    $formats = pg_anim_encode_formats();
    $left = function ($why) use ($dir) {
        pg_picture_tr_frames_clear($dir);

        return $why;
    };

    if ($job && !hash_equals($job['stamp'], $stamp)) {
        pg_picture_tr_frames_clear($dir);
        $job = null;
    }

    if (!$set) {
        return $left('save');
    }

    if (empty($formats[$set['format']])) {
        return $left('encoder');
    }

    if (!pg_image_draw_frames_fit($set['count'], $set['w'], $set['h'])) {
        return $left('frames');
    }

    $drawn = pg_picture_tr_server_plan($live['doc'], $texts, $can, $until, $language, true);

    if ($drawn['error'] !== '') {
        return $left($drawn['error']);
    }

    if (!$job || ((int) $job['count'] !== $set['count'])) {
        $job = array('stamp' => $stamp, 'started' => time(), 'count' => $set['count'], 'next' => 0, 'sampled' => 0,
            'enc' => pg_anim_encoder($set['format'], array('width' => $set['w'], 'height' => $set['h'], 'fps' => $set['fps'], 'loop' => $set['loop'], 'dither' => $set['dither'])));
    }

    $film = $drawn['plan'];
    $why = pg_image_draw_guarded(function () use (&$job, $film, $set, $until) {
        $tiles = array();

        try {
            return pg_picture_tr_frames_step($job, function ($i) use ($film, $set, &$tiles) {
                try {
                    return pg_image_draw_film_frame($film, $i * 1000 / $set['fps'], $set['w'], $set['h'], $tiles, microtime(true) + pg_image_draw_limits()['seconds']);
                } catch (Throwable $error) {
                    return null;
                }
            }, $until);
        } finally {
            pg_image_draw_film_release($tiles);
        }
    });

    if ($why !== '') {
        return $left(is_string($why) ? $why : 'paint');
    }

    if ($job['next'] < $job['count']) {
        return pg_picture_tr_frames_write($dir, $job) ? 'frames' : $left('write');
    }

    $file = pg_anim_encode_end($job['enc']);
    pg_picture_tr_frames_clear($dir);

    if (!isset($file['bytes']) || !is_string($file['bytes']) || ($file['bytes'] === '')) {
        return 'encode';
    }

    $path = FILE_DIRECTORY_PATH . '/picture-language.' . (function_exists('getmypid') ? getmypid() : uniqid()) . '.' . mt_rand() . '.tmp';

    if (@file_put_contents($path, $file['bytes']) !== strlen($file['bytes'])) {
        @unlink($path);

        return 'write';
    }

    $now = pg_picture_tr_live_doc($file_id, (string) $row['name']);

    if (!$now || !hash_equals($stamp, pg_picture_tr_stamp($file_id, $language, $now['hash'], pg_picture_tr_language_texts($file_id, $language)))) {
        @unlink($path);

        return 'changed';
    }

    $kept = pg_picture_tr_keep(array('id' => $file_id, 'name' => (string) $row['name'], 'folder' => (int) $row['folder']), $language,
        array('path' => $path, 'extension' => $set['extension']), $drawn['fit'], (string) $live['hash'], 0);

    @unlink($path);

    return ($kept[0]['status'] === 'success') ? '' : 'keep';
}
