<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - an agent's animation on a canvas: a layer's keys (anim.keys)
 * and a group's own keys (gfx[gid].keys on every member) set, moved and
 * removed, and read; Attach to (l.att) and its carry at rest, Follow's
 * points turned into keys, and Detach sound (a clip's sound as an entry of
 * doc.sounds). Each step is the PHP twin of the image editor's (M.keyList(),
 * M.keySet(), M.keyMove(), M.keyDrop(), M.groupFx(), M.groupFxSet(), the
 * ATTACH, FOLLOW, RECORD, SOUND and CLIP sections of
 * assets/js/pg_image_editor_model.js, setKey() / editKeys() in
 * pg_image_editor_keyframes.js, clipDetach() in pg_image_editor_clip.js),
 * so the document is the one the editor would have made. The editor does
 * this in JavaScript only; this file holds the server's side of it.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/canvas_board.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/canvas_groups.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/picture_motion.php');

/**
 * The key operations of an edit.
 *
 * @return string[]
 */
function ws_canvas_key_ops()
{
    return array('key', 'key_move', 'key_remove');
}

/**
 * The eases a key takes (M.MOTION_EASES).
 *
 * @return string[]
 */
function ws_canvas_key_eases()
{
    return array('linear', 'out', 'in', 'in-out', 'back', 'bounce');
}

/**
 * The ease of a key that names none (M.KEY_EASE). Pure.
 *
 * @return string
 */
function ws_canvas_key_ease()
{
    return pg_picture_motion_lists()['key_ease'];
}

/**
 * The limits of a key's values an agent may give: the editor's own for
 * scale and opacity (M.keyList()), a board's reach for a move, ten turns.
 *
 * @return array name => array(min, max)
 */
function ws_canvas_key_limits()
{
    return array(
        'x'       => array(-16000, 16000),
        'y'       => array(-16000, 16000),
        'scale'   => array(0.05, 10),
        'rot'     => array(-3600, 3600),
        'opacity' => array(0, 1),
    );
}

/**
 * A number as JavaScript's Number() reads it, or the fallback (keyNumber()):
 * blank text is 0, JavaScript's own spaces are trimmed, 0x, 0b and 0o are
 * read, and a list is read as its text (one element; [] is 0). An object
 * is no number, nor is a value Number() reads as Infinity. Pure.
 *
 * @param mixed     $value
 * @param int|float $fallback
 * @return int|float
 */
function ws_canvas_key_number($value, $fallback)
{
    $n = ws_canvas_key_number_any($value);

    return is_finite((float) $n) ? ws_canvas_key_plain($n) : $fallback;
}

/**
 * JavaScript's Number() of a value, Infinity, -Infinity and NaN included:
 * what Number(x) || fallback steps need, where Infinity is kept. Pure.
 *
 * @param mixed $value
 * @return int|float
 */
function ws_canvas_key_number_any($value)
{
    if (is_bool($value)) {
        return $value ? 1 : 0;
    }

    if ($value === null) {
        return 0;
    }

    if (is_int($value) || is_float($value)) {
        return $value + 0;
    }

    if (is_array($value)) {
        if (array_values($value) !== $value) {
            return NAN;
        }

        $value = ws_canvas_key_string($value);
    }

    if (!is_string($value)) {
        return NAN;
    }

    // String.prototype.trim()'s set: JavaScript's WhiteSpace (tab, VT, FF,
    // space, U+00A0, U+FEFF and the Zs letters) and LineTerminator (LF, CR,
    // U+2028, U+2029). Not \s, which under /u also takes U+0085 and U+180E.
    $space = '[\x{0009}-\x{000d}\x{0020}\x{00a0}\x{1680}\x{2000}-\x{200a}\x{2028}\x{2029}\x{202f}\x{205f}\x{3000}\x{feff}]';
    $text = preg_replace('/^' . $space . '+|' . $space . '+$/u', '', $value);
    $text = ($text === null) ? trim($value, " \t\n\r\v\f") : $text;

    if ($text === '') {
        return 0;
    }

    if (preg_match('/^0(?:x([0-9a-f]+)|b([01]+)|o([0-7]+))$/i', $text, $m)) {
        return (($m[1] ?? '') !== '') ? hexdec($m[1]) : ((($m[2] ?? '') !== '') ? bindec($m[2]) : octdec($m[3]));
    }

    if (preg_match('/^[+-]?(?:[0-9]+\.?[0-9]*|\.[0-9]+)(?:e[+-]?[0-9]+)?$/i', $text)) {
        return (float) $text;
    }

    if (preg_match('/^([+-]?)Infinity$/', $text, $m)) {
        return ($m[1] === '-') ? -INF : INF;
    }

    return NAN;
}

/**
 * A value as JavaScript's String() writes it: a list joined with commas
 * (null as nothing), an object as [object Object]. Pure.
 *
 * @param mixed $value
 * @return string
 */
function ws_canvas_key_string($value)
{
    if (is_bool($value)) {
        return $value ? 'true' : 'false';
    }

    if ($value === null) {
        return 'null';
    }

    if (is_float($value)) {
        return ws_canvas_key_float_string($value);
    }

    if (is_array($value)) {
        if (array_values($value) !== $value) {
            return '[object Object]';
        }

        return implode(',', array_map(function ($v) {
            return ($v === null) ? '' : ws_canvas_key_string($v);
        }, $value));
    }

    return is_scalar($value) ? (string) $value : '';
}

/**
 * A float as JavaScript's Number::toString writes it: the fewest digits
 * that read back to the same number, plain from 1e-7 up to below 1e21 and
 * with an exponent outside, no ".0", -0 as "0". sprintf() with a given
 * precision is used rather than json_encode() or (string), which follow
 * serialize_precision and precision and differ between PHP 7.1 and 8.
 * Pure.
 *
 * @param float $n
 * @return string
 */
function ws_canvas_key_float_string($n)
{
    if (is_nan($n)) {
        return 'NaN';
    }

    if (is_infinite($n)) {
        return ($n < 0) ? '-Infinity' : 'Infinity';
    }

    if ($n == 0) {
        return '0';
    }

    $sign = ($n < 0) ? '-' : '';
    $abs = abs($n);

    // The shortest of 1 to 17 significant digits that reads back.
    for ($p = 1; $p <= 17; $p++) {
        $e = sprintf('%.' . ($p - 1) . 'e', $abs);

        if ((float) $e === $abs) {
            break;
        }
    }

    preg_match('/^(\d)(?:\.(\d+))?e([+-]\d+)$/', $e, $m);
    $digits = rtrim($m[1] . ($m[2] ?? ''), '0');
    $digits = ($digits === '') ? '0' : $digits;
    $k = strlen($digits);
    $at = (int) $m[3] + 1;

    if (($k <= $at) && ($at <= 21)) {
        return $sign . $digits . str_repeat('0', $at - $k);
    }

    if ((0 < $at) && ($at <= 21)) {
        return $sign . substr($digits, 0, $at) . '.' . substr($digits, $at);
    }

    if ((-6 < $at) && ($at <= 0)) {
        return $sign . '0.' . str_repeat('0', -$at) . $digits;
    }

    $exp = $at - 1;

    return $sign . $digits[0] . (($k > 1) ? '.' . substr($digits, 1) : '') . 'e' . (($exp < 0) ? '-' : '+') . abs($exp);
}

/**
 * String(value || '') of JavaScript: a falsy value is ''. Pure.
 *
 * @param mixed $value
 * @return string
 */
function ws_canvas_key_text($value)
{
    return in_array($value, array(null, false, '', 0, 0.0), true) ? '' : ws_canvas_key_string($value);
}

/**
 * A whole float as an integer, so the document's JSON is the editor's.
 * Pure.
 *
 * @param int|float $n
 * @return int|float
 */
function ws_canvas_key_plain($n)
{
    return (is_float($n) && (floor($n) === $n) && (abs($n) < 1e15)) ? (int) $n : $n;
}

/**
 * Keeps n within min and max (clamp()). Pure.
 *
 * @param int|float $n
 * @param int|float $min
 * @param int|float $max
 * @return int|float
 */
function ws_canvas_key_clamp($n, $min, $max)
{
    return ws_canvas_key_plain(max($min, min($max, $n)));
}

/**
 * A key at rest at t (keyRest()). Pure.
 *
 * @param int $t
 * @return array
 */
function ws_canvas_key_rest($t)
{
    return array('t' => $t, 'x' => 0, 'y' => 0, 'scale' => 1, 'rot' => 0, 'opacity' => 1, 'ease' => ws_canvas_key_ease());
}

/**
 * Keys cleaned as the editor cleans them: objects only, numbers, limits,
 * defaults, in time order (M.keyList()). Pure.
 *
 * @param mixed $list
 * @return array[]
 */
function ws_canvas_key_list($list)
{
    $keys = array();

    foreach (is_array($list) ? array_values($list) : array() as $n => $k) {
        if (!is_array($k)) {
            continue;
        }

        $keys[] = array($n, array(
            't'       => (int) max(0, round(ws_canvas_key_number($k['t'] ?? null, 0))),
            'x'       => ws_canvas_key_number($k['x'] ?? null, 0),
            'y'       => ws_canvas_key_number($k['y'] ?? null, 0),
            'scale'   => ws_canvas_key_clamp(ws_canvas_key_number(array_key_exists('scale', $k) ? $k['scale'] : 1, 1), 0.05, 10),
            'rot'     => ws_canvas_key_number($k['rot'] ?? null, 0),
            'opacity' => ws_canvas_key_clamp(ws_canvas_key_number(array_key_exists('opacity', $k) ? $k['opacity'] : 1, 1), 0, 1),
            'ease'    => in_array($k['ease'] ?? null, ws_canvas_key_eases(), true) ? $k['ease'] : ws_canvas_key_ease(),
        ));
    }

    // A stable sort by time, as Array.prototype.sort() is.
    usort($keys, function ($a, $b) {
        return ($a[1]['t'] === $b[1]['t']) ? ($a[0] - $b[0]) : (($a[1]['t'] < $b[1]['t']) ? -1 : 1);
    });

    return array_column($keys, 1);
}

/**
 * Where an ease stands at p, 0 to 1 (easeAt()). Pure.
 *
 * @param string    $name
 * @param int|float $p
 * @return float
 */
function ws_canvas_key_ease_at($name, $p)
{
    $p = max(0, min(1, $p));

    switch ($name) {
        case 'out':
            return 1 - pow(1 - $p, 3);
        case 'in':
            return $p * $p * $p;
        case 'in-out':
            return ($p < 0.5) ? 4 * $p * $p * $p : 1 - pow(-2 * $p + 2, 3) / 2;
        case 'back':
            return ($p >= 1) ? 1 : 1 + 2.70158 * pow($p - 1, 3) + 1.70158 * pow($p - 1, 2);
        case 'bounce':
            $n = 7.5625;
            $d = 2.75;

            if ($p < 1 / $d) {
                return $n * $p * $p;
            }

            if ($p < 2 / $d) {
                $p -= 1.5 / $d;

                return $n * $p * $p + 0.75;
            }

            if ($p < 2.5 / $d) {
                $p -= 2.25 / $d;

                return $n * $p * $p + 0.9375;
            }

            $p -= 2.625 / $d;

            return $n * $p * $p + 0.984375;
    }

    return $p;
}

/**
 * The keyed state at t between cleaned keys, or null without keys
 * (M.keyAt()). Pure.
 *
 * @param array[]   $keys ws_canvas_key_list()
 * @param int|float $t
 * @return array|null
 */
function ws_canvas_key_at($keys, $t)
{
    if (!$keys) {
        return null;
    }

    if ($t <= $keys[0]['t']) {
        return $keys[0];
    }

    for ($i = 1; $i < count($keys); $i++) {
        if ($t < $keys[$i]['t']) {
            $a = $keys[$i - 1];
            $b = $keys[$i];
            $e = ws_canvas_key_ease_at($b['ease'], ($t - $a['t']) / ($b['t'] - $a['t']));

            return array(
                't'       => $t,
                'x'       => $a['x'] + ($b['x'] - $a['x']) * $e,
                'y'       => $a['y'] + ($b['y'] - $a['y']) * $e,
                'scale'   => max(0.05, $a['scale'] + ($b['scale'] - $a['scale']) * $e),
                'rot'     => $a['rot'] + ($b['rot'] - $a['rot']) * $e,
                'opacity' => max(0, min(1, $a['opacity'] + ($b['opacity'] - $a['opacity']) * $e)),
                'ease'    => $b['ease'],
            );
        }
    }

    return $keys[count($keys) - 1];
}

/**
 * The index of the key within 5 ms of t, or -1 (M.keyIndex()). Pure.
 *
 * @param array[]   $keys
 * @param int|float $t
 * @return int
 */
function ws_canvas_key_index($keys, $t)
{
    foreach (array_values($keys) as $i => $k) {
        if (abs($k['t'] - $t) <= 5) {
            return $i;
        }
    }

    return -1;
}

/**
 * A time on a timeline of end ms, on the 10 ms step (keyTime()). Pure.
 *
 * @param int|float $t
 * @param int       $end
 * @return int
 */
function ws_canvas_key_time($t, $end)
{
    return (int) max(0, min(max(0, $end), round(ws_canvas_key_number($t, 0) / 10) * 10));
}

/**
 * The keys with patch at t: the key there changed, or a new one from the
 * state there; the first key away from 0 brings a key at rest at 0
 * (M.keySet()). Pure.
 *
 * @param mixed     $keys  as stored
 * @param int|float $t
 * @param array     $patch any of x, y, scale, rot, opacity, ease
 * @param int       $end
 * @return array[]
 */
function ws_canvas_key_set($keys, $t, $patch, $end)
{
    $keys = ws_canvas_key_list($keys);
    $t = ws_canvas_key_time($t, $end);
    $i = ws_canvas_key_index($keys, $t);
    $fields = array_flip(array('x', 'y', 'scale', 'rot', 'opacity', 'ease'));
    $patch = array_intersect_key((array) $patch, $fields);

    if (!$keys && ($t > 0)) {
        $keys[] = ws_canvas_key_rest(0);
    }

    if ($i >= 0) {
        $keys[$i] = array_merge($keys[$i], $patch, array('t' => $keys[$i]['t']));
    } else {
        $at = ws_canvas_key_at(ws_canvas_key_list($keys), $t);
        $keys[] = array_merge($at ?: ws_canvas_key_rest($t), array('ease' => ws_canvas_key_ease()), $patch, array('t' => $t));
    }

    return ws_canvas_key_list($keys);
}

/**
 * The key at from moved to to; one already there gives way
 * (M.keyMove()). Pure.
 *
 * @param mixed     $keys as stored
 * @param int|float $from
 * @param int|float $to
 * @param int       $end
 * @return array[]|null null when no key is at from
 */
function ws_canvas_key_move($keys, $from, $to, $end)
{
    $keys = ws_canvas_key_list($keys);
    $i = ws_canvas_key_index($keys, $from);

    if ($i < 0) {
        return null;
    }

    $to = ws_canvas_key_time($to, $end);
    $kept = array();

    foreach ($keys as $n => $k) {
        if (($n !== $i) && (abs($k['t'] - $to) > 5)) {
            $kept[] = $k;
        }
    }

    $kept[] = array_merge($keys[$i], array('t' => $to));

    return ws_canvas_key_list($kept);
}

/**
 * The keys without the one at t, or null when none is there
 * (M.keyDrop()). Pure.
 *
 * @param mixed     $keys as stored
 * @param int|float $t
 * @return array[]|null
 */
function ws_canvas_key_drop($keys, $t)
{
    $keys = ws_canvas_key_list($keys);
    $i = ws_canvas_key_index($keys, $t);

    if ($i < 0) {
        return null;
    }

    array_splice($keys, $i, 1);

    return $keys;
}

/**
 * Group gid's own look from the first member holding it: opacity and keys
 * (M.groupFx()). Pure.
 *
 * @param array  $layers
 * @param string $gid
 * @return array opacity, keys
 */
function ws_canvas_key_group_fx($layers, $gid)
{
    $own = null;

    foreach ((array) $layers as $layer) {
        // The first member holding an entry, as the editor reads it.
        if (($own === null) && in_array($gid, ws_canvas_group_path($layer), true) && isset($layer['gfx'][$gid]) && is_array($layer['gfx'][$gid])) {
            $own = $layer['gfx'][$gid];
        }
    }

    $opacity = ($own && isset($own['opacity'])) ? ws_canvas_key_clamp(ws_canvas_key_number($own['opacity'], 1), 0, 1) : 1;

    return array(
        'opacity' => $opacity,
        'keys'    => ws_canvas_key_list(($own && isset($own['keys']) && is_array($own['keys'])) ? $own['keys'] : array()),
    );
}

/**
 * The layers with group gid's keys replaced on every member; nothing left
 * at opacity 1 without keys (M.groupFxSet() with { keys }). Pure.
 *
 * @param array   $layers
 * @param string  $gid
 * @param array[] $keys
 * @return array
 */
function ws_canvas_key_group_put($layers, $gid, $keys)
{
    $fx = ws_canvas_key_group_fx($layers, $gid);
    $val = array();

    if ($fx['opacity'] < 1) {
        $val['opacity'] = $fx['opacity'];
    }

    $keys = ws_canvas_key_list($keys);

    if ($keys) {
        $val['keys'] = $keys;
    }

    foreach ($layers as $n => $layer) {
        if (!in_array($gid, ws_canvas_group_path($layer), true)) {
            continue;
        }

        $map = (isset($layer['gfx']) && is_array($layer['gfx'])) ? $layer['gfx'] : array();

        if ($val) {
            $map[$gid] = $val;
        } else {
            unset($map[$gid]);
        }

        if ($map) {
            $layers[$n]['gfx'] = $map;
        } else {
            unset($layers[$n]['gfx']);
        }
    }

    return $layers;
}

/**
 * A layer with its keys replaced: none left removes them, and an anim with
 * nothing else goes (setKey() and editKeys()). Pure.
 *
 * @param array   $layer
 * @param array[] $keys
 * @return array
 */
function ws_canvas_key_layer_put($layer, $keys)
{
    $anim = (isset($layer['anim']) && is_array($layer['anim'])) ? $layer['anim'] : array();

    if ($keys) {
        $anim['keys'] = $keys;
        $layer['anim'] = $anim;

        return $layer;
    }

    unset($anim['keys']);

    if (empty($anim['in']) && empty($anim['loop']) && empty($anim['out'])) {
        unset($layer['anim']);
    } else {
        $layer['anim'] = $anim;
    }

    return $layer;
}

/**
 * A key operation's values checked against the limits; ease from the
 * list. Pure.
 *
 * @param array $op
 * @return array|null the patch, or null for a value out of its range
 */
function ws_canvas_key_patch($op)
{
    $patch = array();

    foreach (ws_canvas_key_limits() as $name => $range) {
        if (!array_key_exists($name, $op)) {
            continue;
        }

        $value = $op[$name];

        if ((!is_int($value) && !is_float($value)) || !is_finite((float) $value) || ($value < $range[0]) || ($value > $range[1])) {
            return null;
        }

        $patch[$name] = ws_canvas_key_plain($value + 0);
    }

    if (array_key_exists('ease', $op)) {
        if (!in_array($op['ease'], ws_canvas_key_eases(), true)) {
            return null;
        }

        $patch['ease'] = $op['ease'];
    }

    return $patch;
}

/**
 * A time an operation gives: whole ms within the animation's length, or
 * null. Pure.
 *
 * @param mixed $t
 * @param int   $end
 * @return int|null
 */
function ws_canvas_key_op_time($t, $end)
{
    if ((!is_int($t) && !is_float($t)) || !is_finite((float) $t) || ($t < 0) || ($t > $end)) {
        return null;
    }

    return ws_canvas_key_time($t, $end);
}

/**
 * Applies a key operation to the open scene: key (t and any of x, y,
 * scale, rot, opacity, ease: the key at t set, added from the state there
 * when none is), key_move (t, new_t) or key_remove (t; every key without
 * it), on a layer (layer, by id or name) or a group (group, its id).
 * Pure.
 *
 * @param array $doc decoded as arrays
 * @param array $op
 * @return array|string the document, or the refusal (key, key_none,
 *                      key_group, layer, locked, still)
 */
function ws_canvas_key_op($doc, $op)
{
    $kind = (string) ($op['op'] ?? '');
    $end = ws_canvas_board_motion($doc)['duration'];
    $layers = (isset($doc['layers']) && is_array($doc['layers'])) ? $doc['layers'] : array();
    $has_layer = array_key_exists('layer', $op);
    $has_group = array_key_exists('group', $op);

    if ($has_layer === $has_group) {
        return 'key';
    }

    $t = array_key_exists('t', $op) ? ws_canvas_key_op_time($op['t'], $end) : null;
    $patch = ws_canvas_key_patch($op);

    if (($patch === null) || (array_key_exists('t', $op) && ($t === null)) || (($t === null) && ($kind !== 'key_remove'))) {
        return 'key';
    }

    $new_t = null;

    if ($kind === 'key_move') {
        $new_t = array_key_exists('new_t', $op) ? ws_canvas_key_op_time($op['new_t'], $end) : null;

        if ($new_t === null) {
            return 'key';
        }
    }

    if ($has_group) {
        $gid = is_string($op['group']) ? $op['group'] : '';
        $members = ($gid !== '') ? ws_canvas_group_members($layers, $gid) : array();

        if (!$members) {
            return 'key_group';
        }

        foreach ($layers as $layer) {
            if (in_array($gid, ws_canvas_group_path($layer), true) && !empty($layer['locked'])) {
                return 'locked';
            }
        }

        $keys = ws_canvas_key_change($kind, ws_canvas_key_group_fx($layers, $gid)['keys'], $op, $t, $new_t, $patch, $end);

        if ($keys === null) {
            return 'key_none';
        }

        $doc['layers'] = ws_canvas_key_group_put($layers, $gid, $keys);

        return $doc;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/canvas_edit.php');
    $at = ws_canvas_layer_index($doc, $op['layer']);

    if ($at < 0) {
        return 'layer';
    }

    $layer = $layers[$at];

    if (!empty($layer['locked'])) {
        return 'locked';
    }

    // A redaction never moves: moving away in an export would show what it hides.
    if (($layer['type'] ?? '') === 'redact') {
        return 'still';
    }

    $stored = (isset($layer['anim']['keys']) && is_array($layer['anim']['keys'])) ? $layer['anim']['keys'] : array();
    $keys = ws_canvas_key_change($kind, $stored, $op, $t, $new_t, $patch, $end);

    if ($keys === null) {
        return 'key_none';
    }

    $doc['layers'][$at] = ws_canvas_key_layer_put($layer, $keys);

    return $doc;
}

/**
 * Keys after one key operation, or null when a move or a removal finds no
 * key at t. Pure.
 *
 * @param string   $kind
 * @param mixed    $keys as stored
 * @param array    $op
 * @param int|null $t
 * @param int|null $new_t
 * @param array    $patch
 * @param int      $end
 * @return array[]|null
 */
function ws_canvas_key_change($kind, $keys, $op, $t, $new_t, $patch, $end)
{
    if ($kind === 'key') {
        return ws_canvas_key_set($keys, $t, $patch, $end);
    }

    if ($kind === 'key_move') {
        return ws_canvas_key_move($keys, $t, $new_t, $end);
    }

    return ($t === null) ? array() : ws_canvas_key_drop($keys, $t);
}

/**
 * The groups of the open scene as an agent reads them: id, the ids of
 * their layers (bottom first), their own opacity and keys. Pure.
 *
 * @param mixed $layers decoded as arrays
 * @return array[]
 */
function ws_canvas_key_groups_read($layers)
{
    $layers = is_array($layers) ? array_values(array_filter($layers, 'is_array')) : array();
    $ids = array();

    foreach ($layers as $layer) {
        foreach (ws_canvas_group_path($layer) as $gid) {
            $ids[$gid] = true;
        }
    }

    $read = array();

    foreach (array_keys($ids) as $gid) {
        $gid = (string) $gid;
        $fx = ws_canvas_key_group_fx($layers, $gid);

        $read[] = array(
            'id'      => $gid,
            'layers'  => array_map('strval', ws_canvas_group_members($layers, $gid)),
            'opacity' => $fx['opacity'],
            'keys'    => $fx['keys'],
        );
    }

    return $read;
}

/**
 * The animation operations of an edit: the keys, then attach and detach
 * (Attach to), follow (Follow's points as keys) and detach_sound.
 *
 * @return string[]
 */
function ws_canvas_motion_ops()
{
    return array_merge(ws_canvas_key_ops(), array('attach', 'detach', 'follow', 'detach_sound'));
}

/**
 * Applies an animation operation to the open scene. Pure but for the
 * site's address detach_sound reads.
 *
 * @param array $doc decoded as arrays
 * @param array $op
 * @return array|string the document, or the refusal
 */
function ws_canvas_motion_op($doc, $op)
{
    $kind = (string) ($op['op'] ?? '');

    if (($kind === 'attach') || ($kind === 'detach')) {
        return ws_canvas_attach_op($doc, $op);
    }

    if ($kind === 'follow') {
        return ws_canvas_follow_op($doc, $op);
    }

    if ($kind === 'detach_sound') {
        return ws_canvas_sound_detach_op($doc, $op, ws_canvas_sound_origin());
    }

    return ws_canvas_key_op($doc, $op);
}

/**
 * A layer type the editor never moves: an erased or adjusted area, which
 * goes with the picture (fixed in pg_image_editor_area.js). Pure.
 *
 * @param array $layer
 * @return bool
 */
function ws_canvas_motion_fixed($layer)
{
    return in_array($layer['type'] ?? '', array('erase', 'adjust'), true);
}

/**
 * A whole number kept whole, any other rounded as JavaScript's
 * Math.round(n * 100) / 100 does (textRound()). Pure.
 *
 * @param int|float $n
 * @return int|float
 */
function ws_canvas_motion_round2($n)
{
    return ws_canvas_key_plain(floor($n * 100 + 0.5) / 100);
}

/**
 * An angle in -180 to 180 (turnWrap()). Pure.
 *
 * @param int|float $a
 * @return int|float
 */
function ws_canvas_turn_wrap($a)
{
    $a = fmod(fmod($a + 180, 360) + 360, 360) - 180;

    return ws_canvas_key_plain(($a == -180) ? 180 : $a);
}

/**
 * The layer of id, or null (layerById()). Pure.
 *
 * @param array  $layers
 * @param string $id
 * @return array|null
 */
function ws_canvas_attach_layer($layers, $id)
{
    foreach ($layers as $layer) {
        if (is_array($layer) && isset($layer['id']) && ((string) $layer['id'] === (string) $id)) {
            return $layer;
        }
    }

    return null;
}

/**
 * The target a layer is attached to (l.att: a layer's id or group:<gid>);
 * '' for none (M.attachOf()). Pure.
 *
 * @param mixed $layer
 * @return string
 */
function ws_canvas_attach_of($layer)
{
    return (is_array($layer) && isset($layer['att']) && is_string($layer['att'])) ? $layer['att'] : '';
}

/**
 * The group a target names, '' for a layer. Pure.
 *
 * @param string $att
 * @return string
 */
function ws_canvas_attach_group_id($att)
{
    return (strpos((string) $att, 'group:') === 0) ? (string) substr($att, 6) : '';
}

/**
 * The layers target att moves with: the layer, or the group's members (a
 * group lives while it has two); none when it is gone (attachSource()).
 * Pure.
 *
 * @param array  $layers
 * @param string $att
 * @return array[]
 */
function ws_canvas_attach_source($layers, $att)
{
    $gid = ws_canvas_attach_group_id($att);

    if ($gid !== '') {
        $list = array_values(array_filter($layers, function ($o) use ($gid) {
            return in_array($gid, ws_canvas_group_path($o), true);
        }));

        return (count($list) > 1) ? $list : array();
    }

    $layer = ($att !== '') ? ws_canvas_attach_layer($layers, $att) : null;

    return $layer ? array($layer) : array();
}

/**
 * Whether layer id may be attached to att: not to itself, not to a group
 * it is in, not to a gone target, and nothing att moves with comes back to
 * id (attachCan()). Pure.
 *
 * @param array  $layers
 * @param string $id
 * @param string $att
 * @return bool
 */
function ws_canvas_attach_can($layers, $id, $att)
{
    $layer = ws_canvas_attach_layer($layers, $id);
    $gid = ws_canvas_attach_group_id($att);

    if (!$layer || ($att === '') || ($att === (string) $id) || (($gid !== '') && in_array($gid, ws_canvas_group_path($layer), true))) {
        return false;
    }

    $todo = ws_canvas_attach_source($layers, $att);
    $seen = array();

    if (!$todo) {
        return false;
    }

    while ($todo) {
        $o = array_pop($todo);

        if ((string) $o['id'] === (string) $id) {
            return false;
        }

        if (empty($seen[(string) $o['id']])) {
            $seen[(string) $o['id']] = true;
            $next = ws_canvas_attach_of($o);
            $todo = array_merge($todo, ($next !== '') ? ws_canvas_attach_source($layers, $next) : array());
        }
    }

    return true;
}

/**
 * The layers with layer id attached to att, or let go where it stands for
 * '' (attachSet()); null when att is refused. Pure.
 *
 * @param array  $layers
 * @param string $id
 * @param string $att
 * @return array[]|null
 */
function ws_canvas_attach_set($layers, $id, $att)
{
    if (($att !== '') && !ws_canvas_attach_can($layers, $id, $att)) {
        return null;
    }

    foreach ($layers as $i => $layer) {
        if (((string) ($layer['id'] ?? '') !== (string) $id) || (ws_canvas_attach_of($layer) === $att)) {
            continue;
        }

        if ($att !== '') {
            $layers[$i]['att'] = $att;
        } else {
            unset($layers[$i]['att']);
        }
    }

    return $layers;
}

/**
 * How layer o became l at rest: c0, c1 (centre before and after), s
 * (scale; 1 for a size out of proportion), r (turn); null when it did not
 * move (attachMove()). Pure.
 *
 * @param array $o
 * @param array $l
 * @return array|null
 */
function ws_canvas_attach_move($o, $l)
{
    $n = function ($layer, $key) {
        return ws_canvas_key_number($layer[$key] ?? 0, 0);
    };
    $same = true;

    foreach (array('x', 'y', 'w', 'h', 'rot') as $key) {
        $same = $same && ((float) $n($o, $key) === (float) $n($l, $key));
    }

    if ($same) {
        return null;
    }

    $sw = ($n($o, 'w') > 0) ? $n($l, 'w') / $n($o, 'w') : 1;
    $sh = ($n($o, 'h') > 0) ? $n($l, 'h') / $n($o, 'h') : 1;

    return array(
        'c0' => array($n($o, 'x') + $n($o, 'w') / 2, $n($o, 'y') + $n($o, 'h') / 2),
        'c1' => array($n($l, 'x') + $n($l, 'w') / 2, $n($l, 'y') + $n($l, 'h') / 2),
        's'  => (($sw > 0) && (abs($sw - $sh) <= 0.001 * max($sw, $sh))) ? $sw : 1,
        'r'  => ws_canvas_turn_wrap($n($l, 'rot') - $n($o, 'rot')),
    );
}

/**
 * Point p carried by move m (attachPoint()). Pure.
 *
 * @param array $m
 * @param array $p
 * @return float[]
 */
function ws_canvas_attach_point($m, $p)
{
    $a = $m['r'] * M_PI / 180;
    $dx = $p[0] - $m['c0'][0];
    $dy = $p[1] - $m['c0'][1];

    return array($m['c1'][0] + $m['s'] * ($dx * cos($a) - $dy * sin($a)), $m['c1'][1] + $m['s'] * ($dx * sin($a) + $dy * cos($a)));
}

/**
 * The move target att made (moved: id => move); a group's only when every
 * member moved as one (attachSourceMove()). Pure.
 *
 * @param array  $layers
 * @param string $att
 * @param array  $moved
 * @return array|null
 */
function ws_canvas_attach_source_move($layers, $att, $moved)
{
    $src = ws_canvas_attach_source($layers, $att);
    $m = $src ? ($moved[(string) $src[0]['id']] ?? null) : null;

    if (!$m) {
        return null;
    }

    for ($i = 1; $i < count($src); $i++) {
        $o = $moved[(string) $src[$i]['id']] ?? null;
        $q = $o ? ws_canvas_attach_point($m, $o['c0']) : null;

        if (!$o || (abs($q[0] - $o['c1'][0]) > 0.5) || (abs($q[1] - $o['c1'][1]) > 0.5) || (abs($o['s'] - $m['s']) > 0.001) || (abs(ws_canvas_turn_wrap($o['r'] - $m['r'])) > 0.01)) {
            return null;
        }
    }

    return $m;
}

/**
 * Layer l carried by move m: its centre moved, its size scaled, its turn
 * added; a text's letters scaled with its height, as the editor's text
 * resize does (attachCarry() with attachFit()). Pure.
 *
 * @param array $l
 * @param array $m
 * @return array
 */
function ws_canvas_attach_carry($l, $m)
{
    $x = ws_canvas_key_number($l['x'] ?? 0, 0);
    $y = ws_canvas_key_number($l['y'] ?? 0, 0);
    $w = ws_canvas_key_number($l['w'] ?? 0, 0);
    $h = ws_canvas_key_number($l['h'] ?? 0, 0);
    $p = ws_canvas_attach_point($m, array($x + $w / 2, $y + $h / 2));
    $c = $l;

    $c['w'] = ws_canvas_key_plain($w * $m['s']);
    $c['h'] = ws_canvas_key_plain($h * $m['s']);
    $c['x'] = ws_canvas_key_plain($p[0] - $c['w'] / 2);
    $c['y'] = ws_canvas_key_plain($p[1] - $c['h'] / 2);

    if ($m['r']) {
        $c['rot'] = ws_canvas_turn_wrap(ws_canvas_key_number($l['rot'] ?? 0, 0) + $m['r']);
    }

    if (((float) $m['s'] !== 1.0) && (($l['type'] ?? '') === 'text')) {
        $size = ws_canvas_key_number($l['size'] ?? 1, 0) ?: 1;
        $c['size'] = ws_canvas_motion_round2(max(2, min(4000, $size * ($c['h'] / ($h ?: 1)))));
    }

    return $c;
}

/**
 * After a change from before to doc (the editor's change()): a follower
 * whose target is gone, or that would close a circle, lets go where it
 * stands; one the change left alone goes with its target's move, size and
 * turn at rest, followers of followers too; one the change moved itself
 * keeps its own place (attachKeep()). Pure.
 *
 * @param array $before
 * @param array $doc
 * @return array
 */
function ws_canvas_attach_keep($before, $doc)
{
    $layers = (isset($doc['layers']) && is_array($doc['layers'])) ? $doc['layers'] : array();
    $any = false;

    foreach ($layers as $layer) {
        $any = $any || (ws_canvas_attach_of($layer) !== '') || !empty($layer['on']);
    }

    if (!$any) {
        return $doc;
    }

    $old = array();
    $moved = array();
    // Another scene's layers are no earlier state of these, even where a
    // copied scene shares their ids: after a scene switch nothing is carried.
    $same = (($before['scene'] ?? null) === ($doc['scene'] ?? null));
    $tied = array();

    // What is laid on a thing of a 3D drawing goes with its place, never with
    // the drawing's box (the editor's M.attachKeep()).
    if ($same && array_filter(array_column($layers, 'on'))) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/canvas_ai_drawing3d.php');
        $layers = ws_canvas_drawing_words_keep((array) ($before['layers'] ?? array()), $layers);

        foreach ($layers as $i => $layer) {
            if (!empty($layer['on'])) {
                $tied[$i] = $layer['att'];
                unset($layers[$i]['att']);
            }
        }
    }

    foreach (($same && isset($before['layers']) && is_array($before['layers'])) ? $before['layers'] : array() as $layer) {
        if (is_array($layer) && isset($layer['id'])) {
            $old[(string) $layer['id']] = $layer;
        }
    }

    $start = $layers;

    foreach ($layers as $i => $layer) {
        $att = ws_canvas_attach_of($layer);

        if (($att !== '') && !ws_canvas_attach_can($start, (string) $layer['id'], $att)) {
            unset($layers[$i]['att']);
        }
    }

    foreach ($layers as $layer) {
        $id = (string) ($layer['id'] ?? '');
        $m = isset($old[$id]) ? ws_canvas_attach_move($old[$id], $layer) : null;

        if ($m) {
            $moved[$id] = $m;
        }
    }

    $more = true;
    $turns = 0;

    while ($more && ($turns++ <= count($layers))) {
        $more = false;

        foreach (array_keys($layers) as $i) {
            $layer = $layers[$i];
            $id = (string) ($layer['id'] ?? '');
            $att = ws_canvas_attach_of($layer);

            if (($att === '') || !isset($old[$id]) || isset($moved[$id]) || !($m = ws_canvas_attach_source_move($layers, $att, $moved))) {
                continue;
            }

            $layers[$i] = ws_canvas_attach_carry($layer, $m);
            $moved[$id] = $m;
            $more = true;
        }
    }

    foreach ($tied as $i => $att) {
        $layers[$i]['att'] = $att;
    }

    $doc['layers'] = $layers;

    return $doc;
}

/**
 * attach (layer, to: a layer by id or name, or group:<gid>) or detach
 * (layer: let go where it stands), as the editor's Attach to and Not
 * attached. Pure.
 *
 * @param array $doc
 * @param array $op
 * @return array|string the document, or the refusal (layer, locked,
 *                      fixed, attach)
 */
function ws_canvas_attach_op($doc, $op)
{
    $layers = (isset($doc['layers']) && is_array($doc['layers'])) ? $doc['layers'] : array();
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/canvas_edit.php');
    $at = ws_canvas_layer_index($doc, $op['layer'] ?? null);

    if ($at < 0) {
        return 'layer';
    }

    $layer = $layers[$at];

    if (!empty($layer['locked'])) {
        return 'locked';
    }

    if (ws_canvas_motion_fixed($layer)) {
        return 'fixed';
    }

    $att = '';

    if (($op['op'] ?? '') === 'attach') {
        $to = $op['to'] ?? null;

        if (!is_string($to) || ($to === '')) {
            return 'attach';
        }

        if (ws_canvas_attach_group_id($to) !== '') {
            $att = $to;
        } else {
            $target = ws_canvas_layer_index($doc, $to);
            $att = ($target >= 0) ? (string) $layers[$target]['id'] : '';
        }

        if ($att === '') {
            return 'attach';
        }
    }

    $set = ws_canvas_attach_set($layers, (string) $layer['id'], $att);

    if ($set === null) {
        return 'attach';
    }

    $doc['layers'] = $set;

    return $doc;
}

/**
 * The most points a follow operation takes: 30 a second for a minute, as
 * Follow reads at most (FOLLOW_FPS, MOTION_MAX).
 *
 * @return int
 */
function ws_canvas_follow_max_points()
{
    return 1800;
}

/**
 * A layer's own end on a timeline of end ms (layerUntil()). Pure.
 *
 * @param array $layer
 * @param int   $end
 * @return int|float
 */
function ws_canvas_follow_until($layer, $end)
{
    $out = $layer['anim']['out'] ?? null;
    $at = (is_array($out) && !empty($out['kind'])) ? ws_canvas_key_number($out['at'] ?? null, 0) : 0;

    return ($at > 0) ? min($at, $end) : $end;
}

/**
 * A move of du, dv source pixels in clip l as a move on the board
 * (followFromSource()). Pure.
 *
 * @param array     $clip
 * @param int|float $du
 * @param int|float $dv
 * @return float[]
 */
function ws_canvas_follow_from_source($clip, $du, $dv)
{
    $w = abs(ws_canvas_key_number($clip['w'] ?? 0, 0)) ?: 1;
    $h = abs(ws_canvas_key_number($clip['h'] ?? 0, 0)) ?: 1;
    $a = ws_canvas_key_number($clip['rot'] ?? 0, 0) * M_PI / 180;
    $x = $du * $w / (ws_canvas_key_number($clip['width'] ?? 0, 0) ?: $w);
    $y = $dv * $h / (ws_canvas_key_number($clip['height'] ?? 0, 0) ?: $h);

    if (!empty($clip['mirror'])) {
        $x = -$x;
    }

    return array($x * cos($a) - $y * sin($a), $x * sin($a) + $y * cos($a));
}

/**
 * The distance from point s to the segment a-b (recordSegDist()). Pure.
 *
 * @param float[] $s
 * @param float[] $a
 * @param float[] $b
 * @return float
 */
function ws_canvas_follow_seg_dist($s, $a, $b)
{
    $dx = $b[0] - $a[0];
    $dy = $b[1] - $a[1];
    $len = $dx * $dx + $dy * $dy;
    $f = 0;

    if ($len > 0) {
        $f = max(0, min(1, (($s[0] - $a[0]) * $dx + ($s[1] - $a[1]) * $dy) / $len));
    }

    return hypot($s[0] - $a[0] - $dx * $f, $s[1] - $a[1] - $dy * $f);
}

/**
 * Samples of place only thinned as a recorded move's are (recordThin()
 * with recordError()): times on the 10 ms grid, the last of a slot kept,
 * then only the samples an even straight move between their neighbours
 * misses by more than px within a frame (1/60 s) of their time. Pure.
 *
 * @param array[]   $samples t, x, y
 * @param int|float $px
 * @return array[] t, x, y, ease linear
 */
function ws_canvas_follow_thin($samples, $px)
{
    $frame = 1000 / 60;
    $by_t = array();

    foreach ($samples as $s) {
        $t = (int) max(0, floor($s['t'] / 10 + 0.5) * 10);
        $by_t[$t] = array('t' => $t, 'x' => $s['x'], 'y' => $s['y']);
    }

    ksort($by_t, SORT_NUMERIC);
    $list = array_values($by_t);
    $n = count($list);
    $keep = array_fill(0, $n, $n < 3);

    if ($n >= 3) {
        $keep[0] = $keep[$n - 1] = true;
        $stack = array(array(0, $n - 1));

        while ($stack) {
            $seg = array_pop($stack);
            $worst = 1;
            $at = -1;
            $a = $list[$seg[0]];
            $b = $list[$seg[1]];
            $span = $b['t'] - $a['t'];
            $even = function ($t) use ($a, $b, $span) {
                $f = ($span > 0) ? max(0, min(1, ($t - $a['t']) / $span)) : 0;

                return array($a['x'] + ($b['x'] - $a['x']) * $f, $a['y'] + ($b['y'] - $a['y']) * $f);
            };

            for ($i = $seg[0] + 1; $i < $seg[1]; $i++) {
                $s = $list[$i];
                $e = ws_canvas_follow_seg_dist(array($s['x'], $s['y']), $even($s['t'] - $frame), $even($s['t'] + $frame)) / $px;

                if ($e > $worst) {
                    $worst = $e;
                    $at = $i;
                }
            }

            if ($at >= 0) {
                $keep[$at] = true;
                $stack[] = array($seg[0], $at);
                $stack[] = array($at, $seg[1]);
            }
        }
    }

    $out = array();

    foreach ($list as $i => $q) {
        if ($keep[$i]) {
            $out[] = $q + array('ease' => 'linear');
        }
    }

    return $out;
}

/**
 * A layer's keys with Follow's samples (t, x, y) in place of the keys
 * inside their span; size, turn and opacity from the old keys there, the
 * rest kept (followApply(), which is recordApply()). Pure.
 *
 * @param array   $layer
 * @param array[] $samples
 * @return array[]
 */
function ws_canvas_follow_keys($layer, $samples)
{
    $old = ws_canvas_key_list($layer['anim']['keys'] ?? null);
    $kept = ws_canvas_follow_thin(array_values(array_filter($samples, function ($s) {
        return $s['t'] <= 60000;
    })), 1);

    if (!$kept) {
        return $old;
    }

    $from = $kept[0]['t'];
    $to = $kept[count($kept) - 1]['t'];
    $keys = array_values(array_filter($old, function ($k) use ($from, $to) {
        return ($k['t'] < $from - 5) || ($k['t'] > $to + 5);
    }));

    foreach ($kept as $q) {
        $was = ws_canvas_key_at($old, $q['t']) ?: ws_canvas_key_rest($q['t']);
        $keys[] = array('t' => $q['t'], 'x' => $q['x'], 'y' => $q['y'], 'scale' => $was['scale'], 'rot' => $was['rot'], 'opacity' => $was['opacity'], 'ease' => 'linear');
    }

    return ws_canvas_key_list($keys);
}

/**
 * follow (layer, video, points): what Follow writes once its tracker has
 * found the boxed area's centre in the clip's frames. points are those
 * centres, { t, x, y }: t the open scene's ms (the first where the layer
 * keeps its place, as the playhead), x and y the clip's own pixels. The
 * layer moves as the point moved, in plain linear keys (followSamples(),
 * followApply()). The server reads no frames: the points come from the
 * caller. Pure.
 *
 * @param array $doc
 * @param array $op
 * @return array|string the document, or the refusal (layer, locked, fixed,
 *                      still, follow, follow_span)
 */
function ws_canvas_follow_op($doc, $op)
{
    $layers = (isset($doc['layers']) && is_array($doc['layers'])) ? $doc['layers'] : array();
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/canvas_edit.php');
    $at = ws_canvas_layer_index($doc, $op['layer'] ?? null);

    if ($at < 0) {
        return 'layer';
    }

    $layer = $layers[$at];

    if (!empty($layer['locked'])) {
        return 'locked';
    }

    if (ws_canvas_motion_fixed($layer)) {
        return 'fixed';
    }

    if (($layer['type'] ?? '') === 'redact') {
        return 'still';
    }

    $video = ws_canvas_layer_index($doc, $op['video'] ?? null);
    $points = $op['points'] ?? null;

    if ((($layer['type'] ?? '') === 'video') || ($video < 0) || (($layers[$video]['type'] ?? '') !== 'video') || !empty($layers[$video]['hidden']) || !is_array($points)
        || (array_values($points) !== $points) || (count($points) < 2) || (count($points) > ws_canvas_follow_max_points())) {
        return 'follow';
    }

    $last = -1;

    foreach ($points as $p) {
        if (!is_array($p) || !is_int($p['t'] ?? null) || ($p['t'] <= $last)) {
            return 'follow';
        }

        foreach (array('x', 'y') as $key) {
            if ((!is_int($p[$key] ?? null) && !is_float($p[$key] ?? null)) || !is_finite((float) $p[$key]) || (abs($p[$key]) > 100000)) {
                return 'follow';
            }
        }

        $last = $p['t'];
    }

    $clip = $layers[$video];
    $c = ws_canvas_clip($clip);
    $now = $points[0]['t'];
    $end = ws_canvas_board_motion($doc)['duration'];
    $to = min($c['start'] + ($c['to'] - $c['from']) / $c['speed'], ws_canvas_follow_until($layer, $end), $end);

    // The clip shows at the first point, and Follow covers at least 200 ms
    // from there to the first of the clip's, the layer's and the scene's end.
    if (($now < $c['start']) || ($to - $now < 200) || ($last > $to)) {
        return 'follow_span';
    }

    $keys = ws_canvas_key_list($layer['anim']['keys'] ?? null);
    $base = ws_canvas_key_at($keys, $now) ?: array('x' => 0, 'y' => 0);
    $samples = array();

    foreach ($points as $p) {
        $d = ws_canvas_follow_from_source($clip, $p['x'] - $points[0]['x'], $p['y'] - $points[0]['y']);
        $samples[] = array('t' => $p['t'], 'x' => $base['x'] + $d[0], 'y' => $base['y'] + $d[1]);
    }

    $doc['layers'][$at] = ws_canvas_key_layer_put($layer, ws_canvas_follow_keys($layer, $samples));

    return $doc;
}

/**
 * The most sounds a document holds (SOUND_MAX).
 *
 * @return int
 */
function ws_canvas_sound_max()
{
    return 20;
}

/**
 * A layer's or a sound's number as soundNumber() reads it: JavaScript's
 * Number() of the field in min to max, the fallback when it is missing or
 * no number. Pure.
 *
 * @param array     $row
 * @param string    $key
 * @param int|float $min
 * @param int|float $max
 * @param int|float $fallback
 * @return int|float
 */
function ws_canvas_sound_number($row, $key, $min, $max, $fallback)
{
    if (!is_array($row) || !array_key_exists($key, $row)) {
        return $fallback;
    }

    $v = ws_canvas_key_number($row[$key], null);

    return ($v === null) ? $fallback : ws_canvas_key_plain(max($min, min($max, $v)));
}

/**
 * A video layer's timing as the editor uses it: numbers in range, the
 * speed the nearest of 0.25, 0.5, 1, 1.5, 2 and 4, at least 0.1 s of
 * source (clipLayer()). Pure.
 *
 * @param array $layer
 * @return array length, from, to, start, speed, volume, muted, sound
 */
function ws_canvas_clip($layer)
{
    $length = ws_canvas_sound_number($layer, 'length', 0, 3600000, 0);
    $from = ws_canvas_sound_number($layer, 'from', 0, max(0, $length - 100), 0);
    $to = ws_canvas_sound_number($layer, 'to', min($length, $from + 100), $length, $length);
    $speed = ws_canvas_sound_number($layer, 'speed', 0.25, 4, 1);
    $best = 1;

    foreach (array(0.25, 0.5, 1, 1.5, 2, 4) as $s) {
        $best = (abs($s - $speed) < abs($best - $speed)) ? $s : $best;
    }

    return array(
        'length' => $length, 'from' => $from, 'to' => $to, 'start' => ws_canvas_sound_number($layer, 'start', 0, 3600000, 0), 'speed' => $best,
        'volume' => ws_canvas_sound_number($layer, 'volume', 0, 1, 1), 'muted' => !empty($layer['muted']), 'sound' => !empty($layer['sound']),
    );
}

/**
 * The site's own address a sound may come from (window.location.origin in
 * the editor); '' outside a request.
 *
 * @return string
 */
function ws_canvas_sound_origin()
{
    return (defined('URL_SCHEME') && defined('HOSTNAME_SETTING')) ? rtrim(URL_SCHEME . HOSTNAME_SETTING, '/') : '';
}

/**
 * Whether a sound's address is the site's own: a path from the root or an
 * http(s) address of origin (M.soundSrcOk()). Pure.
 *
 * @param mixed  $src
 * @param string $origin
 * @return bool
 */
function ws_canvas_sound_src_ok($src, $origin)
{
    $src = ws_canvas_key_text($src);

    if (preg_match('~^/(?![/\\\\])~', $src)) {
        return true;
    }

    return ($origin !== '') && preg_match('~^https?://~i', $src) && (strtolower(substr($src, 0, strlen($origin) + 1)) === strtolower($origin . '/'));
}

/**
 * The document's sounds as the editor uses them: an entry that is no
 * object, has no id or another site's address left out, at most 20, the
 * numbers in range (M.soundList()). Pure.
 *
 * @param array  $doc
 * @param string $origin
 * @return array[]
 */
function ws_canvas_sound_list($doc, $origin)
{
    $list = (isset($doc['sounds']) && is_array($doc['sounds'])) ? array_values($doc['sounds']) : array();
    $list = array_slice(array_values(array_filter($list, function ($s) use ($origin) {
        // The id is truthy as JavaScript reads it: '0' counts, 0 and '' do not.
        return is_array($s) && !in_array($s['id'] ?? null, array(null, false, '', 0, 0.0), true) && ws_canvas_sound_src_ok($s['src'] ?? '', $origin);
    })), 0, ws_canvas_sound_max());

    return array_map(function ($s) {
        $length = ws_canvas_sound_number($s, 'length', 0, 3600000, 0);
        $from = ws_canvas_sound_number($s, 'from', 0, $length, 0);
        $to = ws_canvas_sound_number($s, 'to', $from, $length, $length);

        return array(
            'id' => ws_canvas_key_string($s['id']), 'fileId' => ws_canvas_key_number($s['fileId'] ?? null, 0), 'name' => ws_canvas_key_text($s['name'] ?? null),
            'src' => ws_canvas_key_string($s['src']), 'length' => $length, 'start' => ws_canvas_sound_number($s, 'start', 0, 3600000, 0), 'from' => $from, 'to' => $to,
            'volume' => ws_canvas_sound_number($s, 'volume', 0, 1, 1), 'fadeIn' => ws_canvas_sound_number($s, 'fadeIn', 0, $to - $from, 0),
            'fadeOut' => ws_canvas_sound_number($s, 'fadeOut', 0, $to - $from, 0), 'muted' => !empty($s['muted']),
        );
    }, $list);
}

/**
 * The first free sound id, s1, s2 ... (M.soundId()). Pure.
 *
 * @param array $doc
 * @return string
 */
function ws_canvas_sound_id($doc)
{
    $used = array();

    foreach ((isset($doc['sounds']) && is_array($doc['sounds'])) ? $doc['sounds'] : array() as $s) {
        if (is_array($s) && isset($s['id']) && is_scalar($s['id'])) {
            $used[(string) $s['id']] = true;
        }
    }

    $n = 1;

    while (isset($used['s' . $n])) {
        $n++;
    }

    return 's' . $n;
}

/**
 * Where the open scene starts on the whole timeline (ms): the scenes
 * before it back to back (M.sceneStartAt()). Pure.
 *
 * @param array $doc
 * @return int
 */
function ws_canvas_sound_offset($doc)
{
    $start = 0;

    foreach (ws_canvas_board_scenes_read($doc) as $scene) {
        if ($scene['open']) {
            return $start;
        }

        $start += $scene['duration'];
    }

    // No scene open: sceneStartAt() at index -1 counts none before it.
    return 0;
}

/**
 * A clip's sound as a sound entry at full volume, its place on the whole
 * timeline from offset (clipSound(), clipDetach()). Pure.
 *
 * @param array  $layer
 * @param string $id
 * @param int    $offset
 * @return array
 */
function ws_canvas_sound_of_clip($layer, $id, $offset)
{
    $c = ws_canvas_clip($layer);

    return array(
        'id' => $id, 'fileId' => ws_canvas_key_number($layer['fileId'] ?? null, 0), 'name' => ws_canvas_key_text($layer['name'] ?? null),
        'src' => ws_canvas_key_text($layer['src'] ?? null), 'length' => $c['length'], 'start' => $c['start'] + $offset, 'from' => $c['from'], 'to' => $c['to'],
        'volume' => $c['volume'], 'fadeIn' => 0, 'fadeOut' => 0, 'muted' => false,
    );
}

/**
 * detach_sound (layer: a video): the clip's sound as a sound of its own
 * (doc.sounds) from the same file and times, the clip muted, as the
 * editor's Detach sound (clipDetachWhy(), clipDetach()). Nothing is cut
 * from the file: the clip and the sound read the same source. Pure.
 *
 * @param array  $doc
 * @param array  $op
 * @param string $origin the site's address (ws_canvas_sound_origin())
 * @return array|string the document, or the refusal (layer, locked, sound,
 *                      sound_speed, sound_done, sound_full)
 */
function ws_canvas_sound_detach_op($doc, $op, $origin)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/canvas_edit.php');
    $at = ws_canvas_layer_index($doc, $op['layer'] ?? null);

    if ($at < 0) {
        return 'layer';
    }

    $layer = $doc['layers'][$at];
    $c = ws_canvas_clip($layer);

    if (!empty($layer['locked'])) {
        return 'locked';
    }

    if ((($layer['type'] ?? '') !== 'video') || !$c['sound']) {
        return 'sound';
    }

    if ($c['speed'] != 1) {
        return 'sound_speed';
    }

    $offset = ws_canvas_sound_offset($doc);
    $list = ws_canvas_sound_list($doc, $origin);
    $snd = ws_canvas_sound_of_clip($layer, ws_canvas_sound_id($doc), $offset);

    foreach ($list as $o) {
        if (($o['src'] === $snd['src']) && ($o['from'] == $snd['from']) && ($o['to'] == $snd['to']) && ($o['start'] == $snd['start'])) {
            return 'sound_done';
        }
    }

    if (count($list) >= ws_canvas_sound_max()) {
        return 'sound_full';
    }

    $list[] = $snd;
    $doc['sounds'] = $list;
    $doc['layers'][$at]['muted'] = true;

    return $doc;
}

/**
 * The sounds of a canvas as an agent reads them: id, name, start on the
 * whole timeline, from and to in the file, volume and muted, in ms. Pure.
 *
 * @param mixed $doc decoded as arrays
 * @return array[]
 */
function ws_canvas_sounds_read($doc)
{
    return array_map(function ($s) {
        return array('id' => $s['id'], 'name' => $s['name'], 'start' => $s['start'], 'from' => $s['from'], 'to' => $s['to'], 'volume' => $s['volume'], 'muted' => $s['muted']);
    }, ws_canvas_sound_list(is_array($doc) ? $doc : array(), ws_canvas_sound_origin()));
}

/**
 * A video layer's timing as an agent reads it, null for another layer:
 * start on the open scene, from and to in the file, speed, whether it has
 * a sound track and whether it is muted. Pure.
 *
 * @param array $layer
 * @return array|null
 */
function ws_canvas_clip_read($layer)
{
    if (($layer['type'] ?? '') !== 'video') {
        return null;
    }

    $c = ws_canvas_clip($layer);

    return array('start' => $c['start'], 'from' => $c['from'], 'to' => $c['to'], 'speed' => $c['speed'], 'sound' => $c['sound'], 'muted' => $c['muted']);
}
