<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The motion of an Artifact Canvas document at one moment, as the editor
 * plays it: a PHP twin of M.motionAt(), M.keyAt(), M.groupMotionAt() (a
 * group's keys in l.gfx, Attach to in l.att), M.docMotion(), M.baseAt(),
 * M.sceneAt(), M.sceneView() and M.sceneTransitionAt() of
 * assets/js/pg_image_editor_model.js. Pure: it reads a document and answers
 * numbers, it paints nothing. Both twins run the fixtures of
 * tests/fixtures/picture_motion; a change to one side changes the other and
 * the fixtures.
 *
 * pg_picture_motion_held() names a motion this twin does not hold (a video
 * clip's own timing, a kind or field it does not know): such a document is
 * left to a browser.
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
 * The model's motion lists: MOTION_IN, MOTION_LOOP, MOTION_EASES, a key's
 * ease when it names none (KEY_EASE), MOTION_BASES, the scenes'
 * SCENE_TRANSITIONS and the time limits. Pure.
 *
 * @return array
 */
function pg_picture_motion_lists()
{
    return array(
        'in' => array('fade', 'slide', 'rise', 'pop', 'zoom', 'wipe', 'spin', 'type', 'draw'),
        'loop' => array('pulse', 'float', 'spin', 'blink', 'wiggle', 'swing'),
        'eases' => array('linear', 'out', 'in', 'in-out', 'back', 'bounce'),
        'key_ease' => 'linear',
        'bases' => array('none', 'zoomin', 'zoomout', 'panleft', 'panright'),
        'transitions' => array('none', 'fade', 'slide', 'zoom', 'wipe'),
        'min' => 1000,
        'max' => 60000,
        'default' => 5000,
        'scene' => 3000,
    );
}

/**
 * A value as JavaScript's Number() reads it: null and '' are 0, a number
 * text its number, true 1; anything else (a missing value, an array, a
 * word) NAN. Pure.
 *
 * @param mixed $v
 * @return float
 */
function pg_picture_motion_num($v)
{
    if ($v === null || $v === false) {
        return 0.0;
    }

    if ($v === true) {
        return 1.0;
    }

    if (is_int($v) || is_float($v)) {
        return (float) $v;
    }

    if (is_string($v)) {
        $s = trim($v);

        return ($s === '') ? 0.0 : (is_numeric($s) ? (float) $s : NAN);
    }

    return NAN;
}

/**
 * $a[$k] read as Number(a.k): a missing key is NAN, as undefined is. Pure.
 *
 * @param mixed  $a
 * @param string $k
 * @return float
 */
function pg_picture_motion_field($a, $k)
{
    return (is_array($a) && array_key_exists($k, $a)) ? pg_picture_motion_num($a[$k]) : NAN;
}

/**
 * Number(v) || fallback: NAN and 0 give the fallback. Pure.
 *
 * @param mixed $a
 * @param string $k
 * @param float $fallback
 * @return float
 */
function pg_picture_motion_or($a, $k, $fallback)
{
    $n = pg_picture_motion_field($a, $k);

    return (is_nan($n) || $n == 0) ? (float) $fallback : $n;
}

/**
 * Math.round(): halves up, also below zero. Pure.
 *
 * @param float $n
 * @return float
 */
function pg_picture_motion_round($n)
{
    return floor($n + 0.5);
}

/**
 * @param float $v
 * @param float $a
 * @param float $b
 * @return float
 */
function pg_picture_motion_clamp($v, $a, $b)
{
    return max($a, min($b, $v));
}

/**
 * Whether $a[$k] holds a phase with a kind: a['in'] && a['in'].kind,
 * the kind as JavaScript tests it, so '0' and an empty list are set
 * (PHP's empty() calls them unset). Pure.
 *
 * @param mixed  $a
 * @param string $k
 * @return bool
 */
function pg_picture_motion_phase($a, $k)
{
    if (!is_array($a) || !isset($a[$k]) || !is_array($a[$k]) || !isset($a[$k]['kind'])) {
        return false;
    }

    $kind = $a[$k]['kind'];

    return !($kind === false || $kind === '' || $kind === 0 || (is_float($kind) && ($kind == 0 || is_nan($kind))));
}

/**
 * An eased progress, twin of M.easeAt(). Pure.
 *
 * @param string $name
 * @param float  $p
 * @return float
 */
function pg_picture_motion_ease($name, $p)
{
    $p = pg_picture_motion_clamp((float) $p, 0, 1);

    // JavaScript's switch compares strictly; PHP's switch compares loosely,
    // so true (and 0 on PHP 7) would match 'out'. Only a name is an ease.
    if (!is_string($name)) {
        return $p;
    }

    switch ($name) {
        case 'out':
            return 1 - pow(1 - $p, 3);
        case 'in':
            return $p * $p * $p;
        case 'in-out':
            return ($p < 0.5) ? 4 * $p * $p * $p : 1 - pow(-2 * $p + 2, 3) / 2;
        case 'back':
            return ($p >= 1) ? 1.0 : 1 + 2.70158 * pow($p - 1, 3) + 1.70158 * pow($p - 1, 2);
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
 * A layer at rest. Pure.
 *
 * @return array opacity, x, y, scale, rot, clip, draw, chars
 */
function pg_picture_motion_rest()
{
    return array('opacity' => 1.0, 'x' => 0.0, 'y' => 0.0, 'scale' => 1.0, 'rot' => 0.0, 'clip' => null, 'draw' => 1.0, 'chars' => null);
}

/**
 * A phase's length, ms, or the fallback. Pure.
 *
 * @param mixed $a
 * @param float $fallback
 * @return float
 */
function pg_picture_motion_ms($a, $fallback)
{
    $ms = pg_picture_motion_field($a, 'ms');

    return ($ms > 0) ? $ms : (float) $fallback;
}

/**
 * A phase's delay, ms. Pure.
 *
 * @param mixed $a
 * @return float
 */
function pg_picture_motion_delay($a)
{
    $d = pg_picture_motion_field($a, 'delay');

    return ($d > 0) ? $d : 0.0;
}

/**
 * Where a layer's exit ends when it has its own end on the timeline
 * (out.at), null when the exit counts back from the end. Twin of the
 * model's motionAt0(). Pure.
 *
 * @param mixed $a the layer's anim
 * @return float|null
 */
function pg_picture_motion_own_end($a)
{
    if (!pg_picture_motion_phase($a, 'out') || empty($a['out']['at'])) {
        return null;
    }

    $at = pg_picture_motion_num($a['out']['at']);

    return ($at > 0) ? $at : null;
}

/**
 * When each phase runs on a timeline of $end ms, twin of M.motionSpans().
 * Pure.
 *
 * @param array $l
 * @param float $end
 * @return array inStart, inEnd, loopStart, loopEnd, outStart, outEnd (null
 *               for a phase the layer lacks)
 */
function pg_picture_motion_spans($l, $end)
{
    $a = (isset($l['anim']) && is_array($l['anim'])) ? $l['anim'] : array();
    $sp = array('inStart' => null, 'inEnd' => null, 'loopStart' => null, 'loopEnd' => null, 'outStart' => null, 'outEnd' => null);

    if (pg_picture_motion_phase($a, 'in')) {
        $sp['inStart'] = pg_picture_motion_delay($a['in']);
        $sp['inEnd'] = $sp['inStart'] + pg_picture_motion_ms($a['in'], 800);
    }

    if (pg_picture_motion_phase($a, 'out')) {
        $own = pg_picture_motion_own_end($a);
        $sp['outEnd'] = ($own === null) ? max(0, $end - pg_picture_motion_delay($a['out'])) : min($own, $end);
        $sp['outStart'] = max(0, $sp['outEnd'] - pg_picture_motion_ms($a['out'], 800));
    }

    if (pg_picture_motion_phase($a, 'loop')) {
        $sp['loopStart'] = (($sp['inEnd'] === null) ? 0 : $sp['inEnd']) + pg_picture_motion_delay($a['loop']);
        $sp['loopEnd'] = ($sp['outStart'] === null) ? $end : $sp['outStart'];
    }

    return $sp;
}

/**
 * A direction as the step it moves by (MOTION_STEP), up for any other.
 * Pure.
 *
 * @param mixed $dir
 * @return array
 */
function pg_picture_motion_step($dir)
{
    $steps = array('left' => array(-1, 0), 'right' => array(1, 0), 'up' => array(0, -1), 'down' => array(0, 1));

    return (is_string($dir) && isset($steps[$dir])) ? $steps[$dir] : $steps['up'];
}

/**
 * An in kind at eased progress $e (0 hidden or away, 1 at rest), twin of
 * the model's motionEnter(). Pure.
 *
 * @param array  $l
 * @param string $kind
 * @param float  $e
 * @param mixed  $dir
 * @param bool   $started
 * @return array
 */
function pg_picture_motion_enter($l, $kind, $e, $dir, $started)
{
    $st = pg_picture_motion_rest();
    $step = pg_picture_motion_step($dir);
    $w = abs(pg_picture_motion_or($l, 'w', 0));
    $h = abs(pg_picture_motion_or($l, 'h', 0));
    $along = $step[0] ? $w : $h;
    $sign = ($dir === 'left') ? -1 : 1;
    $sides = array('left' => 'right', 'right' => 'left', 'up' => 'bottom', 'down' => 'top');

    switch ($kind) {
        case 'fade':
            $st['opacity'] = $e;
            break;
        case 'slide':
            $st['x'] = -$step[0] * $along * (1 - $e);
            $st['y'] = -$step[1] * $along * (1 - $e);
            $st['opacity'] = $started ? 1.0 : 0.0;
            break;
        case 'rise':
            $st['x'] = -$step[0] * $along * 0.25 * (1 - $e);
            $st['y'] = -$step[1] * $along * 0.25 * (1 - $e);
            $st['opacity'] = $e;
            break;
        case 'pop':
            $st['scale'] = 0.3 + 0.7 * $e;
            $st['opacity'] = pg_picture_motion_clamp($e * 2, 0, 1);
            break;
        case 'zoom':
            $st['scale'] = 1.5 - 0.5 * $e;
            $st['opacity'] = $e;
            break;
        case 'wipe':
            $st['clip'] = ($e < 1) ? array('side' => (is_string($dir) && isset($sides[$dir])) ? $sides[$dir] : 'bottom', 'f' => $e) : null;
            break;
        case 'spin':
            $st['rot'] = -$sign * 180 * (1 - $e);
            $st['scale'] = 0.5 + 0.5 * $e;
            $st['opacity'] = $e;
            break;
        case 'draw':
            $st['draw'] = $e;
            break;
        case 'type':
            // Characters as Array.from() counts them: code points.
            $text = (isset($l['text']) && $l['text'] !== '' && $l['text'] !== null && $l['text'] !== false) ? (string) $l['text'] : '';
            $n = preg_match_all('/./us', $text);
            $st['chars'] = ($e >= 1) ? null : (int) floor($e * (int) $n + 1e-9);
            break;
    }

    return $st;
}

/**
 * A loop kind at phase $f of its period (0 and 1 at rest), twin of the
 * model's motionLoop(). Pure.
 *
 * @param array  $l
 * @param string $kind
 * @param float  $f
 * @param mixed  $dir
 * @return array
 */
function pg_picture_motion_loop($l, $kind, $f, $dir)
{
    $st = pg_picture_motion_rest();
    $c = (1 - cos(2 * M_PI * $f)) / 2;
    $step = pg_picture_motion_step($dir);
    $amp = ($step[0] ? abs(pg_picture_motion_or($l, 'w', 0)) : abs(pg_picture_motion_or($l, 'h', 0))) * 0.08;

    switch ($kind) {
        case 'pulse':
            $st['scale'] = 1 + 0.08 * $c;
            break;
        case 'float':
            $st['x'] = $step[0] * $amp * $c;
            $st['y'] = $step[1] * $amp * $c;
            break;
        case 'spin':
            $st['rot'] = (($dir === 'left') ? -1 : 1) * 360 * $f;
            break;
        case 'blink':
            $st['opacity'] = 1 - 0.8 * $c;
            break;
        case 'wiggle':
            $st['rot'] = 6 * sin(4 * M_PI * $f);
            break;
        case 'swing':
            $st['rot'] = 12 * sin(2 * M_PI * $f);
            break;
    }

    return $st;
}

/**
 * Two states composed: opacities and scales multiply, offsets and angles
 * add, the later wipe wins, the least drawn and typed. Pure.
 *
 * @param array $a
 * @param array $b
 * @return array
 */
function pg_picture_motion_compose($a, $b)
{
    return array(
        'opacity' => $a['opacity'] * $b['opacity'],
        'x' => $a['x'] + $b['x'],
        'y' => $a['y'] + $b['y'],
        'scale' => $a['scale'] * $b['scale'],
        'rot' => $a['rot'] + $b['rot'],
        'clip' => $b['clip'] ? $b['clip'] : $a['clip'],
        'draw' => min($a['draw'], $b['draw']),
        'chars' => ($a['chars'] === null) ? $b['chars'] : (($b['chars'] === null) ? $a['chars'] : min($a['chars'], $b['chars'])),
    );
}

/**
 * A layer's keys cleaned as M.keyList() cleans them: objects only,
 * numbers, scale 0.05-10, opacity 0-1, a known ease (else 'key_ease'), in time
 * order. Pure.
 *
 * @param mixed $keys
 * @return array
 */
function pg_picture_motion_key_list($keys)
{
    $lists = pg_picture_motion_lists();
    $out = array();
    $num = function ($k, $name, $fallback) {
        $n = pg_picture_motion_field($k, $name);

        return is_finite($n) ? $n : (float) $fallback;
    };

    foreach ((is_array($keys) && array_values($keys) === $keys) ? $keys : array() as $k) {
        if (!is_array($k)) {
            continue;
        }

        $out[] = array(
            't' => max(0, pg_picture_motion_round($num($k, 't', 0))),
            'x' => $num($k, 'x', 0),
            'y' => $num($k, 'y', 0),
            'scale' => pg_picture_motion_clamp($num($k, 'scale', 1), 0.05, 10),
            'rot' => $num($k, 'rot', 0),
            'opacity' => pg_picture_motion_clamp($num($k, 'opacity', 1), 0, 1),
            'ease' => (isset($k['ease']) && is_string($k['ease']) && in_array($k['ease'], $lists['eases'], true)) ? $k['ease'] : $lists['key_ease'],
        );
    }

    // A stable sort by time, as Array.prototype.sort() is.
    $order = array_keys($out);
    usort($order, function ($i, $j) use ($out) {
        return ($out[$i]['t'] == $out[$j]['t']) ? $i - $j : (($out[$i]['t'] < $out[$j]['t']) ? -1 : 1);
    });

    return array_map(function ($i) use ($out) {
        return $out[$i];
    }, $order);
}

/**
 * The keyed state at $t, twin of M.keyAt(): before the first key and after
 * the last the state holds; between two the later key's ease runs. Null
 * without keys or a playhead. Pure.
 *
 * @param mixed      $keys a layer's anim.keys (or a group's gfx keys)
 * @param float|null $t
 * @return array|null t, x, y, scale, rot, opacity, ease
 */
function pg_picture_motion_key_at($keys, $t)
{
    $keys = pg_picture_motion_key_list($keys);

    if (!$keys || $t === null) {
        return null;
    }

    if ($t <= $keys[0]['t']) {
        return $keys[0];
    }

    for ($i = 1; $i < count($keys); $i++) {
        if ($t < $keys[$i]['t']) {
            $a = $keys[$i - 1];
            $b = $keys[$i];
            $e = pg_picture_motion_ease($b['ease'], ($t - $a['t']) / ($b['t'] - $a['t']));

            return array(
                't' => (float) $t,
                'x' => $a['x'] + ($b['x'] - $a['x']) * $e,
                'y' => $a['y'] + ($b['y'] - $a['y']) * $e,
                'scale' => max(0.05, $a['scale'] + ($b['scale'] - $a['scale']) * $e),
                'rot' => $a['rot'] + ($b['rot'] - $a['rot']) * $e,
                'opacity' => pg_picture_motion_clamp($a['opacity'] + ($b['opacity'] - $a['opacity']) * $e, 0, 1),
                'ease' => $b['ease'],
            );
        }
    }

    return $keys[count($keys) - 1];
}

/**
 * A layer's anim.keys, or null. Pure.
 *
 * @param array $l
 * @return mixed
 */
function pg_picture_motion_layer_keys($l)
{
    return (isset($l['anim']) && is_array($l['anim']) && isset($l['anim']['keys'])) ? $l['anim']['keys'] : null;
}

/**
 * The layer at playhead $t (ms) on a timeline of $end ms, twin of
 * M.motionAt(): in, then the loop between the end of in and the start of
 * out, then out, then the layer's own keys; composed. A null $t is the
 * rest state. Pure.
 *
 * @param array      $l
 * @param float|null $t
 * @param float      $end
 * @return array opacity, x, y, scale, rot, clip, draw, chars
 */
function pg_picture_motion_at($l, $t, $end)
{
    $st = pg_picture_motion_rest();
    $a = (is_array($l) && isset($l['anim'])) ? $l['anim'] : null;

    if ($t === null || !$a) {
        return $st;
    }

    $sp = pg_picture_motion_spans($l, $end);

    // Past its own end a layer is not drawn.
    if (pg_picture_motion_own_end($a) !== null && $t >= $sp['outEnd']) {
        $st['opacity'] = 0.0;

        return $st;
    }

    if ($sp['inStart'] !== null && $t < $sp['inEnd']) {
        $p = ($t - $sp['inStart']) / ($sp['inEnd'] - $sp['inStart']);
        $ease = isset($a['in']['ease']) ? $a['in']['ease'] : null;
        $st = pg_picture_motion_compose($st, pg_picture_motion_enter($l, $a['in']['kind'], pg_picture_motion_ease($ease, $p), isset($a['in']['dir']) ? $a['in']['dir'] : null, $t > $sp['inStart']));
    }

    if ($sp['loopStart'] !== null && $t >= $sp['loopStart'] && $t < $sp['loopEnd']) {
        $ms = pg_picture_motion_ms($a['loop'], 1500);
        $p = fmod($t - $sp['loopStart'], $ms) / $ms;
        $st = pg_picture_motion_compose($st, pg_picture_motion_loop($l, $a['loop']['kind'], $p, isset($a['loop']['dir']) ? $a['loop']['dir'] : null));
    }

    if ($sp['outStart'] !== null && $t >= $sp['outStart']) {
        $back = array('left' => 'right', 'right' => 'left', 'up' => 'down', 'down' => 'up');
        $dir = isset($a['out']['dir']) ? $a['out']['dir'] : null;
        $p = ($sp['outEnd'] > $sp['outStart']) ? ($t - $sp['outStart']) / ($sp['outEnd'] - $sp['outStart']) : 1;
        $ease = isset($a['out']['ease']) ? $a['out']['ease'] : null;
        $st = pg_picture_motion_compose($st, pg_picture_motion_enter($l, $a['out']['kind'], 1 - pg_picture_motion_ease($ease, $p), (is_string($dir) && isset($back[$dir])) ? $back[$dir] : 'down', $p < 1));
    }

    // The layer's own keyframes on top of its presets.
    $k = pg_picture_motion_key_at(pg_picture_motion_layer_keys($l), $t);

    if ($k) {
        $st = pg_picture_motion_compose($st, array('opacity' => $k['opacity'], 'x' => $k['x'], 'y' => $k['y'], 'scale' => $k['scale'], 'rot' => $k['rot']) + pg_picture_motion_rest());
    }

    return $st;
}

/**
 * The document's motion with its defaults, twin of M.docMotion(): 5 s,
 * repeat forever (0), no base move; 1-60 s. Pure.
 *
 * @param array $doc
 * @return array duration, loop, base
 */
function pg_picture_motion_doc($doc)
{
    $lists = pg_picture_motion_lists();
    $m = (is_array($doc) && !empty($doc['motion']) && is_array($doc['motion'])) ? $doc['motion'] : array();
    $d = pg_picture_motion_round(pg_picture_motion_or($m, 'duration', $lists['default']));
    $loop = pg_picture_motion_round(pg_picture_motion_or($m, 'loop', 0));

    return array(
        'duration' => pg_picture_motion_clamp($d, $lists['min'], $lists['max']),
        'loop' => ($loop > 0) ? $loop : 0.0,
        'base' => (isset($m['base']) && is_string($m['base']) && in_array($m['base'], $lists['bases'], true)) ? $m['base'] : 'none',
    );
}

/**
 * The base move of the picture under the layers at $t, twin of
 * M.baseAt(): a scale round the centre and a shift as shares of the size.
 * Pure.
 *
 * @param string $base
 * @param float  $t
 * @param float  $end
 * @return array scale, x, y
 */
function pg_picture_motion_base_at($base, $t, $end)
{
    $p = ($end > 0) ? pg_picture_motion_clamp($t / $end, 0, 1) : 0;

    switch ($base) {
        case 'zoomin':
            return array('scale' => 1 + 0.15 * $p, 'x' => 0.0, 'y' => 0.0);
        case 'zoomout':
            return array('scale' => 1.15 - 0.15 * $p, 'x' => 0.0, 'y' => 0.0);
        case 'panleft':
            return array('scale' => 1.12, 'x' => 0.05 - 0.1 * $p, 'y' => 0.0);
        case 'panright':
            return array('scale' => 1.12, 'x' => -0.05 + 0.1 * $p, 'y' => 0.0);
    }

    return array('scale' => 1.0, 'x' => 0.0, 'y' => 0.0);
}

/**
 * The groups a layer is in, the outermost first (l.grp). Pure.
 *
 * @param mixed $l
 * @return array
 */
function pg_picture_motion_group_path($l)
{
    if (!is_array($l) || !isset($l['grp']) || !is_array($l['grp'])) {
        return array();
    }

    return array_values(array_filter($l['grp'], function ($g) {
        return is_string($g) && $g !== '';
    }));
}

/**
 * A layer's box numbers: x, y, w, h, rot. Pure.
 *
 * @param array $l
 * @return array
 */
function pg_picture_motion_box($l)
{
    $n = function ($k) use ($l) {
        return (is_array($l) && isset($l[$k]) && is_numeric($l[$k])) ? (float) $l[$k] : 0.0;
    };

    return array('x' => $n('x'), 'y' => $n('y'), 'w' => $n('w'), 'h' => $n('h'), 'rot' => $n('rot'));
}

/**
 * The upright box round group $gid's layers, turned ones by their corners;
 * null for none. Twin of M.groupBox(). Pure.
 *
 * @param array  $layers
 * @param string $gid
 * @return array|null x, y, w, h
 */
function pg_picture_motion_group_box($layers, $gid)
{
    $xs = array();
    $ys = array();

    foreach ($layers as $l) {
        if (!in_array($gid, pg_picture_motion_group_path($l), true)) {
            continue;
        }

        $b = pg_picture_motion_box($l);
        $r = $b['rot'] * M_PI / 180;
        $c = cos($r);
        $s = sin($r);
        $cx = $b['x'] + $b['w'] / 2;
        $cy = $b['y'] + $b['h'] / 2;

        foreach (array(array(0, 0), array($b['w'], 0), array($b['w'], $b['h']), array(0, $b['h'])) as $p) {
            $dx = $p[0] - $b['w'] / 2;
            $dy = $p[1] - $b['h'] / 2;
            $xs[] = $c * $dx - $s * $dy + $cx;
            $ys[] = $s * $dx + $c * $dy + $cy;
        }
    }

    if (!$xs) {
        return null;
    }

    $x = min($xs);
    $y = min($ys);

    return array('x' => $x, 'y' => $y, 'w' => max($xs) - $x, 'h' => max($ys) - $y);
}

/**
 * $st (a state round cx, cy) carried by $k (a state round gx, gy), twin of
 * the model's motionAround(); $fade multiplies the opacity too. Pure.
 *
 * @param array $st
 * @param float $cx
 * @param float $cy
 * @param float $gx
 * @param float $gy
 * @param array $k  x, y, scale, rot, opacity
 * @param bool  $fade
 * @return array
 */
function pg_picture_motion_around($st, $cx, $cy, $gx, $gy, $k, $fade)
{
    $a = $k['rot'] * M_PI / 180;
    $px = $cx + $st['x'] - $gx;
    $py = $cy + $st['y'] - $gy;

    $st['x'] = $gx + $k['x'] + $k['scale'] * ($px * cos($a) - $py * sin($a)) - $cx;
    $st['y'] = $gy + $k['y'] + $k['scale'] * ($px * sin($a) + $py * cos($a)) - $cy;
    $st['scale'] = $st['scale'] * $k['scale'];
    $st['rot'] = $st['rot'] + $k['rot'];

    if ($fade) {
        $st['opacity'] = $st['opacity'] * $k['opacity'];
    }

    return $st;
}

/**
 * The layer with id $id; null for none. Pure.
 *
 * @param array $layers
 * @param mixed $id
 * @return array|null
 */
function pg_picture_motion_layer($layers, $id)
{
    foreach ($layers as $l) {
        if (is_array($l) && array_key_exists('id', $l) && $l['id'] === $id) {
            return $l;
        }
    }

    return null;
}

/**
 * Target att as the follower reads it (the model's attachTarget()): the
 * layer, or a group of two or more as a layer of its box carrying the
 * group's path and look and no motion of its own; null when it is gone.
 * Pure.
 *
 * @param array  $layers
 * @param string $att
 * @return array|null
 */
function pg_picture_motion_attach_target($layers, $att)
{
    $gid = (strpos($att, 'group:') === 0) ? (string) substr($att, 6) : '';

    if ($gid === '') {
        return ($att !== '') ? pg_picture_motion_layer($layers, $att) : null;
    }

    $src = array_values(array_filter($layers, function ($o) use ($gid) {
        return in_array($gid, pg_picture_motion_group_path($o), true);
    }));

    if (count($src) < 2) {
        return null;
    }

    $path = pg_picture_motion_group_path($src[0]);
    $b = pg_picture_motion_group_box($layers, $gid);

    return array('id' => $att, 'type' => 'group', 'x' => $b['x'], 'y' => $b['y'], 'w' => $b['w'], 'h' => $b['h'], 'rot' => 0,
        'grp' => array_slice($path, 0, array_search($gid, $path, true) + 1), 'gfx' => isset($src[0]['gfx']) ? $src[0]['gfx'] : null);
}

/**
 * Layer $l at playhead $t with the motion of what it is attached to and
 * then its groups' keys composed over it, the innermost first; twin of
 * M.groupMotionAt(). The result is a state round $l's own centre. $seen:
 * the attachments walked so far; $skip: the outer groups left to a
 * follower's own pass. Pure.
 *
 * @param array      $layers the scene's layers
 * @param array      $l
 * @param float|null $t
 * @param float      $end
 * @param array      $seen
 * @param int        $skip
 * @return array
 */
function pg_picture_motion_layer_at($layers, $l, $t, $end, $seen = array(), $skip = 0)
{
    $st = pg_picture_motion_at($l, $t, $end);

    if ($t === null) {
        return $st;
    }

    $b = pg_picture_motion_box($l);
    $cx = $b['x'] + $b['w'] / 2;
    $cy = $b['y'] + $b['h'] / 2;
    $path = pg_picture_motion_group_path($l);

    // Attach to: the target's move, turn and size round its centre.
    $att = (isset($l['att']) && is_string($l['att'])) ? $l['att'] : '';
    $id = isset($l['id']) ? $l['id'] : null;

    if ($att !== '' && !in_array($id, $seen, true)) {
        $tg = pg_picture_motion_attach_target($layers, $att);

        if ($tg && !in_array($tg['id'], $seen, true)) {
            $tpath = pg_picture_motion_group_path($tg);
            $shared = 0;

            while ($shared < count($path) && $shared < count($tpath) && $path[$shared] === $tpath[$shared]) {
                $shared++;
            }

            $ts = pg_picture_motion_layer_at($layers, $tg, $t, $end, array_merge($seen, array($id)), $shared);
            $tb = pg_picture_motion_box($tg);
            $st = pg_picture_motion_around($st, $cx, $cy, $tb['x'] + $tb['w'] / 2, $tb['y'] + $tb['h'] / 2, $ts, false);
        }
    }

    for ($i = count($path) - 1; $i >= $skip; $i--) {
        $fx = (isset($l['gfx'][$path[$i]]) && is_array($l['gfx'][$path[$i]])) ? $l['gfx'][$path[$i]] : null;
        $keys = ($fx && isset($fx['keys']) && is_array($fx['keys'])) ? $fx['keys'] : array();
        $k = $keys ? pg_picture_motion_key_at($keys, $t) : null;

        if (!$k) {
            continue;
        }

        $gb = pg_picture_motion_group_box($layers, $path[$i]);
        $gb = $gb ? $gb : array('x' => $cx, 'y' => $cy, 'w' => 0, 'h' => 0);
        $st = pg_picture_motion_around($st, $cx, $cy, $gb['x'] + $gb['w'] / 2, $gb['y'] + $gb['h'] / 2, $k, true);
    }

    return $st;
}

/**
 * A scene transition with its defaults (the model's sceneTransition()).
 * Pure.
 *
 * @param mixed $tr
 * @return array kind, ms
 */
function pg_picture_motion_transition($tr)
{
    $lists = pg_picture_motion_lists();
    $tr = is_array($tr) ? $tr : array();

    return array(
        'kind' => (isset($tr['kind']) && is_string($tr['kind']) && in_array($tr['kind'], $lists['transitions'], true)) ? $tr['kind'] : 'none',
        'ms' => pg_picture_motion_clamp(pg_picture_motion_round(pg_picture_motion_or($tr, 'ms', 600) / 100) * 100, 100, 2000),
    );
}

/**
 * The scenes as they play, the open one filled from the document; one for
 * a document without scenes. Twin of M.sceneList(). Pure.
 *
 * @param array $doc
 * @return array of id, layers, background, duration, transition, open
 */
function pg_picture_motion_scenes($doc)
{
    $lists = pg_picture_motion_lists();
    $board = (isset($doc['artboard']) && is_array($doc['artboard'])) ? $doc['artboard'] : array();
    $bg = (isset($board['background']) && is_string($board['background'])) ? $board['background'] : '#ffffff';
    $layers = (isset($doc['layers']) && is_array($doc['layers'])) ? $doc['layers'] : array();
    $duration = pg_picture_motion_doc($doc)['duration'];

    // Only a list of scenes counts, as Array.isArray() reads it.
    if (empty($doc['scenes']) || !is_array($doc['scenes']) || array_values($doc['scenes']) !== $doc['scenes']) {
        return array(array('id' => '', 'layers' => $layers, 'background' => $bg, 'duration' => $duration, 'transition' => pg_picture_motion_transition(null), 'open' => true));
    }

    $out = array();

    foreach ($doc['scenes'] as $s) {
        $s = is_array($s) ? $s : array();
        $open = isset($s['id'], $doc['scene']) && $s['id'] === $doc['scene'];

        $out[] = array(
            'id' => isset($s['id']) ? $s['id'] : null,
            'layers' => $open ? $layers : ((isset($s['layers']) && is_array($s['layers'])) ? $s['layers'] : array()),
            'background' => $open ? $bg : ((isset($s['background']) && is_string($s['background'])) ? $s['background'] : '#ffffff'),
            'duration' => $open ? $duration : pg_picture_motion_clamp(pg_picture_motion_round(pg_picture_motion_or($s, 'duration', $lists['scene'])), $lists['min'], $lists['max']),
            'transition' => pg_picture_motion_transition(isset($s['transition']) ? $s['transition'] : null),
            'open' => $open,
        );
    }

    return $out;
}

/**
 * The whole length: every scene back to back, ms. Pure.
 *
 * @param array $doc
 * @return float
 */
function pg_picture_motion_total($doc)
{
    return (float) array_sum(array_column(pg_picture_motion_scenes($doc), 'duration'));
}

/**
 * The moment $t of the whole animation, twin of M.sceneAt(): the scene
 * playing (index) at its own time (local) and, while the previous scene's
 * transition runs, that scene (from), the kind and its eased progress p.
 * Pure.
 *
 * @param array $doc
 * @param float $t
 * @return array index, local, from, kind, p
 */
function pg_picture_motion_scene_at($doc, $t)
{
    $list = pg_picture_motion_scenes($doc);
    $start = 0.0;
    $t = pg_picture_motion_num($t);
    $t = max(0, is_nan($t) ? 0 : $t);

    for ($i = 0; $i < count($list) - 1; $i++) {
        if ($t < $start + $list[$i]['duration']) {
            break;
        }

        $start += $list[$i]['duration'];
    }

    $local = min($t - $start, $list[$i]['duration']);
    $at = array('index' => $i, 'local' => $local, 'from' => null, 'kind' => 'none', 'p' => 1.0);
    $tr = ($i > 0) ? $list[$i - 1]['transition'] : null;
    $ms = $tr ? min($tr['ms'], $list[$i]['duration']) : 0;

    if ($tr && $tr['kind'] !== 'none' && $local < $ms) {
        $at['from'] = $i - 1;
        $at['kind'] = $tr['kind'];
        $at['p'] = pg_picture_motion_ease('in-out', $local / $ms);
    }

    return $at;
}

/**
 * Scene $i as a document of its own (M.sceneView()): its layers,
 * background and duration in place of the open scene's. Pure.
 *
 * @param array $doc
 * @param int   $i
 * @return array
 */
function pg_picture_motion_scene_view($doc, $i)
{
    $s = pg_picture_motion_scenes($doc)[$i];
    $view = $doc;
    $view['layers'] = $s['layers'];
    $view['motion'] = array('duration' => $s['duration']) + pg_picture_motion_doc($doc);

    if (!empty($doc['artboard']) && is_array($doc['artboard'])) {
        $view['artboard']['background'] = $s['background'];
    }

    unset($view['scenes'], $view['scene']);

    return $view;
}

/**
 * How two scenes are drawn at a transition's progress $p on a $w x $h
 * frame, twin of M.sceneTransitionAt(): from (null when the kind is none)
 * and to, each alpha, x, y, scale; to's clip the part a wipe shows. Pure.
 *
 * @param string $kind
 * @param float  $p
 * @param float  $w
 * @param float  $h
 * @return array from, to
 */
function pg_picture_motion_transition_at($kind, $p, $w, $h)
{
    $from = array('alpha' => 1.0, 'x' => 0.0, 'y' => 0.0, 'scale' => 1.0);
    $to = array('alpha' => 1.0, 'x' => 0.0, 'y' => 0.0, 'scale' => 1.0, 'clip' => null);
    $p = pg_picture_motion_clamp($p, 0, 1);

    switch ($kind) {
        case 'fade':
            $to['alpha'] = $p;
            break;
        case 'slide':
            $from['x'] = -$w * $p;
            $to['x'] = $w * (1 - $p);
            break;
        case 'zoom':
            $to['scale'] = 0.6 + 0.4 * $p;
            $to['alpha'] = $p;
            $from['scale'] = 1 + 0.15 * $p;
            break;
        case 'wipe':
            $to['clip'] = array('x' => 0.0, 'y' => 0.0, 'w' => $w * $p, 'h' => (float) $h);
            break;
        default:
            $from = null;
    }

    return array('from' => $from, 'to' => $to);
}

/**
 * Every drawn layer of a scene's document at its own time $t: hidden
 * layers left out, a redaction at rest (it never moves), the rest by
 * pg_picture_motion_layer_at(). As the editor's paintMoving() reads them.
 * Pure.
 *
 * @param array $view a scene's document (pg_picture_motion_scene_view())
 * @param float $t
 * @return array id => state, in the layers' order; base: the base move
 */
function pg_picture_motion_scene_states($view, $t)
{
    $m = pg_picture_motion_doc($view);
    $layers = (isset($view['layers']) && is_array($view['layers'])) ? $view['layers'] : array();
    $states = array();

    foreach ($layers as $l) {
        if (!is_array($l) || !empty($l['hidden'])) {
            continue;
        }

        $id = isset($l['id']) ? (string) $l['id'] : '';
        $states[$id] = (isset($l['type']) && $l['type'] === 'redact') ? pg_picture_motion_rest() : pg_picture_motion_layer_at($layers, $l, $t, $m['duration']);
    }

    return array('layers' => $states, 'base' => pg_picture_motion_base_at($m['base'], $t, $m['duration']));
}

/**
 * One moment of a canvas's whole animation, as the editor's renderFrame()
 * composes it over its scenes: the scene playing, its time and its layers'
 * states; during a transition the scene before at its last moment and how
 * the two are laid on a $w x $h frame. Pure.
 *
 * @param array $doc a canvas document, decoded as arrays
 * @param float $t   ms on the whole timeline
 * @param float $w
 * @param float $h
 * @return array scene, time, layers, base, from (null, or scene, time,
 *               layers, base), kind, p, fx (null without a transition)
 */
function pg_picture_motion_frame($doc, $t, $w = 0.0, $h = 0.0)
{
    $at = pg_picture_motion_scene_at($doc, $t);
    $now = pg_picture_motion_scene_states(pg_picture_motion_scene_view($doc, $at['index']), $at['local']);
    $frame = array('scene' => $at['index'], 'time' => $at['local'], 'layers' => $now['layers'], 'base' => $now['base'],
        'from' => null, 'kind' => $at['kind'], 'p' => $at['p'], 'fx' => null);

    if ($at['from'] !== null) {
        $end = pg_picture_motion_scenes($doc)[$at['from']]['duration'];
        $then = pg_picture_motion_scene_states(pg_picture_motion_scene_view($doc, $at['from']), $end);
        $frame['from'] = array('scene' => $at['from'], 'time' => $end, 'layers' => $then['layers'], 'base' => $then['base']);
        $frame['fx'] = pg_picture_motion_transition_at($at['kind'], $at['p'], $w, $h);
    }

    return $frame;
}

/**
 * Whether anything of a canvas moves: more than one scene, a layer's or its
 * group's own motion (twins of M.sceneCount() and M.hasMotion()), or a video
 * clip. The length says nothing of it: a still canvas has one too. A base
 * move is a photo's alone and is not asked here. Pure.
 *
 * @param mixed $doc a canvas document, arrays
 * @return bool
 */
function pg_picture_motion_moves($doc)
{
    $scenes = pg_picture_motion_scenes(is_array($doc) ? $doc : array());

    if (count($scenes) > 1) {
        return true;
    }

    foreach ($scenes[0]['layers'] as $l) {
        if (!is_array($l)) {
            continue;
        }

        $a = isset($l['anim']) ? $l['anim'] : null;

        if ((isset($l['type']) && $l['type'] === 'video') || pg_picture_motion_phase($a, 'in') || pg_picture_motion_phase($a, 'loop')
            || pg_picture_motion_phase($a, 'out') || pg_picture_motion_key_list(pg_picture_motion_layer_keys($l))) {
            return true;
        }

        foreach (pg_picture_motion_group_path($l) as $g) {
            if (!empty($l['gfx'][$g]['keys']) && is_array($l['gfx'][$g]['keys'])) {
                return true;
            }
        }
    }

    return false;
}

/**
 * Why this twin does not hold a document's motion, '' when it holds all of
 * it: 'video' for a video clip (its frames and timing are the clip's own)
 * unless the caller reads clips' frames, 'kind' for an in, loop or out kind
 * it does not know, 'field' for a motion field beside in, loop, out and
 * keys, 'unit' for an in or out played by word or by letter. Every scene
 * is read. A document it does not hold is left to a browser. Pure.
 *
 * @param mixed $doc   a canvas document, arrays or objects
 * @param bool  $clips the caller reads a clip's frames (picture_clip.php)
 * @return string '' | video | kind | field | unit
 */
function pg_picture_motion_held($doc, $clips = false)
{
    if (is_object($doc)) {
        $doc = json_decode(json_encode($doc), true);
    }

    $lists = pg_picture_motion_lists();
    $known = array('in' => $lists['in'], 'loop' => $lists['loop'], 'out' => $lists['in']);

    foreach (pg_picture_motion_scenes(is_array($doc) ? $doc : array()) as $s) {
        foreach ($s['layers'] as $l) {
            if (!is_array($l)) {
                continue;
            }

            if (isset($l['type']) && $l['type'] === 'video' && !$clips) {
                return 'video';
            }

            $a = isset($l['anim']) ? $l['anim'] : null;

            if (!is_array($a)) {
                continue;
            }

            foreach ($a as $field => $phase) {
                if ($field === 'keys') {
                    continue;
                }

                if (!isset($known[$field])) {
                    return 'field';
                }

                if (pg_picture_motion_phase($a, $field) && !in_array($phase['kind'], $known[$field], true)) {
                    return 'kind';
                }

                // A text that appears or leaves by word or by letter: the
                // editor cuts each unit from the measured letters.
                if (is_array($phase) && isset($phase['unit']) && in_array($phase['unit'], array('word', 'letter'), true)) {
                    return 'unit';
                }
            }
        }
    }

    return '';
}
