<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - a canvas made from SVG on the server, for an agent that draws
 * by writing SVG (api_canvas.php). The document is built the way the image
 * editor's Import builds its layer (svgImport() in pg_image_editor_svg.js,
 * with M.svgRoot(), M.svgIdMap(), M.svgRenameValue() and M.svgRenameCss() of
 * pg_image_editor_model.js ported here): an artboard from the root's width,
 * height and view box within the editor's sizes, one imported svg layer
 * covering it. The canvas's file starts as a blank picture of the
 * artboard's fill and the document is marked picture: pending; the server
 * draws it at once where it can (canvas_draw.php, marked picture: server),
 * and a member's browser draws it otherwise, or again over the server's.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/svg_sanitize.php');

/**
 * The largest SVG an agent may send for a canvas, in bytes.
 *
 * @return int
 */
function ws_canvas_svg_max_bytes()
{
    return 1048576;
}

/**
 * The editor's artboard sides (SIZE_MIN, SIZE_MAX of the model).
 *
 * @return int[] min, max
 */
function ws_canvas_svg_sides()
{
    return array(16, 8000);
}

/**
 * The presentation attributes a root passes down to its children
 * (SVG_INHERITED of pg_image_editor_model.js).
 *
 * @return string[]
 */
function ws_canvas_svg_inherited()
{
    return array('fill', 'fill-opacity', 'fill-rule', 'stroke', 'stroke-width', 'stroke-opacity', 'stroke-linecap', 'stroke-linejoin',
        'stroke-miterlimit', 'stroke-dasharray', 'stroke-dashoffset', 'font-family', 'font-size', 'font-weight', 'font-style', 'font-variant',
        'font-stretch', 'text-anchor', 'color', 'clip-rule', 'visibility', 'letter-spacing', 'word-spacing', 'text-decoration',
        'dominant-baseline', 'direction', 'writing-mode', 'paint-order', 'shape-rendering', 'text-rendering', 'image-rendering',
        'marker-start', 'marker-mid', 'marker-end', 'color-interpolation-filters');
}

/**
 * What a root's look says of the drawing as a whole, not of each child
 * (SVG_WHOLE of pg_image_editor_model.js).
 *
 * @return string[]
 */
function ws_canvas_svg_whole()
{
    return array('opacity', 'clip-path', 'mask', 'filter');
}

/**
 * The look a drawing's root gives it: its presentation attributes, over
 * them the rules of the style sheet that name the root itself (by its id,
 * its classes or both), over those its style attribute. Pure;
 * M.svgRootLook().
 *
 * @param array  $attributes the root's, name => value
 * @param string $css        the text of its style sheets, sanitized
 * @return array name => value, of ws_canvas_svg_inherited() and
 *               ws_canvas_svg_whole() alone
 */
function ws_canvas_svg_root_look($attributes, $css)
{
    $names = array_merge(ws_canvas_svg_inherited(), ws_canvas_svg_whole());
    $id = (string) ($attributes['id'] ?? '');
    $classes = preg_split('/\s+/', trim((string) ($attributes['class'] ?? '')));
    $look = array();
    $put = function ($text) use (&$look, $names) {
        foreach (explode(';', (string) $text) as $declaration) {
            $parts = explode(':', $declaration, 2);
            $name = strtolower(trim($parts[0]));
            $value = trim(preg_replace('/!\s*important\s*$/i', '', $parts[1] ?? ''));

            if (($value !== '') && in_array($name, $names, true)) {
                $look[$name] = $value;
            }
        }
    };

    foreach ($names as $name) {
        if (isset($attributes[$name])) {
            $look[$name] = (string) $attributes[$name];
        }
    }

    preg_match_all('/([^{}]+)\{([^{}]*)\}/', (string) $css, $rules, PREG_SET_ORDER);

    foreach ($rules as $rule) {
        foreach (explode(',', $rule[1]) as $selector) {
            $selector = trim($selector);

            // The sanitizer writes a rule on a class of the root under the
            // root's id too ("#id .icon").
            if ($id !== '') {
                $selector = preg_replace('/^(?:#' . preg_quote($id, '/') . ')+\s+/', '', $selector);
            }

            if (!preg_match('/^(?:#([a-zA-Z0-9_-]+))?((?:\.[a-zA-Z0-9_-]+)*)$/', $selector, $m) || ($selector === '')) {
                continue;
            }

            if ((($m[1] === '') || ($m[1] === $id)) && !array_diff(array_filter(explode('.', $m[2]), 'strlen'), $classes)) {
                $put($rule[2]);
                break;
            }
        }
    }

    $put($attributes['style'] ?? '');

    return $look;
}

/**
 * An opacity as written (a number or a percentage) from 0 to 1, 1 for
 * anything else. Pure; M.svgOpacity().
 *
 * @param mixed $value
 * @return float|int
 */
function ws_canvas_svg_opacity($value)
{
    if (!preg_match('/^\s*([0-9]*\.?[0-9]+)\s*(%?)\s*$/', (string) $value, $m)) {
        return 1;
    }

    $share = (float) $m[1] / (($m[2] === '%') ? 100 : 1);

    return ($share >= 1) ? 1 : $share;
}

/**
 * The look of a parsed drawing's root (ws_canvas_svg_root_look()).
 *
 * @param DOMElement $root
 * @return array name => value
 */
function ws_canvas_svg_look($root)
{
    $attributes = array();
    $css = '';

    foreach ($root->attributes as $attribute) {
        $attributes[$attribute->nodeName] = $attribute->value;
    }

    foreach ($root->getElementsByTagName('style') as $sheet) {
        $css .= $sheet->textContent . "\n";
    }

    return ws_canvas_svg_root_look($attributes, $css);
}

/**
 * A length of an SVG root in pixels (px, unitless or pt/pc/in/cm/mm), 0 for
 * a percentage or nothing. Pure; M.svgLength().
 *
 * @param mixed $value
 * @return float
 */
function ws_canvas_svg_length($value)
{
    $units = array('px' => 1, 'pt' => 4 / 3, 'pc' => 16, 'in' => 96, 'cm' => 96 / 2.54, 'mm' => 96 / 25.4);

    if (!preg_match('/^\s*([0-9]*\.?[0-9]+(?:e[-+]?[0-9]+)?)\s*(px|pt|pc|in|cm|mm)?\s*$/i', (string) $value, $m)) {
        return 0.0;
    }

    return (float) $m[1] * (isset($m[2]) && ($m[2] !== '') ? $units[strtolower($m[2])] : 1);
}

/**
 * The numbers of a list attribute (viewBox). Pure; M.svgNumbers().
 *
 * @param mixed $value
 * @return float[]
 */
function ws_canvas_svg_numbers($value)
{
    preg_match_all('/[-+]?(?:[0-9]*\.[0-9]+|[0-9]+\.?)(?:e[-+]?[0-9]+)?/i', (string) $value, $m);

    return array_map('floatval', $m[0]);
}

/**
 * A length attribute (or a list of them) with its units and percentages as
 * plain numbers, a percentage as its share of $whole; what is no such
 * length (ems, words), and a percentage where $whole is null, as it is.
 * Pure; M.svgPlain().
 *
 * @param mixed      $value
 * @param float|null $whole
 * @return string
 */
function ws_canvas_svg_units($value, $whole)
{
    $value = (string) $value;

    if (!preg_match('/[0-9](?:%|px|pt|pc|in|cm|mm)/i', $value)) {
        return $value;
    }

    $units = array('' => 1, 'px' => 1, 'pt' => 4 / 3, 'pc' => 16, 'in' => 96, 'cm' => 96 / 2.54, 'mm' => 96 / 25.4);
    $out = array();

    foreach (preg_split('/[\s,]+/', trim($value)) as $one) {
        if (!preg_match('/^([-+]?[0-9]*\.?[0-9]+(?:e[-+]?[0-9]+)?)(%|px|pt|pc|in|cm|mm)?$/i', $one, $m) || ((($m[2] ?? '') === '%') && ($whole === null))) {
            return $value;
        }

        $unit = strtolower($m[2] ?? '');
        $n = floor((float) $m[1] * (($unit === '%') ? $whole / 100 : $units[$unit]) * 1e6 + 0.5) / 1e6;
        $text = rtrim(rtrim(sprintf('%.6F', $n), '0'), '.');
        $out[] = ($text === '-0') ? '0' : $text;
    }

    return implode(' ', $out);
}

/**
 * The length attributes a drawing's elements are placed and sized by, and
 * what their percentages are of: the width, the height or the diagonal
 * (SVG_LENGTHS of pg_image_editor_model.js).
 *
 * @return array name => 0, 1 or 2
 */
function ws_canvas_svg_lengths()
{
    return array('x' => 0, 'x1' => 0, 'x2' => 0, 'cx' => 0, 'fx' => 0, 'rx' => 0, 'dx' => 0, 'width' => 0, 'y' => 1, 'y1' => 1, 'y2' => 1, 'cy' => 1, 'fy' => 1,
        'ry' => 1, 'dy' => 1, 'height' => 1, 'r' => 2, 'stroke-width' => 2, 'stroke-dashoffset' => 2);
}

/**
 * The lengths below a drawing's node as plain numbers of its space: moved
 * into a layer, a percentage would be of another size than the file's.
 * resolveUnits() in pg_image_editor_svg.js.
 *
 * @param DOMElement $node
 * @param array|null $view the width and height percentages are of; null
 *                         inside what is measured by a box of its own
 */
function ws_canvas_svg_resolve($node, $view)
{
    $lengths = ws_canvas_svg_lengths();
    $whole = $view ? array($view[0], $view[1], sqrt(($view[0] * $view[0] + $view[1] * $view[1]) / 2)) : array(null, null, null);
    // Which attribute says that an element's own lengths, or its content's,
    // are shares of what it is used on, and what holds without it.
    $own = array('linearGradient' => 'gradientUnits', 'radialGradient' => 'gradientUnits', 'pattern' => 'patternUnits', 'mask' => 'maskUnits', 'filter' => 'filterUnits');
    $content = array('clipPath' => 'clipPathUnits', 'mask' => 'maskContentUnits', 'pattern' => 'patternContentUnits', 'filter' => 'primitiveUnits');

    foreach ($node->childNodes as $child) {
        if (!($child instanceof DOMElement)) {
            continue;
        }

        $name = $child->localName;
        $shares = isset($own[$name]) && ($child->getAttribute($own[$name]) !== 'userSpaceOnUse');

        foreach ($lengths as $attribute => $axis) {
            if ($child->hasAttribute($attribute)) {
                $child->setAttribute($attribute, ws_canvas_svg_units($child->getAttribute($attribute), $shares ? null : $whole[$axis]));
            }
        }

        if ($child->hasAttribute('font-size')) {
            $child->setAttribute('font-size', ws_canvas_svg_units($child->getAttribute('font-size'), null));
        }

        if ($child->hasAttribute('style')) {
            $child->setAttribute('style', preg_replace_callback('/((?:^|;)\s*(font-size|stroke-width|stroke-dashoffset)\s*:\s*)([^;!]*[^;!\s])/i', function ($m) use ($whole) {
                $size = ws_canvas_svg_units($m[3], (strtolower($m[2]) === 'font-size') ? null : $whole[2]);

                return $m[1] . $size . (($size !== $m[3]) ? 'px' : '');
            }, $child->getAttribute('style')));
        }

        $inner = $view;

        if (in_array($name, array('svg', 'symbol', 'marker', 'pattern'), true)) {
            $vb = ws_canvas_svg_numbers($child->getAttribute('viewBox'));

            if ((count($vb) === 4) && ($vb[2] > 0) && ($vb[3] > 0)) {
                $inner = array($vb[2], $vb[3]);
            } elseif ($name === 'svg') {
                $inner = $view ? array(ws_canvas_svg_length($child->getAttribute('width')) ?: $view[0], ws_canvas_svg_length($child->getAttribute('height')) ?: $view[1]) : null;
            } elseif ($name !== 'pattern') {
                $inner = null;
            }
        }

        if (isset($content[$name]) && ($child->getAttribute($content[$name]) === 'objectBoundingBox')) {
            $inner = null;
        }

        ws_canvas_svg_resolve($child, $inner);
    }
}

/**
 * Two matrices multiplied, as M.mul() does ([a, b, c, d, e, f]). Pure.
 *
 * @param float[] $a
 * @param float[] $b
 * @return float[]
 */
function ws_canvas_svg_mul($a, $b)
{
    return array(
        $a[0] * $b[0] + $a[2] * $b[1], $a[1] * $b[0] + $a[3] * $b[1],
        $a[0] * $b[2] + $a[2] * $b[3], $a[1] * $b[2] + $a[3] * $b[3],
        $a[0] * $b[4] + $a[2] * $b[5] + $a[4], $a[1] * $b[4] + $a[3] * $b[5] + $a[5],
    );
}

/**
 * An SVG root's artboard (w, h: whole pixels within the editor's sizes) and
 * the matrix from its view box to the artboard, the view box fitted as
 * preserveAspectRatio says: centred keeping its ratio unless told otherwise.
 * Pure; M.svgRoot().
 *
 * @param mixed $width
 * @param mixed $height
 * @param mixed $view_box
 * @param mixed $ratio    the preserveAspectRatio attribute
 * @return array w, h, m, view: the width and height its percentages are of
 */
function ws_canvas_svg_root($width, $height, $view_box, $ratio = '')
{
    list($min, $max) = ws_canvas_svg_sides();
    $vb = ws_canvas_svg_numbers($view_box);
    $w = ws_canvas_svg_length($width);
    $h = ws_canvas_svg_length($height);
    $vb = ((count($vb) === 4) && ($vb[2] > 0) && ($vb[3] > 0)) ? $vb : null;

    if (!$w && !$h) {
        $w = $vb ? $vb[2] : 300;
        $h = $vb ? $vb[3] : 150;
    } elseif (!$w) {
        $w = $vb ? $h * $vb[2] / $vb[3] : $h;
    } elseif (!$h) {
        $h = $vb ? $w * $vb[3] / $vb[2] : $w;
    }

    // Math.round() rounds a half up.
    $aw = (int) floor(min(max($w, $min), $max) + 0.5);
    $ah = (int) floor(min(max($h, $min), $max) + 0.5);

    if (!$vb) {
        return array('w' => $aw, 'h' => $ah, 'm' => array($aw / $w, 0, 0, $ah / $h, 0, 0), 'view' => array($w, $h));
    }

    $fit = preg_match('/^\s*(none|x(Min|Mid|Max)Y(Min|Mid|Max))(?:\s+(meet|slice))?\s*$/', (string) $ratio, $m) ? $m : array('', '', 'Mid', 'Mid');
    $kx = $aw / $vb[2];
    $ky = $ah / $vb[3];

    if ($fit[1] === 'none') {
        return array('w' => $aw, 'h' => $ah, 'm' => array($kx, 0, 0, $ky, -$vb[0] * $kx, -$vb[1] * $ky), 'view' => array($vb[2], $vb[3]));
    }

    $share = array('Min' => 0, 'Mid' => 0.5, 'Max' => 1);
    $k = (($fit[4] ?? '') === 'slice') ? max($kx, $ky) : min($kx, $ky);

    return array('w' => $aw, 'h' => $ah, 'm' => array($k, 0, 0, $k, ($aw - $vb[2] * $k) * $share[$fit[2]] - $vb[0] * $k, ($ah - $vb[3] * $k) * $share[$fit[3]] - $vb[1] * $k), 'view' => array($vb[2], $vb[3]));
}

/**
 * A matrix as a transform attribute, each number to six places as the
 * editor writes it. Pure; M.svgMatrixText().
 *
 * @param float[] $m
 * @return string
 */
function ws_canvas_svg_matrix_text($m)
{
    $parts = array();

    foreach ($m as $n) {
        $n = floor($n * 1e6 + 0.5) / 1e6;
        $text = rtrim(rtrim(sprintf('%.6F', $n), '0'), '.');
        $parts[] = ($text === '-0') ? '0' : $text;
    }

    return 'matrix(' . implode(' ', $parts) . ')';
}

/**
 * New ids for an imported SVG's ids, none of them already taken: each gets
 * the prefix i<n>- with the smallest n that clashes with nothing. Pure;
 * M.svgIdMap().
 *
 * @param string[] $ids
 * @param string[] $taken
 * @return array id => new id
 */
function ws_canvas_svg_id_map($ids, $taken)
{
    $list = array();

    foreach ((array) $ids as $id) {
        $id = (string) $id;

        if (($id !== '') && !in_array($id, $list, true)) {
            $list[] = $id;
        }
    }

    $used = array_flip(array_map('strval', (array) $taken));
    $n = 1;

    while (true) {
        $clash = false;

        foreach ($list as $id) {
            if (isset($used['i' . $n . '-' . $id])) {
                $clash = true;
                break;
            }
        }

        if (!$clash) {
            break;
        }

        $n++;
    }

    $map = array();

    foreach ($list as $id) {
        $map[$id] = 'i' . $n . '-' . $id;
    }

    return $map;
}

/**
 * An attribute value with its references renamed: a whole "#id" of a link
 * (href; anywhere else it is a colour such as #add) and every url(#id).
 * Pure; M.svgRenameValue().
 *
 * @param string $value
 * @param array  $map
 * @param bool   $link  false for an attribute that is no href
 * @return string
 */
function ws_canvas_svg_rename_value($value, $map, $link = true)
{
    $value = (string) $value;

    if ($link && preg_match('/^\s*#(\S+)\s*$/', $value, $whole) && array_key_exists($whole[1], $map)) {
        return '#' . $map[$whole[1]];
    }

    return preg_replace_callback('/url\(\s*([\'"]?)#([^\'")\s]+)\1\s*\)/', function ($m) use ($map) {
        return array_key_exists($m[2], $map) ? 'url(' . $m[1] . '#' . $map[$m[2]] . $m[1] . ')' : $m[0];
    }, $value);
}

/**
 * A style sheet with its references renamed: #id in the selectors and
 * url(#id) in the declarations; a colour such as #fff inside a rule is left
 * alone. Pure; M.svgRenameCss().
 *
 * @param string $text
 * @param array  $map
 * @return string
 */
function ws_canvas_svg_rename_css($text, $map)
{
    $text = (string) $text;
    $out = '';
    $depth = 0;
    $from = 0;
    $length = strlen($text);

    for ($i = 0; $i <= $length; $i++) {
        $c = ($i < $length) ? $text[$i] : '';

        if (($i === $length) || ($c === '{') || ($c === '}')) {
            $part = (string) substr($text, $from, $i - $from);

            $out .= ($depth > 0) ? ws_canvas_svg_rename_value($part, $map) : preg_replace_callback('/#(-?[_a-zA-Z][-_a-zA-Z0-9]*)/', function ($m) use ($map) {
                return array_key_exists($m[1], $map) ? '#' . $map[$m[1]] : $m[0];
            }, $part);
            $out .= $c;
            $depth = max(0, $depth + (($c === '{') ? 1 : (($c === '}') ? -1 : 0)));
            $from = $i + 1;
        }
    }

    return $out;
}

/**
 * Renames ids and the references to them in an element and below.
 *
 * @param DOMElement $node
 * @param array      $map
 */
function ws_canvas_svg_rename_ids($node, $map)
{
    $nodes = array($node);

    foreach ($node->getElementsByTagName('*') as $child) {
        $nodes[] = $child;
    }

    foreach ($nodes as $n) {
        $attributes = array();

        foreach ($n->attributes as $attribute) {
            $attributes[] = $attribute;
        }

        foreach ($attributes as $a) {
            $value = $a->value;
            $next = ($a->localName === 'id') && ($a->namespaceURI === null)
                ? (array_key_exists($value, $map) ? $map[$value] : $value)
                : ws_canvas_svg_rename_value($value, $map, $a->localName === 'href');

            if ($next === $value) {
                continue;
            }

            if ($a->namespaceURI) {
                $n->setAttributeNS($a->namespaceURI, $a->nodeName, $next);
            } else {
                $n->setAttribute($a->nodeName, $next);
            }
        }

        if ($n->localName === 'style') {
            $n->textContent = ws_canvas_svg_rename_css($n->textContent, $map);
        }
    }
}

/**
 * Is there something to see among an SVG root's children: an element that
 * is no definition, style or description?
 *
 * @param DOMElement $root
 * @return bool
 */
function ws_canvas_svg_draws($root)
{
    $quiet = array('defs', 'style', 'title', 'desc', 'metadata', 'linearGradient', 'radialGradient', 'pattern', 'clipPath', 'mask', 'marker', 'filter', 'symbol');

    foreach ($root->childNodes as $child) {
        if (($child instanceof DOMElement) && !in_array($child->localName, $quiet, true)) {
            return true;
        }
    }

    return false;
}

/**
 * The layer an SVG makes, as the editor's Import makes it, sized to cover
 * the artboard: an outer group carrying the root's id (the scope of its
 * sanitized style rules), an inner group with the view box's matrix and the
 * root's inherited paint. Ids are renamed against the ids already taken.
 *
 * @param string   $svg   sanitized (pg_svg_sanitize())
 * @param string[] $taken ids the document already holds
 * @return array|null w, h (the artboard the SVG asks for), layer; null when
 *                    it does not parse or draws nothing
 */
function ws_canvas_svg_layer($svg, $taken = array())
{
    $source = new DOMDocument();
    $errors = libxml_use_internal_errors(true);
    $loaded = $source->loadXML((string) $svg, LIBXML_NONET | LIBXML_COMPACT);
    libxml_clear_errors();
    libxml_use_internal_errors($errors);
    $root = $loaded ? $source->documentElement : null;

    if (!$root || ($root->localName !== 'svg') || !ws_canvas_svg_draws($root)) {
        return null;
    }

    if ($root->getAttribute('id') === '') {
        $root->setAttribute('id', 'svg');
    }

    $ids = array($root->getAttribute('id'));

    foreach ($root->getElementsByTagName('*') as $node) {
        if ($node->hasAttribute('id')) {
            $ids[] = $node->getAttribute('id');
        }
    }

    ws_canvas_svg_rename_ids($root, ws_canvas_svg_id_map($ids, $taken));

    $size = ws_canvas_svg_root($root->getAttribute('width'), $root->getAttribute('height'), $root->getAttribute('viewBox'), $root->getAttribute('preserveAspectRatio'));
    ws_canvas_svg_resolve($root, $size['view']);
    $out = new DOMDocument('1.0', 'UTF-8');
    $top = $out->createElementNS('http://www.w3.org/2000/svg', 'g');
    $inner = $out->createElementNS('http://www.w3.org/2000/svg', 'g');

    $out->appendChild($top);
    $top->setAttribute('id', $root->getAttribute('id'));
    $inner->setAttribute('transform', ws_canvas_svg_matrix_text($size['m']));

    foreach (ws_canvas_svg_look($root) as $name => $value) {
        $inner->setAttribute($name, $value);
    }

    foreach ($root->childNodes as $child) {
        if (($child instanceof DOMElement) && !in_array($child->localName, array('title', 'desc', 'metadata'), true)) {
            $inner->appendChild($out->importNode($child, true));
        }
    }

    $top->appendChild($inner);
    $markup = $out->saveXML($top);

    if (!is_string($markup) || ($markup === '')) {
        return null;
    }

    return array(
        'w'     => $size['w'],
        'h'     => $size['h'],
        'layer' => array(
            'type'     => 'svg',
            'kind'     => 'g',
            'imported' => true,
            'markup'   => $markup,
            'vb'       => array('x' => 0, 'y' => 0, 'w' => $size['w'], 'h' => $size['h']),
            'x'        => 0,
            'y'        => 0,
            'w'        => $size['w'],
            'h'        => $size['h'],
            'rot'      => 0,
            'opacity'  => 1,
        ),
    );
}

/**
 * An artboard's fill as a canvas keeps it: #rrggbb (lower case) or
 * transparent; white when none was given; null when it is neither. Pure.
 *
 * @param mixed $value
 * @return string|null
 */
function ws_canvas_svg_background($value)
{
    if (($value === null) || ($value === '')) {
        return '#ffffff';
    }

    if (!is_string($value)) {
        return null;
    }

    $value = strtolower(trim($value));

    return (($value === 'transparent') || preg_match('/^#[0-9a-f]{6}$/', $value)) ? $value : null;
}

/**
 * A canvas document made from an agent's SVG, as the editor's Import would
 * make it on an artboard of the SVG's size: sanitized (pg_svg_sanitize()),
 * refused when nothing is left of it, when it is over 1 MB or when the
 * document could not be kept (a picture inside it as a data: URL). The
 * document is marked picture: pending: its PNG is drawn by a member's
 * browser. Pure but for the sanitizer.
 *
 * With split the SVG becomes a layer per top-level element, as Break
 * apart makes them (canvas_split.php); with the word words its texts and
 * pictures come apart from the art (canvas_split_words.php).
 *
 * @param mixed $svg
 * @param mixed $background #rrggbb, transparent, or empty for white
 * @param bool|string $split
 * @param callable|null $resolve with split or words: a picture's href => the file it
 *                               names (ws_canvas_split_file()) or null
 * @return array error ('' or too_large, empty, background, not_kept), doc (object or null);
 *               with words also words (ws_canvas_words_report())
 */
function ws_canvas_from_svg($svg, $background = '', $split = false, $resolve = null)
{
    $fail = function ($error) {
        return array('error' => $error, 'doc' => null);
    };

    $fill = ws_canvas_svg_background($background);

    if ($fill === null) {
        return $fail('background');
    }

    if (!is_string($svg) || (trim($svg) === '')) {
        return $fail('empty');
    }

    if (strlen($svg) > ws_canvas_svg_max_bytes()) {
        return $fail('too_large');
    }

    if ($split) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/canvas_split_words.php');
        $parts = ($split === 'words') ? ws_canvas_words_svg($svg, array(), $resolve) : ws_canvas_split_svg($svg, array(), $resolve);
        $made = $parts ? array('w' => $parts['w'], 'h' => $parts['h']) : null;
    } else {
        $clean = pg_svg_sanitize($svg);
        $made = ($clean === '') ? null : ws_canvas_svg_layer($clean);
    }

    if ($made === null) {
        return $fail('empty');
    }

    $doc = array(
        'v'        => 1,
        'source'   => null,
        'artboard' => array('width' => $made['w'], 'height' => $made['h'], 'background' => $fill),
        'geometry' => array('rot' => 0, 'flipX' => false, 'flipY' => false, 'straighten' => 0, 'crop' => null, 'cropShape' => 'rect', 'output' => null),
        'adjust'   => new stdClass(),
        'filter'   => 'none',
        'frame'    => null,
        'layers'   => array(),
        'picture'  => 'pending',
    );

    if ($split) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/canvas_split.php');
        $doc = ws_canvas_split_into($doc, $parts, array('x' => 0, 'y' => 0, 'w' => $made['w'], 'h' => $made['h'], 'rot' => 0));
    } else {
        $doc['layers'][] = array('id' => 'l0') + $made['layer'];
    }

    $doc = json_decode(json_encode($doc, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));

    if (!is_object($doc) || (ws_canvas_doc_json($doc) === '')) {
        return $fail('not_kept');
    }

    return array('error' => '', 'doc' => $doc) + (($split === 'words') ? array('words' => $parts['report']) : array());
}

/**
 * The words of a refusal of ws_canvas_from_svg().
 *
 * @param string $error
 * @return string
 */
function ws_canvas_from_svg_error_text($error)
{
    switch ($error) {
        case 'too_large':
            return lang('The SVG is larger than 1 MB.');
        case 'background':
            return lang('The background is a colour such as #ffffff, or transparent.');
        case 'not_kept':
            return lang('The canvas could not be kept: a picture is written inside the SVG as data. Send the picture with POST /files and name its address in the image element.');
        case 'layers':
            return lang('layers is words (texts and pictures apart from the art), split (a layer per element) or one.');
        default:
            return lang('Nothing in this SVG can be drawn.');
    }
}

/**
 * A blank PNG of a canvas's size in its fill: one colour of a palette, one
 * bit a pixel, so even the largest artboard stays small and needs no image
 * library. The canvas's file until a member's browser draws the picture.
 * Pure.
 *
 * @param int    $width
 * @param int    $height
 * @param string $fill #rrggbb or transparent
 * @return string the PNG's bytes
 */
function ws_canvas_blank_png($width, $height, $fill)
{
    list($min, $max) = ws_canvas_svg_sides();
    $width = min(max((int) $width, $min), $max);
    $height = min(max((int) $height, $min), $max);
    $transparent = ($fill === 'transparent');
    $rgb = $transparent ? "\xff\xff\xff" : (string) @hex2bin(substr((string) $fill, 1, 6));

    if (strlen($rgb) !== 3) {
        $rgb = "\xff\xff\xff";
    }

    $chunk = function ($type, $data) {
        return pack('N', strlen($data)) . $type . $data . pack('N', crc32($type . $data));
    };

    // Each row: filter 0, then the bits of palette index 0.
    $rows = str_repeat("\x00" . str_repeat("\x00", (int) ceil($width / 8)), $height);

    return "\x89PNG\r\n\x1a\n"
        . $chunk('IHDR', pack('NN', $width, $height) . "\x01\x03\x00\x00\x00")
        . $chunk('PLTE', $rgb)
        . ($transparent ? $chunk('tRNS', "\x00") : '')
        . $chunk('IDAT', gzcompress($rows, 9))
        . $chunk('IEND', '');
}
