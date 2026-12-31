<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A record's own view in Visitors, visitors.php?tab=content&record=form.55:
 * an article's, a product's or a product group's views, clicks and scroll
 * depth on one screen, in the place of the tabs. Opened from the rows of the
 * Content tab and of the Clicks list.
 *
 * Views come from the content rollup (visitor_content_hourly), as in the
 * Content tab; with a device chosen they come from the clicks counter, the
 * only one that knows it. Clicks, depth and problem clicks are that
 * counter's (includes/fn/page_clicks_record.php), which keeps days, no hours.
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
 * The record and the device an address asks for.
 *
 * @param array $request $_GET
 * @return array|null type and id ('' and 0 for no known record), device;
 *                    null when the address asks for no record
 */
function pg_visitors_record_asked(array $request)
{
    if (!isset($request['record'])) {
        return null;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/panel/designer_clicks.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/visitors/clicks.php');

    $device = (isset($request['record_device']) && is_string($request['record_device'])) ? $request['record_device'] : '';

    return pg_designer_clicks_record($request['record']) + array('device' => array_key_exists($device, pg_visitors_clicks_devices()) ? $device : '');
}

/**
 * Of the records asked, those the Content tab lists for the person: articles
 * and products told by name (pg_content_named()), other forms' records for a
 * manager and up, product groups not in the recycle bin, the shop's only with
 * commerce on.
 *
 * @param array $user id, role, manage_ecommerce
 * @param array $ids  form, product, product_group => ids
 * @return array type => id => the form page of an article, else 0
 */
function pg_visitors_records_told(array $user, array $ids)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/dashboard/v2/cards/moves.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/form_reply.php');

    $ids += array('form' => array(), 'product' => array(), 'product_group' => array());
    $ids = array_map(function ($list) {
        return array_filter(array_map('intval', $list));
    }, $ids);
    $named = pg_content_named($user, array('form' => $ids['form'], 'product' => $ids['product']));
    $told = array('form' => array(), 'product' => array_fill_keys(array_keys($named['product']), 0), 'product_group' => array());

    foreach ($named['form'] as $id => $record) {
        $told['form'][(int) $id] = (int) $record['form_page_id'];
    }

    $rest = ((int) $user['role'] < 3) ? array_diff($ids['form'], array_keys($told['form'])) : array();

    if ($rest) {
        $told['form'] += array_fill_keys(array_map('intval', (array) db_values("SELECT id FROM forms WHERE id IN (" . implode(',', $rest) . ")")), 0);
    }

    if ($ids['product_group'] && defined('ECOMMERCE') && (ECOMMERCE === true)) {
        $told['product_group'] = array_fill_keys(array_map('intval', (array) db_values("SELECT id FROM product_groups WHERE id IN (" . implode(',', $ids['product_group']) . ")" . pg_catalog_bin_live_sql('product_groups'))), 0);
    }

    return $told;
}

/**
 * The record with its name, address and kind, or null when it is gone or not
 * told to the person; which of the two is not said.
 *
 * @param array $user
 * @param array $asked  pg_visitors_record_asked()
 * @param int   $page_id the page that showed it most
 * @return array|null label, url, address, group, article (true for one)
 */
function pg_visitors_record_find(array $user, array $asked, $page_id)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/visitors/content.php');

    if ($asked['id'] <= 0) {
        return null;
    }

    $told = pg_visitors_records_told($user, array($asked['type'] => array($asked['id'])));

    if (!isset($told[$asked['type']][$asked['id']])) {
        return null;
    }

    $rows = pg_visitors_content_names(array(array('item_type' => $asked['type'], 'item_id' => $asked['id'], 'page_id' => (int) $page_id, 'page_name' => '')));
    $name = trim((string) $rows[0]['label'], "/ \t\n\r");

    return array(
        'label'   => ($name !== '') ? $name : lang('Untitled'),
        'url'     => ((int) $page_id > 0) ? (string) $rows[0]['url'] : '',
        'address' => ((int) $page_id > 0) ? ltrim((string) $rows[0]['address'], '/') : '',
        'group'   => ($asked['type'] === 'product_group') ? '' : (string) $rows[0]['group'],
        'article' => ($told[$asked['type']][$asked['id']] > 0),
    );
}

/**
 * The record's views by day and hour, and the page that showed it most.
 *
 * @param array $asked  type, id
 * @param array $period pg_visitor_period()
 * @return array[] each stat_date, stat_hour, page_id, views
 */
function pg_visitors_record_views(array $asked, array $period)
{
    if (!pg_visitor_rollup_ready() || ($asked['id'] <= 0)) {
        return array();
    }

    $from = min($period['from'], $period['previous_from']);

    return (array) db_items("SELECT stat_date, stat_hour, page_id, SUM(views) AS views FROM visitor_content_hourly
        WHERE item_type = '" . e($asked['type']) . "' AND item_id = " . (int) $asked['id'] . " AND stat_date BETWEEN '" . e($from) . "' AND '" . e($period['to']) . "'
        GROUP BY stat_date, stat_hour, page_id");
}

/**
 * The page that showed a record most, from its rows. Pure.
 *
 * @param array[] $rows pg_visitors_record_views()
 * @return int 0 for none
 */
function pg_visitors_record_page(array $rows)
{
    $pages = array();

    foreach ($rows as $row) {
        $page_id = (int) $row['page_id'];
        $pages[$page_id] = ($pages[$page_id] ?? 0) + (int) $row['views'];
    }

    unset($pages[0]);
    arsort($pages);

    return $pages ? (int) key($pages) : 0;
}

/**
 * The views of a window, up to its last hour, and the same by day and hour
 * as pg_visitor_series() reads them. Pure.
 *
 * @param array[] $rows   pg_visitors_record_views()
 * @param array   $window pg_visitors_content_window()
 * @return array total, stats (date => hour => visitors, page_views)
 */
function pg_visitors_record_window(array $rows, array $window)
{
    $total = 0;
    $stats = array();

    foreach ($rows as $row) {
        $day = (string) $row['stat_date'];
        $hour = (int) $row['stat_hour'];

        if (($day < $window['first']) || ($day > $window['last']) || (($day === $window['last']) && ($hour > $window['last_hour']))) {
            continue;
        }

        $total += (int) $row['views'];
        $stats[$day][$hour] = $stats[$day][$hour] ?? array('visitors' => 0, 'page_views' => 0);
        $stats[$day][$hour]['visitors'] += (int) $row['views'];
    }

    return array('total' => $total, 'stats' => $stats);
}

/**
 * The earlier period's views by day and hour, its last day whole, as the line
 * of the Traffic section draws it. Pure.
 *
 * @param array[] $rows   pg_visitors_record_views()
 * @param array   $period pg_visitor_period()
 * @return array date => hour => visitors, page_views
 */
function pg_visitors_record_earlier(array $rows, array $period)
{
    return pg_visitors_record_window($rows, array('first' => $period['previous_from'], 'last' => $period['previous_to'], 'last_hour' => 23))['stats'];
}

/**
 * Whether the counter knew the record from its first viewed day of the
 * earlier period on. The records are counted since an update, and the switch
 * can be turned on at any time: against a period it knows in part every
 * figure would seem to have risen. Pure.
 *
 * @param array[]  $views   pg_visitors_record_views()
 * @param array[]  $counted pg_page_clicks_record_days()
 * @param array    $period  pg_visitor_period()
 * @param callable $since   the first day a record of the page was counted,
 *                          '' for none; asked when the record's own days do
 *                          not tell
 * @return bool
 */
function pg_visitors_record_counted_before(array $views, array $counted, array $period, $since)
{
    $first = function (array $rows, $day) use ($period) {
        $days = array_filter(array_column($rows, $day), function ($date) use ($period) {
            return ($date >= $period['previous_from']) && ($date <= $period['previous_to']);
        });

        return $days ? (string) min($days) : '';
    };
    $viewed = $first($views, 'stat_date');
    $own = $first(array_filter($counted, function ($row) {
        return $row['kind'] === 'view';
    }), 'day');

    if ($own === '') {
        return false;
    }

    if (($viewed === '') || ($own <= $viewed)) {
        return true;
    }

    $start = (string) $since();

    return ($start !== '') && ($start <= $viewed);
}

/**
 * The series of the chart: the views, and the clicks of each day put at its
 * first hour, as the counter keeps no hours. Pure.
 *
 * @param array  $stats pg_visitors_record_window()'s
 * @param array  $days  pg_page_clicks_record_sums()'s
 * @param bool   $views the views are the counter's too
 * @param string $first Y-m-d
 * @param string $last  Y-m-d
 * @param string $grain
 * @return array pg_visitor_series()
 */
function pg_visitors_record_series(array $stats, array $days, $views, $first, $last, $grain)
{
    $stats = $views ? array() : $stats;

    foreach ($days as $day => $sums) {
        $stats[$day][0] = ($stats[$day][0] ?? array('visitors' => 0, 'page_views' => 0));
        $stats[$day][0]['page_views'] = $sums['clicks'];

        if ($views) {
            $stats[$day][0]['visitors'] = $sums['views'];
        }
    }

    return pg_visitor_series($stats, $first, $last, $grain);
}

/**
 * The earlier series without the figures the counter does not know for those
 * days, so no line of zeros is drawn for them. Pure.
 *
 * @param array $series  pg_visitors_record_series() of the earlier period
 * @param bool  $counted the counter knows the earlier period
 * @param bool  $views   the views are the counter's too
 * @return array
 */
function pg_visitors_record_known(array $series, $counted, $views)
{
    if ($counted) {
        return $series;
    }

    return $views ? array() : array_map(function ($bucket) {
        unset($bucket['page_views']);

        return $bucket;
    }, $series);
}

/**
 * What a clicked element is, in small letters after its name: a link of the
 * navigation is the menu's. Pure.
 *
 * @param array $element area, role
 * @return string text
 */
function pg_visitors_record_kind(array $element)
{
    if ($element['role'] === 'button') {
        return lang('button');
    }

    return ($element['area'] === 'nav') ? lang('menu') : lang('link');
}

/**
 * The rows of "Most clicked": the elements, then the clicks of all others.
 * Pure.
 *
 * @param array[] $elements pg_page_clicks_record_elements()
 * @param int     $clicks   every click of the period
 * @return array pg_visitors_card_bars() rows
 */
function pg_visitors_record_clicked(array $elements, $clicks)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/visitors/clicks.php');

    $rows = array();
    $rest = (int) $clicks;

    foreach ($elements as $element) {
        $value = (int) $element['clicks'];
        $rest -= $value;
        $rows[] = array('label' => pg_visitors_clicks_name($element), 'kind' => pg_visitors_record_kind($element), 'value' => $value);
    }

    if ($rest > 0) {
        $rows[] = array('label' => lang('Other clicks'), 'kind' => '', 'value' => $rest);
    }

    foreach ($rows as $index => $row) {
        $rows[$index]['figure'] = pg_format_number($row['value'], 0);
        $rows[$index]['share'] = ($clicks > 0) ? pg_visitors_percent($row['value'] / $clicks * 100, 1) : '';
    }

    return pg_visitors_card_bar_rows($rows);
}

/**
 * The rows of "Scroll depth". The counter keeps whole tenths of the page, so
 * a quarter is counted from the next tenth it knows was passed (30 % for
 * 25 %, 80 % for 75 %): never more views than reached it. Pure.
 *
 * @param array $depths tenth => measured views
 * @return array pg_visitors_card_bars() rows, none without a measured view
 */
function pg_visitors_record_depth(array $depths)
{
    $reach = pg_page_clicks_reach($depths);
    $total = array_sum($depths);
    $rows = array();

    $labels = array(25 => lang('25% of the page'), 50 => lang('50% of the page'), 75 => lang('75% of the page'), 100 => lang('End of the page'));

    foreach (($total > 0) ? array(25 => 3, 50 => 5, 75 => 8, 100 => 10) : array() as $part => $tenth) {
        $share = $reach[$tenth] * 100;
        $rows[] = array(
            'label'  => $labels[$part],
            'figure' => pg_format_number(round($reach[$tenth] * $total), 0),
            'share'  => pg_visitors_percent($share, 0),
            'width'  => $share,
        );
    }

    return $rows;
}

/**
 * Whether the designer's Clicks layer can open on a record: it names
 * articles, products and product groups (pg_designer_clicks_told()), never
 * another form's record. Pure.
 *
 * @param string $type    form, product or product_group
 * @param bool   $article pg_visitors_record_find()'s
 * @return bool
 */
function pg_visitors_record_on_layer($type, $article)
{
    return ($type !== 'form') || (bool) $article;
}

/**
 * The address of the designer's Clicks layer open on the record, for a page
 * with a visual design the person may edit; '' for any other.
 *
 * @param array $user
 * @param array $asked   type, id
 * @param int   $page_id
 * @return string
 */
function pg_visitors_record_designer(array $user, array $asked, $page_id)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/designer_access.php');

    if (((int) $page_id <= 0) || (pg_designer_access($user) === PG_DESIGNER_ACCESS_NONE)) {
        return '';
    }

    $page = db_item("SELECT page.page_style, page.page_folder FROM page INNER JOIN style ON style.style_id = page.page_style
        WHERE page.page_id = " . (int) $page_id . " AND style.style_layout = 'visual_designer'");

    if (!$page || !check_edit_access($page['page_folder'])) {
        return '';
    }

    return 'edit_system_style.php?id=' . (int) $page['page_style'] . '&page=' . (int) $page_id . '&clicks=' . $asked['type'] . '.' . (int) $asked['id'];
}

/**
 * The path line: Visitors, the Content tab and the record's kind, each a
 * link that keeps the period.
 *
 * @param array $period
 * @param array $asked
 * @param array|null $record pg_visitors_record_find()
 * @return string HTML
 */
function pg_visitors_record_path(array $period, array $asked, $record)
{
    $query = pg_visitor_period_query($period);
    $links = array(array(lang('Visitors'), pg_visitors_tab_url('overview', $query)), array(lang('Content'), pg_visitors_tab_url('content', $query)));
    $kinds = array('article' => lang('Articles'), 'product' => lang('Products'), 'page' => lang('Pages'));

    if ($record) {
        $kind = ($asked['type'] !== 'form') ? 'product' : ($record['article'] ? 'article' : 'page');
        $links[] = array($kinds[$kind], pg_visitors_tab_url('content', $query . '&content_kind=' . $kind));
    }

    $items = '';

    foreach ($links as $link) {
        $items .= (($items !== '') ? '<i class="bi bi-chevron-right" aria-hidden="true"></i>' : '') . '<a href="' . h($link[1]) . '">' . h($link[0]) . '</a>';
    }

    return '<nav class="pg-visitors-path" aria-label="' . h(lang('Path')) . '">' . $items . '</nav>';
}

/**
 * The device as a pill with a menu of addresses.
 *
 * @param array $period
 * @param array $asked
 * @return string HTML
 */
function pg_visitors_record_device(array $period, array $asked)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/visitors/clicks.php');

    $devices = pg_visitors_clicks_devices();
    $items = '';

    foreach ($devices as $device => $label) {
        $chosen = ($device === $asked['device']);
        $items .= '<a class="menu-item' . ($chosen ? '" aria-current="true"' : '"') . ' href="' . h(pg_visitors_record_url($period, $asked['type'], $asked['id'], $device)) . '"><span>' . h($label) . '</span>'
            . ($chosen ? '<i class="bi bi-check2" aria-hidden="true"></i>' : '') . '</a>';
    }

    return '
        <div class="pg-menu-wrap pg-visitors-device">
            <button type="button" class="pg-visitors-when-field" data-bs-toggle="menu" data-bs-placement="bottom-start" aria-expanded="false">
                <span>' . h(lang('Device')) . ':</span> <b>' . h($devices[$asked['device']]) . '</b>
                <i class="bi bi-chevron-down" aria-hidden="true"></i>
            </button>
            <div class="menu pg-visitors-when-menu">' . $items . '</div>
        </div>';
}

/**
 * The head: the path, the name with its kind and address, the two buttons,
 * then the row of the period and the device.
 *
 * @param array      $period
 * @param array      $asked
 * @param array|null $record
 * @param string     $designer pg_visitors_record_designer()
 * @return string HTML
 */
function pg_visitors_record_head(array $period, array $asked, $record, $designer)
{
    $kinds = array('form' => ($record && $record['article']) ? lang('Article') : lang('Record'), 'product' => lang('Product'), 'product_group' => lang('Product group'));
    $name = '<h2 class="pg-title-screen">' . h($record ? $record['label'] : lang('Visitors')) . '</h2>';
    $buttons = '';

    if ($record) {
        $name .= '<span class="pg-visitors-kind">' . h(implode(' · ', array_filter(array($kinds[$asked['type']], $record['group']), 'strlen'))) . '</span>'
            . ((($record['address'] !== '') && ($record['address'] !== $record['label'])) ? '<span class="pg-visitors-address">' . h($record['address']) . '</span>' : '');
        $buttons = (($record['url'] !== '') ? '<a class="pg-button pg-button-quiet" href="' . h($record['url']) . '" target="_blank" rel="noopener"><i class="bi bi-box-arrow-up-right" aria-hidden="true"></i>' . h(lang('Open the page')) . '</a>' : '')
            . (($designer !== '') ? '<a class="pg-button pg-button-quiet" href="' . h($designer) . '"><i class="bi bi-cursor" aria-hidden="true"></i>' . h(lang('Show clicks on the page')) . '</a>' : '');
    }

    return pg_visitors_record_path($period, $asked, $record) . '
    ' . pg_screen_toolbar(array('grow' => $name, 'view' => $buttons), array('class' => 'pg-report-head pg-visitors-record-head')) . ($record ? '
    <div class="pg-report-strip pg-visitors-record-strip">' . pg_visitors_period_field($period, 'content', array('record' => $asked['type'] . '.' . $asked['id'], 'record_device' => $asked['device']))
        . pg_visitors_record_device($period, $asked) . '
    </div>' : '');
}

/**
 * The two cards of what was done on the page.
 *
 * @param array $asked
 * @param array $period
 * @param array $sums    pg_page_clicks_record_sums()
 * @param int   $page_id
 * @return string HTML
 */
function pg_visitors_record_cards(array $asked, array $period, array $sums, $page_id)
{
    $days = ((int) $period['days'] === 1) ? lang('1 day') : lang(array('string' => '{var:1} days', 'vars' => array((int) $period['days'])));
    $elements = $sums['clicks'] ? pg_page_clicks_record_elements($asked, $period['from'], $period['to'], $asked['device'], PG_VISITORS_LIST_ROWS) : array();
    $depth = pg_visitors_record_depth($sums['depths']);
    $end = $depth ? pg_page_clicks_page_end($page_id, $period['from'], $period['to'], $asked['device']) : null;
    $average = '';

    if ($end !== null) {
        $figure = '[[figure]]';
        $text = ($asked['type'] === 'form')
            ? lang(array('string' => 'This collection\'s average: scrolled to the end {var:1}', 'vars' => array($figure)))
            : lang(array('string' => 'The average of all products on this page: scrolled to the end {var:1}', 'vars' => array($figure)));
        $average = '<p class="pg-visitors-rule"><i class="bi bi-info-circle" aria-hidden="true"></i><span>' . str_replace($figure, '<b>' . h(pg_visitors_percent($end * 100, 0)) . '</b>', h($text)) . '</span></p>';
    }

    return '
        <div class="pg-visitors-pair pg-visitors-cards is-level">'
            . pg_visitors_card(lang('Most clicked'), pg_visitors_card_bars(pg_visitors_record_clicked($elements, $sums['clicks']), lang('Most clicked')), lang('clicks') . ' · ' . $days, 2)
            . pg_visitors_card(lang('Scroll depth'), pg_visitors_card_bars($depth, lang('Scroll depth')) . $average, lang('share of views') . ' · ' . $days, 2) . '
        </div>';
}

/**
 * The view, in the place of the tabs and their sections.
 *
 * @param array $period pg_visitor_period()
 * @param array $user   validate_user()
 * @param array $asked  pg_visitors_record_asked()
 * @return array head and body (HTML), name (text)
 */
function pg_visitors_record(array $period, array $user, array $asked)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/page_clicks_record.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/panel/designer_clicks.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/visitors/content.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/visitors/overview.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/visitors/traffic.php');

    $views = pg_visitors_record_views($asked, $period);
    $page_id = pg_visitors_record_page($views);
    $on = pg_page_clicks_switch_on() && pg_page_clicks_ready() && pg_page_clicks_records_ready();
    $counted = $on ? pg_page_clicks_record_days($asked, min($period['from'], $period['previous_from']), $period['to'], $asked['device']) : array();
    $record = pg_visitors_record_find($user, $asked, $page_id);

    if (!$record) {
        return array('head' => pg_visitors_record_head($period, $asked, null, ''), 'body' => pg_visitors_card(lang('This record cannot be shown'), pg_visitors_empty(lang('It is no longer there, or you have no access to it.')), '', 2), 'name' => '');
    }

    $now = pg_visitors_record_window($views, pg_visitors_content_window($period['from_ts'], $period['to_ts']));
    $before = pg_visitors_record_window($views, pg_visitors_content_window($period['previous_from_ts'], $period['previous_to_ts']));
    $sums = pg_page_clicks_record_sums($counted, $period['from'], $period['to']);
    $old = pg_page_clicks_record_sums($counted, $period['previous_from'], $period['previous_to']);
    $by_device = ($asked['device'] !== '');
    $hours = ($period['grain'] === 'hour');

    // Days before the counter kept records are nothing to compare with, and a
    // day still open is no match for a whole one: the counter keeps no hours.
    $matched = ($old['views'] > 0) && !($hours && ($period['to'] === date('Y-m-d')))
        && pg_visitors_record_counted_before($views, $counted, $period, function () use ($page_id) {
            return pg_designer_clicks_since($page_id, date('Y-m-d'), PG_PAGE_CLICKS_DAYS);
        });
    $reach = pg_page_clicks_reach($sums['depths'])[10];
    $reach_before = pg_page_clicks_reach($old['depths'])[10];
    $percent = function ($share) {
        return ($share === null) ? null : $share * 100;
    };
    $count = function ($value) use ($on) {
        return $on ? pg_format_number($value, 0) : '–';
    };
    $quiet = $on ? '' : h(lang('Not counted'));

    $figures = pg_visitors_overview_figures(array(
        array('label' => lang('Views'), 'icon' => 'bi-eye', 'tone' => 'violet', 'value' => ($by_device && !$on) ? '–' : pg_format_number($by_device ? $sums['views'] : $now['total'], 0),
            'now' => $by_device ? $sums['views'] : $now['total'], 'before' => $by_device ? ($matched ? $old['views'] : null) : $before['total'], 'note' => $by_device ? $quiet : ''),
        array('label' => lang('Clicks'), 'icon' => 'bi-cursor', 'tone' => 'blue', 'value' => $count($sums['clicks']), 'now' => $sums['clicks'], 'before' => $matched ? $old['clicks'] : null, 'note' => $quiet),
        array('label' => lang('Scrolled to the end'), 'icon' => 'bi-arrow-down-square', 'tone' => 'teal', 'value' => ($reach === null) ? '–' : pg_visitors_percent($reach * 100, 0), 'now' => $percent($reach), 'before' => $percent($reach_before), 'note' => $quiet),
        array('label' => lang('Problem clicks'), 'icon' => 'bi-exclamation-diamond', 'tone' => 'amber', 'value' => $count($sums['rage'] + $sums['dead']), 'now' => null, 'before' => null,
            'note' => $on ? h(lang(array('string' => 'Rage clicks: {var:1}', 'vars' => array(pg_format_number($sums['rage'], 0)))) . ' · ' . lang(array('string' => 'Dead clicks: {var:1}', 'vars' => array(pg_format_number($sums['dead'], 0))))) : $quiet),
    ), $period);

    // By hour only the content rollup knows the views, and nothing the clicks.
    $measures = array('visits' => lang('Views')) + (($on && !$hours) ? array('page_views' => lang('Clicks')) : array());
    $chart = '';

    if (!$by_device || ($on && !$hours)) {
        $chart = pg_visitors_overview_traffic(
            $period,
            pg_visitors_record_series($now['stats'], $sums['days'], $by_device, $period['from'], $period['to'], $period['grain']),
            $period['compare'] ? pg_visitors_record_known(pg_visitors_record_series(pg_visitors_record_earlier($views, $period), $old['days'], $by_device, $period['previous_from'], $period['previous_to'], $period['grain']), $matched, $by_device) : array(),
            array('id' => 'pg_visitors_record_chart', 'title' => lang('Views'), 'measures' => $measures)
        );
    }

    $off = '
        <section class="pg-card pg-visitors-card"><p class="pg-visitors-empty">' . h(lang('Clicks and scrolling are not counted on this site.')) . ' <a class="pg-visitors-link" href="' . h(pg_visitors_section_url('clicks', pg_visitor_period_query($period))) . '">' . h(lang('Clicks and scrolling')) . '</a></p></section>';
    $note = $by_device ? '<p class="pg-visitors-rule"><i class="bi bi-info-circle" aria-hidden="true"></i><span>' . h(lang('By device, views are counted together with the clicks: signed-in members and visitors who refused statistics are left out, so the devices add up to less than all views.')) . '</span></p>' : '';

    return array(
        'head' => pg_visitors_record_head($period, $asked, $record, ($on && pg_visitors_record_on_layer($asked['type'], $record['article'])) ? pg_visitors_record_designer($user, $asked, $page_id) : ''),
        'body' => $figures . $chart . ($on ? pg_visitors_record_cards($asked, $period, $sums, $page_id) . $note : $off),
        'name' => $record['label'],
    );
}
