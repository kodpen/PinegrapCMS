<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The Overview tab of the Visitors screen (visitors.php): what needs
 * attention, the four main figures against the earlier period, the traffic
 * chart with its measure in its own head, the first five sources, and the
 * records that rose and fell most. Every figure is read by the section or
 * the dashboard card that owns it; nothing is counted here.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_VISITORS_SCREEN')) {
    exit;
}

// Rows of "What needs attention" before its "Show all" button.
const PG_VISITORS_ATTENTION_ROWS = 3;

/**
 * The tab.
 *
 * @param array $period pg_visitor_period()
 * @param array $user   validate_user()
 * @return string HTML
 */
function pg_visitors_overview(array $period, array $user)
{
    foreach (array('alerts', 'traffic', 'google', 'conversions', 'sources') as $name) {
        require_once(PG_FUNCTIONS_DIR . '/includes/visitors/' . $name . '.php');
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/dashboard/v2/cards/moves.php');

    // The alerts are against the earlier period whether or not the screen
    // compares, so both totals are always there.
    $now = pg_visitor_totals((int) $period['from_ts'], (int) $period['to_ts'] - 1);
    $before = pg_visitor_totals((int) $period['previous_from_ts'], (int) $period['previous_to_ts'] - 1);

    $figures = array(
        array('label' => lang('Visitors'), 'icon' => 'bi-people', 'tone' => 'blue', 'value' => pg_format_number($now['visits'], 0), 'now' => $now['visits'], 'before' => $before['visits']),
        array('label' => lang('Page views'), 'icon' => 'bi-eye', 'tone' => 'violet', 'value' => pg_format_number($now['page_views'], 0), 'now' => $now['page_views'], 'before' => $before['page_views']),
    );

    if (ECOMMERCE === true) {
        $rate = pg_visitors_conversions_rate($now);
        $figures[] = array('label' => lang('Conversion rate'), 'icon' => 'bi-bullseye', 'tone' => 'teal', 'value' => ($rate === null) ? '–' : pg_visitors_percent($rate, 2), 'now' => $rate, 'before' => pg_visitors_conversions_rate($before));
    } else {
        $figures[] = array('label' => lang('Forms submitted'), 'icon' => 'bi-bullseye', 'tone' => 'teal', 'value' => pg_format_number($now['forms_submitted'], 0), 'now' => $now['forms_submitted'], 'before' => $before['forms_submitted']);
    }

    $figures[] = pg_visitors_overview_google($period);

    $channels = pg_visitor_breakdown('channel', (int) $period['from_ts'], (int) $period['to_ts'] - 1, 50);
    $moves = pg_content_moves($user, array('form', 'product'), 2);

    return pg_visitors_overview_attention(pg_visitors_alerts_read($period, $now, $before), $period)
        . pg_visitors_overview_figures($figures, $period)
        . pg_visitors_overview_traffic(
            $period,
            pg_visitor_traffic($period['from'], $period['to'], $period['grain']),
            $period['compare'] ? pg_visitor_traffic($period['previous_from'], $period['previous_to'], $period['grain']) : array()
        )
        . '<div class="pg-visitors-pair">'
        . pg_visitors_overview_sources(
            pg_visitors_sources_channel_rows(is_array($channels) ? $channels['rows'] : array(), null, pg_visitor_channels()),
            pg_visitors_sources_channel_labels(),
            $period
        )
        . pg_visitors_overview_moves(array_map('pg_dashboard_v2_moves_row', array_merge($moves['rising'], $moves['falling'])), $period)
        . '</div>';
}

/**
 * The figure of Google clicks over the days the Google section reads; a
 * link to the setup while the site is not linked.
 *
 * @param array $period pg_visitor_period()
 * @return array a figure of pg_visitors_overview_figures()
 */
function pg_visitors_overview_google(array $period)
{
    $figure = array('label' => lang('Google clicks'), 'icon' => 'bi-google', 'tone' => 'amber', 'value' => '–', 'now' => null, 'before' => null);

    if (!pg_gsc_linked()) {
        return $figure + array('note' => '<a class="pg-visitors-link" href="search_console.php">' . h(lang('Set up Search Console')) . '</a>');
    }

    $latest = pg_gsc_latest_day();

    if ($latest === '') {
        return $figure;
    }

    $window = pg_visitors_google_window($period, $latest);
    $now = pg_gsc_totals($window['from'], $window['to']);

    $figure['now'] = (int) $now['clicks'];
    $figure['value'] = pg_format_number($figure['now'], 0);

    if ($period['compare'] && pg_gsc_comparable(pg_gsc_oldest_day(), $window['previous_from'])) {
        $before = pg_gsc_totals($window['previous_from'], $window['previous_to']);
        $figure['before'] = (int) $before['clicks'];
    }

    return $figure;
}

/**
 * What a change is told against: the days of a ready period, the day before
 * for a single day, the previous period for any other. Pure but for lang().
 *
 * @param array $period pg_visitor_period()
 * @return string text
 */
function pg_visitors_overview_against(array $period)
{
    if (in_array($period['key'], array('7d', '30d', '90d'), true)) {
        return lang(array('string' => 'against the previous {var:1} days', 'vars' => array((int) $period['key'])));
    }

    return in_array($period['key'], array('today', 'yesterday'), true) ? lang('against the day before') : lang('against the previous period');
}

/**
 * The link of a card to the tab that shows more. Pure but for lang().
 *
 * @param string $section a key of pg_visitors_sections()
 * @param array  $period  pg_visitor_period()
 * @return string HTML
 */
function pg_visitors_overview_link($section, array $period)
{
    $tabs = pg_visitors_tabs();

    return '<a class="pg-visitors-link" href="' . h(pg_visitors_section_url($section, pg_visitor_period_query($period))) . '">'
        . h(lang(array('string' => 'Open in the {var:1} tab', 'vars' => array($tabs[pg_visitors_section_tab($section)]['label'])))) . '</a>';
}

/**
 * The head of a card: its title, a small note, and what stands at its end.
 *
 * @param string $id    the heading's id
 * @param string $title text
 * @param string $note  text
 * @param string $end   HTML
 * @param int    $level of the heading: 3 for a card inside a section
 * @return string HTML
 */
function pg_visitors_overview_head($id, $title, $note, $end, $level = 2)
{
    $tag = 'h' . (int) $level;

    return '<header class="pg-visitors-card-head"><' . $tag . ' class="pg-visitors-card-title" id="' . $id . '">' . h($title) . '</' . $tag . '>'
        . (($note !== '') ? '<small>' . h($note) . '</small>' : '') . (($end !== '') ? '<div class="pg-visitors-card-end">' . $end . '</div>' : '') . '</header>';
}

/**
 * What needs attention: a row an alert, its state first and the tab that
 * shows it last. Drawn with one quiet line when nothing is to report, so an
 * old link to #alerts lands on it.
 *
 * @param array $alerts pg_visitors_alerts_read()
 * @param array $period pg_visitor_period()
 * @return string HTML
 */
function pg_visitors_overview_attention(array $alerts, array $period)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/visitors/alerts.php');

    $rows = '';

    foreach (array_values($alerts) as $index => $alert) {
        $rows .= '<li' . (($index >= PG_VISITORS_ATTENTION_ROWS) ? ' class="pg-visitors-extra"' : '') . '>'
            . (($alert['rule'] === 'quiet')
                ? '<span class="pg-pill pg-tone-amber">' . h(lang('No visits')) . '</span>'
                : '<span class="pg-pill pg-tone-rose">' . h(lang('Drop')) . '</span>')
            . '<span class="pg-visitors-attention-text">' . h(pg_visitors_alerts_text($alert)) . '</span>' . pg_visitors_overview_link($alert['section'], $period) . '</li>';
    }

    $more = (count($alerts) > PG_VISITORS_ATTENTION_ROWS);

    return '
        <section id="alerts" class="pg-card pg-visitors-attention" aria-labelledby="alerts_heading">
            <header class="pg-visitors-card-head"><span class="pg-icon-tile pg-tone-amber" aria-hidden="true"><i class="bi bi-exclamation-triangle"></i></span>
                <h2 class="pg-visitors-card-title" id="alerts_heading">' . h(lang('What needs attention')) . '</h2>'
                . ($alerts ? '<small>' . h(pg_format_number(count($alerts), 0)) . '</small>' : '')
                . ($more ? '<div class="pg-visitors-card-end"><button type="button" class="pg-visitors-link" data-pg-more="pg_visitors_attention" aria-controls="pg_visitors_attention" aria-expanded="false" data-pg-fewer="' . h(lang('Show fewer')) . '">' . h(lang('Show all')) . '</button></div>' : '') . '
            </header>
            ' . ($alerts
                ? '<ul class="pg-visitors-attention-list' . ($more ? ' is-collapsed' : '') . '" id="pg_visitors_attention">' . $rows . '</ul>'
                : pg_visitors_empty(lang('No alerts for this period.'))) . '
        </section>';
}

/**
 * The figure cards.
 *
 *   label, icon, tone  the name and its tile
 *   value              formatted text
 *   now, before        numbers or null, for the change
 *   lower              true when a fall is the good news, optional
 *   note               HTML in the change's place, optional
 *   under              text on a line of its own under the change, optional
 *
 * @param array $figures
 * @param array $period pg_visitor_period()
 * @return string HTML
 */
function pg_visitors_overview_figures(array $figures, array $period)
{
    $cards = '';

    foreach ($figures as $figure) {
        $note = isset($figure['note']) ? $figure['note'] : '';

        if (($note === '') && $period['compare']) {
            $note = pg_visitors_change($figure['now'], $figure['before'], !empty($figure['lower']))
                . (is_numeric($figure['before']) ? ' ' . h(pg_visitors_overview_against($period)) : '');
        }

        $cards .= '<div class="pg-card pg-report-fig"><dt class="pg-report-fig-name"><span class="pg-icon-tile pg-tone-' . h($figure['tone']) . '" aria-hidden="true"><i class="bi ' . h($figure['icon']) . '"></i></span>' . h($figure['label']) . '</dt>'
            . '<dd class="pg-report-fig-value">' . h($figure['value']) . '</dd>' . (($note !== '') ? '<dd class="pg-report-fig-note">' . $note . '</dd>' : '')
            . (!empty($figure['under']) ? '<dd class="pg-report-fig-note">' . h($figure['under']) . '</dd>' : '') . '</div>';
    }

    return '<dl class="pg-report-figs pg-visitors-figs is-' . count($figures) . '">' . $cards . '</dl>';
}

/**
 * The traffic chart: one measure at a time, this period solid and the
 * earlier one dashed; the measure is chosen in the card's own head. The
 * Visitors tab draws the same card with its own words and tooltip lines:
 *
 *   id, title, visits  the canvas, the heading, the name of the visits
 *   level, height      the heading's level, the plot's height
 *   notes              a tooltip line a point
 *   after              HTML under the plot
 *
 * @param array $period   pg_visitor_period()
 * @param array $series   pg_visitor_traffic() of the period
 * @param array $previous the same of the earlier period, array() for none
 * @param array $own      what another tab words or adds itself
 * @return string HTML
 */
function pg_visitors_overview_traffic(array $period, array $series, array $previous, array $own = array())
{
    $own += array('id' => 'pg_visitors_overview_chart', 'title' => lang('Traffic'), 'visits' => lang('Visitors'), 'level' => 2, 'height' => '176px', 'notes' => array(), 'after' => '');
    $keys = array_keys($series);
    $measures = array('visits' => $own['visits'], 'page_views' => lang('Page views'));
    $grains = array('hour' => lang('by hour'), 'day' => lang('by day'), 'week' => lang('by week'), 'month' => lang('by month'));
    $labels = ($period['grain'] !== 'day') ? pg_visitors_traffic_labels($keys, $period['grain']) : array_map(function ($date) {
        return pg_visitors_day_text($date, false);
    }, $keys);
    $chart = array('labels' => $labels, 'series' => array(), 'notes' => $own['notes'], 'caption' => $own['title'], 'height' => $own['height']);
    $buttons = '';

    foreach ($measures as $figure => $label) {
        $chart['series'][] = array('label' => $label, 'group' => $figure, 'data' => pg_visitors_traffic_values($series, $figure, count($keys), pg_visitors_traffic_cut($period)));

        if ($previous) {
            $chart['series'][] = array(
                'label'  => lang(array('string' => '{var:1}, earlier period', 'vars' => array($label))),
                'group'  => $figure,
                'data'   => pg_visitors_traffic_values($previous, $figure, count($keys), null),
                'dashed' => true,
            );
        }

        $on = ($figure === 'visits');
        $buttons .= '<button type="button" class="pg-seg-item' . ($on ? ' is-active' : '') . '" aria-pressed="' . ($on ? 'true' : 'false') . '" data-pg-chart-group="' . $figure . '">' . h($label) . '</button>';
    }

    $legend = '<span class="pg-report-legends"><span class="pg-report-legend"><i class="pg-report-legend-mark"></i>' . h(lang('This period')) . '</span>'
        . ($previous ? '<span class="pg-report-legend"><i class="pg-report-legend-mark is-compare"></i>' . h(lang('Previous period')) . '</span>' : '') . '</span>';

    return '
        <section class="pg-card pg-visitors-card" aria-labelledby="' . $own['id'] . '_heading">
            ' . pg_visitors_overview_head($own['id'] . '_heading', $own['title'], $grains[$period['grain']], $legend . '<div class="pg-seg" role="group" aria-label="' . h(lang('Measure')) . '" data-pg-chart-switch="' . $own['id'] . '">' . $buttons . '</div>', $own['level']) . '
            ' . pg_visitors_chart($own['id'], $chart) . $own['after'] . '
        </section>';
}

/**
 * The first five sources as bars, the most visits first.
 *
 * @param array $rows   pg_visitors_sources_channel_rows()
 * @param array $labels channel => name
 * @param array $period pg_visitor_period()
 * @return string HTML
 */
function pg_visitors_overview_sources(array $rows, array $labels, array $period)
{
    $rows = array_filter($rows, function ($row) {
        return $row['visits'] > 0;
    });

    usort($rows, function ($a, $b) {
        return $b['visits'] - $a['visits'];
    });

    $bars = '';

    foreach (array_slice($rows, 0, 5) as $row) {
        $name = isset($labels[$row['channel']]) ? $labels[$row['channel']] : $row['channel'];
        $bars .= '<li class="pg-report-bar"><span class="pg-report-bar-name" title="' . h($name) . '">' . h($name) . '</span>'
            . '<span class="pg-report-bar-track" aria-hidden="true"><b style="width:' . round($row['visits'] / $rows[0]['visits'] * 100, 1) . '%"></b></span>'
            . '<span class="pg-report-bar-figure">' . h(pg_format_number($row['visits'], 0)) . '</span><span class="pg-report-bar-share">' . h(pg_visitors_percent($row['share'])) . '</span></li>';
    }

    return '
        <section class="pg-card pg-visitors-card" aria-labelledby="pg_visitors_sources_heading">
            ' . pg_visitors_overview_head('pg_visitors_sources_heading', lang('Sources'), lang('Visits'), pg_visitors_overview_link('sources', $period)) . '
            ' . (($bars !== '') ? '<ul class="pg-report-bars has-share">' . $bars . '</ul>' : pg_visitors_empty()) . '
        </section>';
}

/**
 * The records that rose and fell most, of the last 30 days whatever the
 * period, as the dashboard's card lists them.
 *
 * @param array $rows   pg_dashboard_v2_moves_row()
 * @param array $period pg_visitor_period()
 * @return string HTML
 */
function pg_visitors_overview_moves(array $rows, array $period)
{
    $items = '';

    foreach ($rows as $row) {
        $class = ($row['move'] === 'falling') ? 'is-bad' : 'is-good';
        $change = ($row['move'] === 'new')
            ? h($row['change'])
            : '<i class="bi bi-arrow-' . (($row['move'] === 'falling') ? 'down' : 'up') . '-short" aria-hidden="true"></i><span class="visually-hidden">' . h($row['spoken']) . ' </span>' . h($row['change']);

        $items .= '<li><span class="pg-visitors-move-name"><b title="' . h($row['text']) . '">' . h($row['text']) . '</b><small>' . h($row['note']) . '</small></span>'
            . '<span class="pg-visitors-move-views" title="' . h($row['label']) . '">' . h($row['value']) . '</span><span class="pg-visitors-move-change ' . $class . '">' . $change . '</span></li>';
    }

    $note = lang('Views') . ' · ' . lang(array('string' => 'against the previous {var:1} days', 'vars' => array(30)));

    return '
        <section class="pg-card pg-visitors-card" aria-labelledby="pg_visitors_moves_heading">
            ' . pg_visitors_overview_head('pg_visitors_moves_heading', lang('Content moves'), $note, pg_visitors_overview_link('content', $period)) . '
            ' . (($items !== '') ? '<ul class="pg-visitors-moves">' . $items . '</ul>' : pg_visitors_empty(lang('No article or product rose or fell enough to be listed.'))) . '
        </section>';
}
