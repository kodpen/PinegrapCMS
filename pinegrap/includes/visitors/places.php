<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The places and devices section of the Visitors overview: the countries and
 * cities of the period's visits as top lists with their share of all visits,
 * the device split (desktop, mobile, tablet, unknown) as one bar, and first
 * against return visits as another. Every figure comes from
 * pg_visitor_breakdown(), so the daily summary answers the days it holds.
 *
 * A visit's country comes from its connection (the edge's country header,
 * a server variable or the IP country list) and its city from Cloudflare's
 * CF-IPCity header only; a completed order replaces both with the billing
 * address. The lists say how many visits they know a country for, credit
 * DB-IP while its list may have placed one, and an empty Cities list says
 * why it is empty.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_VISITORS_SCREEN')) {
    exit;
}

/**
 * How many countries the section reads: more than there are country codes,
 * so every country with a visit is among them.
 */
if (!defined('PG_VISITORS_PLACES_COUNTRY_DEPTH')) {
    define('PG_VISITORS_PLACES_COUNTRY_DEPTH', 300);
}

/**
 * The places and devices section.
 *
 * @param array $period pg_visitor_period()
 * @param array $user   validate_user()
 * @return string HTML
 */
function pg_visitors_section_places(array $period, array $user)
{
    $title = lang('Places and Devices');

    $devices = pg_visitor_breakdown('device', $period['from'], $period['to'], 10);

    if ($devices === false) {
        return '';
    }

    $total = (int) $devices['totals']['visits'];

    if ($total <= 0) {
        return pg_visitors_section('places', $title, pg_visitors_empty());
    }

    // Every country, not the listed ten: the line under the lists counts
    // the visits that know a place from it.
    $countries = pg_visitor_breakdown('country', $period['from'], $period['to'], PG_VISITORS_PLACES_COUNTRY_DEPTH);
    $cities = pg_visitor_breakdown('city', $period['from'], $period['to'], 11);
    $first = pg_visitor_breakdown('first_visit', $period['from'], $period['to'], 5);

    $country_rows = pg_visitors_places_top(($countries !== false) ? $countries['rows'] : array(), $total, 10, 'pg_visitors_places_country_label');
    $city_rows = pg_visitors_places_top(($cities !== false) ? $cities['rows'] : array(), $total, 10);

    $device_split = pg_visitors_places_split($devices['rows'], $total, array(
        'desktop' => lang('Desktop'),
        'mobile'  => lang('Mobile'),
        'tablet'  => lang('Tablet'),
    ));

    $visit_split = pg_visitors_places_split(($first !== false) ? $first['rows'] : array(), $total, array(
        '1' => lang('First Visit'),
        '0' => lang('Return Visit'),
    ));

    $known = pg_visitors_places_known(($countries !== false) ? $countries['rows'] : array(), $total);

    $body = '
        <div class="pg-visitors-places-lists">
            <div>
                <h3 class="pg-visitors-places-heading">' . h(lang('Countries')) . '</h3>
                ' . pg_visitors_bars($country_rows, array('label' => lang('Countries'))) . '
            </div>
            <div>
                <h3 class="pg-visitors-places-heading">' . h(lang('Cities')) . '</h3>
                ' . pg_visitors_bars($city_rows, array('label' => lang('Cities'))) . '
                ' . pg_visitors_places_city_hint($known, $city_rows) . '
            </div>
        </div>
        <p class="pg-visitors-places-note">' . h(lang(array(
            'string' => 'A country is known for {var:1} of {var:2} visits: it comes from the visitor\'s connection, and an order\'s billing address replaces it.',
            'vars'   => array(pg_format_number($known, 0), pg_format_number($total, 0)),
        ))) . pg_visitors_places_credit($known, pg_visitor_country_database_exists()) . '</p>
        <div class="pg-visitors-places-splits">
            <div>
                <h3 class="pg-visitors-places-heading">' . h(lang('Devices')) . '</h3>
                ' . pg_visitors_places_split_bar($device_split, lang('Devices')) . '
            </div>
            <div>
                <h3 class="pg-visitors-places-heading">' . h(lang('First and return visits')) . '</h3>
                ' . pg_visitors_places_split_bar($visit_split, lang('First and return visits')) . '
            </div>
        </div>';

    return pg_visitors_section('places', $title, $body);
}

/**
 * A breakdown's rows as a bar list: visits with a value only, the largest
 * $limit, each with its share of all the period's visits. Pure apart from
 * the label callback.
 *
 * @param array         $rows  pg_visitor_breakdown() rows
 * @param int           $total the period's visits
 * @param int           $limit
 * @param callable|null $label value => text shown; null shows the value
 * @return array rows for pg_visitors_bars()
 */
function pg_visitors_places_top(array $rows, $total, $limit, $label = null)
{
    $out = array();

    foreach ($rows as $row) {
        $value = trim((string) $row['value']);
        $visits = (int) $row['visits'];

        if (($value === '') || ($visits <= 0)) {
            continue;
        }

        $out[] = array(
            'label' => ($label !== null) ? (string) call_user_func($label, $value) : $value,
            'value' => $visits,
            'text'  => pg_format_number($visits, 0) . ' · ' . pg_visitors_places_share_text($visits, $total),
        );

        if (count($out) >= $limit) {
            break;
        }
    }

    return $out;
}

/**
 * The line under an empty Cities list while visits are located: a city is
 * only stored from Cloudflare's CF-IPCity header (pg_geo_city()), which the
 * zone sends once "Add visitor location headers" is on. The setting keeps
 * Cloudflare's own English label. Pure apart from lang().
 *
 * @param int   $known     visits with a known country
 * @param array $city_rows pg_visitors_places_top() rows of the cities
 * @return string HTML, '' when a city exists or no visit is located
 */
function pg_visitors_places_city_hint($known, array $city_rows)
{
    if (((int) $known <= 0) || $city_rows) {
        return '';
    }

    return '<p class="pg-visitors-places-note pg-visitors-places-hint">' . h(lang(array(
        'string' => 'Cities are only recorded when the site runs behind Cloudflare with "{var:1}" turned on.',
        'vars'   => 'Add visitor location headers',
    ))) . '</p>';
}

/**
 * DB-IP's credit after the visits note, while a listed country may come from
 * the location database built from its list. Pure apart from lang().
 *
 * @param int  $known        visits with a known country
 * @param bool $has_database pg_visitor_country_database_exists()
 * @return string HTML, '' when no visit is located or there is no database
 */
function pg_visitors_places_credit($known, $has_database)
{
    if ((int) $known <= 0) {
        return '';
    }

    $credit = pg_visitor_country_credit_html(pg_visitor_country_credit($has_database));

    return ($credit !== '') ? ' ' . $credit : '';
}

/**
 * Visits that carry a value: all the period's visits but those of the empty
 * value. Taken from the empty rows rather than added up from the valued
 * ones, so a value past the rows read, or in the summary's rest row, still
 * counts as known. Pure.
 *
 * @param array $rows  pg_visitor_breakdown() rows
 * @param int   $total the period's visits
 * @return int
 */
function pg_visitors_places_known(array $rows, $total)
{
    $unknown = 0;

    foreach ($rows as $row) {
        if (trim((string) $row['value']) === '') {
            $unknown += (int) $row['visits'];
        }
    }

    return max(0, (int) $total - $unknown);
}

/**
 * A breakdown cut into named parts and an unknown rest, each with its share
 * of all the period's visits. Values are matched without regard to case; a
 * value not named, an empty value and visits no row holds (the summary's
 * rest row) are the unknown part, listed only when it has visits. Pure.
 *
 * @param array $rows   pg_visitor_breakdown() rows
 * @param int   $total  the period's visits
 * @param array $labels value => text, in the order shown
 * @return array list of array('key', 'label', 'visits', 'share' => percent)
 */
function pg_visitors_places_split(array $rows, $total, array $labels)
{
    $counts = array();

    foreach (array_keys($labels) as $key) {
        $counts[(string) $key] = 0;
    }

    $named = 0;

    foreach ($rows as $row) {
        $value = strtolower(trim((string) $row['value']));

        if (isset($counts[$value])) {
            $counts[$value] += (int) $row['visits'];
            $named += (int) $row['visits'];
        }
    }

    $total = max((int) $total, $named);
    $parts = array();

    foreach ($labels as $key => $label) {
        $parts[] = array(
            'key'    => (string) $key,
            'label'  => (string) $label,
            'visits' => $counts[(string) $key],
            'share'  => pg_visitors_places_share($counts[(string) $key], $total),
        );
    }

    if ($total > $named) {
        $parts[] = array(
            'key'    => 'unknown',
            'label'  => lang('Unknown'),
            'visits' => $total - $named,
            'share'  => pg_visitors_places_share($total - $named, $total),
        );
    }

    return $parts;
}

/**
 * A part's share of a whole in percent, one decimal. Pure.
 *
 * @param int $part
 * @param int $total
 * @return float
 */
function pg_visitors_places_share($part, $total)
{
    return ((int) $total > 0) ? round((int) $part / (int) $total * 100, 1) : 0.0;
}

/**
 * A share as text: a whole number from 10 % up, one decimal under it, and
 * "under 0.1 %" for a part too small to show.
 *
 * @param int $part
 * @param int $total
 * @return string
 */
function pg_visitors_places_share_text($part, $total)
{
    $share = pg_visitors_places_share($part, $total);

    if (((int) $part > 0) && ($share < 0.1)) {
        return '< ' . pg_visitors_percent(0.1, 1);
    }

    return pg_visitors_percent($share, ($share >= 10) ? 0 : 1);
}

/**
 * Parts drawn as one bar of coloured segments and a legend with the visits
 * and share of each.
 *
 * @param array  $parts pg_visitors_places_split()
 * @param string $label the bar's accessible name
 * @return string HTML
 */
function pg_visitors_places_split_bar(array $parts, $label)
{
    $total = 0;

    foreach ($parts as $part) {
        $total += (int) $part['visits'];
    }

    if ($total <= 0) {
        return pg_visitors_empty();
    }

    $segments = '';
    $legend = '';

    foreach (array_values($parts) as $index => $part) {
        $key = preg_replace('/[^a-z0-9]/', '', strtolower((string) $part['key']));
        $class = 'pg-visitors-split-' . ($index % 6) . (($key === 'unknown') ? ' is-unknown' : '');

        if ((int) $part['visits'] > 0) {
            $segments .= '<span class="' . $class . '" style="width:' . pg_visitors_places_share($part['visits'], $total) . '%"></span>';
        }

        $legend .= '
            <li>
                <span class="pg-visitors-split-swatch ' . $class . '" aria-hidden="true"></span>
                <span class="pg-visitors-split-label">' . h($part['label']) . '</span>
                <span class="pg-visitors-split-value">' . h(pg_format_number($part['visits'], 0) . ' · ' . pg_visitors_places_share_text($part['visits'], $total)) . '</span>
            </li>';
    }

    return '
        <div class="pg-visitors-split" aria-hidden="true">' . $segments . '</div>
        <ul class="pg-visitors-split-legend list-unstyled mb-0" aria-label="' . h($label) . '">' . $legend . '</ul>';
}

/**
 * A stored country as shown: a two-letter code by its name in the panel
 * language, anything else (an older name) as stored.
 *
 * @param string $value
 * @return string
 */
function pg_visitors_places_country_label($value)
{
    $value = trim((string) $value);

    if (preg_match('/^[A-Za-z][A-Za-z0-9]$/', $value)) {
        return pg_geo_country_name($value);
    }

    return $value;
}
