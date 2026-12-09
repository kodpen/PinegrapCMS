<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The server's APNG and animated WebP writers, the twins of TrueEncoder,
 * ApngWriter and WebpWriter in assets/js/pg_image_editor_encode.js. The
 * first frame is written whole, each later one only its changed rectangle
 * (WebP's at even offsets), and a repeated frame lengthens the one before.
 * Frames replace their rectangle and stay: blend source and dispose none in
 * APNG, no blending and no disposal in WebP.
 *
 * APNG: the samples decide RGB or RGBA; each row behind the filter whose
 * output has the smallest sum of magnitudes, the frame through zlib. WebP:
 * each frame a still WebP from GD (quality 90) or the caller's encoder, of
 * which only the ALPH, VP8 and VP8L chunks go into the ANMF.
 *
 * Loaded by includes/fn/anim_encode.php.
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
 * Adds a frame to an APNG or WebP encoder (pg_anim_encode_frame()).
 */
function pg_anim_true_frame(array &$enc, $rgba, array $time)
{
    if ($enc['writer'] === null) {
        $alpha = false;

        foreach ($enc['samples'] as $sample) {
            if (pg_anim_encode_see_through($sample)) {
                $alpha = true;
                break;
            }
        }

        $enc['samples'] = array();
        $enc['writer'] = array('ch' => $alpha ? 4 : 3, 'alpha' => false, 'frames' => array());
    }

    $wr = &$enc['writer'];
    $rect = null;

    if ($enc['prev'] !== null) {
        $rect = pg_anim_encode_changed($enc['prev'], $rgba, $enc['w'], $enc['h'], 4);

        if ($rect === null) {
            $last = count($wr['frames']) - 1;
            $wr['frames'][$last]['ms'] += $time['ms'];
            $wr['frames'][$last]['num'] += $time['num'];

            return;
        }

        if ($enc['format'] === 'webp') {
            $rect['w'] += $rect['x'] & 1;
            $rect['h'] += $rect['y'] & 1;
            $rect['x'] -= $rect['x'] & 1;
            $rect['y'] -= $rect['y'] & 1;
        }
    }

    $enc['prev'] = $rgba;
    $r = $rect ? $rect : array('x' => 0, 'y' => 0, 'w' => $enc['w'], 'h' => $enc['h']);
    $item = array('r' => $r, 'ms' => $time['ms'], 'num' => $time['num'], 'den' => $time['den'], 'data' => '');

    if ($enc['format'] === 'webp') {
        $data = pg_anim_webp_frame_data(pg_anim_encode_crop($rgba, $enc['w'], $r, 4), $r['w'], $r['h'], $enc['webp']);

        if ($data === null) {
            $enc['error'] = 'still';

            return;
        }

        if ($data[1]) {
            $wr['alpha'] = true;
        }

        $item['data'] = $data[0];
    } else {
        $item['data'] = gzcompress(pg_anim_png_rows($rgba, $enc['w'], $r, $wr['ch']), 9);
    }

    $wr['frames'][] = $item;
}

/**
 * The APNG or WebP file.
 */
function pg_anim_true_end(array &$enc)
{
    if ($enc['writer'] === null) {
        $enc['writer'] = array('ch' => 3, 'alpha' => false, 'frames' => array());
    }

    return ($enc['format'] === 'webp') ? pg_anim_webp_file($enc) : pg_anim_png_file($enc);
}

// ---- APNG ----

/**
 * One PNG chunk: length, type, data and the CRC of type and data.
 */
function pg_anim_png_chunk($type, $data)
{
    return pack('N', strlen($data)) . $type . $data . pack('N', crc32($type . $data));
}

/**
 * The rows of rectangle $r of an RGBA frame $w wide with $ch channels (3 or
 * 4), each behind the filter (none, sub, up, average, Paeth) whose output
 * has the smallest sum of magnitudes, the twin of pngRows().
 */
function pg_anim_png_rows($rgba, $w, array $r, $ch)
{
    $line = $r['w'] * $ch;
    $prev = array_fill(0, $line, 0);
    $out = '';

    for ($y = 0; $y < $r['h']; $y++) {
        $src = unpack('C*', substr($rgba, 4 * (($r['y'] + $y) * $w + $r['x']), 4 * $r['w']));
        $cur = array();

        for ($x = 0; $x < $r['w']; $x++) {
            for ($k = 0; $k < $ch; $k++) {
                $cur[] = $src[4 * $x + $k + 1];
            }
        }

        $tries = array(array(), array(), array(), array(), array());
        $sums = array(0, 0, 0, 0, 0);

        for ($x = 0; $x < $line; $x++) {
            $v = $cur[$x];
            $a = ($x >= $ch) ? $cur[$x - $ch] : 0;
            $b = $prev[$x];
            $c = ($x >= $ch) ? $prev[$x - $ch] : 0;
            $p = $a + $b - $c;
            $pa = abs($p - $a);
            $pb = abs($p - $b);
            $pc = abs($p - $c);
            $paeth = ($pa <= $pb && $pa <= $pc) ? $a : (($pb <= $pc) ? $b : $c);
            $vals = array($v, ($v - $a) & 255, ($v - $b) & 255, ($v - (($a + $b) >> 1)) & 255, ($v - $paeth) & 255);

            for ($f = 0; $f < 5; $f++) {
                $t = $vals[$f];
                $tries[$f][] = $t;
                $sums[$f] += ($t < 128) ? $t : 256 - $t;
            }
        }

        $best = 0;

        for ($f = 1; $f < 5; $f++) {
            if ($sums[$f] < $sums[$best]) {
                $best = $f;
            }
        }

        $out .= chr($best) . ($line ? pack('C*', ...$tries[$best]) : '');
        $prev = $cur;
    }

    return $out;
}

/**
 * The APNG file: IHDR, acTL (real frame count, plays), then each frame's
 * fcTL with IDAT (the first) or fdAT, numbered in one sequence.
 */
function pg_anim_png_file(array $enc)
{
    $wr = $enc['writer'];
    $frames = $wr['frames'];
    $out = "\x89PNG\r\n\x1A\n"
        . pg_anim_png_chunk('IHDR', pack('NNCCCCC', $enc['w'], $enc['h'], 8, ($wr['ch'] === 4) ? 6 : 2, 0, 0, 0))
        . pg_anim_png_chunk('acTL', pack('NN', max(1, count($frames)), $enc['loop']));
    $seq = 0;

    foreach ($frames as $i => $f) {
        $num = $f['num'];
        $den = $f['den'];

        // A delay past 65535 of its unit is kept in hundredths.
        if ($num > 65535) {
            $num = min(65535, (int) round($num * 100 / $den));
            $den = 100;
        }

        $out .= pg_anim_png_chunk('fcTL', pack('NNNNNnnCC', $seq++, $f['r']['w'], $f['r']['h'], $f['r']['x'], $f['r']['y'], $num, $den, 0, 0));

        if ($i === 0) {
            $out .= pg_anim_png_chunk('IDAT', $f['data']);
        } else {
            $out .= pg_anim_png_chunk('fdAT', pack('N', $seq++) . $f['data']);
        }
    }

    return $out . pg_anim_png_chunk('IEND', '');
}

// ---- animated WebP ----

/**
 * The chunks of a RIFF WEBP file as list(type, data), or null when the
 * bytes are not one.
 */
function pg_anim_webp_chunks($bytes)
{
    if (!is_string($bytes) || (strlen($bytes) < 12) || (substr($bytes, 0, 4) !== 'RIFF') || (substr($bytes, 8, 4) !== 'WEBP')) {
        return null;
    }

    $list = array();
    $at = 12;
    $n = strlen($bytes);

    while ($at + 8 <= $n) {
        $size = unpack('V', substr($bytes, $at + 4, 4));
        $size = $size[1];
        $list[] = array(substr($bytes, $at, 4), (string) substr($bytes, $at + 8, $size));
        $at += 8 + $size + ($size & 1);
    }

    return $list;
}

/**
 * A RIFF chunk, padded to an even length.
 */
function pg_anim_webp_chunk($type, $data)
{
    $n = strlen($data);

    return $type . pack('V', $n) . $data . (($n & 1) ? "\x00" : '');
}

/**
 * A frame's picture chunks as array(bytes, has alpha), or null when no
 * still was made. Only ALPH, VP8 and VP8L go in: a still's VP8X, ICCP or
 * EXIF inside an ANMF makes browsers refuse the whole file.
 */
function pg_anim_webp_frame_data($rgba, $w, $h, $still)
{
    $bytes = $still ? call_user_func($still, $rgba, $w, $h) : pg_anim_webp_still($rgba, $w, $h);
    $chunks = pg_anim_webp_chunks($bytes);

    if ($chunks === null) {
        return null;
    }

    $out = '';
    $alpha = false;

    foreach ($chunks as $c) {
        if (in_array($c[0], array('ALPH', 'VP8 ', 'VP8L'), true)) {
            $out .= pg_anim_webp_chunk($c[0], $c[1]);
            $alpha = $alpha || ($c[0] !== 'VP8 ');
        }
    }

    return ($out === '') ? null : array($out, $alpha);
}

/**
 * GD's still WebP of an RGBA picture at quality 90, or null.
 */
function pg_anim_webp_still($rgba, $w, $h)
{
    if (!function_exists('imagewebp')) {
        return null;
    }

    $image = imagecreatetruecolor($w, $h);

    if (!$image) {
        return null;
    }

    imagealphablending($image, false);
    imagesavealpha($image, true);

    for ($y = 0; $y < $h; $y++) {
        $row = unpack('N*', substr($rgba, 4 * $y * $w, 4 * $w));
        $x = 0;

        foreach ($row as $p) {
            imagesetpixel($image, $x++, $y, ((127 - (($p & 255) >> 1)) << 24) | (($p >> 8) & 0xFFFFFF));
        }
    }

    ob_start();
    $ok = imagewebp($image, null, 90);
    $bytes = ob_get_clean();
    pg_image_destroy($image);

    return ($ok && ($bytes !== '')) ? $bytes : null;
}

/**
 * The animated WebP file: VP8X (animation, alpha when a frame has ALPH or
 * VP8L), ANIM (plays, 0 forever), an ANMF per frame with its offset
 * halved, its duration in milliseconds and no blending.
 */
function pg_anim_webp_file(array $enc)
{
    $wr = $enc['writer'];
    $u24 = function ($v) {
        return substr(pack('V', $v), 0, 3);
    };

    $body = pg_anim_webp_chunk('VP8X', chr(0x02 | ($wr['alpha'] ? 0x10 : 0)) . "\x00\x00\x00" . $u24($enc['w'] - 1) . $u24($enc['h'] - 1))
        . pg_anim_webp_chunk('ANIM', pack('Vv', 0, min(65535, $enc['loop'])));

    foreach ($wr['frames'] as $f) {
        $head = $u24($f['r']['x'] >> 1) . $u24($f['r']['y'] >> 1) . $u24($f['r']['w'] - 1) . $u24($f['r']['h'] - 1) . $u24(min(0xFFFFFF, $f['ms'])) . "\x02";
        $body .= pg_anim_webp_chunk('ANMF', $head . $f['data']);
    }

    return 'RIFF' . pack('V', 4 + strlen($body)) . 'WEBP' . $body;
}
