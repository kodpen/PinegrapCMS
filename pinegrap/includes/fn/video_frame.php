<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A video's own frame and its facts, read by the host's ffmpeg
 * (includes/fn/ffmpeg.php): the frame a list draws for an MP4 or WebM in
 * Files, asked on the video's own address as ?w=<width>&f=webp, and the
 * facts beside it (length in ms, width and height as shown, the video's
 * and the sound's codec).
 *
 * Both are kept in the picture derivative cache (data/cache/img/<key>/):
 * the frame as <width>-<signature>.webp, the facts as
 * video-<signature>.json, the signature taken from this recipe and the
 * source's mtime and size. They are made on the first request, under the
 * derivative's own lock and the server's encode slots
 * (pg_image_encode_slot_take()), never in an upload's request. A read
 * that fails or runs out of time leaves <name>.skip, so the same bytes
 * are not read again for the same answer.
 *
 * The frame is the one at 1 s, or at a tenth of the length when the video
 * is shorter than 10 s: the first frame is often black.
 *
 * Loaded by get_file.php, by the derivative sweep
 * (pg_image_derivative_stale_entries()) and by the panel lists that draw a
 * video's frame (File Manager, picker, the Artifact Canvas's video list:
 * pg_video_list_details()), not by functions.php. Needs
 * includes/image_engine.php for the cache's helpers and the WebP encode.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/ffmpeg.php');

/**
 * The file name extensions of the videos that get a frame. Pure.
 *
 * @return string[]
 */
function pg_video_frame_extensions()
{
    return array('mp4', 'm4v', 'webm');
}

/**
 * Whether a file with this extension gets a frame. Pure.
 *
 * @param string $extension lower case, without the dot
 * @return bool
 */
function pg_video_frame_source_ok($extension)
{
    return in_array(strtolower((string) $extension), pg_video_frame_extensions(), true);
}

/**
 * The frame a query string asks for: ?f=webp, with ?w= the width (0 for
 * the video's own). Pure.
 *
 * @param array $query $_GET
 * @return array|null width; null when no frame is asked for
 */
function pg_video_frame_request($query)
{
    if (!is_array($query) || !isset($query['f']) || !is_string($query['f']) || (strtolower(trim($query['f'])) !== 'webp')) {
        return null;
    }

    $width = 0;

    if (isset($query['w']) && is_string($query['w']) && preg_match('/^[0-9]{1,5}$/', $query['w'])) {
        $width = (int) $query['w'];
    }

    return array('width' => $width);
}

/**
 * The signature of a video's frames and facts: the recipe, the source's
 * mtime and size. Pure.
 *
 * @param int $mtime
 * @param int $size
 * @return string 12 hex characters
 */
function pg_video_signature($mtime, $size)
{
    return substr(md5('video1:' . (int) $mtime . ':' . (int) $size), 0, 12);
}

/**
 * A frame's file name in the video's cache folder. Pure.
 *
 * @param int    $width
 * @param string $signature pg_video_signature()
 * @return string
 */
function pg_video_frame_file_name($width, $signature)
{
    return ((int) $width) . '-' . $signature . '.webp';
}

/**
 * The facts' file name in the video's cache folder. Pure.
 *
 * @param string $signature pg_video_signature()
 * @return string
 */
function pg_video_facts_file_name($signature)
{
    return 'video-' . $signature . '.json';
}

/**
 * The time the frame is taken at: 1 s, or a tenth of the length when the
 * video is shorter than 10 s; 1 s when the length is not known (a WebM a
 * browser recorded names none). Pure.
 *
 * @param int $ms the length
 * @return int ms
 */
function pg_video_frame_time($ms)
{
    $ms = (int) $ms;

    return (($ms > 0) && ($ms < 10000)) ? (int) floor($ms / 10) : 1000;
}

/**
 * The facts of a video from ffmpeg's -i text: its first input's length,
 * the first video stream that is not a cover picture (its size as shown:
 * widened by a sample aspect ratio that is not 1:1, then turned by the
 * display matrix), and the first sound stream. Pure.
 *
 * @param string $log ffmpeg's error output
 * @return array|null ms (0 when not named), width, height, video, audio
 *                    ('' when none); null without a video stream
 */
function pg_video_facts_from($log)
{
    $log = str_replace("\r", '', (string) $log);

    // Only the first input: an output's streams are listed under
    // "Output #0" with the same words.
    $out = strpos($log, "\nOutput #");

    if ($out !== false) {
        $log = substr($log, 0, $out);
    }

    $ms = 0;

    if (preg_match('/^\s*Duration:\s*(\d+):(\d{2}):(\d{2}(?:\.\d+)?)/m', $log, $m)) {
        $ms = (int) round((((int) $m[1] * 3600) + ((int) $m[2] * 60) + (float) $m[3]) * 1000);
    }

    $lines = explode("\n", $log);
    $facts = null;
    $audio = '';

    foreach ($lines as $i => $line) {

        if (!preg_match('/^\s*Stream #0:\d+\S*:\s*(Video|Audio):\s*([A-Za-z0-9_]+)(.*)$/', $line, $m)) {
            continue;
        }

        if ($m[1] === 'Audio') {
            if ($audio === '') {
                $audio = strtolower($m[2]);
            }
            continue;
        }

        if (($facts !== null) || (stripos($m[3], '(attached pic)') !== false) || !preg_match('/,\s(\d{1,5})x(\d{1,5})(?=[\s,]|$)/', $m[3], $size)) {
            continue;
        }

        $width = (int) $size[1];
        $height = (int) $size[2];

        if (($width < 1) || ($height < 1)) {
            continue;
        }

        // Pixels that are not square (a PAL DVD's 720x576 at 16:15, HDV's
        // 1440x1080 at 4:3): a player draws the picture that much wider.
        if (preg_match('/\bSAR (\d{1,5}):(\d{1,5})\b/', $m[3], $sar) && ((int) $sar[1] > 0) && ((int) $sar[2] > 0) && ($sar[1] !== $sar[2])) {
            $width = max(1, (int) round($width * (int) $sar[1] / (int) $sar[2]));
        }

        // The rotation of this stream: the display matrix below it (or the
        // older "rotate" tag), up to the next stream.
        for ($j = $i + 1; isset($lines[$j]) && !preg_match('/^\s*Stream #/', $lines[$j]); $j++) {
            if (preg_match('/rotation of (-?[0-9.]+) degrees|^\s*rotate\s*:\s*(-?[0-9.]+)/', $lines[$j], $turn)) {
                $angle = (int) round((float) (($turn[1] !== '') ? $turn[1] : $turn[2]));

                if ((abs($angle) % 180) === 90) {
                    list($width, $height) = array($height, $width);
                }
                break;
            }
        }

        $facts = array('ms' => $ms, 'width' => $width, 'height' => $height, 'video' => strtolower($m[2]));
    }

    if ($facts === null) {
        return null;
    }

    $facts['audio'] = $audio;

    return $facts;
}

/**
 * The argument list that reads a video's facts: its input alone, so
 * ffmpeg lists it and stops, asking for an output. Pure.
 *
 * @param string $path
 * @param string $demuxer pg_ffmpeg_input_format()
 * @return array
 */
function pg_video_facts_args($path, $demuxer)
{
    return array('-nostdin', '-hide_banner', '-protocol_whitelist', 'file', '-f', (string) $demuxer, '-i', 'file:' . $path);
}

/**
 * The argument list that writes one frame at $at ms as a PNG of $width by
 * $height, turned as the video is shown. The height is given, not left to
 * the scale filter: its -1 keeps the stored pixels' ratio, which squeezes a
 * video whose pixels are not square. Pure.
 *
 * @param string $path
 * @param string $demuxer pg_ffmpeg_input_format()
 * @param int    $at      ms
 * @param int    $width
 * @param int    $height  pg_video_frame_height()
 * @param string $out     the PNG's path
 * @return array
 */
function pg_video_frame_args($path, $demuxer, $at, $width, $height, $out)
{
    return array('-nostdin', '-hide_banner', '-loglevel', 'error', '-y',
        '-protocol_whitelist', 'file', '-f', (string) $demuxer, '-ss', pg_ffmpeg_seconds($at), '-i', 'file:' . $path,
        '-map', '0:v:0', '-an', '-sn', '-dn', '-frames:v', '1', '-vf', 'scale=' . max(1, (int) $width) . ':' . max(1, (int) $height) . ':flags=bicubic,setsar=1',
        '-threads', '2', '-f', 'image2', '-c:v', 'png', '-update', '1', 'file:' . $out);
}

/**
 * A frame's height at $width, from the size the facts name as shown. Pure.
 *
 * @param int   $width
 * @param array $facts pg_video_facts_from()'s fields
 * @return int
 */
function pg_video_frame_height($width, $facts)
{
    $shown_width = isset($facts['width']) ? (int) $facts['width'] : 0;
    $shown_height = isset($facts['height']) ? (int) $facts['height'] : 0;

    if (($shown_width < 1) || ($shown_height < 1)) {
        return max(1, (int) $width);
    }

    return max(1, (int) round((int) $width * $shown_height / $shown_width));
}

/**
 * The demuxer a video is read with: MP4 (mov) or WebM (matroska) named by
 * its bytes; '' for anything else, which is not handed to ffmpeg.
 *
 * @param string $path
 * @return string
 */
function pg_video_demuxer($path)
{
    $demuxer = pg_ffmpeg_input_format((string) @file_get_contents($path, false, null, 0, 64));

    return in_array($demuxer, array('mov', 'matroska'), true) ? $demuxer : '';
}

/**
 * Where a video's frames and facts are kept and under which signature.
 *
 * @param string     $path      the video on this disk
 * @param int|string $key       the cache folder's name (files.id)
 * @param string     $directory pg_image_derivative_directory()
 * @return array|null folder, signature, demuxer; null when the file is no
 *                    MP4 or WebM, cannot be read or the key is not one
 */
function pg_video_cache_target($path, $key, $directory)
{
    $key = (string) $key;

    if (((string) $directory === '') || !preg_match('/^[A-Za-z0-9_-]{1,64}$/', $key)
        || !pg_video_frame_source_ok(pathinfo((string) $path, PATHINFO_EXTENSION))) {
        return null;
    }

    clearstatcache(true, $path);
    $mtime = @filemtime($path);
    $size = @filesize($path);

    if (($mtime === false) || ($size === false) || ($size < 1)) {
        return null;
    }

    $demuxer = pg_video_demuxer($path);

    if ($demuxer === '') {
        return null;
    }

    return array(
        'folder'    => rtrim((string) $directory, '/\\') . '/' . $key,
        'signature' => pg_video_signature($mtime, $size),
        'demuxer'   => $demuxer);
}

/**
 * Take the lock and an encode slot a read of $target_path is made under,
 * after the checks every made file shares: not made already, no .skip,
 * the folder writable, no attempt that died part way.
 *
 * @param string $folder
 * @param string $target_path
 * @param string $directory   pg_image_derivative_directory(), the slots' folder
 * @return array status: made (the file is there), none (a .skip), busy,
 *               go (lock and slot are held: lock, slot)
 */
function pg_video_cache_begin($folder, $target_path, $directory)
{
    $made = function () use ($target_path) {
        clearstatcache(true, $target_path);

        return @is_file($target_path) && (@filesize($target_path) > 0);
    };

    if ($made()) {
        return array('status' => 'made');
    }

    if (@is_file($target_path . '.skip')) {
        return array('status' => 'none');
    }

    if ((!@is_dir($folder) && !@mkdir($folder, 0755, true) && !@is_dir($folder)) || !pg_dir_writable($folder)) {
        return array('status' => 'busy');
    }

    $lock = @fopen($target_path . '.lock', 'c');

    if (!$lock) {
        return array('status' => 'busy');
    }

    if (!@flock($lock, LOCK_EX | LOCK_NB)) {
        @fclose($lock);

        return array('status' => 'busy');
    }

    if ($made()) {
        pg_image_derivative_unlock($lock, $target_path);

        return array('status' => 'made');
    }

    // An attempt that started and never finished: one try, as a picture's.
    if (@is_file($target_path . '.try')) {
        @unlink($target_path . '.try');
        pg_image_derivative_put($target_path . '.skip', '');
        pg_image_derivative_unlock($lock, $target_path);

        return array('status' => 'none');
    }

    $slot = pg_image_encode_slot_take($directory);

    if ($slot === null) {
        pg_image_derivative_unlock($lock, $target_path);

        return array('status' => 'busy');
    }

    @touch($target_path . '.try');
    pg_ignore_user_abort(true);

    if (function_exists('set_time_limit')) {
        pg_time_limit(120);
    }

    return array('status' => 'go', 'lock' => $lock, 'slot' => $slot);
}

/**
 * Let go of what pg_video_cache_begin() took; a failed read leaves
 * <name>.skip, and the files of an earlier signature that $pattern
 * matches go.
 *
 * @param array       $begun       pg_video_cache_begin()'s go answer
 * @param string      $target_path
 * @param bool        $skip        the read failed for these bytes
 * @param string|null $pattern     a regular expression over the folder's
 *                                 names, the made file and its .skip spared
 * @return void
 */
function pg_video_cache_end($begun, $target_path, $skip, $pattern)
{
    pg_image_encode_slot_release($begun['slot']);
    @unlink($target_path . '.try');

    if ($skip) {
        pg_image_derivative_put($target_path . '.skip', '');
    }

    if ($pattern !== null) {
        $keep = basename($target_path);

        foreach ((array) @scandir(dirname($target_path)) as $entry) {
            if (($entry !== $keep) && ($entry !== $keep . '.skip') && preg_match($pattern, (string) $entry)) {
                @unlink(dirname($target_path) . '/' . $entry);
            }
        }
    }

    pg_image_derivative_unlock($begun['lock'], $target_path);
}

/**
 * A video's facts with what became of the read.
 *
 * @param string      $path      the video on this disk
 * @param int|string  $key       the cache folder's name (files.id)
 * @param string|null $directory pg_image_derivative_directory() when null
 * @return array status (facts, none: no MP4 or WebM, no ffmpeg, a failed
 *               or timed-out read; busy), facts (pg_video_facts_from())
 */
function pg_video_facts_state($path, $key, $directory = null)
{
    $none = array('status' => 'none', 'facts' => null);
    $directory = ($directory === null) ? pg_image_derivative_directory() : (string) $directory;
    $target = pg_video_cache_target($path, $key, $directory);

    if ($target === null) {
        return $none;
    }

    $file = $target['folder'] . '/' . pg_video_facts_file_name($target['signature']);
    $read = function () use ($file) {
        $facts = @json_decode((string) @file_get_contents($file), true);

        return (is_array($facts) && isset($facts['ms'], $facts['width'], $facts['height'], $facts['video'], $facts['audio'])) ? $facts : null;
    };

    $facts = $read();

    if ($facts !== null) {
        return array('status' => 'facts', 'facts' => $facts);
    }

    // No ffmpeg is this server's state, which can change while the file
    // does not: nothing is remembered for it.
    $binary = pg_ffmpeg_binary();

    if ($binary === '') {
        return $none;
    }

    $begun = pg_video_cache_begin($target['folder'], $file, $directory);

    if ($begun['status'] === 'made') {
        $facts = $read();

        return ($facts !== null) ? array('status' => 'facts', 'facts' => $facts) : $none;
    }

    if ($begun['status'] !== 'go') {
        return array('status' => $begun['status'], 'facts' => null);
    }

    $run = pg_ffmpeg_run($binary, pg_video_facts_args($path, $target['demuxer']), pg_ffmpeg_limits()['clip']);
    $facts = $run['timeout'] ? null : pg_video_facts_from($run['log']);
    $kept = ($facts !== null) && pg_image_derivative_put($file, (string) json_encode($facts));

    pg_video_cache_end($begun, $file, $facts === null, '/^video-[0-9a-f]{12}\.json(\.skip)?$/');

    if ($facts === null) {
        return $none;
    }

    return $kept ? array('status' => 'facts', 'facts' => $facts) : array('status' => 'busy', 'facts' => $facts);
}

/**
 * A video's facts as they are kept beside its frames, without reading the
 * video: null until a frame or a facts read made them, or when the file is
 * no MP4 or WebM on this disk. For a list drawn in the same request as
 * many others, which never starts ffmpeg.
 *
 * @param string      $path      the video on this disk
 * @param int|string  $key       the cache folder's name (files.id)
 * @param string|null $directory pg_image_derivative_directory() when null
 * @return array|null pg_video_facts_from()'s fields
 */
function pg_video_facts_kept($path, $key, $directory = null)
{
    $directory = ($directory === null) ? pg_image_derivative_directory() : (string) $directory;
    $target = pg_video_cache_target($path, $key, $directory);

    if ($target === null) {
        return null;
    }

    $facts = @json_decode((string) @file_get_contents($target['folder'] . '/' . pg_video_facts_file_name($target['signature'])), true);

    return (is_array($facts) && isset($facts['ms'], $facts['width'], $facts['height'], $facts['video'], $facts['audio'])) ? $facts : null;
}

/**
 * A video's facts, read once and kept beside its frames.
 *
 * @param string     $path the video on this disk
 * @param int|string $key  the cache folder's name (files.id)
 * @return array|null ms (0 when the file names no length), width, height
 *                    (as shown), video, audio (the codecs' names, audio ''
 *                    without sound); null when they cannot be had now
 */
function pg_video_facts($path, $key)
{
    $state = pg_video_facts_state($path, $key);

    return $state['facts'];
}

/**
 * A video's frame as WebP at one of the derivative widths, read once and
 * kept: the frame at pg_video_frame_time() written by ffmpeg as a PNG of
 * the width, then encoded by the image engine.
 *
 * @param string      $path      the video on this disk
 * @param int|string  $key       the cache folder's name (files.id)
 * @param int         $width     asked; 0 for the video's own
 * @param string|null $directory pg_image_derivative_directory() when null
 * @return array status (frame: path is the WebP; none: no frame for this
 *               video now or for these bytes; busy: another request or
 *               every encode slot is at work, or the folder cannot be
 *               written), path, width
 */
function pg_video_frame($path, $key, $width, $directory = null)
{
    $directory = ($directory === null) ? pg_image_derivative_directory() : (string) $directory;
    $answer = array('status' => 'none', 'path' => '', 'width' => 0);
    $state = pg_video_facts_state($path, $key, $directory);

    if ($state['status'] !== 'facts') {
        $answer['status'] = $state['status'];

        return $answer;
    }

    $facts = $state['facts'];
    $target = pg_video_cache_target($path, $key, $directory);
    $width = pg_image_derivative_width($width, $facts['width']);

    if (($target === null) || ($width < 1)) {
        return $answer;
    }

    $file = $target['folder'] . '/' . pg_video_frame_file_name($width, $target['signature']);
    $made = array('status' => 'frame', 'path' => $file, 'width' => $width);

    clearstatcache(true, $file);

    if (@is_file($file) && (@filesize($file) > 0)) {
        return $made;
    }

    $binary = pg_ffmpeg_binary();

    if ($binary === '') {
        return $answer;
    }

    $begun = pg_video_cache_begin($target['folder'], $file, $directory);

    if ($begun['status'] === 'made') {
        return $made;
    }

    if ($begun['status'] !== 'go') {
        $answer['status'] = $begun['status'];

        return $answer;
    }

    // The PNG sits beside the frame under a .tmp name the sweep knows.
    $png = $file . '.tmp' . (function_exists('getmypid') ? getmypid() : mt_rand()) . 'png';
    $at = pg_video_frame_time($facts['ms']);
    $height = pg_video_frame_height($width, $facts);
    $run = pg_ffmpeg_run($binary, pg_video_frame_args($path, $target['demuxer'], $at, $width, $height, $png), pg_ffmpeg_limits()['clip']);

    clearstatcache(true, $png);

    // Nothing at that time: a video of unknown length shorter than a
    // second, or a picture track shorter than the sound (a song under its
    // one cover picture). Its first frame then.
    if (!$run['timeout'] && ($at > 0) && (!@is_file($png) || (@filesize($png) < 1))) {
        $run = pg_ffmpeg_run($binary, pg_video_frame_args($path, $target['demuxer'], 0, $width, $height, $png), pg_ffmpeg_limits()['clip']);
        clearstatcache(true, $png);
    }

    $data = '';
    $reason = '';

    if (!$run['timeout'] && ($run['code'] === 0) && @is_file($png) && (@filesize($png) > 0)) {
        $report = pg_process_image_file($png, array('format' => 'webp', 'quality' => 82, 'write' => false));
        $data = ($report['status'] === 'success') ? (string) $report['data'] : '';
        $reason = (string) $report['reason'];
    }

    @unlink($png);

    // A server that cannot write WebP may learn to: nothing is remembered
    // for it, as for a picture.
    $server = in_array($reason, array('no_library', 'no_webp'), true);
    $kept = ($data !== '') && pg_image_derivative_put($file, $data);

    pg_video_cache_end($begun, $file, ($data === '') && !$server, '/^' . $width . '-[0-9a-f]{12}\.webp(\.skip)?$/');

    if ($kept) {
        return $made;
    }

    $answer['status'] = ($data !== '') ? 'busy' : 'none';

    return $answer;
}

/**
 * A video's frame, waiting up to $limit_ms for another request's frame or
 * for an encode slot. A list asks for six frames at once and a server has
 * two slots (pg_image_encode_slot_count()): answered busy at once, the
 * other four were a 503 that an img takes as an error, so a folder of new
 * videos showed most of them as file icons until it was opened again. A
 * cache folder that cannot be written is answered at once.
 *
 * @param string        $path      the video on this disk
 * @param int|string    $key       the cache folder's name (files.id)
 * @param int           $width     asked; 0 for the video's own
 * @param string|null   $directory pg_image_derivative_directory() when null
 * @param int           $limit_ms  how long it may wait in all
 * @param callable|null $pause     called with the ms to wait (usleep)
 * @return array pg_video_frame()'s answer; busy once the time is up
 */
function pg_video_frame_waited($path, $key, $width, $directory = null, $limit_ms = 8000, $pause = null)
{
    $directory = ($directory === null) ? pg_image_derivative_directory() : (string) $directory;
    $folder = rtrim($directory, '/\\') . '/' . $key;
    $step = 250;
    $waited = 0;

    while (true) {
        $frame = pg_video_frame($path, $key, $width, $directory);

        // A folder that cannot be written is busy until someone fixes it:
        // answered at once, not after the wait.
        if (($frame['status'] !== 'busy') || (($waited + $step) > (int) $limit_ms) || !pg_dir_writable($folder)) {
            return $frame;
        }

        if ($pause === null) {
            usleep($step * 1000);
        } else {
            call_user_func($pause, $step);
        }

        $waited += $step;
    }
}

/**
 * Which entries of a video's cache folder are stale: frames and facts of
 * another signature, their .skip and .try, and a .lock or .tmp left an
 * hour. Pure.
 *
 * @param array $entries name => mtime
 * @param array $source  mtime, size
 * @param int   $now
 * @return string[]
 */
function pg_video_cache_stale($entries, $source, $now)
{
    $current = pg_video_signature($source['mtime'], $source['size']);
    $stale = array();

    foreach ($entries as $name => $mtime) {

        if (!preg_match('/^(?:\d+-([0-9a-f]{12})\.webp|video-([0-9a-f]{12})\.json)(\.skip|\.try|\.lock|\.tmp[0-9a-z]*)?$/', (string) $name, $match)) {
            continue;
        }

        $suffix = isset($match[3]) ? $match[3] : '';

        if (($suffix === '.lock') || (strpos($suffix, '.tmp') === 0)) {
            if (($now - (int) $mtime) > 3600) {
                $stale[] = $name;
            }
            continue;
        }

        $signature = ($match[1] !== '') ? $match[1] : $match[2];

        if ($signature !== $current) {
            $stale[] = $name;
        }
    }

    return $stale;
}

/**
 * A video's length as a list shows it: "0:42", "12:05", "1:03:20" from an
 * hour on; '' when the length is not known. Pure.
 *
 * @param int $ms
 * @return string
 */
function pg_video_length_label($ms)
{
    $ms = (int) $ms;

    if ($ms < 1) {
        return '';
    }

    // A video of half a second reads 0:01, not 0:00.
    $seconds = max(1, (int) round($ms / 1000));
    $hours = intdiv($seconds, 3600);
    $minutes = intdiv($seconds % 3600, 60);
    $seconds = $seconds % 60;

    return ($hours > 0)
        ? $hours . ':' . sprintf('%02d:%02d', $minutes, $seconds)
        : $minutes . ':' . sprintf('%02d', $seconds);
}

/**
 * A video's length as a screen reader says it: "Length: 1 minute 3
 * seconds"; '' when the length is not known.
 *
 * @param int $ms
 * @return string
 */
function pg_video_length_spoken($ms)
{
    $ms = (int) $ms;

    if ($ms < 1) {
        return '';
    }

    $seconds = max(1, (int) round($ms / 1000));
    $units = array(
        array(intdiv($seconds, 3600), lang('1 hour'), lang('{n} hours')),
        array(intdiv($seconds % 3600, 60), lang('1 minute'), lang('{n} minutes')),
        array($seconds % 60, lang('1 second'), lang('{n} seconds')));
    $parts = array();

    foreach ($units as $unit) {
        if ($unit[0] > 0) {
            $parts[] = ($unit[0] === 1) ? $unit[1] : str_replace('{n}', (string) $unit[0], $unit[2]);
        }
    }

    return str_replace('{time}', implode(' ', $parts), lang('Length: {time}'));
}

/**
 * Whether the panel's lists ask for a video's frame: only where the host's
 * ffmpeg reads a clip's frames (pg_ffmpeg_can()'s clips, its probe kept in
 * data/temp). Elsewhere a list draws the file icon as it always did.
 *
 * @return bool
 */
function pg_video_list_frames()
{
    $can = pg_ffmpeg_can();

    return !empty($can['clips']);
}

/**
 * What a panel list draws for a file of Files that may be a video: whether
 * it asks for the frame, and the length and size where the facts were read.
 *
 * @param string     $name       the file's name in Files
 * @param int|string $id         files.id
 * @param bool       $attachment a form or comment upload: no frame
 * @return array video (an MP4 or WebM by its name), frame (the list asks
 *               for one), length_ms, length_label, length_spoken,
 *               video_width, video_height (0 when not read)
 */
function pg_video_list_details($name, $id, $attachment = false)
{
    $details = array('video' => false, 'frame' => false, 'length_ms' => 0, 'length_label' => '',
        'length_spoken' => '', 'video_width' => 0, 'video_height' => 0);

    if (!pg_video_frame_source_ok(pathinfo((string) $name, PATHINFO_EXTENSION))) {
        return $details;
    }

    $details['video'] = true;

    if ($attachment || !defined('FILE_DIRECTORY_PATH') || !pg_video_list_frames()) {
        return $details;
    }

    $details['frame'] = true;
    $facts = pg_video_facts_kept(FILE_DIRECTORY_PATH . '/' . $name, $id);

    if ($facts !== null) {
        $details['length_ms'] = (int) $facts['ms'];
        $details['length_label'] = pg_video_length_label($facts['ms']);
        $details['length_spoken'] = pg_video_length_spoken($facts['ms']);
        $details['video_width'] = (int) $facts['width'];
        $details['video_height'] = (int) $facts['height'];
    }

    return $details;
}

/**
 * The codecs most browsers play in an MP4 or WebM: video, then sound.
 * FLAC is played in both by Chrome, Edge, Firefox and Safari. Pure.
 *
 * @return array video, audio: ffmpeg's codec names
 */
function pg_video_browser_codecs()
{
    return array(
        'video' => array('h264', 'vp8', 'vp9', 'av1'),
        'audio' => array('aac', 'mp3', 'opus', 'vorbis', 'flac'));
}

/**
 * The warning a video's facts give: its video codec, or its sound's, is
 * one most browsers do not play. Pure but for lang().
 *
 * @param array|null $facts pg_video_facts_from()'s fields
 * @return string '' when browsers play it or nothing was read
 */
function pg_video_codec_warning($facts)
{
    if (!is_array($facts) || !isset($facts['video'])) {
        return '';
    }

    $codecs = pg_video_browser_codecs();
    $video = strtolower((string) $facts['video']);
    $audio = isset($facts['audio']) ? strtolower((string) $facts['audio']) : '';
    $video_bad = ($video !== '') && !in_array($video, $codecs['video'], true);
    $audio_bad = ($audio !== '') && !in_array($audio, $codecs['audio'], true);

    if ($video_bad) {
        // A file whose sound is wrong too names both: saving it again
        // as the sentence says changes both.
        $named = strtoupper($video) . ($audio_bad ? ', ' . strtoupper($audio) : '');

        return str_replace('{codec}', $named, lang('Most browsers cannot play this video ({codec}). Save it as an H.264 MP4 or a WebM.'));
    }

    if ($audio_bad) {
        return str_replace('{codec}', strtoupper($audio), lang('Most browsers cannot play this video\'s sound ({codec}).'));
    }

    return '';
}

/**
 * The codec warning for a file just uploaded to Files: its facts read
 * once (within the clip read's limit, kept beside its frames for the
 * lists), only for an MP4, WebM or MOV and only where the host's ffmpeg
 * reads clips. A read that fails, runs out of time or finds the reader busy
 * says nothing. Never a refusal: the file is kept either way.
 *
 * A .mov is what an iPhone's camera saves, HEVC by default. It gets no
 * frame, so its facts are read here alone and kept nowhere.
 *
 * @param string      $path      the video on this disk
 * @param int|string  $key       files.id
 * @param string|null $directory pg_image_derivative_directory() when null
 * @return string '' or the warning
 */
function pg_video_upload_warning($path, $key, $directory = null)
{
    $extension = strtolower(pathinfo((string) $path, PATHINFO_EXTENSION));

    if ((($extension !== 'mov') && !pg_video_frame_source_ok($extension)) || !pg_video_list_frames()) {
        return '';
    }

    if ($extension === 'mov') {
        $binary = pg_ffmpeg_binary();
        $demuxer = ($binary !== '') ? pg_video_demuxer($path) : '';
        $slot = ($demuxer !== '') ? pg_image_encode_slot_take(($directory === null) ? pg_image_derivative_directory() : $directory) : null;

        if ($slot === null) {
            return '';
        }

        $run = pg_ffmpeg_run($binary, pg_video_facts_args($path, $demuxer), pg_ffmpeg_limits()['clip']);
        pg_image_encode_slot_release($slot);

        return $run['timeout'] ? '' : pg_video_codec_warning(pg_video_facts_from($run['log']));
    }

    $state = pg_video_facts_state($path, $key, $directory);

    return pg_video_codec_warning($state['facts']);
}
