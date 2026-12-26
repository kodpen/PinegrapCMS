<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The 3D mode of the Artifact Canvas: the ready things of the kept catalogue
 * searched for by a person, a page of them with the tiles' small pictures,
 * and what keeps a person from drawing now. A thing is drawn by the actions
 * of includes/fn/drawing_3d_layer.php; the address itself is asked by
 * includes/fn/drawing_3d.php alone. The editor's side is the 3D mode's part
 * of assets/js/pg_image_editor_drawing3d.js.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/drawing_3d_layer.php');

// The things of one page, and the searches one person may send in a minute.
if (!defined('PG_DRAWING_3D_THINGS_PAGE')) {
    define('PG_DRAWING_3D_THINGS_PAGE', 24);
}

if (!defined('PG_DRAWING_3D_THINGS_PER_MINUTE')) {
    define('PG_DRAWING_3D_THINGS_PER_MINUTE', 60);
}

/**
 * Text as the search of things compares it: lower case, without accents, the
 * Turkish i's as one letter. Pure.
 *
 * @param string $text
 * @return string
 */
function pg_drawing_3d_fold($text)
{
    return mb_strtolower(pg_transliterate_to_ascii(pg_list_search_bare($text)), 'UTF-8');
}

/**
 * A group's name in the panel's language; one the software does not know
 * keeps the catalogue's words. Pure but for lang().
 *
 * @param string $group its key
 * @param mixed  $words the catalogue's
 * @return string
 */
function pg_drawing_3d_group_name($group, $words)
{
    // "Hand tools": "Tools" is the menu's word, translated as such.
    $names = array(
        'web'      => lang('Web pages and devices'),
        'design'   => lang('Design and photo'),
        'shop'     => lang('Shop and parcels'),
        'goods'    => lang('Goods and toys'),
        'money'    => lang('Money'),
        'charts'   => lang('Charts'),
        'time'     => lang('Time'),
        'office'   => lang('Office and school'),
        'mail'     => lang('Mail'),
        'talk'     => lang('Talk and social media'),
        'ai'       => lang('Artificial intelligence'),
        'hosting'  => lang('Hosting and domains'),
        'security' => lang('Security'),
        'signs'    => lang('Signs and symbols'),
        'travel'   => lang('Travel and vehicles'),
        'home'     => lang('Home, plants, things to stand on'),
        'food'     => lang('Food and kitchen'),
        'tools'    => lang('Hand tools'),
    );

    if (isset($names[$group])) {
        return $names[$group];
    }

    $words = (is_string($words) && (trim($words) !== '')) ? trim($words) : str_replace('-', ' ', (string) $group);

    return mb_strtoupper(mb_substr($words, 0, 1), 'UTF-8') . mb_substr($words, 1, 80);
}

/**
 * The ready things a search finds, those whose own name holds it first, then
 * as the catalogue has them. Every word is looked for in the names of every
 * language, the further search words and the group. Pure but for lang().
 *
 * @param mixed  $catalogue decoded as objects
 * @param string $q         '' for every thing
 * @param string $group     '' for every group
 * @param string $language  the panel's
 * @return array things (list of name, label, group) and groups (list of key,
 *               label: those that have a thing)
 */
function pg_drawing_3d_find($catalogue, $q, $group, $language)
{
    $words = preg_split('/\s+/u', trim(pg_drawing_3d_fold(mb_substr((string) $q, 0, 100))), -1, PREG_SPLIT_NO_EMPTY);
    $things = (($catalogue->things ?? null) instanceof stdClass) ? get_object_vars($catalogue->things) : array();
    $labels = array();
    $named = array();
    $others = array();

    foreach ((($catalogue->groups ?? null) instanceof stdClass) ? get_object_vars($catalogue->groups) : array() as $key => $own) {
        $labels[(string) $key] = pg_drawing_3d_group_name((string) $key, $own);
    }

    $has = array();
    $holds = function ($text) use ($words) {
        foreach ($words as $word) {
            if (strpos($text, $word) === false) {
                return false;
            }
        }

        return true;
    };

    foreach ($things as $name => $thing) {
        $name = (string) $name;

        if (!($thing instanceof stdClass) || (preg_match('/\A[a-z0-9][a-z0-9-]{0,63}\z/', $name) !== 1)) {
            continue;
        }

        $names = pg_drawing_3d_thing_names($thing);
        $key = is_string($thing->group ?? null) ? $thing->group : '';
        $label = $names[$language] ?? $names[explode('-', (string) $language)[0]] ?? $names['en'] ?? (string) reset($names);
        $label = ($label !== '') ? $label : str_replace('-', ' ', $name);
        $has[$key] = true;

        if (($group !== '') && ($group !== $key)) {
            continue;
        }

        $more = is_string($thing->words ?? null) ? $thing->words : '';
        $own = $catalogue->groups->{$key} ?? '';
        $all = implode(' ', $names) . ' ' . str_replace('-', ' ', $name) . ' ' . $more . ' ' . ($labels[$key] ?? '') . ' ' . (is_string($own) ? $own : '');

        if ($holds(pg_drawing_3d_fold($label))) {
            $named[] = array('name' => $name, 'label' => $label, 'group' => $key);
        } elseif ($holds(pg_drawing_3d_fold($all))) {
            $others[] = array('name' => $name, 'label' => $label, 'group' => $key);
        }
    }

    $groups = array();

    foreach ($labels as $key => $label) {
        if (isset($has[$key])) {
            $groups[] = array('key' => (string) $key, 'label' => $label);
        }
    }

    return array('things' => array_merge($named, $others), 'groups' => $groups);
}

/**
 * What keeps a person from drawing now, as far as the kept state knows: the
 * day's drafts used up, or nobody who draws.
 *
 * @param array $context pg_drawing_3d_call()'s
 * @return array|null pg_drawing_3d_told()'s, null for nothing
 */
function pg_drawing_3d_held(array $context = array())
{
    $now = (int) ($context['now'] ?? time());
    $state = pg_drawing_3d_state($context);
    $count = $state['daily']['draft'] ?? array();
    $full = function ($used, $most) use ($count) {
        return (($count[$most] ?? 0) > 0) && (($count[$used] ?? 0) >= $count[$most]);
    };
    $licence = $full('used', 'most');
    $site = $full('site_used', 'site_most');
    $used = max((int) ($state['used_until']['draft'] ?? 0), ($licence || $site) ? $state['resets_at'] : 0);
    // Whose number it is, in the address's own words.
    $reason = (!$licence && ($site || !empty($state['used_site']['draft']))) ? 'daily_site_drawings_used' : 'daily_drawings_used';
    // Nobody drew when it was last asked: it may be another way in a minute.
    $away = max($state['away_until'], $state['draw_until'], $state['available'] ? 0 : $now + PG_DRAWING_3D_PAUSE);

    if (max($used, $away) <= $now) {
        return null;
    }

    $read = ($used > $now) ? array('result' => 'used', 'wait' => $used - $now, 'body' => (object) array('reason' => $reason)) : array('result' => 'away', 'wait' => $away - $now);

    return pg_drawing_3d_told($read + array('id' => '', 'body' => new stdClass(), 'fault' => ''), $context);
}

/**
 * The small pictures of several ready things: the kept ones, and those not
 * kept yet asked for side by side.
 *
 * @param string[] $names   the things' names in the catalogue
 * @param array    $context pg_drawing_3d_call()'s; many
 *                          (pg_curl_run_many()'s stand-in)
 * @return array name => a WebP's bytes, '' where none could be had
 */
function pg_drawing_3d_things(array $names, array $context = array())
{
    $names = array_values(array_filter($names, function ($name) {
        return is_string($name) && (preg_match('/\A[a-z0-9][a-z0-9-]{0,63}\z/', $name) === 1);
    }));
    $pictures = array_fill_keys($names, '');
    $calls = array();
    $base = (string) ($context['url'] ?? pg_vendor_api_base());
    $mark = pg_drawing_3d_site_mark($context);

    foreach ($names as $name) {
        $bytes = (string) @file_get_contents(pg_drawing_3d_folder($context) . '/things/' . $name . '.webp');
        $pictures[$name] = pg_drawing_3d_file_fits($bytes, 'image/webp') ? $bytes : '';

        if ($pictures[$name] === '') {
            $calls[$name] = array('GET', $base . '/3d/things/' . $name . '.webp', pg_drawing_3d_options(pg_drawing_3d_key($context), $mark,
                (string) ($context['version'] ?? pg_vendor_api_version()), array('most' => PG_DRAWING_3D_CATALOGUE_BYTES)));
        }
    }

    if (!$calls || ($base === '') || ($mark === '') || !pg_drawing_3d_offered($context) || (pg_drawing_3d_state($context)['away_until'] > (int) ($context['now'] ?? time()))) {
        return $pictures;
    }

    $answers = call_user_func($context['many'] ?? 'pg_curl_run_many', $calls);

    // Those that came first: a call without an answer holds the ones after
    // it (pg_drawing_3d_call()), and theirs is here already.
    uasort($answers, function ($a, $b) {
        return (int) (($b['status'] ?? 0) === 200) - (int) (($a['status'] ?? 0) === 200);
    });

    $answered = (reset($answers)['status'] ?? 0) === 200;

    foreach ($answers as $name => $answer) {
        // One picture that did not come among others that did is no sign
        // that the address is away.
        if ($answered && ((int) ($answer['status'] ?? 0) === 0)) {
            continue;
        }

        $pictures[$name] = pg_drawing_3d_thing((string) $name, 'things', array('transport' => function () use ($answer) {
            return $answer;
        }) + $context)['bytes'];
    }

    return $pictures;
}

/**
 * A page of ready things for the canvas.
 *
 * @param array  $asked    q, group, page
 * @param string $language the panel's
 * @param array  $context  pg_drawing_3d_call()'s
 * @return array array(payload, HTTP status)
 */
function pg_drawing_3d_things_answer(array $asked, $language, array $context = array())
{
    // The status is asked anew when the mode shows something old; sooner
    // while nobody draws.
    $state = pg_drawing_3d_state($context);
    pg_drawing_3d_status($state['available'] ? 600 : PG_DRAWING_3D_PAUSE, $context);

    $refused = lang('3D things cannot be loaded for now. Try again later.');
    $read = pg_drawing_3d_catalogue($context);

    if ($read['result'] !== 'ok') {
        return pg_image_editor_refusal($refused, 200, ($read['result'] === 'off') ? 'off' : '');
    }

    $found = pg_drawing_3d_find($read['body'], is_string($asked['q'] ?? null) ? $asked['q'] : '', is_string($asked['group'] ?? null) ? $asked['group'] : '', $language);
    $from = (max(1, (int) ($asked['page'] ?? 1)) - 1) * PG_DRAWING_3D_THINGS_PAGE;
    $things = array_slice($found['things'], $from, PG_DRAWING_3D_THINGS_PAGE);
    $pictures = pg_drawing_3d_things(array_column($things, 'name'), $context);

    foreach ($things as $at => $thing) {
        $bytes = $pictures[$thing['name']] ?? '';
        $things[$at]['picture'] = ($bytes !== '') ? 'data:image/webp;base64,' . base64_encode($bytes) : '';
    }

    return array(array('status' => 'success', 'things' => $things, 'more' => count($found['things']) > ($from + PG_DRAWING_3D_THINGS_PAGE), 'groups' => $found['groups'], 'held' => pg_drawing_3d_held($context)), 200);
}

/**
 * Action drawing3d_things: the ready things a person picks from, a page of
 * the kept catalogue with the tiles' pictures.
 *
 *   { q?: string, group?: string, page?: int }
 *     -> { status, things: [{ name, label, group, picture }], more,
 *          groups: [{ key, label }], held: pg_drawing_3d_told()'s or null }
 *
 * @return array array(payload, HTTP status)
 */
function pg_image_editor_action_drawing3d_things($request, $user)
{
    if (function_exists('waf_rate_exceeded') && waf_rate_exceeded('drawing_3d_things|' . (int) $user['id'], 'drawing_3d_things', PG_DRAWING_3D_THINGS_PER_MINUTE, 60)) {
        return pg_image_editor_refusal(lang('3D things cannot be loaded for now. Try again later.'));
    }

    if (session_status() === PHP_SESSION_ACTIVE) {
        session_write_close();
    }

    return pg_drawing_3d_things_answer((array) $request, defined('SOFTWARE_LANGUAGE') ? (string) SOFTWARE_LANGUAGE : 'en');
}

/**
 * The 3D mode's labels, beside the part "3D drawing"'s.
 *
 * @return array key => translated text
 */
function pg_image_editor_strings_drawing3d_things()
{
    return array(
        'tool_drawing3d'       => lang('3D'),
        'drawing3dThings'      => lang('3D things'),
        'drawing3dFind'        => lang('Search 3D things'),
        'drawing3dGroups'      => lang('Group'),
        'drawing3dAllGroups'   => lang('All groups'),
        'drawing3dMore'        => lang('More things'),
        'drawing3dAsk'         => lang('Ask the assistant for a scene'),
        // A trailing space: the person writes on.
        'drawing3dAskWords'    => lang('Draw a 3D scene on this canvas:') . ' ',
        'assistDrawingFailed'  => lang('Not done: the 3D drawing could not be loaded.'),
        'assistNoPlace'        => lang(array('string' => 'Not done: {var:1} has no place for it.', 'vars' => '{name}')),
        'drawing3dLoading'     => lang('Loading things…'),
        'drawing3dNone'        => lang('No things found.'),
        'drawing3dThingsError' => lang('3D things cannot be loaded for now. Try again later.'),
        'drawing3dNoRoom'      => lang('This canvas has no room for another 3D drawing.'),
    );
}
