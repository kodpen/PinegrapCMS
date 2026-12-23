<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The pair kerning of a font file, for the words the server draws on a
 * canvas (pg_image_draw_text_layout() in includes/fn/image_draw.php): how
 * much closer, or further, a letter stands after another than the first
 * one's own width says, as the browser the editor runs in places it.
 *
 * Read are the pair adjustments (lookup type 2 in both formats, also behind
 * extension lookups) the kern feature of the font's GPOS table names for
 * the letters' script; the old kern table only of a font without such a
 * feature. A lookup takes the first subtable that holds the pair, the
 * lookups add up.
 *
 * A font file may be cut or made to harm: no offset or count is followed
 * out of its table, searches halve their range, and a face has a limited
 * amount of work. What cannot be read counts as no kerning.
 *
 * Loaded where it is used, after image_draw.php, whose reader has the
 * file's bytes.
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
 * How much of a font is looked at. Pure.
 *
 * @return int[] table (bytes of its GPOS or kern table), lookups and
 *               subtables (of one script), tries (subtables asked for all
 *               the pairs of one face in a request), faces (kept)
 */
function pg_image_font_pair_limits()
{
    return array('table' => 2 * 1024 * 1024, 'lookups' => 64, 'subtables' => 512, 'tries' => 50000, 'faces' => 8);
}

/**
 * The kerning between two letters of a face, as a share of the font size:
 * negative draws the second one closer. 0 for a pair without one and for a
 * font that cannot be read. The face's tables and the pairs asked are kept
 * for the request.
 *
 * @param string $path  the font file, as pg_image_draw_font_file() gives it
 * @param string $left  one character
 * @param string $right the character after it
 * @return float
 */
function pg_image_font_pair($path, $left, $right)
{
    static $faces = array();

    if (!isset($faces[$path])) {
        if (count($faces) >= pg_image_font_pair_limits()['faces']) {
            $faces = array();
        }

        $font = pg_image_draw_font_read($path);
        $faces[$path] = array('face' => $font ? pg_image_font_pair_face($font) : null, 'pairs' => array());
    }

    if (!$faces[$path]['face']) {
        return 0.0;
    }

    $key = $left . $right;

    if (!isset($faces[$path]['pairs'][$key])) {
        $faces[$path]['pairs'][$key] = pg_image_font_pair_value($faces[$path]['face'], $left, $right);
    }

    return $faces[$path]['pairs'][$key];
}

/**
 * What the pairs of a font are looked up in. Pure.
 *
 * @param array $font pg_image_draw_font_read(): bytes, map, upem
 * @return array|null upem, map (the character map's bytes), table (the GPOS
 *                    or kern table's bytes), scripts (GPOS: script tag =>
 *                    its lookups, each a list of subtable offsets), old (the
 *                    kern table's subtables: [offset of the pairs, count]),
 *                    tries (left); null without kerning
 */
function pg_image_font_pair_face($font)
{
    $bytes = $font['bytes'];
    $limits = pg_image_font_pair_limits();
    $tables = array();

    for ($i = 0, $count = min(64, pg_image_draw_u16($bytes, 4)); $i < $count; $i++) {
        $at = pg_image_draw_u32($bytes, 12 + 16 * $i + 8);
        $size = pg_image_draw_u32($bytes, 12 + 16 * $i + 12);

        // A table that does not lie whole in the file is not read.
        if (($size > 0) && ($size <= $limits['table']) && ($at + $size <= strlen($bytes))) {
            $tables[substr($bytes, 12 + 16 * $i, 4)] = array($at, $size);
        }
    }

    // Format 4 has at most 64 KB and what its last offsets reach.
    $face = array('upem' => $font['upem'], 'map' => substr($bytes, $font['map'], 131072), 'table' => '', 'scripts' => array(), 'old' => array(), 'tries' => $limits['tries']);

    if (isset($tables['GPOS'])) {
        $face['table'] = substr($bytes, $tables['GPOS'][0], $tables['GPOS'][1]);
        $face['scripts'] = pg_image_font_pair_scripts($face['table']);
    }

    if (!$face['scripts'] && isset($tables['kern'])) {
        $face['table'] = substr($bytes, $tables['kern'][0], $tables['kern'][1]);
        $face['old'] = pg_image_font_pair_old($face['table']);
    }

    return ($face['scripts'] || $face['old']) ? $face : null;
}

/**
 * The pair lookups the kern feature of a GPOS table has for each script the
 * renderer writes in, in the table's order. Pure.
 *
 * @param string $table
 * @return array 'latn', 'grek', 'cyrl' => int[][] each lookup's subtables,
 *               by their offset in the table; a script without the feature
 *               has no entry
 */
function pg_image_font_pair_scripts($table)
{
    $limits = pg_image_font_pair_limits();
    $list = pg_image_draw_u16($table, 4);
    $features = pg_image_draw_u16($table, 6);
    $looks = pg_image_draw_u16($table, 8);

    if ((pg_image_draw_u16($table, 0) !== 1) || !$list || !$features || !$looks) {
        return array();
    }

    $tags = array();

    for ($i = 0, $count = min(256, pg_image_draw_u16($table, $list)); $i < $count; $i++) {
        $tags[substr($table, $list + 2 + 6 * $i, 4)] = $list + pg_image_draw_u16($table, $list + 2 + 6 * $i + 4);
    }

    $featured = pg_image_draw_u16($table, $features);
    $looked = pg_image_draw_u16($table, $looks);
    $read = array();
    $scripts = array();

    foreach (array('latn', 'grek', 'cyrl') as $script) {
        // The order a browser falls back in for a script the font lacks.
        $at = $tags[$script] ?? $tags['DFLT'] ?? $tags['dflt'] ?? $tags['latn'] ?? 0;
        $language = $at ? pg_image_draw_u16($table, $at) : 0;

        if (!$language) {
            continue;
        }

        if (!isset($read[$at])) {
            $language += $at;
            $used = array();

            for ($i = 0, $count = min(512, pg_image_draw_u16($table, $language + 4)); $i < $count; $i++) {
                $feature = pg_image_draw_u16($table, $language + 6 + 2 * $i);

                if (($feature >= $featured) || (substr($table, $features + 2 + 6 * $feature, 4) !== 'kern')) {
                    continue;
                }

                $feature = $features + pg_image_draw_u16($table, $features + 2 + 6 * $feature + 4);

                for ($j = 0, $n = min($limits['lookups'], pg_image_draw_u16($table, $feature + 2)); $j < $n; $j++) {
                    $lookup = pg_image_draw_u16($table, $feature + 4 + 2 * $j);

                    if (($lookup < $looked) && (count($used) < $limits['lookups'])) {
                        $used[$lookup] = true;
                    }
                }
            }

            ksort($used);
            $read[$at] = array();
            $left = $limits['subtables'];

            foreach (array_keys($used) as $lookup) {
                $lookup = $looks + pg_image_draw_u16($table, $looks + 2 + 2 * $lookup);
                $type = pg_image_draw_u16($table, $lookup);
                $subtables = array();

                for ($i = 0, $count = min($left, pg_image_draw_u16($table, $lookup + 4)); $i < $count; $i++, $left--) {
                    $sub = $lookup + pg_image_draw_u16($table, $lookup + 6 + 2 * $i);

                    // An extension lookup says the type and the place of
                    // the real subtable.
                    if (($type === 9) && (pg_image_draw_u16($table, $sub + 2) === 2)) {
                        $sub += pg_image_draw_u32($table, $sub + 4);
                    } elseif ($type !== 2) {
                        continue;
                    }

                    if ($sub + 10 <= strlen($table)) {
                        $subtables[] = $sub;
                    }
                }

                if ($subtables) {
                    $read[$at][] = $subtables;
                }
            }
        }

        if ($read[$at]) {
            $scripts[$script] = $read[$at];
        }
    }

    return $scripts;
}

/**
 * The horizontal pair lists (format 0) of an old kern table. Pure.
 *
 * @param string $table
 * @return int[][] [offset of the first pair, their number] each
 */
function pg_image_font_pair_old($table)
{
    $lists = array();
    $at = 4;

    for ($i = 0, $count = (pg_image_draw_u16($table, 0) === 0) ? min(16, pg_image_draw_u16($table, 2)) : 0; $i < $count; $i++) {
        $coverage = pg_image_draw_u16($table, $at + 4);
        $pairs = pg_image_draw_u16($table, $at + 6);
        $size = pg_image_draw_u16($table, $at + 2);

        // Format 0, along the line, neither minimum values nor across it.
        // The count is held against the table: a long list overflows the
        // subtable's 16 bit length.
        if ((($coverage >> 8) === 0) && (($coverage & 7) === 1) && $pairs && ($at + 14 + 6 * $pairs <= strlen($table))) {
            $lists[] = array($at + 14, $pairs);
        }

        if ($size < 6) {
            break;
        }

        $at += $size;
    }

    return $lists;
}

/**
 * The kerning between two letters, looked up in a face's tables. Pure but
 * for the tries it takes off the face.
 *
 * @param array  $face pg_image_font_pair_face()
 * @param string $left
 * @param string $right
 * @return float a share of the font size
 */
function pg_image_font_pair_value(&$face, $left, $right)
{
    $script = pg_image_font_pair_script($left, $right);
    $a = pg_image_font_pair_glyph($face['map'], $left);
    $b = pg_image_font_pair_glyph($face['map'], $right);
    $value = 0;

    if (!$a || !$b || ($script === '')) {
        return 0.0;
    }

    foreach ($face['scripts'][$script] ?? array() as $lookup) {
        foreach ($lookup as $sub) {
            if (--$face['tries'] < 0) {
                return 0.0;
            }

            $moved = pg_image_font_pair_subtable($face['table'], $sub, $a, $b);

            if ($moved !== null) {
                $value += $moved;
                break;
            }
        }
    }

    foreach ($face['old'] as $list) {
        if (--$face['tries'] < 0) {
            return 0.0;
        }

        $at = pg_image_font_pair_find($face['table'], $list[0], $list[1], 6, ($a << 16) | $b, 4);
        $value += ($at < 0) ? 0 : pg_image_font_pair_signed($face['table'], $list[0] + 6 * $at + 4);
    }

    // No font asks for more than its own size; a broken one may.
    return (float) max(-1, min(1, $value / $face['upem']));
}

/**
 * The script two neighbours are shaped in: a sign or a digit takes that of
 * the letter beside it. Pure.
 *
 * @param string $left
 * @param string $right
 * @return string 'latn', 'grek' or 'cyrl'; '' for letters of two scripts,
 *                which a browser shapes apart, and beside a space, where it
 *                parts words
 */
function pg_image_font_pair_script($left, $right)
{
    $found = array();

    foreach (array($left, $right) as $letter) {
        if (preg_match('/^\s$/u', $letter)) {
            return '';
        }

        foreach (array('latn' => 'Latin', 'grek' => 'Greek', 'cyrl' => 'Cyrillic') as $tag => $name) {
            if (preg_match('/^\p{' . $name . '}$/u', $letter)) {
                $found[$tag] = true;
            }
        }
    }

    return (count($found) > 1) ? '' : (string) (array_keys($found)[0] ?? 'latn');
}

/**
 * The glyph a format 4 character map gives a letter; 0 for none. Pure.
 *
 * @param string $map
 * @param string $letter
 * @return int
 */
function pg_image_font_pair_glyph($map, $letter)
{
    // mb_ord() is PHP 7.2's.
    $code = unpack('N', str_pad((string) mb_convert_encoding($letter, 'UCS-4BE', 'UTF-8'), 4, "\0", STR_PAD_LEFT))[1];
    $segments = pg_image_draw_u16($map, 6) >> 1;
    $low = 0;
    $high = $segments;

    if (($code > 0xFFFF) || (16 + 8 * $segments > strlen($map))) {
        return 0;
    }

    // The first segment that ends at the letter or after it.
    while ($low < $high) {
        $middle = ($low + $high) >> 1;

        if (pg_image_draw_u16($map, 14 + 2 * $middle) < $code) {
            $low = $middle + 1;
        } else {
            $high = $middle;
        }
    }

    $starts = 16 + 2 * $segments;
    $start = pg_image_draw_u16($map, $starts + 2 * $low);

    if (($low >= $segments) || ($code < $start)) {
        return 0;
    }

    $delta = pg_image_draw_u16($map, $starts + 2 * $segments + 2 * $low);
    $offsets = $starts + 4 * $segments + 2 * $low;
    $offset = pg_image_draw_u16($map, $offsets);

    if (!$offset) {
        return ($code + $delta) & 0xFFFF;
    }

    $glyph = pg_image_draw_u16($map, $offsets + $offset + 2 * ($code - $start));

    return $glyph ? (($glyph + $delta) & 0xFFFF) : 0;
}

/**
 * What one pair subtable moves the letter after glyph a by, when b follows
 * it. Pure.
 *
 * @param string $table the GPOS table
 * @param int    $sub   the subtable's offset
 * @param int    $a
 * @param int    $b
 * @return int|null font units; null when the subtable does not hold the pair
 */
function pg_image_font_pair_subtable($table, $sub, $a, $b)
{
    $format = pg_image_draw_u16($table, $sub);
    $covered = pg_image_font_pair_covered($table, $sub + pg_image_draw_u16($table, $sub + 2), $a);

    if ($covered < 0) {
        return null;
    }

    // A value record holds a number for each bit of its format: the
    // placements (1, 2) before the advance (4).
    $first = pg_image_draw_u16($table, $sub + 4);
    $bits = function ($mask) {
        return substr_count(decbin($mask), '1');
    };
    $size = 2 * ($bits($first) + $bits(pg_image_draw_u16($table, $sub + 6)));
    $advance = ($first & 4) ? 2 * $bits($first & 3) : -1;

    if ($format === 1) {
        if ($covered >= pg_image_draw_u16($table, $sub + 8)) {
            return null;
        }

        $set = $sub + pg_image_draw_u16($table, $sub + 10 + 2 * $covered);
        $count = pg_image_draw_u16($table, $set);

        if ($set + 2 + $count * (2 + $size) > strlen($table)) {
            return null;
        }

        $at = pg_image_font_pair_find($table, $set + 2, $count, 2 + $size, $b, 2);

        return ($at < 0) ? null : (($advance < 0) ? 0 : pg_image_font_pair_signed($table, $set + 2 + $at * (2 + $size) + 2 + $advance));
    }

    if ($format === 2) {
        $lefts = pg_image_draw_u16($table, $sub + 12);
        $rights = pg_image_draw_u16($table, $sub + 14);
        $left = pg_image_font_pair_class($table, $sub + pg_image_draw_u16($table, $sub + 8), $a);
        $right = pg_image_font_pair_class($table, $sub + pg_image_draw_u16($table, $sub + 10), $b);

        if (($left >= $lefts) || ($right >= $rights) || ($sub + 16 + $lefts * $rights * $size > strlen($table))) {
            return null;
        }

        return ($advance < 0) ? 0 : pg_image_font_pair_signed($table, $sub + 16 + ($left * $rights + $right) * $size + $advance);
    }

    return null;
}

/**
 * A glyph's place in a coverage table; -1 when it is not in it. Pure.
 *
 * @param string $table
 * @param int    $at
 * @param int    $glyph
 * @return int
 */
function pg_image_font_pair_covered($table, $at, $glyph)
{
    $format = pg_image_draw_u16($table, $at);
    $count = pg_image_draw_u16($table, $at + 2);

    if (($format === 1) && ($at + 4 + 2 * $count <= strlen($table))) {
        return pg_image_font_pair_find($table, $at + 4, $count, 2, $glyph, 2);
    }

    if (($format === 2) && ($at + 4 + 6 * $count <= strlen($table))) {
        $range = pg_image_font_pair_range($table, $at + 4, $count, $glyph);

        return ($range < 0) ? -1 : pg_image_draw_u16($table, $range + 4) + $glyph - pg_image_draw_u16($table, $range);
    }

    return -1;
}

/**
 * A glyph's class in a class table, 0 when it names none. Pure.
 *
 * @param string $table
 * @param int    $at
 * @param int    $glyph
 * @return int
 */
function pg_image_font_pair_class($table, $at, $glyph)
{
    $format = pg_image_draw_u16($table, $at);

    if ($format === 1) {
        $i = $glyph - pg_image_draw_u16($table, $at + 2);

        return (($i >= 0) && ($i < pg_image_draw_u16($table, $at + 4))) ? pg_image_draw_u16($table, $at + 6 + 2 * $i) : 0;
    }

    $count = pg_image_draw_u16($table, $at + 2);
    $range = (($format === 2) && ($at + 4 + 6 * $count <= strlen($table))) ? pg_image_font_pair_range($table, $at + 4, $count, $glyph) : -1;

    return ($range < 0) ? 0 : pg_image_draw_u16($table, $range + 4);
}

/**
 * The record a number starts in a sorted list. Pure.
 *
 * @param string $table
 * @param int    $at    the first record
 * @param int    $count
 * @param int    $step  a record's bytes
 * @param int    $value
 * @param int    $width the number's bytes, 2 or 4
 * @return int its place, -1 when the list lacks it
 */
function pg_image_font_pair_find($table, $at, $count, $step, $value, $width)
{
    $low = 0;
    $high = $count - 1;

    while ($low <= $high) {
        $middle = ($low + $high) >> 1;
        $found = ($width === 4) ? pg_image_draw_u32($table, $at + $middle * $step) : pg_image_draw_u16($table, $at + $middle * $step);

        if ($found === $value) {
            return $middle;
        }

        if ($found < $value) {
            $low = $middle + 1;
        } else {
            $high = $middle - 1;
        }
    }

    return -1;
}

/**
 * The offset of the range (first glyph, last glyph, a number) of a sorted
 * list that holds a glyph; -1 for none. Pure.
 *
 * @param string $table
 * @param int    $at
 * @param int    $count
 * @param int    $glyph
 * @return int
 */
function pg_image_font_pair_range($table, $at, $count, $glyph)
{
    $low = 0;
    $high = $count - 1;

    while ($low <= $high) {
        $middle = ($low + $high) >> 1;
        $range = $at + 6 * $middle;

        if ($glyph < pg_image_draw_u16($table, $range)) {
            $high = $middle - 1;
        } elseif ($glyph > pg_image_draw_u16($table, $range + 2)) {
            $low = $middle + 1;
        } else {
            return $range;
        }
    }

    return -1;
}

/**
 * A signed 16 bit number of a table; 0 outside it. Pure.
 *
 * @param string $table
 * @param int    $at
 * @return int
 */
function pg_image_font_pair_signed($table, $at)
{
    $value = pg_image_draw_u16($table, $at);

    return ($value >= 32768) ? $value - 65536 : $value;
}
