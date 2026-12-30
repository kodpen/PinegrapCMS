<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The frame of the Visitors overview (visitors.php): the
 * section loader and the small pieces every section draws with (a figure
 * tile, the change against the earlier period, a bar list, a table, a chart
 * and the frame of a section). A section lives in includes/visitors/<name>.php
 * as pg_visitors_section_<name>($period, $user) and returns its HTML, ''
 * for nothing; the loader takes it in when the file is there, so a section
 * lands without an edit of the screen.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_VISITORS_SCREEN')) {
    exit;
}

// Rows a top list shows before its "Show all" button.
const PG_VISITORS_LIST_ROWS = 5;

/**
 * The HTML of a tab's sections, in their order. A section file that is
 * missing, or whose function is not there, draws nothing.
 *
 * @param array $names  the sections, keys of pg_visitors_sections()
 * @param array $period pg_visitor_period()
 * @param array $user   validate_user()
 * @param array $later  the parts that come after the page, name => address
 *                      (pg_visitors_later()): a waiting frame in a section's
 *                      place, for the traffic only its chart's lines
 * @return string
 */
function pg_visitors_render_sections(array $names, array $period, array $user, array $later = array())
{
    $output = '';
    $titles = pg_visitors_sections();

    foreach ($names as $name) {
        $output .= (isset($later[$name]) && ($name !== 'traffic'))
            ? pg_visitors_later_frame($name, $titles[$name], $later[$name])
            : pg_visitors_render_section($name, $period, $user, isset($later[$name]) ? $later[$name] : '');
    }

    return $output;
}

/**
 * The HTML of one section, '' when its file or function is not there.
 *
 * @param string $name   a key of pg_visitors_sections()
 * @param array  $period pg_visitor_period()
 * @param array  $user   validate_user()
 * @param string $later  where the section's own late part is asked for, for a
 *                       section that has one (traffic)
 * @return string
 */
function pg_visitors_render_section($name, array $period, array $user, $later = '')
{
    if (!pg_visitors_section_exists($name)) {
        return '';
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/visitors/' . $name . '.php');

    $function = 'pg_visitors_section_' . $name;

    if (!function_exists($function)) {
        return '';
    }

    return (string) (($later !== '') ? $function($period, $user, $later) : $function($period, $user));
}

/**
 * The change of a figure against the earlier period, as data. Pure.
 *
 *   direction  'up', 'down', 'same', or 'none' when there is no earlier
 *              figure to compare with (null, or 0 against a figure now)
 *   percent    the change in percent, rounded to a whole number; null for none
 *   good       true when the change is for the better, false for the worse,
 *              null when it is neither
 *
 * @param int|float|null $now
 * @param int|float|null $before
 * @param bool           $lower_is_better a fall is good (a load time, a position)
 * @return array
 */
function pg_visitors_change_data($now, $before, $lower_is_better = false)
{
    if (!is_numeric($now) || !is_numeric($before) || (((float) $before == 0) && ((float) $now != 0))) {
        return array('direction' => 'none', 'percent' => null, 'good' => null);
    }

    $now = (float) $now;
    $before = (float) $before;

    $percent = ($before == 0) ? 0 : (int) round(($now - $before) / abs($before) * 100);

    if ($percent === 0) {
        return array('direction' => 'same', 'percent' => 0, 'good' => null);
    }

    $direction = ($percent > 0) ? 'up' : 'down';

    return array(
        'direction' => $direction,
        'percent'   => $percent,
        'good'      => ($direction === 'up') !== (bool) $lower_is_better,
    );
}

/**
 * The change of a figure against the earlier period: an arrow, the percent
 * and the colour of a good or a bad change; "No earlier figure" when there
 * is nothing to compare with, never 0 %.
 *
 * @param int|float|null $now
 * @param int|float|null $before
 * @param bool           $lower_is_better
 * @return string HTML
 */
function pg_visitors_change($now, $before, $lower_is_better = false)
{
    $change = pg_visitors_change_data($now, $before, $lower_is_better);

    // Without an earlier figure, and with none, a quiet mark: the words are
    // read out and shown on hover, as a new site repeats them on every tile
    // and every row.
    if ($change['direction'] === 'none') {
        return '<span class="pg-visitors-change is-none" title="' . h(lang('No earlier figure')) . '"><span aria-hidden="true">–</span>'
            . '<span class="visually-hidden">' . h(lang('No earlier figure')) . '</span></span>';
    }

    if ($change['direction'] === 'same') {
        return '<span class="pg-visitors-change is-same" title="' . h(lang('No change')) . '"><span aria-hidden="true">' . h(pg_visitors_percent(0, 0)) . '</span>'
            . '<span class="visually-hidden">' . h(lang('No change')) . '</span></span>';
    }

    $up = ($change['direction'] === 'up');

    return '<span class="pg-visitors-change ' . ($change['good'] ? 'is-good' : 'is-bad') . '">'
        . '<i class="bi ' . ($up ? 'bi-arrow-up-right' : 'bi-arrow-down-right') . '" aria-hidden="true"></i>'
        . '<span class="visually-hidden">' . h($up ? lang('Up') : lang('Down')) . ' </span>'
        . h(pg_visitors_percent(abs($change['percent']), 0)) . '</span>';
}

/**
 * A percent as the panel writes one: through the '{var:1}%' key, which
 * Turkish words as "%12". A sign or an arrow stays outside it. Pure.
 *
 * @param int|float $value    the percent (12.5 for 12.5 %)
 * @param int       $decimals
 * @return string text
 */
function pg_visitors_percent($value, $decimals = 1)
{
    return lang(array('string' => '{var:1}%', 'vars' => array(pg_format_number($value, $decimals))));
}

/**
 * The change column of a list: the change against the earlier count, the
 * earlier count itself on hover (a column of its own was more than a small
 * table could carry), a dash when the period is not compared.
 *
 * @param int|float      $now
 * @param int|float|null $before null when the period is not compared
 * @param bool           $lower_is_better
 * @return array pg_visitors_table() cell
 */
function pg_visitors_change_cell($now, $before, $lower_is_better = false)
{
    if ($before === null) {
        return array('html' => '<span class="pg-visitors-change is-none" aria-hidden="true">–</span>');
    }

    $title = lang(array('string' => 'Previous period: {var:1}', 'vars' => array(pg_format_number($before, 0))));

    return array(
        'html' => '<span class="pg-visitors-change-cell" title="' . h($title) . '">' . pg_visitors_change($now, $before, $lower_is_better) . '</span>',
        'sort' => (float) $now - (float) $before,
    );
}

/**
 * The heading of the change column.
 *
 * @return array pg_visitors_table() heading
 */
function pg_visitors_change_heading()
{
    return array('label' => lang('Change vs. earlier'), 'end' => true);
}

/**
 * The icon of each section's heading, by name.
 *
 * @return array name => Bootstrap Icons class
 */
function pg_visitors_section_icons()
{
    return array(
        'alerts'      => 'bi-exclamation-triangle',
        'traffic'     => 'bi-graph-up',
        'conversions' => 'bi-bullseye',
        'cart_recovery' => 'bi-cart-check',
        'sources'     => 'bi-signpost-split',
        'content'     => 'bi-file-earmark-text',
        'site_search' => 'bi-search',
        'google'      => 'bi-google',
        'pages'       => 'bi-link-45deg',
        'speed'       => 'bi-speedometer2',
        'clicks'      => 'bi-hand-index',
        'ai'          => 'bi-stars',
        'places'      => 'bi-geo-alt',
    );
}

/**
 * A figure tile: the label, the value (already formatted) and under it the
 * change, or a note.
 *
 * @param string $label
 * @param string $value  formatted text, escaped here
 * @param string $change HTML from pg_visitors_change(), or ''
 * @param string $note   text under the value, escaped here
 * @return string HTML
 */
function pg_visitors_tile($label, $value, $change = '', $note = '')
{
    return '
        <div class="pg-visitors-tile">
            <div class="pg-visitors-tile-label">' . h($label) . '</div>
            <div class="pg-visitors-tile-value">' . h($value) . '</div>
            ' . ($change !== '' ? '<div class="pg-visitors-tile-change">' . $change . '</div>' : '') . '
            ' . ($note !== '' ? '<div class="pg-visitors-tile-note">' . h($note) . '</div>' : '') . '
        </div>';
}

/**
 * A list of labelled bars, each as long as its share of the largest value.
 *
 * @param array $rows list of array('label' => text, 'value' => number,
 *                    'url' => optional link, 'text' => optional value text)
 * @param array $opts 'label': the list's accessible name
 * @return string HTML; pg_visitors_empty() when there is no row
 */
function pg_visitors_bars(array $rows, array $opts = array())
{
    if (!$rows) {
        return pg_visitors_empty();
    }

    $max = 0;

    foreach ($rows as $row) {
        $max = max($max, (float) $row['value']);
    }

    $items = '';

    foreach ($rows as $row) {
        $width = ($max > 0) ? round((float) $row['value'] / $max * 100, 1) : 0;
        $label = h((string) $row['label']);

        if (!empty($row['url'])) {
            $label = '<a href="' . h((string) $row['url']) . '">' . $label . '</a>';
        }

        $text = isset($row['text']) ? (string) $row['text'] : pg_format_number($row['value'], 0);

        $items .= '
            <li class="pg-visitors-bar">
                <span class="pg-visitors-bar-label text-break">' . $label . '</span>
                <span class="pg-visitors-bar-value">' . h($text) . '</span>
                <span class="pg-visitors-bar-track" aria-hidden="true"><span style="width:' . $width . '%"></span></span>
            </li>';
    }

    $name = isset($opts['label']) ? ' aria-label="' . h((string) $opts['label']) . '"' : '';

    return '<ul class="pg-visitors-bars list-unstyled mb-0"' . $name . '>' . $items . '</ul>';
}

/**
 * The next id of a table drawn without one. A section that comes after the
 * page numbers its tables from 1 again, so it puts its own name in the ids
 * first: the button of a table opens the table of its id.
 *
 * @param string|null $part set the name for the ids of this request
 * @return string the id; '' when a name is set
 */
function pg_visitors_table_id($part = null)
{
    static $tables = 0;
    static $name = '';

    if ($part !== null) {
        $name = ($part !== '') ? $part . '_' : '';

        return '';
    }

    return 'pg_visitors_table_' . $name . ++$tables;
}

/**
 * A plain table. A cell is text (escaped here) or array('html' => markup,
 * 'sort' => value for data-sort); a heading is text or array('label' =>
 * text, 'end' => true for a right-aligned figure column).
 *
 * Options:
 *   caption     the table's accessible name (text)
 *   id          the table's id
 *   limit       rows shown at first; the rest wait behind a "Show all"
 *               button (assets/js/pg_visitors.src.js), 0 for all
 *   hide_first  the first heading is read out but not shown, when the
 *               list's own title already names the column
 *   report      drawn as the report screen's table, for a card of
 *               pg_visitors_card_table(): the first column names the row
 *   groups      a heading row above the column headings: a list of
 *               array('label' => text, 'span' => columns); an empty
 *               label leaves its columns blank
 *
 * @param array $headings
 * @param array $rows list of lists of cells
 * @param array $opts
 * @return string HTML; pg_visitors_empty() when there is no row
 */
function pg_visitors_table(array $headings, array $rows, array $opts = array())
{

    if (!$rows) {
        return pg_visitors_empty();
    }

    $ends = array();
    $head = '';
    $hide_first = !empty($opts['hide_first']);
    $report = !empty($opts['report']);

    foreach (array_values($headings) as $index => $heading) {
        $label = is_array($heading) ? (string) $heading['label'] : (string) $heading;
        $ends[$index] = is_array($heading) && !empty($heading['end']);
        $text = (($index === 0) && $hide_first) ? '<span class="visually-hidden">' . h($label) . '</span>' : h($label);
        $head .= '<th scope="col"' . ($ends[$index] ? ' class="text-end"' : '') . '>' . $text . '</th>';
    }

    $groups = '';

    if (!empty($opts['groups'])) {
        foreach ($opts['groups'] as $group) {
            $span = max(1, (int) $group['span']);
            $label = (string) $group['label'];
            $groups .= ($label === '')
                ? '<td colspan="' . $span . '"></td>'
                : '<th scope="colgroup" colspan="' . $span . '" class="text-center">' . h($label) . '</th>';
        }

        $groups = '<tr>' . $groups . '</tr>';
    }

    $limit = isset($opts['limit']) ? max(0, (int) $opts['limit']) : 0;
    $more = ($limit > 0) && (count($rows) > $limit);
    $id = isset($opts['id']) ? (string) $opts['id'] : '';

    if ($more && ($id === '')) {
        $id = pg_visitors_table_id();
    }

    $body = '';
    $number = 0;

    foreach ($rows as $row) {
        $number++;
        $body .= ($more && ($number > $limit)) ? '<tr class="pg-visitors-extra">' : '<tr>';

        foreach (array_values($row) as $index => $cell) {
            $class = !empty($ends[$index]) ? ' class="text-end"' : '';
            // The report table's first column names its row.
            $open = ($report && ($index === 0)) ? 'th scope="row"' : 'td';
            $close = ($report && ($index === 0)) ? 'th' : 'td';

            if (is_array($cell)) {
                $sort = isset($cell['sort']) ? ' data-sort="' . h((string) $cell['sort']) . '"' : '';
                $body .= '<' . $open . $class . $sort . '>' . (isset($cell['html']) ? $cell['html'] : '') . '</' . $close . '>';
            } else {
                $body .= '<' . $open . $class . '>' . h((string) $cell) . '</' . $close . '>';
            }
        }

        $body .= '</tr>';
    }

    // The name goes on the table itself: a visually hidden <caption> keeps a
    // pixel in the layout (Bootstrap leaves captions in place), enough for
    // the scrolling box around the table to draw a scroll bar.
    $label = isset($opts['caption']) ? ' aria-label="' . h((string) $opts['caption']) . '"' : '';
    $button = '';

    if ($more) {
        $button = '
            <button type="button" class="' . ($report ? 'pg-button pg-button-quiet pg-button-sm' : 'btn btn-sm btn-text theme-primary pg-visitors-more') . '" data-pg-more="' . h($id) . '" aria-controls="' . h($id) . '" aria-expanded="false"'
            . ' data-pg-fewer="' . h(lang('Show fewer')) . '">' . h(lang(array('string' => 'Show all ({var:1})', 'vars' => array(pg_format_number(count($rows), 0))))) . '</button>';
    }

    if ($report) {
        return '
        <div class="pg-report-frame-body">
            <table class="pg-report-table pg-visitors-report-table' . ($more ? ' is-collapsed' : '') . '"' . (($id !== '') ? ' id="' . h($id) . '"' : '') . $label . '>
                <thead>' . $groups . '<tr>' . $head . '</tr></thead>
                <tbody>' . $body . '</tbody>
            </table>
        </div>' . (($button !== '') ? '<div class="pg-report-frame-foot">' . $button . '</div>' : '');
    }

    return '
        <div class="table-responsive">
            <table class="table table-sm table-hover align-middle mb-0 pg-visitors-table' . ($more ? ' is-collapsed' : '') . '"' . (($id !== '') ? ' id="' . h($id) . '"' : '') . $label . '>
                <thead>' . $groups . '<tr>' . $head . '</tr></thead>
                <tbody>' . $body . '</tbody>
            </table>
        </div>' . $button;
}

/**
 * The address of a record's own view (includes/visitors/record.php), the
 * period kept. Pure.
 *
 * @param array  $period pg_visitor_period()
 * @param string $type   form, product or product_group
 * @param int    $id
 * @param string $device '' for all
 * @return string
 */
function pg_visitors_record_url(array $period, $type, $id, $device = '')
{
    $query = array('record' => $type . '.' . (int) $id) + (($device !== '') ? array('record_device' => $device) : array());

    return pg_visitors_tab_url('content', pg_visitor_period_query($period) . '&' . http_build_query($query, '', '&'));
}

/**
 * What a change is told against: the days of a ready period, the day before
 * for a single day, the previous period for any other. Pure but for lang().
 *
 * @param array $period pg_visitor_period()
 * @return string text
 */
function pg_visitors_against(array $period)
{
    if (in_array($period['key'], array('7d', '30d', '90d'), true)) {
        return lang(array('string' => 'against the previous {var:1} days', 'vars' => array((int) $period['key'])));
    }

    return in_array($period['key'], array('today', 'yesterday'), true) ? lang('against the day before') : lang('against the previous period');
}

/**
 * The head of a card: its title, a small note, and what stands at its end.
 *
 * @param string $id    the heading's id
 * @param string $title text
 * @param string $note  text
 * @param string $end   HTML
 * @param string $tile  HTML before the title, an icon tile
 * @param int    $level of the heading: 3 for a card inside a section
 * @return string HTML
 */
function pg_visitors_card_head($id, $title, $note, $end, $tile = '', $level = 2)
{
    $tag = 'h' . (int) $level;

    return '<header class="pg-visitors-card-head">' . $tile . '<' . $tag . ' class="pg-visitors-card-title" id="' . $id . '">' . h($title) . '</' . $tag . '>'
        . (($note !== '') ? '<small>' . h($note) . '</small>' : '') . (($end !== '') ? '<div class="pg-visitors-card-end">' . $end . '</div>' : '') . '</header>';
}

/**
 * The rows of a card of moved records: the name over its kind, the views and
 * the change, a new record under a pill. '' for no row.
 *
 * @param array $rows pg_dashboard_v2_moves_row(), with 'url' for a link
 * @return string HTML
 */
function pg_visitors_moves_list(array $rows)
{
    $items = '';

    foreach ($rows as $row) {
        $falling = ($row['move'] === 'falling');
        $name = '<b title="' . h($row['text']) . '">' . h($row['text']) . '</b>' . (($row['note'] !== '') ? '<small>' . h($row['note']) . '</small>' : '');

        if (!empty($row['url'])) {
            $name = '<a href="' . h($row['url']) . '">' . $name . '</a>';
        }

        $change = ($row['move'] === 'new')
            ? '<span class="pg-pill pg-tone-blue">' . h($row['change']) . '</span>'
            : '<i class="bi bi-arrow-' . ($falling ? 'down' : 'up') . '-short" aria-hidden="true"></i><span class="visually-hidden">' . h($row['spoken']) . ' </span>' . h($row['change']);

        $items .= '<li><span class="pg-visitors-move-name">' . $name . '</span>'
            . '<span class="pg-visitors-move-views" title="' . h($row['label']) . '">' . h($row['value']) . '</span><span class="pg-visitors-move-change ' . ($falling ? 'is-bad' : 'is-good') . '">' . $change . '</span></li>';
    }

    return ($items !== '') ? '<ul class="pg-visitors-moves">' . $items . '</ul>' : '';
}

/**
 * The line a section shows when the period has nothing to show.
 *
 * @param string $text '' for "Nothing in this period."
 * @return string HTML
 */
function pg_visitors_empty($text = '')
{
    return '<p class="pg-visitors-empty">' . h(($text !== '') ? $text : lang('Nothing in this period.')) . '</p>';
}

/**
 * The frame of a section: an anchor the menu and links jump to, its heading,
 * an aside at the heading's end (a link, a note) and the body.
 *
 * @param string $id    the section's name, also its anchor
 * @param string $title text
 * @param string $body  HTML
 * @param string $aside HTML
 * @return string HTML
 */
function pg_visitors_section($id, $title, $body, $aside = '')
{
    $name = preg_replace('/[^a-z0-9_]/', '', strtolower((string) $id));
    $anchor = pg_visitors_anchor($name);
    $icons = pg_visitors_section_icons();
    $icon = isset($icons[$name]) ? '<i class="bi ' . $icons[$name] . ' pg-visitors-section-icon" aria-hidden="true"></i>' : '';

    return '
        <section id="' . $anchor . '" class="pg-visitors-section pg-visitors-' . $name . '" aria-labelledby="' . $anchor . '_heading">
            <header class="pg-visitors-section-head">
                <h2 class="pg-visitors-section-title" id="' . $anchor . '_heading">' . $icon . h($title) . '</h2>
                ' . ($aside !== '' ? '<div class="pg-visitors-section-aside">' . $aside . '</div>' : '') . '
            </header>
            <div class="pg-visitors-section-body">' . $body . '</div>
        </section>';
}

/**
 * A titled block inside a section: a small heading over a table, a list or
 * a line, without a frame of its own.
 *
 * @param string $title text
 * @param string $body  HTML
 * @param string $class more classes for the block
 * @return string HTML
 */
function pg_visitors_block($title, $body, $class = '')
{
    return '
        <div class="pg-visitors-block' . (($class !== '') ? ' ' . h($class) : '') . '">
            <h3 class="pg-visitors-subtitle">' . h($title) . '</h3>
            ' . $body . '
        </div>';
}

/**
 * A chart drawn by assets/js/pg_visitors.src.js with Chart.js: a canvas
 * hidden from screen readers, the figures beside it as a visually hidden
 * table, and the configuration as JSON.
 *
 *   type     'line' (default) or 'bar'
 *   labels   the x-axis labels (text)
 *   series   list of array('label' => text, 'data' => list of numbers or
 *            null, 'dashed' => bool, 'axis' => 'right' for a second axis,
 *            'unit' => a unit written after each figure, as 's')
 *   notes    more tooltip text for each label, lines split by "\n" ('' for
 *            none)
 *   caption  the hidden table's caption
 *   height   CSS height of the drawing, '16rem' by default
 *
 * The series take the theme's ink colours in order; the script draws them
 * again when the theme changes.
 *
 * @param string $id
 * @param array  $config
 * @return string HTML
 */
function pg_visitors_chart($id, array $config)
{
    $id = preg_replace('/[^a-z0-9_]/', '', strtolower((string) $id));
    $labels = isset($config['labels']) ? array_values($config['labels']) : array();
    $series = array();

    foreach (isset($config['series']) ? $config['series'] : array() as $one) {
        $series[] = array(
            'label'  => (string) $one['label'],
            'data'   => array_values($one['data']),
            'dashed' => !empty($one['dashed']),
            'axis'   => (isset($one['axis']) && ($one['axis'] === 'right')) ? 'right' : 'left',
            'unit'   => isset($one['unit']) ? (string) $one['unit'] : '',
        ) + (isset($one['group']) ? array('group' => (string) $one['group']) : array());
    }

    $head = '<th scope="col">' . h(lang('Period')) . '</th>';

    foreach ($series as $one) {
        $head .= '<th scope="col">' . h($one['label']) . '</th>';
    }

    // The tooltip lines are read out with the figures they go with.
    $notes = isset($config['notes']) ? array_values($config['notes']) : array();
    $has_notes = (count(array_filter($notes, 'strlen')) > 0);

    if ($has_notes) {
        $head .= '<th scope="col">' . h(lang('Notes')) . '</th>';
    }

    $rows = '';

    foreach ($labels as $index => $label) {
        $rows .= '<tr><th scope="row">' . h((string) $label) . '</th>';

        foreach ($series as $one) {
            $value = isset($one['data'][$index]) ? $one['data'][$index] : null;
            $rows .= '<td>' . (($value === null)
                ? '–'
                : h(pg_format_number($value, (floor((float) $value) == (float) $value) ? 0 : 1) . (($one['unit'] !== '') ? ' ' . $one['unit'] : ''))) . '</td>';
        }

        if ($has_notes) {
            $rows .= '<td>' . h(isset($notes[$index]) ? str_replace("\n", '; ', (string) $notes[$index]) : '') . '</td>';
        }

        $rows .= '</tr>';
    }

    $data = array(
        'type'   => (isset($config['type']) && ($config['type'] === 'bar')) ? 'bar' : 'line',
        'labels' => array_map('strval', $labels),
        'series' => $series,
        'notes'  => isset($config['notes']) ? array_map('strval', array_values($config['notes'])) : array(),
        'headed' => !empty($config['headed']),
    );

    $height = isset($config['height']) && preg_match('/^\d+(\.\d+)?(rem|px)$/', (string) $config['height']) ? $config['height'] : '16rem';

    // The figures' table is hidden through a box around it: a table keeps its
    // content's width whatever width it is given, and a hidden table that
    // wide made the whole page scroll sideways on a phone.
    return '
        <div class="pg-visitors-chart" style="height:' . $height . '">
            <canvas id="' . $id . '" data-pg-chart="' . $id . '_data" aria-hidden="true"></canvas>
        </div>
        <script type="application/json" id="' . $id . '_data">' . json_encode($data, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) . '</script>
        <div class="visually-hidden">
            <table>
                <caption>' . h(isset($config['caption']) ? (string) $config['caption'] : '') . '</caption>
                <thead><tr>' . $head . '</tr></thead>
                <tbody>' . $rows . '</tbody>
            </table>
        </div>';
}

/**
 * The overview's stylesheet: the minified copy when the site runs minified
 * and the copy is there, else the source, versioned by its modification time.
 *
 * @return string URL
 */
function pg_visitors_style_url()
{
    // One source (includes/asset_lists/css/pg_visitors.txt), so one address.
    $urls = pg_css_bundle_urls('assets/css/pg_visitors.min.css');

    return isset($urls[0]) ? $urls[0] : '';
}
