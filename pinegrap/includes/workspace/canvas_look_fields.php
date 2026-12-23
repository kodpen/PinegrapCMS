<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace: the modern looks an assistant or an agent may give a layer of
 * the Artifact Canvas, and a blank canvas's ground: gradient, glass, blend,
 * texture, shadow, soft edge, inner light, duotone, a text's curve, hollow letters, echo, splice
 * and highlight marks. Each value is checked against the ranges the image
 * editor keeps (pg_image_editor_model.js: gradNorm(), blobsNorm(),
 * glassNorm(), blendOf(), textureNorm(), shadowNorm(), softOf(), innerNorm(), textArc(),
 * textEcho(), textSplice(), textMarks()) and refused when outside them, so
 * a caller learns its mistake instead of a silently cut value. The checked
 * value is written as the layer's own fields by ws_canvas_look_patch() (an
 * agent's style) and by the canvas's M.assistApply() (an assistant's
 * change_canvas). A layer that takes one is drawn by a browser, never by
 * the server's own drawing (image_draw.php).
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
 * The look fields of a layer, in the order they are applied. Pure.
 *
 * @return string[]
 */
function ws_canvas_look_keys()
{
    return array('gradient', 'glass', 'blend', 'texture', 'shadow', 'soft', 'inner', 'duotone', 'arc', 'hollow', 'echo', 'splice', 'marks');
}

/**
 * The look fields a layer of a kind takes, as the editor's panels offer
 * them: a text its letters' gradient, curve, hollow, effects and marks; a
 * closed drawn shape a gradient fill, a box or an ellipse glass too; a
 * picture or a filled frame a duotone; a shadow, a soft edge and an inner
 * light on what the Shadow part serves; blend and texture on every kind.
 * Pure.
 *
 * @param string $kind the layer's type
 * @return string[]
 */
function ws_canvas_look_kind_keys($kind)
{
    $keys = array('blend', 'texture');

    if ($kind === 'text') {
        return array_merge($keys, array('gradient', 'shadow', 'soft', 'inner', 'arc', 'hollow', 'echo', 'splice', 'marks'));
    }

    if (in_array($kind, array('rect', 'ellipse'), true)) {
        return array_merge($keys, array('gradient', 'glass', 'shadow', 'soft', 'inner'));
    }

    if (in_array($kind, array('triangle', 'polygon', 'star', 'bubble'), true)) {
        return array_merge($keys, array('gradient', 'shadow', 'soft', 'inner'));
    }

    if (in_array($kind, array('line', 'arrow', 'pen', 'path', 'sticker', 'glyph', 'svg'), true)) {
        return array_merge($keys, array('shadow', 'soft', 'inner'));
    }

    if (in_array($kind, array('image', 'frame'), true)) {
        return array_merge($keys, array('shadow', 'soft', 'inner', 'duotone'));
    }

    return $keys;
}

/**
 * A colour as #rrggbb, lower-cased; null for anything else. Pure.
 *
 * @param mixed $value
 * @return string|null
 */
function ws_canvas_look_hex($value)
{
    return (is_string($value) && preg_match('/^#[0-9a-fA-F]{6}$/', $value)) ? strtolower($value) : null;
}

/**
 * A number within [$min, $max]; null for no number or one outside. Pure.
 *
 * @param mixed     $value
 * @param int|float $min
 * @param int|float $max
 * @return int|float|null
 */
function ws_canvas_look_number($value, $min, $max)
{
    if ((!is_int($value) && !is_float($value)) || !is_finite((float) $value) || ($value < $min) || ($value > $max)) {
        return null;
    }

    return $value;
}

/**
 * An object's keys all among $known. Pure.
 *
 * @param mixed    $value
 * @param string[] $known
 * @return bool
 */
function ws_canvas_look_object($value, $known)
{
    return is_array($value) && (($value === array()) || (array_values($value) !== $value)) && !array_diff(array_keys($value), $known);
}

/**
 * A look field's value checked against the editor's ranges. null or
 * "none" (or false for hollow, 0 for arc, "normal" for blend, [] for marks)
 * takes the look away and answers the value null. $ground checks a blank canvas's
 * ground: a gradient there may be blobs. Pure.
 *
 * @param string $key    one of ws_canvas_look_keys()
 * @param mixed  $value
 * @param bool   $ground
 * @return array ok, value, error (English, for the caller)
 */
function ws_canvas_look_value($key, $value, $ground = false)
{
    $ok = function ($v) {
        return array('ok' => true, 'value' => $v, 'error' => '');
    };
    $no = function ($why) use ($key) {
        return array('ok' => false, 'value' => null, 'error' => '"' . $key . '" ' . $why);
    };
    $none = ($value === 'none');

    // null takes any look away, as "none" does.
    if (($value === null) && in_array($key, ws_canvas_look_keys(), true)) {
        return $ok(null);
    }

    switch ($key) {
        case 'gradient':
            if ($none) {
                return $ok(null);
            }

            if ($ground && is_array($value) && (($value['kind'] ?? '') === 'blobs')) {
                $colors = $value['colors'] ?? null;
                $seed = array_key_exists('seed', $value) ? $value['seed'] : 1;
                $soft = array_key_exists('soft', $value) ? ws_canvas_look_number($value['soft'], 0, 100) : 70;

                if (!ws_canvas_look_object($value, array('kind', 'colors', 'seed', 'soft')) || !is_array($colors) || (count($colors) < 3) || (count($colors) > 5)
                    || in_array(null, array_map('ws_canvas_look_hex', $colors), true) || !is_int($seed) || ($seed < 1) || ($soft === null)) {
                    return $no('blobs take colors (3 to 5 #rrggbb), seed (a whole number of 1 or more) and soft (0 to 100).');
                }

                return $ok(array('kind' => 'blobs', 'seed' => $seed, 'colors' => array_map('ws_canvas_look_hex', array_values($colors)), 'soft' => $soft));
            }

            $stops = is_array($value) ? ($value['stops'] ?? null) : null;
            $angle = (is_array($value) && array_key_exists('angle', $value)) ? ws_canvas_look_number($value['angle'], 0, 360) : 180;

            $radial = is_array($value) && (($value['kind'] ?? '') === 'radial');
            $centre = array();

            // A radial gradient's centre, in parts of the box.
            foreach (array('cx', 'cy') as $side) {
                $centre[$side] = (is_array($value) && array_key_exists($side, $value)) ? ws_canvas_look_number($value[$side], 0, 1) : 0.5;

                if (($centre[$side] === null) || (!$radial && is_array($value) && array_key_exists($side, $value))) {
                    return $no('takes cx and cy, 0 to 1 of the width and the height, on kind radial alone: its centre, the middle without them.');
                }
            }

            if (!ws_canvas_look_object($value, array('kind', 'angle', 'cx', 'cy', 'stops')) || !in_array($value['kind'] ?? 'linear', array('linear', 'radial'), true) || ($angle === null)
                || !is_array($stops) || (count($stops) < 2) || (count($stops) > 5) || (array_values($stops) !== $stops)) {
                return $no('is kind linear or radial' . ($ground ? ' (or blobs)' : '') . ', angle 0 to 359 (0 runs up, 90 to the right), cx, cy 0 to 1 (a radial one\'s centre) and stops: 2 to 5 of {at 0 to 1, color #rrggbb, alpha 0 to 1}, or "none".');
            }

            $clean = array();

            foreach ($stops as $stop) {
                $at = is_array($stop) ? ws_canvas_look_number($stop['at'] ?? null, 0, 1) : null;
                $color = is_array($stop) ? ws_canvas_look_hex($stop['color'] ?? null) : null;
                $alpha = (is_array($stop) && array_key_exists('alpha', $stop)) ? ws_canvas_look_number($stop['alpha'], 0, 1) : 1;

                if (($at === null) || ($color === null) || ($alpha === null) || !ws_canvas_look_object($stop, array('at', 'color', 'alpha'))) {
                    return $no('stops are {at 0 to 1, color #rrggbb, alpha 0 to 1 (1 without it)}.');
                }

                // An opaque stop is kept without its alpha, as the editor keeps it.
                $clean[] = array('at' => $at, 'color' => $color) + (($alpha < 1) ? array('alpha' => $alpha) : array());
            }

            usort($clean, function ($a, $b) {
                return ($a['at'] < $b['at']) ? -1 : (($a['at'] > $b['at']) ? 1 : 0);
            });

            // The middle is kept without a centre.
            $centre = (($centre['cx'] != 0.5) || ($centre['cy'] != 0.5)) ? $centre : array();

            return $ok(array('kind' => $value['kind'] ?? 'linear', 'angle' => fmod($angle, 360), 'stops' => $clean) + $centre);

        case 'glass':
            if ($none) {
                return $ok(null);
            }

            $tint = is_array($value) ? ($value['tint'] ?? array()) : null;
            $blur = (is_array($value) && array_key_exists('blur', $value)) ? ws_canvas_look_number($value['blur'], 0, 40) : 12;
            $color = array_key_exists('color', (array) $tint) ? ws_canvas_look_hex($tint['color']) : '#ffffff';
            $amount = array_key_exists('amount', (array) $tint) ? ws_canvas_look_number($tint['amount'], 0, 60) : 20;
            $edge = (is_array($value) && array_key_exists('edge', $value)) ? $value['edge'] : true;

            if (!ws_canvas_look_object($value, array('blur', 'tint', 'edge')) || !ws_canvas_look_object($tint, array('color', 'amount'))
                || ($blur === null) || ($color === null) || ($amount === null) || !is_bool($edge)) {
                return $no('takes blur 0 to 40, tint {color #rrggbb, amount 0 to 60} and edge true or false, or "none".');
            }

            return $ok(array('blur' => $blur, 'tint' => array('color' => $color, 'amount' => $amount), 'edge' => $edge));

        case 'blend':
            if (!in_array($value, array('normal', 'multiply', 'screen', 'overlay', 'soft-light'), true)) {
                return $no('is normal, multiply, screen, overlay or soft-light.');
            }

            return $ok(($value === 'normal') ? null : $value);

        case 'texture':
            if ($none) {
                return $ok(null);
            }

            $amount = (is_array($value) && array_key_exists('amount', $value)) ? ws_canvas_look_number($value['amount'], 1, 100) : 40;
            $size = (is_array($value) && array_key_exists('size', $value)) ? ws_canvas_look_number($value['size'], 1, 4) : 2;
            $seed = (is_array($value) && array_key_exists('seed', $value)) ? $value['seed'] : 1;

            if (!ws_canvas_look_object($value, array('kind', 'amount', 'size', 'seed')) || !in_array($value['kind'] ?? '', array('grain', 'paper', 'dots'), true)
                || ($amount === null) || !is_int($size) || !is_int($seed) || ($seed < 1)) {
                return $no('takes kind grain, paper or dots, amount 1 to 100, size 1 to 4 and seed (a whole number of 1 or more), or "none".');
            }

            return $ok(array('kind' => $value['kind'], 'amount' => $amount, 'size' => $size, 'seed' => $seed));

        case 'shadow':
            if ($none) {
                return $ok(null);
            }

            $color = is_array($value) ? ws_canvas_look_hex($value['color'] ?? '#000000') : null;
            $alpha = (is_array($value) && array_key_exists('alpha', $value)) ? ws_canvas_look_number($value['alpha'], 0.05, 1) : 0.35;
            $parts = array();

            foreach (array('blur' => array(0, 500), 'dx' => array(-1000, 1000), 'dy' => array(-1000, 1000)) as $part => $range) {
                $parts[$part] = (is_array($value) && array_key_exists($part, $value)) ? ws_canvas_look_number($value[$part], $range[0], $range[1]) : 0;
            }

            if (!ws_canvas_look_object($value, array('color', 'alpha', 'blur', 'dx', 'dy')) || ($color === null) || ($alpha === null) || in_array(null, $parts, true)
                || (!$parts['blur'] && !$parts['dx'] && !$parts['dy'])) {
                return $no('takes color #rrggbb, alpha 0.05 to 1, blur 0 to 500 and dx, dy -1000 to 1000 in the board\'s pixels (not all three 0), or "none".');
            }

            return $ok(array('color' => $color, 'alpha' => $alpha) + $parts);

        case 'soft':
            $soft = $none ? 0 : ws_canvas_look_number($value, 0, 100);

            if ($soft === null) {
                return $no('is how far the edge is blurred, 0 to 100 (0 sharp), or "none".');
            }

            $soft = (int) round($soft);

            return $ok($soft ? $soft : null);

        case 'inner':
            if ($none) {
                return $ok(null);
            }

            // A missing part is the editor's ready Slight (M.INNER_READY).
            $parts = array();

            foreach (array('light' => array(0, 100, 45), 'shade' => array(0, 100, 30), 'size' => array(1, 100, 40), 'angle' => array(0, 359, 225)) as $part => $range) {
                $parts[$part] = (is_array($value) && array_key_exists($part, $value)) ? ws_canvas_look_number($value[$part], $range[0], $range[1]) : $range[2];
            }

            if (!ws_canvas_look_object($value, array('light', 'shade', 'size', 'angle')) || in_array(null, $parts, true) || (!$parts['light'] && !$parts['shade'])) {
                return $no('takes light and shade 0 to 100 (not both 0), size 1 to 100 and angle 0 to 359 (the side the light comes from: 0 right, 90 below, 225 above left), or "none".');
            }

            return $ok(array_map(function ($n) {
                return (int) round($n);
            }, $parts));

        case 'duotone':
            if ($none) {
                return $ok(null);
            }

            if (!is_array($value) || (array_values($value) !== $value) || (count($value) !== 2) || in_array(null, array_map('ws_canvas_look_hex', $value), true)) {
                return $no('is [dark, light], two colours as #rrggbb, or "none".');
            }

            return $ok(array_map('ws_canvas_look_hex', $value));

        case 'arc':
            if (ws_canvas_look_number($value, -360, 360) === null) {
                return $no('is the degrees the text bends through, -360 to 360 (0 straight).');
            }

            return $ok($value ? $value : null);

        case 'hollow':
            if (!is_bool($value)) {
                return $no('must be true or false.');
            }

            return $ok($value ? true : null);

        case 'echo':
        case 'splice':
            if ($none) {
                return $ok(null);
            }

            $known = ($key === 'echo') ? array('count', 'dx', 'dy', 'color') : array('dx', 'dy', 'color');
            $count = (is_array($value) && array_key_exists('count', $value)) ? $value['count'] : 3;
            $dx = is_array($value) ? ws_canvas_look_number($value['dx'] ?? 0, -1, 1) : null;
            $dy = is_array($value) ? ws_canvas_look_number($value['dy'] ?? 0, -1, 1) : null;
            $color = (is_array($value) && array_key_exists('color', $value)) ? ws_canvas_look_hex($value['color']) : '';

            if (!ws_canvas_look_object($value, $known) || ($dx === null) || ($dy === null) || (!$dx && !$dy) || ($color === null) || !is_int($count) || ($count < 1) || ($count > 5)) {
                return $no('takes ' . (($key === 'echo') ? 'count 1 to 5, ' : '') . 'dx and dy -1 to 1 in parts of the text\'s size (not both 0) and color #rrggbb (left out: the text\'s own), or "none".');
            }

            $out = array('dx' => $dx, 'dy' => $dy) + (($color !== '') ? array('color' => $color) : array());

            return $ok(($key === 'echo') ? array('count' => $count) + $out : $out);

        case 'marks':
            if (!is_array($value) || (array_values($value) !== $value) || (count($value) > 200)) {
                return $no('is a list of at most 200 {from, to, kind marker, brush or underline, color #rrggbb}; [] takes them away.');
            }

            $clean = array();

            foreach ($value as $mark) {
                $kind = is_array($mark) ? ($mark['kind'] ?? 'marker') : '';
                $color = (is_array($mark) && array_key_exists('color', $mark)) ? ws_canvas_look_hex($mark['color']) : '';

                if (!ws_canvas_look_object($mark, array('from', 'to', 'kind', 'color')) || !is_int($mark['from'] ?? null) || !is_int($mark['to'] ?? null)
                    || ($mark['from'] < 0) || ($mark['to'] <= $mark['from']) || !in_array($kind, array('marker', 'brush', 'underline'), true) || ($color === null)) {
                    return $no('marks are {from, to: the characters marked, from 0, to past the last; kind marker, brush or underline; color #rrggbb}.');
                }

                $clean[] = array('from' => $mark['from'], 'to' => $mark['to'], 'kind' => $kind) + (($color !== '') ? array('color' => $color) : array());
            }

            return $ok($clean ? $clean : null);
    }

    return $no('is not a look.');
}

/**
 * A shadow's colour as the editor keeps it: the hex when opaque, else
 * rgba() without spaces (M.shadowColor()). Pure.
 *
 * @param string    $hex
 * @param int|float $alpha
 * @return string
 */
function ws_canvas_look_shadow_color($hex, $alpha)
{
    if ($alpha >= 1) {
        return $hex;
    }

    $v = hexdec(substr($hex, 1));

    return 'rgba(' . (($v >> 16) & 255) . ',' . (($v >> 8) & 255) . ',' . ($v & 255) . ',' . round($alpha, 2) . ')';
}

/**
 * The layer with checked looks written as its own fields, as the editor's
 * panels write them: a gradient or glass fill on a shape (another fill's
 * value gone), a text's gradient in place of a picture or hollow letters,
 * one text effect at a time (echo, splice or shadow), a text's shadow in
 * parts of its size, inner as innerLight, duotone as the filter. A value of null takes the look
 * away. Pure.
 *
 * @param array $layer decoded as arrays
 * @param array $looks key => ws_canvas_look_value()'s value
 * @return array the layer
 */
function ws_canvas_look_patch($layer, $looks)
{
    $text = (($layer['type'] ?? '') === 'text');

    foreach (ws_canvas_look_keys() as $key) {
        if (!array_key_exists($key, $looks)) {
            continue;
        }

        $v = $looks[$key];

        switch ($key) {
            case 'gradient':
                if ($text) {
                    unset($layer['grad'], $layer['pic'], $layer['hollow']);
                } else {
                    unset($layer['grad'], $layer['glass']);
                    $layer['fill'] = ($v !== null) ? 'gradient' : ((($layer['fill'] ?? '') === 'gradient') ? 'solid' : ($layer['fill'] ?? 'solid'));
                }

                if ($v !== null) {
                    $layer['grad'] = $v;
                }
                break;

            case 'glass':
                unset($layer['grad'], $layer['glass']);
                $layer['fill'] = ($v !== null) ? 'glass' : ((($layer['fill'] ?? '') === 'glass') ? 'solid' : ($layer['fill'] ?? 'solid'));

                if ($v !== null) {
                    $layer['glass'] = $v;
                }
                break;

            case 'shadow':
                if ($v === null) {
                    unset($layer['shadow']);
                    break;
                }

                // A text's lengths are parts of its size.
                $unit = $text ? max(1, (float) ($layer['size'] ?? 16)) : 1;
                $round = function ($n) use ($unit) {
                    return round($n / $unit, 4);
                };
                $layer['shadow'] = array('color' => ws_canvas_look_shadow_color($v['color'], $v['alpha']), 'blur' => $round($v['blur']), 'dx' => $round($v['dx']), 'dy' => $round($v['dy']));

                if ($text) {
                    unset($layer['echo'], $layer['splice']);
                }
                break;

            case 'inner':
                unset($layer['innerLight']);

                if ($v !== null) {
                    $layer['innerLight'] = $v;
                }
                break;

            case 'duotone':
                if ($v !== null) {
                    $layer['filter'] = 'duotone';
                    $layer['duo'] = $v;
                } elseif (($layer['filter'] ?? '') === 'duotone') {
                    unset($layer['filter'], $layer['duo']);
                }
                break;

            case 'hollow':
                unset($layer['hollow']);

                if ($v) {
                    unset($layer['grad'], $layer['pic']);
                    $layer['hollow'] = true;
                }
                break;

            case 'echo':
            case 'splice':
                unset($layer[$key]);

                if ($v !== null) {
                    unset($layer['echo'], $layer['splice'], $layer['shadow']);
                    $layer[$key] = $v;
                }
                break;

            default:
                // blend, texture, soft, arc, marks: kept as they are, gone at null.
                unset($layer[$key]);

                if ($v !== null) {
                    $layer[$key] = $v;
                }
        }
    }

    return $layer;
}

/**
 * The looks of an operation checked for a layer of $kind: each look field
 * the op carries, with its value. A field the kind does not take, or a
 * value outside its range, refuses the operation. Pure.
 *
 * @param array  $op
 * @param string $kind the layer's type ('' when unknown: every field is checked for its value only)
 * @return array ok, looks (key => value), error
 */
function ws_canvas_look_fields($op, $kind)
{
    $looks = array();
    $shown = ($kind !== '') ? ws_canvas_look_kind_keys($kind) : ws_canvas_look_keys();

    foreach (ws_canvas_look_keys() as $key) {
        if (!array_key_exists($key, $op)) {
            continue;
        }

        if (!in_array($key, $shown, true)) {
            return array('ok' => false, 'looks' => array(), 'error' => '"' . $key . '" does not apply to a ' . $kind . ' layer; its looks are ' . implode(', ', $shown) . '.');
        }

        $got = ws_canvas_look_value($key, $op[$key]);

        if (!$got['ok']) {
            return array('ok' => false, 'looks' => array(), 'error' => $got['error']);
        }

        $looks[$key] = $got['value'];
    }

    return array('ok' => true, 'looks' => $looks, 'error' => '');
}

/**
 * A layout grid of the Elements' "Layouts" chip (assets/canvas/layouts.json)
 * by its id: id, kind and cells; null for an unknown id. Pure but for
 * reading the file.
 *
 * @param mixed $id
 * @return array|null
 */
function ws_canvas_look_layout($id)
{
    if (!is_string($id) || !preg_match('/^[a-z0-9-]{1,40}$/', $id)) {
        return null;
    }

    $data = json_decode((string) @file_get_contents(PG_FUNCTIONS_DIR . '/assets/canvas/layouts.json'), true);

    foreach ((array) ($data['layouts'] ?? array()) as $grid) {
        if (is_array($grid) && (($grid['id'] ?? '') === $id) && is_array($grid['cells'] ?? null)) {
            return array('id' => $id, 'kind' => (string) ($grid['kind'] ?? ''), 'cells' => $grid['cells']);
        }
    }

    return null;
}

/**
 * The ids of the layout grids, for an assistant's or an agent's text.
 * Pure but for reading the file.
 *
 * @return string[]
 */
function ws_canvas_look_layout_ids()
{
    $data = json_decode((string) @file_get_contents(PG_FUNCTIONS_DIR . '/assets/canvas/layouts.json'), true);
    $ids = array();

    foreach ((array) ($data['layouts'] ?? array()) as $grid) {
        if (is_array($grid) && is_string($grid['id'] ?? null)) {
            $ids[] = $grid['id'];
        }
    }

    return $ids;
}

/**
 * The looks in a few lines with their ranges, for the assistants' change_canvas
 * and the agents' canvas edit. Pure.
 *
 * @return string
 */
function ws_canvas_look_text()
{
    return 'Looks (a style field each; null or "none" takes one away): '
        . 'gradient {kind linear or radial, angle 0-359 (0 runs up, 90 right), cx, cy 0-1 the centre of a radial one, stops: 2-5 of {at 0-1, color, alpha 0-1 see-through}} on a text\'s letters or a closed shape\'s fill; '
        . 'glass {blur 0-40, tint {color, amount 0-60}, edge true|false} on a rectangle or ellipse; '
        . 'blend normal|multiply|screen|overlay|soft-light and texture {kind grain|paper|dots, amount 1-100, size 1-4, seed 1+} on any layer; '
        . 'shadow {color, alpha 0.05-1, blur 0-500, dx, dy in pixels} on a text, shape, picture, icon, element or frame; '
        . 'on the same layers soft 0-100 (the edge blurred: far things, glows, a shadow on the ground; a photo\'s inside stays sharp) and inner {light, shade 0-100, size 1-100, angle 0-359 the side the light comes from, 225 above left} (a light edge and a dark one, a flat shape reads as round; {} is a slight one); '
        . 'duotone [dark, light] on a picture or frame; '
        . 'a text\'s arc -360 to 360 (degrees it bends), hollow true|false, echo {count 1-5, dx, dy -1 to 1 in parts of its size, color?}, splice {dx, dy, color?} (one effect of echo, splice and shadow at a time), '
        . 'marks [{from, to (characters, to past the last), kind marker|brush|underline, color?}] ([] clears).';
}
