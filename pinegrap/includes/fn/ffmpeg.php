<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The host's ffmpeg, for the MP4 and WebM copies of a translated
 * animation the server makes (includes/fn/picture_server_frames.php).
 * ffmpeg is never shipped or fetched: it is used where the host has it
 * installed, found on PATH or in the usual folders, and nothing changes
 * on a host without it.
 *
 * It is called without a shell: proc_open() with the command as an
 * argument list (PHP 7.4 and later), each input read only through the
 * file and pipe protocols (-protocol_whitelist file,pipe), from the files
 * the caller names, under a time limit after which it is killed and a
 * size limit on the file it writes.
 *
 * pg_ffmpeg_can() says what this host makes: an MP4 (H.264 and AAC) and
 * a WebM (VP9 and Opus), each found by encoding a two-frame fixture with
 * a sound through the same argument list a copy uses, and whether it reads
 * a video clip's frames back (pg_ffmpeg_clip_read()). The answer is kept
 * in data/temp/ffmpeg.json per binary and PHP build.
 *
 * Every input is read through a demuxer named from its bytes
 * (pg_ffmpeg_input_format()), never one ffmpeg guesses: a playlist or a
 * concat list could name other files.
 *
 * Loaded by includes/fn/picture_server_frames.php and System Status, not
 * by functions.php.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

/**
 * The limits of a call. Pure.
 *
 * @return array seconds (an encode's run before it is killed), probe
 *               (seconds of one probing call), bytes (the largest file
 *               written), log (bytes of its error output kept), sounds
 *               (mixed into one copy, as the editor's SOUND_MAX),
 *               clip (seconds of one read of a clip's frames), chunk (the
 *               most frames one read writes)
 */
function pg_ffmpeg_limits()
{
    return array(
        'seconds' => 60,
        'probe'   => 20,
        'bytes'   => 256 * 1024 * 1024,
        'log'     => 65536,
        'sounds'  => 20,
        'clip'    => 8,
        'chunk'   => 30,
    );
}

/**
 * The encoders each format needs: the video's and the sound's. Pure.
 *
 * @return array format => array(video, audio)
 */
function pg_ffmpeg_codecs()
{
    return array('mp4' => array('libx264', 'aac'), 'webm' => array('libvpx-vp9', 'libopus'));
}

/**
 * Whether PHP may start ffmpeg here without a shell: proc_open() and the
 * calls that watch it are not disabled, and the command can be given as
 * a list (PHP 7.4).
 *
 * @return bool
 */
function pg_ffmpeg_allowed()
{
    foreach (array('proc_open', 'proc_get_status', 'proc_terminate', 'proc_close', 'stream_select', 'stream_set_blocking') as $name) {
        if (!function_exists($name)) {
            return false;
        }
    }

    return PHP_VERSION_ID >= 70400;
}

/**
 * The folders ffmpeg is looked for in: PATH's, then the usual ones. Pure.
 *
 * @param string $path    the PATH variable
 * @param bool   $windows
 * @return string[] full names of the binary, each once
 */
function pg_ffmpeg_candidates($path, $windows = false)
{
    $dirs = array_filter(explode($windows ? ';' : ':', (string) $path), 'strlen');

    if (!$windows) {
        $dirs = array_merge($dirs, array('/usr/bin', '/usr/local/bin', '/opt/homebrew/bin', '/opt/local/bin', '/snap/bin'));
    }

    $out = array();

    foreach ($dirs as $dir) {
        $dir = rtrim(trim($dir, " \t\""), '/\\');

        // Only a full path: a relative PATH entry would follow the
        // working folder.
        if (($dir === '') || (!$windows && ($dir[0] !== '/')) || ($windows && !preg_match('/^[A-Za-z]:[\\\\\/]/', $dir))) {
            continue;
        }

        $name = $dir . ($windows ? '\\ffmpeg.exe' : '/ffmpeg');

        if (!in_array($name, $out, true)) {
            $out[] = $name;
        }
    }

    return $out;
}

/**
 * This host's ffmpeg, '' when none is found or PHP may not start it.
 *
 * @return string
 */
function pg_ffmpeg_binary()
{
    if (!pg_ffmpeg_allowed()) {
        return '';
    }

    $windows = DIRECTORY_SEPARATOR === '\\';

    foreach (pg_ffmpeg_candidates((string) getenv('PATH'), $windows) as $name) {
        // A folder outside open_basedir only warns.
        if (@is_file($name) && @is_executable($name)) {
            return $name;
        }
    }

    return '';
}

/**
 * ffmpeg run with $args as a list, no shell between: its error output
 * read while it runs, killed when $seconds are over.
 *
 * @param string $binary
 * @param array  $args
 * @param float  $seconds
 * @return array code (the exit code, -1 when it did not start or was
 *               killed), log (its error output, at most the limit),
 *               out (its standard output, at most the limit), timeout
 */
function pg_ffmpeg_run($binary, $args, $seconds)
{
    $result = array('code' => -1, 'log' => '', 'out' => '', 'timeout' => false);
    $keep = pg_ffmpeg_limits()['log'];

    if (($binary === '') || !pg_ffmpeg_allowed()) {
        return $result;
    }

    $command = array_merge(array((string) $binary), array_map('strval', array_values($args)));
    $spec = array(0 => array('pipe', 'r'), 1 => array('pipe', 'w'), 2 => array('pipe', 'w'));
    // An argument list never passes through a shell (PHP 7.4+, checked
    // by pg_ffmpeg_allowed()).
    $process = @proc_open($command, $spec, $pipes, null, null, array('bypass_shell' => true)); // phpcs:ignore PHPCompatibility.FunctionUse.NewFunctionParameters -- an array command is used only from PHP 7.4, pg_ffmpeg_allowed()

    if (!is_resource($process)) {
        return $result;
    }

    fclose($pipes[0]);
    stream_set_blocking($pipes[1], false);
    stream_set_blocking($pipes[2], false);
    $end = microtime(true) + (float) $seconds;
    $open = array(1 => $pipes[1], 2 => $pipes[2]);

    while ($open) {
        $left = $end - microtime(true);

        if ($left <= 0) {
            $result['timeout'] = true;
            break;
        }

        $read = array_values($open);
        $write = null;
        $except = null;

        if (@stream_select($read, $write, $except, 0, (int) min(200000, $left * 1000000)) === false) {
            break;
        }

        foreach ($open as $n => $pipe) {
            $chunk = (string) @fread($pipe, 65536);
            $key = ($n === 1) ? 'out' : 'log';

            if (strlen($result[$key]) < $keep) {
                $result[$key] .= substr($chunk, 0, $keep - strlen($result[$key]));
            }

            if (feof($pipe)) {
                fclose($pipe);
                unset($open[$n]);
            }
        }
    }

    // Closed output is not the end: proc_close() waits for the process with
    // no limit, so its end is awaited only until the time is over. A failed
    // select leaves the loop early and is waited for the same way.
    $status = @proc_get_status($process);

    while (!$result['timeout'] && is_array($status) && !empty($status['running'])) {
        if (microtime(true) >= $end) {
            $result['timeout'] = true;
            break;
        }

        usleep(20000);
        $status = @proc_get_status($process);
    }

    if ($result['timeout']) {
        @proc_terminate($process, 9);
    }

    foreach ($open as $pipe) {
        fclose($pipe);
    }

    $status = is_array($status) && empty($status['running']) ? $status : @proc_get_status($process);
    $code = @proc_close($process);

    // proc_close() answers -1 when proc_get_status() has seen the end.
    if (is_array($status) && empty($status['running']) && ($status['exitcode'] >= 0)) {
        $code = $status['exitcode'];
    }

    $result['code'] = $result['timeout'] ? -1 : (int) $code;

    return $result;
}

/**
 * The encoders an ffmpeg's -encoders list names. Pure.
 *
 * @param string $list
 * @return string[]
 */
function pg_ffmpeg_encoders($list)
{
    preg_match_all('/^\s*[VAS][A-Z.]{5}\s+([A-Za-z0-9_-]+)\s/m', (string) $list, $found);

    return $found[1];
}

/**
 * A second as ffmpeg reads it, from milliseconds. Pure.
 *
 * @param float $ms
 * @return string
 */
function pg_ffmpeg_seconds($ms)
{
    return rtrim(rtrim(sprintf('%.3F', max(0, (float) $ms) / 1000), '0'), '.');
}

/**
 * A sound's gain over its own time (t from its first sample, seconds) as
 * a volume filter's expression: straight ramps between the plan's
 * corners, as the mix's linearRampToValueAtTime() between them. Pure.
 *
 * @param array $gains [time (output ms), gain] corners, in order
 * @param float $when  the sound's start in the output, ms
 * @return string
 */
function pg_ffmpeg_gain_expr($gains, $when)
{
    $gains = array_values((array) $gains);

    if (!$gains) {
        return '0';
    }

    $num = function ($v) {
        return rtrim(rtrim(sprintf('%.6F', (float) $v), '0'), '.');
    };
    $last = count($gains) - 1;
    $expr = $num($gains[$last][1]);

    for ($i = $last - 1; $i >= 0; $i--) {
        $t0 = ((float) $gains[$i][0] - $when) / 1000;
        $t1 = ((float) $gains[$i + 1][0] - $when) / 1000;
        $g0 = (float) $gains[$i][1];
        $g1 = (float) $gains[$i + 1][1];
        $ramp = ($t1 > $t0) ? $num($g0) . '+' . $num($g1 - $g0) . '*(t-' . $num($t0) . ')/' . $num($t1 - $t0) : $num($g1);
        $expr = 'if(lt(t,' . $num($t1) . '),' . $ramp . ',' . $expr . ')';
    }

    return $expr;
}

/**
 * The argument list that writes a video from numbered PNG frames
 * (f00000.png on) and the mix's sounds. The MP4 is H.264 Constrained
 * Baseline with its index first, the WebM VP9, as the editor's writers;
 * every path is given as file:, so no name is read as another protocol;
 * both a key frame every 2 s at the editor's bit rate. Sound is AAC or
 * Opus, 48 kHz stereo at 128 kbit/s, each sound cut, ramped and placed by
 * its plan, mixed by sum. Every input is read only through file and pipe.
 * Pure.
 *
 * @param array  $set    format (mp4, webm), w, h, fps, bitrate, ms (the length)
 * @param string $frames the folder of the frames
 * @param array  $mix    per sound: path (with file:), when, offset, dur, gains (ms),
 *                       demuxer (pg_ffmpeg_input_format(); none for the
 *                       probe's own tone)
 * @param string $out    the file written (a path; file: is put before it)
 * @return array|null the arguments, null for another format
 */
function pg_ffmpeg_video_args($set, $frames, $mix, $out)
{
    $codecs = pg_ffmpeg_codecs();
    $format = (string) ($set['format'] ?? '');

    if (!isset($codecs[$format])) {
        return null;
    }

    $fps = max(1, (int) $set['fps']);
    $args = array('-nostdin', '-hide_banner', '-loglevel', 'error', '-y',
        '-protocol_whitelist', 'file,pipe', '-f', 'image2', '-pattern_type', 'sequence', '-start_number', '0', '-framerate', (string) $fps,
        '-i', 'file:' . rtrim((string) $frames, '/\\') . '/f%05d.png');
    $mix = array_slice(array_values((array) $mix), 0, pg_ffmpeg_limits()['sounds']);
    $graph = array();
    $total = pg_ffmpeg_seconds($set['ms']);

    foreach ($mix as $i => $sound) {
        $args = array_merge($args, array('-protocol_whitelist', 'file,pipe'), empty($sound['demuxer']) ? array() : array('-f', (string) $sound['demuxer']),
            array('-ss', pg_ffmpeg_seconds($sound['offset']), '-t', pg_ffmpeg_seconds($sound['dur']), '-i', (string) $sound['path']));
        $delay = (string) (int) round(max(0, (float) $sound['when']));
        $graph[] = '[' . ($i + 1) . ':a]aformat=sample_rates=48000:channel_layouts=stereo,volume=\'' . pg_ffmpeg_gain_expr($sound['gains'], (float) $sound['when'])
            . '\':eval=frame,adelay=' . $delay . '|' . $delay . ',apad,atrim=0:' . $total . '[a' . $i . ']';
    }

    if ($graph) {
        // Every sound is padded to the length first, so amix's share of
        // each (one over the count) never changes, and given back.
        $graph[] = (count($mix) > 1)
            ? implode('', array_map(function ($i) {
                return '[a' . $i . ']';
            }, array_keys($mix))) . 'amix=inputs=' . count($mix) . ':dropout_transition=0,volume=' . count($mix) . '[aout]'
            : '[a0]anull[aout]';
        $args = array_merge($args, array('-filter_complex', implode(';', $graph), '-map', '0:v', '-map', '[aout]'));
    } else {
        $args = array_merge($args, array('-map', '0:v', '-an'));
    }

    $bitrate = (string) max(250000, (int) ($set['bitrate'] ?? 0));
    $video = ($format === 'mp4')
        ? array('-c:v', $codecs['mp4'][0], '-profile:v', 'baseline', '-preset', 'veryfast')
        : array('-c:v', $codecs['webm'][0], '-deadline', 'realtime', '-cpu-used', '8', '-row-mt', '1');
    $args = array_merge($args, $video, array('-pix_fmt', 'yuv420p', '-b:v', $bitrate, '-g', (string) ($fps * 2),
        '-s', (int) $set['w'] . 'x' . (int) $set['h'], '-r', (string) $fps));

    if ($graph) {
        $args = array_merge($args, array('-c:a', $codecs[$format][1], '-b:a', '128000', '-ar', '48000', '-ac', '2'));
    }

    if ($format === 'mp4') {
        $args = array_merge($args, array('-movflags', '+faststart'));
    }

    return array_merge($args, array('-t', $total, '-fs', (string) pg_ffmpeg_limits()['bytes'], '-threads', '2', '-f', $format, 'file:' . $out));
}

/**
 * Writes a video (pg_ffmpeg_video_args()) and checks what came out: the
 * format's bytes (pg_image_editor_animation_type()), under the size
 * limit.
 *
 * @param string $binary
 * @param array  $set    see pg_ffmpeg_video_args()
 * @param string $frames
 * @param array  $mix
 * @param string $out
 * @param float|null $seconds the time limit, the limits' when null
 * @return string '' when written, else why not: format, run, timeout, file
 */
function pg_ffmpeg_video($binary, $set, $frames, $mix, $out, $seconds = null)
{
    $args = pg_ffmpeg_video_args($set, $frames, $mix, $out);

    if ($args === null) {
        return 'format';
    }

    $run = pg_ffmpeg_run($binary, $args, ($seconds === null) ? pg_ffmpeg_limits()['seconds'] : $seconds);
    clearstatcache(true, $out);

    if ($run['timeout'] || ($run['code'] !== 0)) {
        @unlink($out);

        return $run['timeout'] ? 'timeout' : 'run';
    }

    $size = (int) @filesize($out);
    $head = (string) @file_get_contents($out, false, null, 0, 4096);

    if (($size <= 0) || ($size >= pg_ffmpeg_limits()['bytes']) || !function_exists('pg_image_editor_animation_type')
        || (pg_image_editor_animation_type($head) !== $set['format'])) {
        @unlink($out);

        return 'file';
    }

    return '';
}

/**
 * The demuxer an input is read with, named from its first bytes: MP4 and
 * its kin (mov), WebM and Matroska, MP3, WAV, Ogg (Vorbis, Opus) and ADTS
 * AAC; '' for anything else, which is not handed to ffmpeg. Pure.
 *
 * @param string $head the file's first bytes (64 are enough)
 * @return string
 */
function pg_ffmpeg_input_format($head)
{
    $head = (string) $head;

    if ((strlen($head) >= 12) && (substr($head, 4, 4) === 'ftyp')) {
        return 'mov';
    }

    if (strncmp($head, "\x1a\x45\xdf\xa3", 4) === 0) {
        return 'matroska';
    }

    if ((strncmp($head, 'RIFF', 4) === 0) && (substr($head, 8, 4) === 'WAVE')) {
        return 'wav';
    }

    if (strncmp($head, 'OggS', 4) === 0) {
        return 'ogg';
    }

    if (strncmp($head, 'ID3', 3) === 0) {
        return 'mp3';
    }

    if (strlen($head) >= 2) {
        $a = ord($head[0]);
        $b = ord($head[1]);

        // An ADTS header (12 bits of sync, layer 0), else an MPEG audio
        // frame's sync (layer bits not 0).
        if (($a === 0xff) && (($b & 0xf6) === 0xf0)) {
            return 'aac';
        }

        if (($a === 0xff) && (($b & 0xe0) === 0xe0) && (($b & 0x06) !== 0)) {
            return 'mp3';
        }
    }

    return '';
}

/**
 * The option that keeps every decoded frame as it comes, neither doubled
 * nor dropped: -fps_mode from ffmpeg 5.1, -vsync before. A version line
 * that names no release (a build from the source) is a new one. Pure.
 *
 * @param string $engine the version line (pg_ffmpeg_can()'s engine)
 * @return string
 */
function pg_ffmpeg_fps_option($engine)
{
    if (preg_match('/version\s+n?(\d+)\.(\d+)/', (string) $engine, $m)) {
        return (((int) $m[1] > 5) || (((int) $m[1] === 5) && ((int) $m[2] >= 1))) ? '-fps_mode' : '-vsync';
    }

    return '-fps_mode';
}

/**
 * The argument list that writes a clip's frames from $from ms of its
 * source for $span ms as numbered PNG files of $w x $h (stretched as the
 * editor draws a frame into its box), each decoded frame once, with its
 * time logged by showinfo. Read only through the file protocol and the
 * named demuxer. Pure.
 *
 * @param string $path    the source on this disk
 * @param string $demuxer pg_ffmpeg_input_format()
 * @param float  $from    ms
 * @param float  $span    ms
 * @param int    $w
 * @param int    $h
 * @param string $out     the frames' pattern, a path with %05d
 * @param string $engine  the version line
 * @return array
 */
function pg_ffmpeg_clip_args($path, $demuxer, $from, $span, $w, $h, $out, $engine)
{
    // The filter stops at the run's last frame too, so showinfo logs no
    // frame the file pattern does not get.
    $count = pg_ffmpeg_limits()['chunk'];

    return array('-nostdin', '-hide_banner', '-loglevel', 'info', '-y',
        '-protocol_whitelist', 'file', '-f', (string) $demuxer, '-ss', pg_ffmpeg_seconds($from), '-t', pg_ffmpeg_seconds($span), '-i', 'file:' . $path,
        '-map', '0:v:0', '-an', '-sn', '-dn', '-vf', 'trim=end_frame=' . $count . ',scale=' . max(1, (int) $w) . ':' . max(1, (int) $h) . ':flags=bilinear,setsar=1,showinfo',
        pg_ffmpeg_fps_option($engine), 'passthrough', '-frames:v', (string) $count, '-threads', '2',
        '-f', 'image2', '-start_number', '0', 'file:' . $out);
}

/**
 * The times of the frames a clip read wrote, from showinfo's lines, in
 * order: ms from the read's start. Pure.
 *
 * @param string $log
 * @return float[]
 */
function pg_ffmpeg_clip_times($log)
{
    preg_match_all('/\]\s+n:\s*(\d+)\s+pts:\s*-?\d+\s+pts_time:(-?[0-9.]+(?:e[-+]?\d+)?)/i', (string) $log, $found, PREG_SET_ORDER);
    $times = array();

    foreach ($found as $line) {
        $times[(int) $line[1]] = round((float) $line[2] * 1000, 3);
    }

    ksort($times);

    return (array_keys($times) === range(0, count($times) - 1)) ? array_values($times) : array();
}

/**
 * A clip's frames from $from ms of its source for $span ms, written into
 * $dir as <prefix>00000.png on, each $w x $h.
 *
 * @param string $binary
 * @param string $engine  the version line
 * @param string $path    the source on this disk
 * @param string $demuxer pg_ffmpeg_input_format()
 * @param float  $from    ms
 * @param float  $span    ms
 * @param int    $w
 * @param int    $h
 * @param string $dir
 * @param string $prefix  letters, digits and - only
 * @return array|string the frames as [ms of the source, file] in order;
 *                      why not: run, timeout, file
 */
function pg_ffmpeg_clip_read($binary, $engine, $path, $demuxer, $from, $span, $w, $h, $dir, $prefix)
{
    $prefix = preg_replace('/[^A-Za-z0-9-]/', '', (string) $prefix);

    if (($demuxer === '') || ($prefix === '') || (!is_dir($dir) && !@mkdir($dir, 0755, true))) {
        return 'file';
    }

    // A read left by a run that never ended is not counted with this one.
    foreach ((array) glob($dir . '/' . $prefix . '[0-9][0-9][0-9][0-9][0-9].png') as $file) {
        @unlink($file);
    }

    $run = pg_ffmpeg_run($binary, pg_ffmpeg_clip_args($path, $demuxer, $from, $span, $w, $h, $dir . '/' . $prefix . '%05d.png', $engine), pg_ffmpeg_limits()['clip']);
    $times = pg_ffmpeg_clip_times($run['log']);
    $frames = array();

    foreach ($times as $i => $ms) {
        $file = $dir . '/' . $prefix . sprintf('%05d', $i) . '.png';
        $frames[] = array(max(0, (float) $from) + $ms, $file);
    }

    clearstatcache();
    // Every logged frame written and nothing more, else the times would
    // name the wrong files.
    $written = count((array) glob($dir . '/' . $prefix . '[0-9][0-9][0-9][0-9][0-9].png'));

    if ($run['timeout'] || ($run['code'] !== 0) || ($written !== count($frames))) {
        foreach ((array) glob($dir . '/' . $prefix . '[0-9][0-9][0-9][0-9][0-9].png') as $file) {
            @unlink($file);
        }

        return $run['timeout'] ? 'timeout' : (($run['code'] !== 0) ? 'run' : 'file');
    }

    return $frames;
}

/**
 * A PNG of one colour, for the probe's frames. Pure.
 *
 * @param int   $w
 * @param int   $h
 * @param int[] $rgb
 * @return string
 */
function pg_ffmpeg_fixture_png($w, $h, $rgb)
{
    $chunk = function ($type, $data) {
        return pack('N', strlen($data)) . $type . $data . pack('N', crc32($type . $data));
    };
    $row = "\0" . str_repeat(chr($rgb[0]) . chr($rgb[1]) . chr($rgb[2]), $w);

    return "\x89PNG\r\n\x1a\n" . $chunk('IHDR', pack('NNCCCCC', $w, $h, 8, 2, 0, 0, 0))
        . $chunk('IDAT', (string) gzcompress(str_repeat($row, $h))) . $chunk('IEND', '');
}

/**
 * A WAV of a quiet tone, for the probe's sound. Pure.
 *
 * @param int $ms
 * @return string
 */
function pg_ffmpeg_fixture_wav($ms)
{
    $count = (int) round(48000 * $ms / 1000);
    $data = '';

    for ($i = 0; $i < $count; $i++) {
        $data .= pack('v', (int) round(sin($i * 2 * M_PI * 440 / 48000) * 3000) & 0xffff);
    }

    return 'RIFF' . pack('V', 36 + strlen($data)) . 'WAVEfmt ' . pack('VvvVVvv', 16, 1, 1, 48000, 96000, 2, 16) . 'data' . pack('V', strlen($data)) . $data;
}

/**
 * Whether a PNG the probe read back is red, through GD where it is loaded;
 * true without GD, as the frame's count was checked.
 *
 * @param string $file
 * @return bool
 */
function pg_ffmpeg_probe_red($file)
{
    if (!function_exists('imagecreatefrompng')) {
        return is_file($file);
    }

    $image = @imagecreatefrompng($file);

    if (!$image) {
        return false;
    }

    $rgb = imagecolorat($image, 4, 4);
    unset($image);

    return ((($rgb >> 16) & 0xff) > 180) && ((($rgb >> 8) & 0xff) < 80) && (($rgb & 0xff) < 80);
}

/**
 * What the probe is kept under: the binary (its path, size and time) and
 * the PHP build, so a changed ffmpeg is probed again; '' without one.
 *
 * @param string $binary
 * @return string
 */
function pg_ffmpeg_signature($binary)
{
    if ($binary === '') {
        return '';
    }

    clearstatcache(true, $binary);

    return '2|' . PHP_VERSION . '|' . $binary . '|' . (int) @filesize($binary) . '|' . (int) @filemtime($binary);
}

/**
 * The probe: the version, the encoders, then a two-frame fixture with a
 * sound written as an MP4 and a WebM by the argument list a copy uses, and
 * the first one written read back as a clip is.
 *
 * @param string $binary
 * @return array mp4, webm, clips (bool), engine (the version line)
 */
function pg_ffmpeg_probe($binary)
{
    $can = array('mp4' => false, 'webm' => false, 'clips' => false, 'engine' => '');
    $seconds = pg_ffmpeg_limits()['probe'];
    $version = pg_ffmpeg_run($binary, array('-hide_banner', '-version'), $seconds);

    if ($version['code'] !== 0) {
        return $can;
    }

    $can['engine'] = substr(trim((string) preg_replace('/\s+Copyright.*$/s', '', strtok($version['out'], "\n"))), 0, 80);
    $list = pg_ffmpeg_run($binary, array('-hide_banner', '-encoders'), $seconds);
    $have = pg_ffmpeg_encoders($list['out']);
    $dir = PG_FUNCTIONS_DIR . '/data/temp/ffmpeg_probe_' . bin2hex(random_bytes(6));

    if (!@mkdir($dir, 0755, true)) {
        return $can;
    }

    @file_put_contents($dir . '/f00000.png', pg_ffmpeg_fixture_png(16, 16, array(255, 0, 0)));
    @file_put_contents($dir . '/f00001.png', pg_ffmpeg_fixture_png(16, 16, array(0, 0, 255)));
    @file_put_contents($dir . '/tone.wav', pg_ffmpeg_fixture_wav(200));
    $mix = array(array('path' => 'file:' . $dir . '/tone.wav', 'demuxer' => 'wav', 'when' => 0, 'offset' => 0, 'dur' => 200, 'gains' => array(array(0, 0), array(200, 1))));

    foreach (pg_ffmpeg_codecs() as $format => $codecs) {
        if (array_diff($codecs, $have)) {
            continue;
        }

        $set = array('format' => $format, 'w' => 16, 'h' => 16, 'fps' => 10, 'bitrate' => 250000, 'ms' => 200);
        $can[$format] = pg_ffmpeg_video($binary, $set, $dir, $mix, $dir . '/out.' . $format, $seconds) === '';

        // A clip is read back from the file just written: its two frames,
        // the first red.
        if ($can[$format] && !$can['clips']) {
            $head = (string) @file_get_contents($dir . '/out.' . $format, false, null, 0, 64);
            $read = pg_ffmpeg_clip_read($binary, $can['engine'], $dir . '/out.' . $format, pg_ffmpeg_input_format($head), 0, 200, 8, 8, $dir, 'c');
            $can['clips'] = is_array($read) && (count($read) === 2) && pg_ffmpeg_probe_red($read[0][1]);
        }

        @unlink($dir . '/out.' . $format);
    }

    foreach ((array) glob($dir . '/*') as $file) {
        @unlink($file);
    }

    @rmdir($dir);

    return $can;
}

/**
 * What this host's ffmpeg makes, probed once per binary and PHP build
 * and kept in data/temp/ffmpeg.json.
 *
 * @param bool $recheck probe again
 * @return array mp4, webm, clips (reads a clip's frames; bool), engine
 *               (the version line, '' without ffmpeg), binary (its path,
 *               '' without one)
 */
function pg_ffmpeg_can($recheck = false)
{
    static $can = null;

    if (($can !== null) && !$recheck) {
        return $can;
    }

    $none = array('mp4' => false, 'webm' => false, 'clips' => false, 'engine' => '', 'binary' => '');
    $binary = pg_ffmpeg_binary();
    $signature = pg_ffmpeg_signature($binary);

    if ($signature === '') {
        return $can = $none;
    }

    $path = PG_FUNCTIONS_DIR . '/data/temp/ffmpeg.json';
    $state = json_decode((string) @file_get_contents($path), true);

    if ($recheck || !is_array($state) || (($state['signature'] ?? '') !== $signature) || !is_array($state['can'] ?? null)) {
        $state = array('signature' => $signature, 'can' => pg_ffmpeg_probe($binary));

        if (!is_dir(dirname($path))) {
            @mkdir(dirname($path), 0755, true);
        }

        pg_image_editor_put($path, (string) json_encode($state));
    }

    return $can = array('binary' => $binary) + array_intersect_key($state['can'], $none) + $none;
}
