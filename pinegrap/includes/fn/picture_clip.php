<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A video clip layer of an Artifact Canvas document as the editor plays and
 * saves it: a PHP twin of the CLIP section of
 * assets/js/pg_image_editor_model.js (M.clipLayer(), M.clipSpan(),
 * M.clipAt(), M.clipRow(), M.clipTouching(), M.clipTransitionMs(),
 * M.clipTransitionStates(), M.clipShowAt(), M.clipFramesAt(), M.clipFx(),
 * M.clipFxColor(), M.clipFxBlur(), M.clipFxVignette(), M.clipFrame(),
 * M.clipSound()) and of the export's clip sounds (soundsMore() of
 * pg_image_editor_clip.js). Pure: it reads a document and answers numbers.
 * Both twins run the fixtures of tests/fixtures/picture_clip; a change to
 * one side changes the other and the fixtures.
 *
 * A layer is named by its place in the list it is read from, as the
 * model's indexOf() names it.
 *
 * Loaded by includes/fn/image_draw.php's frames and the translation job,
 * not by functions.php.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/picture_motion.php');

/**
 * The model's clip lists: CLIP_SPEEDS, CLIP_MIN, CLIP_FX (name, min, max),
 * CLIP_BLUR, CLIP_BORDERS. Pure.
 *
 * @return array
 */
function pg_picture_clip_lists()
{
    return array(
        'speeds'  => array(0.25, 0.5, 1, 1.5, 2, 4),
        'min'     => 100,
        'fx'      => array(array('brightness', -100, 100), array('contrast', -100, 100), array('saturation', -100, 100), array('temperature', -100, 100),
            array('blur', 0, 100), array('vignette', 0, 100)),
        'blur'    => 0.02,
        'borders' => array('#ffffff', '#000000', '#e53935', '#1e88e5'),
    );
}

/**
 * A field read as the model's soundNumber() reads it: Number() of the
 * value, kept in range, the fallback when it is no number (missing, a
 * word, an array). Pure.
 *
 * @param mixed  $a
 * @param string $key
 * @param float  $min
 * @param float  $max
 * @param float  $fallback
 * @return float
 */
function pg_picture_clip_number($a, $key, $min, $max, $fallback)
{
    $v = pg_picture_motion_field($a, $key);

    return is_finite($v) ? max((float) $min, min((float) $max, $v)) : (float) $fallback;
}

/**
 * A clip's timing, twin of M.clipLayer(): numbers in range, the speed the
 * nearest of the list, at least 0.1 s of source. Pure.
 *
 * @param mixed $l
 * @return array length, from, to, start, speed, volume, muted, sound
 */
function pg_picture_clip_layer($l)
{
    $lists = pg_picture_clip_lists();
    $length = pg_picture_clip_number($l, 'length', 0, 36e5, 0);
    $from = pg_picture_clip_number($l, 'from', 0, max(0, $length - $lists['min']), 0);
    $to = pg_picture_clip_number($l, 'to', min($length, $from + $lists['min']), $length, $length);
    $speed = pg_picture_clip_number($l, 'speed', $lists['speeds'][0], $lists['speeds'][count($lists['speeds']) - 1], 1);
    $best = 1.0;

    foreach ($lists['speeds'] as $s) {
        if (abs($s - $speed) < abs($best - $speed)) {
            $best = (float) $s;
        }
    }

    return array(
        'length' => $length, 'from' => $from, 'to' => $to, 'start' => pg_picture_clip_number($l, 'start', 0, 36e5, 0), 'speed' => $best,
        'volume' => pg_picture_clip_number($l, 'volume', 0, 1, 1), 'muted' => is_array($l) && !empty($l['muted']), 'sound' => is_array($l) && !empty($l['sound']),
    );
}

/**
 * Where the clip lies on its document's timeline, twin of M.clipSpan().
 * Pure.
 *
 * @param mixed $l
 * @return array from, to (ms)
 */
function pg_picture_clip_span($l)
{
    $c = pg_picture_clip_layer($l);

    return array('from' => $c['start'], 'to' => $c['start'] + ($c['to'] - $c['from']) / $c['speed']);
}

/**
 * The source time shown at document time $t, twin of M.clipAt(): the
 * source in at rest ($t null); null off the clip's span. Pure.
 *
 * @param mixed      $l
 * @param float|null $t
 * @return float|null
 */
function pg_picture_clip_at($l, $t)
{
    $c = pg_picture_clip_layer($l);

    if ($t === null) {
        return $c['from'];
    }

    $end = $c['start'] + ($c['to'] - $c['from']) / $c['speed'];

    // A 3D drawing's loop starts again until the timeline ends.
    if (is_array($l) && !empty($l['loop3d']) && ($t >= $end) && ($end > $c['start'])) {
        $t = $c['start'] + fmod($t - $c['start'], $end - $c['start']);
    }

    if (($t < $c['start']) || ($t >= $end)) {
        return null;
    }

    return min($c['to'] - 1, $c['from'] + ($t - $c['start']) * $c['speed']);
}

/**
 * Whether a layer is a video clip. Pure.
 *
 * @param mixed $l
 * @return bool
 */
function pg_picture_clip_is($l)
{
    return is_array($l) && (($l['type'] ?? '') === 'video');
}

/**
 * A clip's row key, twin of M.clipRowKey(): its row, else its id. Pure.
 *
 * @param mixed $l
 * @return string
 */
function pg_picture_clip_row_key($l)
{
    $l = is_array($l) ? $l : array();
    $row = $l['row'] ?? null;
    $key = (($row !== null) && ($row !== '')) ? $row : ($l['id'] ?? '');

    return is_bool($key) ? ($key ? 'true' : 'false') : (string) $key;
}

/**
 * The places of the clips on $i's row by their start, twin of
 * M.clipRow() (a stable sort, as the browser's). Pure.
 *
 * @param array $layers
 * @param int   $i
 * @return int[]
 */
function pg_picture_clip_row($layers, $i)
{
    $key = pg_picture_clip_row_key($layers[$i]);
    $row = array();

    foreach ($layers as $n => $o) {
        if (pg_picture_clip_is($o) && (pg_picture_clip_row_key($o) === $key)) {
            $row[] = array($n, pg_picture_clip_span($o)['from']);
        }
    }

    usort($row, function ($a, $b) {
        return ($a[1] == $b[1]) ? $a[0] - $b[0] : (($a[1] < $b[1]) ? -1 : 1);
    });

    return array_column($row, 0);
}

/**
 * The transition out of a clip, twin of M.clipTransition(): kind and ms,
 * null for none. Pure.
 *
 * @param mixed $l
 * @return array|null
 */
function pg_picture_clip_transition($l)
{
    $tr = (is_array($l) && is_array($l['transition'] ?? null)) ? pg_picture_motion_transition($l['transition']) : null;

    return ($tr && ($tr['kind'] !== 'none')) ? $tr : null;
}

/**
 * The shown clip after $i on its row when it starts where $i ends, or
 * before it when it ends where $i starts ($dir -1), twin of
 * M.clipTouching(); null for none. Pure.
 *
 * @param array $layers
 * @param int   $i
 * @param int   $dir
 * @return int|null
 */
function pg_picture_clip_touching($layers, $i, $dir = 1)
{
    $row = array_values(array_filter(pg_picture_clip_row($layers, $i), function ($n) use ($layers) {
        return empty($layers[$n]['hidden']);
    }));
    $at = array_search($i, $row, true);

    if (($at === false) || !isset($row[$at + $dir])) {
        return null;
    }

    $o = $row[$at + $dir];
    $gap = ($dir === -1) ? pg_picture_clip_span($layers[$o])['to'] - pg_picture_clip_span($layers[$i])['from']
        : pg_picture_clip_span($layers[$i])['to'] - pg_picture_clip_span($layers[$o])['from'];

    return (abs($gap) < 1) ? $o : null;
}

/**
 * How long $i's transition runs, twin of M.clipTransitionMs(): its time,
 * never longer than the clip it leads into; 0 for none. Pure.
 *
 * @param array $layers
 * @param int   $i
 * @return float
 */
function pg_picture_clip_transition_ms($layers, $i)
{
    $tr = pg_picture_clip_transition($layers[$i]);
    $next = $tr ? pg_picture_clip_touching($layers, $i, 1) : null;

    if ($next === null) {
        return 0.0;
    }

    $sp = pg_picture_clip_span($layers[$next]);

    return (float) min($tr['ms'], $sp['to'] - $sp['from']);
}

/**
 * How the clip leading out ($a) and the one coming in ($b) are drawn at
 * progress $p, each in its own box, twin of M.clipTransitionStates():
 * from and to, each alpha, x, y, scale, clip (null, or x, y, w, h in the
 * box's units). Pure.
 *
 * @param string $kind
 * @param float  $p
 * @param array  $a
 * @param array  $b
 * @param bool   $a_above
 * @return array
 */
function pg_picture_clip_transition_states($kind, $p, $a, $b, $a_above)
{
    $aw = abs(pg_picture_motion_field($a, 'w'));
    $ah = abs(pg_picture_motion_field($a, 'h'));
    $from = pg_picture_motion_transition_at($kind, $p, $aw, $ah)['from'];
    $to = pg_picture_motion_transition_at($kind, $p, abs(pg_picture_motion_field($b, 'w')), abs(pg_picture_motion_field($b, 'h')))['to'];

    $from = array_merge(array('alpha' => 1.0, 'x' => 0.0, 'y' => 0.0, 'scale' => 1.0), $from ?: array(), array('clip' => null));
    $p = pg_picture_motion_clamp($p, 0, 1);

    if ($a_above && ($kind === 'wipe')) {
        $from['clip'] = array('x' => $aw * $p, 'y' => 0.0, 'w' => $aw * (1 - $p), 'h' => $ah);
        $to['clip'] = null;
    } elseif ($a_above && (($kind === 'fade') || ($kind === 'zoom'))) {
        $from['alpha'] = 1 - $p;
        $to['alpha'] = 1.0;
    }

    return array('from' => $from, 'to' => $to);
}

/**
 * What clip $i shows at document time $t, twin of M.clipShowAt(): at (the
 * source time, null for nothing) and state (a running transition's, else
 * null). Pure.
 *
 * @param array      $layers
 * @param int        $i
 * @param float|null $t
 * @return array at, state
 */
function pg_picture_clip_show_at($layers, $i, $t)
{
    $l = $layers[$i];

    // The loop of a 3D drawing shows nothing over the drawing at rest, nor
    // over a hidden one.
    foreach (empty($l['loop3d']) ? array() : $layers as $o) {
        if (is_array($o) && (($o['id'] ?? null) === $l['loop3d']) && (($t === null) || !empty($o['hidden']))) {
            return array('at' => null, 'state' => null);
        }
    }

    $at = pg_picture_clip_at($l, $t);

    if ($t === null) {
        return array('at' => $at, 'state' => null);
    }

    if ($at !== null) {
        $other = pg_picture_clip_touching($layers, $i, -1);
        $ms = ($other !== null) ? pg_picture_clip_transition_ms($layers, $other) : 0;
        $from = pg_picture_clip_span($l)['from'];

        if ($ms && ($t - $from < $ms)) {
            $p = pg_picture_motion_ease('in-out', ($t - $from) / $ms);
            $states = pg_picture_clip_transition_states(pg_picture_clip_transition($layers[$other])['kind'], $p, $layers[$other], $l, $other > $i);

            return array('at' => $at, 'state' => $states['to']);
        }

        return array('at' => $at, 'state' => null);
    }

    $other = pg_picture_clip_touching($layers, $i, 1);
    $ms = ($other !== null) ? pg_picture_clip_transition_ms($layers, $i) : 0;

    if ($ms) {
        $from = pg_picture_clip_span($layers[$other])['from'];

        if (($t >= $from) && ($t - $from < $ms)) {
            $p = pg_picture_motion_ease('in-out', ($t - $from) / $ms);
            $states = pg_picture_clip_transition_states(pg_picture_clip_transition($l)['kind'], $p, $l, $layers[$other], $i > $other);

            return array('at' => pg_picture_clip_layer($l)['to'] - 1, 'state' => $states['from']);
        }
    }

    return array('at' => null, 'state' => null);
}

/**
 * The source time each visible clip shows in an export's frame at
 * document time $t, twin of M.clipFramesAt(): by layer id, whole ms, null
 * off its span. Pure.
 *
 * @param array $layers
 * @param float $t
 * @return array id => ms|null
 */
function pg_picture_clip_frames_at($layers, $t)
{
    $out = array();

    foreach ($layers as $i => $l) {
        if (pg_picture_clip_is($l) && empty($l['hidden'])) {
            $at = pg_picture_clip_show_at($layers, $i, $t)['at'];
            $out[(string) ($l['id'] ?? '')] = ($at === null) ? null : pg_picture_motion_round($at);
        }
    }

    return $out;
}

/**
 * The time an export asks the clips' frames for: the document's very end
 * as the ms before it, so a clip running to the end holds its last frame
 * (clipFramesAt() of the editor's clip part). Pure.
 *
 * @param float $t
 * @param float $end the document's (or scene's) length
 * @return float
 */
function pg_picture_clip_frame_time($t, $end)
{
    return (($end > 0) && ($t >= $end)) ? $end - 1 : $t;
}

/**
 * A clip's effects, twin of M.clipFx(): whole numbers in range. Pure.
 *
 * @param mixed $l
 * @return array brightness, contrast, saturation, temperature, blur, vignette
 */
function pg_picture_clip_fx($l)
{
    $fx = (is_array($l) && is_array($l['fx'] ?? null)) ? $l['fx'] : array();
    $out = array();

    foreach (pg_picture_clip_lists()['fx'] as $d) {
        $out[$d[0]] = (float) pg_picture_motion_clamp(pg_picture_motion_round(pg_picture_motion_or($fx, $d[0], 0)), $d[1], $d[2]);
    }

    return $out;
}

/**
 * A clip's colour step, twin of M.clipFxColor(): the Adjust tool's matrix
 * and gamma (pg_image_edit_color()), null for none. Pure.
 *
 * @param mixed $l
 * @return array|null matrix, gamma
 */
function pg_picture_clip_fx_color($l)
{
    if (!function_exists('pg_image_edit_color')) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/image_editor.php');
    }

    $fx = pg_picture_clip_fx($l);

    return pg_image_edit_color(array('brightness' => $fx['brightness'], 'contrast' => $fx['contrast'], 'saturation' => $fx['saturation'],
        'exposure' => 0, 'temperature' => $fx['temperature'], 'gamma' => 0));
}

/**
 * A clip's blur, twin of M.clipFxBlur(): the standard deviation in the
 * layer's units, 0 for none. Pure.
 *
 * @param mixed $l
 * @return float
 */
function pg_picture_clip_fx_blur($l)
{
    $b = pg_picture_clip_fx($l)['blur'];
    $side = min(abs(pg_picture_motion_or($l, 'w', 0)), abs(pg_picture_motion_or($l, 'h', 0)));

    return $b ? pg_picture_motion_round($b / 100 * pg_picture_clip_lists()['blur'] * $side * 1000) / 1000 : 0.0;
}

/**
 * A clip's vignette, twin of M.clipFxVignette() (vignetteStops()): [r,
 * opacity] stops, null for none. Pure.
 *
 * @param mixed $l
 * @return array|null
 */
function pg_picture_clip_fx_vignette($l)
{
    $a = 0.8 * pg_picture_motion_clamp(pg_picture_clip_fx($l)['vignette'], 0, 100) / 100;

    return $a ? array(array(0.4, 0), array(0.7, pg_picture_motion_round(0.3 * $a * 1e4) / 1e4), array(1, pg_picture_motion_round($a * 1e4) / 1e4)) : null;
}

/**
 * A clip's frame for picture in picture, twin of M.clipFrame(): radius
 * (layer units, at most half the shorter side), border (a colour of the
 * list, '' for none) and its width. Pure.
 *
 * @param mixed $l
 * @return array radius, border, width
 */
function pg_picture_clip_frame($l)
{
    $side = min(abs(pg_picture_motion_or($l, 'w', 0)), abs(pg_picture_motion_or($l, 'h', 0)));
    $radius = pg_picture_motion_round(pg_picture_motion_clamp(pg_picture_motion_or($l, 'radius', 0), 0, $side / 2));
    $border = (is_array($l) && is_string($l['border'] ?? null) && in_array($l['border'], pg_picture_clip_lists()['borders'], true)) ? $l['border'] : '';

    return array('radius' => $radius, 'border' => $border, 'width' => ($border !== '') ? max(2, pg_picture_motion_round($side * 0.015)) : 0);
}

/**
 * The clips' own sounds an export mixes in, twin of soundsMore() of the
 * editor's clip part over M.clipSound(): every scene's clips from its
 * start (the open document's with one scene), the heard ones only, as
 * entries of doc.sounds. A heard clip whose address is not one of the
 * site's root paths answers null, as a sound's does
 * (pg_picture_tr_mix_plan()). Pure.
 *
 * @param array $doc
 * @return array|null
 */
function pg_picture_clip_sounds($doc)
{
    $scenes = pg_picture_motion_scenes(is_array($doc) ? $doc : array());
    $parts = array();

    if (count($scenes) < 2) {
        $parts[] = array('layers' => (is_array($doc) && is_array($doc['layers'] ?? null)) ? $doc['layers'] : array(), 'offset' => 0.0);
    } else {
        $offset = 0.0;

        foreach ($scenes as $s) {
            $parts[] = array('layers' => $s['layers'], 'offset' => $offset);
            $offset += $s['duration'];
        }
    }

    $out = array();

    foreach ($parts as $part) {
        foreach ($part['layers'] as $l) {
            if (!pg_picture_clip_is($l)) {
                continue;
            }

            $c = pg_picture_clip_layer($l);

            if ($c['muted'] || !$c['sound'] || !empty($l['hidden']) || ($c['speed'] != 1)) {
                continue;
            }

            $src = is_string($l['src'] ?? null) ? $l['src'] : '';

            if (!preg_match('#^/(?![/\\\\])#', $src)) {
                return null;
            }

            $out[] = array('id' => 'clip-' . (is_scalar($l['id'] ?? null) ? (string) $l['id'] : ''), 'fileId' => (int) pg_picture_motion_or($l, 'fileId', 0),
                'name' => is_scalar($l['name'] ?? null) ? (string) $l['name'] : '', 'src' => $src, 'length' => $c['length'], 'start' => $c['start'] + $part['offset'], 'from' => $c['from'], 'to' => $c['to'],
                'volume' => $c['volume'], 'fadeIn' => 0, 'fadeOut' => 0, 'muted' => false);
        }
    }

    return $out;
}

/**
 * Whether any scene of a document holds a visible video clip. Pure.
 *
 * @param mixed $doc arrays
 * @return bool
 */
function pg_picture_clip_any($doc)
{
    foreach (pg_picture_motion_scenes(is_array($doc) ? $doc : array()) as $s) {
        foreach ($s['layers'] as $l) {
            if (pg_picture_clip_is($l) && empty($l['hidden'])) {
                return true;
            }
        }
    }

    return false;
}
