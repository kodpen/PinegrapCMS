<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The server's GIF writer, the twin of Encoder and GifWriter in
 * assets/js/pg_image_editor_encode.js: a median-cut palette of up to 255
 * colours from the samples (index 0 see-through when a sample has a pixel
 * under half opacity), Floyd-Steinberg when dithering is on, own LZW, the
 * NETSCAPE2.0 loop count. A see-through animation writes each frame whole
 * after clearing (disposal 2); else the first whole and each later one its
 * changed rectangle (disposal 1).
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

// Pixels taken from the samples to build the palette: enough for the
// colours of a picture, few enough to sort quickly (SAMPLE_PIXELS).
define('PG_ANIM_GIF_SAMPLE_PIXELS', 120000);

/**
 * Median cut over the sampled RGBA frames: up to $max colours as a flat RGB
 * list; $transparent puts a see-through entry at index 0. A box splits on
 * its widest channel, the box with the largest spread times pixels first;
 * the split sorts stably, as the browser's sort does.
 */
function pg_anim_gif_palette(array $samples, $max, $transparent)
{
    $max = max(1, min($transparent ? 255 : 256, $max ? (int) $max : 255));
    $total = 0;

    foreach ($samples as $rgba) {
        $total += strlen($rgba) >> 2;
    }

    $step = max(1, (int) floor($total / PG_ANIM_GIF_SAMPLE_PIXELS));
    $pixels = array();

    foreach ($samples as $rgba) {
        $n = strlen($rgba);

        for ($i = 0; $i < $n; $i += 4 * $step) {
            if (ord($rgba[$i + 3]) >= 128) {
                $pixels[] = (ord($rgba[$i]) << 16) | (ord($rgba[$i + 1]) << 8) | ord($rgba[$i + 2]);
            }
        }
    }

    $boxes = $pixels ? array($pixels) : array();
    $ranges = $pixels ? array(pg_anim_gif_range($pixels)) : array();
    unset($pixels);

    while (count($boxes) < $max) {
        $best = -1;
        $best_score = 0;

        foreach ($boxes as $s => $box) {
            $score = $ranges[$s][1] * count($box);

            if ((count($box) > 1) && ($ranges[$s][1] > 0) && ($score > $best_score)) {
                $best = $s;
                $best_score = $score;
            }
        }

        if ($best < 0) {
            break;
        }

        $box = $boxes[$best];
        $shift = 16 - 8 * $ranges[$best][0];
        $keys = array();

        foreach ($box as $c) {
            $keys[] = ($c >> $shift) & 255;
        }

        $order = range(0, count($box) - 1);
        array_multisort($keys, SORT_NUMERIC, $order, SORT_NUMERIC, $box);

        $half = count($box) >> 1;
        $low = array_slice($box, 0, $half);
        $high = array_slice($box, $half);

        array_splice($boxes, $best, 1, array($low, $high));
        array_splice($ranges, $best, 1, array(pg_anim_gif_range($low), pg_anim_gif_range($high)));
    }

    $colors = $transparent ? array(0, 0, 0) : array();

    foreach ($boxes as $box) {
        $r = 0;
        $g = 0;
        $b = 0;

        foreach ($box as $c) {
            $r += ($c >> 16) & 255;
            $g += ($c >> 8) & 255;
            $b += $c & 255;
        }

        $n = count($box);
        array_push($colors, (int) round($r / $n), (int) round($g / $n), (int) round($b / $n));
    }

    if (count($colors) < 6) {
        array_push($colors, 0, 0, 0);
    }

    return array('colors' => $colors, 'count' => intdiv(count($colors), 3), 'transparent' => $transparent ? 0 : -1);
}

/**
 * The widest channel of a box (0 red, 1 green, 2 blue) and its spread.
 */
function pg_anim_gif_range(array $box)
{
    $lo = array(255, 255, 255);
    $hi = array(0, 0, 0);

    foreach ($box as $c) {
        for ($k = 0; $k < 3; $k++) {
            $v = ($c >> (16 - 8 * $k)) & 255;

            if ($v < $lo[$k]) {
                $lo[$k] = $v;
            }

            if ($v > $hi[$k]) {
                $hi[$k] = $v;
            }
        }
    }

    $spans = array($hi[0] - $lo[0], $hi[1] - $lo[1], $hi[2] - $lo[2]);
    $channel = array_search(max($spans), $spans, true);

    return array($channel, $spans[$channel]);
}

/**
 * The nearest palette entry of a colour, remembered per 6-bit cell in
 * $cache (kept with the encoder, as nearest() keeps it).
 */
function pg_anim_gif_nearest(array $pal, array &$cache, $r, $g, $b)
{
    $key = (($r >> 2) << 12) | (($g >> 2) << 6) | ($b >> 2);

    if (isset($cache[$key])) {
        return $cache[$key];
    }

    $c = $pal['colors'];
    $best = ($pal['transparent'] >= 0) ? 1 : 0;
    $best_d = INF;

    for ($i = $best; $i < $pal['count']; $i++) {
        $dr = $c[3 * $i] - $r;
        $dg = $c[3 * $i + 1] - $g;
        $db = $c[3 * $i + 2] - $b;
        $d = 2 * $dr * $dr + 4 * $dg * $dg + 3 * $db * $db;

        if ($d < $best_d) {
            $best_d = $d;
            $best = $i;
        }
    }

    $cache[$key] = $best;

    return $best;
}

/**
 * RGBA to a string of palette indices; $dither spreads each pixel's error
 * to its neighbours (Floyd-Steinberg, in double precision where the
 * browser keeps single). A pixel under half opacity takes the transparent
 * index where the palette has one.
 */
function pg_anim_gif_quantize($rgba, $w, $h, array $pal, $dither, array &$cache)
{
    $c = $pal['colors'];
    $trans = $pal['transparent'];
    $out = '';
    $width = ($w + 2) * 3;
    $cur = null;
    $next = $dither ? array_fill(0, $width, 0.0) : null;

    for ($y = 0; $y < $h; $y++) {
        $row = unpack('C*', substr($rgba, $y * $w * 4, $w * 4));
        $line = array();

        if ($dither) {
            $cur = $next;
            $next = array_fill(0, $width, 0.0);
        }

        for ($x = 0; $x < $w; $x++) {
            $i = 4 * $x + 1;

            if (($trans >= 0) && ($row[$i + 3] < 128)) {
                $line[] = $trans;
                continue;
            }

            $r = $row[$i];
            $g = $row[$i + 1];
            $b = $row[$i + 2];

            if ($dither) {
                $e = 3 * ($x + 1);
                $r = pg_anim_gif_clamp($r + $cur[$e]);
                $g = pg_anim_gif_clamp($g + $cur[$e + 1]);
                $b = pg_anim_gif_clamp($b + $cur[$e + 2]);
            }

            $k = pg_anim_gif_nearest($pal, $cache, $r, $g, $b);
            $line[] = $k;

            if ($dither) {
                $d = array($r - $c[3 * $k], $g - $c[3 * $k + 1], $b - $c[3 * $k + 2]);

                for ($q = 0; $q < 3; $q++) {
                    $cur[$e + 3 + $q] += $d[$q] * 7 / 16;
                    $next[$e - 3 + $q] += $d[$q] * 3 / 16;
                    $next[$e + $q] += $d[$q] * 5 / 16;
                    $next[$e + 3 + $q] += $d[$q] / 16;
                }
            }
        }

        $out .= pack('C*', ...$line);
    }

    return $out;
}

function pg_anim_gif_clamp($v)
{
    return ($v < 0) ? 0 : (($v > 255) ? 255 : (int) round($v));
}

/**
 * The NETSCAPE2.0 count for $plays (0 forever): the repeats after the first
 * play; null when it plays once (no extension).
 */
function pg_anim_gif_loop_count($plays)
{
    $plays = max(0, (int) round((float) $plays));

    return ($plays === 0) ? 0 : (($plays === 1) ? null : min(65535, $plays - 1));
}

/**
 * GIF's LZW of an index string with the given minimum code size: the code
 * stream as bytes, before its sub-blocks.
 */
function pg_anim_gif_lzw($indices, $min_size)
{
    $clear = 1 << $min_size;
    $eoi = $clear + 1;
    $out = '';
    $acc = 0;
    $bits = 0;
    $size = $min_size + 1;
    $next = $eoi + 1;
    $dict = array();
    $n = strlen($indices);

    // Codes go out low bits first; whole bytes leave the accumulator.
    $emit = function ($code) use (&$acc, &$bits, &$size, &$out) {
        $acc |= $code << $bits;
        $bits += $size;

        while ($bits >= 8) {
            $out .= chr($acc & 255);
            $acc >>= 8;
            $bits -= 8;
        }
    };

    $emit($clear);

    if ($n === 0) {
        $emit($eoi);

        return ($bits > 0) ? $out . chr($acc & 255) : $out;
    }

    $prefix = ord($indices[0]);

    for ($i = 1; $i < $n; $i++) {
        $k = ord($indices[$i]);
        $key = $prefix * 256 + $k;

        if (isset($dict[$key])) {
            $prefix = $dict[$key];
            continue;
        }

        $emit($prefix);

        if ($next < 4096) {
            $dict[$key] = $next++;

            if (($next > (1 << $size)) && ($size < 12)) {
                $size++;
            }
        } else {
            $emit($clear);
            $dict = array();
            $size = $min_size + 1;
            $next = $eoi + 1;
        }

        $prefix = $k;
    }

    $emit($prefix);
    $emit($eoi);

    return ($bits > 0) ? $out . chr($acc & 255) : $out;
}

/**
 * The table size of a palette as GIF's exponent (2^n entries).
 */
function pg_anim_gif_table_bits($count)
{
    $n = 1;

    while ((1 << $n) < $count) {
        $n++;
    }

    return $n;
}

/**
 * The header, the global colour table and the loop count.
 */
function pg_anim_gif_begin($w, $h, array $pal, $plays)
{
    $bits = pg_anim_gif_table_bits($pal['count']);
    $out = 'GIF89a' . pack('vvCCC', $w, $h, 0x80 | (7 << 4) | ($bits - 1), 0, 0);
    $table = '';

    for ($i = 0; $i < (1 << $bits); $i++) {
        for ($k = 0; $k < 3; $k++) {
            $table .= chr(isset($pal['colors'][3 * $i + $k]) ? $pal['colors'][3 * $i + $k] : 0);
        }
    }

    $out .= $table;
    $loop = pg_anim_gif_loop_count($plays);

    if ($loop !== null) {
        $out .= "\x21\xFF\x0B" . 'NETSCAPE2.0' . "\x03\x01" . pack('v', $loop) . "\x00";
    }

    return $out;
}

/**
 * One frame: the graphic control extension (delay in hundredths, disposal,
 * the transparent index) and the image of rectangle $rect (null: all).
 */
function pg_anim_gif_image($indices, $w, $h, array $pal, $rect, $delay, $disposal)
{
    $r = $rect ? $rect : array('x' => 0, 'y' => 0, 'w' => $w, 'h' => $h);
    $trans = $pal['transparent'];
    $min_size = max(2, pg_anim_gif_table_bits($pal['count']));
    $part = $rect ? pg_anim_encode_crop($indices, $w, $r, 1) : $indices;

    $out = "\x21\xF9\x04" . pack('Cv', ($disposal << 2) | (($trans >= 0) ? 1 : 0), $delay) . chr(($trans >= 0) ? $trans : 0) . "\x00";
    $out .= "\x2C" . pack('vvvvC', $r['x'], $r['y'], $r['w'], $r['h'], 0) . chr($min_size);

    $data = pg_anim_gif_lzw($part, $min_size);
    $n = strlen($data);

    for ($i = 0; $i < $n; $i += 255) {
        $block = substr($data, $i, 255);
        $out .= chr(strlen($block)) . $block;
    }

    return $out . "\x00";
}

/**
 * Adds a frame to a GIF encoder (pg_anim_encode_frame()).
 */
function pg_anim_gif_frame(array &$enc, $rgba, array $time)
{
    if ($enc['writer'] === null) {
        $see_through = false;

        foreach ($enc['samples'] as $sample) {
            if (pg_anim_encode_see_through($sample)) {
                $see_through = true;
                break;
            }
        }

        $pal = pg_anim_gif_palette($enc['samples'], 255, $see_through);
        $enc['samples'] = array();
        $enc['writer'] = array('pal' => $pal, 'cache' => array(), 'out' => pg_anim_gif_begin($enc['w'], $enc['h'], $pal, $enc['loop']));
    }

    $wr = &$enc['writer'];
    $idx = pg_anim_gif_quantize($rgba, $enc['w'], $enc['h'], $wr['pal'], $enc['dither'], $wr['cache']);

    // A see-through frame is drawn whole after clearing (disposal 2): what
    // turned transparent would else keep the frame before it.
    if ($wr['pal']['transparent'] >= 0) {
        $wr['out'] .= pg_anim_gif_image($idx, $enc['w'], $enc['h'], $wr['pal'], null, $time['gif'], 2);
    } elseif ($enc['prev'] === null) {
        $wr['out'] .= pg_anim_gif_image($idx, $enc['w'], $enc['h'], $wr['pal'], null, $time['gif'], 1);
    } else {
        $rect = pg_anim_encode_changed($enc['prev'], $idx, $enc['w'], $enc['h'], 1);
        $wr['out'] .= pg_anim_gif_image($idx, $enc['w'], $enc['h'], $wr['pal'], $rect ? $rect : array('x' => 0, 'y' => 0, 'w' => 1, 'h' => 1), $time['gif'], 1);
    }

    $enc['prev'] = $idx;
}

/**
 * The GIF file; one with no frame holds only its header.
 */
function pg_anim_gif_end(array &$enc)
{
    if ($enc['writer'] === null) {
        return pg_anim_gif_begin($enc['w'], $enc['h'], pg_anim_gif_palette(array(), 1, false), $enc['loop']) . "\x3B";
    }

    return $enc['writer']['out'] . "\x3B";
}
