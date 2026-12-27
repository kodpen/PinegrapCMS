<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * An agent's SVG with its words apart (layers "words"): the art stays the
 * one imported layer canvas_svg.php makes, while its texts and the site's
 * pictures, at any depth, become text and picture layers
 * (canvas_split_parts.php). The art is cut only where something drawn after
 * a text covers that text; every piece is an imported layer as large as the
 * board, with its own definitions. What cannot be a layer stays in the art
 * and is named with a reason. Rules and reasons:
 * docs/memory/workspace/agent-canvas-words-apart.md.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/canvas_split.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/canvas_look_fields.php');

/**
 * The most pieces the art is cut into: each repeats the definitions it uses.
 *
 * @return int
 */
function ws_canvas_words_max_art()
{
    return 8;
}

/**
 * Properties an element takes from the group around it.
 *
 * @return string[]
 */
function ws_canvas_words_inherited()
{
    return array(
        'fill', 'fill-opacity', 'stroke', 'stroke-width', 'stroke-opacity', 'stroke-dasharray', 'color', 'visibility',
        'paint-order', 'font-family', 'font-size', 'font-weight', 'font-style', 'font-variant', 'font-stretch',
        'letter-spacing', 'word-spacing', 'text-anchor', 'writing-mode', 'direction', 'white-space',
    );
}

// ---------------------------------------------------------------------------
// The look of an element: attributes, style rules, style attribute
// ---------------------------------------------------------------------------

/**
 * The plain rules of a sanitized drawing's style sheets, one entry a
 * selector: its compounds from left to right, its rank (ids, classes,
 * elements) and its declarations. Pure but for parsing.
 *
 * @param DOMElement $root
 * @return array list of parts, rank, set
 */
function ws_canvas_words_rules($root)
{
    $rules = array();

    foreach ($root->getElementsByTagName('style') as $sheet) {
        if (!in_array(strtolower(trim($sheet->getAttribute('media'))), array('', 'all', 'screen'), true)) {
            continue;
        }

        preg_match_all('/([^{}]+)\{([^{}]*)\}/', $sheet->textContent, $found, PREG_SET_ORDER);

        foreach ($found as $f) {
            $set = ws_canvas_words_declarations($f[2]);

            foreach (explode(',', $f[1]) as $selector) {
                $parts = array();
                $rank = 0;
                $child = false;

                foreach (preg_split('/\s+/', trim(str_replace('>', ' > ', $selector))) as $item) {
                    if ($item === '>') {
                        $child = true;
                        continue;
                    }

                    preg_match_all('/([.#]?)([a-zA-Z_-][a-zA-Z0-9_-]*)/', $item, $names, PREG_SET_ORDER);
                    $part = array('child' => $child, 'tag' => '', 'ids' => array(), 'classes' => array());
                    $child = false;

                    foreach ($names as $n) {
                        if ($n[1] === '#') {
                            $part['ids'][] = $n[2];
                            $rank += 1000000;
                        } elseif ($n[1] === '.') {
                            $part['classes'][] = $n[2];
                            $rank += 1000;
                        } else {
                            $part['tag'] = $n[2];
                            $rank += 1;
                        }
                    }

                    $parts[] = $part;
                }

                $rules[] = array('parts' => $parts, 'rank' => $rank, 'set' => $set);
            }
        }
    }

    return $rules;
}

/**
 * Declarations as name => array(value, important). Pure.
 *
 * @param string $text
 * @return array
 */
function ws_canvas_words_declarations($text)
{
    $out = array();

    foreach (explode(';', (string) $text) as $line) {
        $pair = explode(':', $line, 2);

        if (count($pair) !== 2) {
            continue;
        }

        $value = trim($pair[1]);
        $important = (bool) preg_match('/\s*!\s*important\s*$/i', $value);
        $name = strtolower(trim($pair[0]));

        if ($important) {
            $value = trim(preg_replace('/\s*!\s*important\s*$/i', '', $value));
        } elseif (isset($out[$name]) && $out[$name][1]) {
            continue;
        }

        if ($value !== '') {
            $out[$name] = array($value, $important);
        }
    }

    return $out;
}

/**
 * The blends a layer has of its own. Pure.
 *
 * @return string[]
 */
function ws_canvas_words_modes()
{
    return array('multiply', 'screen', 'overlay', 'soft-light');
}

/**
 * Takes the blend a layer now carries out of its element.
 *
 * @param DOMElement $node
 * @param bool       $rule a style rule may set it too: it is overruled
 */
function ws_canvas_words_unblend($node, $rule)
{
    $style = trim(preg_replace('/(?:^|;)\s*mix-blend-mode\s*:[^;]*/i', '', $node->getAttribute('style')), "; \t\n");

    if ($rule) {
        $style .= (($style !== '') ? '; ' : '') . 'mix-blend-mode: normal';
    }

    if ($style !== '') {
        $node->setAttribute('style', $style);
    } else {
        $node->removeAttribute('style');
    }
}

/**
 * The blend of one element, from its style and the style rules that meet
 * it, as the browser ranks them; an attribute of that name does nothing
 * there. Null when a layer has no such blend.
 *
 * @param DOMElement $node
 * @param array      $rules ws_canvas_words_rules()
 * @return array|null mode, rule (a style rule sets one too)
 */
function ws_canvas_words_blend($node, $rules)
{
    $mode = '';
    $best = -1;
    $by_rule = false;

    foreach ($rules as $rule) {
        $v = $rule['set']['mix-blend-mode'] ?? null;

        if (!$v || !ws_canvas_words_meets($node, $rule['parts'], count($rule['parts']) - 1)) {
            continue;
        }

        $by_rule = true;
        $rank = ($v[1] ? 1e12 : 0) + $rule['rank'];

        if ($rank >= $best) {
            $mode = $v[0];
            $best = $rank;
        }
    }

    $v = ws_canvas_words_declarations($node->getAttribute('style'))['mix-blend-mode'] ?? null;

    if ($v && (($v[1] ? 2e12 : 1e11) >= $best)) {
        $mode = $v[0];
    }

    $mode = strtolower(trim($mode));

    return in_array($mode, ws_canvas_words_modes(), true) ? array('mode' => $mode, 'rule' => $by_rule) : null;
}

/**
 * Does an element meet a selector's compounds up to $at?
 *
 * @param DOMNode|null $node
 * @param array        $parts
 * @param int          $at
 * @return bool
 */
function ws_canvas_words_meets($node, $parts, $at)
{
    if (!($node instanceof DOMElement)) {
        return false;
    }

    $part = $parts[$at];

    if ((($part['tag'] !== '') && ($part['tag'] !== $node->localName))
        || array_diff($part['ids'], array($node->getAttribute('id')))
        || array_diff($part['classes'], preg_split('/\s+/', trim($node->getAttribute('class'))))) {
        return false;
    }

    if ($at === 0) {
        return true;
    }

    for ($up = $node->parentNode; $up instanceof DOMElement; $up = $up->parentNode) {
        if (ws_canvas_words_meets($up, $parts, $at - 1)) {
            return true;
        }

        if ($part['child']) {
            return false;
        }
    }

    return false;
}

/**
 * Writes every element's look as plain attributes: the presentation
 * attributes, the style rules in their order of rank, the style attribute,
 * as the browser ranks them. Sizes in em and percent become pixels,
 * currentColor the colour it stands for. The tree is only read afterwards,
 * so its classes and ids stay.
 *
 * @param DOMElement   $root
 * @param DOMElement[] $nodes every element below it, in document order
 */
function ws_canvas_words_bake($root, $nodes)
{
    $rules = ws_canvas_words_rules($root);
    // Not presentation attributes: the browser reads them from a style only.
    $css_only = array('mix-blend-mode', 'isolation', 'white-space');
    $looks = array();

    foreach ($nodes as $i => $node) {
        $set = array();

        foreach ($css_only as $name) {
            $node->removeAttribute($name);
        }

        foreach ($rules as $order => $rule) {
            if (!ws_canvas_words_meets($node, $rule['parts'], count($rule['parts']) - 1)) {
                continue;
            }

            foreach ($rule['set'] as $name => $v) {
                $rank = ($v[1] ? 1e12 : 0) + $rule['rank'];

                if (!isset($set[$name]) || ($rank >= $set[$name][1])) {
                    $set[$name] = array($v[0], $rank);
                }
            }
        }

        foreach (ws_canvas_words_declarations($node->getAttribute('style')) as $name => $v) {
            $rank = $v[1] ? 2e12 : 1e11;

            if (!isset($set[$name]) || ($rank >= $set[$name][1])) {
                $set[$name] = array($v[0], $rank);
            }
        }

        $looks[$i] = $set;
    }

    // Written after every rule has been matched, from the root down, so that
    // an em finds the size around it already in pixels.
    foreach ($nodes as $i => $node) {
        $node->removeAttribute('style');

        foreach ($looks[$i] as $name => $v) {
            $node->setAttribute($name, $v[0]);
        }

        foreach (iterator_to_array($node->attributes) as $a) {
            if (strtolower(trim($a->value)) === 'inherit') {
                $node->removeAttribute($a->nodeName);
            }
        }

        if ($node->hasAttribute('font-size')) {
            $around = ($node->parentNode instanceof DOMElement) ? ws_canvas_split_number(ws_canvas_split_inherited($node->parentNode, 'font-size')) : 0;
            $size = ws_canvas_words_size($node->getAttribute('font-size'), $around ?: 16.0);

            if ($size !== null) {
                $node->setAttribute('font-size', (string) ws_canvas_split_round($size));
            }
        }

        foreach (array('letter-spacing', 'word-spacing') as $name) {
            if (preg_match('/^\s*([-+]?[0-9.]+)em\s*$/i', $node->getAttribute($name), $m)) {
                $size = ws_canvas_split_number(ws_canvas_split_inherited($node, 'font-size')) ?: 16.0;
                $node->setAttribute($name, (string) ws_canvas_split_round((float) $m[1] * $size));
            }
        }

        foreach (array('fill', 'stroke', 'stop-color') as $name) {
            if (strtolower(trim($node->getAttribute($name))) === 'currentcolor') {
                $node->setAttribute($name, ws_canvas_split_inherited($node, 'color') ?: 'black');
            }
        }
    }
}

/**
 * A font size in pixels; null for a word or a unit it does not know. Pure.
 *
 * @param string $value
 * @param float  $around the size an em is
 * @return float|null
 */
function ws_canvas_words_size($value, $around)
{
    $units = array('' => 1, 'px' => 1, 'pt' => 4 / 3, 'em' => $around, '%' => $around / 100, 'rem' => 16);

    if (!preg_match('/^\s*([0-9]*\.?[0-9]+)\s*(px|pt|rem|em|%)?\s*$/i', (string) $value, $m)) {
        return null;
    }

    return (float) $m[1] * $units[strtolower($m[2] ?? '')];
}

/**
 * A property as it stands on an element after ws_canvas_words_bake(): lower
 * case, '' when nothing sets it; from the groups around it only when it
 * passes down.
 *
 * @param DOMElement $node
 * @param string     $name
 * @return string
 */
function ws_canvas_words_look($node, $name)
{
    return strtolower(trim(in_array($name, ws_canvas_words_inherited(), true) ? ws_canvas_split_inherited($node, $name) : $node->getAttribute($name)));
}

/**
 * An opacity as a number from 0 to 1; 1 when nothing sets it. Pure.
 *
 * @param string $value
 * @return float
 */
function ws_canvas_words_alpha($value)
{
    $value = trim((string) $value);

    if (!preg_match('/^([-+]?[0-9]*\.?[0-9]+)\s*(%)?$/', $value, $m)) {
        return 1.0;
    }

    return max(0.0, min(1.0, (float) $m[1] / (isset($m[2]) ? 100 : 1)));
}

// ---------------------------------------------------------------------------
// Where an element is drawn
// ---------------------------------------------------------------------------

/**
 * The four corners of a box moved through a matrix. Pure.
 *
 * @param array   $b x0, y0, x1, y1
 * @param float[] $m
 * @return array four points
 */
function ws_canvas_words_quad($b, $m)
{
    return array(
        ws_canvas_split_apply($m, $b[0], $b[1]), ws_canvas_split_apply($m, $b[2], $b[1]),
        ws_canvas_split_apply($m, $b[2], $b[3]), ws_canvas_split_apply($m, $b[0], $b[3]),
    );
}

/**
 * Do two quads lie over each other by more than half a pixel? Both are
 * boxes moved through a matrix, so some side of one of them parts them when
 * they do not. Pure.
 *
 * @param array $a
 * @param array $b
 * @return bool
 */
function ws_canvas_words_meet($a, $b)
{
    foreach (array($a, $b) as $quad) {
        foreach (array(0, 1) as $side) {
            $nx = $quad[$side][1] - $quad[$side + 1][1];
            $ny = $quad[$side + 1][0] - $quad[$side][0];
            $length = hypot($nx, $ny);

            if ($length < 1e-9) {
                continue;
            }

            $reach = array();

            foreach (array($a, $b) as $q) {
                $at = array();

                foreach ($q as $p) {
                    $at[] = ($p[0] * $nx + $p[1] * $ny) / $length;
                }

                $reach[] = array(min($at), max($at));
            }

            if (min($reach[0][1], $reach[1][1]) - max($reach[0][0], $reach[1][0]) <= 0.5) {
                return false;
            }
        }
    }

    return true;
}

/**
 * Does any quad of one list lie over any of the other? Pure.
 *
 * @param array $a
 * @param array $b
 * @return bool
 */
function ws_canvas_words_over($a, $b)
{
    foreach ($a as $x) {
        foreach ($b as $y) {
            if (ws_canvas_words_meet($x, $y)) {
                return true;
            }
        }
    }

    return false;
}

/**
 * The box of a text's letters in its own space, a quarter wider than the
 * estimate on the side the letters run to: a bold or wide face is still
 * inside.
 *
 * @param DOMElement $node
 * @return array|null
 */
function ws_canvas_words_text_box($node)
{
    $b = ws_canvas_split_text_box($node);

    if (!$b) {
        return null;
    }

    $anchor = ws_canvas_words_look($node, 'text-anchor');
    $more = ($b[2] - $b[0]) * 0.25;
    $left = ($anchor === 'end') ? 1 : (($anchor === 'middle') ? 0.5 : 0);

    return array($b[0] - $more * $left, $b[1], $b[2] + $more * (1 - $left), $b[3]);
}

/**
 * Where an element paints, as quads of the space matrix m leads to: its
 * outline with half its stroke, a filter's reach, cut to a clip path's box;
 * a shape without a fill paints along its lines only. Boxes, so a little
 * more than the paint itself.
 *
 * @param DOMElement   $node baked
 * @param float[]      $m    the groups' matrices, without the node's own
 * @param DOMElement[] $ids
 * @param int          $depth
 * @return array list of quads
 */
function ws_canvas_words_paints($node, $m, $ids, $depth = 0)
{
    $name = $node->localName;

    if (($depth > 32) || in_array($name, array_merge(ws_canvas_split_defs(), array('title', 'desc', 'metadata')), true)
        || (ws_canvas_words_look($node, 'display') === 'none') || (ws_canvas_words_alpha($node->getAttribute('opacity')) <= 0)) {
        return array();
    }

    $m = ws_canvas_svg_mul($m, ws_canvas_split_transform($node->getAttribute('transform')));
    $filtered = !in_array(ws_canvas_words_look($node, 'filter'), array('', 'none'), true);
    $clip = ws_canvas_words_target($node->getAttribute('clip-path'), $ids);
    $quads = array();

    if (in_array($name, array('g', 'svg', 'switch', 'a'), true) && !$filtered) {
        foreach ($node->childNodes as $child) {
            if ($child instanceof DOMElement) {
                $quads = array_merge($quads, ws_canvas_words_paints($child, $m, $ids, $depth + 1));
            }
        }

        return $quads;
    }

    if (in_array(ws_canvas_words_look($node, 'visibility'), array('hidden', 'collapse'), true) && !in_array($name, array('g', 'use'), true)) {
        return array();
    }

    $box = ($name === 'text') ? ws_canvas_words_text_box($node) : ws_canvas_split_bbox($node, $ids);

    if (!$box) {
        return array();
    }

    $stroke = in_array(ws_canvas_words_look($node, 'stroke'), array('', 'none'), true) ? 0.0
        : (($node->hasAttribute('stroke-width') || (ws_canvas_split_inherited($node, 'stroke-width') !== '')) ? ws_canvas_split_number(ws_canvas_split_inherited($node, 'stroke-width')) : 1.0);
    $shape = !in_array($name, array('text', 'image', 'use', 'g', 'svg', 'switch', 'a'), true);
    $hollow = $shape && ((ws_canvas_words_look($node, 'fill') === 'none') || (ws_canvas_words_alpha(ws_canvas_split_inherited($node, 'fill-opacity')) <= 0));

    if ($shape && ($hollow || ($name === 'line')) && ($stroke <= 0)) {
        return array();
    }

    // A group's or a use's strokes are its children's: a guess of two pixels.
    $half = $shape || ($name === 'text') ? $stroke / 2 : 2.0;

    if (!$filtered && !$clip && ($hollow || ($name === 'line'))) {
        foreach (ws_canvas_words_lines($node) as $line) {
            $long = hypot($line[2] - $line[0], $line[3] - $line[1]);
            $turn = ws_canvas_svg_mul(array(1, 0, 0, 1, $line[0], $line[1]), ws_canvas_split_rotate(atan2($line[3] - $line[1], $line[2] - $line[0]) * 180 / M_PI));
            $quads[] = ws_canvas_words_quad(array(-$half, -$half, $long + $half, $half), ws_canvas_svg_mul($m, $turn));
        }

        if ($quads) {
            return $quads;
        }
    }

    $w = $box[2] - $box[0];
    $h = $box[3] - $box[1];
    $box = array($box[0] - $half, $box[1] - $half, $box[2] + $half, $box[3] + $half);

    if ($filtered) {
        $box = ws_canvas_split_union($box, ws_canvas_words_filter_box(ws_canvas_words_target($node->getAttribute('filter'), $ids), $box, $w, $h));
    }

    if ($clip && ($clip->getAttribute('clipPathUnits') !== 'objectBoundingBox')) {
        $cut = ws_canvas_split_children_box($clip, $ids, 0);
        $box = $cut ? array(max($box[0], $cut[0]), max($box[1], $cut[1]), min($box[2], $cut[2]), min($box[3], $cut[3])) : null;

        if (!$box || ($box[0] >= $box[2]) || ($box[1] >= $box[3])) {
            return array();
        }
    }

    return array(ws_canvas_words_quad($box, $m));
}

/**
 * The straight lines a rect, line, polyline or polygon is drawn along; none
 * for a curve.
 *
 * @param DOMElement $node
 * @return array list of x1, y1, x2, y2
 */
function ws_canvas_words_lines($node)
{
    $num = function ($name) use ($node) {
        return ws_canvas_split_number($node->getAttribute($name));
    };
    $points = array();

    switch ($node->localName) {
        case 'line':
            return array(array($num('x1'), $num('y1'), $num('x2'), $num('y2')));
        case 'rect':
            list($x, $y, $w, $h) = array($num('x'), $num('y'), $num('width'), $num('height'));
            $points = array($x, $y, $x + $w, $y, $x + $w, $y + $h, $x, $y + $h, $x, $y);
            break;
        case 'polyline':
        case 'polygon':
            $points = ws_canvas_svg_numbers($node->getAttribute('points'));

            if (($node->localName === 'polygon') && (count($points) >= 4)) {
                $points = array_merge($points, array_slice($points, 0, 2));
            }
            break;
    }

    $lines = array();

    for ($i = 0; $i + 3 < count($points); $i += 2) {
        $lines[] = array_slice($points, $i, 4);
    }

    return $lines;
}

/**
 * The region a filter paints in, in the element's own space.
 *
 * @param DOMElement|null $filter
 * @param array           $box x0, y0, x1, y1
 * @param float           $w   the element's box
 * @param float           $h
 * @return array x0, y0, x1, y1
 */
function ws_canvas_words_filter_box($filter, $box, $w, $h)
{
    $user = $filter && ($filter->getAttribute('filterUnits') === 'userSpaceOnUse');
    $part = function ($name, $default) use ($filter, $user) {
        $value = $filter ? trim($filter->getAttribute($name)) : '';

        if ($user) {
            return ($value === '') ? null : ws_canvas_split_length($value, 16);
        }

        if (!preg_match('/^([-+]?[0-9]*\.?[0-9]+)(%)?$/', $value, $m)) {
            return $default;
        }

        return (float) $m[1] / (isset($m[2]) ? 100 : 1);
    };
    list($x, $y, $rw, $rh) = array($part('x', -0.1), $part('y', -0.1), $part('width', 1.2), $part('height', 1.2));

    if ($user) {
        // A percentage of the drawing's size: all of it.
        return (($x === null) || ($y === null) || ($rw === null) || ($rh === null)) ? array(-1e5, -1e5, 1e5, 1e5) : array($x, $y, $x + $rw, $y + $rh);
    }

    return array($box[0] + $x * $w, $box[1] + $y * $h, $box[0] + ($x + $rw) * $w, $box[1] + ($y + $rh) * $h);
}

/**
 * The element a url(#id) names, or null.
 *
 * @param string       $value
 * @param DOMElement[] $ids
 * @return DOMElement|null
 */
function ws_canvas_words_target($value, $ids)
{
    return (preg_match('/url\(\s*["\']?#([^"\')\s]+)["\']?\s*\)/', (string) $value, $m) && isset($ids[$m[1]])) ? $ids[$m[1]] : null;
}

// ---------------------------------------------------------------------------
// A text as a layer, or the reason it stays
// ---------------------------------------------------------------------------

/**
 * The reason an element, or a group around it, keeps a text or picture in
 * the drawing (filter, mask, clip, blend, reused, slant); '' for none.
 *
 * @param DOMElement $node  baked
 * @param array      $used  ids a use or a text path draws => true
 * @return string
 */
function ws_canvas_words_held($node, $used)
{
    for ($n = $node; $n instanceof DOMElement; $n = $n->parentNode) {
        if (in_array($n->localName, ws_canvas_split_defs(), true) || isset($used[$n->getAttribute('id')])) {
            return 'reused';
        }

        foreach (array('filter' => 'filter', 'mask' => 'mask', 'clip-path' => 'clip') as $name => $reason) {
            if (!in_array(strtolower(trim($n->getAttribute($name))), array('', 'none'), true)) {
                return $reason;
            }
        }

        if (!in_array(strtolower(trim($n->getAttribute('mix-blend-mode'))), array('', 'normal'), true)) {
            return 'blend';
        }

        // A drawing inside the drawing cuts what runs over its edge.
        if ($n->localName === 'svg') {
            return 'clip';
        }

        if (($n->getAttribute('transform') !== '') && ($n->hasAttribute('transform-origin') || $n->hasAttribute('transform-box'))) {
            return 'slant';
        }
    }

    return '';
}

/**
 * The product of an element's own and its groups' opacities.
 *
 * @param DOMElement $node baked
 * @return float
 */
function ws_canvas_words_opacity($node)
{
    $opacity = 1.0;

    for ($n = $node; $n instanceof DOMElement; $n = $n->parentNode) {
        $opacity *= ws_canvas_words_alpha($n->getAttribute('opacity'));
    }

    return $opacity;
}

/**
 * A text on its own with its whole look as attributes, as
 * ws_canvas_split_text_layer() reads one: what every run of letters shares
 * moves to the text, spans that place nothing give up their words to it.
 *
 * @param DOMElement $node baked
 * @return DOMElement|string the copy, or the reason (path, part)
 */
function ws_canvas_words_text_copy($node)
{
    $names = array_merge(ws_canvas_words_inherited(), array('opacity', 'text-decoration', 'dominant-baseline', 'alignment-baseline', 'baseline-shift', 'filter', 'mask', 'clip-path', 'mix-blend-mode'));
    $look = null;
    $placed = false;
    $runs = array();

    foreach ($node->getElementsByTagName('*') as $child) {
        if ($child->localName === 'textPath') {
            return 'path';
        }

        foreach (array('x', 'y', 'dx', 'dy', 'rotate', 'textLength') as $name) {
            $placed = $placed || (($child->localName === 'tspan') && $child->hasAttribute($name));
        }
    }

    $walk = function ($n) use (&$walk, &$runs) {
        foreach ($n->childNodes as $child) {
            if (($child instanceof DOMText) && (trim($child->data) !== '')) {
                $runs[] = $n;
            } elseif ($child instanceof DOMElement) {
                $walk($child);
            }
        }
    };
    $walk($node);

    foreach ($runs as $run) {
        $own = array();

        foreach ($names as $name) {
            if (in_array($name, ws_canvas_words_inherited(), true)) {
                $own[$name] = ws_canvas_split_inherited($run, $name);
                continue;
            }

            // What does not pass down adds up on the way to the text.
            $own[$name] = '';

            for ($n = $run; $n && !$n->isSameNode($node); $n = $n->parentNode) {
                $own[$name] .= $n->getAttribute($name) . ' ';
            }

            $own[$name] = trim($own[$name]);
        }

        if (($look !== null) && ($own !== $look)) {
            return 'part';
        }

        $look = $own;
    }

    $doc = new DOMDocument();
    $copy = $doc->createElementNS('http://www.w3.org/2000/svg', 'text');
    $doc->appendChild($copy);

    foreach (array('x', 'y', 'dx', 'dy', 'rotate', 'textLength') as $name) {
        if ($node->hasAttribute($name)) {
            $copy->setAttribute($name, $node->getAttribute($name));
        }
    }

    foreach ((array) $look as $name => $value) {
        if (!in_array($name, ws_canvas_words_inherited(), true) && ($node->getAttribute($name) !== '')) {
            $value = trim($value . ' ' . $node->getAttribute($name));
        }

        if ($value !== '') {
            $copy->setAttribute($name, $value);
        }
    }

    if (!$placed) {
        $copy->appendChild($doc->createTextNode($node->textContent));

        return $copy;
    }

    foreach ($node->childNodes as $child) {
        if ($child instanceof DOMText) {
            $copy->appendChild($doc->createTextNode($child->data));
        } elseif ($child instanceof DOMElement) {
            $span = $doc->importNode($child, true);
            $inner = false;

            foreach (iterator_to_array($span->attributes) as $a) {
                if (in_array($a->nodeName, array_merge($names, array('id', 'class', 'xml:space', 'lang', 'xml:lang')), true)) {
                    $span->removeAttributeNode($a);
                }
            }

            // Spans inside a line that place nothing are only their words.
            foreach ($span->getElementsByTagName('*') as $deep) {
                foreach (array('x', 'y', 'dx', 'dy', 'rotate', 'textLength') as $name) {
                    $inner = $inner || $deep->hasAttribute($name);
                }
            }

            if (!$inner) {
                $words = $span->textContent;

                while ($span->firstChild) {
                    $span->removeChild($span->firstChild);
                }

                $span->appendChild($doc->createTextNode($words));
            }

            $copy->appendChild($span);
        }
    }

    return $copy;
}

/**
 * A text element as a text layer, or the reason it stays in the drawing.
 *
 * @param DOMElement   $node    baked
 * @param float[]      $m       from its own space to the board
 * @param DOMElement[] $ids
 * @param string[]     $catalog lower case family => family
 * @return array|string
 */
function ws_canvas_words_text_layer($node, $m, $ids, $catalog)
{
    $copy = ws_canvas_words_text_copy($node);

    if (!($copy instanceof DOMElement)) {
        return $copy;
    }

    $look = function ($name) use ($copy) {
        return strtolower(trim($copy->getAttribute($name)));
    };

    foreach (array('filter' => 'filter', 'mask' => 'mask', 'clip-path' => 'clip', 'mix-blend-mode' => 'blend') as $name => $reason) {
        if (!in_array($look($name), array('', 'none', 'normal'), true)) {
            return $reason;
        }

        $copy->removeAttribute($name);
    }

    if (($look('direction') === 'rtl') || preg_match('/[\x{0590}-\x{08FF}\x{FB1D}-\x{FDFF}\x{FE70}-\x{FEFF}]/u', $copy->textContent)) {
        return 'rtl';
    }

    if (!ws_canvas_split_uniform($m)) {
        return 'slant';
    }

    foreach (array('text-decoration', 'writing-mode', 'baseline-shift', 'dominant-baseline', 'alignment-baseline', 'font-variant', 'font-stretch', 'word-spacing') as $name) {
        if (!in_array($look($name), array('', 'none', 'normal', 'auto', 'alphabetic', 'baseline', 'horizontal-tb', 'lr-tb', 'lr', '0', '0px', '100%'), true)) {
            return 'style';
        }
    }

    if (ws_canvas_split_font($copy->getAttribute('font-family'), $catalog) === null) {
        return 'font';
    }

    if (mb_strlen($copy->textContent) > 2000) {
        return 'long';
    }

    if (!ws_canvas_split_text_lines($copy)) {
        return 'line';
    }

    // Half a stroke lies outside the letters; the layer's outline is that
    // half, in parts of the size.
    $size = $copy->hasAttribute('font-size') ? ws_canvas_split_number($copy->getAttribute('font-size')) : 16.0;
    $outline = null;

    if (!in_array($look('stroke'), array('', 'none'), true)) {
        $width = $copy->hasAttribute('stroke-width') ? ws_canvas_split_number($copy->getAttribute('stroke-width')) : 1.0;
        $color = ws_canvas_split_color($look('stroke'));

        if ($width > 0) {
            if (!$color || ($size <= 0) || (ws_canvas_words_alpha($look('stroke-opacity')) < 1) || (ws_canvas_words_alpha($look('fill-opacity')) < 1)
                || !in_array($look('stroke-dasharray'), array('', 'none'), true)) {
                return 'stroke';
            }

            $outline = array('color' => $color, 'width' => ws_canvas_split_round(round($width / 2 / $size, 4)));
        }
    }

    foreach (array('stroke', 'stroke-width', 'stroke-opacity', 'stroke-dasharray') as $name) {
        $copy->removeAttribute($name);
    }

    $paint = ws_canvas_words_target($copy->getAttribute('fill'), $ids);

    if ($paint) {
        $copy->setAttribute('fill', '#000000');
    } elseif (!ws_canvas_split_color(($look('fill') === '') ? 'black' : $look('fill'))) {
        return 'fill';
    }

    $copy->setAttribute('fill-opacity', sprintf('%.4F', ws_canvas_words_alpha($look('fill-opacity'))));
    $copy->setAttribute('opacity', sprintf('%.4F', ws_canvas_words_opacity($node) * ws_canvas_words_alpha($copy->getAttribute('opacity')) / max(1e-9, ws_canvas_words_alpha($node->getAttribute('opacity')))));

    $layer = ws_canvas_split_text_layer($copy, $m, $catalog);

    if (!$layer) {
        return 'style';
    }

    if ($outline) {
        $layer['outline'] = $outline;
    }

    if ($paint) {
        $gradient = ws_canvas_words_gradient($paint, $ids, $layer, $m);

        if (!$gradient) {
            return 'fill';
        }

        $layer['color'] = $gradient['stops'][0]['color'];
        $layer = ws_canvas_look_patch($layer, array('gradient' => $gradient));
    }

    return $layer;
}

/**
 * The inverse of a matrix; null when it has none. Pure.
 *
 * @param float[] $m
 * @return float[]|null
 */
function ws_canvas_words_inverse($m)
{
    $det = $m[0] * $m[3] - $m[1] * $m[2];

    if (abs($det) < 1e-12) {
        return null;
    }

    return array(
        $m[3] / $det, -$m[1] / $det, -$m[2] / $det, $m[0] / $det,
        ($m[2] * $m[5] - $m[3] * $m[4]) / $det, ($m[1] * $m[4] - $m[0] * $m[5]) / $det,
    );
}

/**
 * A gradient and the ones its href names in turn: what a gradient does not
 * say it takes from the next. Six at most, so two naming each other end.
 *
 * @param DOMElement   $paint
 * @param DOMElement[] $ids
 * @return DOMElement[]
 */
function ws_canvas_words_gradient_chain($paint, $ids)
{
    $chain = array();

    for ($g = $paint; $g && (count($chain) < 6); $g = $ids[ltrim($g->getAttribute('href') . $g->getAttributeNS('http://www.w3.org/1999/xlink', 'href'), '#')] ?? null) {
        $chain[] = $g;
    }

    return $chain;
}

/**
 * An SVG gradient as the gradient of a text layer: the layer's own runs
 * through the middle of its box from corner to corner, so the stops are
 * worked out again for that line, a stop past an end becoming the colour at
 * the end. Null for one the layer cannot hold: see-through stops, more than
 * five, repeated, a radial one off the middle or not round.
 *
 * @param DOMElement   $paint baked
 * @param DOMElement[] $ids
 * @param array        $layer the text layer (x, y, w, h, rot)
 * @param float[]      $m     from the text's own space to the board
 * @return array|null kind, angle, stops
 */
function ws_canvas_words_gradient($paint, $ids, $layer, $m)
{
    $kind = $paint->localName;

    if (!in_array($kind, array('linearGradient', 'radialGradient'), true) || ($layer['w'] <= 0) || ($layer['h'] <= 0)) {
        return null;
    }

    $chain = ws_canvas_words_gradient_chain($paint, $ids);
    $attr = function ($name) use ($chain, $kind) {
        foreach ($chain as $g) {
            if ($g->hasAttribute($name) && (($g->localName === $kind) || in_array($name, array('gradientUnits', 'gradientTransform', 'spreadMethod'), true))) {
                return trim($g->getAttribute($name));
            }
        }

        return '';
    };
    $stops = array();

    foreach ($chain as $g) {
        foreach ($g->childNodes as $stop) {
            if (!($stop instanceof DOMElement) || ($stop->localName !== 'stop')) {
                continue;
            }

            $color = ws_canvas_split_color(($stop->getAttribute('stop-color') === '') ? 'black' : $stop->getAttribute('stop-color'));

            if (!$color || (ws_canvas_words_alpha($stop->getAttribute('stop-opacity')) < 1)) {
                return null;
            }

            $at = preg_match('/^\s*([-+]?[0-9]*\.?[0-9]+)\s*(%)?\s*$/', $stop->getAttribute('offset'), $o) ? (float) $o[1] / (isset($o[2]) ? 100 : 1) : 0.0;
            $last = $stops ? end($stops)['at'] : 0.0;
            $stops[] = array('at' => max($last, min(1.0, max(0.0, $at))), 'color' => $color);
        }

        if ($stops) {
            break;
        }
    }

    $user = ($attr('gradientUnits') === 'userSpaceOnUse');
    // null for a length left out or in parts of a drawing's size.
    $length = function ($name, $default) use ($attr, $user) {
        $value = $attr($name);

        if (!preg_match('/^([-+]?(?:[0-9]*\.[0-9]+|[0-9]+\.?)(?:e[-+]?[0-9]+)?)(px|%)?$/i', $value, $n)) {
            return ($value === '') && (!$user || ($default === 0.0)) ? $default : null;
        }

        return (($n[2] ?? '') === '%') ? ($user && ((float) $n[1] != 0) ? null : (float) $n[1] / 100) : (float) $n[1];
    };

    if ((count($stops) < 2) || !in_array($attr('spreadMethod'), array('', 'pad'), true)) {
        return null;
    }

    $w = $layer['w'];
    $h = $layer['h'];
    $box = ws_canvas_words_inverse(ws_canvas_split_layer_matrix(array('vb' => array('x' => 0, 'y' => 0, 'w' => $w, 'h' => $h)) + $layer));
    $to = $user ? ($box ? ws_canvas_svg_mul($box, $m) : null) : array($w, 0, 0, $h, 0, 0);
    $to = $to ? ws_canvas_svg_mul($to, ws_canvas_split_transform($attr('gradientTransform'))) : null;
    $back = $to ? ws_canvas_words_inverse($to) : null;

    if (!$back) {
        return null;
    }

    if ($kind === 'linearGradient') {
        list($x1, $y1, $x2, $y2) = array($length('x1', 0.0), $length('y1', 0.0), $length('x2', 1.0), $length('y2', 0.0));

        if (($x1 === null) || ($y1 === null) || ($x2 === null) || ($y2 === null) || ((abs($x2 - $x1) + abs($y2 - $y1)) < 1e-9)) {
            return null;
        }

        // The gradient's place at a point of the box: a x + b y + c.
        list($dx, $dy) = array($x2 - $x1, $y2 - $y1);
        $d2 = $dx * $dx + $dy * $dy;
        $a = ($back[0] * $dx + $back[1] * $dy) / $d2;
        $b = ($back[2] * $dx + $back[3] * $dy) / $d2;
        $c = (($back[4] - $x1) * $dx + ($back[5] - $y1) * $dy) / $d2;
        $slope = hypot($a, $b);
        $angle = atan2($a, -$b) * 180 / M_PI;
        $half = (abs($w * $a) + abs($h * $b)) / $slope / 2;
        $middle = $a * $w / 2 + $b * $h / 2 + $c;
        list($from, $end) = array($middle - $slope * $half, $middle + $slope * $half);
    } else {
        list($cx, $cy, $r) = array($length('cx', 0.5), $length('cy', 0.5), $length('r', 0.5));
        $scale = ws_canvas_split_uniform($to);

        if (($cx === null) || ($cy === null) || !$r || !$scale || ($r <= 0) || ($attr('fx') !== '') || ($attr('fy') !== '') || ($attr('fr') !== '')) {
            return null;
        }

        $corner = hypot($w, $h) / 2;
        $centre = ws_canvas_split_apply($to, $cx, $cy);

        if (hypot($centre[0] - $w / 2, $centre[1] - $h / 2) > 0.05 * $corner) {
            return null;
        }

        $angle = 180;
        list($from, $end) = array(0.0, $corner / ($r * $scale));
    }

    $line = ws_canvas_words_stops($stops, $from, $end);

    if (!$line) {
        return null;
    }

    $checked = ws_canvas_look_value('gradient', array(
        'kind'  => ($kind === 'linearGradient') ? 'linear' : 'radial',
        'angle' => fmod(round($angle, 2) + 360, 360),
        'stops' => $line,
    ));

    return ($checked['error'] === '') ? $checked['value'] : null;
}

/**
 * Stops laid on another stretch of the same line: the place $from becomes
 * 0, $end becomes 1. Pure.
 *
 * @param array $stops at (rising), color
 * @param float $from
 * @param float $end
 * @return array|null at, color; null for more than five
 */
function ws_canvas_words_stops($stops, $from, $end)
{
    $color = function ($t) use ($stops) {
        $before = $stops[0];

        foreach ($stops as $s) {
            if ($s['at'] > $t) {
                $k = ($s['at'] > $before['at']) ? max(0, ($t - $before['at']) / ($s['at'] - $before['at'])) : 0;
                $mix = '#';

                foreach (array(1, 3, 5) as $i) {
                    $a = hexdec(substr($before['color'], $i, 2));
                    $mix .= sprintf('%02x', (int) round($a + (hexdec(substr($s['color'], $i, 2)) - $a) * $k));
                }

                return $mix;
            }

            $before = $s;
        }

        return $before['color'];
    };
    $out = array();

    if ($end - $from < 1e-9) {
        return null;
    }

    foreach ($stops as $s) {
        $at = ($s['at'] - $from) / ($end - $from);

        if (($at > 1e-4) && ($at < 1 - 1e-4)) {
            $out[] = array('at' => round($at, 4), 'color' => $s['color']);
        }
    }

    // Outside the first and last stop the colour stays, as the layer's does.
    if (!$out || ($from > $stops[0]['at'] - 1e-6)) {
        array_unshift($out, array('at' => 0, 'color' => $color($from)));
    }

    if ((count($out) < 2) || ($end < end($stops)['at'] + 1e-6)) {
        $out[] = array('at' => 1, 'color' => $color($end));
    }

    return (count($out) > 5) ? null : $out;
}

// ---------------------------------------------------------------------------
// The drawing order, the cuts, the pieces
// ---------------------------------------------------------------------------

/**
 * Every element of a drawing in document order, the root first.
 *
 * @param DOMElement $root
 * @return DOMElement[]
 */
function ws_canvas_words_elements($root)
{
    $nodes = array($root);

    foreach ($root->getElementsByTagName('*') as $node) {
        $nodes[] = $node;
    }

    return $nodes;
}

/**
 * The drawing of an art layer's markup as a tree.
 *
 * @param string $markup
 * @return DOMElement|null
 */
function ws_canvas_words_tree($markup)
{
    $doc = new DOMDocument('1.0', 'UTF-8');
    $errors = libxml_use_internal_errors(true);
    // A parser flag for a drawing near the size limit, its nodes one by one.
    $loaded = $doc->loadXML((string) $markup, LIBXML_NONET | LIBXML_COMPACT);
    libxml_clear_errors();
    libxml_use_internal_errors($errors);

    return $loaded ? $doc->documentElement : null;
}

/**
 * What a drawing paints, in its order: art (an element, or a group that is
 * painted as one), a text or picture that can be a layer, and one that
 * stays with its reason.
 *
 * @param DOMElement[] $nodes   baked, in document order
 * @param array        $files   n => file (ws_canvas_split_mark_pictures())
 * @param string       $token
 * @param string[]     $catalog lower case family => family
 * @param bool         $texts   texts can be layers; else they are art
 * @return array list of: node (index), kind (art, take, left), paints
 *               (quads), layer, reason, label, words, whole (the index of
 *               the group that is not cut, or -1), blend
 */
function ws_canvas_words_order($nodes, $files, $token, $catalog, $texts = true)
{
    $ids = array();
    $used = array();
    $index = new SplObjectStorage();

    foreach ($nodes as $i => $node) {
        $index[$node] = $i;

        if ($node->hasAttribute('id')) {
            $ids[$node->getAttribute('id')] = $node;
        }

        if ($node->localName === 'use') {
            $used[ltrim($node->getAttribute('href') . $node->getAttributeNS('http://www.w3.org/1999/xlink', 'href'), '#')] = true;
        }
    }

    $list = array();
    $skip = array_merge(ws_canvas_split_defs(), array('title', 'desc', 'metadata'));

    $entry = function ($node, $kind, $m, $whole) use (&$list, $index, $ids) {
        $list[] = array(
            'node' => $index[$node], 'kind' => $kind, 'whole' => $whole, 'blend' => '', 'layer' => null, 'reason' => '',
            'paints' => ws_canvas_words_paints($node, $m, $ids),
            'label' => preg_replace('/^i[0-9]+-(?:pgsvg-[0-9a-f]{10}-)?/', '', $node->getAttribute('id')),
            'words' => ($node->localName === 'text') ? trim(preg_replace('/\s+/u', ' ', $node->textContent)) : '',
        );

        return count($list) - 1;
    };

    $walk = function ($node, $m, $whole, $shown) use (&$walk, &$list, $entry, $index, $ids, $used, $files, $token, $catalog, $skip, $texts) {
        $name = $node->localName;

        if (in_array($name, $skip, true)) {
            return;
        }

        $own = ws_canvas_svg_mul($m, ws_canvas_split_transform($node->getAttribute('transform')));
        $shown = $shown && (ws_canvas_words_look($node, 'display') !== 'none') && (ws_canvas_words_alpha($node->getAttribute('opacity')) > 0);
        $blend = strtolower(trim($node->getAttribute('mix-blend-mode')));
        $blend = ($blend === 'normal') ? '' : $blend;

        if (in_array($name, array('g', 'svg', 'switch', 'a'), true)) {
            // A group painted as one: its children meet each other before
            // what lies under it.
            $one = ($blend !== '') || ($name === 'svg') || ($name === 'switch') || (ws_canvas_words_alpha($node->getAttribute('opacity')) < 1)
                || (strtolower(trim($node->getAttribute('isolation'))) === 'isolate') || isset($used[$node->getAttribute('id')]);

            foreach (array('filter', 'mask', 'clip-path') as $p) {
                $one = $one || !in_array(strtolower(trim($node->getAttribute($p))), array('', 'none'), true);
            }

            if ($one && ($whole < 0)) {
                $whole = $index[$node];
                $at = $entry($node, 'art', $m, $whole);
                $list[$at]['blend'] = $blend;
                // Its children's paints, one by one, are listed below; the
                // group itself counts for what lies under it.
                $list[$at]['group'] = true;
            }

            foreach ($node->childNodes as $child) {
                if ($child instanceof DOMElement) {
                    $walk($child, $own, $whole, $shown);

                    // A switch draws the first of its children only.
                    if ($name === 'switch') {
                        break;
                    }
                }
            }

            return;
        }

        $visible = $shown && !in_array(ws_canvas_words_look($node, 'visibility'), array('hidden', 'collapse'), true);
        $picture = ($name === 'image') && ($token !== '') && preg_match('/pgfile-' . preg_quote($token, '/') . '-([0-9]+)$/', $node->getAttribute('href'), $mark) && isset($files[(int) $mark[1]]);

        if ($visible && (($texts && ($name === 'text') && (trim($node->textContent) !== '')) || $picture)) {
            $made = ws_canvas_words_held($node, $used);

            if ($made === '') {
                if ($picture) {
                    $copy = $node->cloneNode(false);
                    $copy->removeAttribute('class');
                    $copy->setAttribute('opacity', sprintf('%.4F', ws_canvas_words_opacity($node)));
                    $made = ws_canvas_split_picture_layer($copy, $own, $files[(int) $mark[1]]) ?: 'slant';
                } else {
                    $made = ws_canvas_words_text_layer($node, $own, $ids, $catalog);
                }
            }

            $at = $entry($node, is_array($made) ? 'take' : 'left', $m, $whole);
            $list[$at][is_array($made) ? 'layer' : 'reason'] = $made;
            $list[$at]['picture'] = $picture ? (int) $mark[1] : -1;

            return;
        }

        $at = $entry($node, 'art', $m, $whole);
        $list[$at]['blend'] = $blend;
    };

    $walk($nodes[0], array(1, 0, 0, 1, 0, 0), -1, true);

    // Words and pictures of a definition something draws.
    $drawn = $used;

    foreach ($nodes as $node) {
        foreach ($node->attributes as $a) {
            if (preg_match_all('/url\(\s*["\']?#([^"\')\s]+)/', $a->value, $found)) {
                $drawn += array_flip($found[1]);
            }
        }
    }

    foreach ($nodes as $node) {
        $picture = ($node->localName === 'image') && ($token !== '') && preg_match('/pgfile-' . preg_quote($token, '/') . '-([0-9]+)$/', $node->getAttribute('href'), $mark) && isset($files[(int) $mark[1]]);

        if (!$picture && (!$texts || ($node->localName !== 'text') || (trim($node->textContent) === ''))) {
            continue;
        }

        $inside = false;
        $seen = false;

        for ($n = $node; $n instanceof DOMElement; $n = $n->parentNode) {
            $inside = $inside || in_array($n->localName, ws_canvas_split_defs(), true);
            $seen = $seen || isset($drawn[$n->getAttribute('id')]);
        }

        if ($inside && $seen) {
            $list[] = array('node' => $index[$node], 'kind' => 'left', 'whole' => -1, 'blend' => '', 'layer' => null, 'reason' => 'reused', 'paints' => array(), 'definition' => true,
                'picture' => $picture ? (int) $mark[1] : -1, 'label' => '', 'words' => trim(preg_replace('/\s+/u', ' ', $node->textContent)));
        }
    }

    return $list;
}

/**
 * Where the art is cut for each take: a place is the index in the list the
 * cut stands before, the list's length for above everything. A take may go
 * down to the last thing before it that it lies over, and up to the first
 * thing after it that covers it; one cut serves every take it fits. Pure.
 *
 * @param array    $list  ws_canvas_words_order()
 * @param array    $over  take => the indexes it meets, in order
 * @param int[]    $ends  index => the one after it and what it holds
 * @return array take => place
 */
function ws_canvas_words_places($list, $over, $ends)
{
    $count = count($list);
    $low = array();
    $high = array();
    $takes = array();

    foreach ($over as $t => $met) {
        if ($list[$t]['kind'] !== 'take') {
            continue;
        }

        $takes[] = $t;
        $low[$t] = ($list[$t]['whole'] >= 0) ? $ends[$list[$t]['whole_at']] : 0;
        $high[$t] = $count;

        foreach ($met as $j) {
            if ($list[$j]['kind'] === 'take') {
                // Two takes over each other keep their order.
                $low[$t] = ($j < $t) ? max($low[$t], $low[$j]) : $low[$t];
            } elseif ($j < $t) {
                $low[$t] = max($low[$t], $ends[$j]);
            } else {
                $high[$t] = min($high[$t], $j);
            }
        }
    }

    foreach (array_reverse($takes) as $t) {
        foreach ($over[$t] as $j) {
            if (($j > $t) && ($list[$j]['kind'] === 'take')) {
                $high[$t] = min($high[$t], $high[$j]);
            }
        }
    }

    usort($takes, function ($a, $b) use ($high) {
        return ($high[$a] - $high[$b]) ?: ($a - $b);
    });
    $places = array();
    $cut = -1;

    foreach ($takes as $t) {
        if (($high[$t] === $count) || ($cut < $low[$t])) {
            $cut = $high[$t];
        }

        $places[$t] = $cut;
    }

    return $places;
}

/**
 * The layers from bottom to top for the places of the takes. A blend above
 * a cut is a piece of its own, which the layer then blends. Pure.
 *
 * @param array $list
 * @param array $places take => place
 * @param int[] $ends
 * @return array list of: art (from, to: indexes in the list, to not
 *               included) and blend, or take
 */
function ws_canvas_words_steps($list, $places, $ends)
{
    $count = count($list);
    $at = array();

    foreach ($places as $t => $place) {
        $at[$place][] = $t;
    }

    $steps = array();
    $start = 0;
    $solid = false;
    $cut = false;
    $close = function ($to, $blend) use (&$steps, &$start, &$solid) {
        if ($solid) {
            $steps[] = array('art' => array($start, $to), 'blend' => $blend);
        }

        $start = $to;
        $solid = false;
    };

    for ($i = 0; $i <= $count; $i++) {
        if (isset($at[$i])) {
            $close($i, '');
            sort($at[$i]);

            foreach ($at[$i] as $t) {
                $steps[] = array('take' => $t);
            }

            $cut = $cut || ($i < $count);
        }

        if (($i === $count) || ($list[$i]['kind'] === 'take') || !empty($list[$i]['definition'])) {
            continue;
        }

        if ($cut && ($list[$i]['blend'] !== '') && empty($list[$i]['inner'])) {
            $close($i, '');
            $solid = true;
            $close($ends[$i], $list[$i]['blend']);
            $i = $ends[$i] - 1;
            continue;
        }

        $solid = true;
    }

    $close($count, '');

    return $steps;
}

/**
 * The layers' order for a drawing: stretches of the art and the takes
 * between them. A take goes above everything unless something drawn after
 * it covers it; there the art is cut. A take the art cannot be cut for
 * becomes left, covered. Pure.
 *
 * @param array $list ws_canvas_words_order()
 * @return array list (with the covered ones left), steps
 *               (ws_canvas_words_steps())
 */
function ws_canvas_words_plan($list)
{
    $count = count($list);
    $modes = ws_canvas_words_modes();
    $ends = array();
    $groups = array();
    $lock = -1;

    foreach ($list as $i => $e) {
        $ends[$i] = $i + 1;

        if (!empty($e['group'])) {
            $groups[$e['whole']] = $i;
        } elseif ($e['whole'] >= 0) {
            $list[$i]['inner'] = true;
            $ends[$groups[$e['whole']]] = $i + 1;
        }

        $list[$i]['whole_at'] = ($e['whole'] >= 0) ? $groups[$e['whole']] : -1;

        // A blend a layer cannot carry needs all that lies under it in its
        // own piece: no cut at or before the last of them.
        if (($e['blend'] !== '') && empty($list[$i]['inner']) && !in_array($e['blend'], $modes, true)) {
            $lock = $i;
        }
    }

    $boxes = array();

    foreach ($list as $i => $e) {
        foreach ($e['paints'] as $quad) {
            $x = array_column($quad, 0);
            $y = array_column($quad, 1);
            $b = array(min($x), min($y), max($x), max($y));
            $boxes[$i] = isset($boxes[$i]) ? ws_canvas_split_union($boxes[$i], $b) : $b;
        }
    }

    $over = array();

    foreach ($list as $t => $e) {
        if ($e['kind'] !== 'take') {
            continue;
        }

        $over[$t] = array();

        foreach ($boxes as $j => $b) {
            if (($j !== $t) && isset($boxes[$t]) && ($b[0] < $boxes[$t][2]) && ($b[2] > $boxes[$t][0]) && ($b[1] < $boxes[$t][3]) && ($b[3] > $boxes[$t][1])
                && ws_canvas_words_over($e['paints'], $list[$j]['paints'])) {
                $over[$t][] = $j;
            }
        }
    }

    // What stands in a group painted as one counts outside it only through
    // the group. Inside, nothing is cut: from the last to the first, what
    // stays covers what lies under it in turn.
    foreach (array_reverse(array_keys($over)) as $t) {
        foreach ($over[$t] as $n => $j) {
            $same = ($list[$j]['whole'] >= 0) && ($list[$j]['whole'] === $list[$t]['whole']);

            if ($same && ($j > $t) && ($list[$j]['kind'] !== 'take')) {
                $list[$t]['kind'] = 'left';
                $list[$t]['reason'] = 'covered';
            }

            if (!$same && !empty($list[$j]['inner']) && ($list[$j]['kind'] !== 'take')) {
                unset($over[$t][$n]);
            }
        }
    }

    do {
        $places = ws_canvas_words_places($list, $over, $ends);
        $steps = ws_canvas_words_steps($list, $places, $ends);
        $pieces = 0;
        $drop = array();
        $by = array();

        foreach ($steps as $step) {
            $pieces += isset($step['art']) ? 1 : 0;
        }

        foreach ($places as $t => $place) {
            if ($place <= $lock) {
                $drop[] = $t;
            } elseif ($place < $count) {
                $by[$place][] = $t;
            }
        }

        // Too many pieces: the cut that serves the fewest goes.
        if (!$drop && ($pieces > ws_canvas_words_max_art()) && $by) {
            $few = min(array_map('count', $by));

            foreach ($by as $takes) {
                if (count($takes) === $few) {
                    $drop = $takes;
                }
            }
        }

        foreach ($drop as $t) {
            $list[$t]['kind'] = 'left';
            $list[$t]['reason'] = 'covered';
        }
    } while ($drop);

    return array('list' => $list, 'steps' => $steps);
}

/**
 * The markup of one piece of the art: the whole drawing without what the
 * other pieces and the layers hold. Something taken out that a use still
 * draws moves into a defs at its place. A piece of several leaves out the
 * definitions it does not use.
 *
 * @param string $markup the whole art
 * @param array  $list   ws_canvas_words_plan()
 * @param array  $step   art (from, to), blend
 * @param bool   $whole  the only piece
 * @param array  $names  id => new id, for the pieces after the first
 * @return string '' when nothing is left to draw
 */
function ws_canvas_words_piece($markup, $list, $step, $whole, $names)
{
    $root = ws_canvas_words_tree($markup);
    $nodes = ws_canvas_words_elements($root);
    $doc = $root->ownerDocument;
    $named = ws_canvas_words_references($nodes);

    foreach ($list as $i => $e) {
        $here = ($i >= $step['art'][0]) && ($i < $step['art'][1]);

        // What stands in a group painted as one goes with the group.
        if (!empty($e['definition']) || (($e['kind'] !== 'take') && ($here || (($e['whole'] >= 0) && empty($e['group']))))) {
            continue;
        }

        $node = $nodes[$e['node']];
        $kept = false;

        foreach (ws_canvas_words_elements($node) as $n) {
            $kept = $kept || isset($named[$n->getAttribute('id')]);
        }

        if ($kept) {
            $hold = $doc->createElementNS('http://www.w3.org/2000/svg', 'defs');
            $node->parentNode->replaceChild($hold, $node);
            $hold->appendChild($node);
        } elseif ($node->parentNode->localName === 'switch') {
            // Without it the next of the switch's children would be drawn.
            $node->parentNode->replaceChild($doc->createElementNS('http://www.w3.org/2000/svg', 'g'), $node);
        } else {
            $node->parentNode->removeChild($node);
        }
    }

    if (($step['blend'] !== '') && isset($list[$step['art'][0]])) {
        ws_canvas_words_unblend($nodes[$list[$step['art'][0]]['node']], true);
    }

    if (!$whole) {
        ws_canvas_words_prune($root);
    }

    if ($names) {
        ws_canvas_svg_rename_ids($root, $names);
    }

    return (string) $doc->saveXML($root);
}

/**
 * The ids the elements name in an href or a url().
 *
 * @param DOMElement[] $nodes
 * @return array id => true
 */
function ws_canvas_words_references($nodes)
{
    $named = array();

    foreach ($nodes as $node) {
        foreach ($node->attributes as $a) {
            if (($a->localName === 'href') && (substr(trim($a->value), 0, 1) === '#')) {
                $named[substr(trim($a->value), 1)] = true;
            } elseif (preg_match_all('/url\(\s*["\']?#([^"\')\s]+)/', $a->value, $found)) {
                $named += array_fill_keys($found[1], true);
            }
        }

        if (($node->localName === 'style') && preg_match_all('/url\(\s*["\']?#([^"\')\s]+)/', $node->textContent, $found)) {
            $named += array_fill_keys($found[1], true);
        }
    }

    return $named;
}

/**
 * Takes out definitions nothing names and groups left empty, until none is
 * left; style sheets stay.
 *
 * @param DOMElement $root
 */
function ws_canvas_words_prune($root)
{
    do {
        $gone = false;
        $nodes = ws_canvas_words_elements($root);
        $named = ws_canvas_words_references($nodes);

        foreach (array_reverse(array_slice($nodes, 1)) as $node) {
            $parent = $node->parentNode;

            if (!$parent || ($node->localName === 'style')) {
                continue;
            }

            $definition = ($parent->localName === 'defs') || in_array($node->localName, array_diff(ws_canvas_split_defs(), array('defs')), true);
            $empty = in_array($node->localName, array('g', 'defs'), true) && !$node->getElementsByTagName('*')->length && ($parent->localName !== 'switch');
            $wanted = false;

            if ($definition && !$empty) {
                foreach (ws_canvas_words_elements($node) as $n) {
                    $wanted = $wanted || isset($named[$n->getAttribute('id')]) || ($n->localName === 'style');
                }
            }

            if (($empty && !isset($named[$node->getAttribute('id')])) || ($definition && !$empty && !$wanted)) {
                $parent->removeChild($node);
                $gone = true;
            }
        }
    } while ($gone);
}

/**
 * Ids of a piece after the first, clear of every id taken: the i<n>- prefix
 * of the import counted on. Pure.
 *
 * @param string[] $ids
 * @param string[] $taken
 * @return array id => new id
 */
function ws_canvas_words_names($ids, $taken)
{
    $bare = array();

    foreach ($ids as $id) {
        $bare[$id] = preg_replace('/^i[0-9]+-/', '', $id);
    }

    $map = ws_canvas_svg_id_map(array_values($bare), $taken);

    foreach ($bare as $id => $name) {
        $bare[$id] = $map[$name];
    }

    return $bare;
}

/**
 * An agent's SVG with its words apart, as ws_canvas_split_into() lays layers
 * into a document: imported svg layers for the art, text and picture layers
 * where they are drawn. Null when nothing is left to draw.
 *
 * @param string        $svg     as the agent sent it
 * @param string[]      $taken   ids the document already holds
 * @param callable|null $resolve href => file (ws_canvas_split_file()) or null
 * @param bool          $texts   false leaves every text in the art: only the
 *                               pictures come out
 * @return array|null w, h, id (''), defs (''), layers (without ids), report
 *                    (ws_canvas_words_report()), files (n => file, for the
 *                    marks of the pictures left in the art)
 */
function ws_canvas_words_svg($svg, $taken = array(), $resolve = null, $texts = true)
{
    $marked = ws_canvas_split_mark_pictures($svg, $resolve ? $resolve : function () {
        return null;
    }, true);
    $clean = pg_svg_sanitize($marked['svg']);
    $made = ($clean === '') ? null : ws_canvas_svg_layer($clean, $taken);
    $root = $made ? ws_canvas_words_tree($made['layer']['markup']) : null;

    if (!$root) {
        return null;
    }

    $nodes = ws_canvas_words_elements($root);
    $ids = array();

    foreach ($nodes as $node) {
        if ($node->hasAttribute('id')) {
            $ids[] = $node->getAttribute('id');
        }
    }

    ws_canvas_words_bake($root, $nodes);

    $plan = ws_canvas_words_plan(ws_canvas_words_order($nodes, $marked['files'], $marked['token'], ws_canvas_split_google_fonts() + ws_canvas_split_site_fonts(), $texts));
    $layers = array();
    $art = 0;

    foreach ($plan['steps'] as $step) {
        $art += isset($step['art']) ? 1 : 0;
    }

    $used = array_merge((array) $taken, $ids);
    $first = true;

    foreach ($plan['steps'] as $step) {
        if (isset($step['take'])) {
            $e = $plan['list'][$step['take']];
            $layers[] = $e['layer'] + (($e['label'] !== '') ? array('name' => $e['label']) : array());
            continue;
        }

        $names = $first ? array() : ws_canvas_words_names($ids, $used);
        $layer = $made['layer'];
        $first = false;
        $used = array_merge($used, array_values($names));

        if (($art > 1) || ($plan['steps'] !== array($step))) {
            $layer['markup'] = ws_canvas_words_piece($made['layer']['markup'], $plan['list'], $step, $art === 1, $names);
        }

        if ($step['blend'] !== '') {
            $layer['blend'] = $step['blend'];
        }

        $layers[] = $layer;
    }

    return array('w' => $made['w'], 'h' => $made['h'], 'id' => '', 'defs' => '', 'layers' => $layers, 'report' => ws_canvas_words_report($plan['list'], $marked['files'], $marked['left']), 'files' => $marked['files']);
}

/**
 * What the agent is told: how many texts became layers, and each text and
 * picture that did not, with its reason. Pure.
 *
 * @param array    $list  ws_canvas_words_plan()
 * @param array    $files n => file, with its href
 * @param string[] $left  hrefs no file was found for
 * @return array texts, texts_left (text, reason), pictures_left (picture, reason)
 */
function ws_canvas_words_report($list, $files, $left)
{
    $report = array('texts' => 0, 'texts_left' => array(), 'pictures_left' => array());

    foreach ($list as $e) {
        $picture = $e['picture'] ?? -1;

        if ($e['kind'] === 'art') {
            continue;
        }

        if ($e['kind'] === 'take') {
            $report['texts'] += ($picture < 0) ? 1 : 0;
        } elseif ($picture >= 0) {
            $report['pictures_left'][] = array('picture' => (string) ($files[$picture]['href'] ?? ''), 'reason' => $e['reason']);
        } else {
            $report['texts_left'][] = array('text' => mb_substr($e['words'], 0, 200), 'reason' => $e['reason']);
        }
    }

    foreach ($left as $href) {
        $report['pictures_left'][] = array('picture' => mb_substr((string) $href, 0, 200), 'reason' => 'file');
    }

    return $report;
}

/**
 * Two reports of one call joined: an edit may lay in several drawings. Pure.
 *
 * @param array|null $a
 * @param array|null $b
 * @return array|null
 */
function ws_canvas_words_join($a, $b)
{
    if (!$a || !$b) {
        return $a ?: $b;
    }

    return array(
        'texts'         => $a['texts'] + $b['texts'],
        'texts_left'    => array_merge($a['texts_left'], $b['texts_left']),
        'pictures_left' => array_merge($a['pictures_left'], $b['pictures_left']),
    );
}
