<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Animated pictures written by the server: GIF, APNG and animated WebP, the
 * twins of the Artifact Canvas's writers in assets/js/pg_image_editor_encode.js.
 * The first frame is written whole and each later one only as the rectangle
 * that changed, a repeated frame lengthens the one before it, and the loop
 * count is the number of plays (0 forever). GIF and APNG are own code on
 * every host; a WebP frame is a still the image library encodes, put
 * together by own code into RIFF, VP8X, ANIM and ANMF chunks.
 *
 * An encoder is a plain array: pg_anim_encoder() makes it, sample() gives it
 * frames that choose the GIF palette and the PNG channels, frame() adds
 * frames in order and end() answers the file. It holds only strings and
 * numbers, so a caller may keep it between runs. pg_anim_encode() does the
 * whole file at once. A frame is a GD image, an Imagick image or a string
 * of raw RGBA bytes (width x height x 4, alpha 255 opaque).
 *
 * Loaded where it is used, not by functions.php.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/anim_encode_gif.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/anim_encode_true.php');

/**
 * The formats this host can write: GIF always, APNG with zlib, WebP where
 * GD writes a still WebP (or the caller gives its own still encoder).
 *
 * @return array format => bool
 */
function pg_anim_encode_formats()
{
    $webp = false;

    if (function_exists('imagewebp') && function_exists('gd_info')) {
        $info = gd_info();
        $webp = !empty($info['WebP Support']);
    }

    return array(
        'gif' => true,
        'apng' => function_exists('gzcompress'),
        'webp' => $webp,
    );
}

/**
 * The MIME type of a format, or '' for one this module does not write.
 */
function pg_anim_encode_mime($format)
{
    $mimes = array('gif' => 'image/gif', 'apng' => 'image/png', 'webp' => 'image/webp');

    return isset($mimes[$format]) ? $mimes[$format] : '';
}

/**
 * A new encoder. $opts: width, height (pixels), fps (frames per second:
 * frame i lasts as the browser's frame i does; 0 or missing means each
 * frame() call names its own milliseconds), loop (plays, 0 forever), dither
 * (GIF only), webp (a callable(rgba, w, h) answering a still WebP's bytes,
 * in place of GD's). The answer has 'error' set to 'unavailable' when this
 * host cannot write the format; every later call then does nothing.
 */
function pg_anim_encoder($format, $opts = array())
{
    $formats = pg_anim_encode_formats();

    if (($format === 'webp') && isset($opts['webp']) && is_callable($opts['webp'])) {
        $formats['webp'] = true;
    }

    $enc = array(
        'format' => $format,
        'mime' => pg_anim_encode_mime($format),
        'w' => max(1, (int) (isset($opts['width']) ? $opts['width'] : 1)),
        'h' => max(1, (int) (isset($opts['height']) ? $opts['height'] : 1)),
        'fps' => isset($opts['fps']) ? max(0, (int) round((float) $opts['fps'])) : 0,
        'loop' => max(0, (int) round((float) (isset($opts['loop']) ? $opts['loop'] : 0))),
        'dither' => !empty($opts['dither']),
        'webp' => isset($opts['webp']) ? $opts['webp'] : null,
        'error' => empty($formats[$format]) ? 'unavailable' : '',
        'samples' => array(),
        'count' => 0,
        'elapsed' => 0,
        'prev' => null,
        'writer' => null,
    );

    return $enc;
}

/**
 * Gives the encoder a frame that chooses its palette (GIF) and whether the
 * file keeps alpha (APNG), before the first frame(). Without one the first
 * frame is its own sample.
 */
function pg_anim_encode_sample(array &$enc, $image)
{
    if (($enc['error'] !== '') || ($enc['writer'] !== null)) {
        return;
    }

    $rgba = pg_anim_encode_rgba($image, $enc['w'], $enc['h']);

    if ($rgba === null) {
        $enc['error'] = 'size';

        return;
    }

    $enc['samples'][] = $rgba;
}

/**
 * Adds the next frame; $ms is its length in milliseconds when the encoder
 * has no fps. False once the encoder has failed.
 */
function pg_anim_encode_frame(array &$enc, $image, $ms = null)
{
    if ($enc['error'] !== '') {
        return false;
    }

    $rgba = pg_anim_encode_rgba($image, $enc['w'], $enc['h']);

    if ($rgba === null) {
        $enc['error'] = 'size';

        return false;
    }

    if (!$enc['samples'] && ($enc['writer'] === null)) {
        $enc['samples'][] = $rgba;
    }

    $time = pg_anim_encode_time($enc, $ms);

    if ($enc['format'] === 'gif') {
        pg_anim_gif_frame($enc, $rgba, $time);
    } else {
        pg_anim_true_frame($enc, $rgba, $time);
    }

    $enc['count']++;

    return ($enc['error'] === '');
}

/**
 * The file: array('bytes', 'mime', 'frames' (frame() calls)), or
 * array('error') when it could not be written.
 */
function pg_anim_encode_end(array &$enc)
{
    if ($enc['error'] !== '') {
        return array('error' => $enc['error']);
    }

    $bytes = ($enc['format'] === 'gif') ? pg_anim_gif_end($enc) : pg_anim_true_end($enc);

    if ($bytes === null) {
        return array('error' => ($enc['error'] !== '') ? $enc['error'] : 'failed');
    }

    return array('bytes' => $bytes, 'mime' => $enc['mime'], 'frames' => $enc['count']);
}

/**
 * The whole file at once. $frames: images, or array('image' => …, 'ms' =>
 * …) when $opts has no fps. $opts as pg_anim_encoder(), and 'samples' (the
 * frame numbers sampled; default eight spread over the animation, as the
 * browser's dialog takes them).
 */
function pg_anim_encode($format, array $frames, $opts = array())
{
    $enc = pg_anim_encoder($format, $opts);
    $frames = array_values($frames);
    $picks = isset($opts['samples']) ? (array) $opts['samples'] : pg_anim_encode_sample_picks(count($frames), 8);

    foreach ($picks as $i) {
        if (isset($frames[$i])) {
            pg_anim_encode_sample($enc, pg_anim_encode_frame_image($frames[$i]));
        }
    }

    foreach ($frames as $frame) {
        pg_anim_encode_frame($enc, pg_anim_encode_frame_image($frame), is_array($frame) && isset($frame['ms']) ? $frame['ms'] : null);
    }

    return pg_anim_encode_end($enc);
}

function pg_anim_encode_frame_image($frame)
{
    return (is_array($frame) && array_key_exists('image', $frame)) ? $frame['image'] : $frame;
}

/**
 * The frame numbers sampled from $count frames: at most $n spread evenly,
 * the twin of M.animSamples() in pg_image_editor_model.js.
 */
function pg_anim_encode_sample_picks($count, $n)
{
    $out = array();
    $m = min($n, $count);

    for ($k = 0; $k < $m; $k++) {
        $i = (int) floor(($k + 0.5) * $count / $m);

        if (!in_array($i, $out, true)) {
            $out[] = $i;
        }
    }

    return $out;
}

/**
 * A frame's timing in each format's unit: 'gif' hundredths (never under 2,
 * browsers slow anything shorter), 'ms' milliseconds (WebP), and the APNG
 * delay as 'num' over 'den'. With an fps the rounding is carried from frame
 * to frame as delayAt() and msAt() carry it; with milliseconds the
 * hundredths are carried over the elapsed time.
 */
function pg_anim_encode_time(array &$enc, $ms)
{
    $i = $enc['count'];

    if ($enc['fps'] > 0) {
        $fps = $enc['fps'];
        $each = 100 / $fps;

        return array(
            'gif' => max(2, (int) (round(($i + 1) * $each) - round($i * $each))),
            'ms' => (int) (round(($i + 1) * 1000 / $fps) - round($i * 1000 / $fps)),
            'num' => 1,
            'den' => $fps,
        );
    }

    $ms = max(0, (int) round((float) $ms));
    $from = $enc['elapsed'];
    $enc['elapsed'] += $ms;

    return array(
        'gif' => max(2, (int) (round($enc['elapsed'] / 10) - round($from / 10))),
        'ms' => $ms,
        'num' => $ms,
        'den' => 1000,
    );
}

/**
 * A frame as raw RGBA bytes, or null when it is not $w x $h. A GD image's
 * 7-bit alpha is widened as GD's own PNG writer widens it.
 */
function pg_anim_encode_rgba($image, $w, $h)
{
    if (is_string($image)) {
        return (strlen($image) === $w * $h * 4) ? $image : null;
    }

    if (class_exists('Imagick', false) && ($image instanceof Imagick)) {
        if (($image->getImageWidth() !== $w) || ($image->getImageHeight() !== $h)) {
            return null;
        }

        $copy = clone $image;
        $copy->setImageDepth(8);
        $copy->setImageFormat('rgba');
        $bytes = $copy->getImageBlob();
        $copy->clear();

        return (strlen($bytes) === $w * $h * 4) ? $bytes : null;
    }

    if (!pg_anim_encode_is_gd($image) || (imagesx($image) !== $w) || (imagesy($image) !== $h)) {
        return null;
    }

    $true = imageistruecolor($image);
    $out = '';

    for ($y = 0; $y < $h; $y++) {
        $row = array();

        for ($x = 0; $x < $w; $x++) {
            $c = imagecolorat($image, $x, $y);

            if (!$true) {
                $p = imagecolorsforindex($image, $c);
                $c = ($p['alpha'] << 24) | ($p['red'] << 16) | ($p['green'] << 8) | $p['blue'];
            }

            $a = ($c >> 24) & 127;
            $row[] = (($c & 0xFFFFFF) << 8) | (255 - (($a << 1) + ($a >> 6)));
        }

        $out .= pack('N*', ...$row);
    }

    return $out;
}

function pg_anim_encode_is_gd($image)
{
    return (is_object($image) && (get_class($image) === 'GdImage')) || (is_resource($image) && (get_resource_type($image) === 'gd'));
}

/**
 * Whether a frame has a pixel under half opacity (alpha below 128).
 */
function pg_anim_encode_see_through($rgba)
{
    $n = strlen($rgba);

    for ($at = 0; $at < $n; $at += 65536) {
        $part = substr($rgba, $at, 65536);
        $m = strlen($part);

        for ($i = 3; $i < $m; $i += 4) {
            if (ord($part[$i]) < 128) {
                return true;
            }
        }
    }

    return false;
}

/**
 * The rectangle where two frames of $w x $h cells of $size bytes differ,
 * as array(x, y, w, h), or null when they are equal.
 */
function pg_anim_encode_changed($prev, $cur, $w, $h, $size)
{
    if ($prev === $cur) {
        return null;
    }

    $line = $w * $size;
    $x0 = $w;
    $x1 = -1;
    $y0 = -1;
    $y1 = -1;

    for ($y = 0; $y < $h; $y++) {
        $a = substr($prev, $y * $line, $line);
        $b = substr($cur, $y * $line, $line);

        if ($a === $b) {
            continue;
        }

        $diff = $a ^ $b;
        $first = intdiv(strspn($diff, "\0"), $size);
        $last = intdiv(strlen(rtrim($diff, "\0")) - 1, $size);

        $x0 = min($x0, $first);
        $x1 = max($x1, $last);

        if ($y0 < 0) {
            $y0 = $y;
        }

        $y1 = $y;
    }

    return ($y0 < 0) ? null : array('x' => $x0, 'y' => $y0, 'w' => $x1 - $x0 + 1, 'h' => $y1 - $y0 + 1);
}

/**
 * Rectangle $r of a frame $w cells wide of $size bytes each, as its own
 * frame.
 */
function pg_anim_encode_crop($bytes, $w, array $r, $size)
{
    if (($r['x'] === 0) && ($r['w'] === $w) && ($r['y'] === 0) && (strlen($bytes) === $r['w'] * $r['h'] * $size)) {
        return $bytes;
    }

    $out = '';

    for ($y = 0; $y < $r['h']; $y++) {
        $out .= substr($bytes, (($r['y'] + $y) * $w + $r['x']) * $size, $r['w'] * $size);
    }

    return $out;
}
