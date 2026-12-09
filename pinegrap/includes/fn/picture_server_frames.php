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
 * A video (MP4, WebM) is made where the host's ffmpeg makes its format
 * (includes/fn/ffmpeg.php): its frames are kept as PNG files in the row's
 * folder over the runs, and a run of its own hands them and the
 * document's sounds to ffmpeg.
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
require_once(PG_FUNCTIONS_DIR . '/includes/fn/ffmpeg.php');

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
 * A video (MP4, WebM) has even sides, rounded down (M.animSize()'s
 * even), the editor's bit rate (M.animBitrate()) and its sound choice.
 *
 * @param array  $doc    the canvas document, arrays
 * @param mixed  $save   the animation's save (animation.save)
 * @param string $format the animation's file format: gif, png, webp, mp4 or webm
 * @return array|null format (the encoder's: gif, apng, webp, mp4, webm),
 *                    extension, w, h, count, fps, loop, dither, and for a
 *                    video sound, bitrate, ms; null for a format the
 *                    server does not write or a save it cannot read
 */
function pg_picture_tr_frames_set($doc, $save, $format)
{
    $formats = array('gif' => 'gif', 'png' => 'apng', 'webp' => 'webp', 'mp4' => 'mp4', 'webm' => 'webm');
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
    $w = max(1, (int) round($width * $k));
    $h = max(1, (int) round($height * $k));
    $set = array(
        'format'    => $formats[(string) $format],
        'extension' => (string) $format,
        'w'         => $w,
        'h'         => $h,
        'count'     => max(1, (int) round(max(0, $ms) * $fps / 1000)),
        'fps'       => $fps,
        'loop'      => max(0, $loop),
        'dither'    => !isset($save['dither']) || ($save['dither'] !== false),
    );

    if (pg_picture_tr_frames_video($set)) {
        $set['w'] = max(2, $w - ($w & 1));
        $set['h'] = max(2, $h - ($h & 1));
        $set['sound'] = !isset($save['sound']) || ($save['sound'] !== false);
        $set['bitrate'] = max(250000, (int) round($set['w'] * $set['h'] * $fps / 10));
        $set['ms'] = max(0, (int) round($ms));
    }

    return $set;
}

/**
 * Whether a frames set (pg_picture_tr_frames_set()) is a video's, made by
 * the host's ffmpeg. Pure.
 *
 * @param array $set
 * @return bool
 */
function pg_picture_tr_frames_video($set)
{
    return in_array($set['format'] ?? '', array('mp4', 'webm'), true);
}

/**
 * The document's sounds as the editor's M.soundList() reads them, and
 * what the mix plays of them over total ms as M.mixPlan() plans it: per
 * heard sound its file, its start in the output, where in the file and
 * for how long, its gain as [time, gain] corners. A sound whose address
 * is not one of the site's root paths answers null: the browser may hear
 * an address of its own origin, which the server does not tell. Pure.
 *
 * @param array $doc   the document, arrays
 * @param float $total the timeline's length, ms
 * @return array|null file (the sound's files id), src, when, offset, dur, gains
 */
function pg_picture_tr_mix_plan($doc, $total)
{
    $number = function ($s, $key, $min, $max, $fallback) {
        $v = array_key_exists($key, $s) ? $s[$key] : null;

        if (!array_key_exists($key, $s) || !(is_numeric($v) || is_bool($v) || ($v === null) || ($v === ''))) {
            return $fallback;
        }

        return max($min, min($max, (float) $v));
    };
    $list = (is_array($doc) && isset($doc['sounds']) && is_array($doc['sounds'])) ? array_values($doc['sounds']) : array();
    $total = max(0, (float) $total);
    $plan = array();
    $count = 0;

    foreach ($list as $s) {
        if (!is_array($s) || empty($s['id']) || !isset($s['src']) || !is_string($s['src']) || ($s['src'] === '')) {
            continue;
        }

        if (!preg_match('#^/(?![/\\\\])#', $s['src'])) {
            return null;
        }

        if (++$count > 20) {
            break;
        }

        $length = $number($s, 'length', 0, 36e5, 0);
        $from = $number($s, 'from', 0, $length, 0);
        $to = $number($s, 'to', $from, $length, $length);
        $sound = array('start' => $number($s, 'start', 0, 36e5, 0), 'from' => $from, 'to' => $to, 'volume' => $number($s, 'volume', 0, 1, 1),
            'fadeIn' => $number($s, 'fadeIn', 0, $to - $from, 0), 'fadeOut' => $number($s, 'fadeOut', 0, $to - $from, 0), 'muted' => !empty($s['muted']));
        $span_from = $sound['start'];
        $span_to = $sound['start'] + ($to - $from);
        $stop = min($span_to, $total);

        if ($sound['muted'] || ($sound['volume'] <= 0) || ($stop - $span_from < 1)) {
            continue;
        }

        $times = array();

        foreach (array($span_from, $span_from + $sound['fadeIn'], $span_to - $sound['fadeOut'], $stop) as $k) {
            $k = max($span_from, min($stop, $k));

            if (!in_array($k, $times, false)) {
                $times[] = $k;
            }
        }

        sort($times);
        $gains = array();

        foreach ($times as $k) {
            $g = $sound['volume'];

            if ($sound['fadeIn'] > 0) {
                $g *= min(1, ($k - $span_from) / $sound['fadeIn']);
            }

            if ($sound['fadeOut'] > 0) {
                $g *= min(1, ($span_to - $k) / $sound['fadeOut']);
            }

            $gains[] = array($k, round($g * 1000) / 1000);
        }

        $plan[] = array('file' => (int) ($s['fileId'] ?? 0), 'src' => $s['src'], 'when' => $span_from, 'offset' => $from, 'dur' => $stop - $span_from, 'gains' => $gains);
    }

    return $plan;
}

/**
 * The mix of a video's copy with each sound's file on this disk: a sound
 * is read only from a files row of the animation's own folder whose name
 * is a sound the editor takes. Null when one is not: the row waits for a
 * panel, whose reader may hear it.
 *
 * @param array $doc    the document, arrays
 * @param float $total  ms
 * @param int   $folder the animation's folder
 * @return array|null per sound: path, when, offset, dur, gains
 */
function pg_picture_tr_frames_mix($doc, $total, $folder)
{
    $plan = pg_picture_tr_mix_plan($doc, $total);

    if ($plan === null) {
        return null;
    }

    $mix = array();

    foreach ($plan as $sound) {
        $row = ($sound['file'] > 0) ? db_item("SELECT id, name, folder FROM files WHERE id = '" . (int) $sound['file'] . "'") : null;
        $extension = $row ? strtolower((string) pathinfo((string) $row['name'], PATHINFO_EXTENSION)) : '';

        if (!$row || ((int) $row['folder'] !== (int) $folder) || pg_file_withheld($row['name'])
            || !in_array($extension, array('mp3', 'm4a', 'aac', 'wav', 'ogg', 'oga', 'opus'), true)) {
            return null;
        }

        $path = pg_file_local_copy((int) $row['id']);

        if (($path === '') || !is_file($path)) {
            return null;
        }

        $mix[] = array('path' => 'file:' . $path) + $sound;
    }

    return $mix;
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
 * With $keep (a video's) there are no samples: each frame in order is
 * handed to it instead of the encoder.
 *
 * @param array    $job   pg_picture_tr_frames_read(), changed in place
 * @param callable $paint frame number => an image the encoder takes, null
 *                        when it could not be painted
 * @param float    $until
 * @param callable|null $clock => the time now in seconds
 * @param callable|null $keep  (frame number, image) => whether it was kept
 * @return string '' (done for this run, or every frame given) | paint | encode | write
 */
function pg_picture_tr_frames_step(&$job, $paint, $until, $clock = null, $keep = null)
{
    $clock = $clock ? $clock : function () {
        return microtime(true);
    };
    $picks = $keep ? array() : pg_anim_encode_sample_picks((int) $job['count'], 8);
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

        if ($keep) {
            $kept = call_user_func($keep, $job['next'], $image);
            $job['next'] += $kept ? 1 : 0;
        } elseif ($sampling) {
            pg_anim_encode_sample($job['enc'], $image);
            $job['sampled']++;
        } else {
            pg_anim_encode_frame($job['enc'], $image);
            $job['next']++;
        }

        if (is_object($image) && method_exists($image, 'clear')) {
            $image->clear();
        }

        if ($keep && !$kept) {
            return 'write';
        }

        if (!$keep && ($job['enc']['error'] !== '')) {
            return 'encode';
        }

        $slowest = max($slowest, call_user_func($clock) - $start);
    }

    return '';
}

/**
 * A video's frame as ffmpeg reads it: flattened over white, as the
 * editor's video writer flattens see-through pixels, and written as
 * f<number>.png in the row's folder.
 *
 * @param string  $dir
 * @param int     $i
 * @param Imagick $image
 * @return bool
 */
function pg_picture_tr_frames_png($dir, $i, $image)
{
    try {
        $image->setImageBackgroundColor(new ImagickPixel('#ffffff'));
        $flat = $image->mergeImageLayers(Imagick::LAYERMETHOD_FLATTEN);
        $flat->setImageFormat('png');
        $bytes = $flat->getImageBlob();
        $flat->clear();
    } catch (Throwable $error) {
        return false;
    }

    return (is_dir($dir) || @mkdir($dir, 0755, true)) && pg_image_editor_put($dir . '/' . sprintf('f%05d.png', (int) $i), $bytes);
}

/**
 * One run of an animation's row: the frames this run's budget holds, kept
 * for the next run, or, once every frame is in, the copy written and kept
 * as a still's is (pg_picture_tr_keep(), user 0). The stamp is read at
 * every run: a save or a translation meanwhile starts the frames again, and
 * is read once more before the keep.
 *
 * A video's frames go into the row's folder; the run after the last one
 * hands them to ffmpeg. An ffmpeg that failed is kept in the job, so the
 * row is not painted again until its stamp changes or the folder is swept.
 *
 * @param array $row   the queue's row: file_id, language, name, folder
 * @param array $live  pg_picture_tr_live_doc(), an animation
 * @param array $can   pg_image_draw_can()
 * @param float $until the time this run's budget for the row ends
 * @param array|null $ffmpeg pg_ffmpeg_can(), asked when null
 * @return string '' when kept, frames when the frames go on next run, else
 *                why the row was left
 */
function pg_picture_tr_frames_row($row, $live, $can, $until, $ffmpeg = null)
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
    $video = $set && pg_picture_tr_frames_video($set);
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

    if ($video) {
        $ffmpeg = is_array($ffmpeg) ? $ffmpeg : pg_ffmpeg_can();
        $formats = $ffmpeg;
    } else {
        $formats = pg_anim_encode_formats();
    }

    if (empty($formats[$set['format']])) {
        return $left('encoder');
    }

    if (!pg_image_draw_frames_fit($set['count'], $set['w'], $set['h'])) {
        return $left('frames');
    }

    $mix = array();

    if ($video && $set['sound']) {
        $mix = pg_picture_tr_frames_mix($doc, $set['ms'], (int) $row['folder']);

        if ($mix === null) {
            return $left('sound');
        }
    }

    // A video whose ffmpeg failed waits until its stamp changes or the
    // folder is swept, rather than being painted again at every run.
    if ($job && !empty($job['failed'])) {
        return 'ffmpeg';
    }

    $drawn = pg_picture_tr_server_plan($live['doc'], $texts, $can, $until, $language, true);

    if ($drawn['error'] !== '') {
        return $left($drawn['error']);
    }

    if (!$job || ((int) $job['count'] !== $set['count'])) {
        pg_picture_tr_frames_clear($dir);
        $job = array('stamp' => $stamp, 'started' => time(), 'count' => $set['count'], 'next' => 0, 'sampled' => 0,
            'enc' => $video ? array('video' => $set['format'])
                : pg_anim_encoder($set['format'], array('width' => $set['w'], 'height' => $set['h'], 'fps' => $set['fps'], 'loop' => $set['loop'], 'dither' => $set['dither'])));
    }

    $path = FILE_DIRECTORY_PATH . '/picture-language.' . (function_exists('getmypid') ? getmypid() : uniqid()) . '.' . mt_rand() . '.tmp';

    if ($video && ($job['next'] >= $job['count'])) {
        $why = pg_ffmpeg_video($ffmpeg['binary'], $set, $dir, $mix, $path);

        if ($why !== '') {
            $job['failed'] = $why;

            return pg_picture_tr_frames_write($dir, $job) ? 'ffmpeg' : $left('ffmpeg');
        }

        pg_picture_tr_frames_clear($dir);

        return pg_picture_tr_frames_keep($row, $set, $stamp, $drawn['fit'], (string) $live['hash'], $path);
    }

    $film = $drawn['plan'];
    $keep = $video ? function ($i, $image) use ($dir) {
        return pg_picture_tr_frames_png($dir, $i, $image);
    } : null;
    $why = pg_image_draw_guarded(function () use (&$job, $film, $set, $until, $keep) {
        $tiles = array();

        try {
            return pg_picture_tr_frames_step($job, function ($i) use ($film, $set, &$tiles) {
                try {
                    return pg_image_draw_film_frame($film, $i * 1000 / $set['fps'], $set['w'], $set['h'], $tiles, microtime(true) + pg_image_draw_limits()['seconds']);
                } catch (Throwable $error) {
                    return null;
                }
            }, $until, null, $keep);
        } finally {
            pg_image_draw_film_release($tiles);
        }
    });

    if ($why !== '') {
        return $left(is_string($why) ? $why : 'paint');
    }

    // A video's file is written by a run of its own, ffmpeg having its own
    // time limit.
    if ($video || ($job['next'] < $job['count'])) {
        return pg_picture_tr_frames_write($dir, $job) ? 'frames' : $left('write');
    }

    $file = pg_anim_encode_end($job['enc']);
    pg_picture_tr_frames_clear($dir);

    if (!isset($file['bytes']) || !is_string($file['bytes']) || ($file['bytes'] === '')) {
        return 'encode';
    }

    if (@file_put_contents($path, $file['bytes']) !== strlen($file['bytes'])) {
        @unlink($path);

        return 'write';
    }

    return pg_picture_tr_frames_keep($row, $set, $stamp, $drawn['fit'], (string) $live['hash'], $path);
}

/**
 * A made copy kept, once the stamp is read again: changed meanwhile, the
 * file is dropped. The file at $path is removed either way.
 *
 * @param array  $row   the queue's row: file_id, language, name, folder
 * @param array  $set   pg_picture_tr_frames_set()
 * @param string $stamp the stamp the copy was made for
 * @param mixed  $fit   the fit the server's plan answered
 * @param string $hash  the document's hash
 * @param string $path  the copy's file
 * @return string '' when kept, else changed or keep
 */
function pg_picture_tr_frames_keep($row, $set, $stamp, $fit, $hash, $path)
{
    $file_id = (int) $row['file_id'];
    $language = (string) $row['language'];
    $now = pg_picture_tr_live_doc($file_id, (string) $row['name']);

    if (!$now || !hash_equals($stamp, pg_picture_tr_stamp($file_id, $language, $now['hash'], pg_picture_tr_language_texts($file_id, $language)))) {
        @unlink($path);

        return 'changed';
    }

    $kept = pg_picture_tr_keep(array('id' => $file_id, 'name' => (string) $row['name'], 'folder' => (int) $row['folder']), $language,
        array('path' => $path, 'extension' => $set['extension']), $fit, $hash, 0);

    @unlink($path);

    return ($kept[0]['status'] === 'success') ? '' : 'keep';
}
