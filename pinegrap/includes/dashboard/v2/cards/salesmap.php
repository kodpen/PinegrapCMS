<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The Sales map card: the last 30 days' revenue, the store's home country
 * shaded by region in four steps (when a map of it ships), and its best
 * regions as bars; on a store without a home map, the world map with its
 * countries shaded the same way and as bars. Every region
 * of the map names itself under the pointer, and one that sold opens its
 * orders, as on dashboard widget 1. Everything comes from
 * pg_sales_map_collect(), the one query that widget draws from, with its
 * definition of a sale (complete or exported, billing address) and its
 * quantile steps.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_DASHBOARD_V2')) {
    exit;
}

// The world map the card draws when the home country has no map of its own.
define('PG_DASHBOARD_V2_SALESMAP_WORLD', 'world-countries.svg');

/**
 * The card's data from the collected sales.
 *
 * 'places' holds every region of the map in the order the keyboard steps
 * through them: those that sold, by sales, then the rest in the map's own
 * order. Each has the text the figure box shows and, for a region that sold,
 * the orders it counted when $can_open (the rows link the same).
 *
 * @param array  $collect  pg_sales_map_collect()
 * @param string $maps_url the address of assets/maps/, with a trailing slash
 * @param int    $limit    rows drawn
 * @param bool   $can_open whether the person may open the orders screen
 * @return array
 */
function pg_dashboard_v2_salesmap_data($collect, $maps_url, $limit = 6, $can_open = false)
{
    $period = $collect['periods']['d30'] ?? null;

    if (($collect['status'] ?? '') !== 'ok' || !is_array($period) || ((int) $period['count'] === 0)) {
        return array('empty' => lang('There are no sales in this period.'));
    }

    $home = (string) $collect['home'];
    $on_map = ($home !== '') && ((string) $collect['home_map'] !== '');

    if ($on_map) {
        $entries = array();

        foreach ($period['regions'] as $key => $region) {
            if ($region['country'] === $home) {
                $entries[$key] = $region;
            }
        }
    } else {
        $entries = $period['countries'];
    }

    // Only a place with a code can be shaded (a country on the world map, a
    // province on the home map), so sales without one do not move the steps.
    // On the world map the code must be a country's: a two-letter value no
    // country has ("EU", a typo) keeps its row only.
    $countries = $on_map ? array() : pg_sales_map_iso_countries();
    $drawn = function ($entry) use ($on_map, $countries) {
        $code = (string) $entry['code'];

        return $on_map ? ($code !== '') : isset($countries[$code]);
    };
    $steps = pg_sales_map_steps(array_filter($entries, $drawn));
    $shades = array();
    $rows = array();
    $places = array();

    foreach ($entries as $key => $entry) {
        $code = (string) $entry['code'];
        $url = '';

        // A region by its country and the spelling that sold most, a
        // country by its name: the orders screen filters on the text. A
        // region with no state (the "Unknown" one) has no text to filter on,
        // and a link by its country alone would list all of that country.
        if ($can_open && ($on_map ? ((string) ($entry['state'] ?? '') !== '') : ($code !== ''))) {
            $url = pg_sales_map_orders_url(
                $on_map ? (string) ($entry['country_name'] ?? '') : (string) $entry['name'],
                $on_map ? (string) ($entry['state'] ?? '') : '',
                (int) ($period['from'] ?? 0),
                (int) ($collect['first'] ?? 0),
                $on_map ? (string) ($entry['country'] ?? '') : $code);
        }

        // A country the store's table does not list was collected under its
        // code alone; it is named from the code, never shown as "DE".
        $label = $on_map ? (string) $entry['name'] : pg_geo_country_label(((string) $entry['name'] === $code) ? '' : (string) $entry['name'], $code);

        // A region by its tip with cities, a country by its name in the
        // panel language. A country the world file has no outline for keeps
        // its row; the renderer skips an id it cannot find.
        // A place whose orders came to nothing takes no step but still sold.
        if ($drawn($entry)) {
            if (isset($steps[$key])) {
                $shades[$code] = (int) $steps[$key];
            }

            $places[$code] = array(
                'id'   => $code,
                'text' => pg_dashboard_v2_salesmap_tip($on_map ? $entry : array('name' => $label) + $entry),
                'url'  => $url);
        }

        if (count($rows) < $limit) {
            // A country row in the panel language unless the store renamed
            // it (pg_geo_country_label()); the link keeps the stored name.
            $row = array(
                'text'  => $label,
                'value' => (float) $entry['total'],
                'note'  => pg_dashboard_v2_money($entry['total']),
            );

            if ($url !== '') {
                $row['url'] = $url;
            }

            $rows[] = $row;
        }
    }

    // The regions that sold nothing still say which place they are.
    if ($on_map) {
        $map = pg_sales_map_region_maps()[$home] ?? array();
        $names = isset($map['names']) ? (array) call_user_func($map['names']) : array();

        foreach ($names as $code => $name) {
            if (!isset($places[(string) $code])) {
                $places[(string) $code] = array('id' => (string) $code, 'text' => $name . "\n" . lang('No sales'), 'url' => '');
            }
        }
    }

    $count = (int) $period['count'];

    if ($on_map) {
        $map_url = $maps_url . (string) $collect['home_map'];
        $map_label = lang(array('string' => 'Sales by region in {var:1}, last 30 days', 'vars' => pg_geo_country_name($home)));
    } elseif ($shades) {
        $map_url = $maps_url . PG_DASHBOARD_V2_SALESMAP_WORLD;
        $map_label = lang('Sales by country, last 30 days');
    } else {
        $map_url = '';
        $map_label = '';
    }

    return array(
        'figure'     => pg_dashboard_v2_money($period['total']),
        'sub'        => lang('Last 30 days') . ' · ' . lang(array('string' => '{var:1} order{suffix:1}', 'vars' => pg_format_number($count, 0), 'suffix' => ($count == 1) ? '' : 's')),
        'map'        => $on_map ? 'region' : ($shades ? 'world' : ''),
        'map_url'    => $map_url,
        'map_label'  => $map_label,
        'shades'     => (object) $shades,
        'places'     => array_values($places),
        'legend'     => array(lang('Few'), lang('Many')),
        'rows_title' => $on_map ? lang('Regions') : lang('Countries'),
        'rows'       => $rows,
        // "See all" opens the ready report of what the card counts.
        'url'        => pg_ready_report_url('sales_by_region'),
    );
}

/**
 * What the figure box says over a region that sold: its name, revenue and
 * orders, and its best cities on a line of their own.
 *
 * @param array $entry a region of pg_sales_map_collect()
 * @return string
 */
function pg_dashboard_v2_salesmap_tip($entry)
{
    $count = (int) $entry['count'];
    $lines = array(
        (string) $entry['name'],
        pg_dashboard_v2_money($entry['total']) . ' · ' . lang(array('string' => '{var:1} order{suffix:1}', 'vars' => pg_format_number($count, 0), 'suffix' => ($count == 1) ? '' : 's')),
    );
    $cities = array();

    foreach ((array) ($entry['cities'] ?? array()) as $city) {
        if ((string) $city['name'] !== '') {
            $cities[] = (string) $city['name'];
        }
    }

    if ($cities) {
        $lines[] = implode(', ', $cities);
    }

    return implode("\n", $lines);
}

function pg_dashboard_v2_card_salesmap($user, $period, $compare)
{
    if (!pg_dashboard_v2_gate('shop_reports', $user)) {
        return array('status' => 'denied');
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/sales_map.php');

    return array('status' => 'success', 'data' => pg_dashboard_v2_salesmap_data(pg_sales_map_collect(), OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/assets/maps/', 6, pg_dashboard_v2_gate('shop', $user)));
}
