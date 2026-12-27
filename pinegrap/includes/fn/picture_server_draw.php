<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A translated Design Canvas picture drawn by the server with nobody in the
 * panel. While the waiting mark is set (includes/fn/picture_translation.php)
 * the scheduled translation job draws the queue's rows of every folder
 * outside the Recycle Bin whose picture is a canvas this server draws whole
 * (includes/fn/image_draw.php): the language's words are put into the
 * layers and each changed text is fitted to its source's box as the Design
 * Canvas fits it (M.languageDoc(), M.languageFit() of
 * assets/js/pg_image_editor_model.js, twinned here on shared fixtures), with
 * the server's own letter widths. A row it cannot draw whole (a sticker, an
 * effect, a picture layer, a font it has no file of, a photo) is left as it
 * is for an open panel. A picture drawn here is kept as a browser's is, with
 * drawn_by 0. A GIF, APNG or WebP animation is made over several runs
 * (includes/fn/picture_server_frames.php).
 *
 * Loaded where it is used (translation_job.php), not by functions.php.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/image_draw.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/image_font_fetch.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/picture_motion.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/picture_server_frames.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/drawing_3d_layer.php');

/**
 * A number rounded as the editor's Math.round(n * k) / k rounds it (half
 * up, also below zero). Pure.
 *
 * @param float $value
 * @param int   $places
 * @return float
 */
function pg_picture_tr_js_round($value, $places)
{
    $k = pow(10, $places);

    return floor((float) $value * $k + 0.5) / $k;
}

/**
 * The smallest share of a source text's size its translation is drawn at:
 * 70% for a text up to 4% of the picture's shorter side, 50% from 8% of
 * it, on a straight line between; rounded to four places, 70% without a
 * size or a side. Twin of M.languageFloor(). Pure.
 *
 * @param float $size the source text's size, px
 * @param float $side the picture's shorter side, px
 * @return float
 */
function pg_picture_tr_language_floor($size, $side)
{
    // LANGUAGE_FLOOR, LANGUAGE_FLOOR_MIN, LANGUAGE_FLOOR_SMALL and
    // LANGUAGE_FLOOR_LARGE of the editor's model.
    $floor = 0.7;
    $min = 0.5;
    $small = 0.04;
    $large = 0.08;
    $size = is_numeric($size) ? (float) $size : 0.0;
    $side = is_numeric($side) ? (float) $side : 0.0;

    if (($size <= 0) || ($side <= 0)) {
        return $floor;
    }

    $t = max(0.0, min(1.0, ($size / $side - $small) / ($large - $small)));

    return pg_picture_tr_js_round($floor - ($floor - $min) * $t, 4);
}

/**
 * How much a translated text (w1 x h1 at the source's size) shrinks to fit
 * its source's box (w0 x h0), or its room when one is given: never grown, never under the floor of the
 * source's size on the picture's shorter side
 * (pg_picture_tr_language_floor()); marked when it still does not fit
 * there. Twin of M.languageFit(), run on the same fixtures
 * (tests/fixtures/picture_language/fit.json). Pure.
 *
 * @param float $w0
 * @param float $h0
 * @param float $w1
 * @param float $h1
 * @param float $size  the source text's size, px (0: the 70% floor)
 * @param float $side  the picture's shorter side, px (0: the 70% floor)
 * @param float $roomW the room's width (pg_picture_tr_language_room() less
 *                     what the layout and the box differ by), 0 for none:
 *                     the text grows into it and shrinks only past it
 * @param float $roomH the room's height, as $roomW
 * @return array scale, mark
 */
function pg_picture_tr_language_fit($w0, $h0, $w1, $h1, $size = 0.0, $side = 0.0, $roomW = 0.0, $roomH = 0.0)
{
    $floor = pg_picture_tr_language_floor($size, $side);
    $scale = 1;
    $w0 = max(is_numeric($w0) ? (float) $w0 : 0.0, is_numeric($roomW) ? (float) $roomW : 0.0);
    $h0 = max(is_numeric($h0) ? (float) $h0 : 0.0, is_numeric($roomH) ? (float) $roomH : 0.0);

    if (($w0 > 0) && ($w1 > $w0)) {
        $scale = min($scale, $w0 / $w1);
    }

    if (($h0 > 0) && ($h1 > $h0)) {
        $scale = min($scale, $h0 / $h1);
    }

    if ($scale < $floor - 1e-9) {
        return array('scale' => $floor, 'mark' => true);
    }

    return array('scale' => pg_picture_tr_js_round($scale, 4), 'mark' => false);
}

/**
 * Whether a code point is written without spaces and broken between any
 * two characters: CJK ideographs, kana, Bopomofo, CJK symbols and
 * punctuation, fullwidth forms. Hangul is written with spaces. Pure.
 *
 * @param int $c
 * @return bool
 */
function pg_picture_tr_wrap_cjk($c)
{
    return (($c >= 0x2E80) && ($c <= 0x2FDF)) || (($c >= 0x3000) && ($c <= 0x312F))
        || (($c >= 0x31F0) && ($c <= 0x9FFF)) || (($c >= 0xF900) && ($c <= 0xFAFF))
        || (($c >= 0xFE30) && ($c <= 0xFE4F)) || (($c >= 0xFF00) && ($c <= 0xFFEF))
        || (($c >= 0x20000) && ($c <= 0x3FFFF));
}

/**
 * The code point of one UTF-8 character, 0 for an empty or broken one. Pure.
 *
 * @param string $ch
 * @return int
 */
function pg_picture_tr_wrap_code($ch)
{
    $b = array_values(unpack('C*', substr($ch, 0, 4) . "\0\0\0\0"));

    if ($b[0] < 0x80) {
        return $b[0];
    }

    if ($b[0] < 0xE0) {
        return (($b[0] & 0x1F) << 6) | ($b[1] & 0x3F);
    }

    if ($b[0] < 0xF0) {
        return (($b[0] & 0x0F) << 12) | (($b[1] & 0x3F) << 6) | ($b[2] & 0x3F);
    }

    return (($b[0] & 0x07) << 18) | (($b[1] & 0x3F) << 12) | (($b[2] & 0x3F) << 6) | ($b[3] & 0x3F);
}

/**
 * Whether a line without spaces may break between the characters $a and
 * $b: next to a CJK character, or where a Thai word ends ($thai: a word
 * boundary of pg_picture_tr_wrap_thai() lies between them), and never
 * before a closing mark (a line's start: closing marks, small kana, the
 * prolonged sound mark) or after an opening one. Twin of the editor's
 * wrapBreak(). Pure.
 *
 * @param string $a    one UTF-8 character
 * @param string $b    the next one
 * @param bool   $thai
 * @return bool
 */
function pg_picture_tr_wrap_break($a, $b, $thai = false)
{
    static $noStart = null, $noEnd = null;

    if ($noStart === null) {
        $noStart = array_flip(array_merge(
            array(0x29, 0x5D, 0x7D, 0x2C, 0x2E, 0x3A, 0x3B, 0x21, 0x3F, 0x25, 0x2019, 0x201D, 0x2010, 0x2013, 0x2014, 0x2026),
            array(0x3001, 0x3002, 0x3005, 0x3009, 0x300B, 0x300D, 0x300F, 0x3011, 0x3015, 0x3017, 0x3019, 0x301C, 0x301F, 0x303B),
            array(0x3041, 0x3043, 0x3045, 0x3047, 0x3049, 0x3063, 0x3083, 0x3085, 0x3087, 0x308E, 0x3095, 0x3096, 0x309B, 0x309C, 0x309D, 0x309E),
            array(0x30A1, 0x30A3, 0x30A5, 0x30A7, 0x30A9, 0x30C3, 0x30E3, 0x30E5, 0x30E7, 0x30EE, 0x30F5, 0x30F6, 0x30FB, 0x30FC, 0x30FD, 0x30FE),
            array(0xFF01, 0xFF05, 0xFF09, 0xFF0C, 0xFF0E, 0xFF1A, 0xFF1B, 0xFF1F, 0xFF3D, 0xFF5D, 0xFF5E, 0xFF60, 0xFF61, 0xFF63, 0xFF64, 0xFF65)
        ));
        $noEnd = array_flip(array(0x28, 0x5B, 0x7B, 0x2018, 0x201C, 0x3008, 0x300A, 0x300C, 0x300E, 0x3010, 0x3014, 0x3016, 0x3018, 0x301D, 0xFF08, 0xFF3B, 0xFF5B, 0xFF5F, 0xFF62));
    }

    $ca = pg_picture_tr_wrap_code($a);
    $cb = pg_picture_tr_wrap_code($b);

    if (isset($noStart[$cb]) || isset($noEnd[$ca])) {
        return false;
    }

    return pg_picture_tr_wrap_cjk($ca) || pg_picture_tr_wrap_cjk($cb) || (bool) $thai;
}

/**
 * The character indexes of a word at which a Thai word ends inside it (as
 * keys), null for a word without Thai or without the intl extension. Thai
 * is written without spaces between words and broken only where a word
 * ends, which takes a dictionary: ICU's word boundaries, as the editor's
 * Intl.Segmenter. Twin of the editor's wrapThai(). Pure.
 *
 * @param string $word
 * @param array  $chars its UTF-8 characters
 * @return array|null
 */
function pg_picture_tr_wrap_thai($word, $chars)
{
    if (!preg_match('/[\x{0E01}-\x{0E5B}]/u', $word) || !class_exists('IntlBreakIterator')) {
        return null;
    }

    $it = IntlBreakIterator::createWordInstance('th');

    if (!$it || ($it->setText($word) === false)) {
        return null;
    }

    $bytes = array();
    $at = 0;
    $out = array();

    foreach ($chars as $i => $c) {
        $bytes[$at] = $i;
        $at += strlen($c);
    }

    foreach ($it as $offset) {
        if (isset($bytes[$offset])) {
            $out[$bytes[$offset]] = true;
        }
    }

    return $out;
}

/**
 * The pieces $i to $j of a line, each after its glue (' ' or ''). Pure.
 *
 * @param array $w pg_picture_tr_wrap_words()
 * @param int   $i
 * @param int   $j
 * @return string
 */
function pg_picture_tr_wrap_join($w, $i, $j)
{
    $out = $w['pieces'][$i];

    for ($k = $i + 1; $k < $j; $k++) {
        $out .= $w['glue'][$k] . $w['pieces'][$k];
    }

    return $out;
}

/**
 * The balanced breaks of a line's pieces: best[k][j] the narrowest widest
 * line of the first j pieces in k lines, from[k][j] where its last line
 * starts; of two breaks as narrow the later is kept, so the last line is
 * the shorter. Twin of the editor's wrapTable(). Pure but for $measure.
 *
 * @param array    $w       pg_picture_tr_wrap_words()
 * @param callable $measure a string => its width
 * @return array n, best, from, w
 */
function pg_picture_tr_wrap_table($w, $measure)
{
    $n = count($w['pieces']);
    $seen = array();
    $best = array(1 => array());
    $from = array(1 => array());
    $seg = function ($i, $j) use (&$seen, $w, $measure) {
        $key = $i . ':' . $j;

        if (!isset($seen[$key])) {
            $v = call_user_func($measure, pg_picture_tr_wrap_join($w, $i, $j));
            $seen[$key] = is_numeric($v) ? (float) $v : 0.0;
        }

        return $seen[$key];
    };

    for ($j = 1; $j <= $n; $j++) {
        $best[1][$j] = $seg(0, $j);
        $from[1][$j] = 0;
    }

    for ($k = 2; $k <= $n; $k++) {
        $best[$k] = array();
        $from[$k] = array();

        for ($j = $k; $j <= $n; $j++) {
            for ($i = $k - 1; $i < $j; $i++) {
                $v = max($best[$k - 1][$i], $seg($i, $j));

                if (!isset($best[$k][$j]) || ($v <= $best[$k][$j])) {
                    $best[$k][$j] = $v;
                    $from[$k][$j] = $i;
                }
            }
        }
    }

    return array('n' => $n, 'best' => $best, 'from' => $from, 'w' => $w);
}

/**
 * The pieces of a line in $k lines, as the table broke them. Pure.
 *
 * @param array $t pg_picture_tr_wrap_table()
 * @param int   $k
 * @return string
 */
function pg_picture_tr_wrap_lines($t, $k)
{
    $out = array();
    $j = $t['n'];

    for (; $k >= 1; $k--) {
        $i = $t['from'][$k][$j];
        array_unshift($out, pg_picture_tr_wrap_join($t['w'], $i, $j));
        $j = $i;
    }

    return implode("\n", $out);
}

/**
 * A line's pieces and the glue before each: its words (at spaces), each
 * cut where pg_picture_tr_wrap_break() allows (CJK, Thai words); null when it is
 * not broken: one piece, more than 40 words or 80 pieces (the balanced
 * break measures every run of its pieces). Twin of the editor's
 * wrapWords(). Pure.
 *
 * @param string $line
 * @return array|null pieces, glue
 */
function pg_picture_tr_wrap_words($line)
{
    $words = array_values(array_filter(explode(' ', $line), function ($w) {
        return $w !== '';
    }));
    $out = array('pieces' => array(), 'glue' => array());

    if (count($words) > 40) {
        return null;
    }

    foreach ($words as $word) {
        $chars = preg_split('//u', $word, -1, PREG_SPLIT_NO_EMPTY);

        if (!is_array($chars)) {
            // Not UTF-8: the word stays whole.
            $chars = array($word);
        }

        $thai = pg_picture_tr_wrap_thai($word, $chars);
        $out['pieces'][] = $chars[0];
        $out['glue'][] = ' ';
        $last = count($out['pieces']) - 1;

        for ($i = 1, $c = count($chars); $i < $c; $i++) {
            if (pg_picture_tr_wrap_break($chars[$i - 1], $chars[$i], isset($thai[$i]))) {
                $out['pieces'][] = $chars[$i];
                $out['glue'][] = '';
                $last++;
            } else {
                $out['pieces'][$last] .= $chars[$i];
            }
        }
    }

    $out['glue'][0] = '';

    return ((count($out['pieces']) < 2) || (count($out['pieces']) > 80)) ? null : $out;
}

/**
 * A translated text wrapped to $max: each of its own lines wider than $max
 * is broken between words, and in CJK and Thai between characters
 * (pg_picture_tr_wrap_words()), into the fewest lines that fit, balanced
 * (the narrowest widest line); a piece is never broken, so a piece wider
 * than $max sets the width instead. Twin of M.languageWrap(), run on the same
 * fixtures (tests/fixtures/picture_language/wrap.json). Pure but for
 * $measure.
 *
 * @param string   $text
 * @param float    $max
 * @param callable $measure a string => its width
 * @param array    $tables  a cache of pg_picture_tr_wrap_table() by line
 * @return string
 */
function pg_picture_tr_language_wrap($text, $max, $measure, &$tables = array())
{
    $out = array();

    foreach (explode("\n", (string) $text) as $line) {
        $words = pg_picture_tr_wrap_words($line);
        $w = call_user_func($measure, $line);

        if (!$words || ((is_numeric($w) ? (float) $w : 0.0) <= $max + 1e-9)) {
            $out[] = $line;

            continue;
        }

        if (!isset($tables['=' . $line])) {
            $tables['=' . $line] = pg_picture_tr_wrap_table($words, $measure);
        }

        $t = $tables['=' . $line];
        // Every piece on a line of its own: the widest piece.
        $limit = max($max, $t['best'][$t['n']][$t['n']]);
        $k = 1;

        while (($k < $t['n']) && ($t['best'][$k][$t['n']] > $limit + 1e-9)) {
            $k++;
        }

        $out[] = pg_picture_tr_wrap_lines($t, $k);
    }

    return implode("\n", $out);
}

/**
 * The wraps a translated text may be drawn in, the text as it is first:
 * its widest own line balanced in 2, 3 ... lines, each width the whole
 * text wrapped to by pg_picture_tr_language_wrap(); each wrap once. Twin of
 * M.languageWraps(). Pure but for $measure.
 *
 * @param string   $text
 * @param callable $measure a string => its width
 * @return array strings
 */
function pg_picture_tr_language_wraps($text, $measure)
{
    $text = (string) $text;
    $out = array($text);
    $tables = array();
    $widest = null;
    $width = -1.0;

    foreach (explode("\n", $text) as $line) {
        $w = call_user_func($measure, $line);
        $w = is_numeric($w) ? (float) $w : 0.0;

        if ($w > $width) {
            $width = $w;
            $widest = $line;
        }
    }

    $words = ($widest === null) ? null : pg_picture_tr_wrap_words($widest);

    if (!$words) {
        return $out;
    }

    $t = $tables['=' . $widest] = pg_picture_tr_wrap_table($words, $measure);

    for ($k = 2; $k <= $t['n']; $k++) {
        $next = pg_picture_tr_language_wrap($text, $t['best'][$k][$t['n']], $measure, $tables);

        if (!in_array($next, $out, true)) {
            $out[] = $next;
        }
    }

    return $out;
}

/**
 * A translated text layer (laid out as $wide at the source's size) wider
 * than its room ($w x $h): of its wraps (pg_picture_tr_language_wraps(),
 * measured by $layout) the one that needs the least shrink, the fewer
 * lines of two alike. Sets the layer's text and answers its layout. Twin
 * of the editor's languageWrapped(). Pure but for $layout.
 *
 * @param array    $layer
 * @param array    $wide   w, h
 * @param callable $layout a text layer => its laid out box (w, h)
 * @param float    $w
 * @param float    $h
 * @return array w, h
 */
function pg_picture_tr_language_wrapped(&$layer, $wide, $layout, $w, $h)
{
    $share = function ($b) use ($w, $h) {
        return min(1.0, $w / $b['w'], $h / $b['h']);
    };
    $text = (string) $layer['text'];
    $best = $share($wide);
    $measure = function ($s) use ($layer, $layout) {
        $layer['text'] = $s;
        $b = call_user_func($layout, $layer);

        return $b ? $b['w'] : INF;
    };

    foreach (array_slice(pg_picture_tr_language_wraps($text, $measure), 1) as $t) {
        $copy = $layer;
        $copy['text'] = $t;
        $b = call_user_func($layout, $copy);

        if ($b && ($share($b) > $best + 1e-9)) {
            $best = $share($b);
            $wide = $b;
            $text = $t;
        }
    }

    $layer['text'] = $text;

    return $wide;
}

/**
 * A layer's box as numbers. Pure.
 *
 * @param mixed $l
 * @return array|null x, y, w, h, rot; null without one
 */
function pg_picture_tr_room_box($l)
{
    if (!is_array($l)) {
        return null;
    }

    $b = array('rot' => (isset($l['rot']) && is_numeric($l['rot'])) ? (float) $l['rot'] : 0.0);

    foreach (array('x', 'y', 'w', 'h') as $key) {
        if (!isset($l[$key]) || !is_numeric($l[$key]) || is_bool($l[$key])) {
            return null;
        }

        $b[$key] = (float) $l[$key];
    }

    return (($b['w'] < 0) || ($b['h'] < 0)) ? null : $b;
}

/**
 * A box's corners turned by its angle around its middle, clockwise on the
 * screen from the top left. Pure.
 *
 * @param array $b pg_picture_tr_room_box()
 * @return array
 */
function pg_picture_tr_room_corners($b)
{
    $a = $b['rot'] * M_PI / 180;
    $cos = cos($a);
    $sin = sin($a);
    $cx = $b['x'] + $b['w'] / 2;
    $cy = $b['y'] + $b['h'] / 2;
    $out = array();

    foreach (array(array(-1, -1), array(1, -1), array(1, 1), array(-1, 1)) as $k) {
        $ox = $k[0] * $b['w'] / 2;
        $oy = $k[1] * $b['h'] / 2;
        $out[] = array($cx + $ox * $cos - $oy * $sin, $cy + $ox * $sin + $oy * $cos);
    }

    return $out;
}

/**
 * Whether point $p is inside the four corners $q (on an edge counts). Pure.
 *
 * @param array $q
 * @param array $p
 * @return bool
 */
function pg_picture_tr_room_inside($q, $p)
{
    for ($k = 0; $k < 4; $k++) {
        $a = $q[$k];
        $b = $q[($k + 1) % 4];
        $dx = $b[0] - $a[0];
        $dy = $b[1] - $a[1];
        $len = sqrt($dx * $dx + $dy * $dy);

        if (($len > 0) && (($dx * ($p[1] - $a[1]) - $dy * ($p[0] - $a[0])) / $len < -1e-6)) {
            return false;
        }
    }

    return true;
}

/**
 * The edges of the four corners $q as limits of the room in the text's
 * frame: each edge less a margin, the text's own distance to it when it
 * leans on it (nearer than a tenth of the shorter side), else 4% of that
 * side. Pure.
 *
 * @param array    $q
 * @param float    $shorter
 * @param array    $mine the text's corners
 * @param callable $turn a point to the text's frame
 * @param float    $cos
 * @param float    $sin
 * @param array    $out  the limits, added to
 * @return void
 */
function pg_picture_tr_room_planes($q, $shorter, $mine, $turn, $cos, $sin, &$out)
{
    for ($k = 0; $k < 4; $k++) {
        $a = $q[$k];
        $b = $q[($k + 1) % 4];
        $dx = $b[0] - $a[0];
        $dy = $b[1] - $a[1];
        $len = sqrt($dx * $dx + $dy * $dy);

        if ($len <= 0) {
            continue;
        }

        $nx = -$dy / $len;
        $ny = $dx / $len;
        $d = INF;
        $p = $turn($a);

        foreach ($mine as $m) {
            $d = min($d, ($m[0] - $a[0]) * $nx + ($m[1] - $a[1]) * $ny);
        }

        $out[] = array('px' => $p[0], 'py' => $p[1], 'nx' => $nx * $cos + $ny * $sin, 'ny' => -$nx * $sin + $ny * $cos, 'm' => ($d < $shorter / 10) ? $d : 0.04 * $shorter);
    }
}

/**
 * How far a side of the room may go ($axis 0 across, 1 upright; $up: the
 * right or the bottom side) inside the limits, its two corners at $ends on
 * the other axis. Pure.
 *
 * @param array $planes
 * @param int   $axis
 * @param bool  $up
 * @param array $ends
 * @return float
 */
function pg_picture_tr_room_limit($planes, $axis, $up, $ends)
{
    $v = $up ? INF : -INF;

    foreach ($planes as $p) {
        $k = $axis ? $p['ny'] : $p['nx'];

        if ($up ? ($k >= -1e-9) : ($k <= 1e-9)) {
            continue;
        }

        foreach ($ends as $o) {
            $lim = ($axis ? $p['py'] : $p['px']) + ($p['m'] - ($axis ? ($o - $p['px']) * $p['nx'] : ($o - $p['py']) * $p['ny'])) / $k;
            $v = $up ? min($v, $lim) : max($v, $lim);
        }
    }

    return $v;
}

/**
 * A side's limit from the layers beside the text on one axis: a layer in
 * the way less a gap, the smaller of the text's distance to it and half its
 * size; toward another text the middle between the two, less half that
 * gap. Pure.
 *
 * @param array $blocks the layers' corners (q) in the text's frame
 * @param int   $axis
 * @param float $lo     the room's start on the other axis
 * @param float $hi     its end
 * @param float $from   the text's start on this axis
 * @param float $to     its end
 * @param float $gap
 * @param array $room   the two limits, changed
 * @return void
 */
function pg_picture_tr_room_blocks($blocks, $axis, $lo, $hi, $from, $to, $gap, &$room)
{
    foreach ($blocks as $b) {
        $s = pg_picture_tr_room_span($b['q'], $axis, $lo, $hi);

        if (!$s || ($s['o0'] >= $hi - 1e-6) || ($s['o1'] <= $lo + 1e-6)) {
            continue;
        }

        if ($s['a0'] >= $to - 1e-6) {
            $g = max(0.0, min($s['a0'] - $to, $gap));
            $room[1] = min($room[1], $b['text'] ? ($to + $s['a0']) / 2 - $g / 2 : $s['a0'] - $g);
        } elseif ($s['a1'] <= $from + 1e-6) {
            $g = max(0.0, min($from - $s['a1'], $gap));
            $room[0] = max($room[0], $b['text'] ? ($from + $s['a1']) / 2 + $g / 2 : $s['a1'] + $g);
        }
    }
}

/**
 * The part of a layer's corners (in the text's frame) between $lo and $hi
 * on the other axis: its start and end on this axis (a0, a1) and on the
 * other (o0, o1); null when none of it is there. A turned layer is read by
 * its own edges, not its upright box, so one whose corner box only
 * overlaps the text's box still stops the room. Twin of the editor's
 * roomSpan(). Pure.
 *
 * @param array $q
 * @param int   $axis
 * @param float $lo
 * @param float $hi
 * @return array|null a0, a1, o0, o1
 */
function pg_picture_tr_room_span($q, $axis, $lo, $hi)
{
    $a = $axis ? 1 : 0;
    $o = $axis ? 0 : 1;
    $pts = $q;

    foreach (array(array($lo, 1), array($hi, -1)) as $cut) {
        $out = array();
        $count = count($pts);

        foreach ($pts as $i => $p) {
            $n = $pts[($i + 1) % $count];
            $dp = ($p[$o] - $cut[0]) * $cut[1];
            $dn = ($n[$o] - $cut[0]) * $cut[1];

            if ($dp >= 0) {
                $out[] = $p;
            }

            if (($dp >= 0) !== ($dn >= 0)) {
                $out[] = array($p[0] + ($n[0] - $p[0]) * $dp / ($dp - $dn), $p[1] + ($n[1] - $p[1]) * $dp / ($dp - $dn));
            }
        }

        $pts = $out;
    }

    if (!$pts) {
        return null;
    }

    $as = array();
    $os = array();

    foreach ($pts as $p) {
        $as[] = $p[$a];
        $os[] = $p[$o];
    }

    return array('a0' => min($as), 'a1' => max($as), 'o0' => min($os), 'o1' => max($os));
}

/**
 * A translated text's room: the rectangle it may use, in its own frame (x,
 * y, w, h as the layer's box before its angle). It starts as the text's
 * box and goes out, first across then upright, to the first thing in its
 * way: the picture's edge less a margin, a card under the text that holds
 * it (smaller than the picture) less the same margin, a layer beside it
 * less a gap, the middle toward another text. A hidden layer, one that
 * covers the whole picture under the text and one above that covers the
 * text are not read. Twin of M.languageRoom(), run on the same fixtures
 * (tests/fixtures/picture_language/room.json). Pure.
 *
 * @param array $doc   the document, arrays
 * @param string $id   the text layer's id
 * @param array $board the picture's w, h
 * @return array|null x, y, w, h; null where it cannot be read (no picture
 *                    size, no box): the old rule's box stays
 */
function pg_picture_tr_language_room($doc, $id, $board)
{
    $W = (isset($board['w']) && is_numeric($board['w'])) ? (float) $board['w'] : 0.0;
    $H = (isset($board['h']) && is_numeric($board['h'])) ? (float) $board['h'] : 0.0;
    $layers = (is_array($doc) && isset($doc['layers']) && is_array($doc['layers'])) ? array_values($doc['layers']) : array();
    $at = -1;

    foreach ($layers as $i => $l) {
        if (($at < 0) && is_array($l) && isset($l['type'], $l['id']) && ($l['type'] === 'text') && is_scalar($l['id']) && ((string) $l['id'] === (string) $id)) {
            $at = $i;
        }
    }

    $s = ($at >= 0) ? pg_picture_tr_room_box($layers[$at]) : null;

    if (($W <= 0) || ($H <= 0) || !$s || ($s['w'] <= 0) || ($s['h'] <= 0)) {
        return null;
    }

    // Words on a thing of a 3D drawing keep to their place on it.
    $laid = empty($layers[$at]['on']) ? null : pg_drawing_3d_room($layers, $layers[$at]);

    if ($laid) {
        return $laid;
    }

    $a = $s['rot'] * M_PI / 180;
    $cos = cos($a);
    $sin = sin($a);
    $cx = $s['x'] + $s['w'] / 2;
    $cy = $s['y'] + $s['h'] / 2;
    $size = (isset($layers[$at]['size']) && is_numeric($layers[$at]['size'])) ? (float) $layers[$at]['size'] : 0.0;
    $gap = max(0.0, $size) / 2;
    $mine = pg_picture_tr_room_corners($s);
    $picture = array(array(0.0, 0.0), array($W, 0.0), array($W, $H), array(0.0, $H));
    $planes = array();
    $blocks = array();
    $turn = function ($p) use ($cx, $cy, $cos, $sin) {
        $dx = $p[0] - $cx;
        $dy = $p[1] - $cy;

        return array($cx + $dx * $cos + $dy * $sin, $cy - $dx * $sin + $dy * $cos);
    };

    pg_picture_tr_room_planes($picture, min($W, $H), $mine, $turn, $cos, $sin, $planes);

    foreach ($layers as $i => $l) {
        $b = ($i === $at) ? null : pg_picture_tr_room_box($l);

        if (!$b || !empty($l['hidden']) || (isset($l['opacity']) && is_numeric($l['opacity']) && ((float) $l['opacity'] <= 0))) {
            continue;
        }

        $q = pg_picture_tr_room_corners($b);
        $holds = true;

        foreach ($mine as $p) {
            $holds = $holds && pg_picture_tr_room_inside($q, $p);
        }

        if ($holds) {
            $whole = true;

            foreach ($picture as $p) {
                $whole = $whole && pg_picture_tr_room_inside($q, $p);
            }

            if (($i < $at) && !$whole) {
                pg_picture_tr_room_planes($q, min($b['w'], $b['h']), $mine, $turn, $cos, $sin, $planes);
            }

            continue;
        }

        $blocks[] = array('q' => array_map($turn, $q), 'text' => isset($l['type']) && ($l['type'] === 'text'));
    }

    $x0 = $s['x'];
    $x1 = $s['x'] + $s['w'];
    $y0 = $s['y'];
    $y1 = $s['y'] + $s['h'];
    $across = array(pg_picture_tr_room_limit($planes, 0, false, array($y0, $y1)), pg_picture_tr_room_limit($planes, 0, true, array($y0, $y1)));

    pg_picture_tr_room_blocks($blocks, 0, $y0, $y1, $x0, $x1, $gap, $across);
    $across = array(min($across[0], $x0), max($across[1], $x1));

    $upright = array(pg_picture_tr_room_limit($planes, 1, false, $across), pg_picture_tr_room_limit($planes, 1, true, $across));

    pg_picture_tr_room_blocks($blocks, 1, $across[0], $across[1], $y0, $y1, $gap, $upright);
    $upright = array(min($upright[0], $y0), max($upright[1], $y1));

    return array(
        'x' => pg_picture_tr_js_round($across[0], 2),
        'y' => pg_picture_tr_js_round($upright[0], 2),
        'w' => pg_picture_tr_js_round($across[1] - $across[0], 2),
        'h' => pg_picture_tr_js_round($upright[1] - $upright[0], 2),
    );
}

/**
 * Where a fitted text (laid out as $after; its source laid out as $before)
 * is put: as the old rule put it while it stays inside its source's box
 * (the aligned side kept across, the middle upright); past it, the same
 * place slid inside its room toward the free side, the room's middle when
 * it is wider than the room, turned around the source's middle. Twin of
 * M.languagePlace(). Pure.
 *
 * @param array      $src    the source text layer
 * @param array|null $room   pg_picture_tr_language_room()
 * @param array      $before w, h
 * @param array      $after  w, h
 * @return array x, y
 */
function pg_picture_tr_language_place($src, $room, $before, $after)
{
    $num = function ($key) use ($src) {
        return (isset($src[$key]) && is_numeric($src[$key])) ? (float) $src[$key] : 0.0;
    };
    $w0 = $num('w');
    $h0 = $num('h');
    $w = (float) $after['w'];
    $h = (float) $after['h'];
    $align = isset($src['align']) ? $src['align'] : '';

    if (!$room || (($w <= $w0 + 1e-9) && ($h <= $before['h'] + 1e-9))) {
        $x = $num('x');

        if ($w0 && ($align === 'center')) {
            $x += ($w0 - $w) / 2;
        } elseif ($w0 && ($align === 'right')) {
            $x += $w0 - $w;
        }

        $y = $num('y') + ($before['h'] - $h) / 2;

        if (!$num('rot')) {
            return array('x' => pg_picture_tr_js_round($x, 2), 'y' => pg_picture_tr_js_round($y, 2));
        }

        // A turned text: the aligned end moves along its own turned line,
        // around the source's middle, not along the picture's axes.
        $a = $num('rot') * M_PI / 180;
        $px = $x + $w / 2 - ($num('x') + $w0 / 2);
        $py = $y + $h / 2 - ($num('y') + $h0 / 2);

        return array(
            'x' => pg_picture_tr_js_round($num('x') + $w0 / 2 + $px * cos($a) - $py * sin($a) - $w / 2, 2),
            'y' => pg_picture_tr_js_round($num('y') + $h0 / 2 + $px * sin($a) + $py * cos($a) - $h / 2, 2),
        );
    }

    $x = $num('x');
    $y = $num('y') + ($h0 - $h) / 2;
    $cx = $num('x') + $w0 / 2;
    $cy = $num('y') + $h0 / 2;
    $a = $num('rot') * M_PI / 180;
    $cos = cos($a);
    $sin = sin($a);

    $x += ($align === 'center') ? ($w0 - $w) / 2 : (($align === 'right') ? $w0 - $w : 0);
    $x = ($w <= $room['w']) ? min(max($x, $room['x']), $room['x'] + $room['w'] - $w) : $room['x'] + ($room['w'] - $w) / 2;
    $y = ($h <= $room['h']) ? min(max($y, $room['y']), $room['y'] + $room['h'] - $h) : $room['y'] + ($room['h'] - $h) / 2;

    $px = $x + $w / 2 - $cx;
    $py = $y + $h / 2 - $cy;

    return array(
        'x' => pg_picture_tr_js_round($cx + $px * $cos - $py * $sin - $w / 2, 2),
        'y' => pg_picture_tr_js_round($cy + $px * $sin + $py * $cos - $h / 2, 2),
    );
}

/**
 * A canvas document with a language's words in its layers, by layer id and
 * field; a text with no translation keeps the source's words. Answers the
 * new document, by layer id each text layer whose words changed as it
 * was, to fit the new words to, and with the language's code, by layer id
 * each text's correction by hand (pg_image_edit_correction() of its
 * corrections[code]), drawn in place of the fit. An animation's document
 * ($motion) is read over the scenes it plays (pg_picture_tr_anim_scenes()):
 * each scene's words are put by their node ids
 * (pg_picture_tr_anim_node_id()), a layer whose word was a repeat takes the
 * translation of the same text, and scenes lists each scene's source and
 * corrected (key: null for doc.layers, else its index in doc.scenes); the
 * open scene's are also the answer's own. Twin of M.languageDoc(), run on
 * the same fixtures (tests/fixtures/picture_language/doc.json,
 * correct.json, scenes.json). Pure.
 *
 * @param mixed       $doc    the document, arrays or objects
 * @param array       $texts  pg_picture_tr_language_texts(): id, field, text
 *                            (null where none is translated)
 * @param string|null $code   the language, null to read no correction
 * @param bool        $motion an animation's document
 * @return array|null doc, source, corrected (and motion, scenes for an
 *                    animation); null without a list of layers
 */
function pg_picture_tr_language_doc($doc, $texts, $code = null, $motion = false)
{
    $doc = is_object($doc) ? json_decode((string) json_encode($doc), true) : $doc;
    $layers = (is_array($doc) && isset($doc['layers'])) ? $doc['layers'] : null;

    // Array.isArray(): a list, not a keyed object.
    if (!pg_picture_tr_language_list($layers)) {
        return null;
    }

    $by = array();

    foreach ((array) $texts as $text) {
        if (is_array($text) && isset($text['text']) && is_string($text['text']) && ($text['text'] !== '')) {
            $by[(isset($text['id']) ? (string) $text['id'] : '') . "\n" . (isset($text['field']) ? (string) $text['field'] : '')] = $text['text'];
        }
    }

    if (!$motion) {
        $put = pg_picture_tr_language_put($doc['layers'], $by, $code);

        return array('doc' => $doc, 'source' => $put['source'], 'corrected' => $put['corrected']);
    }

    $scenes = pg_picture_tr_language_scenes($doc);
    $repeats = array();

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/picture_translation.php');

    // A word met again was kept once, at its first node: its translation
    // is the one of its text (pg_picture_tr_anim_words()).
    foreach ($scenes as $scene) {
        $list = ($scene['key'] === null) ? $doc['layers'] : $doc['scenes'][$scene['key']]['layers'];

        foreach ($list as $layer) {
            $word = pg_picture_tr_language_word($layer);
            $key = $word ? pg_picture_tr_anim_node_id($scene['id'], $word['id']) . "\n" . $word['field'] : '';

            if ($word && array_key_exists($key, $by) && !array_key_exists($word['text'], $repeats)) {
                $repeats[$word['text']] = $by[$key];
            }
        }
    }

    $answer = array('doc' => $doc, 'source' => array(), 'corrected' => array(), 'motion' => true, 'scenes' => array());

    foreach ($scenes as $scene) {
        if ($scene['key'] === null) {
            $put = pg_picture_tr_language_put($answer['doc']['layers'], $by, $code, $scene['id'], $repeats);
            $answer['source'] = $put['source'];
            $answer['corrected'] = $put['corrected'];
        } else {
            $put = pg_picture_tr_language_put($answer['doc']['scenes'][$scene['key']]['layers'], $by, $code, $scene['id'], $repeats);
        }

        $answer['scenes'][] = array('id' => $scene['id'], 'key' => $scene['key'], 'source' => $put['source'], 'corrected' => $put['corrected']);
    }

    return $answer;
}

/**
 * Whether a value is a JSON list (Array.isArray()), not a keyed object.
 * Pure.
 *
 * @param mixed $value
 * @return bool
 */
function pg_picture_tr_language_list($value)
{
    return is_array($value) && (!$value || (array_keys($value) === range(0, count($value) - 1)));
}

/**
 * The scenes of an animation's document a language's words are put in, in
 * play order, as pg_picture_tr_anim_scenes() reads them: each its id and
 * where its layers are (key null for doc.layers, the open scene's, else its
 * index in doc.scenes). The open scene is listed once; an entry whose
 * layers are no list has none to put. Twin of the editor's
 * languageScenes(). Pure.
 *
 * @param array $doc the array decode
 * @return array of array(id, key)
 */
function pg_picture_tr_language_scenes($doc)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/picture_translation.php');

    $scenes = pg_picture_tr_anim_scenes($doc);

    if (!$scenes || ($scenes[0]['id'] === '') || !pg_picture_tr_language_list($doc['scenes'])) {
        return array(array('id' => '', 'key' => null));
    }

    $list = array();
    $open = false;

    foreach ($doc['scenes'] as $i => $entry) {
        if (!is_array($entry) || !isset($entry['id']) || !is_string($entry['id']) || ($entry['id'] === '')) {
            continue;
        }

        if ($entry['id'] === $doc['scene']) {
            if (!$open) {
                $list[] = array('id' => $entry['id'], 'key' => null);
            }

            $open = true;
        } elseif (isset($entry['layers']) && pg_picture_tr_language_list($entry['layers'])) {
            $list[] = array('id' => $entry['id'], 'key' => $i);
        }
    }

    return $list;
}

/**
 * A layer's word as an animation's reader keys it: a shown text or
 * sticker's label with a string id of at most 64 bytes, its text
 * normalized as a page's plain text is (pg_tr_normalize()); null for any
 * other layer. Twin of the editor's languageWord(). Pure.
 *
 * @param mixed $layer
 * @return array|null id, field, text
 */
function pg_picture_tr_language_word($layer)
{
    $type = (is_array($layer) && isset($layer['type'])) ? $layer['type'] : '';
    $field = ($type === 'text') ? 'text' : (($type === 'sticker') ? 'label' : '');

    if (($field === '') || !empty($layer['hidden']) || !isset($layer['id']) || !is_string($layer['id']) || ($layer['id'] === '') || (strlen($layer['id']) > 64)
        || !isset($layer[$field]) || !is_string($layer[$field])) {
        return null;
    }

    pg_tr_load();
    $text = pg_tr_normalize($layer[$field], 'text');

    return ($text === '') ? null : array('id' => $layer['id'], 'field' => $field, 'text' => $text);
}

/**
 * A language's words put into one list of layers: by layer id and field,
 * or in an animation's scene ($scene_id not null) by the node id
 * (pg_picture_tr_anim_node_id()) and, for a word kept at another node, by
 * its text ($repeats). Pure but for the list it changes.
 *
 * @param array       $layers   the list, changed in place
 * @param array       $by       translation by "id\nfield"
 * @param string|null $code     the language, null to read no correction
 * @param string|null $scene_id the scene's id, null for a still
 * @param array       $repeats  translation by normalized source text
 * @return array source, corrected by layer id
 */
function pg_picture_tr_language_put(&$layers, $by, $code, $scene_id = null, $repeats = array())
{
    $source = array();
    $corrected = array();

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/picture_translation.php');

    foreach ($layers as $i => $layer) {
        $type = (is_array($layer) && isset($layer['type'])) ? $layer['type'] : '';
        $field = ($type === 'text') ? 'text' : (($type === 'sticker') ? 'label' : '');
        $id = (is_array($layer) && isset($layer['id']) && is_scalar($layer['id'])) ? (string) $layer['id'] : '';
        $fix = (($code !== null) && ($id !== '')) ? pg_picture_tr_language_correction($layer, $code) : null;

        if ($fix) {
            $corrected[$id] = $fix;
        }

        if (($field === '') || ($id === '')) {
            continue;
        }

        $key = (($scene_id === null) ? $id : pg_picture_tr_anim_node_id($scene_id, $id)) . "\n" . $field;
        $text = array_key_exists($key, $by) ? $by[$key] : null;

        if (($text === null) && ($scene_id !== null)) {
            $word = pg_picture_tr_language_word($layer);
            $text = ($word && array_key_exists($word['text'], $repeats)) ? $repeats[$word['text']] : null;
        }

        if (($text === null) || ($text === (isset($layer[$field]) ? $layer[$field] : null))) {
            continue;
        }

        if ($field === 'text') {
            $source[$id] = $layer;
        }

        $layers[$i][$field] = $text;
    }

    return array('source' => $source, 'corrected' => $corrected);
}

/**
 * A text layer's correction by hand for a language, null without a well
 * formed one. Twin of M.languageCorrection(). Pure.
 *
 * @param mixed  $layer
 * @param string $code
 * @return array|null x, y, w, size
 */
function pg_picture_tr_language_correction($layer, $code)
{
    pg_picture_load();

    if (!is_array($layer) || !isset($layer['type']) || ($layer['type'] !== 'text') || !isset($layer['corrections']) || !is_array($layer['corrections'])
        || !pg_image_edit_correction_code($code) || !array_key_exists($code, $layer['corrections'])) {
        return null;
    }

    // A JSON list is no object of codes.
    if ($layer['corrections'] && (array_keys($layer['corrections']) === range(0, count($layer['corrections']) - 1))) {
        return null;
    }

    return pg_image_edit_correction($layer['corrections'][$code]);
}

/**
 * A text layer corrected by hand put in place of the fit: its translation
 * at the correction's size, wrapped between words to its width
 * (pg_picture_tr_language_wrap(), measured by $layout), from its place;
 * narrower than the width it keeps its alignment inside it, moved along
 * its own turned line. Twin of the editor's languageCorrectedPut(). Pure
 * but for $layout.
 *
 * @param array    $layer
 * @param array    $fix    pg_picture_tr_language_correction()
 * @param callable $layout a text layer => its laid out box (w, h)
 * @param array    $board  the picture's w, h
 * @return bool|null whether the box runs past the picture (half a px of
 *                   slack, never without a size); null when it cannot be
 *                   laid out
 */
function pg_picture_tr_language_corrected_put(&$layer, $fix, $layout, $board)
{
    $layer['size'] = $fix['size'];
    $measure = function ($s) use ($layer, $layout) {
        $layer['text'] = $s;
        $b = call_user_func($layout, $layer);

        return $b ? $b['w'] : INF;
    };
    $layer['text'] = pg_picture_tr_language_wrap(isset($layer['text']) ? (string) $layer['text'] : '', $fix['w'], $measure);
    $after = call_user_func($layout, $layer);

    if (!$after) {
        return null;
    }

    $w = (float) $after['w'];
    $h = (float) $after['h'];
    $free = $fix['w'] - $w;
    $align = isset($layer['align']) ? $layer['align'] : '';
    $d = ($align === 'center') ? $free / 2 : (($align === 'right') ? $free : 0.0);
    $a = ((isset($layer['rot']) && is_numeric($layer['rot'])) ? (float) $layer['rot'] : 0.0) * M_PI / 180;
    $cos = cos($a);
    $sin = sin($a);
    $o = $d + $w / 2 - $fix['w'] / 2;
    $cx = $fix['x'] + $fix['w'] / 2 + $o * $cos;
    $cy = $fix['y'] + $h / 2 + $o * $sin;
    $bw = (float) $board['w'];
    $bh = (float) $board['h'];
    $ex = (abs($w * $cos) + abs($h * $sin)) / 2;
    $ey = (abs($w * $sin) + abs($h * $cos)) / 2;

    $layer['x'] = pg_picture_tr_js_round($cx - $w / 2, 2);
    $layer['y'] = pg_picture_tr_js_round($cy - $h / 2, 2);
    $layer['w'] = $after['w'];
    $layer['h'] = $after['h'];

    return ($bw > 0) && ($bh > 0) && (($cx - $ex < -0.5) || ($cy - $ey < -0.5) || ($cx + $ex > $bw + 0.5) || ($cy + $ey > $bh + 0.5));
}

/**
 * A language's document with each changed text fitted as the Design
 * Canvas's drawLanguage() fits it (M.languageFitted()): grown into its room
 * (pg_picture_tr_language_room(), read before any text moves), wider than
 * it wrapped between words (pg_picture_tr_language_wrapped(), its lines
 * written into the layer's text, so the draw paints them), shrunk by
 * pg_picture_tr_language_fit() only past it, never under the floor of its
 * size on the artboard's shorter side, and put by
 * pg_picture_tr_language_place(); a text corrected by hand for the
 * language is put by pg_picture_tr_language_corrected_put() instead, and
 * marks the draw only past the picture's edge. An animation's document
 * (put's motion) is fitted scene by scene, each in its own layers, its
 * rooms read at rest, a text with size keys fitted at its largest key
 * (pg_picture_tr_language_key_scale()); its motion is kept. Pure but for
 * $layout.
 *
 * @param array    $put    pg_picture_tr_language_doc()
 * @param callable $layout a text layer => its laid out box (w, h), null
 *                         when it cannot be laid out
 * @return array|null doc, fit (1 when a text did not fit at the smallest
 *                    size); null when a text cannot be laid out
 */
function pg_picture_tr_language_fitted($put, $layout)
{
    $doc = $put['doc'];
    $mark = false;
    $board = (isset($doc['artboard']) && is_array($doc['artboard'])) ? $doc['artboard'] : array();
    $size = array(
        'w' => (isset($board['width']) && is_numeric($board['width'])) ? (float) $board['width'] : 0.0,
        'h' => (isset($board['height']) && is_numeric($board['height'])) ? (float) $board['height'] : 0.0,
    );
    $motion = !empty($put['motion']);
    $scenes = ($motion && isset($put['scenes'])) ? $put['scenes'] : array(array('key' => null, 'source' => $put['source'], 'corrected' => isset($put['corrected']) ? $put['corrected'] : array()));

    foreach ($scenes as $scene) {
        if ($scene['key'] === null) {
            $off = pg_picture_tr_language_fit_layers($doc['layers'], $scene['source'], $scene['corrected'], $layout, $size, $motion);
        } else {
            $off = pg_picture_tr_language_fit_layers($doc['scenes'][$scene['key']]['layers'], $scene['source'], $scene['corrected'], $layout, $size, $motion);
        }

        if ($off === null) {
            return null;
        }

        $mark = $mark || $off;
    }

    return array('doc' => $doc, 'fit' => $mark ? 1 : 0);
}

/**
 * The changed texts of one list of layers fitted (pg_picture_tr_language_fitted()):
 * the rooms read first, in this list alone. Twin of the editor's
 * languageFitLayers(). Pure but for $layout and the list it changes.
 *
 * @param array    $layers    the list, changed in place
 * @param array    $source    by layer id, the text as it was
 * @param array    $corrected by layer id, its correction by hand
 * @param callable $layout
 * @param array    $size      the picture's w, h
 * @param bool     $motion    an animation's: a text is fitted at its
 *                            largest size key
 * @return bool|null whether a text is marked; null when one cannot be
 *                   laid out
 */
function pg_picture_tr_language_fit_layers(&$layers, $source, $corrected, $layout, $size, $motion)
{
    $mark = false;
    $side = min($size['w'], $size['h']);
    $rooms = array();
    $view = array('layers' => $layers);

    foreach ($layers as $layer) {
        $id = (is_array($layer) && isset($layer['id']) && is_scalar($layer['id'])) ? (string) $layer['id'] : '';

        if (($id !== '') && isset($source[$id]) && !isset($corrected[$id])) {
            $rooms[$id] = pg_picture_tr_language_room($view, $id, $size);
        }
    }

    foreach ($layers as $i => $layer) {
        $id = (is_array($layer) && isset($layer['id']) && is_scalar($layer['id'])) ? (string) $layer['id'] : '';

        if (($id !== '') && isset($corrected[$id])) {
            $off = pg_picture_tr_language_corrected_put($layer, $corrected[$id], $layout, $size);

            if ($off === null) {
                return null;
            }

            // A hidden text is not drawn: its place marks nothing.
            $mark = $mark || ($off && empty($layer['hidden']));
            $layers[$i] = $layer;

            continue;
        }

        if (($id === '') || !isset($source[$id])) {
            continue;
        }

        $src = $source[$id];
        $room = $rooms[$id];
        $before = call_user_func($layout, $src);
        $wide = call_user_func($layout, $layer);

        if (!$before || !$wide) {
            return null;
        }

        $w0 = (isset($src['w']) && is_numeric($src['w'])) ? (float) $src['w'] : 0.0;
        $h0 = (isset($src['h']) && is_numeric($src['h'])) ? (float) $src['h'] : 0.0;
        $grow = $motion ? pg_picture_tr_language_key_scale($src) : 1.0;
        $roomW = $room ? $before['w'] + max($w0, $room['w'] / $grow) - $w0 : 0.0;
        $roomH = $room ? $before['h'] + max($h0, $room['h'] / $grow) - $h0 : 0.0;

        if ($room && ($wide['w'] > $roomW + 1e-9)) {
            $wide = pg_picture_tr_language_wrapped($layer, $wide, $layout, $roomW, $roomH);
        }

        $fit = pg_picture_tr_language_fit($before['w'], $before['h'], $wide['w'], $wide['h'], isset($src['size']) ? $src['size'] : 0, $side, $roomW, $roomH);

        // On a thing: under its floor rather than past its place.
        if ($fit['mark'] && !empty($room['tight'])) {
            $fit['scale'] = floor(min($roomW / $wide['w'], $roomH / $wide['h']) * 10000) / 10000;
        }

        $scale = (isset($src['size']) && is_numeric($src['size']) && ((float) $src['size'] != 0)) ? (float) $src['size'] : 1.0;
        $layer['size'] = pg_picture_tr_js_round($scale * $fit['scale'], 2);
        $after = call_user_func($layout, $layer);

        if (!$after) {
            return null;
        }

        $at = pg_picture_tr_language_place($src, $room, $before, $after);
        $layer['x'] = $at['x'];
        $layer['y'] = $at['y'];
        $layer['w'] = $after['w'];
        $layer['h'] = $after['h'];
        $mark = $mark || $fit['mark'];
        $layers[$i] = $layer;
    }

    return $mark;
}

/**
 * The largest size a text reaches by its keys (anim.keys' scale, as
 * M.keyList() keeps it: a number, 0.05 to 10), never under its rest size
 * of 1: an animation's translated text is fitted at it, so its room
 * (read at rest) is shared out by it. Twin of the editor's
 * languageKeyScale(). Pure.
 *
 * @param mixed $layer
 * @return float
 */
function pg_picture_tr_language_key_scale($layer)
{
    $keys = (is_array($layer) && isset($layer['anim']['keys']) && is_array($layer['anim']['keys'])) ? $layer['anim']['keys'] : array();
    $most = 1.0;

    foreach ($keys as $key) {
        if (is_array($key) && isset($key['scale']) && (is_int($key['scale']) || is_float($key['scale'])) && is_finite((float) $key['scale'])) {
            $most = max($most, min(10.0, (float) $key['scale']));
        }
    }

    return $most;
}

/**
 * The box a text layer is laid out in by this server: its font file's own
 * letter widths, as pg_image_draw_plan() lays it out for drawing (a hidden
 * or clear layer measured as shown). Null when the server would not draw
 * it (no file of its face, a letter the file lacks, a script or an effect
 * it does not draw).
 *
 * @param array $layer
 * @param array $can   pg_image_draw_can()
 * @return array|null w, h
 */
function pg_picture_tr_server_layout($layer, $can)
{
    // An animation's motion moves the box, never its letters.
    unset($layer['hidden'], $layer['anim']);
    $layer['opacity'] = 1;

    $plan = pg_image_draw_plan(array('artboard' => array('width' => 1, 'height' => 1), 'layers' => array($layer)), $can);
    $item = (($plan['error'] === '') && (count($plan['items']) === 1)) ? $plan['items'][0] : null;

    return ($item && isset($item['layout'])) ? array('w' => (float) $item['layout']['w'], 'h' => (float) $item['layout']['h']) : null;
}

/**
 * A language's picture of a canvas as this server would draw it: the
 * language's words in the layers, each changed text fitted with the
 * server's letter widths (or put where it is corrected by hand), then pg_image_draw_plan()'s verdict on that
 * document. Draws nothing; reads font files.
 *
 * @param mixed $doc   the live canvas document, arrays or objects
 * @param array $texts pg_picture_tr_language_texts()
 * @param array $can   pg_image_draw_can()
 * @param float $until the time the budget ends, 0 for none
 * @param string|null $code the language, whose corrections by hand are
 *                    drawn in place of the fit
 * @param bool  $frames true for an animation's frames: the words put over
 *                    its scenes, and the plan is pg_image_draw_film(); a
 *                    motion the twin does not hold (pg_picture_motion_held())
 *                    is left to a browser; a still is drawn at rest and is
 *                    not asked
 * @param callable|null $clips with $frames, the reader of a video clip's
 *                    frames (pg_image_draw_film()); without it a clip is
 *                    left to a browser
 * @param callable|null $picture a picture layer's address => its local path,
 *                    '' to leave the document to a browser
 *                    (pg_picture_tr_server_picture()); a still's alone
 * @return array error ('' | kind | motion | untranslated | a plan's
 *               error), plan, fit (1 when a text did not fit at the
 *               smallest size)
 */
function pg_picture_tr_server_plan($doc, $texts, $can, $until = 0.0, $code = null, $frames = false, $clips = null, $picture = null)
{
    $none = array('error' => 'kind', 'plan' => null, 'fit' => 0);

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/picture_translation.php');

    // A photo is drawn on its base by the save's steps: a browser's work.
    if (pg_picture_tr_doc_kind($doc) !== 'canvas') {
        return $none;
    }

    if ($frames && pg_picture_motion_held($doc, $clips !== null) !== '') {
        return array('error' => 'motion') + $none;
    }

    if (!$texts || pg_picture_tr_untranslated($texts)) {
        return array('error' => 'untranslated') + $none;
    }

    $put = pg_picture_tr_language_doc($doc, $texts, $code, $frames);

    if (!$put) {
        return $none;
    }

    $fitted = pg_picture_tr_language_fitted($put, function ($layer) use ($can) {
        return pg_picture_tr_server_layout($layer, $can);
    });

    if (!$fitted) {
        // The reason the whole document gives for the text it cannot lay out.
        $why = pg_image_draw_plan($put['doc'], $can)['error'];

        return array('error' => ($why !== '') ? $why : 'text') + $none;
    }

    $plan = $frames ? pg_image_draw_film($fitted['doc'], $can, $until, $clips) : pg_image_draw_plan($fitted['doc'], $can, $picture, $until);

    return array('error' => $plan['error'], 'plan' => $plan, 'fit' => $fitted['fit']);
}

/**
 * The local path of a picture layer's file, when the address names a
 * picture of this site every visitor may open: asked at each drawing, as a
 * folder is closed at any time. '' for any other, which leaves the document
 * to a browser: a closed file, one that is gone, an SVG, another site's
 * picture. Nothing is fetched from an address.
 *
 * @param string $src the layer's
 * @return string
 */
function pg_picture_tr_server_picture($src)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/picture_translation.php');

    $name = pg_picture_tr_url_name($src, defined('PATH') ? PATH : '/', pg_picture_tr_hosts());
    $id = ($name !== '') ? (int) db_value("SELECT id FROM files WHERE name = '" . e($name) . "' LIMIT 1") : 0;

    return (($id > 0) && pg_file_open_to_everyone($id)) ? (string) pg_file_local_copy($id) : '';
}

/**
 * One queue row drawn by the server and kept, when its file is a canvas
 * (an animation's go to pg_picture_tr_frames_row()) outside the Recycle
 * Bin and no ERP document, every text is translated and
 * the server draws the whole document. The words and the document are read
 * again before the picture is kept: a save or a translation meanwhile
 * leaves the row for the next run, as a browser's stale stamp does.
 *
 * @param array $row   the queue's row: file_id, language, name, folder
 * @param array $can   pg_image_draw_can()
 * @param float $until the time this drawing's budget ends
 * @param float $fonts the time the run's fetching of missing font files
 *                     ends (pg_image_font_fetch_doc()), 0 for none; a
 *                     fetch does not shorten the drawing's time
 * @return string '' when drawn, else why the row was left
 */
function pg_picture_tr_server_draw_row($row, $can, $until, $fonts = 0.0)
{
    $file_id = (int) $row['file_id'];
    $language = (string) $row['language'];

    if (pg_folder_binned((int) $row['folder']) || pg_files_include_erp_document(array($file_id))) {
        return 'folder';
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/picture_translation.php');

    $live = pg_picture_tr_live_doc($file_id, (string) $row['name']);

    if ($live && ($fonts > 0) && ($live['kind'] !== 'photo')) {
        $before = microtime(true);
        pg_image_font_fetch_doc($live['doc'], $fonts);
        $until += microtime(true) - $before;
    }

    if ($live && ($live['kind'] === 'animation')) {
        return pg_picture_tr_frames_row($row, $live, $can, $until);
    }

    if (!$live || ($live['kind'] !== 'canvas')) {
        return 'kind';
    }

    $texts = pg_picture_tr_language_texts($file_id, $language);
    $stamp = pg_picture_tr_stamp($file_id, $language, $live['hash'], $texts);
    $drawn = pg_picture_tr_server_plan($live['doc'], $texts, $can, $until, $language, false, null, 'pg_picture_tr_server_picture');

    if ($drawn['error'] !== '') {
        return $drawn['error'];
    }

    $plan = $drawn['plan'];
    $png = pg_image_draw_guarded(function () use ($plan, $until) {
        return pg_image_draw_paint($plan, $until);
    });
    $size = is_string($png) ? @getimagesizefromstring($png) : false;

    if (!$size || ($size[0] !== $plan['width']) || ($size[1] !== $plan['height']) || ($size[2] !== IMAGETYPE_PNG)) {
        return 'paint';
    }

    $path = FILE_DIRECTORY_PATH . '/picture-language.' . (function_exists('getmypid') ? getmypid() : uniqid()) . '.' . mt_rand() . '.tmp';

    if (@file_put_contents($path, $png) !== strlen($png)) {
        @unlink($path);

        return 'write';
    }

    // Made smaller where that keeps every pixel, as a browser's picture is.
    pg_process_image_file($path);

    $now = pg_picture_tr_live_doc($file_id, (string) $row['name']);

    if (!$now || !hash_equals($stamp, pg_picture_tr_stamp($file_id, $language, $now['hash'], pg_picture_tr_language_texts($file_id, $language)))) {
        @unlink($path);

        return 'changed';
    }

    $kept = pg_picture_tr_keep(array('id' => $file_id, 'name' => (string) $row['name'], 'folder' => (int) $row['folder']), $language,
        array('path' => $path, 'extension' => 'png'), $drawn['fit'], (string) $live['hash'], 0);

    @unlink($path);

    return ($kept[0]['status'] === 'success') ? '' : 'keep';
}

/**
 * The queue's rows of every folder drawn one after another inside a time
 * budget, with what it needs handed in. A query that finds nothing clears
 * the mark (when it is still the one read before it); a row starts only
 * while one drawing's time (pg_image_draw_limits()) is left; once a row is
 * drawn the queue's query is asked again, which clears the mark when
 * nothing is left. A row left to a panel keeps the mark.
 *
 * @param array         $languages the codes a picture is drawn in
 * @param float         $budget    seconds
 * @param callable      $query     SQL => rows, false when it failed
 * @param callable      $draw      (row, until) => '' when drawn, else why
 *                                 it was left
 * @param string|null   $path      the mark's file
 * @param callable|null $clock     => the time now in seconds
 * @param bool|string   $animations false leaves animations' rows out,
 *                                  'server' all but a video's, 'video'
 *                                  a video's too (pg_picture_tr_queue_sql()); a query
 *                                  that found nothing then keeps the mark,
 *                                  as an animation may still wait
 * @return array rows (found), drawn, left, stopped (the budget ended first)
 */
function pg_picture_tr_draw_due_with($languages, $budget, $query, $draw, $path = null, $clock = null, $animations = true)
{
    $clock = $clock ? $clock : function () {
        return microtime(true);
    };
    $summary = array('rows' => 0, 'drawn' => 0, 'left' => 0, 'stopped' => false);

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/picture_translation.php');

    $seen = pg_picture_tr_mark_token($path);
    $sql = pg_picture_tr_queue_sql($languages, 200, $animations);
    $rows = ($sql !== '') ? call_user_func($query, $sql) : array();

    if (!is_array($rows)) {
        return $summary;
    }

    if (!$rows) {
        if ($animations === true) {
            pg_picture_tr_mark_clear($seen, $path);
        }

        return $summary;
    }

    $summary['rows'] = count($rows);
    $one = pg_image_draw_limits()['seconds'];
    $end = call_user_func($clock) + $budget;

    foreach ($rows as $row) {
        $now = call_user_func($clock);

        if ($now + $one > $end) {
            $summary['stopped'] = true;
            break;
        }

        if (call_user_func($draw, $row, $now + $one) === '') {
            $summary['drawn']++;
        } else {
            $summary['left']++;
        }
    }

    if ($summary['drawn'] > 0) {
        pg_picture_tr_mark_check_with($languages, $query, $path);
    }

    return $summary;
}

/**
 * The scheduled job's draw: the waiting pictures this server draws whole,
 * inside a time budget, the font files they lack fetched first. Nothing is
 * read while the mark is clear, and nothing is drawn where the server draws
 * no shapes or no text.
 *
 * @param float $budget seconds
 * @return array rows, drawn, left, stopped
 */
function pg_picture_tr_draw_due($budget = 20)
{
    $none = array('rows' => 0, 'drawn' => 0, 'left' => 0, 'stopped' => false);

    pg_picture_load();

    if (!pg_picture_tr_marked()) {
        return $none;
    }

    $can = pg_image_draw_can();

    if (empty($can['shapes']) || empty($can['text']) || !pg_picture_tr_ready() || !pg_picture_tr_store_ready()) {
        return $none;
    }

    pg_tr_load();
    pg_picture_tr_frames_sweep();

    // A GIF, APNG or WebP animation is made here over several runs, an MP4
    // or WebM too where the host's ffmpeg makes one (includes/fn/ffmpeg.php);
    // elsewhere a video's rows are not read and wait for an open panel.
    $ffmpeg = pg_ffmpeg_can();
    $animations = (!empty($ffmpeg['mp4']) || !empty($ffmpeg['webm'])) ? 'video' : 'server';

    // Font files are fetched in a time beside the drawing's.
    $fonts = pg_image_font_until(20, $budget);

    return pg_picture_tr_draw_due_with(pg_picture_tr_languages(), $budget, 'db_items', function ($row, $until) use ($can, $fonts) {
        return pg_picture_tr_server_draw_row($row, $can, $until, $fonts);
    }, null, null, pg_file_versions_ready() ? $animations : true);
}
