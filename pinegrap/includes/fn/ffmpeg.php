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
 * a sound through the same argument list a copy uses. The answer is kept
 * in data/temp/ffmpeg.json per binary and PHP build.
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
 *               (mixed into one copy, as the editor's SOUND_MAX)
 */
function pg_ffmpeg_limits()
{
    return array(
        'seconds' => 60,
        'probe'   => 20,
        'bytes'   => 256 * 1024 * 1024,
        'log'     => 65536,
        'sounds'  => 20,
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

    if ($result['timeout']) {
        @proc_terminate($process, 9);
    }

    foreach ($open as $pipe) {
        fclose($pipe);
    }

    $status = @proc_get_status($process);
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
 * @param array  $mix    per sound: path (with file:), when, offset, dur, gains (ms)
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
        $args = array_merge($args, array('-protocol_whitelist', 'file,pipe', '-ss', pg_ffmpeg_seconds($sound['offset']), '-t', pg_ffmpeg_seconds($sound['dur']),
            '-i', (string) $sound['path']));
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

    return '1|' . PHP_VERSION . '|' . $binary . '|' . (int) @filesize($binary) . '|' . (int) @filemtime($binary);
}

/**
 * The probe: the version, the encoders, then a two-frame fixture with a
 * sound written as an MP4 and a WebM by the argument list a copy uses.
 *
 * @param string $binary
 * @return array mp4, webm (bool), engine (the version line)
 */
function pg_ffmpeg_probe($binary)
{
    $can = array('mp4' => false, 'webm' => false, 'engine' => '');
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
    $mix = array(array('path' => 'file:' . $dir . '/tone.wav', 'when' => 0, 'offset' => 0, 'dur' => 200, 'gains' => array(array(0, 0), array(200, 1))));

    foreach (pg_ffmpeg_codecs() as $format => $codecs) {
        if (array_diff($codecs, $have)) {
            continue;
        }

        $set = array('format' => $format, 'w' => 16, 'h' => 16, 'fps' => 10, 'bitrate' => 250000, 'ms' => 200);
        $can[$format] = pg_ffmpeg_video($binary, $set, $dir, $mix, $dir . '/out.' . $format, $seconds) === '';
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
 * @return array mp4, webm (bool), engine (the version line, '' without
 *               ffmpeg), binary (its path, '' without one)
 */
function pg_ffmpeg_can($recheck = false)
{
    static $can = null;

    if (($can !== null) && !$recheck) {
        return $can;
    }

    $none = array('mp4' => false, 'webm' => false, 'engine' => '', 'binary' => '');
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
