<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The check of a canvas's drawing: faults that show in its document alone,
 * for whoever drew it without seeing it (an assistant, an agent over the
 * API). A layer outside the artboard, words past its edge, words wider or
 * taller than the box they stand in, a layer wholly covered by another and
 * an empty one. What is drawn so on purpose is no finding: a shape or a
 * picture that bleeds over the edge, a ground, a clipping mask and what it
 * cuts, a layer that moves. Empty picture frames are told apart from these
 * (canvas_empty_frames.php). Loaded by its callers.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/canvas_check_lines.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/canvas_empty_frames.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/canvas_split.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/canvas_split_words.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/image_draw.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/office_pptx_canvas.php');

/**
 * The faults of a canvas's drawing, scene by scene, a scene's in the order
 * of its layers. Pure but for what $measure reads.
 *
 * @param mixed         $doc     decoded as arrays, or the document as an object
 * @param callable|null $measure a text layer => its drawn width and height,
 *                               null where it cannot tell; without it the
 *                               letters are estimated, a little short
 * @return array[] kind (outside, edge, wide, tall, covered, empty), layer
 *                 (its id), name (as the outline shows it), words (of a
 *                 text inside a drawing, else ''), scene (its id, null for
 *                 a canvas of one), other and other_name (the box or the
 *                 cover), by (pixels over, edge, wide and tall)
 */
function ws_canvas_check($doc, $measure = null)
{
    $doc = is_object($doc) ? json_decode((string) json_encode($doc), true) : $doc;
    $w = is_array($doc) ? (float) ($doc['artboard']['width'] ?? 0) : 0.0;
    $h = is_array($doc) ? (float) ($doc['artboard']['height'] ?? 0) : 0.0;

    if (($w <= 0) || ($h <= 0)) {
        return array();
    }

    $scenes = array(array('id' => null, 'layers' => $doc['layers'] ?? null));

    if (ws_canvas_board_scene_count($doc) >= 2) {
        $scenes = array();

        foreach (array_filter($doc['scenes'], 'is_array') as $scene) {
            $open = (($scene['id'] ?? null) === ($doc['scene'] ?? null));
            $scenes[] = array('id' => (string) ($scene['id'] ?? ''), 'layers' => $open ? ($doc['layers'] ?? null) : ($scene['layers'] ?? null));
        }
    }

    // The style rules and gradients split drawings share, under the id the
    // rules are scoped to.
    $defs = is_string($doc['svgDefs'] ?? null) ? $doc['svgDefs'] : '';
    $sheet = preg_match('/<(?:style|linearGradient|radialGradient)\b/', $defs) ? array('defs' => $defs, 'root' => (string) ($doc['svgRootId'] ?? '')) : null;
    $found = array();

    foreach ($scenes as $scene) {
        $layers = is_array($scene['layers']) ? array_values(array_filter($scene['layers'], 'is_array')) : array();

        foreach (ws_canvas_check_scene($layers, $w, $h, $measure, $sheet) as $fault) {
            $found[] = $fault + array('scene' => $scene['id']);
        }
    }

    return $found;
}

/**
 * The faults of one scene's layers.
 *
 * @param array[]       $layers bottom first
 * @param float         $w
 * @param float         $h
 * @param callable|null $measure
 * @param array|null    $sheet   defs, root: the drawings' shared style rules
 * @return array[] ws_canvas_check() without scene
 */
function ws_canvas_check_scene($layers, $w, $h, $measure, $sheet = null)
{
    $cut = array();

    // A clipping mask and what it cuts: neither is judged, nor covers.
    foreach ($layers as $layer) {
        if (is_string($layer['clipMask'] ?? null) && ($layer['clipMask'] !== '')) {
            $cut[$layer['clipMask']] = true;
        }
    }

    $found = array();
    $pieces = array();

    foreach ($layers as $at => $layer) {
        $groups = array_filter((array) ($layer['grp'] ?? array()), 'is_string');

        if (!empty($layer['hidden']) || !empty($layer['clipMask']) || in_array($layer['type'] ?? '', array('erase', 'adjust'), true) || array_intersect_key(array_flip($groups), $cut) || ws_canvas_check_moves($layer)) {
            continue;
        }

        $fault = array('layer' => (string) ($layer['id'] ?? ''), 'name' => ws_canvas_check_layer_name($layer, $layers), 'words' => '', 'other' => '', 'other_name' => '', 'by' => 0);

        if (ws_canvas_check_empty($layer)) {
            $found[] = array('at' => $at, 'fault' => array('kind' => 'empty') + $fault);
            continue;
        }

        $list = ws_canvas_check_pieces($layer, $measure, $sheet);
        $box = $list ? $list[0]['box'] : null;

        if ($box && (($box[2] <= 0) || ($box[3] <= 0) || ($box[0] >= $w) || ($box[1] >= $h))) {
            $found[] = array('at' => $at, 'fault' => array('kind' => 'outside') + $fault);
            continue;
        }

        foreach ($list as $piece) {
            $pieces[] = $piece + array('at' => $at, 'fault' => array('words' => $piece['inside'] ? $piece['words'] : '') + $fault);
        }
    }

    foreach ($pieces as $n => $piece) {
        $fault = ws_canvas_check_covered($pieces, $n, $w, $h);

        if (!$fault && $piece['text'] && !$piece['faint']) {
            $fault = ws_canvas_check_edge($piece['box'], $w, $h) ?: ws_canvas_check_holder($pieces, $n, $w, $h);
        }

        if ($fault) {
            $found[] = array('at' => $piece['at'], 'fault' => $fault + $piece['fault']);
        }
    }

    // The sort keeps equals in their order from PHP 8.0 on only.
    foreach ($found as $n => $one) {
        $found[$n]['n'] = $n;
    }

    usort($found, function ($a, $b) {
        return ($a['at'] - $b['at']) ?: ($a['n'] - $b['n']);
    });

    return array_column($found, 'fault');
}

/**
 * Whether a layer or a group it is in moves, plays or follows another: its
 * place at rest says little about what is seen. Pure.
 *
 * @param array $layer
 * @return bool
 */
function ws_canvas_check_moves($layer)
{
    foreach (array('anim', 'keys', 'follow', 'loop3d') as $key) {
        if (!empty($layer[$key])) {
            return true;
        }
    }

    foreach ((array) ($layer['gfx'] ?? array()) as $fx) {
        if (is_array($fx) && (!empty($fx['anim']) || !empty($fx['keys']))) {
            return true;
        }
    }

    return ($layer['type'] ?? '') === 'video';
}

/**
 * Whether a layer draws nothing at all. A picture frame without a picture
 * is not asked here. Pure but for parsing.
 *
 * @param array $layer
 * @return bool
 */
function ws_canvas_check_empty($layer)
{
    $type = (string) ($layer['type'] ?? '');
    $line = in_array($type, array('line', 'arrow', 'pen', 'path'), true);

    if (pg_image_draw_number($layer, 'opacity', 0, 1, 1) === 0.0) {
        return true;
    }

    if (!$line && (((float) ($layer['w'] ?? 1) <= 0) || ((float) ($layer['h'] ?? 1) <= 0))) {
        return true;
    }

    switch ($type) {
        case 'text':
            return (trim((string) ($layer['text'] ?? '')) === '') && empty($layer['bg']);

        case 'image':
            return empty($layer['src']);

        case 'rect':
        case 'ellipse':
            return in_array($layer['fill'] ?? '', array('', 'none'), true) && ((float) ($layer['stroke'] ?? 1) <= 0);

        case 'svg':
            $root = ws_canvas_words_tree($layer['markup'] ?? '');

            return $root && !ws_canvas_check_draws($root);
    }

    return false;
}

/**
 * Whether an element or one below it paints something: a group without a
 * shape does not. Pure.
 *
 * @param DOMElement $node
 * @param int        $depth
 * @return bool
 */
function ws_canvas_check_draws($node, $depth = 0)
{
    if (($depth > 32) || !in_array($node->localName, array('svg', 'g', 'a', 'switch'), true)) {
        return ($depth > 32) || !in_array($node->localName, array_merge(ws_canvas_split_defs(), array('title', 'desc', 'metadata', 'style')), true);
    }

    foreach ($node->childNodes as $child) {
        if (($child instanceof DOMElement) && ws_canvas_check_draws($child, $depth + 1)) {
            return true;
        }
    }

    return false;
}

/**
 * What a layer paints that the check looks at: the layer itself first, then
 * a drawing's texts and its plain boxes in their order.
 *
 * @param array         $layer
 * @param callable|null $measure
 * @param array|null    $sheet
 * @return array[] box (x0, y0, x1, y1 on the board), text, inside (a part
 *                 of a drawing), words, size (of its letters), align,
 *                 lines, straight (its sides run along the board's), holds
 *                 (a shape that can be words' box), round (a circle or an
 *                 ellipse), solid (the box it hides everything under, or
 *                 null), faint
 */
function ws_canvas_check_pieces($layer, $measure, $sheet = null)
{
    $type = (string) ($layer['type'] ?? '');
    $l = array('mirror' => false);

    foreach (array('x', 'y', 'w', 'h', 'rot') as $key) {
        $l[$key] = is_numeric($layer[$key] ?? null) ? (float) $layer[$key] : 0.0;
    }

    $piece = array('box' => null, 'text' => false, 'inside' => false, 'words' => '', 'size' => 0.0, 'align' => 'left', 'lines' => 1,
        'straight' => abs(sin(deg2rad($l['rot']))) < 0.001 && (cos(deg2rad($l['rot'])) > 0), 'holds' => false, 'round' => false, 'solid' => null, 'faint' => false);
    $alpha = (float) (pg_image_draw_number($layer, 'opacity', 0, 1, 1) ?? 1.0) * pg_image_draw_group_opacity($layer);
    // A field beyond these mixes the layer with what lies under it, or
    // cuts or bends it: it then hides nothing for sure.
    $plain = ($alpha >= 1) && pg_image_draw_known($layer, array('kind', 'imported', 'markup', 'vb', 'mirror', 'fileName', 'tabler', 'color', 'fill', 'stroke', 'dash', 'radius', 'shadow'));

    if ($type === 'text') {
        $l = ws_canvas_check_measured($layer, $l, $measure);
        $piece = array('text' => true, 'words' => trim((string) ($layer['text'] ?? '')), 'size' => (float) ($layer['size'] ?? 16),
            'align' => (string) ($layer['align'] ?? 'left'), 'lines' => count(explode("\n", (string) ($layer['text'] ?? ''))), 'faint' => ($alpha < 0.3) || !empty($layer['warp']) || !empty($layer['puppet'])) + $piece;
    }

    $piece['box'] = pg_image_draw_bounds($l);

    if (in_array($type, array('rect', 'ellipse'), true)) {
        $filled = in_array($layer['fill'] ?? '', array('solid', 'soft'), true) || is_array($layer['fill'] ?? null);
        $piece['holds'] = $piece['straight'] && ($alpha * ws_canvas_check_layer_paint($layer) >= ws_canvas_check_faint());
        $piece['round'] = ($type === 'ellipse');

        if (($type === 'rect') && $piece['straight'] && $plain && $filled && (($layer['fill'] ?? '') === 'solid') && preg_match('/^#[0-9a-f]{6}$/i', (string) ($layer['color'] ?? ''))) {
            $piece['solid'] = ws_canvas_check_solid($piece['box'], (float) ($layer['radius'] ?? 0));
        }
    }

    if (($type === 'svg') && is_string($layer['markup'] ?? null) && is_array($layer['vb'] ?? null) && ((float) ($layer['vb']['w'] ?? 0) > 0) && ((float) ($layer['vb']['h'] ?? 0) > 0)
        && ($l['w'] > 0) && ($l['h'] > 0)) {
        $frame = ws_canvas_split_layer_matrix(array('vb' => array_map('floatval', $layer['vb']), 'mirror' => !empty($layer['mirror'])) + $l);

        return array_merge(array($piece), ws_canvas_check_drawing($layer['markup'], $sheet, $frame, $piece, $plain, $alpha));
    }

    return array($piece);
}

/**
 * The part of a box a shape with round corners fills straight across; null
 * when the corners leave none. Pure.
 *
 * @param float[] $box
 * @param float   $radius
 * @return float[]|null
 */
function ws_canvas_check_solid($box, $radius)
{
    $in = min($radius, ($box[2] - $box[0]) / 2, ($box[3] - $box[1]) / 2) * (1 - M_SQRT1_2);
    $box = array($box[0] + $in, $box[1] + $in, $box[2] - $in, $box[3] - $in);

    return (($box[2] > $box[0]) && ($box[3] > $box[1])) ? $box : null;
}

/**
 * A text layer's place with its words' drawn size, moved from the side they
 * are not aligned to, as the editor lays them out.
 *
 * @param array         $layer
 * @param array         $l       x, y, w, h, rot
 * @param callable|null $measure
 * @return array $l
 */
function ws_canvas_check_measured($layer, $l, $measure)
{
    $size = $measure ? call_user_func($measure, $layer) : null;

    if (!is_array($size)) {
        $plain = array('size' => (float) ($layer['size'] ?? 16), 'weight' => (int) ($layer['weight'] ?? 400), 'spacing' => (float) ($layer['spacing'] ?? 0));
        $lines = explode("\n", (string) ($layer['text'] ?? ''));
        $wide = 0.0;

        foreach ($lines as $line) {
            // The last letter has no room after it.
            $wide = max($wide, pg_pptx_canvas_measure($line, $plain) - $plain['spacing'] * $plain['size']);
        }

        // Only a background has room around the letters, as the editor and
        // pg_image_draw_text_layout() lay it out.
        $pad = empty($layer['bg']) ? 0 : 2 * (float) ($layer['pad'] ?? 0) * $plain['size'];
        $size = array($wide + $pad, count($lines) * $plain['size'] * (float) ($layer['lineHeight'] ?? 1.25) + $pad);
    }

    $size = array_values($size);
    $free = $l['w'] - $size[0];
    $align = $layer['align'] ?? 'left';
    $l['x'] += ($align === 'center') ? $free / 2 : (($align === 'right') ? $free : 0);

    return array('w' => (float) $size[0], 'h' => (float) $size[1]) + $l;
}

/**
 * The texts and the plain boxes of an SVG layer's drawing, on the board.
 * What a filter, a mask or a clip path changes is left out.
 *
 * @param string     $markup
 * @param array|null $sheet
 * @param float[]    $frame the matrix from the drawing's own box to the board
 * @param array      $piece ws_canvas_check_pieces()'s empty piece
 * @param bool       $plain the layer hides what lies under it
 * @param float      $alpha the layer's opacity
 * @return array[] ws_canvas_check_pieces()'s
 */
function ws_canvas_check_drawing($markup, $sheet, $frame, $piece, $plain, $alpha)
{
    if (!preg_match('/<(?:text|rect|circle|ellipse)\b/', $markup)) {
        return array();
    }

    if ($sheet && preg_match('/^[A-Za-z][\w-]*$/', $sheet['root'])) {
        $markup = '<svg xmlns="http://www.w3.org/2000/svg" xmlns:xlink="http://www.w3.org/1999/xlink" id="' . $sheet['root'] . '">' . $sheet['defs'] . $markup . '</svg>';
    }

    $root = ws_canvas_words_tree($markup);

    if (!$root) {
        return array();
    }

    $nodes = ws_canvas_words_elements($root);
    ws_canvas_words_bake($root, $nodes);

    $ids = array();

    foreach ($nodes as $node) {
        if ($node->hasAttribute('id')) {
            $ids[$node->getAttribute('id')] = $node;
        }
    }

    $pieces = array();
    $piece = array('inside' => true, 'holds' => false, 'solid' => null, 'text' => false) + $piece;
    $walk = function ($node, $m, $alpha, $plain, $depth) use (&$walk, &$pieces, $piece, $ids) {
        $name = $node->localName;

        if (($depth > 32) || in_array($name, array_merge(ws_canvas_split_defs(), array('title', 'desc', 'metadata')), true) || (ws_canvas_words_look($node, 'display') === 'none')
            || in_array(ws_canvas_words_look($node, 'visibility'), array('hidden', 'collapse'), true)) {
            return;
        }

        foreach (array('filter', 'mask', 'clip-path') as $changes) {
            if (!in_array(ws_canvas_words_look($node, $changes), array('', 'none'), true)) {
                return;
            }
        }

        $m = ws_canvas_svg_mul($m, ws_canvas_split_transform($node->getAttribute('transform')));
        $alpha *= ws_canvas_words_alpha($node->getAttribute('opacity'));
        $plain = $plain && in_array(ws_canvas_words_look($node, 'mix-blend-mode'), array('', 'normal'), true);

        if (in_array($name, array('g', 'svg', 'a'), true)) {
            foreach ($node->childNodes as $child) {
                if ($child instanceof DOMElement) {
                    $walk($child, $m, $alpha, $plain, $depth + 1);
                }
            }

            return;
        }

        if (!in_array($name, array('text', 'rect', 'circle', 'ellipse'), true)) {
            return;
        }

        $straight = (abs($m[1]) < 1e-6) && (abs($m[2]) < 1e-6) && ($m[0] > 0) && ($m[3] > 0);

        if ($name === 'text') {
            $text = ws_canvas_check_text($node);

            if ($text) {
                $pieces[] = array('box' => ws_canvas_split_through($text['box'], $m), 'text' => true, 'words' => $text['words'], 'size' => $text['size'] * hypot($m[2], $m[3]),
                    'align' => $text['align'], 'lines' => $text['lines'], 'straight' => $straight, 'faint' => $alpha * ws_canvas_words_alpha(ws_canvas_split_inherited($node, 'fill-opacity')) < 0.3) + $piece;
            }

            return;
        }

        $box = ws_canvas_split_bbox($node, array());

        if (!$box || ($box[2] <= $box[0]) || ($box[3] <= $box[1])) {
            return;
        }

        $fill = ws_canvas_split_inherited($node, 'fill');
        $fill = ($fill === '') ? 'black' : $fill;
        $line = ws_canvas_split_inherited($node, 'stroke');
        $width = ws_canvas_split_inherited($node, 'stroke-width');
        $line = (($line === '') || (($width !== '') && (ws_canvas_split_number($width) <= 0))) ? 'none' : $line;
        $seen = max($alpha * ws_canvas_words_alpha(ws_canvas_split_inherited($node, 'fill-opacity')) * ws_canvas_check_paint($fill, $ids),
            $alpha * ws_canvas_words_alpha(ws_canvas_split_inherited($node, 'stroke-opacity')) * ws_canvas_check_paint($line, $ids));
        $alpha *= ws_canvas_words_alpha(ws_canvas_split_inherited($node, 'fill-opacity'));
        $on = ws_canvas_split_through($box, $m);
        $radius = max(ws_canvas_split_number($node->getAttribute('rx')), ws_canvas_split_number($node->getAttribute('ry'))) * max(abs($m[0]), abs($m[3]));
        $pieces[] = array('box' => $on, 'straight' => $straight, 'holds' => $straight && ($seen >= ws_canvas_check_faint()), 'round' => ($name !== 'rect'),
            'solid' => (($name === 'rect') && $straight && $plain && ($alpha >= 1) && ws_canvas_split_color($fill)) ? ws_canvas_check_solid($on, $radius) : null) + $piece;
    };

    $walk($root, $frame, $alpha, $plain, 0);

    return $pieces;
}

/**
 * The opacity below which a shape is a tint of the ground and no box words
 * stand in. At a tenth black on white is #e6e6e6, a contrast of 1.25 to 1,
 * and any other pair of colours less: its edge is not seen as one. The glass
 * cards of dark drawings, white at a tenth and more, stay boxes. Pure.
 *
 * @return float
 */
function ws_canvas_check_faint()
{
    return 0.1;
}

/**
 * The opacity of a paint where it is weakest: 0 for none, for a colour
 * without any and for a gradient that fades out to nothing at a stop, so
 * the shape has no edge there. A pattern or a paint not understood counts
 * as full. Pure.
 *
 * @param string       $paint a fill or a stroke
 * @param DOMElement[] $ids
 * @return float
 */
function ws_canvas_check_paint($paint, $ids)
{
    $target = ws_canvas_words_target($paint, $ids);

    if (!$target || !in_array($target->localName, array('linearGradient', 'radialGradient'), true)) {
        return ws_canvas_check_colour_alpha($paint);
    }

    // The stops are its own, else those of the gradient its href names.
    foreach (ws_canvas_words_gradient_chain($target, $ids) as $gradient) {
        $weakest = null;

        foreach ($gradient->childNodes as $stop) {
            if (($stop instanceof DOMElement) && ($stop->localName === 'stop')) {
                $alpha = ws_canvas_words_alpha($stop->getAttribute('stop-opacity')) * ws_canvas_check_colour_alpha($stop->getAttribute('stop-color'));
                $weakest = ($weakest === null) ? $alpha : min($weakest, $alpha);
            }
        }

        if ($weakest !== null) {
            return $weakest;
        }
    }

    // A gradient without a stop paints nothing.
    return 0.0;
}

/**
 * The opacity a colour is written with: the fourth part of rgba(), hsla(),
 * #rgba and #rrggbbaa. Pure.
 *
 * @param string $colour
 * @return float
 */
function ws_canvas_check_colour_alpha($colour)
{
    $colour = strtolower(trim((string) $colour));

    if (in_array($colour, array('none', 'transparent'), true)) {
        return 0.0;
    }

    if (preg_match('/^#(?:[0-9a-f]{3}([0-9a-f])|[0-9a-f]{6}([0-9a-f]{2}))$/', $colour, $m)) {
        return isset($m[2]) ? hexdec($m[2]) / 255 : hexdec($m[1]) / 15;
    }

    if (preg_match('/^(?:rgb|hsl)a?\((?:[^,\/]+,[^,\/]+,[^,\/]+,|[^,\/]+\/)([^,\/]+)\)$/', $colour, $m)) {
        return ws_canvas_words_alpha($m[1]);
    }

    return 1.0;
}

/**
 * The same of a drawn layer: its line's opacity, else its fill's, a
 * gradient's at its weakest stop. From a Soft edge of 20 the blur eats a
 * quarter of the shorter side and the shape is a glow. Pure.
 *
 * @param array $layer
 * @return float
 */
function ws_canvas_check_layer_paint($layer)
{
    if ((pg_image_draw_number($layer, 'soft', 0, 100, 0) ?? 0) >= 20) {
        return 0.0;
    }

    if ((float) ($layer['stroke'] ?? 1) > 0) {
        return 1.0;
    }

    $fill = $layer['fill'] ?? '';

    if (in_array($fill, array('', 'none'), true)) {
        return 0.0;
    }

    if (($fill === 'gradient') && is_array($layer['grad']['stops'] ?? null)) {
        $weakest = 1.0;

        foreach ($layer['grad']['stops'] as $stop) {
            $weakest = is_array($stop) ? min($weakest, pg_image_draw_number($stop, 'alpha', 0, 1, 1) ?? 1.0) : $weakest;
        }

        return $weakest;
    }

    // The light fill, as pg_image_draw_canvas() lays it.
    return ($fill === 'soft') ? 0.28 : 1.0;
}

/**
 * A text element's words and their box in its own space, the letters
 * estimated a little short. A text whose letters are placed one by one, or
 * by a baseline or a path, is not judged: null.
 *
 * @param DOMElement $node baked
 * @return array|null words, box, size, align, lines
 */
function ws_canvas_check_text($node)
{
    $runs = 0;

    foreach (array_merge(array($node), iterator_to_array($node->getElementsByTagName('*'))) as $part) {
        if (!in_array($part->localName, array('text', 'tspan'), true) || $part->hasAttribute('textLength') || $part->hasAttribute('rotate')
            || !in_array(strtolower(ws_canvas_words_look($part, 'writing-mode')), array('', 'horizontal-tb', 'lr', 'lr-tb'), true) || preg_match('/[\d][\s,]+[-\d.]/', trim($part->getAttribute('x')))) {
            return null;
        }

        foreach ($part->childNodes as $child) {
            $runs += (($child instanceof DOMText) && (trim($child->data) !== '')) ? 1 : 0;
        }
    }

    $words = trim(preg_replace('/\s+/u', ' ', $node->textContent));
    $box = ($words === '') ? null : ws_canvas_split_text_box($node);

    if (!$box) {
        return null;
    }

    $size = ws_canvas_split_number(ws_canvas_split_inherited($node, 'font-size')) ?: 16.0;
    $anchor = ws_canvas_split_inherited($node, 'text-anchor');
    $weight = strtolower(ws_canvas_split_inherited($node, 'font-weight'));
    // The estimate counts half a size a letter; the letters' own shares
    // correct it.
    $gap = ws_canvas_split_number(ws_canvas_split_inherited($node, 'letter-spacing'));
    $flat = mb_strlen($words) * 0.5 * $size;
    $own = pg_pptx_canvas_measure($words, array('size' => $size, 'weight' => ($weight === 'bold') ? 700 : (int) $weight,
        'spacing' => $gap / $size)) - $gap;
    $free = ($box[2] - $box[0]) * (1 - $own / $flat);
    $left = ($anchor === 'middle') ? 0.5 : (($anchor === 'end') ? 1 : 0);
    $box = array($box[0] + $free * $left, $box[1], $box[2] - $free * (1 - $left), $box[3]);

    return array('words' => $words, 'box' => $box, 'size' => $size, 'align' => ($anchor === 'middle') ? 'center' : (($anchor === 'end') ? 'right' : 'left'),
        'lines' => max(1, (int) round(($box[3] - $box[1]) / ($size * 1.25))));
}

/**
 * How far words may run over before it counts: two pixels, or a fiftieth of
 * their length. Pure.
 *
 * @param float $length
 * @return float
 */
function ws_canvas_check_slack($length)
{
    return max(2.0, $length * 0.02);
}

/**
 * Words that run past the artboard's edge. Pure.
 *
 * @param float[] $box
 * @param float   $w
 * @param float   $h
 * @return array kind, by; empty when they stay on it
 */
function ws_canvas_check_edge($box, $w, $h)
{
    $x = max(-$box[0], $box[2] - $w);
    $y = max(-$box[1], $box[3] - $h);
    // A line's own room above and below its letters may cross the edge.
    $over = max(($x > ws_canvas_check_slack($box[2] - $box[0])) ? $x : 0, ($y > max(2.0, ($box[3] - $box[1]) * 0.2)) ? $y : 0);

    return ($over > 0) ? array('kind' => 'edge', 'by' => (int) round($over)) : array();
}

/**
 * Words wider or taller than the box they stand in: the topmost shape under
 * them that holds the point they are laid from and enough of them to be
 * their box. A marker's stroke, a stripe, a dot, a circle the artboard's
 * edge cuts and a panel that runs from edge to edge are behind words, not
 * around them. Pure.
 *
 * @param array[] $pieces
 * @param int     $n the words' place in it
 * @param float   $w
 * @param float   $h
 * @return array kind, other, other_name, by; empty when they fit
 */
function ws_canvas_check_holder($pieces, $n, $w, $h)
{
    $words = $pieces[$n];
    $t = $words['box'];
    $wide = $t[2] - $t[0];
    $tall = $t[3] - $t[1];

    if (!$words['straight'] || ($wide <= 0) || ($tall <= 0)) {
        return array();
    }

    $from = ($words['align'] === 'center') ? ($t[0] + $t[2]) / 2 : (($words['align'] === 'right') ? $t[2] - 1 : $t[0] + 1);
    $middle = ($t[1] + $t[3]) / 2;

    for ($i = $n - 1; $i >= 0; $i--) {
        $b = $pieces[$i]['box'];

        if (!$pieces[$i]['holds'] || ($from < $b[0]) || ($from > $b[2]) || ($middle < $b[1]) || ($middle > $b[3])) {
            continue;
        }

        // A round shape the edge cuts is a sun or a blob of the ground.
        if ($pieces[$i]['round'] && (($b[0] < -1) || ($b[1] < -1) || ($b[2] > $w + 1) || ($b[3] > $h + 1))) {
            continue;
        }

        $across = ($b[0] <= 1) && ($b[2] >= $w - 1);
        $down = ($b[1] <= 1) && ($b[3] >= $h - 1);

        if ($across || $down) {
            return array();
        }

        $share = (min($t[2], $b[2]) - max($t[0], $b[0])) / $wide;

        if (($b[3] - $b[1] < 1.3 * $words['size']) || ($share < (($words['align'] === 'center') ? 0.4 : 0.3))) {
            continue;
        }

        $x = max($b[0] - $t[0], $t[2] - $b[2]);
        $y = max($b[1] - $t[1], $t[3] - $b[3]);
        $other = array('other' => $pieces[$i]['fault']['layer'], 'other_name' => ($pieces[$i]['fault']['layer'] === $words['fault']['layer']) ? '' : $pieces[$i]['fault']['name']);

        if ($x > ws_canvas_check_slack($wide)) {
            return array('kind' => 'wide', 'by' => (int) round(max($wide - ($b[2] - $b[0]), $x))) + $other;
        }

        // One line's own room may reach over a flat button.
        if (($words['lines'] > 1) && ($y > max(2.0, $words['size'] * 0.3))) {
            return array('kind' => 'tall', 'by' => (int) round(max($tall - ($b[3] - $b[1]), $y))) + $other;
        }

        return array();
    }

    return array();
}

/**
 * A layer, or a drawing's words, wholly under one solid box laid over it.
 * A ground under another ground hides nothing drawn. Pure.
 *
 * @param array[] $pieces
 * @param int     $n
 * @param float   $w
 * @param float   $h
 * @return array kind, other, other_name; empty when something of it shows
 */
function ws_canvas_check_covered($pieces, $n, $w, $h)
{
    $b = $pieces[$n]['box'];

    if (($pieces[$n]['inside'] && !$pieces[$n]['text']) || (($b[0] <= 1) && ($b[1] <= 1) && ($b[2] >= $w - 1) && ($b[3] >= $h - 1))) {
        return array();
    }

    for ($i = $n + 1; $i < count($pieces); $i++) {
        $s = $pieces[$i]['solid'];
        $own = ($pieces[$i]['at'] === $pieces[$n]['at']);

        if ($s && (!$own || $pieces[$n]['inside']) && ($b[0] >= $s[0] - 0.5) && ($b[1] >= $s[1] - 0.5) && ($b[2] <= $s[2] + 0.5) && ($b[3] <= $s[3] + 0.5)) {
            return array('kind' => 'covered', 'other' => $pieces[$i]['fault']['layer'], 'other_name' => $own ? '' : $pieces[$i]['fault']['name']);
        }
    }

    return array();
}

/**
 * A layer's name as the editor's outline shows it (layerName()): its own,
 * else a text's words or a drawing's kind, else its own kind, numbered by
 * the ids when there are more of the kind.
 *
 * @param array   $layer
 * @param array[] $layers the scene's
 * @return string
 */
function ws_canvas_check_layer_name($layer, $layers)
{
    if (is_string($layer['name'] ?? null) && ($layer['name'] !== '')) {
        return $layer['name'];
    }

    $kinds = array(
        'text' => lang('Text'), 'rect' => lang('Box'), 'ellipse' => lang('Ellipse'), 'line' => lang('Line'), 'arrow' => lang('Arrow'), 'image' => lang('Picture'),
        'svg' => lang('SVG element'), 'path' => lang('Vector path'), 'pen' => lang('Pen'), 'frame' => lang('Picture frame'), 'data' => lang('Data'),
        'glyph' => lang('Icon or emoji'), 'triangle' => lang('Triangle'), 'polygon' => lang('Polygon'), 'star' => lang('Star'), 'bubble' => lang('Bubble'), 'sticker' => lang('Sticker'),
    );
    $type = (string) ($layer['type'] ?? '');
    $label = $kinds[$type] ?? $type;

    if ($type === 'svg') {
        $parts = array('path' => lang('Path'), 'rect' => lang('Rectangle'), 'circle' => lang('Circle'), 'ellipse' => lang('Ellipse'), 'line' => lang('Line'),
            'polyline' => lang('Polyline'), 'polygon' => lang('Polygon'), 'text' => lang('Text'), 'g' => lang('Group'), 'image' => lang('Picture'), 'kept' => lang('Kept element'));
        $file = is_string($layer['fileName'] ?? null) ? $layer['fileName'] : '';

        return ($file !== '') ? $file : ($parts[(string) ($layer['kind'] ?? '')] ?? $label);
    }

    // A text without a name goes by its words.
    if ($type === 'text') {
        $words = trim(preg_replace('/\s+/u', ' ', (string) ($layer['text'] ?? '')));

        if ($words !== '') {
            return (mb_strlen($words) > 32) ? mb_substr($words, 0, 31) . '…' : $words;
        }
    }

    $same = array();

    foreach ($layers as $at => $one) {
        if (($one['type'] ?? '') === $type) {
            $id = (string) ($one['id'] ?? '');
            $same[] = array('id' => $id, 'n' => preg_match('/^l(\d+)$/', $id, $m) ? (int) $m[1] : -1, 'at' => $at);
        }
    }

    if (count($same) < 2) {
        return $label;
    }

    usort($same, function ($a, $b) {
        if (($a['n'] < 0) || ($b['n'] < 0) || ($a['n'] === $b['n'])) {
            return ((int) ($a['n'] < 0) - (int) ($b['n'] < 0)) ?: ($a['at'] - $b['at']);
        }

        return $a['n'] - $b['n'];
    });

    return $label . ' ' . (array_search((string) ($layer['id'] ?? ''), array_column($same, 'id'), true) + 1);
}

/**
 * What the server's own fonts measure of a text layer: its drawn width and
 * height, null where it would not draw it. For ws_canvas_check().
 *
 * @param array $layer
 * @return array|null
 */
function ws_canvas_check_server_measure($layer)
{
    static $can = null;

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/picture_server_draw.php');
    $can = ($can === null) ? pg_image_draw_can() : $can;

    return pg_picture_tr_server_layout(array('x' => 0, 'y' => 0, 'rot' => 0, 'grp' => null, 'gfx' => null) + $layer, $can);
}

/**
 * The warnings an API answer carries about a canvas's drawing: its empty
 * picture frames, then what the check found.
 *
 * @param mixed $doc
 * @return string[]
 */
function ws_canvas_check_warnings($doc)
{
    return array_merge(ws_canvas_empty_frames_warnings(ws_canvas_empty_frames($doc)), ws_canvas_check_lines(ws_canvas_check($doc, 'ws_canvas_check_server_measure'), true));
}
