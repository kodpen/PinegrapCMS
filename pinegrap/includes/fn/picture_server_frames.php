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
 * A video clip layer is drawn where ffmpeg reads clips: its frames are
 * read from the clip's file in the animation's own folder, a run of frames
 * at a time kept in the row's folder (pg_picture_tr_clip_frame()); its
 * sound goes into a video's mix. Elsewhere such a row waits for a panel.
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
require_once(PG_FUNCTIONS_DIR . '/includes/fn/picture_clip.php');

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
    $heard = array();

    foreach ($list as $s) {
        if (!is_array($s) || empty($s['id']) || !isset($s['src']) || !is_string($s['src']) || ($s['src'] === '')) {
            continue;
        }

        if (!preg_match('#^/(?![/\\\\])#', $s['src'])) {
            return null;
        }

        if (count($heard) >= 20) {
            break;
        }

        $heard[] = $s;
    }

    // The clips' own sounds follow the document's (the export's
    // soundsMore()).
    $clips = pg_picture_clip_sounds($doc);

    if ($clips === null) {
        return null;
    }

    foreach (array_merge($heard, $clips) as $s) {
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
 * A file the job reads for a row (a sound, a clip's video): only a files
 * row of the animation's own folder, whose name ends in one of the types
 * given, on this disk, read through the demuxer its bytes name. Null when
 * it is not: the row waits for a panel, whose reader's rights reach it.
 *
 * @param int      $file_id
 * @param int      $folder     the animation's folder
 * @param string[] $extensions
 * @param string[] $demuxers   the ones the type may be read with
 * @return array|null path, demuxer
 */
function pg_picture_tr_frames_file($file_id, $folder, $extensions, $demuxers)
{
    $row = ((int) $file_id > 0) ? db_item("SELECT id, name, folder FROM files WHERE id = '" . (int) $file_id . "'") : null;
    $extension = $row ? strtolower((string) pathinfo((string) $row['name'], PATHINFO_EXTENSION)) : '';

    if (!$row || ((int) $row['folder'] !== (int) $folder) || pg_file_withheld($row['name']) || !in_array($extension, $extensions, true)) {
        return null;
    }

    $path = pg_file_local_copy((int) $row['id']);
    $demuxer = (($path !== '') && is_file($path)) ? pg_ffmpeg_input_format((string) @file_get_contents($path, false, null, 0, 64)) : '';

    return in_array($demuxer, $demuxers, true) ? array('path' => $path, 'demuxer' => $demuxer) : null;
}

/**
 * The mix of a video's copy with each sound's file on this disk
 * (pg_picture_tr_frames_file()): a sound the editor takes, or a clip's own
 * video. Null when one is not read, or past the sounds ffmpeg is given.
 *
 * @param array $doc    the document, arrays
 * @param float $total  ms
 * @param int   $folder the animation's folder
 * @return array|null per sound: path, demuxer, when, offset, dur, gains
 */
function pg_picture_tr_frames_mix($doc, $total, $folder)
{
    $plan = pg_picture_tr_mix_plan($doc, $total);

    if (($plan === null) || (count($plan) > pg_ffmpeg_limits()['sounds'])) {
        return null;
    }

    $mix = array();

    foreach ($plan as $sound) {
        $file = pg_picture_tr_frames_file($sound['file'], $folder, array('mp3', 'm4a', 'aac', 'wav', 'ogg', 'oga', 'opus', 'mp4', 'm4v', 'webm'),
            array('mp3', 'mov', 'aac', 'wav', 'ogg', 'matroska'));

        if (!$file) {
            return null;
        }

        $mix[] = array('path' => 'file:' . $file['path'], 'demuxer' => $file['demuxer']) + $sound;
    }

    return $mix;
}

/**
 * Every visible clip's video on this disk, by its files id
 * (pg_picture_tr_frames_file(): the animation's own folder, an MP4 or
 * WebM by its bytes); null when one is not read, so the row waits for a
 * panel. A clip's address must be one of the site's root paths, as a
 * sound's.
 *
 * @param array $doc    the document, arrays
 * @param int   $folder
 * @return array|null files id => path, demuxer
 */
function pg_picture_tr_clip_sources($doc, $folder)
{
    $sources = array();

    foreach (pg_picture_motion_scenes($doc) as $scene) {
        foreach ($scene['layers'] as $l) {
            if (!pg_picture_clip_is($l) || !empty($l['hidden'])) {
                continue;
            }

            $id = (int) pg_picture_motion_or($l, 'fileId', 0);

            if (!is_string($l['src'] ?? null) || !preg_match('#^/(?![/\\\\])#', $l['src'])) {
                return null;
            }

            if (!isset($sources[$id])) {
                $sources[$id] = pg_picture_tr_frames_file($id, $folder, array('mp4', 'm4v', 'webm'), array('mov', 'matroska'));

                if (!$sources[$id]) {
                    return null;
                }
            }
        }
    }

    return $sources;
}

/**
 * The frame a clip shows at source time $ms among the frames read so far
 * (pg_ffmpeg_clip_read()), as the editor's videoSeek() takes it: the last
 * one not after $ms; the first while $ms is before it only when the read
 * began at the source's start. Null when no read holds $ms. Pure.
 *
 * @param array $chunks each from (ms read from), to (ms it holds before),
 *                      frames ([ms, file] in order)
 * @param float $ms
 * @return string|null the file
 */
function pg_picture_tr_clip_pick($chunks, $ms)
{
    foreach ((array) $chunks as $chunk) {
        $frames = $chunk['frames'];

        if (!$frames || ($ms >= $chunk['to'])) {
            continue;
        }

        if ($ms < $frames[0][0] - 1e-3) {
            if ($chunk['from'] <= 0) {
                return $frames[0][1];
            }

            continue;
        }

        $file = $frames[0][1];

        foreach ($frames as $frame) {
            if ($frame[0] > $ms + 1e-3) {
                break;
            }

            $file = $frame[1];
        }

        return $file;
    }

    return null;
}

/**
 * The file of a clip's frame at source time $ms stretched to $w x $h, read
 * through ffmpeg in runs of frames kept in the row's folder and named in
 * the job (clips: n, chunks), so the frames after it come from the same
 * read. A read starts a quarter second before $ms, as a frame shown at $ms
 * may start before it, again three seconds before for a source with few
 * frames, then from the source's start for one whose frames lie further
 * apart. At most four reads are kept, the oldest's files removed.
 *
 * @param array  $job     changed in place
 * @param string $dir     the row's folder
 * @param array  $source  pg_picture_tr_clip_sources()'s entry
 * @param array  $ffmpeg  pg_ffmpeg_can(): binary, engine
 * @param int    $file_id
 * @param float  $ms
 * @param int    $w
 * @param int    $h
 * @return string|null null when it could not be read
 */
function pg_picture_tr_clip_file(&$job, $dir, $source, $ffmpeg, $file_id, $ms, $w, $h)
{
    $key = (int) $file_id . ':' . (int) $w . 'x' . (int) $h;
    $job['clips'] = (isset($job['clips']) && is_array($job['clips'])) ? $job['clips'] : array('n' => 0, 'chunks' => array());
    $mine = array_filter($job['clips']['chunks'], function ($chunk) use ($key) {
        return $chunk['key'] === $key;
    });
    $file = pg_picture_tr_clip_pick($mine, $ms);

    // The last read starts at the source's start: a source whose frames lie
    // further apart (a still with sound, a slideshow) shows its frame from
    // before both earlier reads, as the browser's seek shows it.
    foreach (($file === null) ? array(250, 3000, max(0, (float) $ms)) : array() as $back) {
        $from = max(0, $ms - $back);
        $prefix = 'k' . (int) $job['clips']['n']++ . '-';
        $frames = pg_ffmpeg_clip_read($ffmpeg['binary'], $ffmpeg['engine'], $source['path'], $source['demuxer'], $from, $back + 2000, $w, $h, $dir, $prefix);

        if (!is_array($frames)) {
            return null;
        }

        $full = count($frames) >= pg_ffmpeg_limits()['chunk'];
        $chunk = array('key' => $key, 'from' => $from, 'to' => $full ? end($frames)[0] + 1e-3 : $from + $back + 2000, 'frames' => $frames);
        $job['clips']['chunks'][] = $chunk;

        while (count($job['clips']['chunks']) > 4) {
            foreach (array_shift($job['clips']['chunks'])['frames'] as $old) {
                @unlink($old[1]);
            }
        }

        $file = pg_picture_tr_clip_pick(array($chunk), $ms);

        if (($file !== null) || ($from <= 0)) {
            break;
        }
    }

    return (($file !== null) && is_file($file)) ? $file : null;
}

/**
 * A clip's frame at source time $ms stretched to $w x $h
 * (pg_picture_tr_clip_file()) as an image.
 *
 * @param array  $job     changed in place
 * @param string $dir     the row's folder
 * @param array  $source  pg_picture_tr_clip_sources()'s entry
 * @param array  $ffmpeg  pg_ffmpeg_can()
 * @param int    $file_id
 * @param float  $ms
 * @param int    $w
 * @param int    $h
 * @return Imagick|null null when it could not be read
 */
function pg_picture_tr_clip_frame(&$job, $dir, $source, $ffmpeg, $file_id, $ms, $w, $h)
{
    $file = pg_picture_tr_clip_file($job, $dir, $source, $ffmpeg, $file_id, $ms, $w, $h);

    if ($file === null) {
        return null;
    }

    try {
        $image = new Imagick($file);
        $image->setImagePage(0, 0, 0, 0);

        return (($image->getImageWidth() === (int) $w) && ($image->getImageHeight() === (int) $h)) ? $image : null;
    } catch (Throwable $error) {
        return null;
    }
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

    pg_picture_load();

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
 * A row's lock, beside its folder: one run works on a row at a time, as the
 * job can be started by the scheduler and from a browser at once.
 *
 * @param string $dir the row's folder (pg_picture_tr_frames_dir())
 * @return resource|false|null the lock held; false when another run holds
 *                             it; null when it cannot be opened here
 */
function pg_picture_tr_frames_lock($dir)
{
    if (!is_dir(dirname($dir)) && !@mkdir(dirname($dir), 0755, true)) {
        return null;
    }

    $handle = @fopen($dir . '.lock', 'c');

    if (!$handle) {
        return null;
    }

    if (!@flock($handle, LOCK_EX | LOCK_NB)) {
        fclose($handle);

        return false;
    }

    // Its time tells the sweep a lock still in use.
    @touch($dir . '.lock');

    return $handle;
}

/**
 * A row's lock let go (pg_picture_tr_frames_lock()).
 *
 * @param resource|false|null $handle
 */
function pg_picture_tr_frames_unlock($handle)
{
    if (is_resource($handle)) {
        @flock($handle, LOCK_UN);
        fclose($handle);
    }
}

/**
 * Whether every frame of a video's copy is in the row's folder, f00000.png
 * to the last: ffmpeg's numbered input stops at the first one missing.
 *
 * @param string $dir
 * @param int    $count
 * @return bool
 */
function pg_picture_tr_frames_complete($dir, $count)
{
    clearstatcache();

    for ($i = 0; $i < (int) $count; $i++) {
        if (!is_file($dir . '/' . sprintf('f%05d.png', $i))) {
            return false;
        }
    }

    return (int) $count > 0;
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

    // A row's lock left as long, and held by no run.
    foreach ((array) glob($root . '/*.lock') as $lock) {
        if ((int) @filemtime($lock) >= $now - pg_picture_tr_frames_stale()) {
            continue;
        }

        $handle = @fopen($lock, 'c');

        if ($handle && @flock($handle, LOCK_EX | LOCK_NB)) {
            @unlink($lock);
            @flock($handle, LOCK_UN);
        }

        if ($handle) {
            fclose($handle);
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

    pg_picture_load();

    return (is_dir($dir) || @mkdir($dir, 0755, true)) && pg_image_editor_put($dir . '/' . sprintf('f%05d.png', (int) $i), $bytes);
}

/**
 * One run of an animation's row: the frames this run's budget holds, kept
 * for the next run, or, once every frame is in, the copy written and kept
 * as a still's is (pg_picture_tr_keep(), user 0). The stamp is read at
 * every run: a save or a translation meanwhile starts the frames again, and
 * is read once more before the keep.
 *
 * One run works on a row at a time (pg_picture_tr_frames_lock()); a row
 * another run holds answers frames.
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
    $lock = pg_picture_tr_frames_lock(pg_picture_tr_frames_dir((int) $row['file_id'], (string) $row['language']));

    // Another run works on the row: it is left to it, the mark kept.
    if ($lock === false) {
        return 'frames';
    }

    try {
        return pg_picture_tr_frames_row_held($row, $live, $can, $until, $ffmpeg);
    } finally {
        pg_picture_tr_frames_unlock($lock);
    }
}

/**
 * pg_picture_tr_frames_row() with the row's lock held.
 *
 * @param array      $row
 * @param array      $live
 * @param array      $can
 * @param float      $until
 * @param array|null $ffmpeg
 * @return string
 */
function pg_picture_tr_frames_row_held($row, $live, $can, $until, $ffmpeg = null)
{
    $file_id = (int) $row['file_id'];
    $language = (string) $row['language'];
    $dir = pg_picture_tr_frames_dir($file_id, $language);

    pg_picture_load();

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

    // A clip's frames are read through the host's ffmpeg from the files of
    // the animation's own folder; elsewhere the row waits for a panel.
    $sources = array();

    if (pg_picture_clip_any($doc)) {
        $ffmpeg = is_array($ffmpeg) ? $ffmpeg : pg_ffmpeg_can();
        $sources = empty($ffmpeg['clips']) ? null : pg_picture_tr_clip_sources($doc, (int) $row['folder']);

        if ($sources === null) {
            return $left('clip');
        }
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/image_draw.php');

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

    // A video whose ffmpeg failed, or a clip that could not be read, waits
    // until its stamp changes or the folder is swept, rather than being
    // painted again at every run.
    if ($job && !empty($job['failed'])) {
        return ($job['failed'] === 'clip') ? 'clip' : 'ffmpeg';
    }

    $unread = false;
    $clips = $sources ? function ($layer, $ms, $w, $h) use (&$job, $dir, $sources, $ffmpeg, &$unread) {
        $id = (int) pg_picture_motion_or($layer, 'fileId', 0);
        $image = isset($sources[$id]) ? pg_picture_tr_clip_frame($job, $dir, $sources[$id], $ffmpeg, $id, $ms, $w, $h) : null;
        $unread = $unread || !$image;

        return $image;
    } : null;
    $drawn = pg_picture_tr_server_plan($live['doc'], $texts, $can, $until, $language, true, $clips);

    if ($drawn['error'] !== '') {
        return $left($drawn['error']);
    }

    // A video's frame gone from the folder (a clean-up of data/temp) would
    // end the video early: its frames are painted again.
    if ($job && $video && ($job['next'] >= $job['count']) && !pg_picture_tr_frames_complete($dir, (int) $job['count'])) {
        $job = null;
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

    if (($why !== '') && $unread) {
        $job['failed'] = 'clip';

        return pg_picture_tr_frames_write($dir, $job) ? 'clip' : $left('clip');
    }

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

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/picture_translation.php');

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

/**
 * What the translation job makes of a language's copy on this host, from
 * the probes' answers: stills where the server draws shapes and text, the
 * animations its own writers write (pg_anim_encode_formats()), the videos
 * and clips the host's ffmpeg makes (pg_ffmpeg_can()). Nothing while the
 * drawing is paused or off. A row it makes may still wait for an open
 * panel for its own reasons (a sticker, a sound, too many frames). Pure.
 *
 * @param array $can     pg_image_draw_can()
 * @param array $formats pg_anim_encode_formats()
 * @param array $ffmpeg  pg_ffmpeg_can()
 * @return array stills (bool), animations (labels GIF, APNG, WebP),
 *               videos (labels MP4, WebM), clips (bool)
 */
function pg_picture_tr_server_makes_from($can, $formats, $ffmpeg)
{
    $makes = array('stills' => false, 'animations' => array(), 'videos' => array(), 'clips' => false);

    if (!empty($can['paused']) || empty($can['shapes']) || empty($can['text'])) {
        return $makes;
    }

    $makes['stills'] = true;

    foreach (array('gif' => 'GIF', 'apng' => 'APNG', 'webp' => 'WebP') as $format => $label) {
        if (!empty($formats[$format])) {
            $makes['animations'][] = $label;
        }
    }

    foreach (array('mp4' => 'MP4', 'webm' => 'WebM') as $format => $label) {
        if (!empty($ffmpeg[$format])) {
            $makes['videos'][] = $label;
        }
    }

    $makes['clips'] = !empty($ffmpeg['clips']);

    return $makes;
}

/**
 * What the translation job makes on this host: pg_picture_tr_server_makes_from()
 * over the kept probes (each probed once per build and kept in data/temp).
 *
 * @return array stills, animations, videos, clips
 */
function pg_picture_tr_server_makes()
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/image_draw.php');

    return pg_picture_tr_server_makes_from(pg_image_draw_can(), pg_anim_encode_formats(), pg_ffmpeg_can());
}

/**
 * The Pictures group's sentence on animations and videos for this host:
 * the formats the server makes of them (pg_picture_tr_server_makes()),
 * the rest left to an open panel.
 *
 * @param array $makes pg_picture_tr_server_makes_from()
 * @return string
 */
function pg_picture_tr_server_note($makes)
{
    $formats = array_merge((array) ($makes['animations'] ?? array()), (array) ($makes['videos'] ?? array()));

    if (empty($makes['stills']) || !$formats) {
        return lang('An animation or a video is made by an open panel too; a long one only on "Draw the waiting pictures".');
    }

    return str_replace('{formats}', implode(', ', $formats), lang('On this server an animation or a video saved as {formats} is made by the server too, with nobody in the panel; the others by an open panel, a long one only on "Draw the waiting pictures".'));
}
