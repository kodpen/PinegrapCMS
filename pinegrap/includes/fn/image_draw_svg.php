<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * How far an svg layer of a canvas document draws beyond its box: its
 * strokes, line ends, markers and filters. The server's painter
 * (image_draw.php) and the editor (svgReach(), svgFrame() of
 * pg_image_editor_model.js) work it out alike, so a saved picture shows the
 * layer whole whoever draws it.
 *
 * Loaded by image_draw.php, not by functions.php.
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
 * The numbers of a list attribute (viewBox, points, a transform's): the
 * twin of M.svgNumbers(). Pure.
 *
 * @param mixed $value
 * @return float[]
 */
function pg_image_draw_svg_numbers($value)
{
    preg_match_all('/[-+]?(?:[0-9]*\.[0-9]+|[0-9]+\.?)(?:e[-+]?[0-9]+)?/i', (string) $value, $found);

    return array_map('floatval', $found[0]);
}

/**
 * A length in user units, em of the font size, a percentage of whole; null
 * when it is none. Twin of svgUnits(). Pure.
 *
 * @return float|null
 */
function pg_image_draw_svg_units($value, $em, $whole)
{
    $units = array('' => 1, 'px' => 1, 'pt' => 4 / 3, 'pc' => 16, 'in' => 96, 'cm' => 96 / 2.54, 'mm' => 96 / 25.4,
        'em' => $em, 'rem' => 16, 'ex' => $em / 2, 'ch' => $em / 2, '%' => $whole / 100);

    return preg_match('/^\s*([-+]?(?:[0-9]*\.[0-9]+|[0-9]+\.?)(?:e[-+]?[0-9]+)?)\s*(px|pt|pc|in|cm|mm|em|rem|ex|ch|%)?\s*$/iD', (string) $value, $m)
        ? (float) $m[1] * $units[strtolower($m[2] ?? '')] : null;
}

/**
 * A transform attribute as a matrix: the twin of M.svgTransform(). Pure.
 *
 * @return float[] a, b, c, d, e, f
 */
function pg_image_draw_svg_transform($value)
{
    $m = array(1.0, 0.0, 0.0, 1.0, 0.0, 0.0);
    preg_match_all('/(matrix|translate|scale|rotate|skewX|skewY)\s*\(([^)]*)\)/', (string) $value, $steps, PREG_SET_ORDER);

    foreach ($steps as $step) {
        $n = pg_image_draw_svg_numbers($step[2]);
        $first = $n[0] ?? 0;
        $by = null;

        if ($step[1] === 'matrix') {
            $by = (count($n) === 6) ? $n : null;
        } elseif ($step[1] === 'translate') {
            $by = array(1, 0, 0, 1, $first, $n[1] ?? 0);
        } elseif ($step[1] === 'scale') {
            $by = array($n[0] ?? 1, 0, 0, $n[1] ?? ($n[0] ?? 1), 0, 0);
        } elseif ($step[1] === 'rotate') {
            $cos = cos(deg2rad($first));
            $sin = sin(deg2rad($first));
            $x = (count($n) >= 3) ? $n[1] : 0;
            $y = (count($n) >= 3) ? $n[2] : 0;
            $by = array($cos, $sin, -$sin, $cos, $x - $cos * $x + $sin * $y, $y - $sin * $x - $cos * $y);
        } elseif ($step[1] === 'skewX') {
            $by = array(1, 0, tan(deg2rad($first)), 1, 0, 0);
        } else {
            $by = array(1, tan(deg2rad($first)), 0, 1, 0, 0);
        }

        $m = $by ? pg_image_draw_svg_through($m, $by) : $m;
    }

    return $m;
}

/**
 * Matrix $a after $b (mul() of the editor). Pure.
 *
 * @return float[]
 */
function pg_image_draw_svg_through($a, $b)
{
    return array($a[0] * $b[0] + $a[2] * $b[1], $a[1] * $b[0] + $a[3] * $b[1], $a[0] * $b[2] + $a[2] * $b[3], $a[1] * $b[2] + $a[3] * $b[3],
        $a[0] * $b[4] + $a[2] * $b[5] + $a[4], $a[1] * $b[4] + $a[3] * $b[5] + $a[5]);
}

/**
 * A DOM node as array(name, attrs, kids, text), the tree svgTree() of the
 * editor reads. Pure.
 *
 * @param DOMNode $node
 * @return array
 */
function pg_image_draw_svg_tree($node)
{
    $out = array('name' => (string) $node->localName, 'attrs' => array(), 'kids' => array(), 'text' => '');

    foreach ($node->attributes as $attribute) {
        $out['attrs'][$attribute->nodeName] = $attribute->value;
    }

    foreach ($node->childNodes as $child) {
        if ($child instanceof DOMElement) {
            $out['kids'][] = pg_image_draw_svg_tree($child);
        } elseif (($child instanceof DOMText) && ($child->data !== '')) {
            $out['kids'][] = array('name' => '#text', 'attrs' => array(), 'kids' => array(), 'text' => $child->data);
        }
    }

    return $out;
}

/**
 * Style declarations as property => value. Pure.
 *
 * @return string[]
 */
function pg_image_draw_svg_style($text)
{
    $out = array();

    foreach (explode(';', (string) $text) as $declaration) {
        $parts = explode(':', $declaration, 2);
        $value = trim((string) preg_replace('/!\s*important/i', '', $parts[1] ?? '', 1));

        if (($value !== '') && ($parts[0] !== '')) {
            $out[strtolower(trim($parts[0]))] = $value;
        }
    }

    return $out;
}

/**
 * The rules of a style sheet by what the last part of each selector names
 * (svgRules() of the editor): what it hangs on is not checked, so a rule
 * may count where it does not apply, which only makes a picture larger.
 * Pure.
 *
 * @return array[] tag, id, classes, style
 */
function pg_image_draw_svg_rules($css)
{
    $out = array();
    preg_match_all('/([^{}]+)\{([^{}]*)\}/', (string) preg_replace('/\/\*.*?\*\//s', '', (string) $css), $rules, PREG_SET_ORDER);

    foreach ($rules as $rule) {
        $style = pg_image_draw_svg_style($rule[2]);

        foreach (explode(',', $rule[1]) as $selector) {
            $parts = preg_split('/[\s>+~]+/', trim($selector));
            $part = (string) end($parts);
            $plain = (string) preg_replace('/\[[^\]]*\]|::?[\w-]+(?:\([^)]*\))?/', '', $part);
            preg_match('/^(?:\*|[A-Za-z][\w-]*)?/', $plain, $name);
            $rest = substr($plain, strlen($name[0]));

            if (($part === '') || !preg_match('/^(?:[#.][\w-]+)*$/D', $rest)) {
                continue;
            }

            preg_match('/#([\w-]+)/', $rest, $id);
            preg_match_all('/\.([\w-]+)/', $rest, $classes);
            $out[] = array('tag' => ($name[0] === '*') ? '' : $name[0], 'id' => $id[1] ?? '', 'classes' => $classes[1], 'style' => $style);
        }
    }

    return $out;
}

/**
 * How far a marker's farthest corner lies from the point it stands on, on
 * a stroke of this width. Pure.
 *
 * @param array $attrs the marker's
 * @param float $width
 * @param float $whole what a percentage is of
 * @return float
 */
function pg_image_draw_svg_marker($attrs, $width, $whole)
{
    $mw = pg_image_draw_svg_units($attrs['markerWidth'] ?? '', 16, $whole) ?? 3.0;
    $mh = pg_image_draw_svg_units($attrs['markerHeight'] ?? '', 16, $whole) ?? 3.0;
    $b = pg_image_draw_svg_numbers($attrs['viewBox'] ?? '');
    $sx = $sy = 1.0;

    if ((count($b) !== 4) || ($b[2] <= 0) || ($b[3] <= 0)) {
        $b = array(0.0, 0.0, $mw, $mh);
    } else {
        $sx = $mw / $b[2];
        $sy = $mh / $b[3];

        if (strpos($attrs['preserveAspectRatio'] ?? '', 'none') === false) {
            $sx = $sy = min($sx, $sy);
        }
    }

    if (($sx <= 0) || ($sy <= 0)) {
        return 0.0;
    }

    // The viewport around the view box, however it is aligned in it.
    $rx = pg_image_draw_svg_numbers($attrs['refX'] ?? '')[0] ?? 0;
    $ry = pg_image_draw_svg_numbers($attrs['refY'] ?? '')[0] ?? 0;
    $ox = $mw / $sx - $b[2];
    $oy = $mh / $sy - $b[3];
    $dx = max(abs($b[0] - $ox - $rx), abs($b[0] + $b[2] + $ox - $rx)) * $sx;
    $dy = max(abs($b[1] - $oy - $ry), abs($b[1] + $b[3] + $oy - $ry)) * $sy;
    $overflow = $attrs['overflow'] ?? (pg_image_draw_svg_style($attrs['style'] ?? '')['overflow'] ?? '');

    // One that is not cut to its viewport may draw past it.
    return hypot($dx, $dy) * ((($attrs['markerUnits'] ?? '') === 'userSpaceOnUse') ? 1 : $width) * (preg_match('/visible|auto/', $overflow) ? 2 : 1);
}

/**
 * What a filter's primitives add to a drawing's reach, and whether one of
 * them paints where nothing was, so that it fills the filter's region.
 * Pure.
 *
 * @param array   $f pg_image_draw_svg_tree() of the filter
 * @param float[] $k a unit of its primitives, across and down
 * @return array x, y, fills
 */
function pg_image_draw_svg_filter($f, $k)
{
    $x = $y = 0.0;
    $fills = false;

    foreach ($f['kids'] as $p) {
        $q = $p['attrs'];
        $name = $p['name'];
        $blur = $by = array(0, 0);

        if (($name === 'feGaussianBlur') || ($name === 'feDropShadow')) {
            $s = pg_image_draw_svg_numbers($q['stdDeviation'] ?? '') ?: array(($name === 'feDropShadow') ? 2 : 0);
            $blur = array(3 * $s[0], 3 * ($s[1] ?? $s[0]));
        }

        if (($name === 'feOffset') || ($name === 'feDropShadow')) {
            $none = ($name === 'feDropShadow') ? 2 : 0;
            $by = array(abs(pg_image_draw_svg_numbers($q['dx'] ?? '')[0] ?? $none), abs(pg_image_draw_svg_numbers($q['dy'] ?? '')[0] ?? $none));
        } elseif (($name === 'feMorphology') && (($q['operator'] ?? '') === 'dilate')) {
            $s = pg_image_draw_svg_numbers($q['radius'] ?? '');
            $by = array($s[0] ?? 0, $s[1] ?? ($s[0] ?? 0));
        } elseif ($name === 'feDisplacementMap') {
            $s = abs(pg_image_draw_svg_numbers($q['scale'] ?? '')[0] ?? 0);
            $by = array($s, $s);
        } elseif ($name === 'feConvolveMatrix') {
            $s = pg_image_draw_svg_numbers($q['order'] ?? '') ?: array(3);
            $by = array($s[0], $s[1] ?? $s[0]);
        }

        $x += (max(0, $blur[0]) + max(0, $by[0])) * $k[0];
        $y += (max(0, $blur[1]) + max(0, $by[1])) * $k[1];
        $fills = $fills || in_array($name, array('feFlood', 'feTurbulence', 'feTile', 'feDiffuseLighting', 'feSpecularLighting'), true)
            || (($name === 'feColorMatrix') && ((pg_image_draw_svg_numbers($q['values'] ?? '')[19] ?? 0) > 0))
            || (($name === 'feComposite') && ((pg_image_draw_svg_numbers($q['k4'] ?? '')[0] ?? 0) > 0))
            || (($name === 'feComponentTransfer') && in_array('feFuncA', array_column($p['kids'], 'name'), true));
    }

    return array($x, $y, $fills);
}

/**
 * How far a drawing paints out of its geometry box vb, to each side, in
 * vb's units: the twin of M.svgReach(), with the same numbers. A stroke's
 * half with its square ends and pointed corners, markers, a filter's blur
 * and offset inside its region, letters wider or taller than their line; at
 * least what is painted, never less. Each element's reach is worked out
 * from the bottom up and taken through its transform. Pure.
 *
 * @param string  $markup
 * @param string  $defs the document's svgDefs
 * @param string  $id   the document's svgRootId
 * @param array   $vb   x, y, w, h
 * @param float[] $per  vb's units in one pixel of the board, across and down
 * @return float[] x, y
 */
function pg_image_draw_svg_reach($markup, $defs, $id, $vb, $per)
{
    $dom = new DOMDocument();
    $errors = libxml_use_internal_errors(true);
    $loaded = $dom->loadXML('<svg xmlns="http://www.w3.org/2000/svg" xmlns:xlink="http://www.w3.org/1999/xlink"><g>' . $defs . '</g><g>' . $markup . '</g></svg>', LIBXML_NONET);
    libxml_clear_errors();
    libxml_use_internal_errors($errors);

    if (!$loaded) {
        return array(0.0, 0.0);
    }

    $undrawn = array('#text', 'defs', 'style', 'title', 'desc', 'metadata', 'clipPath', 'mask', 'marker', 'symbol', 'pattern', 'filter', 'linearGradient', 'radialGradient');
    $names = array('stroke', 'stroke-width', 'stroke-linecap', 'stroke-linejoin', 'stroke-miterlimit', 'font-size', 'marker-start', 'marker-mid', 'marker-end');
    $sizes = array('xx-small' => 9, 'x-small' => 10, 'small' => 13, 'medium' => 16, 'large' => 18, 'x-large' => 24, 'xx-large' => 32, 'xxx-large' => 48);
    $whole = hypot($vb['w'], $vb['h']) / M_SQRT2;
    $by_id = array();
    $rules = array();
    $outer = array(0.0, 0.0);
    $left = 20000;

    $most = function ($a, $b) {
        return array(max($a[0], $b[0]), max($a[1], $b[1]));
    };
    $index = function ($n) use (&$index, &$by_id, &$rules) {
        if ((($n['attrs']['id'] ?? '') !== '') && !isset($by_id[$n['attrs']['id']])) {
            $by_id[$n['attrs']['id']] = $n;
        }

        if ($n['name'] === 'style') {
            $rules = array_merge($rules, pg_image_draw_svg_rules(implode('', array_column($n['kids'], 'text'))));
        }

        array_map($index, $n['kids']);
    };

    // Every value a property may have on n: its style attribute's, else
    // those of the rules that name it, else its attribute's.
    $values = function ($n, $name, $style) use (&$rules) {
        if (isset($style[$name])) {
            return array($style[$name]);
        }

        $out = array();
        $classes = preg_split('/\s+/', $n['attrs']['class'] ?? '');

        foreach ($rules as $r) {
            if (isset($r['style'][$name]) && (($r['tag'] === '') || ($r['tag'] === $n['name'])) && (($r['id'] === '') || ($r['id'] === ($n['attrs']['id'] ?? '')))
                && !array_diff($r['classes'], $classes)) {
                $out[] = $r['style'][$name];
            }
        }

        return ($out || !isset($n['attrs'][$name])) ? $out : array($n['attrs'][$name]);
    };

    // What n passes on: the properties its children take from it, its font
    // size as a number.
    $passed = function ($n, $from) use ($values, $names, $sizes) {
        $style = pg_image_draw_svg_style($n['attrs']['style'] ?? '');
        $out = array();

        foreach ($names as $name) {
            $out[$name] = array_values(array_diff($values($n, $name, $style), array('inherit'))) ?: $from[$name];
        }

        $em = 0.0;

        foreach ($out['font-size'] as $v) {
            $em = max($em, $sizes[$v] ?? (pg_image_draw_svg_units($v, $from['em'], $from['em']) ?? $from['em']));
        }

        // A size in em or % is taken once, not again by each child.
        $out['em'] = $out['font-size'] ? $em : $from['em'];
        $out['font-size'] = $out['font-size'] ? array(sprintf('%.9F', $out['em'])) : array();

        return $out;
    };
    $largest = function ($list, $none, $em) use ($whole) {
        $out = array();

        foreach ($list as $v) {
            $u = pg_image_draw_svg_units($v, $em, $whole);
            $out[] = ($u === null) ? $none : max(0, $u);
        }

        return $out ? max($out) : $none;
    };

    // The letters of the longest line under a text: a tspan with an x
    // starts another.
    $letters = function ($n, &$run, &$top) use (&$letters) {
        foreach ($n['kids'] as $k) {
            if ($k['name'] === '#text') {
                $run += mb_strlen((string) preg_replace('/\s+/u', ' ', $k['text']), 'UTF-8');
                $top = max($top, $run);
                continue;
            }

            $run = isset($k['attrs']['x']) ? 0 : $run;
            $letters($k, $run, $top);
        }
    };
    // The largest font size in a text.
    $tallest = function ($n, $own) use (&$tallest, $passed) {
        $em = $own['em'];

        foreach ($n['kids'] as $k) {
            $em = ($k['name'] === '#text') ? $em : max($em, $tallest($k, $passed($k, $own)));
        }

        return $em;
    };

    // How far an element's own stroke and markers stand out of it.
    $painted = function ($n, $from, $style) use (&$outer, &$by_id, $most, $values, $largest, $per, $whole) {
        $out = array(0.0, 0.0);
        $width = $largest($from['stroke-width'], 1, $from['em']);

        if (($width > 0) && preg_grep('/^\s*(none|transparent)\s*$/i', $from['stroke'], PREG_GREP_INVERT)) {
            $half = $width / 2;
            $grow = (in_array('square', $from['stroke-linecap'], true) && ($n['name'] !== 'rect')) ? M_SQRT2 : 1;

            if (in_array($n['name'], array('path', 'polyline', 'polygon', 'text', 'tspan'), true)
                && (!$from['stroke-linejoin'] || preg_grep('/^(round|bevel)$/', $from['stroke-linejoin'], PREG_GREP_INVERT))) {
                $grow = max($grow, $largest($from['stroke-miterlimit'], 4, $from['em']));
            }

            if (in_array('non-scaling-stroke', $values($n, 'vector-effect', $style), true)) {
                $outer = $most($outer, array($half * $grow * $per[0], $half * $grow * $per[1]));
            } else {
                $out = array($half * $grow, $half * $grow);
            }
        }

        if (in_array($n['name'], array('path', 'line', 'polyline', 'polygon'), true)) {
            preg_match_all('/url\(\s*["\']?#([^"\')\s]+)/', implode(' ', array_merge($from['marker-start'], $from['marker-mid'], $from['marker-end'])), $urls);

            foreach ($urls[1] as $url) {
                $r = isset($by_id[$url]) ? pg_image_draw_svg_marker($by_id[$url]['attrs'], $width, $whole) : 0.0;
                $out = $most($out, array($r, $r));
            }
        }

        return $out;
    };

    // The reach after the filter f, on an element no larger than ext; its
    // region cuts it.
    $filtered = function ($f, $reach, $ext, $m) use (&$outer, $most, $vb) {
        $a = $f['attrs'];
        $add = pg_image_draw_svg_filter($f, (($a['primitiveUnits'] ?? '') === 'objectBoundingBox') ? $ext : array(1, 1));

        if (($a['filterUnits'] ?? '') === 'userSpaceOnUse') {
            // The region's place is known only on the whole drawing.
            if ($add[2] && !empty($a['width']) && !empty($a['height'])) {
                $r = array();

                foreach (array('x', 'y', 'width', 'height') as $i => $key) {
                    $r[] = pg_image_draw_svg_units($a[$key] ?? '-10%', 16, ($i % 2) ? $vb['h'] : $vb['w']) ?? 0;
                }

                foreach (array(array(0, 0), array(1, 0), array(0, 1), array(1, 1)) as $c) {
                    $at = pg_image_draw_svg_through($m, array(1, 0, 0, 1, $r[0] + $c[0] * $r[2], $r[1] + $c[1] * $r[3]));
                    $outer = $most($outer, array(max($vb['x'] - $at[4], $at[4] - $vb['x'] - $vb['w']), max($vb['y'] - $at[5], $at[5] - $vb['y'] - $vb['h'])));
                }
            }

            return array($reach[0] + $add[0], $reach[1] + $add[1]);
        }

        $region = array();

        foreach (array('x' => -0.1, 'y' => -0.1, 'width' => 1.2, 'height' => 1.2) as $key => $none) {
            $n = pg_image_draw_svg_numbers($a[$key] ?? '');
            $region[] = $n ? $n[0] / ((strpos($a[$key], '%') !== false) ? 100 : 1) : $none;
        }

        $limit = array(max(-$region[0], $region[0] + $region[2] - 1, 0) * $ext[0], max(-$region[1], $region[1] + $region[3] - 1, 0) * $ext[1]);

        return $add[2] ? $limit : array(min($reach[0] + $add[0], $limit[0]), min($reach[1] + $add[1], $limit[1]));
    };

    // n's reach in its parent's units; ext the size of vb there, m the
    // matrix from there to vb.
    $walk = function ($n, $from, $ext, $m, $depth) use (&$walk, &$left, &$by_id, $undrawn, $most, $values, $passed, $painted, $filtered, &$letters, &$tallest, $vb) {
        if (in_array($n['name'], $undrawn, true) || ($depth > 40) || (--$left < 0)) {
            return array(0.0, 0.0);
        }

        $a = $n['attrs'];
        $t = pg_image_draw_svg_transform($a['transform'] ?? '');
        $det = abs($t[0] * $t[3] - $t[1] * $t[2]);
        $out = array(0.0, 0.0);

        if ($det < 1e-12) {
            return $out;
        }

        $style = pg_image_draw_svg_style($a['style'] ?? '');
        $own = $passed($n, $from);
        $ext = array((abs($t[3]) * $ext[0] + abs($t[2]) * $ext[1]) / $det, (abs($t[1]) * $ext[0] + abs($t[0]) * $ext[1]) / $det);
        $m = pg_image_draw_svg_through($m, $t);

        if (in_array($n['name'], array('path', 'line', 'polyline', 'polygon', 'rect', 'circle', 'ellipse', 'text', 'tspan', 'textPath'), true)) {
            $out = $painted($n, $own, $style);
        }

        if ($n['name'] === 'use') {
            $to = $by_id[trim((string) preg_replace('/^\s*#/', '', $a['href'] ?? ($a['xlink:href'] ?? '')))] ?? null;

            if ($to) {
                $symbol = ($to['name'] === 'symbol');
                $b = pg_image_draw_svg_numbers($to['attrs']['viewBox'] ?? '');
                $k = array(1.0, 1.0);

                if ($symbol && (count($b) === 4) && ($b[2] > 0) && ($b[3] > 0)) {
                    foreach (array('width' => 'w', 'height' => 'h') as $key => $side) {
                        $size = pg_image_draw_svg_units($a[$key] ?? ($to['attrs'][$key] ?? '100%'), $own['em'], $vb[$side]) ?? 0;
                        $k[($side === 'w') ? 0 : 1] = max(1e-6, $size / $b[($side === 'w') ? 2 : 3]);
                    }

                    $fit = $to['attrs']['preserveAspectRatio'] ?? '';

                    if (strpos($fit, 'none') === false) {
                        $one = (strpos($fit, 'slice') !== false) ? max($k) : min($k);
                        $k = array($one, $one);
                    }
                }

                $at = pg_image_draw_svg_through($m, array($k[0], 0, 0, $k[1], pg_image_draw_svg_units($a['x'] ?? 0, $own['em'], $vb['w']) ?? 0, pg_image_draw_svg_units($a['y'] ?? 0, $own['em'], $vb['h']) ?? 0));

                foreach ($symbol ? $to['kids'] : array($to) as $c) {
                    $r = $walk($c, $symbol ? $passed($to, $own) : $own, array($ext[0] / $k[0], $ext[1] / $k[1]), $at, $depth + 1);
                    $out = $most($out, array($r[0] * $k[0], $r[1] * $k[1]));
                }
            }
        } else {
            foreach ($n['kids'] as $c) {
                $out = $most($out, $walk($c, $own, $ext, $m, $depth + 1));
            }
        }

        if ($n['name'] === 'text') {
            $run = $top = 0;
            $letters($n, $run, $top);
            $em = $tallest($n, $own);

            // A line's box may be a guess from its letters: half a size
            // each, on either side.
            $out = array($out[0] + $em * (1 + $top) / 2, $out[1] + $em / 2);
        }

        $filters = $values($n, 'filter', $style);
        $before = $out;

        foreach ($filters as $v) {
            $now = $before;
            preg_match_all('/url\(\s*["\']?#?([^"\')\s]*)[^)]*\)|(blur|drop-shadow)\(((?:[^()]|\([^()]*\))*)\)/i', $v, $steps, PREG_SET_ORDER);

            foreach ($steps as $f) {
                if (($f[2] ?? '') === '') {
                    $to = $by_id[$f[1]] ?? null;
                    $now = ($to && ($to['name'] === 'filter')) ? $filtered($to, $now, $ext, $m) : $now;
                    continue;
                }

                $s = array();

                foreach (preg_split('/\s+/', trim((string) preg_replace('/[a-z-]+\([^()]*\)|#[0-9a-f]+/i', ' ', $f[3]))) as $u) {
                    $u = pg_image_draw_svg_units($u, $own['em'], 0);

                    if ($u !== null) {
                        $s[] = $u;
                    }
                }

                $s = (strtolower($f[2]) === 'blur') ? array(0, 0, $s[0] ?? 0) : $s;
                $now = array($now[0] + abs($s[0] ?? 0) + 3 * ($s[2] ?? 0), $now[1] + abs($s[1] ?? 0) + 3 * ($s[2] ?? 0));
            }

            // The largest of the filters a rule may give; the only one may
            // also cut.
            $out = (count($filters) > 1) ? $most($out, $now) : $now;
        }

        return array(abs($t[0]) * $out[0] + abs($t[2]) * $out[1], abs($t[1]) * $out[0] + abs($t[3]) * $out[1]);
    };

    $tree = pg_image_draw_svg_tree($dom->documentElement);
    $index($tree);
    $from = $passed(array('name' => 'svg', 'attrs' => ($id !== '') ? array('id' => $id) : array()), array('em' => 16.0) + array_fill_keys($names, array()));
    $out = array(0.0, 0.0);

    foreach ($tree['kids'][1]['kids'] as $n) {
        $out = $most($out, $walk($n, $from, array($vb['w'], $vb['h']), array(1.0, 0.0, 0.0, 1.0, 0.0, 0.0), 0));
    }

    $out = $most($out, $outer);

    return array(is_finite($out[0]) ? min($out[0], 1e6) : 0.0, is_finite($out[1]) ? min($out[1], 1e6) : 0.0);
}

/**
 * An svg layer as it is painted: its box and its view box grown alike to
 * all sides by what it paints out of them, so its matrix stays the same
 * (M.svgFrame() of the editor). One imported whole ends at its frame, as a
 * browser ends an SVG file. A layer of another kind is given back as it
 * is. Pure.
 *
 * @param array  $l    markup, vb, x, y, w, h, imported
 * @param string $defs the document's svgDefs
 * @param string $root the document's svgRootId
 * @return array $l with the box and vb it is painted in
 */
function pg_image_draw_svg_frame($l, $defs, $root)
{
    if (!is_string($l['markup'] ?? null) || !is_array($l['vb'] ?? null) || !empty($l['imported'])) {
        return $l;
    }

    $vb = $l['vb'];

    foreach (array($l['w'] ?? 0, $l['h'] ?? 0, $l['x'] ?? null, $l['y'] ?? null, $vb['w'] ?? 0, $vb['h'] ?? 0, $vb['x'] ?? null, $vb['y'] ?? null) as $i => $n) {
        if (!is_numeric($n) || ((($i % 4) < 2) && ($n <= 0))) {
            return $l;
        }
    }

    $r = pg_image_draw_svg_reach($l['markup'], $defs, $root, $vb, array($vb['w'] / $l['w'], $vb['h'] / $l['h']));
    $gx = $r[0] * $l['w'] / $vb['w'];
    $gy = $r[1] * $l['h'] / $vb['h'];
    $l['vb'] = array('x' => $vb['x'] - $r[0], 'y' => $vb['y'] - $r[1], 'w' => $vb['w'] + 2 * $r[0], 'h' => $vb['h'] + 2 * $r[1]);

    return array('x' => $l['x'] - $gx, 'y' => $l['y'] - $gy, 'w' => $l['w'] + 2 * $gx, 'h' => $l['h'] + 2 * $gy) + $l;
}
