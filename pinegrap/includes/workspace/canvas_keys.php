<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - an agent's animation keys on a canvas: a layer's keys
 * (anim.keys) and a group's own keys (gfx[gid].keys on every member) set,
 * moved and removed, and read. Each step is the PHP twin of the image
 * editor's Animate tool (M.keyList(), M.keySet(), M.keyMove(), M.keyDrop(),
 * M.groupFx(), M.groupFxSet() in assets/js/pg_image_editor_model.js and
 * setKey() / editKeys() in pg_image_editor_keyframes.js), so the document
 * is the one the editor would have made. The editor does this in
 * JavaScript only; this file holds the server's side of it.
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
 * A number as JavaScript's Number() reads it, or the fallback (keyNumber()).
 * Pure.
 *
 * @param mixed     $value
 * @param int|float $fallback
 * @return int|float
 */
function ws_canvas_key_number($value, $fallback)
{
    if (is_bool($value)) {
        return $value ? 1 : 0;
    }

    if (($value === null) || ($value === '')) {
        return 0;
    }

    if ((is_int($value) || is_float($value) || (is_string($value) && is_numeric(trim($value)))) && is_finite((float) $value)) {
        return ws_canvas_key_plain($value + 0);
    }

    return $fallback;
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
    return array('t' => $t, 'x' => 0, 'y' => 0, 'scale' => 1, 'rot' => 0, 'opacity' => 1, 'ease' => 'in-out');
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
            'ease'    => in_array($k['ease'] ?? null, ws_canvas_key_eases(), true) ? $k['ease'] : 'in-out',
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
        $keys[] = array_merge($at ?: ws_canvas_key_rest($t), array('ease' => 'in-out'), $patch, array('t' => $t));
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
