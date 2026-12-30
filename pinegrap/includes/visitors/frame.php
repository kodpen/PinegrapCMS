<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The frame of the Visitors screen (visitors.php): which tab an address
 * opens, the strip of tabs, the period field with its menu, and where the
 * sections of the other tabs are, for a link that names one by its anchor
 * alone.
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
 * The tab an address opens: the one it names, else the one whose section's
 * own choice it carries (an address from before the tabs, a link to one
 * page's clicks), else the Overview. Pure.
 *
 * @param array $request the query of the page
 * @param array $tabs    pg_visitors_open_tabs()
 * @return string a key of $tabs
 */
function pg_visitors_tab_asked(array $request, array $tabs)
{
    if (isset($request['tab']) && is_string($request['tab']) && isset($tabs[$request['tab']])) {
        return $request['tab'];
    }

    $choices = array('clicks_page' => 'clicks', 'clicks_device' => 'clicks', 'speed_device' => 'speed', 'speed_order' => 'speed', 'pages_sort' => 'pages', 'content_kind' => 'content', 'record' => 'content');

    foreach ($choices as $name => $section) {
        $tab = pg_visitors_section_tab($section);

        if (isset($request[$name], $tabs[$tab])) {
            return $tab;
        }
    }

    return 'overview';
}

/**
 * Where the sections of the other tabs are, anchor => address: a fragment
 * never reaches the server, so the script of the page follows it. Pure.
 *
 * @param array  $tabs  pg_visitors_open_tabs()
 * @param string $open  the open tab
 * @param string $query pg_visitor_period_query()
 * @return array
 */
function pg_visitors_anchor_map(array $tabs, $open, $query)
{
    $map = array();

    foreach ($tabs as $name => $tab) {
        foreach (($name === $open) ? array() : $tab['sections'] as $section) {
            $map[pg_visitors_anchor($section)] = pg_visitors_section_url($section, $query);
        }
    }

    return $map;
}

/**
 * The strip of tabs: links, each keeping the period.
 *
 * @param array  $tabs   pg_visitors_open_tabs()
 * @param string $open   the open tab
 * @param array  $period pg_visitor_period()
 * @return string HTML
 */
function pg_visitors_tab_strip(array $tabs, $open, array $period)
{
    $query = pg_visitor_period_query($period);
    $links = '';

    foreach ($tabs as $name => $tab) {
        $links .= '<a class="pg-seg-item' . (($name === $open) ? ' is-active" aria-current="page"' : '"')
            . ' href="' . h(pg_visitors_tab_url($name, $query)) . '">' . h($tab['label']) . '</a>';
    }

    return '<nav class="pg-visitors-tabs" aria-label="' . h(lang('Visitors')) . '"><div class="pg-seg">' . $links . '</div></nav>';
}

/**
 * A day in short, "30 Nov", in the site's order and the panel's language.
 *
 * @param string $date Y-m-d
 * @param bool   $year with its year
 * @return string text
 */
function pg_visitors_day_text($date, $year)
{
    return strtr(date(pg_date_pattern('plain', null, $year), strtotime($date . ' 12:00:00')), pg_short_month_names());
}

/**
 * The days of a period in short: "30 Nov – 29 Dec 2026", the first year
 * only when it is another.
 *
 * @param string $from Y-m-d
 * @param string $to   Y-m-d
 * @return string text
 */
function pg_visitors_period_days($from, $to)
{
    return ($from === $to)
        ? pg_visitors_day_text($to, true)
        : pg_visitors_day_text($from, substr($from, 0, 4) !== substr($to, 0, 4)) . ' – ' . pg_visitors_day_text($to, true);
}

/**
 * The period field: a button that names the period and its days, and its
 * menu with the ready periods, a range of one's own on two calendar fields
 * and the switch that compares with the period before. Every choice is an
 * address of the open tab, so it can be kept and shared.
 *
 * @param array  $period  pg_visitor_period()
 * @param string $tab     the open tab
 * @param array  $request the query of the page, whose section choices stay
 * @return string HTML
 */
function pg_visitors_period_field(array $period, $tab, array $request = array())
{
    $labels = pg_visitor_period_presets();
    $custom = ($period['key'] === 'custom');
    $kept = array();

    foreach (array('speed_device', 'speed_order', 'pages_sort', 'clicks_device', 'clicks_page', 'content_kind', 'content_collection', 'content_search', 'content_sort', 'record', 'record_device') as $name) {
        if (isset($request[$name]) && is_string($request[$name]) && ($request[$name] !== '')) {
            $kept[$name] = $request[$name];
        }
    }

    $address = function (array $change) use ($period, $tab, $kept) {
        return pg_visitors_tab_url($tab, pg_visitor_period_query($period, $change) . ($kept ? '&' . http_build_query($kept, '', '&') : ''));
    };

    $rows = '';

    foreach (array('today', '7d', '30d', '90d') as $key) {
        $chosen = ($key === $period['key']);
        $rows .= '<a class="menu-item' . ($chosen ? '" aria-current="true"' : '"') . ' href="' . h($address(array('p' => $key))) . '"><span>' . h($labels[$key]) . '</span>'
            . ($chosen ? '<i class="bi bi-check2" aria-hidden="true"></i>' : '') . '</a>';
    }

    $hidden = ($tab === 'overview') ? '' : '<input type="hidden" name="tab" value="' . h($tab) . '">';
    $kept['p'] = 'custom';

    if (!$period['compare']) {
        $kept['compare'] = '0';
    }

    foreach ($kept as $name => $value) {
        $hidden .= '<input type="hidden" name="' . h($name) . '" value="' . h($value) . '">';
    }

    $date = function ($name, $label) use ($period) {
        return '<div><label class="pg-field-label" for="pg_visitors_' . $name . '">' . h($label) . '</label>'
            . '<input type="text" class="pg-input" id="pg_visitors_' . $name . '" name="' . $name . '" value="' . h(prepare_form_data_for_output($period[$name], 'date', false)) . '" autocomplete="off" data-pg-date></div>';
    };

    $before = pg_visitors_period_days($period['previous_from'], $period['previous_to']);

    return '
        <div class="pg-menu-wrap pg-visitors-when">
            <button type="button" class="pg-visitors-when-field" id="pg_visitors_when" data-bs-toggle="menu" data-bs-placement="bottom-end" data-bs-auto-close="outside" aria-expanded="false">
                <i class="bi bi-calendar3" aria-hidden="true"></i><span class="visually-hidden">' . h(lang('Period')) . ': </span>
                <b>' . h($labels[$period['key']]) . '</b> <span class="pg-visitors-when-days">' . h(pg_visitors_period_days($period['from'], $period['to'])) . '</span>
                <i class="bi bi-chevron-down" aria-hidden="true"></i>
            </button>
            <div class="menu pg-visitors-when-menu">
                ' . $rows . '
                <button type="button" class="menu-item"' . ($custom ? ' aria-current="true"' : '') . ' data-pg-visitors-range aria-expanded="' . ($custom ? 'true' : 'false') . '" aria-controls="pg_visitors_range"><i class="bi bi-calendar-range" aria-hidden="true"></i><span>' . h($labels['custom']) . '</span>'
                    . ($custom ? '<i class="bi bi-check2" aria-hidden="true"></i>' : '<small>' . h(lang('choose dates')) . '</small>') . '</button>
                <form method="get" action="visitors.php" class="pg-visitors-range" id="pg_visitors_range"' . ($custom ? '' : ' hidden') . '>' . $hidden
                    . $date('from', lang('Start date')) . $date('to', lang('End date')) . '
                    <button type="submit" class="pg-button pg-button-fill pg-button-sm">' . h(lang('Apply')) . '</button>
                </form>
                <hr class="menu-divider">
                <label class="pg-visitors-when-compare"><span>' . h(lang('Compare with the previous period'))
                    . ($period['compare'] ? '<small>' . h($before) . '</small>' : '') . '</span>
                    <input type="checkbox" role="switch" class="pg-switch" data-pg-visitors-go="' . h($address(array('compare' => $period['compare'] ? '0' : '1'))) . '"' . ($period['compare'] ? ' checked' : '') . '></label>
            </div>
        </div>';
}
