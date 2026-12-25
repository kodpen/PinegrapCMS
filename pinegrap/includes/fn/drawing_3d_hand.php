<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A 3D drawing on the Artifact Canvas changed by hand: what the kept
 * catalogue says of the things in it (their names, the places that take a
 * colour, whether they show bars where words can stand), a draft nobody
 * waits for any more stopped, and the labels of those controls. A change
 * itself is a draft of includes/fn/drawing_3d_layer.php; the address is asked
 * by includes/fn/drawing_3d.php alone. The editor's side is
 * assets/js/pg_image_editor_drawing3dhand.js.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/drawing_3d_things.php');

// The things one drawing may name, and the colours of a thing a person sets.
if (!defined('PG_DRAWING_3D_HAND_THINGS')) {
    define('PG_DRAWING_3D_HAND_THINGS', 40);
}

if (!defined('PG_DRAWING_3D_HAND_COLORS')) {
    define('PG_DRAWING_3D_HAND_COLORS', 6);
}

/**
 * What a person can change on these things. Pure.
 *
 * @param mixed  $catalogue decoded as objects
 * @param mixed  $names     the things' names in it
 * @param string $language  the panel's
 * @return array name => label ('' for none), bars, places (list of place and
 *               color, the largest first); a name the catalogue does not
 *               have is left out
 */
function pg_drawing_3d_about($catalogue, $names, $language)
{
    $things = array();

    foreach (array_slice(is_array($names) ? $names : array(), 0, PG_DRAWING_3D_HAND_THINGS) as $name) {
        $thing = (is_string($name) && ($name !== '')) ? ($catalogue->things->{$name} ?? null) : null;

        if (!($thing instanceof stdClass)) {
            continue;
        }

        $labels = pg_drawing_3d_thing_names($thing);
        $places = array();

        foreach ((($thing->places ?? null) instanceof stdClass) ? get_object_vars($thing->places) : array() as $place => $own) {
            $color = strtolower(is_string($own->color ?? null) ? $own->color : '');

            if (preg_match('/\A#[0-9a-f]{6}\z/', $color) === 1) {
                $places[] = array('place' => (string) $place, 'color' => $color, 'share' => (float) ($own->share ?? 0), 'at' => count($places));
            }
        }

        // The catalogue's own order among places of one size.
        usort($places, function ($a, $b) {
            return ($b['share'] <=> $a['share']) ?: ($a['at'] <=> $b['at']);
        });

        $things[$name] = array(
            'label'  => $labels[$language] ?? $labels[explode('-', (string) $language)[0]] ?? $labels['en'] ?? (string) reset($labels),
            'bars'   => !empty($thing->bars),
            'places' => array_map(function ($place) {
                return array('place' => $place['place'], 'color' => $place['color']);
            }, array_slice($places, 0, PG_DRAWING_3D_HAND_COLORS)),
        );
    }

    return $things;
}

/**
 * Stops a draft while it is drawn. One that has ended stays: its picture may
 * be on its way to somebody.
 *
 * @param string      $scene   the order's recipe, JSON text
 * @param string|null $change  and its change
 * @param array       $context pg_drawing_3d_call()'s
 * @return bool whether it was asked to stop
 */
function pg_drawing_3d_hand_stop($scene, $change, array $context = array())
{
    $body = pg_drawing_3d_body('draft', $scene, ($change === null) ? array() : array('change' => $change));
    $kept = ($body !== '') ? pg_drawing_3d_kept(pg_drawing_3d_id($body), $context) : null;

    if (($kept === null) || isset($kept->answer)) {
        return false;
    }

    pg_drawing_3d_stop(pg_drawing_3d_id($body), $context);

    return true;
}

/**
 * Action drawing3d_about: what a person can change on a drawing's things,
 * and what keeps them from drawing now.
 *
 *   { things: [string] }
 *     -> { status, things: pg_drawing_3d_about()'s,
 *          held: pg_drawing_3d_held()'s }
 *
 * @return array array(payload, HTTP status)
 */
function pg_image_editor_action_drawing3d_about($request, $user)
{
    $refused = lang('3D things cannot be loaded for now. Try again later.');

    if (function_exists('waf_rate_exceeded') && waf_rate_exceeded('drawing_3d_things|' . (int) $user['id'], 'drawing_3d_things', PG_DRAWING_3D_THINGS_PER_MINUTE, 60)) {
        return pg_image_editor_refusal($refused);
    }

    if (session_status() === PHP_SESSION_ACTIVE) {
        session_write_close();
    }

    $read = pg_drawing_3d_catalogue();

    if ($read['result'] !== 'ok') {
        return pg_image_editor_refusal($refused, 200, ($read['result'] === 'off') ? 'off' : '');
    }

    $things = pg_drawing_3d_about($read['body'], $request['things'] ?? null, defined('SOFTWARE_LANGUAGE') ? (string) SOFTWARE_LANGUAGE : 'en');

    return array(array('status' => 'success', 'things' => (object) $things, 'held' => pg_drawing_3d_held()), 200);
}

/**
 * Action drawing3d_stop: a draft another touch has made useless.
 *
 *   { scene: JSON text, change?: JSON text } -> { status }
 *
 * @return array array(payload, HTTP status)
 */
function pg_image_editor_action_drawing3d_stop($request, $user)
{
    $scene = $request['scene'] ?? null;
    $change = $request['change'] ?? null;

    // As many as may be ordered.
    if (is_string($scene) && (strlen($scene) <= PG_DRAWING_3D_SCENE_BYTES) && (($change === null) || (is_string($change) && (strlen($change) <= PG_DRAWING_3D_SCENE_BYTES)))
        && !(function_exists('waf_rate_exceeded') && waf_rate_exceeded('drawing_3d_stop|' . (int) $user['id'], 'drawing_3d_stop', PG_DRAWING_3D_PER_MINUTE, 60))) {
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_write_close();
        }

        pg_drawing_3d_hand_stop($scene, $change);
    }

    return array(array('status' => 'success'), 200);
}

/**
 * The controls' labels, beside the part "3D drawing"'s.
 *
 * @return array key => translated text
 */
function pg_image_editor_strings_drawing3dhand()
{
    return array(
        'drawing3dThing'     => lang('Thing'),
        'drawing3dColors'    => lang('Colors'),
        'drawing3dColor'     => lang('Color {n}'),
        'drawing3dTurn'      => lang('Turn'),
        'drawing3dTilt'      => lang('Tilt'),
        'drawing3dLean'      => lang('Lean'),
        'drawing3dBlank'     => lang('Room for words'),
        'drawing3dScene'     => lang('Scene'),
        'drawing3dGround'    => lang('Ground'),
        'drawing3dLight'     => lang('Lighting'),
        'drawing3dLight_day' => lang('Daylight'),
        'drawing3dLight_warm' => lang('Warm'),
        'drawing3dLight_cool' => lang('Cool'),
        'drawing3dLight_evening' => lang('Evening'),
        'drawing3dLight_night' => lang('Night'),
        'drawing3dAbove'     => lang('From above'),
        'drawing3dByAssistant' => lang('Set by the assistant'),
    );
}
