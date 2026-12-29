<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Which services a person may ask the booking widget for: those a booking
 * widget offers on a page that person may open.
 *
 * Where the booking widgets stand is read once and kept in data/cache/ under
 * the page cache's generation, which every save of a page, a design, a
 * component, a pop-up or a folder raises. Who may open a page, and which
 * services a widget draws, are asked in the request itself.
 *
 * Loaded where it is used, not by functions.php.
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
 * How long the kept reading answers, in seconds, for content changed past the
 * site's own screens.
 */
const PG_BOOKING_OFFERED_TTL = 3600;

/**
 * Whether this request's visitor may ask for a service: a booking widget on a
 * page they may open draws its button. Staff open every page and ask for any.
 *
 * @param int $service_id
 * @return bool
 */
function pg_booking_offered($service_id)
{
    $service_id = (int) $service_id;
    $person = pg_session_view_person();

    if ($service_id <= 0) {
        return false;
    }

    if ($person['signed_in'] && ($person['role'] < 3)) {
        return true;
    }

    $map = pg_booking_offered_map();
    $may_open = pg_booking_offered_opener($person['signed_in'], $map['confirmation']);

    foreach ($map['widgets'] as $widget_id => $pages) {
        if (pg_booking_offered_openable($pages, $may_open)
            && in_array($service_id, pg_booking_offered_drawn((int) $widget_id), true)) {
            return true;
        }
    }

    return false;
}

/**
 * The page types whose page asks for a sign-in whatever its folder's access
 * (get_page.php). Pure.
 *
 * @return string[]
 */
function pg_booking_offered_sign_in_types()
{
    return array('my account', 'my account profile', 'view order', 'affiliate sign up form');
}

/**
 * Whether one of the pages opens. Pure but for $may_open.
 *
 * @param array[]  $pages    rows of page id (0 when only the folder decides),
 *                           folder id, whether its type asks for a sign-in
 * @param callable $may_open the three values => bool
 * @return bool
 */
function pg_booking_offered_openable(array $pages, $may_open)
{
    foreach ($pages as $page) {
        if ($may_open((int) $page[0], (int) $page[1], !empty($page[2]))) {
            return true;
        }
    }

    return false;
}

/**
 * Whether a page opens for this request's visitor, as the page itself
 * answers: its folder's access, a draft for those who may view it, and a
 * form's confirmation page in a registration folder for the visitor who sent
 * the form (pg_cf_registration_gate_lets_submitter()).
 *
 * @param bool  $signed_in
 * @param int[] $confirmation the pages forms name as their confirmation page
 * @return callable
 */
function pg_booking_offered_opener($signed_in, array $confirmation)
{
    $opens = pg_page_view_checker();
    $sent = !empty($_SESSION['software']['submitted_form_reference_codes']) && is_array($_SESSION['software']['submitted_form_reference_codes']);

    return function ($page_id, $folder_id, $sign_in) use ($opens, $signed_in, $sent, $confirmation) {
        if ($sign_in && !$signed_in) {
            return false;
        }

        return $opens($page_id, $folder_id)
            || ($sent && in_array($page_id, $confirmation, true) && !pg_page_is_draft($folder_id) && (get_access_control_type($folder_id) === 'registration'));
    };
}

/**
 * The services a booking widget draws a button for, drawn as on a page, so a
 * row its design leaves out by a condition is not among them.
 *
 * @param int $widget_id
 * @return int[]
 */
function pg_booking_offered_drawn($widget_id)
{
    static $drawn = array();

    if (!isset($drawn[$widget_id])) {
        $drawn[$widget_id] = pg_booking_offered_in(pg_expand_nested_components('<!--pg-system-widget:' . (int) $widget_id . '-->'));
    }

    return $drawn[$widget_id];
}

/**
 * The services the buttons of a drawn booking widget name. Pure.
 *
 * @param string $html
 * @return int[]
 */
function pg_booking_offered_in($html)
{
    preg_match_all('/\sdata-pg-booking-service="(\d+)"/', (string) $html, $matches);

    return array_values(array_unique(array_map('intval', $matches[1])));
}

/**
 * Where the site's booking widgets stand.
 *
 * @return array widgets (component id => rows of pg_booking_offered_openable()),
 *               confirmation (page ids)
 */
function pg_booking_offered_map()
{
    static $map = null;

    if ($map !== null) {
        return $map;
    }

    // Read before the content: a write meanwhile raises the number past the
    // one the answer is kept under.
    $generation = pg_page_cache_generation();
    $file = PG_FUNCTIONS_DIR . '/data/cache/booking-offered.json';
    $raw = is_file($file) ? @file_get_contents($file) : false;
    $entry = is_string($raw) ? json_decode($raw, true) : null;

    if (pg_booking_offered_fresh($entry, $generation, VERSION, time())) {
        return $map = $entry['map'];
    }

    $map = pg_booking_offered_read();

    if (!is_dir(dirname($file))) {
        @mkdir(dirname($file), 0775, true);
    }

    // A request that does not get the lock answers from its own reading,
    // never from the old one.
    $held = pg_page_cache_held_lock();

    if (pg_page_cache_lock($file)) {
        pg_page_cache_write($file, json_encode(array(
            'created' => time(), 'generation' => $generation, 'version' => VERSION, 'map' => $map,
        )));
        pg_page_cache_unlock();
        pg_page_cache_held_lock($held);
    }

    return $map;
}

/**
 * Whether the kept reading still answers: whole, of this content generation
 * and version, and not too old. Pure.
 *
 * @param mixed  $entry      created, generation, version, map
 * @param int    $generation pg_page_cache_generation()
 * @param string $version
 * @param int    $now
 * @return bool
 */
function pg_booking_offered_fresh($entry, $generation, $version, $now)
{
    if (!is_array($entry) || !isset($entry['created'], $entry['generation'], $entry['version'], $entry['map']['widgets'], $entry['map']['confirmation'])
        || !is_array($entry['map']['widgets']) || !is_array($entry['map']['confirmation'])) {
        return false;
    }

    $age = (int) $now - (int) $entry['created'];

    return ((int) $entry['generation'] === (int) $generation) && ((string) $entry['version'] === (string) $version)
        && ($age > -60) && ($age < PG_BOOKING_OFFERED_TTL);
}

/**
 * What a region, a component or a layout places, with the booking widgets
 * among it under 'menu', the key pg_menu_use_spread() and pg_menu_use_of()
 * carry through every holder. Pure.
 *
 * @param string $text   code, or a stored tree
 * @param int[]  $widgets the booking widgets that stand here by themselves
 * @return array
 */
function pg_booking_offered_places($text, array $widgets = array())
{
    return array('menu' => array_fill_keys($widgets, true)) + pg_region_right_places($text);
}

/**
 * Reads where the booking widgets stand from the content: in the code of a
 * page, of the design a page without code of its own is drawn with (its own
 * or its folder's, on a computer and on a phone), in a page region, a layout
 * file or a pop-up, directly or through common regions and components at any
 * depth. A site without a booking widget reads no page.
 *
 * @return array as pg_booking_offered_map()
 */
function pg_booking_offered_read()
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/menu_use.php');

    $map = array('widgets' => array(), 'confirmation' => array());
    $holders = pg_booking_offered_holders();

    if (!$holders['shared']) {
        return $map;
    }

    foreach ((array) db_items("SELECT confirmation_page_id, confirmation_alternative_page_id FROM custom_form_pages") as $row) {
        foreach ($row as $page_id) {
            if ((int) $page_id > 0) {
                $map['confirmation'][(int) $page_id] = (int) $page_id;
            }
        }
    }

    // A page a running experiment shows in place of another opens to whoever
    // may open the other, while it stands in the Drafts folder itself.
    $variants = array();

    if (pg_schema_has('experiments') && pg_schema_has('experiment_variants')) {
        foreach ((array) db_items(
            "SELECT experiment_variants.draft_page_id, page.page_id, page.page_folder, page.page_type
            FROM experiment_variants
            INNER JOIN experiments ON experiments.id = experiment_variants.experiment_id
            INNER JOIN page ON page.page_id = experiments.page_id
            WHERE experiments.status = 'running'") as $row) {
            $variants[(int) $row['draft_page_id']][] = $row;
        }
    }

    // An archived page is gone for a visitor, as one in the Recycle Bin is.
    $gone = array_fill_keys(array_map('intval', array_merge((array) pg_recycle_bin_folder_ids(),
        (array) db_values("SELECT folder_id FROM folder WHERE folder_archived = '1'"))), true);
    $rows = array();
    $add = function (array $page, array $widgets) use (&$add, &$rows, &$variants, $map, $gone) {
        $page_id = (int) $page['page_id'];
        $folder_id = (int) $page['page_folder'];

        if (!$widgets) {
            return;
        }

        foreach ($variants[$page_id] ?? array() as $shown_for) {
            if ((int) $shown_for['page_id'] !== $page_id) {
                $add($shown_for, $widgets);
            }
        }

        if (isset($gone[$folder_id])) {
            return;
        }

        $row = array(
            (pg_page_is_draft($folder_id) || isset($map['confirmation'][$page_id])) ? $page_id : 0,
            $folder_id,
            in_array((string) $page['page_type'], pg_booking_offered_sign_in_types(), true) ? 1 : 0,
        );

        foreach ($widgets as $widget_id => $_) {
            $rows[$widget_id][implode(':', $row)] = $row;
        }
    };

    pg_booking_offered_read_pages($holders, $add);
    pg_booking_offered_read_pop_ups($holders, $add);
    ksort($rows);

    return array('widgets' => array_map('array_values', $rows), 'confirmation' => array_values($map['confirmation']));
}

/**
 * The booking widgets each common region and component holds, by itself or
 * through those it places.
 *
 * @return array pg_menu_use_spread()'s cregion and shared, widget ids for menus
 */
function pg_booking_offered_holders()
{
    $rows = (array) db_items("SELECT id, category, tree_json, system_region_config FROM shared_components
        WHERE (system_region_config LIKE '%booking%') OR (category LIKE 'common\\_region:%') OR (tree_json LIKE '%\"regionName\"%')
        OR (tree_json LIKE '%<cregion>%') OR (tree_json LIKE '%\"sharedId\"%')");
    $shared = array();
    $region_names = array();
    $any = false;

    foreach ($rows as $row) {
        $id = (int) $row['id'];
        $config = json_decode((string) $row['system_region_config'], true);
        $booking = is_array($config) && (($config['regionType'] ?? '') === 'booking');
        $any = $any || $booking;
        $shared[$id] = pg_booking_offered_places($row['tree_json'], $booking ? array($id) : array());

        // A component made from a common region is drawn by that region's tag.
        if (preg_match('/^common_region:(\d+)$/', (string) $row['category'], $match)) {
            $region_names[(int) $match[1]][] = $id;
        }
    }

    if (!$any) {
        return array('cregion' => array(), 'shared' => array());
    }

    $regions = array();

    foreach ((array) db_items("SELECT cregion_id, cregion_name, cregion_content FROM cregion
        WHERE (cregion_content LIKE '%<cregion>%') OR (cregion_content LIKE '%<!--pg-shared-ref:%')"
        . ($region_names ? " OR (cregion_id IN (" . implode(',', array_keys($region_names)) . "))" : '')) as $row) {
        $key = mb_strtolower((string) $row['cregion_name'], 'UTF-8');
        $regions[$key] = pg_booking_offered_places($row['cregion_content']);
        $regions[$key]['shared'] += array_fill_keys($region_names[(int) $row['cregion_id']] ?? array(), true);
    }

    return pg_menu_use_spread($regions, $shared);
}

/**
 * Hands each page that draws a booking widget to $add, by the places its
 * drawing comes from.
 *
 * @param array    $holders pg_booking_offered_holders()
 * @param callable $add     page row (page_id, page_folder, page_type), widget ids as keys
 * @return void
 */
function pg_booking_offered_read_pages(array $holders, $add)
{
    $own_code = pg_multi_page_design_ready();

    // One column for each holder, so the code itself is not brought over.
    if ($own_code) {
        $marks = array();

        foreach ($holders['shared'] as $id => $widgets) {
            $marks[] = array(pg_menu_use_bytes_sql('<!--pg-shared-ref:' . (int) $id . '-->'), $widgets);
        }

        foreach ($holders['cregion'] as $name => $widgets) {
            foreach (array_unique(array((string) $name, htmlspecialchars((string) $name, ENT_QUOTES, 'UTF-8'))) as $spelling) {
                $marks[] = array("(page.page_tree_code LIKE '%<cregion>" . e(escape_like($spelling)) . "</cregion>%')", $widgets);
            }
        }

        foreach (array_chunk($marks, 50) as $chunk) {
            $columns = '';

            foreach ($chunk as $index => $mark) {
                $columns .= ', ' . $mark[0] . ' AS m' . $index;
            }

            foreach ((array) db_items("SELECT page.page_id, page.page_folder, page.page_type" . $columns . " FROM page
                WHERE (page.page_tree_code <> '') AND (" . implode(' OR ', array_column($chunk, 0)) . ")") as $page) {
                $widgets = array();

                foreach ($chunk as $index => $mark) {
                    $widgets += !empty($page['m' . $index]) ? $mark[1] : array();
                }

                $add($page, $widgets);
            }
        }
    }

    $styles = array();

    foreach ((array) db_items("SELECT style_id, style_code FROM style
        WHERE (style_code LIKE '%<cregion>%') OR (style_code LIKE '%<!--pg-shared-ref:%')") as $row) {
        $widgets = pg_menu_use_of(pg_booking_offered_places($row['style_code']), $holders);

        if ($widgets) {
            $styles[(int) $row['style_id']] = $widgets;
        }
    }

    if ($styles) {
        $folders = array();

        foreach ((array) db_items("SELECT folder_id, folder_parent, folder_style, mobile_style_id FROM folder") as $row) {
            $folders[(int) $row['folder_id']] = $row;
        }

        foreach ((array) db_items("SELECT page_id, page_folder, page_type, page_style, mobile_style_id FROM page"
            . ($own_code ? " WHERE COALESCE(page_tree_code, '') = ''" : '')) as $page) {
            $widgets = array();

            foreach (array('page_style' => 'folder_style', 'mobile_style_id' => 'mobile_style_id') as $own => $inherited) {
                $style_id = (int) $page[$own] ?: pg_region_right_folder_style($folders, $page['page_folder'], $inherited);
                $widgets += $styles[$style_id] ?? array();
            }

            $add($page, $widgets);
        }
    }

    foreach ((array) db_items("SELECT page.page_id, page.page_folder, page.page_type, pregion.pregion_content FROM pregion
        INNER JOIN page ON page.page_id = pregion.pregion_page
        WHERE (pregion.pregion_content LIKE '%<cregion>%') OR (pregion.pregion_content LIKE '%<!--pg-shared-ref:%')") as $page) {
        $add($page, pg_menu_use_of(pg_booking_offered_places($page['pregion_content']), $holders));
    }

    // A page's layout file, written by hand.
    if (defined('LAYOUT_DIRECTORY_PATH')) {
        foreach ((array) db_items("SELECT page_id, page_folder, page_type FROM page WHERE layout_type = 'custom'") as $page) {
            $file = LAYOUT_DIRECTORY_PATH . '/' . (int) $page['page_id'] . '.php';

            if (is_file($file)) {
                $add($page, pg_menu_use_of(pg_booking_offered_places((string) file_get_contents($file)), $holders));
            }
        }
    }
}

/**
 * Hands each page an enabled pop-up with a booking widget opens on to $add.
 *
 * @param array    $holders pg_booking_offered_holders()
 * @param callable $add     as in pg_booking_offered_read_pages()
 * @return void
 */
function pg_booking_offered_read_pop_ups(array $holders, $add)
{
    $pop_ups = array();
    $rows = (array) db_items("SELECT * FROM auto_dialogs WHERE enabled = '1'");

    foreach (pg_auto_dialogs_for_page($rows, pg_auto_dialog_components_found($rows)) as $row) {
        $content = pg_auto_dialog_content($row);

        if (($content['content'] === 'component') && isset($holders['shared'][$content['component_id']])) {
            $pop_ups[] = array($row, $holders['shared'][$content['component_id']]);
        }
    }

    if (!$pop_ups) {
        return;
    }

    foreach ((array) db_items("SELECT page_id, page_name, page_folder, page_type FROM page") as $page) {
        $widgets = array();

        foreach ($pop_ups as $pop_up) {
            $widgets += pg_auto_dialogs_on_page(array($pop_up[0]), $page['page_name'], true, array()) ? $pop_up[1] : array();
        }

        $add($page, $widgets);
    }
}
