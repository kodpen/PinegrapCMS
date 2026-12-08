<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - Tabler Icons on an agent's canvas: the PHP twins of the image
 * editor's Tabler part (the model's TABLER section, pg_image_editor_tabler.js).
 * The icon list is the Sticker tool's own file
 * (assets/canvas/tabler-icons/icons.json, name => path), checked as
 * M.tablerIcons() checks it; a placed icon is the svg path layer
 * M.tablerLayer() makes, and a style changes its colour and stroke width
 * in its markup as M.tablerRepaint() does.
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
 * The icons' own box (TABLER_BOX), the stroke width's range and step in
 * its units (Tabler draws at 2), the share of the board's shorter side a
 * placed icon takes (a fifth, as a Bootstrap icon).
 */
define('WS_CANVAS_TABLER_BOX', 24);
define('WS_CANVAS_TABLER_WIDTH_MIN', 0.5);
define('WS_CANVAS_TABLER_WIDTH_MAX', 3);
define('WS_CANVAS_TABLER_STEP', 0.25);

/**
 * The icons of a decoded file, checked (M.tablerIcons()): a name of
 * [a-z0-9-] up to 60 letters and a path of path commands and numbers only,
 * starting with a move, at most 4000 letters. Pure.
 *
 * @param mixed $data
 * @return array name => path
 */
function ws_canvas_tabler_checked($data)
{
    $icons = (is_array($data) && isset($data['icons']) && is_array($data['icons'])) ? $data['icons'] : array();
    $out = array();

    // A list is no map: its keys are numbers.
    foreach ($icons as $name => $d) {
        if (is_string($name) && preg_match('/^[a-z0-9-]{1,60}$/', $name) && is_string($d) && (strlen($d) <= 4000) && preg_match('/^[Mm][MmLlHhVvCcSsQqTtAaZz0-9.,\s-]*$/', $d)) {
            $out[$name] = $d;
        }
    }

    return $out;
}

/**
 * The Sticker tool's Tabler icons, read once a request.
 *
 * @return array name => path
 */
function ws_canvas_tabler_icons()
{
    static $icons = null;

    if ($icons === null) {
        $icons = ws_canvas_tabler_checked(json_decode((string) @file_get_contents(PG_FUNCTIONS_DIR . '/assets/canvas/tabler-icons/icons.json'), true));
    }

    return $icons;
}

/**
 * The Tabler name an operation asks for: icon written tabler:<name> or
 * ti-<name>, or any name with set tabler; '' for a Bootstrap icon. Pure.
 *
 * @param mixed  $icon
 * @param mixed  $set
 * @return string
 */
function ws_canvas_tabler_name($icon, $set = null)
{
    $icon = is_string($icon) ? strtolower(trim($icon)) : '';

    if (preg_match('/^(tabler:|ti-)(.+)$/', $icon, $m)) {
        return $m[2];
    }

    return ($set === 'tabler') ? $icon : '';
}

/**
 * A stroke width snapped to its step within its range (tablerWidth()). Pure.
 *
 * @param int|float $n
 * @return float
 */
function ws_canvas_tabler_width($n)
{
    $snapped = round(((float) $n) / WS_CANVAS_TABLER_STEP) * WS_CANVAS_TABLER_STEP;

    return (float) max(WS_CANVAS_TABLER_WIDTH_MIN, min(WS_CANVAS_TABLER_WIDTH_MAX, $snapped));
}

/**
 * A number as the editor writes it into markup: no trailing zeros. Pure.
 *
 * @param float $n
 * @return string
 */
function ws_canvas_tabler_number($n)
{
    return rtrim(rtrim(number_format((float) $n, 2, '.', ''), '0'), '.');
}

/**
 * An icon's one path, stroked in the colour with its width and round ends,
 * as Tabler draws it (M.tablerMarkup()). Pure.
 *
 * @param string    $d
 * @param string    $color
 * @param int|float $width
 * @return string
 */
function ws_canvas_tabler_markup($d, $color, $width)
{
    return '<path d="' . htmlspecialchars((string) $d, ENT_COMPAT, 'UTF-8') . '" fill="none" stroke="' . htmlspecialchars((string) $color, ENT_COMPAT, 'UTF-8')
        . '" stroke-width="' . ws_canvas_tabler_number(ws_canvas_tabler_width($width)) . '" stroke-linecap="round" stroke-linejoin="round"/>';
}

/**
 * The colour and width of an icon's markup; null for markup
 * ws_canvas_tabler_markup() did not write (M.tablerPaint()). Pure.
 *
 * @param mixed $markup
 * @return array|null color, width
 */
function ws_canvas_tabler_paint($markup)
{
    if (!is_string($markup) || !preg_match('/^<path d="([^"]*)" fill="none" stroke="([^"]*)" stroke-width="([0-9.]+)" stroke-linecap="round" stroke-linejoin="round"\/>$/', $markup, $m)) {
        return null;
    }

    return array('color' => $m[2], 'width' => (float) $m[3]);
}

/**
 * The markup with a new colour (null keeps it) and width (null keeps it);
 * other markup is left as it is (M.tablerRepaint()). Pure.
 *
 * @param string     $markup
 * @param string|null $color
 * @param float|null $width
 * @return string
 */
function ws_canvas_tabler_repaint($markup, $color, $width)
{
    $paint = ws_canvas_tabler_paint($markup);

    if ($paint === null) {
        return $markup;
    }

    preg_match('/^<path d="([^"]*)"/', $markup, $m);

    // The path is written back as it was read, already escaped.
    return '<path d="' . $m[1] . '" fill="none" stroke="' . htmlspecialchars(($color === null) ? $paint['color'] : (string) $color, ENT_COMPAT, 'UTF-8')
        . '" stroke-width="' . ws_canvas_tabler_number(ws_canvas_tabler_width(($width === null) ? $paint['width'] : $width)) . '" stroke-linecap="round" stroke-linejoin="round"/>';
}

/**
 * The new layer of an add operation of type icon naming a Tabler icon: an
 * svg path layer in the icons' box, a fifth of the board's shorter side,
 * square (M.tablerLayer()); color (#212529) and stroke (2) optional.
 * Without x and y the caller centres it. Pure but for the icon list.
 *
 * @param string $name ws_canvas_tabler_name()
 * @param array  $op
 * @param int    $bw   the board's width
 * @param int    $bh   the board's height
 * @return array|string the layer (without id, x and y), or the refusal (icon, color, style)
 */
function ws_canvas_tabler_layer($name, $op, $bw, $bh)
{
    $icons = ws_canvas_tabler_icons();

    if (!isset($icons[$name])) {
        return 'icon';
    }

    $color = ws_canvas_write_colour($op, 'color', '#212529');
    $width = ws_canvas_write_number($op, 'stroke', 0, 100, 2);
    $opacity = ws_canvas_write_number($op, 'opacity', 0, 1, 1);

    if ($color === false) {
        return 'color';
    }

    if (($width === false) || ($opacity === false)) {
        return 'style';
    }

    $side = ws_canvas_split_round(floor(min($bw, $bh) / 5 * 100 + 0.5) / 100);

    return array('type' => 'svg', 'kind' => 'path', 'tabler' => $name, 'markup' => ws_canvas_tabler_markup($icons[$name], $color, $width),
        'vb' => array('x' => 0, 'y' => 0, 'w' => WS_CANVAS_TABLER_BOX, 'h' => WS_CANVAS_TABLER_BOX), 'w' => $side, 'h' => $side, 'rot' => 0, 'opacity' => $opacity);
}

/**
 * Whether a layer is a Tabler icon whose look a style may change: an svg
 * layer M.tablerLayer() made, its markup unchanged in form. Pure.
 *
 * @param array $layer
 * @return bool
 */
function ws_canvas_tabler_is($layer)
{
    return (($layer['type'] ?? '') === 'svg') && isset($layer['tabler']) && is_string($layer['tabler']) && (ws_canvas_tabler_paint($layer['markup'] ?? null) !== null);
}

/**
 * A style operation on a Tabler icon: its colour and stroke width written
 * into its markup, its opacity; any other field is refused. Pure.
 *
 * @param array $layer
 * @param array $op
 * @return array|string the fields to merge (markup, opacity), or the refusal (style, color)
 */
function ws_canvas_tabler_style($layer, $op)
{
    $style = array('font', 'size', 'weight', 'italic', 'align', 'bg', 'lineHeight', 'spacing', 'dash', 'fill', 'radius');

    foreach ($style as $key) {
        if (array_key_exists($key, $op)) {
            return 'style';
        }
    }

    $out = array();
    $color = array_key_exists('color', $op) ? ws_canvas_write_colour($op, 'color') : null;
    $width = array_key_exists('stroke', $op) ? ws_canvas_write_number($op, 'stroke', 0, 100) : null;

    if ($color === false) {
        return 'color';
    }

    if ($width === false) {
        return 'style';
    }

    if (($color !== null) || ($width !== null)) {
        $out['markup'] = ws_canvas_tabler_repaint((string) $layer['markup'], $color, $width);
    }

    if (array_key_exists('opacity', $op)) {
        $opacity = ws_canvas_write_number($op, 'opacity', 0, 1);

        if ($opacity === false) {
            return 'style';
        }

        $out['opacity'] = $opacity;
    }

    return $out;
}
