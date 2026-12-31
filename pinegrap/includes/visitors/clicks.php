<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The "Clicks and scrolling" section of the Visitors overview: for the
 * period, the pages with counted views, the tenth of the page half of their
 * views reach and their most clicked element with its share; a page opens
 * its own view (clicks_page): its elements with clicks and share of views,
 * the share of views reaching each tenth, the clicks counted as "other".
 * A device filter (clicks_device) sits at the heading's end.
 *
 * The figures come from includes/fn/page_clicks.php (page_click_daily).
 * Labels and addresses were sent by visitors' browsers: they are printed as
 * text only. While the switch is off the section says in two lines what
 * would be kept and what never is, with a button that turns it on for
 * whoever may change Features (visitors_clicks_switch.php). The switch is
 * read and saved only through includes/fn/page_clicks.php.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_VISITORS_SCREEN')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/visitors/cards.php');

// Pages the section lists; each one's most clicked element is one more read.
const PG_VISITORS_CLICKS_PAGES = 20;

/**
 * Whether this person may turn the switch on: the right the Features save
 * asks, validate_area_access($user, 'manager') (role up to 2). The Visitors
 * screen's own right (validate_visitors_access()) also lets in a User (role
 * 3) given Visitors: such a person sees the two lines and no button. Pure.
 *
 * @param array $user
 * @return bool
 */
function pg_visitors_clicks_may_switch(array $user)
{
    return isset($user['role']) && is_numeric($user['role']) && ((int) $user['role'] <= 2);
}

/**
 * The device choices of the filter, value => label.
 *
 * @return array
 */
function pg_visitors_clicks_devices()
{
    return array(
        ''        => lang('All devices'),
        'desktop' => lang('Desktop'),
        'mobile'  => lang('Mobile'),
        'tablet'  => lang('Tablet'),
    );
}

/**
 * The filter's device and the page asked for, from the query. Pure.
 *
 * @param array $request $_GET
 * @return array device ('' for all), page_id (0 for the list)
 */
function pg_visitors_clicks_request(array $request)
{
    $device = (isset($request['clicks_device']) && is_string($request['clicks_device'])) ? $request['clicks_device'] : '';
    $page = (isset($request['clicks_page']) && is_string($request['clicks_page']) && ctype_digit($request['clicks_page'])) ? (int) $request['clicks_page'] : 0;

    return array(
        'device'  => array_key_exists($device, pg_visitors_clicks_devices()) ? $device : '',
        'page_id' => max(0, $page),
    );
}

/**
 * The address of the section with the period kept, for a page's view or
 * the list, a device kept when one is chosen. Pure.
 *
 * @param array  $period  pg_visitor_period()
 * @param int    $page_id 0 for the list
 * @param string $device
 * @return string
 */
function pg_visitors_clicks_url(array $period, $page_id, $device)
{
    $query = pg_visitor_period_query($period);
    $more = array();

    if ($device !== '') {
        $more['clicks_device'] = $device;
    }

    if ((int) $page_id > 0) {
        $more['clicks_page'] = (string) (int) $page_id;
    }

    if ($more) {
        $query .= (($query !== '') ? '&' : '') . http_build_query($more, '', '&');
    }

    return pg_visitors_section_url('clicks', $query);
}

/**
 * The part of the page an element sat in, as a reader names it. Pure.
 *
 * @param string $area pg_page_clicks_areas()
 * @return string text
 */
function pg_visitors_clicks_area($area)
{
    $names = array(
        'header' => lang('Header'),
        'nav'    => lang('Navigation'),
        'main'   => lang('Main content'),
        'footer' => lang('Footer'),
        'aside'  => lang('Side column'),
        'page'   => lang('Page'),
    );

    return isset($names[$area]) ? $names[$area] : $names['page'];
}

/**
 * A tenth of the page as the percent of its height. Pure.
 *
 * @param int|null $tenth 0-10
 * @return string text; '' for none
 */
function pg_visitors_clicks_tenth($tenth)
{
    return ($tenth === null) ? '' : pg_visitors_percent(max(0, min(10, (int) $tenth)) * 10, 0);
}

/**
 * A share (0-1) as a percent. Pure.
 *
 * @param float|null $share
 * @return string text; '–' for none
 */
function pg_visitors_clicks_share($share)
{
    return ($share === null) ? '–' : pg_visitors_percent(round((float) $share * 100, 1), 1);
}

/**
 * What a reader is told about an element: its label, else its address,
 * else the kind of element. Text, escaped by whoever prints it. Pure.
 *
 * @param array $element pg_page_clicks_page() element
 * @return string
 */
function pg_visitors_clicks_name(array $element)
{
    foreach (array('label', 'url') as $key) {
        if (isset($element[$key]) && trim((string) $element[$key]) !== '') {
            return (string) $element[$key];
        }
    }

    return (isset($element['role']) && $element['role'] === 'button') ? lang('Button') : lang('Link');
}

/**
 * What each count of where visitors get stuck is called. Pure.
 *
 * @param string $kind pg_page_trouble_kinds()
 * @return string text
 */
function pg_visitors_trouble_kind($kind)
{
    $names = array('rage' => lang('Rage click'), 'dead' => lang('Dead click'), 'left' => lang('Form left'));

    return isset($names[$kind]) ? $names[$kind] : '';
}

/**
 * What an element visitors got stuck at is. Pure.
 *
 * @param string $role pg_page_trouble_roles()
 * @return string text
 */
function pg_visitors_trouble_role($role)
{
    $names = array('link' => lang('Link'), 'button' => lang('Button'), 'image' => lang('Picture'),
        'title' => lang('Heading'), 'text' => lang('Text'), 'field' => lang('Field'));

    return isset($names[$role]) ? $names[$role] : $names['text'];
}

/**
 * The rows of the table of where visitors got stuck: the element, with what
 * happened, the part, the kind and the address as a quiet line under it.
 * Pure: every text is escaped here.
 *
 * @param array $trouble pg_page_trouble_page()
 * @return array
 */
function pg_visitors_trouble_rows(array $trouble)
{
    $rows = array();

    foreach ($trouble as $row) {
        $role = pg_visitors_trouble_role((string) $row['role']);
        $name = ((string) $row['label'] !== '') ? (string) $row['label'] : (((string) $row['url'] !== '') ? (string) $row['url'] : $role);
        $note = array(pg_visitors_trouble_kind((string) $row['kind']), pg_visitors_clicks_area((string) $row['area']));

        foreach (array($role, (string) $row['url']) as $more) {
            if (($more !== '') && ($more !== $name)) {
                $note[] = $more;
            }
        }

        $rows[] = array(
            array('html' => '<span class="text-break">' . h($name) . '</span><span class="pg-visitors-cell-note text-break">' . h(implode(' · ', $note)) . '</span>', 'sort' => $name),
            array('html' => h(pg_format_number((int) $row['views'], 0)), 'sort' => (int) $row['views']),
            pg_visitors_clicks_share($row['share']),
        );
    }

    return $rows;
}

/**
 * The section while the switch is off: what would be kept, what never is,
 * and for whoever may change Features the button that turns it on
 * (visitors_clicks_switch.php, back to this period).
 *
 * @param array $user   validate_user()
 * @param array $period pg_visitor_period(), kept for the way back
 * @return string HTML
 */
function pg_visitors_clicks_off(array $user, array $period = array())
{
    $action = pg_visitors_clicks_may_switch($user)
        ? '<form method="post" action="visitors_clicks_switch.php" class="pg-visitors-clicks-on">'
            . get_token_field()
            . ($period ? '<input type="hidden" name="back" value="' . h(pg_visitor_period_query($period)) . '">' : '')
            . '<button type="submit" class="pg-button pg-button-fill pg-button-sm"><i class="bi bi-toggle-on" aria-hidden="true"></i>' . h(lang('Turn on')) . '</button>'
            . '</form>'
        : '<p class="pg-visitors-note">' . h(lang('A manager can turn it on in Site Settings, Features.')) . '</p>';

    return '
        <div class="pg-visitors-clicks-off">
            <p class="pg-visitors-clicks-off-text">' . h(lang('When it is on, the site counts which links and buttons visitors click on each page, how far down they scroll and where they get stuck (rage clicks, dead clicks and forms left unsent), per page, day and device.')) . '</p>
            <p class="pg-visitors-clicks-off-text">' . h(lang('No cookie, no identifier and nothing about a visitor is kept; signed-in members and visitors who refused statistics are never counted.')) . '</p>
            ' . $action . '
        </div>';
}

/**
 * The rows of the pages table: each page with a button that shows its
 * records in a part of the table under it, the first page's shown. Pure:
 * every text is escaped here.
 *
 * @param array  $pages   pg_page_clicks_pages(), each with 'clicks' and
 *                        'records' (pg_visitors_clicks_records()) added
 * @param array  $period
 * @param string $device
 * @return string HTML, tbody elements
 */
function pg_visitors_clicks_page_rows(array $pages, array $period, $device)
{
    $rows = '';
    $open = true;
    $cells = function ($views, $clicks) {
        return '<td class="text-end">' . h(pg_format_number((int) $views, 0)) . '</td><td class="text-end">' . h(pg_format_number((int) $clicks, 0)) . '</td>';
    };

    foreach (array_values($pages) as $index => $page) {
        $extra = ($index >= PG_VISITORS_LIST_ROWS * 2) ? ' pg-visitors-extra' : '';
        $name = ((string) $page['page_name'] !== '') ? pg_row_own_name((string) $page['page_name'], $page['page_id'] ?? 0) : lang('Untitled page');
        $records = $page['records'] ?? array('rows' => array());
        $id = 'pg_visitors_clicks_records_' . (int) $page['page_id'];
        $shown = $records['rows'] && $open;
        $button = '<span class="pg-visitors-unfold"></span>';

        if ($records['rows']) {
            $button = '<button type="button" class="pg-visitors-unfold" data-pg-unfold aria-expanded="' . ($shown ? 'true' : 'false') . '" aria-controls="' . h($id) . '"'
                . ' aria-label="' . h(lang(array('string' => 'Records of {var:1}', 'vars' => array($name)))) . '"><i class="bi bi-chevron-right" aria-hidden="true"></i></button>';
        }

        $rows .= '
                <tbody class="pg-visitors-clicks-page-row' . $extra . '"><tr><th scope="row"><span class="pg-visitors-unfold-name">' . $button
            . '<a href="' . h(pg_visitors_clicks_url($period, (int) $page['page_id'], $device)) . '" class="text-break">' . h($name) . '</a></span></th>'
            . $cells($page['views'], $page['clicks'] ?? 0) . '</tr></tbody>';

        if (!$records['rows']) {
            continue;
        }

        $open = false;
        $rows .= '
                <tbody class="pg-visitors-clicks-records' . $extra . '" id="' . h($id) . '"' . ($shown ? '' : ' hidden') . '>';

        foreach ($records['rows'] as $record) {
            $rows .= '<tr><th scope="row"><a href="' . h($record['url']) . '" class="text-break">' . h($record['label']) . '</a></th>' . $cells($record['views'], $record['clicks']) . '</tr>';
        }

        if ($records['rest'] !== '') {
            $rows .= '<tr class="is-rest"><th scope="row">' . h($records['rest']) . '</th>'
                . $cells(max(0, $page['views'] - array_sum(array_column($records['rows'], 'views'))), max(0, ($page['clicks'] ?? 0) - array_sum(array_column($records['rows'], 'clicks')))) . '</tr>';
        }

        $rows .= '</tbody>';
    }

    return $rows;
}

/**
 * The records most viewed on each page, with their views and clicks there.
 * The content rollup says which they are, in one read; only the figures of
 * those shown are asked of the counter, never of every record of a page.
 *
 * @param array[] $pages  pg_page_clicks_pages()
 * @param array   $period
 * @param string  $device
 * @param array   $user
 * @return array page id => rows (label, url, views, clicks), rest (text)
 */
function pg_visitors_clicks_records(array $pages, array $period, $device, array $user)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/visitors/content.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/visitors/record.php');

    $page_ids = array_filter(array_map('intval', array_column($pages, 'page_id')));

    if (!$page_ids || !pg_page_clicks_records_ready() || !pg_visitor_rollup_ready()) {
        return array();
    }

    $read = (array) db_items("SELECT page_id, item_type, item_id, SUM(views) AS views FROM visitor_content_hourly
        WHERE page_id IN (" . implode(',', $page_ids) . ") AND stat_date BETWEEN '" . e($period['from']) . "' AND '" . e($period['to']) . "'
        AND item_type IN ('form', 'product', 'product_group') AND item_id > 0
        GROUP BY page_id, item_type, item_id ORDER BY views DESC LIMIT " . PG_VISITORS_CONTENT_READ);
    $asked = array();
    $ids = array();
    $counts = array();
    $judged = null;

    // A user (role 3) may not be told most of them, so all are judged before
    // the cut.
    if ((int) $user['role'] >= 3) {
        foreach ($read as $row) {
            $ids[$row['item_type']][(int) $row['item_id']] = (int) $row['item_id'];
        }

        $judged = pg_visitors_records_told($user, $ids);
        $ids = array();
    }

    // A few more than are shown, as some may no longer be there.
    foreach ($read as $row) {
        $page_id = (int) $row['page_id'];
        $counts[$page_id] = ($counts[$page_id] ?? 0) + 1;

        if (($judged !== null) && !isset($judged[$row['item_type']][(int) $row['item_id']])) {
            continue;
        }

        if (count($asked[$page_id] ?? array()) < PG_VISITORS_LIST_ROWS * 3) {
            $asked[$page_id][] = array('item_type' => $row['item_type'], 'item_id' => (int) $row['item_id'], 'page_id' => $page_id, 'page_name' => '');
            $ids[$row['item_type']][(int) $row['item_id']] = (int) $row['item_id'];
        }
    }

    $told = array('form' => array(), 'product' => array(), 'product_group' => array());

    if ($judged === null) {
        $told = pg_visitors_records_told($user, $ids);
    } else {
        foreach ($ids as $type => $list) {
            $told[$type] = array_intersect_key($judged[$type], $list);
        }
    }

    $figures = pg_page_clicks_records_on(array_map('array_keys', $told), array_keys($asked), $period['from'], $period['to'], $device);
    $named = array();

    foreach ($asked as $page_id => $rows) {
        foreach ($rows as $row) {
            $own = $figures[$page_id][$row['item_type'] . '.' . $row['item_id']] ?? null;

            if ($own && isset($told[$row['item_type']][$row['item_id']])) {
                $named[$page_id][] = $row + $own;
            }
        }

        if (isset($named[$page_id])) {
            usort($named[$page_id], function ($a, $b) {
                return array($b['views'], $b['clicks'], $a['item_id']) <=> array($a['views'], $a['clicks'], $b['item_id']);
            });
            $named[$page_id] = array_slice($named[$page_id], 0, PG_VISITORS_LIST_ROWS);
        }
    }

    $out = array();

    foreach ($named ? pg_visitors_content_names(array_merge(...array_values($named))) : array() as $row) {
        $label = trim((string) $row['label'], "/ \t\n\r");
        $out[$row['page_id']]['rows'][] = array(
            'label'  => ($label !== '') ? $label : lang('Untitled'),
            'url'    => pg_visitors_record_url($period, $row['item_type'], $row['item_id'], $device),
            'views'  => $row['views'],
            'clicks' => $row['clicks'],
        );
        $out[$row['page_id']]['kind'] = ($row['item_type'] === 'form') ? (($told['form'][$row['item_id']] > 0) ? 'article' : 'record') : 'product';
    }

    foreach ($out as $page_id => $page) {
        $out[$page_id]['rest'] = pg_visitors_clicks_rest($page['kind'], $counts[$page_id] - count($page['rows']), count($read) >= PG_VISITORS_CONTENT_READ);
    }

    return $out;
}

/**
 * The name of the last row of a page's records: how many are not listed.
 * Pure.
 *
 * @param string $kind article, product or record
 * @param int    $count
 * @param bool   $more  there may be more than were read
 * @return string text, '' for none
 */
function pg_visitors_clicks_rest($kind, $count, $more = false)
{
    if ($more) {
        return lang('Other records');
    }

    if ($count <= 0) {
        return '';
    }

    $vars = array(pg_format_number($count, 0));

    if ($kind === 'article') {
        return lang(array('string' => 'Other articles: {var:1}', 'vars' => $vars));
    }

    return ($kind === 'product') ? lang(array('string' => 'Other products: {var:1}', 'vars' => $vars)) : lang(array('string' => 'Other records: {var:1}', 'vars' => $vars));
}

/**
 * The rows of a page's elements table: the label first with the part, the
 * kind and the address as a quiet line under it, then clicks and share.
 * Pure: every text is escaped here.
 *
 * @param array $figures pg_page_clicks_page()
 * @return array
 */
function pg_visitors_clicks_element_rows(array $figures)
{
    $rows = array();

    foreach ($figures['elements'] as $element) {
        $label = pg_visitors_clicks_name($element);
        $note = array(pg_visitors_clicks_area((string) $element['area']), ($element['role'] === 'button') ? lang('Button') : lang('Link'));

        // An element known by its address alone is named by it: the note
        // does not repeat it.
        if (((string) $element['url'] !== '') && ($label !== (string) $element['url'])) {
            $note[] = (string) $element['url'];
        }

        // The name can be an address or a word with no space: it breaks, so
        // the table keeps to a phone's width.
        $rows[] = array(
            array('html' => '<span class="text-break">' . h($label) . '</span><span class="pg-visitors-cell-note text-break">' . h(implode(' · ', $note)) . '</span>', 'sort' => $label),
            array('html' => h(pg_format_number((int) $element['clicks'], 0)), 'sort' => (int) $element['clicks']),
            pg_visitors_clicks_share($element['share']),
        );
    }

    return $rows;
}

/**
 * The clicks counted past the elements a page keeps in a day, as one line
 * under the elements table, where "Show all" never hides it. Pure.
 *
 * @param array $figures pg_page_clicks_page()
 * @return string HTML; '' when there are none
 */
function pg_visitors_clicks_other(array $figures)
{
    if ((int) $figures['other'] <= 0) {
        return '';
    }

    $share = function_exists('pg_page_clicks_share') ? pg_page_clicks_share((int) $figures['other'], (int) $figures['views']) : null;

    return '<p class="pg-visitors-note">' . h(lang(array(
        'string' => 'Other elements: {var:1} clicks ({var:2}), past the elements a page keeps in a day.',
        'vars'   => array(pg_format_number((int) $figures['other'], 0), pg_visitors_clicks_share($share)),
    ))) . '</p>';
}

/**
 * The bars of the share of views reaching each tenth, the top first. Pure.
 *
 * @param array $reach pg_page_clicks_reach()
 * @return array pg_visitors_card_bar_rows() rows
 */
function pg_visitors_clicks_reach_rows(array $reach)
{
    $rows = array();

    for ($tenth = 1; $tenth <= 10; $tenth++) {
        $share = isset($reach[$tenth]) ? $reach[$tenth] : null;

        if ($share === null) {
            continue;
        }

        $rows[] = array(
            'label' => lang(array('string' => '{var:1} depth', 'vars' => array(pg_visitors_clicks_tenth($tenth)))),
            'value' => round((float) $share * 100, 1),
            'figure' => pg_visitors_clicks_share($share),
            'share'  => '',
            'width'  => round((float) $share * 100, 1),
        );
    }

    return $rows;
}

/**
 * The list of the period's pages, each with its records under it, as one card.
 *
 * @param array  $period
 * @param string $device
 * @param array  $user   validate_user()
 * @param string $filter HTML of the device filter
 * @return string HTML
 */
function pg_visitors_clicks_list(array $period, $device, array $user, $filter = '')
{
    $sections = pg_visitors_sections();
    $title = $sections['clicks'];
    $pages = pg_page_clicks_pages($period['from'], $period['to'], $device, PG_VISITORS_CLICKS_PAGES);

    if (!$pages) {
        // Nothing counted in any kept day: the switch has only just been
        // turned on, or no visitor has come since.
        $ever = pg_page_clicks_pages(date('Y-m-d', strtotime('-' . PG_PAGE_CLICKS_DAYS . ' days')), date('Y-m-d'), '', 1);

        return pg_visitors_card($title, pg_visitors_empty($ever
            ? lang('No page views were counted in this period.')
            : lang('Counting is on. The first figures appear here after the next visits to the site\'s pages.')), '', 3, $filter);
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/page_clicks_record.php');
    $clicks = pg_page_clicks_sums(array_column($pages, 'page_id'), $period['from'], $period['to'], $device);
    $records = pg_visitors_clicks_records($pages, $period, $device, $user);

    foreach ($pages as $index => $page) {
        $pages[$index]['clicks'] = $clicks[(int) $page['page_id']] ?? 0;
        $pages[$index] += array('records' => $records[(int) $page['page_id']] ?? array('rows' => array()));
    }

    $id = pg_visitors_table_id();
    $more = (count($pages) > PG_VISITORS_LIST_ROWS * 2);

    return '
        <div class="pg-card pg-report-frame">
        <div class="pg-report-frame-head"><h3 class="pg-report-frame-title">' . h($title) . '</h3>' . (($filter !== '') ? '<div class="pg-visitors-card-end">' . $filter . '</div>' : '') . '</div>
        <p class="pg-visitors-frame-hint">' . h($records ? lang('A page\'s row opens to its records. A name opens its own view.') : lang('A name opens the page\'s own view.')) . '</p>
        <div class="pg-report-frame-body pg-visitors-clicks-list">
            <table class="pg-report-table pg-visitors-report-table' . ($more ? ' is-collapsed' : '') . '" id="' . h($id) . '" aria-label="' . h(lang('Clicks by page and record')) . '">
                <thead><tr><th scope="col">' . h(lang('Page / record')) . '</th><th scope="col" class="text-end">' . h(lang('Views')) . '</th><th scope="col" class="text-end">' . h(lang('Clicks')) . '</th></tr></thead>'
        . pg_visitors_clicks_page_rows($pages, $period, $device) . '
            </table>
        </div>' . ($more ? '
        <div class="pg-report-frame-foot"><button type="button" class="pg-button pg-button-quiet pg-button-sm" data-pg-more="' . h($id) . '" aria-controls="' . h($id) . '" aria-expanded="false" data-pg-fewer="' . h(lang('Show fewer')) . '">'
            . h(lang(array('string' => 'Show all ({var:1})', 'vars' => array(pg_format_number(count($pages), 0))))) . '</button></div>' : '') . '
        </div>';
}

/**
 * One page's view: the way back and the page's name over its cards.
 *
 * @param array  $period
 * @param int    $page_id
 * @param string $device
 * @return string HTML
 */
function pg_visitors_clicks_page(array $period, $page_id, $device)
{
    $name = (string) db_value("SELECT page_name FROM page WHERE page_id = '" . (int) $page_id . "'");
    $back = '<a class="pg-visitors-link pg-visitors-clicks-back" href="' . h(pg_visitors_clicks_url($period, 0, $device)) . '">'
        . '<i class="bi bi-arrow-left" aria-hidden="true"></i>' . h(lang('All pages')) . '</a>';

    if ($name === '') {
        return $back . pg_visitors_card(lang('Page'), pg_visitors_empty(lang('This page is no longer there.')));
    }

    $figures = pg_page_clicks_page($page_id, $period['from'], $period['to'], $device);
    $page = pg_row_own_name($name, $page_id);

    if ($figures['views'] <= 0) {
        return $back . pg_visitors_card($page, pg_visitors_empty(lang('No page views were counted on this page in this period.')));
    }

    $half = pg_page_clicks_half_tenth($figures['reach']);
    $cards = pg_visitors_overview_figures(array(
        array('label' => lang('Views'), 'icon' => 'bi-eye', 'tone' => 'violet', 'value' => pg_format_number($figures['views'], 0), 'note' => ''),
        array('label' => lang('Half the views reach'), 'icon' => 'bi-arrow-down-square', 'tone' => 'teal', 'value' => ($half === null) ? '–' : pg_visitors_clicks_tenth($half), 'note' => ''),
        array('label' => lang('Elements clicked'), 'icon' => 'bi-cursor', 'tone' => 'blue', 'value' => pg_format_number(count($figures['elements']), 0), 'note' => ''),
    ), array('compare' => false));

    $table = function ($title, $count, array $rows, array $parts) {
        return pg_visitors_card_table(
            $title,
            array(lang('Element'), array('label' => $count, 'end' => true), array('label' => lang('Share of views'), 'end' => true)),
            $rows,
            array('limit' => PG_VISITORS_LIST_ROWS * 2),
            '',
            $parts
        );
    };

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/page_trouble.php');
    $trouble = pg_page_trouble_page($page_id, $period['from'], $period['to'], $device, $figures['views']);

    return $back . '<h3 class="pg-visitors-clicks-page">' . h($page) . '</h3>' . $cards . '
        <div class="pg-visitors-pair is-wide">'
        . $table(lang('Elements clicked'), lang('Clicks'), pg_visitors_clicks_element_rows($figures), array('foot' => pg_visitors_clicks_other($figures)))
        . pg_visitors_card(lang('Scroll depth'), pg_visitors_card_bars(pg_visitors_clicks_reach_rows($figures['reach']), lang('Scroll depth'))
            . '<p class="pg-visitors-note">' . h(lang('The share of views that came down at least this far on the page.')) . '</p>')
        . '</div>'
        . $table(lang('Where visitors get stuck'), lang('Times'), pg_visitors_trouble_rows($trouble), array(
            'hint'  => lang('Rage click: three clicks on one element within a second. Dead click: a click on something that is no link, button or field and that changed nothing. Form left: the last field filled of a form that was not sent; its name, never what was typed.'),
            'empty' => lang('No rage click, dead click or form left was counted in this period.'),
        ));
}

/**
 * The section.
 *
 * @param array $period pg_visitor_period()
 * @param array $user   validate_user()
 * @return string HTML
 */
function pg_visitors_section_clicks(array $period, array $user)
{
    $sections = pg_visitors_sections();
    $title = $sections['clicks'];

    if (!pg_page_clicks_switch_on()) {
        return pg_visitors_cards('clicks', $title, pg_visitors_card($title, pg_visitors_clicks_off($user, $period)));
    }

    if (!function_exists('pg_page_clicks_ready') || !pg_page_clicks_ready()) {
        return pg_visitors_cards('clicks', $title, pg_visitors_card($title, pg_visitors_empty(lang('The database has not been upgraded yet. Run the software update first.'))));
    }

    $asked = pg_visitors_clicks_request($_GET);
    $keep = array('tab', 'p', 'from', 'to', 'compare', 'clicks_device', 'clicks_page');
    $filter = pg_filter_select('clicks_device', pg_visitors_clicks_devices(), $asked['device'], array(
        'label'  => lang('Device'),
        'icon'   => 'phone',
        'action' => 'visitors.php#' . pg_visitors_anchor('clicks'),
        'keep'   => $keep,
        'id'     => 'pg_visitors_clicks_device',
    ));

    if ($asked['page_id'] > 0) {
        return pg_visitors_cards('clicks', $title, pg_visitors_clicks_page($period, $asked['page_id'], $asked['device']), $filter);
    }

    return pg_visitors_cards('clicks', $title, pg_visitors_clicks_list($period, $asked['device'], $user, $filter));
}
